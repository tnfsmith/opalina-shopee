<?php
/**
 * Which product a campaign advertises, and what the ads of each product sold.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsReview {

	/**
	 * The only product of a campaign.
	 *
	 * @param array<string,mixed> $campaign AdsRepository::campaigns() row.
	 * @return int 0 = several, or none said.
	 */
	public static function item( array $campaign ): int {
		return ctype_digit( (string) $campaign['items'] ) ? (int) $campaign['items'] : 0;
	}

	/**
	 * What the ads of each product sold in the last 90 days, or since the first number when those hold too few orders: how
	 * much of it was the product itself, see ShopEconomics::with_ads(). Campaigns of several products say nothing.
	 *
	 * @return array<int,array<string,int>> item_id => sums of AdsMetrics::FIELDS.
	 */
	public static function by_item( AdsRepository $ads, int $shop_id, int $now ): array {
		$today  = Time::format( $now, 'Y-m-d' );
		$recent = $ads->totals( $shop_id, AdsMetrics::shift( $today, -ShopEconomics::DAYS ), AdsMetrics::shift( $today, -1 ) );
		$all    = $ads->totals( $shop_id, '2000-01-01', $today );
		$sums   = [
			[],
			[],
		];
		foreach ( $ads->campaigns( $shop_id ) as $id => $campaign ) {
			$item = self::item( $campaign );
			foreach ( $item ? [ $recent, $all ] : [] as $i => $rows ) {
				foreach ( $rows[ $id ] ?? [] as $field => $value ) {
					$sums[ $i ][ $item ][ $field ] = ( $sums[ $i ][ $item ][ $field ] ?? 0 ) + $value;
				}
			}
		}
		return array_filter(
			$sums[0],
			static function ( array $sum ): bool {
				return ( $sum['orders'] ?? 0 ) >= ShopEconomics::MIN_ORDERS;
			}
		) + $sums[1];
	}
}
