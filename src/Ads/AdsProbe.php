<?php
/**
 * Can this app read the shop's ads? Asks every kind of ads data once and says what came back. Reads only; nothing here
 * can change a campaign or spend money. AdsSync reads and keeps the numbers.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Api\ShopApi;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsProbe {

	const OPTION = 'opl_shopee_ads_probe';

	/** Shopee tính đơn cho quảng cáo trong 7 ngày sau khi bấm. */
	const DAYS = 7;

	/** Cũng là màu nhãn "Chưa được". */
	const NO_PERMISSION = 'bad';

	const STATUSES = [
		'ongoing'   => 'đang chạy',
		'scheduled' => 'chờ chạy',
		'paused'    => 'tạm dừng',
		'ended'     => 'đã kết thúc',
		'closed'    => 'đã đóng',
		'deleted'   => 'đã xóa',
	];

	/**
	 * @return array<int,array{label:string,text:string,tone:string}>
	 * @throws ApiException When the shop has to be connected again.
	 */
	public static function run( ShopApi $api, int $now ): array {
		$from  = Time::format( $now - self::DAYS * DAY_IN_SECONDS, 'd-m-Y' );
		$to    = Time::format( $now, 'd-m-Y' );
		$parts = [
			'Số dư quảng cáo'                      => static function () use ( $api ): string {
				return self::money( $api->ads_balance() );
			},
			'Chiến dịch'                           => static function () use ( $api ): string {
				return self::campaigns( $api );
			},
			'Hiệu quả ' . self::DAYS . ' ngày qua' => static function () use ( $api, $from, $to ): string {
				return self::totals( $api->ads_daily( $from, $to ) );
			},
			'GMV Max toàn shop'                    => static function () use ( $api, $from, $to ): string {
				$campaign = $api->ads_shop_campaign( $from, $to );
				return $campaign['campaign_id'] ? 'Có, đã tiêu ' . self::money( (float) ( $campaign['report']['expense'] ?? 0 ) ) . ' trong ' . self::DAYS . ' ngày qua.' : 'Không có chiến dịch nào.';
			},
		];
		$out   = [];
		foreach ( $parts as $label => $read ) {
			$tone = 'ok';
			try {
				$text = $read();
			} catch ( ApiException $e ) {
				if ( $e->is_token_error() ) {
					throw $e;
				}
				[ $text, $tone ] = self::explain( $e );
			}
			$out[] = [
				'label' => $label,
				'text'  => $text,
				'tone'  => $tone,
			];
			if ( self::NO_PERMISSION === $tone ) {
				break; // Các phần khác cũng cần đúng quyền này.
			}
		}
		return $out;
	}

	/** The shop does not run the shop-wide GMV Max campaign. */
	public static function is_unused( ApiException $e ): bool {
		return 1 === preg_match( '/not_whitelisted|campaign_not_found/', $e->short_code() );
	}

	/** The app may not read ads, as opposed to a token that has to be renewed. */
	public static function is_denied( ApiException $e ): bool {
		return ! $e->is_token_error() && ( 403 === $e->http_status() || 'error_auth' === $e->short_code() || false !== stripos( $e->short_code() . $e->getMessage(), 'permission' ) );
	}

	/**
	 * @return array{0:string,1:string} Text, tone.
	 */
	private static function explain( ApiException $e ): array {
		if ( self::is_unused( $e ) ) {
			return [ 'Shop chưa dùng loại chiến dịch này.', 'muted' ];
		}
		if ( self::is_denied( $e ) ) {
			return [ 'App chưa được cấp quyền quảng cáo. ' . $e->getMessage(), self::NO_PERMISSION ];
		}
		return [ 'Chưa đọc được lần này. ' . $e->getMessage(), 'warn' ];
	}

	private static function campaigns( ShopApi $api ): string {
		$ids = $api->ads_campaigns();
		if ( ! $ids ) {
			return 'Đọc được, shop chưa có chiến dịch sản phẩm nào.';
		}
		$counts = [];
		foreach ( array_chunk( $ids, 100 ) as $chunk ) {
			foreach ( $api->ads_settings( $chunk ) as $campaign ) {
				$status            = (string) ( $campaign['common_info']['campaign_status'] ?? '' );
				$counts[ $status ] = ( $counts[ $status ] ?? 0 ) + 1;
			}
		}
		$out = [];
		foreach ( $counts as $status => $count ) {
			$out[] = Money::number( $count ) . ' ' . ( self::STATUSES[ $status ] ?? $status );
		}
		return Money::number( count( $ids ) ) . ' chiến dịch' . ( $out ? ': ' . implode( ', ', $out ) : '' ) . '.';
	}

	/**
	 * @param array<int,array<string,mixed>> $days ShopApi::ads_daily().
	 */
	private static function totals( array $days ): string {
		$spent  = array_sum( array_map( 'floatval', array_column( $days, 'expense' ) ) );
		$sales  = array_sum( array_map( 'floatval', array_column( $days, 'broad_gmv' ) ) );
		$orders = array_sum( array_map( 'intval', array_column( $days, 'broad_order' ) ) );
		if ( $spent <= 0 ) {
			return 'Đọc được, chưa tiêu đồng nào.';
		}
		return 'Tiêu ' . self::money( $spent ) . ', ra ' . Money::number( $orders ) . ' đơn, doanh số ' . self::money( $sales ) . ', ROAS ' . Money::number( $sales / $spent, 2 ) . '.';
	}

	private static function money( float $amount ): string {
		return Money::number( $amount, 0 ) . ' ₫';
	}
}
