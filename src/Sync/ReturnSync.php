<?php
/**
 * Returns / refunds: backfill by create_time and incremental by update_time.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class ReturnSync {

	const OVERLAP = 1800;

	/** Giới hạn trang trong một cửa sổ để tránh lặp vô hạn nếu Shopee báo "more" mãi. */
	const MAX_PAGES = 500;

	/** @var Context */
	private $ctx;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	/**
	 * @return bool true when finished.
	 * @throws ApiException On retryable errors.
	 */
	public function backfill( int $deadline ): bool {
		$s = $this->ctx->state( 'returns_backfill' ) + OrderSync::backfill_defaults( $this->ctx->connected_at ) + [ 'page' => 0 ];
		if ( ! empty( $s['done'] ) ) {
			return true;
		}
		while ( time() < $deadline ) {
			[ $from, $to ] = Time::window_before( (int) $s['window_to'] );
			try {
				$page              = $this->ctx->api->return_list(
					(int) $s['page'],
					[
						'create_time_from' => $from,
						'create_time_to'   => $to,
					]
				);
				$s['attempts']     = 0;
				$s['error_streak'] = 0;
			} catch ( ApiException $e ) {
				if ( $e->is_retryable() ) {
					$this->ctx->save_state( 'returns_backfill', $s );
					throw $e;
				}
				$s['attempts'] = (int) $s['attempts'] + 1;
				$this->ctx->log->warning( 'returns', 'Backfill trả hàng: Shopee từ chối cửa sổ ' . Time::format( $from, 'd/m/Y' ) . ' – ' . Time::format( $to, 'd/m/Y' ) . ': ' . $e->getMessage(), $e->context() );
				if ( $s['attempts'] < OrderSync::WINDOW_ATTEMPTS ) {
					$this->ctx->save_state( 'returns_backfill', $s );
					return false;
				}
				$s['attempts']     = 0;
				$s['error_streak'] = (int) $s['error_streak'] + 1;
				$page              = [
					'returns' => [],
					'more'    => false,
				];
				if ( $s['error_streak'] >= OrderSync::MAX_REJECTED_WINDOWS ) {
					$s['done']        = true;
					$s['finished_at'] = time();
					$s['stop_reason'] = 'Shopee không trả dữ liệu trước ' . Time::format( $to, 'd/m/Y' ) . '.';
					$this->ctx->save_state( 'returns_backfill', $s );
					return true;
				}
			}
			$s['found'] = (int) $s['found'] + $this->ctx->returns->save_returns( $page['returns'], $this->ctx->shop_id );
			if ( $page['more'] && $page['returns'] && (int) $s['page'] < self::MAX_PAGES ) {
				$s['page'] = (int) $s['page'] + 1;
			} else {
				$s['page']      = 0;
				$s['windows']   = (int) $s['windows'] + 1;
				$s['window_to'] = $from - 1;
				if ( $from <= Time::BACKFILL_FLOOR ) {
					$s['done']        = true;
					$s['finished_at'] = time();
					$s['stop_reason'] = 'Đã quét tới mốc ' . Time::format( Time::BACKFILL_FLOOR, 'd/m/Y' ) . '.';
				}
			}
			$this->ctx->save_state( 'returns_backfill', $s );
			if ( ! empty( $s['done'] ) ) {
				$this->ctx->log->info( 'returns', 'Backfill trả hàng hoàn tất: ' . $s['found'] . ' yêu cầu. ' . $s['stop_reason'] );
				return true;
			}
		}
		return false;
	}

	/**
	 * @return bool true when caught up.
	 */
	public function incremental( int $deadline ): bool {
		$s   = $this->ctx->state( 'returns_incremental' ) + [
			'last_to' => 0,
			'from'    => 0,
			'to'      => 0,
			'page'    => 0,
		];
		$now = time();
		while ( time() < $deadline ) {
			if ( ! $s['from'] ) {
				$last = $s['last_to'] ? (int) $s['last_to'] : $this->ctx->connected_at;
				if ( $last >= $now - 60 ) {
					return true;
				}
				[ $s['from'], $s['to'] ] = Time::window_after( max( 1, $last - self::OVERLAP ), $now );
				$s['page']               = 0;
			}
			$page = $this->ctx->api->return_list(
				(int) $s['page'],
				[
					'update_time_from' => (int) $s['from'],
					'update_time_to'   => (int) $s['to'],
				]
			);
			$this->ctx->returns->save_returns( $page['returns'], $this->ctx->shop_id );
			if ( $page['more'] && $page['returns'] && (int) $s['page'] < self::MAX_PAGES ) {
				$s['page'] = (int) $s['page'] + 1;
			} else {
				$s['last_to'] = (int) $s['to'];
				$s['from']    = 0;
				$s['to']      = 0;
				$s['page']    = 0;
			}
			$this->ctx->save_state( 'returns_incremental', $s );
			if ( ! $s['from'] && (int) $s['last_to'] >= $now - 60 ) {
				return true;
			}
		}
		return false;
	}
}
