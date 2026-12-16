<?php
/**
 * Reads the shop's ads: every hour the account, the campaigns and their numbers, once 6 months of history. Reads only:
 * the API client has no path that could change a campaign.
 *
 * An order counts for an ad up to 7 days after the click, so the last days are read again every time.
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

	public function __construct( Context $ctx, Settings $settings, ?int $now = null ) {
		$this->ctx      = $ctx;
		$this->settings = $settings;
		$this->ads      = new AdsRepository();
		$this->now      = $now ?? time();
		$this->today    = Time::format( $this->now, 'Y-m-d' );
	}

	/**
	 * @return bool Always true: one run reads everything.
	 * @throws ApiException On API errors other than a missing permission.
	 */
	public function run(): bool {
		if ( ! $this->settings->get( 'ads_sync' ) ) {
			return true;
		}
		try {
			$this->read();
		} catch ( ApiException $e ) {
			if ( ! AdsProbe::is_denied( $e ) ) {
				throw $e;
			}
			$this->switch_off( $e );
			return true;
		}
		$this->alerts();
		return true;
	}

	/**
	 * @throws ApiException On API errors.
	 */
	private function read(): void {
		$api              = $this->ctx->api;
		$state            = $this->ctx->state( self::STATE );
		$state['balance'] = (int) Money::minor_or_null( $api->ads_balance() );
		$state            = array_merge( $state, $api->ads_toggles() );
		$ids              = $this->campaigns();
		$this->days( $ids, AdsMetrics::shift( $this->today, -self::REREAD ), $this->today );

		$this->hours( $this->today );
		if ( ( $state['full_day'] ?? '' ) !== $this->today ) {
			// Lượt đầu của ngày: hôm qua đã đủ 24 giờ, và ngày vừa hết hạn tính đơn có số cuối cùng.
			$this->hours( AdsMetrics::shift( $this->today, -1 ) );
			$this->hours( AdsMetrics::shift( $this->today, -self::REREAD ) );
			$state['gmv_max'] = $this->items();
			AdsRepository::prune( $this->today );
			$state['full_day'] = $this->today;
		}
		$state['synced_at'] = $this->now;
		$this->ctx->save_state( self::STATE, $state );
	}

	/**
	 * @return int[] Every campaign Shopee lists.
	 */
	private function campaigns(): array {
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
		return $ids;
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
	 * The products of the shop-wide GMV Max campaign, over the windows that ended yesterday.
	 *
	 * @return bool Does the shop run one?
	 * @throws ApiException On API errors.
	 */
	private function items(): bool {
		$last = AdsMetrics::shift( $this->today, -1 );
		try {
			foreach ( self::ITEM_WINDOWS as $days ) {
				$from  = AdsMetrics::api_day( AdsMetrics::shift( $last, 1 - $days ) );
				$to    = AdsMetrics::api_day( $last );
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
	 * @return bool true when done.
	 * @throws ApiException On API errors.
	 */
	public function backfill( int $deadline ): bool {
		$state = $this->ctx->state( self::BACKFILL );
		if ( ! empty( $state['done'] ) || ! $this->settings->get( 'ads_sync' ) ) {
			return true;
		}
		$floor = AdsMetrics::shift( $this->today, -self::HISTORY );
		$state = $state + [
			'days_to'  => AdsMetrics::shift( $this->today, -self::REREAD - 1 ),
			'hours_to' => AdsMetrics::shift( $this->today, -2 ),
		];
		$ids   = array_keys( $this->ads->campaigns( $this->ctx->shop_id ) );
		while ( $state['days_to'] > $floor ) {
			$from = max( $floor, AdsMetrics::shift( $state['days_to'], 1 - self::WINDOW ) );
			$this->days( $ids, $from, $state['days_to'] );
			$state['days_to'] = AdsMetrics::shift( $from, -1 );
			$this->ctx->save_state( self::BACKFILL, $state );
			if ( time() >= $deadline ) {
				return false;
			}
		}
		while ( $state['hours_to'] >= $floor ) {
			$this->shop_hours( $state['hours_to'] );
			$state['hours_to'] = AdsMetrics::shift( $state['hours_to'], -1 );
			$this->ctx->save_state( self::BACKFILL, $state );
			if ( time() >= $deadline ) {
				return false;
			}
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
