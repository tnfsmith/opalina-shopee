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

	/** Số lần đổi gần nhất đọc lại để biết chiến dịch chạy lại với cài đặt cũ hay mới. */
	const CHANGES = 30;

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
		$again   = self::restarts( $this->ads, $this->shop_id, $this->now );
		$sales   = $this->queries->sales_by_item( $this->now - AdsVerdict::RECENT_DAYS * DAY_IN_SECONDS, $this->now );
		$past    = $this->past( $campaigns, $changed, $again, $today );
		$since   = min( array_merge( [ $ago( AdsVerdict::RECENT_DAYS ) ], array_column( $past, 'from' ) ) );
		$orders  = $this->queries->order_days( Time::day_range( $since, $since )[0], $this->now );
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
			$old   = $past[ $id ] ?? null;
			$real  = $old ? AdsMetrics::kept( $old['sum'], $orders[ $item ] ?? [], $old['from'], $old['to'] ) : null;

			$out[ $id ] = AdsVerdict::judge(
				[
					'status'        => (string) $campaign['status'],
					'age'           => $this->age( $campaign, (string) ( $started[ $id ] ?? '' ), (int) ( $changed[ $id ] ?? 0 ) ),
					'changed'       => self::settings_days( (int) ( $changed[ $id ] ?? 0 ), $again[ $id ] ?? null, $this->now ),
					'restarted'     => $again[ $id ]['days'] ?? null,
					'same_settings' => $again[ $id ]['same'] ?? false,
					'past'          => $real ? [
						'days'      => $old['days'],
						'cancelled' => $old['sum']['orders'] - $real['orders'],
					] + $real : null,
					'budget'        => null === $campaign['budget'] ? null : (int) $campaign['budget'],
					'target'        => null === $campaign['roas_target'] ? null : (float) $campaign['roas_target'],
					'margin'        => $this->economics->margin( $item ),
					'best'          => $this->economics->best_margin( $item ),
					'missing'       => $this->economics->missing( $item ),
					'price'         => $price > 0 ? $price : (int) ( $goods[ $item ]['price_min'] ?? $average ),
					'closed'        => AdsMetrics::kept( ( $closed[ $id ] ?? [] ) + $none, $orders[ $item ] ?? [], $ago( AdsVerdict::CLOSED_FROM ), $ago( AdsVerdict::CLOSED_TO ) ),
					'recent'        => $kept,
					'cancelled'     => $sum['orders'] - $kept['orders'],
					'week'          => ( $week[ $id ] ?? [] ) + $none,
					'stock_days'    => $units > 0 && isset( $goods[ $item ]['stock_total'] ) ? (int) $goods[ $item ]['stock_total'] / ( $units / AdsVerdict::RECENT_DAYS ) : null,
				]
			);
		}
		return $out;
	}

	/**
	 * Campaigns that ran again after a rest, not so long ago that all the days Shopee has finished counting came after it.
	 *
	 * @return array<int,array{at:int,days:int,same:bool}> campaign_id => when, days ago, and AdsLifecycle::same_settings().
	 */
	public static function restarts( AdsRepository $ads, int $shop_id, int $now ): array {
		$out = [];
		foreach ( $ads->last_restarts( $shop_id, AdsLifecycle::STOPPED ) as $id => $at ) {
			$days = max( 0, intdiv( $now - $at, DAY_IN_SECONDS ) );
			if ( $days < AdsVerdict::CLOSED_FROM ) {
				$out[ $id ] = [
					'at'   => $at,
					'days' => $days,
					'same' => AdsLifecycle::same_settings( $ads->changes( $shop_id, $id, self::CHANGES ) ),
				];
			}
		}
		return $out;
	}

	/**
	 * Days a campaign has run with the settings it has now: since they changed, or since it ran again with new ones.
	 *
	 * @param int                                     $changed Last change of the bidding, 0 = none seen.
	 * @param array{at:int,days:int,same:bool}|null   $again   Row of restarts().
	 * @return int|null null = no change was ever seen.
	 */
	public static function settings_days( int $changed, ?array $again, int $now ): ?int {
		$at = max( $changed, $again && ! $again['same'] ? $again['at'] : 0 );
		return $at > 0 ? max( 0, intdiv( $now - $at, DAY_IN_SECONDS ) ) : null;
	}

	/**
	 * What the campaigns that run again or have new settings did before: their last 90 days, or everything when those are
	 * empty. The last days alone say nothing about them.
	 *
	 * @param array<int,array<string,mixed>>              $campaigns Campaigns.
	 * @param array<int,int>                              $changed   When the bidding last changed.
	 * @param array<int,array{at:int,days:int,same:bool}> $again     restarts().
	 * @return array<int,array{sum:array<string,int>,from:string,to:string,days:int}> days 0 = everything there is.
	 */
	private function past( array $campaigns, array $changed, array $again, string $today ): array {
		$ids = [];
		foreach ( $campaigns as $id => $campaign ) {
			$days = self::settings_days( (int) ( $changed[ $id ] ?? 0 ), $again[ $id ] ?? null, $this->now );
			if ( 'ongoing' === $campaign['status'] && ( isset( $again[ $id ] ) || ( null !== $days && $days < AdsVerdict::CLOSED_FROM ) ) ) {
				$ids[] = $id;
			}
		}
		$out   = [];
		$first = $ids ? $this->ads->coverage( $this->shop_id )['from'] : '';
		foreach ( '' !== $first ? [ ShopEconomics::DAYS, 0 ] : [] as $days ) {
			$from = $days ? AdsMetrics::shift( $today, -$days ) : $first;
			$to   = $days ? AdsMetrics::shift( $today, -1 ) : $today;
			$sums = count( $out ) < count( $ids ) ? $this->ads->totals( $this->shop_id, $from, $to ) : [];
			foreach ( $ids as $id ) {
				if ( ! isset( $out[ $id ] ) && ! empty( $sums[ $id ]['expense'] ) ) {
					$out[ $id ] = [
						'sum'  => $sums[ $id ] + array_fill_keys( AdsMetrics::FIELDS, 0 ),
						'from' => $from,
						'to'   => $to,
						'days' => $days,
					];
				}
			}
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
