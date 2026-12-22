<?php
/**
 * The numbers of an ad, the same in every report of Shopee (pure functions). Only counts and amounts are kept; rates
 * are worked out from sums, because an average of daily rates is wrong.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class AdsMetrics {

	/** Cột số liệu của mọi bảng ads_*. Tiền tính bằng phần trăm đồng như các bảng khác. */
	const FIELDS = [ 'views', 'clicks', 'expense', 'gmv', 'direct_gmv', 'orders', 'direct_orders', 'units', 'direct_units' ];

	/** Shopee tính đơn cho quảng cáo trong 7 ngày sau khi bấm, nên số của chừng này ngày gần nhất còn tăng. */
	const OPEN_DAYS = 7;

	/**
	 * @param array<string,mixed> $row One row of a Shopee ads report.
	 * @return array<string,int> FIELDS.
	 */
	public static function from_api( array $row ): array {
		$expense = self::money( $row['expense'] ?? 0 );
		$direct  = $row['direct_gmv'] ?? null;
		return [
			'views'         => self::count( $row, [ 'impression' ] ),
			'clicks'        => self::count( $row, [ 'clicks' ] ),
			'expense'       => $expense,
			'gmv'           => self::money( $row['broad_gmv'] ?? 0 ),
			// Báo cáo GMV Max chỉ có ROAS trực tiếp, không có doanh số trực tiếp.
			'direct_gmv'    => null !== $direct ? self::money( $direct ) : (int) round( $expense * (float) ( $row['direct_roi'] ?? 0 ) ),
			'orders'        => self::count( $row, [ 'broad_order' ] ),
			'direct_orders' => self::count( $row, [ 'direct_order' ] ),
			'units'         => self::count( $row, [ 'broad_order_amount', 'broad_item_sold' ] ),
			'direct_units'  => self::count( $row, [ 'direct_order_amount', 'direct_item_sold' ] ),
		];
	}

	/**
	 * @param mixed $value Amount of the API.
	 */
	private static function money( $value ): int {
		return max( 0, (int) Money::minor_or_null( is_string( $value ) && is_numeric( $value ) ? (float) $value : $value ) );
	}

	/**
	 * @param array<string,mixed> $row  Row.
	 * @param string[]            $keys Names of this number in different reports.
	 */
	private static function count( array $row, array $keys ): int {
		foreach ( $keys as $key ) {
			if ( is_numeric( $row[ $key ] ?? null ) ) {
				return max( 0, (int) round( (float) $row[ $key ] ) );
			}
		}
		return 0;
	}

	/**
	 * @param array<string,int> $row FIELDS.
	 */
	public static function is_empty( array $row ): bool {
		return 0 === array_sum( array_intersect_key( $row, array_flip( self::FIELDS ) ) );
	}

	/**
	 * @param array<string,mixed> $sum FIELDS, summed.
	 * @return array{ctr:?float,cr:?float,cpc:?int,cpa:?int,roas:?float,direct_roas:?float} Percents, minor units; null = cannot be said.
	 */
	public static function rates( array $sum ): array {
		$views   = (int) ( $sum['views'] ?? 0 );
		$clicks  = (int) ( $sum['clicks'] ?? 0 );
		$orders  = (int) ( $sum['orders'] ?? 0 );
		$expense = (int) ( $sum['expense'] ?? 0 );
		return [
			'ctr'         => $views ? $clicks * 100 / $views : null,
			'cr'          => $clicks ? $orders * 100 / $clicks : null,
			'cpc'         => $clicks ? (int) round( $expense / $clicks ) : null,
			'cpa'         => $orders ? (int) round( $expense / $orders ) : null,
			'roas'        => $expense ? (int) ( $sum['gmv'] ?? 0 ) / $expense : null,
			'direct_roas' => $expense ? (int) ( $sum['direct_gmv'] ?? 0 ) / $expense : null,
		];
	}

	/**
	 * Was everything ordered of a product in this stretch cancelled? Shopee puts an ad order on the day of the click, so
	 * orders placed up to OPEN_DAYS after the last day still belong to it.
	 *
	 * @param array<string,array{placed:int,kept:int}> $orders Queries::order_days() of the product.
	 * @return bool false = something was kept, or nothing was ordered, so nothing can be said.
	 */
	public static function all_cancelled( array $orders, string $from, string $to ): bool {
		$to     = self::shift( $to, self::OPEN_DAYS );
		$placed = 0;
		foreach ( $orders as $day => $row ) {
			if ( (string) $day < $from || (string) $day > $to ) {
				continue;
			}
			if ( $row['kept'] > 0 ) {
				return false;
			}
			$placed += $row['placed'];
		}
		return $placed > 0;
	}

	/**
	 * The sums of an ad without the orders of its own product when all of those were cancelled: Shopee keeps counting them
	 * in orders, sales and ROAS. Orders of other goods stay, for nobody can tell which ones they were.
	 *
	 * @param array<string,int>                        $sum    FIELDS, summed.
	 * @param array<string,array{placed:int,kept:int}> $orders Queries::order_days() of the product.
	 * @return array<string,int> The same sums when something was kept.
	 */
	public static function kept( array $sum, array $orders, string $from, string $to ): array {
		$gmv = (int) ( $sum['direct_gmv'] ?? 0 );
		$own = (int) ( $sum['direct_orders'] ?? 0 );
		if ( ( $own < 1 && $gmv < 1 ) || ! self::all_cancelled( $orders, $from, $to ) ) {
			return $sum;
		}
		if ( $own < 1 && $gmv >= (int) ( $sum['gmv'] ?? 0 ) ) {
			$own = (int) ( $sum['orders'] ?? 0 ); // Báo cáo GMV Max không tách số đơn của chính món đó.
		}
		$out = [
			'gmv'           => max( 0, (int) ( $sum['gmv'] ?? 0 ) - $gmv ),
			'orders'        => max( 0, (int) ( $sum['orders'] ?? 0 ) - $own ),
			'units'         => max( 0, (int) ( $sum['units'] ?? 0 ) - (int) ( $sum['direct_units'] ?? 0 ) ),
			'direct_gmv'    => 0,
			'direct_orders' => 0,
			'direct_units'  => 0,
		];
		return $out + $sum;
	}

	/**
	 * Days put together so a chart of any length stays readable: by day up to 3 months, by week up to a year, then by
	 * month.
	 *
	 * @param array<string,array<string,int>> $days Y-m-d => FIELDS, oldest first.
	 * @return array{unit:string,rows:array<int,array{label:string,last:string,sum:array<string,int>}>} unit: day, week or
	 *         month; label: the day, the Monday of the week, or "12/2026"; last: last day inside.
	 */
	public static function buckets( array $days ): array {
		$count = count( $days );
		$unit  = $count <= 100 ? 'day' : ( $count <= 370 ? 'week' : 'month' );
		$rows  = [];
		foreach ( $days as $day => $row ) {
			$day = (string) $day;
			$at  = (int) strtotime( $day . ' 12:00:00 UTC' );
			$key = 'day' === $unit ? $day : ( 'week' === $unit ? self::shift( $day, 1 - (int) gmdate( 'N', $at ) ) : gmdate( 'm/Y', $at ) );
			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = [
					'label' => $key,
					'last'  => $day,
					'sum'   => array_fill_keys( self::FIELDS, 0 ),
				];
			}
			$rows[ $key ]['last'] = $day;
			foreach ( self::FIELDS as $field ) {
				$rows[ $key ]['sum'][ $field ] += (int) ( $row[ $field ] ?? 0 );
			}
		}
		return [
			'unit' => $unit,
			'rows' => array_values( $rows ),
		];
	}

	/**
	 * @param mixed $value "16-12-2026".
	 * @return string "2026-12-16", '' when it is not a date.
	 */
	public static function day( $value ): string {
		return is_string( $value ) && preg_match( '/^(\d{2})-(\d{2})-(\d{4})$/D', $value, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ? $m[3] . '-' . $m[2] . '-' . $m[1] : '';
	}

	/** "2026-12-16" → "16-12-2026", as the ads API wants it. */
	public static function api_day( string $day ): string {
		return implode( '-', array_reverse( explode( '-', $day ) ) );
	}

	/**
	 * Days from one day to another, never less than 0.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 */
	public static function between( string $from, string $to ): int {
		return max( 0, (int) round( ( (int) strtotime( $to . ' 12:00:00 UTC' ) - (int) strtotime( $from . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS ) );
	}

	/** @param int $days May be negative. */
	public static function shift( string $day, int $days ): string {
		return gmdate( 'Y-m-d', (int) strtotime( $day . ' 12:00:00 UTC' ) + $days * DAY_IN_SECONDS );
	}
}
