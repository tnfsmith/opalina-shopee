<?php
/**
 * Collects what AdsVerdict needs to judge the campaigns of a shop.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsReview {

	/** @var int */
	private $shop_id;

	/** @var AdsRepository */
	private $ads;

	/** @var Queries */
	private $queries;

	/** @var ShopEconomics */
	private $economics;

	/** @var int */
	private $now;

	public function __construct( int $shop_id, AdsRepository $ads, Queries $queries, ShopEconomics $economics, int $now ) {
		$this->shop_id   = $shop_id;
		$this->ads       = $ads;
		$this->queries   = $queries;
		$this->economics = $economics;
		$this->now       = $now;
	}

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
	 * @param array<int,array<string,mixed>> $campaigns AdsRepository::campaigns().
	 * @return array<int,array{label:string,tone:string,text:string}> campaign_id => AdsVerdict::judge().
	 */
	public function campaigns( array $campaigns ): array {
		$today   = Time::format( $this->now, 'Y-m-d' );
		$ago     = static function ( int $days ) use ( $today ): string {
			return AdsMetrics::shift( $today, -$days );
		};
		$closed  = $this->ads->totals( $this->shop_id, $ago( AdsVerdict::CLOSED_FROM ), $ago( AdsVerdict::CLOSED_TO ) );
		$recent  = $this->ads->totals( $this->shop_id, $ago( AdsVerdict::RECENT_DAYS ), $ago( 1 ) );
		$week    = $this->ads->totals( $this->shop_id, $ago( 7 ), $ago( 1 ) );
		$started = $this->ads->first_days( $this->shop_id );
		$changed = $this->ads->last_changes( $this->shop_id, [ 'roas_target', 'bidding' ] );
		$again   = $this->ads->last_restarts( $this->shop_id, AdsLifecycle::STOPPED );
		$sales   = $this->queries->sales_by_item( $this->now - AdsVerdict::RECENT_DAYS * DAY_IN_SECONDS, $this->now );
		$orders  = $this->queries->order_days( $this->now - AdsVerdict::RECENT_DAYS * DAY_IN_SECONDS, $this->now );
		$goods   = $this->ads->products( $this->shop_id, array_values( array_unique( array_filter( array_map( [ self::class, 'item' ], $campaigns ) ) ) ) );
		$none    = array_fill_keys( AdsMetrics::FIELDS, 0 );
		$average = (int) ( $this->economics->shop()['order_value'] ?? 0 );
		$out     = [];
		foreach ( $campaigns as $id => $campaign ) {
			$item  = self::item( $campaign );
			$units = $sales[ $item ]['units'] ?? 0;
			$price = $item ? $this->economics->price( $item ) : $average;
			$sum   = ( $recent[ $id ] ?? [] ) + $none;
			$kept  = AdsMetrics::kept( $sum, $orders[ $item ] ?? [], $ago( AdsVerdict::RECENT_DAYS ), $ago( 1 ) );

			$out[ $id ] = AdsVerdict::judge(
				[
					'status'     => (string) $campaign['status'],
					'age'        => $this->age( $campaign, (string) ( $started[ $id ] ?? '' ), (int) ( $changed[ $id ] ?? 0 ) ),
					'restarted'  => isset( $again[ $id ] ) ? max( 0, intdiv( $this->now - $again[ $id ], DAY_IN_SECONDS ) ) : null,
					'budget'     => null === $campaign['budget'] ? null : (int) $campaign['budget'],
					'target'     => null === $campaign['roas_target'] ? null : (float) $campaign['roas_target'],
					'margin'     => $this->economics->margin( $item ),
					'best'       => $this->economics->best_margin( $item ),
					'missing'    => $this->economics->missing( $item ),
					'price'      => $price > 0 ? $price : (int) ( $goods[ $item ]['price_min'] ?? $average ),
					'closed'     => AdsMetrics::kept( ( $closed[ $id ] ?? [] ) + $none, $orders[ $item ] ?? [], $ago( AdsVerdict::CLOSED_FROM ), $ago( AdsVerdict::CLOSED_TO ) ),
					'recent'     => $kept,
					'cancelled'  => $sum['orders'] - $kept['orders'],
					'week'       => ( $week[ $id ] ?? [] ) + $none,
					'stock_days' => $units > 0 && isset( $goods[ $item ]['stock_total'] ) ? (int) $goods[ $item ]['stock_total'] / ( $units / AdsVerdict::RECENT_DAYS ) : null,
				]
			);
		}
		return $out;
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

	/**
	 * Days since the campaign started, or since its bidding was changed: both start the learning phase.
	 *
	 * @param array<string,mixed> $campaign Campaign.
	 * @param string              $first    First day with numbers, '' = none.
	 * @param int                 $changed  Last change of the bidding, 0 = none seen.
	 */
	private function age( array $campaign, string $first, int $changed ): int {
		// Chiến dịch không hạn có thể được Shopee báo ngày bắt đầu là hôm nay: ngày đầu tiên có số liệu mới đáng tin.
		$start = min( array_filter( [ (int) $campaign['start_at'], '' !== $first ? (int) strtotime( $first . ' 00:00:00 UTC' ) : 0, $this->now ] ) );
		return max( 0, intdiv( $this->now - max( $start, $changed ), DAY_IN_SECONDS ) );
	}
}
