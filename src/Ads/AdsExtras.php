<?php
/**
 * Once a day, after the numbers: which promotions run or are coming, which products Shopee would advertise, and the
 * ROAS goal and budget it suggests for them. Made of small steps, because the ads API answers only so often.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class AdsExtras {

	const STATE = 'ads_extras';

	/** Gợi ý của Shopee cho từng sản phẩm được hỏi lại sau chừng này ngày. */
	const HINT_DAYS = 3;

	/** Số sản phẩm nhiều nhất hỏi gợi ý. */
	const MAX_HINTS = 30;

	/** Từ khóa khách tìm trên Shopee: số tìm kiếm tính theo 30 ngày nên mỗi tuần hỏi lại một lần. */
	const WORD_DAYS = 7;

	/** Số sản phẩm nhiều nhất hỏi từ khóa. */
	const MAX_WORDS = 12;

	const WAIT     = 60;
	const MAX_WAIT = 1800;

	/** @var Context */
	private $ctx;

	/** @var AdsRepository */
	private $ads;

	/** @var int */
	private $now;

	/** @var string Y-m-d at the shop. */
	private $today;

	/** @var int */
	private $wait = 0;

	public function __construct( Context $ctx, ?int $now = null ) {
		$this->ctx   = $ctx;
		$this->ads   = new AdsRepository();
		$this->now   = $now ?? time();
		$this->today = Time::format( $this->now, 'Y-m-d' );
	}

	/** Seconds to wait before the next run() after one that returned false. */
	public function pause(): int {
		return $this->wait;
	}

	/** Has today's round still to be done? */
	public static function due( Context $ctx, int $now ): bool {
		return ( $ctx->state( self::STATE )['done_day'] ?? '' ) !== Time::format( $now, 'Y-m-d' );
	}

	/**
	 * @return bool false = something is left, see pause().
	 * @throws ApiException On API errors other than a limit.
	 */
	public function run( int $deadline ): bool {
		$this->wait = 0;
		$state      = $this->ctx->state( self::STATE );
		if ( ( $state['day'] ?? '' ) !== $this->today ) {
			$state['day']  = $this->today;
			$state['left'] = $this->steps();
		}
		$state['notes'] = is_array( $state['notes'] ?? null ) ? $state['notes'] : [];
		while ( $state['left'] ) {
			$step = (string) reset( $state['left'] );
			try {
				$state = $this->step( $step, $state );
				unset( $state['notes'][ explode( ':', $step )[0] ], $state['limited'], $state['resume_at'] );
			} catch ( ApiException $e ) {
				if ( $e->is_rate_limited() ) {
					$state['limited']   = (int) ( $state['limited'] ?? 0 ) + 1;
					$this->wait         = min( self::MAX_WAIT, self::WAIT * ( 1 << min( 10, $state['limited'] - 1 ) ) );
					$state['resume_at'] = time() + $this->wait;
					$this->ctx->save_state( self::STATE, $state );
					return false;
				}
				if ( $e->is_token_error() || $e->is_retryable() ) {
					throw $e;
				}
				// Shop không dùng, hoặc app không được đọc phần này: ghi lại, các phần khác vẫn cần.
				$state['notes'][ explode( ':', $step )[0] ] = $e->getMessage();
			}
			array_shift( $state['left'] );
			$this->ctx->save_state( self::STATE, $state );
			if ( $state['left'] && time() >= $deadline ) {
				return false;
			}
		}
		$state['done_day'] = $this->today;
		$state['done_at']  = $this->now;
		$this->ctx->save_state( self::STATE, $state );
		return true;
	}

	/**
	 * @return string[] promos:<first item>, vouchers, flash, tags, hints, words.
	 */
	private function steps(): array {
		$out = [];
		foreach ( array_keys( array_chunk( $this->ads->live_items( $this->ctx->shop_id ), AdsPromos::BATCH ) ) as $page ) {
			$out[] = 'promos:' . $page;
		}
		return array_merge( $out, [ 'flash', 'vouchers', 'tags', 'hints', 'words' ] );
	}

	/**
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed> New state.
	 * @throws ApiException On API errors.
	 */
	private function step( string $step, array $state ): array {
		[ $name, $page ] = array_pad( explode( ':', $step ), 2, '0' );
		switch ( $name ) {
			case 'promos':
				$items = array_chunk( $this->ads->live_items( $this->ctx->shop_id ), AdsPromos::BATCH )[ (int) $page ] ?? [];
				if ( $items ) {
					AdsPromos::sync_items( $this->ctx, $items, $this->now );
				}
				return $state;
			case 'flash':
				AdsPromos::sync_flash_sales( $this->ctx, $this->now );
				return $state;
			case 'vouchers':
				AdsPromos::sync_vouchers( $this->ctx, $this->now );
				return $state;
			case 'tags':
				$state['tags'] = $this->ctx->api->ads_recommended_items();
				return $state;
			case 'hints':
				// Mỗi sản phẩm là một bước riêng, để bị giới hạn giữa chừng thì không hỏi lại từ đầu.
				$state['hints'] = is_array( $state['hints'] ?? null ) ? $state['hints'] : [];
				foreach ( $this->old( $this->wanted( $state, self::MAX_HINTS ), $state['hints'], self::HINT_DAYS ) as $item_id ) {
					$state['left'][] = 'hint:' . $item_id;
				}
				return $state;
			case 'words':
				$wanted         = $this->wanted( $state, self::MAX_WORDS );
				$state['words'] = is_array( $state['words'] ?? null ) ? $state['words'] : [];
				foreach ( $this->old( $wanted, $state['words'], self::WORD_DAYS ) as $item_id ) {
					$state['left'][] = 'word:' . $item_id;
				}
				return $state;
			case 'word':
				$state['words'][ (int) $page ] = [
					'at'   => $this->now,
					'rows' => $this->ctx->api->ads_keywords( (int) $page ),
				];
				return $state;
			case 'hint':
				$id   = (int) $page;
				$roas = $this->ctx->api->ads_roas_hint( $id );
				$hint = [
					'at'   => $this->now,
					'roas' => $roas,
				];
				if ( $roas['mid'] > 0 ) {
					$hint['budget'] = $this->ctx->api->ads_budget_hint( $id, $roas['mid'] );
				}
				$state['hints'][ $id ] = $hint;
		}
		return $state;
	}

	/**
	 * Products worth asking about: the ones the owner chose to push, the ones with a campaign, the ones Shopee
	 * recommends, then the best sellers.
	 *
	 * @param array<string,mixed> $state State with tags.
	 * @return int[]
	 */
	private function wanted( array $state, int $count ): array {
		$live = $this->ads->live_items( $this->ctx->shop_id ); // Bán chạy xếp trước.
		$ids  = AdsFocus::ids( $this->ctx->shop_id );
		foreach ( $this->ads->campaigns( $this->ctx->shop_id ) as $campaign ) {
			if ( in_array( $campaign['status'], [ 'ongoing', 'paused', 'scheduled' ], true ) ) {
				$ids[] = AdsReview::item( $campaign );
			}
		}
		$ids = array_unique( array_merge( $ids, array_keys( is_array( $state['tags'] ?? null ) ? $state['tags'] : [] ), $live ) );
		return array_slice( array_values( array_intersect( $ids, $live ) ), 0, $count );
	}

	/**
	 * Those whose answer is missing or old.
	 *
	 * @param int[]                          $ids  Item ids.
	 * @param array<int,array<string,mixed>> $kept item_id => answer with "at".
	 * @return int[]
	 */
	private function old( array $ids, array $kept, int $days ): array {
		return array_values(
			array_filter(
				$ids,
				function ( int $id ) use ( $kept, $days ): bool {
					return (int) ( $kept[ $id ]['at'] ?? 0 ) < $this->now - $days * DAY_IN_SECONDS;
				}
			)
		);
	}
}
