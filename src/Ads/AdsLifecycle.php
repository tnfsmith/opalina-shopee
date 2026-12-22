<?php
/**
 * The whole life of a campaign, from its first day with numbers (pure functions): totals, how the first weeks compare
 * with the last ones, the best and worst week, sale days against other days, and each stretch between two changes of
 * its settings. Looking only at the last weeks hides why a campaign stopped paying.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsLifecycle {

	/** Số tuần gần nhất đưa cho AI. */
	const WEEKS = 26;

	/** Số giai đoạn gần nhất đưa cho AI. */
	const PHASES = 12;

	/** Tuần tiêu ít hơn chừng này đồng không xét tốt nhất, tệ nhất. */
	const WEEK_FLOOR = 50000;

	/** Đổi những cài đặt này là quảng cáo chạy kiểu khác, mốc dừng khẩn đếm lại từ đầu. */
	const FRESH = [ 'roas_target', 'bidding', 'items' ];

	/** Từ các trạng thái này mà đổi khác đi thì chiến dịch chạy lại, mốc dừng khẩn cũng đếm lại từ đầu. */
	const STOPPED = [ 'paused', 'ended', 'closed' ];

	/**
	 * @param array<string,array<string,int>>                                                      $days    Y-m-d => AdsMetrics::FIELDS in minor units, oldest first.
	 * @param array<int,array{changed_at:int|string,field:string,old_value:mixed,new_value:mixed}> $changes Newest first, as AdsRepository::changes().
	 * @return array{lifetime:array<string,mixed>,weeks:array<string,array<string,int|float>>,phases:array<int,array<string,mixed>>}
	 */
	public static function read( array $days, array $changes = [] ): array {
		$spent = array_filter(
			$days,
			static function ( array $row ): bool {
				return $row['expense'] > 0 || $row['orders'] > 0;
			}
		);
		if ( ! $spent ) {
			return [
				'lifetime' => [],
				'weeks'    => [],
				'phases'   => [],
			];
		}
		$all   = self::sum( $spent );
		$weeks = [];
		foreach ( $spent as $day => $row ) {
			$weeks[ self::monday( (string) $day ) ][] = $row;
		}
		$weeks = array_map( [ self::class, 'sum' ], $weeks );
		$sale  = [];
		$other = [];
		foreach ( $spent as $day => $row ) {
			if ( '' !== AdsCalendar::sale_day( (string) $day ) ) {
				$sale[] = $row;
			} else {
				$other[] = $row;
			}
		}
		$lifetime = [
			'first_day'       => (string) array_key_first( $spent ),
			'last_day'        => (string) array_key_last( $spent ),
			'days_with_spend' => count( $spent ),
			'weeks_run'       => count( $weeks ),
		] + self::numbers( $all );
		if ( count( $weeks ) >= 8 ) {
			$lifetime['first_4_weeks'] = self::numbers( self::sum( array_slice( $weeks, 0, 4 ) ) );
			$lifetime['last_4_weeks']  = self::numbers( self::sum( array_slice( $weeks, -4 ) ) );
		}
		$judged = array_filter(
			$weeks,
			static function ( array $week ): bool {
				return $week['expense'] >= self::WEEK_FLOOR * 100;
			}
		);
		if ( count( $judged ) >= 2 ) {
			uasort(
				$judged,
				static function ( array $a, array $b ): int {
					return self::roas( $b ) <=> self::roas( $a );
				}
			);
			$lifetime['best_week']  = [ 'week' => (string) array_key_first( $judged ) ] + self::numbers( (array) reset( $judged ) );
			$lifetime['worst_week'] = [ 'week' => (string) array_key_last( $judged ) ] + self::numbers( (array) end( $judged ) );
		}
		if ( $sale && $other ) {
			$lifetime['sale_days']  = [ 'days' => count( $sale ) ] + self::numbers( self::sum( $sale ) );
			$lifetime['other_days'] = [ 'days' => count( $other ) ] + self::numbers( self::sum( $other ) );
		}
		$out = [];
		foreach ( array_slice( $weeks, -self::WEEKS, null, true ) as $week => $sum ) {
			$out[ $week ] = self::numbers( $sum, false );
		}
		return [
			'lifetime' => $lifetime,
			'weeks'    => $out,
			'phases'   => self::phases( $spent, $changes ),
		];
	}

	/**
	 * Stretches between two changes of the settings, with what changed at the start of each.
	 *
	 * @param array<string,array<string,int>>                                                      $days    Days with numbers.
	 * @param array<int,array{changed_at:int|string,field:string,old_value:mixed,new_value:mixed}> $changes Newest first.
	 * @return array<int,array<string,mixed>> Oldest first.
	 */
	public static function phases( array $days, array $changes ): array {
		$starts = [];
		foreach ( array_reverse( $changes ) as $change ) {
			$day              = Time::format( (int) $change['changed_at'], 'Y-m-d' );
			$starts[ $day ][] = $change['field'] . ' ' . self::setting( $change['field'], $change['old_value'] ) . ' → ' . self::setting( $change['field'], $change['new_value'] );
		}
		if ( ! $starts || ! $days ) {
			return [];
		}
		$last  = (string) array_key_first( $days );
		$parts = [
			[
				'from' => $last,
				'to'   => $last,
				'what' => [ 'bắt đầu' ],
				'rows' => [],
			],
		];
		foreach ( $days as $day => $row ) {
			$day = (string) $day;
			foreach ( $starts as $at => $list ) {
				if ( $at > $last && $at <= $day ) {
					$parts[] = [
						'from' => $day,
						'to'   => $day,
						'what' => $list,
						'rows' => [],
					];
				}
			}
			$i                     = count( $parts ) - 1;
			$parts[ $i ]['rows'][] = $row;
			$parts[ $i ]['to']     = $day;
			$last                  = $day;
		}
		$out = [];
		foreach ( $parts as $part ) {
			if ( $part['rows'] ) {
				$out[] = [
					'from'    => $part['from'],
					'to'      => $part['to'],
					'started' => implode( '; ', $part['what'] ),
				] + self::numbers( self::sum( $part['rows'] ) );
			}
		}
		return array_slice( $out, -self::PHASES );
	}

	/**
	 * Money spent since the last order, counted afresh when the way the ad bids changed or a stopped campaign ran again: what
	 * the emergency stop is measured by. The day of that order or change is left out, for part of its money came before.
	 * A new budget does not start the count again: it only changes how fast the money goes. Orders of the product itself
	 * that were all cancelled are no orders.
	 *
	 * @param array<string,array<string,int>>                                                      $days    Every day, oldest first.
	 * @param array<int,array{changed_at:int|string,field:string,old_value:mixed,new_value:mixed}> $changes Newest first.
	 * @param array<string,array{placed:int,kept:int}>                                             $orders  Queries::order_days() of the product, [] = several products or not known.
	 * @return array{from:string,spent:int,cancelled?:int}|array{} cancelled: orders Shopee shows since then; [] = no day at all.
	 */
	public static function without_orders( array $days, array $changes = [], array $orders = [] ): array {
		if ( ! $days ) {
			return [];
		}
		$from = (string) array_key_first( $days );
		foreach ( $changes as $change ) {
			if ( in_array( $change['field'], self::FRESH, true ) || ( 'status' === $change['field'] && in_array( $change['old_value'], self::STOPPED, true ) ) ) {
				$from = max( $from, AdsMetrics::shift( Time::format( (int) $change['changed_at'], 'Y-m-d' ), 1 ) );
				break;
			}
		}
		foreach ( $days as $day => $row ) {
			$days[ $day ]['kept'] = AdsMetrics::kept( $row, $orders, (string) $day, (string) $day )['orders'] ?? 0;
			if ( $days[ $day ]['kept'] > 0 ) {
				$from = max( $from, AdsMetrics::shift( (string) $day, 1 ) );
			}
		}
		$spent     = 0;
		$cancelled = 0;
		foreach ( $days as $day => $row ) {
			if ( (string) $day >= $from ) {
				$spent     += (int) ( $row['expense'] ?? 0 );
				$cancelled += (int) ( $row['orders'] ?? 0 ) - $row['kept'];
			}
		}
		return [
			'from'  => $from,
			'spent' => (int) round( $spent / 100 ),
		] + ( $cancelled > 0 ? [ 'cancelled' => $cancelled ] : [] );
	}

	/**
	 * Does a campaign that ran again after a rest run with the settings it had before? Then what it earned before still
	 * says what to expect; with another ROAS target, bidding or product it does not. A budget alone changes nothing.
	 *
	 * @param array<int,array{changed_at:int|string,field:string,old_value:mixed,new_value:mixed}> $changes Newest first.
	 */
	public static function same_settings( array $changes ): bool {
		$since = null;
		foreach ( $changes as $change ) {
			if ( 'status' !== $change['field'] ) {
				continue;
			}
			$rested = in_array( $change['old_value'], self::STOPPED, true );
			if ( null !== $since || $rested ) {
				$since = (int) $change['changed_at']; // Lần chạy lại, rồi lùi dần về lúc bắt đầu nghỉ: đổi cài đặt trong lúc nghỉ cũng là cài đặt mới.
			}
			if ( null !== $since && ! $rested ) {
				break;
			}
		}
		foreach ( $changes as $change ) {
			if ( null !== $since && (int) $change['changed_at'] >= $since && in_array( $change['field'], self::FRESH, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * What a campaign was allowed to spend in a stretch of days, each day with the budget it had when that day ended.
	 *
	 * @param int                                                                                  $budget  Daily budget now, minor units.
	 * @param array<int,array{changed_at:int|string,field:string,old_value:mixed,new_value:mixed}> $changes Newest first.
	 * @return int Minor units, 0 = there was no limit on some day.
	 */
	public static function budget_between( int $budget, array $changes, string $from, string $to ): int {
		$edits = array_values(
			array_filter(
				$changes,
				static function ( array $change ): bool {
					return 'budget' === $change['field'];
				}
			)
		);
		$sum   = 0;
		for ( $day = $to; $day >= $from; $day = AdsMetrics::shift( $day, -1 ) ) {
			while ( $edits && Time::format( (int) $edits[0]['changed_at'], 'Y-m-d' ) > $day ) {
				$budget = (int) array_shift( $edits )['old_value'];
			}
			if ( $budget < 1 ) {
				return 0;
			}
			$sum += $budget;
		}
		return $sum;
	}

	/**
	 * A setting as it reads in a sentence.
	 *
	 * @param mixed $value Value kept in the change history.
	 */
	private static function setting( string $field, $value ): string {
		if ( 'budget' === $field ) {
			return Money::number( (int) $value / 100 );
		}
		return 'roas_target' === $field && is_numeric( $value ) ? Money::number( (float) $value ) : (string) $value;
	}

	/**
	 * @param array<int|string,array<string,int>> $rows Rows of AdsMetrics::FIELDS.
	 * @return array<string,int>
	 */
	private static function sum( array $rows ): array {
		$out = array_fill_keys( AdsMetrics::FIELDS, 0 );
		foreach ( $rows as $row ) {
			foreach ( AdsMetrics::FIELDS as $field ) {
				$out[ $field ] += (int) ( $row[ $field ] ?? 0 );
			}
		}
		return $out;
	}

	/**
	 * @param array<string,int> $sum Sums in minor units.
	 * @return array<string,int|float>
	 */
	private static function numbers( array $sum, bool $rates = true ): array {
		$out = [
			'spent'  => (int) round( $sum['expense'] / 100 ),
			'sales'  => (int) round( $sum['gmv'] / 100 ),
			'orders' => (int) $sum['orders'],
			'roas'   => round( self::roas( $sum ), 2 ),
		];
		if ( $rates && $sum['clicks'] > 0 ) {
			$out['clicks']     = (int) $sum['clicks'];
			$out['ctr']        = $sum['views'] > 0 ? round( $sum['clicks'] * 100 / $sum['views'], 2 ) : null;
			$out['order_rate'] = round( $sum['orders'] * 100 / $sum['clicks'], 2 );
		}
		return array_filter(
			$out,
			static function ( $value ): bool {
				return null !== $value;
			}
		);
	}

	/**
	 * @param array<string,int> $sum Sums.
	 */
	private static function roas( array $sum ): float {
		return $sum['expense'] > 0 ? $sum['gmv'] / $sum['expense'] : 0.0;
	}

	private static function monday( string $day ): string {
		return AdsMetrics::shift( $day, 1 - (int) gmdate( 'N', (int) strtotime( $day . ' 12:00:00 UTC' ) ) );
	}
}
