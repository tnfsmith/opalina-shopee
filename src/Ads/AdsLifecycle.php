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

	/** Số lần đổi gần nhất đọc lại cho mỗi chiến dịch: Shopee tự nâng ngân sách ngày sale nên lịch sử dài. */
	const CHANGES = 80;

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
	 * Where a campaign stands with its settings. A trial starts when the ROAS target, the bidding or the product changes
	 * while it runs, or when it runs again after they changed during a rest; days at rest are not counted. Changing them
	 * again before a trial is over does not give the campaign a fresh start: it is still the same trial.
	 *
	 * @param array<int,array{changed_at:int|string,field:string,old_value:mixed,new_value?:mixed}> $changes Newest first, as AdsRepository::changes().
	 * @param int                                                                                   $start   When the campaign first ran.
	 * @return array<string,int|string|bool> What is known of: days_since_change (budget too), new_settings_days, trial_days and trial_changes
	 *         (settings changed more than once), restarted_days, same_settings, learning, settings_since (first day whose numbers all
	 *         belong to the settings of now), changed_at_rest.
	 */
	public static function facts( array $changes, string $status, int $start, int $now ): array {
		$past  = self::history( $changes, $status, $start );
		$chain = self::chain( $past, $now );
		$runs  = 'ongoing' === $status;
		$out   = [];
		$last  = $past['events'] ? (int) max( $past['events'] ) : 0;
		foreach ( $changes as $change ) {
			if ( 'budget' === $change['field'] || in_array( $change['field'], self::FRESH, true ) ) {
				$last = max( $last, (int) $change['changed_at'] );
				break;
			}
		}
		if ( $last > 0 && ! in_array( $status, self::STOPPED, true ) ) {
			$out['days_since_change'] = self::days( $now - $last );
		}
		$new   = $chain ? self::ran( $past['rests'], $chain['last'], $now ) : null;
		$trial = $chain ? self::ran( $past['rests'], $chain['first'], $now ) : null;
		if ( null !== $new && $new < AdsDiagnosis::CLOSED_FROM ) {
			$out['new_settings_days'] = $new;
			if ( $chain['count'] > 1 ) {
				$out['trial_days']    = $trial;
				$out['trial_changes'] = $chain['count'];
			}
		}
		$again = $runs && $past['restart'] > 0 ? self::days( $now - $past['restart'] ) : null;
		if ( null !== $again && $again < AdsDiagnosis::CLOSED_FROM ) {
			$out['restarted_days'] = $again;
			if ( ! $past['events'] || max( $past['events'] ) < $past['restart'] ) {
				$out['same_settings'] = true;
			}
		}
		if ( $runs && min( self::days( $now - $start ), $new ?? AdsDiagnosis::LEARNING_DAYS, $again ?? AdsDiagnosis::LEARNING_DAYS ) < AdsDiagnosis::LEARNING_DAYS ) {
			$out['learning'] = true;
		}
		// Đủ 21 ngày với cài đặt mới thì xét bằng số của chính nó; đổi mãi chưa yên thì xét cả đợt thử.
		if ( null !== $new && $trial >= AdsDiagnosis::CLOSED_FROM ) {
			$out['settings_since'] = AdsMetrics::shift( Time::format( $new >= AdsDiagnosis::CLOSED_FROM ? $chain['last'] : $chain['first'], 'Y-m-d' ), 1 );
		}
		if ( $past['changed_at_rest'] ) {
			$out['changed_at_rest'] = true;
		}
		return $out;
	}

	/**
	 * The history of a campaign read from its first change to its last.
	 *
	 * @param array<int,array{changed_at:int|string,field:string,old_value:mixed,new_value?:mixed}> $changes Newest first.
	 * @param int                                                                                   $start   When it first ran; what changed before is no change of settings.
	 * @return array{events:int[],restart:int,afresh:int,rests:array<int,array{0:int,1:int}>,changed_at_rest:bool} events: when it began
	 *         to run with new settings, oldest first; restart: when it last ran again; afresh: the same, but only after a long rest;
	 *         rests: from and to, the last one open when it rests now.
	 */
	private static function history( array $changes, string $status, int $start = 0 ): array {
		$list = array_reverse( $changes );
		usort(
			$list,
			static function ( array $a, array $b ): int {
				// Cùng một lần đồng bộ thấy cả hai: xét trạng thái trước, để biết cài đặt đổi lúc đang nghỉ hay đang chạy.
				return [ (int) $a['changed_at'], 'status' === $a['field'] ? 0 : 1 ] <=> [ (int) $b['changed_at'], 'status' === $b['field'] ? 0 : 1 ];
			}
		);
		$rests = in_array( $status, self::STOPPED, true );
		foreach ( $list as $change ) {
			if ( 'status' === $change['field'] ) {
				$rests = in_array( $change['old_value'], self::STOPPED, true );
				break;
			}
		}
		$out  = [
			'events'  => [],
			'restart' => 0,
			'afresh'  => 0,
			'rests'   => [],
		];
		$from = 0;
		$were = [];
		$are  = [];
		foreach ( $list as $change ) {
			$at = (int) $change['changed_at'];
			if ( 'status' === $change['field'] ) {
				$stops = in_array( $change['new_value'] ?? '', self::STOPPED, true );
				if ( $rests && ! $stops ) {
					$out['rests'][] = [ $from, $at ];
					$out['restart'] = $at;
					if ( $at - $from >= AdsDiagnosis::LEARNING_DAYS * DAY_IN_SECONDS ) {
						$out['afresh'] = $at;
					}
					if ( $were !== $are ) {
						$out['events'][] = $at;
					}
					$were = [];
					$are  = [];
				} elseif ( ! $rests && $stops ) {
					$from = $at;
				}
				$rests = $stops;
			} elseif ( in_array( $change['field'], self::FRESH, true ) ) {
				if ( $rests ) {
					$were                   += [ $change['field'] => (string) $change['old_value'] ];
					$are[ $change['field'] ] = (string) ( $change['new_value'] ?? '' );
				} elseif ( $at >= $start + DAY_IN_SECONDS ) { // Đổi ngay ngày đầu thì gần như mọi số đều là của cài đặt mới.
					$out['events'][] = $at;
				}
			}
		}
		if ( $rests ) {
			$out['rests'][] = [ $from, PHP_INT_MAX ];
		}
		$out['events'] = array_values( array_unique( $out['events'] ) );
		return $out + [ 'changed_at_rest' => $were !== $are ];
	}

	/**
	 * The changes that belong to one trial: each came before the one before it had its 21 days.
	 *
	 * @param array{events:int[],restart:int,afresh:int,rests:array<int,array{0:int,1:int}>,changed_at_rest:bool} $past history().
	 * @return array{first:int,last:int,count:int}|null null = the settings never changed.
	 */
	private static function chain( array $past, int $now ): ?array {
		$events = array_reverse( $past['events'] );
		if ( ! $events ) {
			return null;
		}
		$first = $events[0];
		$count = 1;
		foreach ( array_slice( $events, 1 ) as $at ) {
			if ( self::ran( $past['rests'], $at, $first ) >= AdsDiagnosis::CLOSED_FROM ) {
				break;
			}
			$first = $at;
			++$count;
		}
		return [
			'first' => $first,
			'last'  => min( $now, $events[0] ),
			'count' => $count,
		];
	}

	/**
	 * Days a campaign really ran between two moments.
	 *
	 * @param array<int,array{0:int,1:int}> $rests From and to of each rest.
	 */
	private static function ran( array $rests, int $from, int $to ): int {
		$sum = $to - $from;
		foreach ( $rests as [ $begin, $end ] ) {
			$sum -= max( 0, min( $to, $end ) - max( $from, $begin ) );
		}
		return self::days( $sum );
	}

	private static function days( int $seconds ): int {
		return max( 0, intdiv( $seconds, DAY_IN_SECONDS ) );
	}

	/**
	 * Money spent since the last order, counted afresh when a trial of new settings began or a campaign ran again after at
	 * least a week of rest: what the emergency stop is measured by. Changing the settings again during a trial does not start
	 * the count again, nor does a short pause or a new budget, which only changes how fast the money goes. The day of that order or change is left out, for
	 * part of its money came before. Orders of the product itself that were all cancelled are no orders.
	 *
	 * @param array<string,array<string,int>>                                                       $days    Every day, oldest first.
	 * @param array<int,array{changed_at:int|string,field:string,old_value:mixed,new_value?:mixed}> $changes Newest first.
	 * @param array<string,array{placed:int,kept:int}>                                              $orders  Queries::order_days() of the product, [] = several products or not known.
	 * @return array{from:string,spent:int,cancelled?:int}|array{} cancelled: orders Shopee shows since then; [] = no day at all.
	 */
	public static function without_orders( array $days, array $changes = [], array $orders = [], string $status = 'ongoing' ): array {
		if ( ! $days ) {
			return [];
		}
		$from  = (string) array_key_first( $days );
		$past  = self::history( $changes, $status, Time::day_range( $from, $from )[0] );
		$chain = self::chain( $past, PHP_INT_MAX );
		$start = max( $past['afresh'], $chain['first'] ?? 0 );
		if ( $start > 0 ) {
			$from = max( $from, AdsMetrics::shift( Time::format( $start, 'Y-m-d' ), 1 ) );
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
