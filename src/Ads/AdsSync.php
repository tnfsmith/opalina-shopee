<?php
/**
 * Reads the shop's ads: every hour the account, the campaigns and their numbers, once 6 months of history. Reads only:
 * the API client has no path that could change a campaign.
 *
 * An order counts for an ad up to 7 days after the click, so the last days are read again every time.
 *
 * Shopee limits how often the ads API may be asked and does not say how often. So a run is made of steps: what is done
 * is kept, and after a refusal the rest is read later, each time after a longer wait.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class AdsSync {

	const STATE    = 'ads';
	const BACKFILL = 'ads_backfill';

	/** Các bước của một lượt, phần cần nhất trước. */
	const STEPS = [ 'account', 'campaigns', 'days', 'hours' ];

	/** Chỉ lượt đầu của ngày: hôm qua đã đủ 24 giờ, và ngày vừa hết hạn tính đơn có số cuối cùng. */
	const DAILY_STEPS = [ 'hours_yesterday', 'hours_closed', 'items_short', 'items_long' ];

	/** Lượt bỏ dở quá chừng này giây thì làm lại từ đầu, vì số của hôm nay đã cũ. */
	const ROUND = 7200;

	/** Bị giới hạn thì chờ chừng này giây, mỗi lần bị tiếp thì gấp đôi. */
	const WAIT     = 60;
	const MAX_WAIT = 1800;

	/** Bị giới hạn liền chừng này lần mà không lấy thêm được gì thì ghi nhật ký. */
	const STUCK = 8;

	/** Số ngày trước hôm nay được đọc lại mỗi lượt: hết hạn tính đơn 7 ngày thì số mới đứng yên. */
	const REREAD = 8;

	/** Shopee nhận tối đa 1 tháng mỗi lần, kể cả tháng Hai. */
	const WINDOW = 28;

	/** Shopee chỉ giữ 6 tháng. */
	const HISTORY = 180;

	/** Số chiến dịch tối đa mỗi lần hỏi. */
	const BATCH = 100;

	/** Kỳ của bảng ads_items (ngày). */
	const ITEM_WINDOWS = [ 7, 28 ];

	/** Số dư không đủ chừng này ngày chạy thì nhắc. */
	const LOW_DAYS = 2;

	/** @var Context */
	private $ctx;

	/** @var Settings */
	private $settings;

	/** @var AdsRepository */
	private $ads;

	/** @var int */
	private $now;

	/** @var string Y-m-d at the shop. */
	private $today;

	/** @var int Seconds to wait before going on, 0 = no need to wait. */
	private $wait = 0;

	public function __construct( Context $ctx, Settings $settings, ?int $now = null ) {
		$this->ctx      = $ctx;
		$this->settings = $settings;
		$this->ads      = new AdsRepository();
		$this->now      = $now ?? time();
		$this->today    = Time::format( $this->now, 'Y-m-d' );
	}

	/** Seconds to wait before the next run() or backfill() after one that returned false; 0 = go on at once. */
	public function pause(): int {
		return $this->wait;
	}

	/**
	 * @param int|null $deadline Stop after the step that passes this time.
	 * @return bool false = something is left, see pause().
	 * @throws ApiException On API errors other than a limit or a missing permission.
	 */
	public function run( ?int $deadline = null ): bool {
		$this->wait = 0;
		if ( ! $this->settings->get( 'ads_sync' ) ) {
			return true;
		}
		$state = $this->ctx->state( self::STATE );
		$round = is_array( $state['round'] ?? null ) ? $state['round'] : [];
		if ( ( $round['day'] ?? '' ) !== $this->today || $this->now - (int) $round['at'] > self::ROUND ) {
			$round = [
				'day'  => $this->today,
				'at'   => $this->now,
				'done' => [],
			];
		}
		$daily = ( $state['full_day'] ?? '' ) !== $this->today;
		$left  = array_values( array_diff( array_merge( self::STEPS, $daily ? self::DAILY_STEPS : [] ), $round['done'] ) );
		try {
			foreach ( $left as $i => $step ) {
				$state           = $this->step( $step, $state );
				$round['done'][] = $step;
				$state['round']  = $round;
				$state           = self::unlimited( $state );
				$this->ctx->save_state( self::STATE, $state );
				if ( null !== $deadline && time() >= $deadline && $i < count( $left ) - 1 ) {
					return false;
				}
			}
		} catch ( ApiException $e ) {
			if ( $e->is_rate_limited() ) {
				$this->limited( self::STATE, $state, $e );
				return false;
			}
			if ( AdsProbe::is_denied( $e ) ) {
				$this->switch_off( $e );
				return true;
			}
			throw $e;
		}
		if ( $daily ) {
			AdsRepository::prune( $this->today );
		}
		$state['full_day'] = $this->today;
		$state['round']    = [];
		$this->ctx->save_state( self::STATE, $state );
		$this->alerts();
		return true;
	}

	/**
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed> New state.
	 * @throws ApiException On API errors.
	 */
	private function step( string $step, array $state ): array {
		switch ( $step ) {
			case 'account':
				$state['balance'] = (int) Money::minor_or_null( $this->ctx->api->ads_balance() );
				return array_merge( $state, $this->ctx->api->ads_toggles() );
			case 'campaigns':
				$this->campaigns();
				return $state;
			case 'days':
				$this->days( $this->known(), AdsMetrics::shift( $this->today, -self::REREAD ), $this->today );
				$state['synced_at'] = $this->now;
				return $state;
			case 'hours':
				$this->hours( $this->today );
				return $state;
			case 'hours_yesterday':
				$this->hours( AdsMetrics::shift( $this->today, -1 ) );
				return $state;
			case 'hours_closed':
				$this->hours( AdsMetrics::shift( $this->today, -self::REREAD ) );
				return $state;
			case 'items_short':
				$state['gmv_max'] = $this->items( self::ITEM_WINDOWS[0] );
				return $state;
			case 'items_long':
				if ( ! empty( $state['gmv_max'] ) ) {
					$this->items( self::ITEM_WINDOWS[1] );
				}
		}
		return $state;
	}

	/**
	 * Shopee does not want to be asked again right now.
	 *
	 * @param array<string,mixed> $state State of the job.
	 */
	private function limited( string $job, array $state, ApiException $e ): void {
		$times              = (int) ( $state['limited'] ?? 0 ) + 1;
		$this->wait         = min( self::MAX_WAIT, self::WAIT * ( 1 << min( 10, $times - 1 ) ) );
		$state['limited']   = $times;
		$state['resume_at'] = time() + $this->wait;
		$this->ctx->save_state( $job, $state );
		if ( self::STUCK === $times ) {
			$this->ctx->log->warning( 'ads', 'Shopee giới hạn số lần hỏi dữ liệu quảng cáo ' . $times . ' lần liền, chưa lấy thêm được gì. Plugin vẫn tự thử lại mỗi ' . intdiv( self::MAX_WAIT, 60 ) . ' phút.', $e->context() );
		}
	}

	/**
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed> Without the notes about a limit.
	 */
	private static function unlimited( array $state ): array {
		unset( $state['limited'], $state['resume_at'] );
		return $state;
	}

	/**
	 * @return int[] Campaigns Shopee still lists.
	 */
	private function known(): array {
		$out = [];
		foreach ( $this->ads->campaigns( $this->ctx->shop_id ) as $id => $campaign ) {
			if ( AdsRepository::GONE !== $campaign['status'] ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/** Every campaign Shopee lists, with its settings. */
	private function campaigns(): void {
		$ids   = $this->ctx->api->ads_campaigns();
		$noted = 0;
		foreach ( array_chunk( $ids, self::BATCH ) as $chunk ) {
			foreach ( $this->ctx->api->ads_settings( $chunk ) as $id => $raw ) {
				$noted += $this->ads->save_campaign( $this->ctx->shop_id, (int) $id, AdsRepository::row( $raw ), $this->now );
			}
		}
		if ( $ids ) {
			$this->ads->mark_gone( $this->ctx->shop_id, $ids, $this->now );
		}
		if ( $noted ) {
			$this->ctx->log->info( 'ads', 'Có ' . $noted . ' thay đổi trong cài đặt chiến dịch quảng cáo.' );
		}
	}

	/**
	 * @param int[] $ids Campaigns.
	 */
	private function days( array $ids, string $from, string $to ): void {
		$a = AdsMetrics::api_day( $from );
		$b = AdsMetrics::api_day( $to );
		foreach ( $this->ctx->api->ads_daily( $a, $b ) as $row ) {
			$this->save_day( AdsRepository::SHOP, $row );
		}
		foreach ( array_chunk( $ids, self::BATCH ) as $chunk ) {
			foreach ( $this->ctx->api->ads_campaign_report( $chunk, $a, $b ) as $id => $rows ) {
				foreach ( $rows as $row ) {
					$this->save_day( (int) $id, $row );
				}
			}
		}
	}

	/**
	 * @param array<string,mixed> $row Row of a daily report.
	 */
	private function save_day( int $campaign_id, array $row ): void {
		$day     = AdsMetrics::day( $row['date'] ?? '' );
		$metrics = AdsMetrics::from_api( $row );
		// Ngày không chạy của một chiến dịch thì không cần dòng; của cả shop thì giữ để biết ngày đó đã đọc.
		if ( '' !== $day && ( AdsRepository::SHOP === $campaign_id || ! AdsMetrics::is_empty( $metrics ) ) ) {
			$this->ads->save_day( $this->ctx->shop_id, $campaign_id, $day, $metrics, $this->now );
		}
	}

	/** One day hour by hour: the shop, and the campaigns that ran that day. */
	private function hours( string $day ): void {
		$this->shop_hours( $day );
		$ran = array_diff( array_keys( $this->ads->totals( $this->ctx->shop_id, $day, $day ) ), [ AdsRepository::SHOP ] );
		foreach ( array_chunk( $ran, self::BATCH ) as $chunk ) {
			foreach ( $this->ctx->api->ads_campaign_report( $chunk, AdsMetrics::api_day( $day ) ) as $id => $rows ) {
				$this->save_hours( (int) $id, $day, $rows );
			}
		}
	}

	private function shop_hours( string $day ): void {
		$this->save_hours( AdsRepository::SHOP, $day, $this->ctx->api->ads_hourly( AdsMetrics::api_day( $day ) ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows of an hourly report.
	 */
	private function save_hours( int $campaign_id, string $day, array $rows ): void {
		foreach ( $rows as $row ) {
			$hour    = (int) ( $row['hour'] ?? -1 );
			$metrics = AdsMetrics::from_api( $row );
			if ( $hour >= 0 && $hour < 24 && ! AdsMetrics::is_empty( $metrics ) ) {
				$this->ads->save_hour( $this->ctx->shop_id, $campaign_id, $day, $hour, $metrics );
			}
		}
	}

	/**
	 * The products of the shop-wide GMV Max campaign, over a window that ended yesterday.
	 *
	 * @param int $days One of ITEM_WINDOWS.
	 * @return bool Does the shop run one?
	 * @throws ApiException On API errors.
	 */
	private function items( int $days ): bool {
		$last = AdsMetrics::shift( $this->today, -1 );
		$from = AdsMetrics::api_day( AdsMetrics::shift( $last, 1 - $days ) );
		$to   = AdsMetrics::api_day( $last );
		try {
			$total = $this->ctx->api->ads_shop_campaign( $from, $to );
			if ( ! $total['campaign_id'] && ! $total['report'] ) {
				return false;
			}
			$this->ads->save_item( $this->ctx->shop_id, $last, $days, 0, AdsMetrics::from_api( $total['report'] ) );
			foreach ( $this->ctx->api->ads_shop_campaign_items( $from, $to ) as $item_id => $report ) {
				if ( $item_id > 0 ) {
					$this->ads->save_item( $this->ctx->shop_id, $last, $days, $item_id, AdsMetrics::from_api( $report ) );
				}
			}
		} catch ( ApiException $e ) {
			if ( AdsProbe::is_unused( $e ) ) {
				return false;
			}
			throw $e;
		}
		return true;
	}

	/**
	 * 6 months of history, newest first: days of the shop and of every campaign, then the hours of the shop.
	 *
	 * @return bool true when done; false = something is left, see pause().
	 * @throws ApiException On API errors other than a limit.
	 */
	public function backfill( int $deadline ): bool {
		$this->wait = 0;
		$state      = $this->ctx->state( self::BACKFILL );
		if ( ! empty( $state['done'] ) || ! $this->settings->get( 'ads_sync' ) ) {
			return true;
		}
		$state = $state + [
			'days_to'  => AdsMetrics::shift( $this->today, -self::REREAD - 1 ),
			'hours_to' => AdsMetrics::shift( $this->today, -2 ),
		];
		$floor = AdsMetrics::shift( $this->today, -self::HISTORY );
		$ids   = $state['days_to'] > $floor ? array_keys( $this->ads->campaigns( $this->ctx->shop_id ) ) : [];
		try {
			while ( $state['days_to'] > $floor || $state['hours_to'] >= $floor ) {
				if ( $state['days_to'] > $floor ) {
					$from = max( $floor, AdsMetrics::shift( $state['days_to'], 1 - self::WINDOW ) );
					$this->days( $ids, $from, $state['days_to'] );
					$state['days_to'] = AdsMetrics::shift( $from, -1 );
				} else {
					$this->shop_hours( $state['hours_to'] );
					$state['hours_to'] = AdsMetrics::shift( $state['hours_to'], -1 );
				}
				$state = self::unlimited( $state );
				$this->ctx->save_state( self::BACKFILL, $state );
				if ( time() >= $deadline ) {
					return false;
				}
			}
		} catch ( ApiException $e ) {
			if ( ! $e->is_rate_limited() ) {
				throw $e;
			}
			$this->limited( self::BACKFILL, $state, $e );
			return false;
		}
		$state['done'] = true;
		$this->ctx->save_state( self::BACKFILL, $state );
		$this->ctx->log->info( 'ads', 'Đã lấy xong lịch sử quảng cáo 6 tháng.' );
		return true;
	}

	private function switch_off( ApiException $e ): void {
		$this->settings->update( [ 'ads_sync' => false ] );
		$this->ctx->log->warning( 'ads', 'Tắt đồng bộ quảng cáo vì app không có quyền: ' . $e->getMessage(), $e->context() );
		$this->ctx->notifier->alert( 'ads_permission', 'Đã tắt đồng bộ quảng cáo vì Shopee báo app không có quyền. Xem cách xử lý ở Shopee Sync → Quảng cáo.' );
	}

	/** Messages carry no changing numbers: a new text is a new email. */
	private function alerts(): void {
		$money = static function ( int $amount ): string {
			return Money::format( $amount * 100 );
		};
		$state = $this->ctx->state( self::STATE );
		$spent = $this->spent( AdsMetrics::shift( $this->today, -7 ), AdsMetrics::shift( $this->today, -1 ) ) / 7;
		$this->alert(
			'ads_balance',
			$spent > 0 && empty( $state['auto_top_up'] ) && $state['balance'] < $spent * self::LOW_DAYS,
			'Số dư quảng cáo Shopee không đủ ' . self::LOW_DAYS . ' ngày chạy theo mức chi 7 ngày qua. Xem Shopee Sync → Quảng cáo.'
		);
		$day = (int) $this->settings->get( 'ads_cap_day' );
		$this->alert(
			'ads_cap_day',
			$day > 0 && $this->spent( $this->today, $this->today ) > $day * 100,
			'Quảng cáo Shopee hôm nay (' . Time::format( $this->now, 'd/m/Y' ) . ') đã tiêu quá hạn mức ngày ' . $money( $day ) . '. Plugin chỉ nhắc, không tự dừng chiến dịch.'
		);
		$month = (int) $this->settings->get( 'ads_cap_month' );
		$this->alert(
			'ads_cap_month',
			$month > 0 && $this->spent( substr( $this->today, 0, 8 ) . '01', $this->today ) > $month * 100,
			'Quảng cáo Shopee tháng ' . Time::format( $this->now, 'm/Y' ) . ' đã tiêu quá hạn mức tháng ' . $money( $month ) . '. Plugin chỉ nhắc, không tự dừng chiến dịch.'
		);
		$this->ctx->notifier->clear( 'ads_permission' );
	}

	private function alert( string $type, bool $on, string $message ): void {
		if ( $on ) {
			$this->ctx->notifier->alert( $type, $message );
		} else {
			$this->ctx->notifier->clear( $type );
		}
	}

	/** Minor units spent by the whole shop. */
	private function spent( string $from, string $to ): int {
		return $this->ads->totals( $this->ctx->shop_id, $from, $to )[ AdsRepository::SHOP ]['expense'] ?? 0;
	}
}
