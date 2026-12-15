<?php
/**
 * Accounting ledger: closes each local day once and freezes what was sent to
 * accounting, so a day's invoice report never changes afterwards.
 *
 * Closing day D (only after the order and return syncs have passed the end of
 * D) records:
 * - invoice: every purchase created from the start date up to the end of D
 *   that has not been invoiced yet (late payments therefore land on the day
 *   they are closed);
 * - cancel / failed_delivery: invoiced orders now CANCELLED (and, from the
 *   start date on, cancelled purchases older than the ledger, marked as
 *   "outside the ledger");
 * - return: ACCEPTED returns of invoiced orders (and of older orders, marked).
 *
 * Days are closed in order, one after another, from the start date. The start
 * date can be moved earlier at any time (the books then reach back to older
 * days, which are closed in order before newer ones are left open); it cannot
 * be moved later once a day is closed.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Accounting;

use Opalina\ShopeeSync\Db\OrderRepository;
use Opalina\ShopeeSync\Db\ReturnRepository;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\StateStore;

defined( 'ABSPATH' ) || exit;

final class Ledger {

	/** Ngày bắt đầu sổ của từng shop: [shop_id => Y-m-d]. */
	const START_OPTION = 'opl_shopee_accounting_start';

	/** Số ngày tối đa chốt trong một lượt. */
	const MAX_DAYS_PER_RUN = 31;

	const STATUS_CLOSED       = 'closed';
	const STATUS_OPEN         = 'open';
	const STATUS_BEFORE_START = 'before_start';
	const STATUS_FUTURE       = 'future';

	/** @var int */
	private $shop_id;

	/** @var string Môi trường đang kết nối của shop ('' nếu shop không còn kết nối). */
	private $env;

	/** @var StateStore */
	private $state;

	/** @var Lock */
	private $lock;

	/** @var Logger */
	private $log;

	public function __construct( int $shop_id, string $env, StateStore $state, Lock $lock, Logger $log ) {
		$this->shop_id = $shop_id;
		$this->env     = $env;
		$this->state   = $state;
		$this->lock    = $lock;
		$this->log     = $log;
	}

	public function shop_id(): int {
		return $this->shop_id;
	}

	public function can_close(): bool {
		return '' !== $this->env && $this->shop_id > 0;
	}

	/* ---------------------------------------------------------------------
	 * Dates
	 * ------------------------------------------------------------------ */

	public static function today(): string {
		return ( new \DateTimeImmutable( 'now', Time::tz() ) )->format( 'Y-m-d' );
	}

	public static function shift( string $date, int $days ): string {
		$d = Time::parse_date( $date );
		if ( ! $d ) {
			return $date;
		}
		return $d->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * @return array{0:int,1:int} First and last second of a local day.
	 * @throws SyncException When the date is invalid.
	 */
	public static function bounds( string $date ): array {
		return Time::day_range( $date, $date );
	}

	/**
	 * First day of the ledger. The first time it is needed it is set to the first day of the current month, so the
	 * books hold the month's older days too; it can be moved earlier at any time (set_start_date()).
	 */
	public function start_date(): string {
		$all  = get_option( self::START_OPTION, [] );
		$all  = is_array( $all ) ? $all : [];
		$date = (string) ( $all[ $this->shop_id ] ?? '' );
		if ( Time::parse_date( $date ) ) {
			return $date;
		}
		$date                  = self::month_start();
		$all[ $this->shop_id ] = $date;
		update_option( self::START_OPTION, $all, false );
		return $date;
	}

	/** First day of the current month (site time zone). */
	public static function month_start(): string {
		return ( new \DateTimeImmutable( 'now', Time::tz() ) )->format( 'Y-m-01' );
	}

	/**
	 * Move the start date. Earlier is always allowed: the older days are closed in order, before the next open day.
	 * Later is only allowed while no day is closed.
	 *
	 * @throws SyncException When the start date cannot be changed.
	 */
	public function set_start_date( string $date ): void {
		if ( ! Time::parse_date( $date ) || $date > self::today() ) {
			throw new SyncException( 'Ngày bắt đầu không hợp lệ (không được sau hôm nay).' );
		}
		$floor = $this->history_floor();
		if ( null !== $floor && self::bounds( $date )[0] <= $floor['to'] ) {
			// Khoảng bị bỏ có thể kết thúc giữa ngày: ngày đó cũng thiếu đơn, nên sổ bắt đầu từ ngày hôm sau.
			$from = self::shift( Time::format( $floor['to'], 'Y-m-d' ), 1 );
			throw new SyncException( 'Shopee không trả đủ lịch sử ' . $floor['label'] . ' đến ngày ' . Time::format( $floor['to'], 'd/m/Y' ) . ', nên sổ chỉ bắt đầu được từ ngày ' . Time::format( self::bounds( $from )[0], 'd/m/Y' ) . ' (các ngày cũ hơn sẽ thiếu đơn).' );
		}
		$first = $this->first_closed();
		if ( null !== $first && $date > $this->start_date() ) {
			throw new SyncException( 'Sổ đã chốt từ ngày ' . Time::format( self::bounds( $first )[0], 'd/m/Y' ) . ' nên chỉ lùi được ngày bắt đầu về trước, không dời về sau.' );
		}
		$all                   = get_option( self::START_OPTION, [] );
		$all                   = is_array( $all ) ? $all : [];
		$all[ $this->shop_id ] = $date;
		update_option( self::START_OPTION, $all, false );
	}

	/* ---------------------------------------------------------------------
	 * Closings
	 * ------------------------------------------------------------------ */

	/**
	 * Where Shopee stopped giving history: the backfill of orders or returns ended because Shopee refused older
	 * windows. `rejected_to` (Unix time) is the end of the first refused window, so nothing at or before it came; the
	 * later of the two jobs counts. null when no backfill stopped that way, or it did not record where.
	 *
	 * @return array{to:int,label:string}|null
	 */
	public function history_floor(): ?array {
		$floor = null;
		foreach ( [
			'orders'  => 'đơn hàng',
			'returns' => 'trả hàng',
		] as $job => $label ) {
			$back = $this->state->get( $this->env, $this->shop_id, $job . '_backfill' );
			$to   = (int) ( $back['rejected_to'] ?? 0 );
			if ( ! empty( $back['done'] ) && $to > 0 && ( null === $floor || $to > $floor['to'] ) ) {
				$floor = [
					'to'    => $to,
					'label' => $label,
				];
			}
		}
		return $floor;
	}

	/**
	 * Why the history may be short: the stop reason of a backfill Shopee ended by refusing older windows.
	 *
	 * @return string[]
	 */
	public function history_stops(): array {
		$out = [];
		foreach ( [ 'orders', 'returns' ] as $job ) {
			$back   = $this->state->get( $this->env, $this->shop_id, $job . '_backfill' );
			$reason = (string) ( $back['stop_reason'] ?? '' );
			if ( ! empty( $back['done'] ) && 0 === strpos( $reason, 'Shopee không trả dữ liệu trước' ) ) {
				$out[] = ( 'orders' === $job ? 'Đơn hàng: ' : 'Trả hàng: ' ) . $reason;
			}
		}
		return $out;
	}

	public function last_closed(): ?string {
		global $wpdb;
		$c    = Tables::name( 'closings' );
		$date = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(report_date) FROM {$c} WHERE shop_id = %d", $this->shop_id ) );
		return is_string( $date ) && '' !== $date ? $date : null;
	}

	public function first_closed(): ?string {
		global $wpdb;
		$c    = Tables::name( 'closings' );
		$date = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(report_date) FROM {$c} WHERE shop_id = %d", $this->shop_id ) );
		return is_string( $date ) && '' !== $date ? $date : null;
	}

	/**
	 * The first day from the start date that is not closed yet. After the start date has been moved earlier this is
	 * an older day, before the days already closed.
	 */
	public function next_to_close(): string {
		global $wpdb;
		$c     = Tables::name( 'closings' );
		$start = $this->start_date();
		$dates = (array) $wpdb->get_col( $wpdb->prepare( "SELECT report_date FROM {$c} WHERE shop_id = %d AND report_date >= %s ORDER BY report_date", $this->shop_id, $start ) );
		$day   = $start;
		foreach ( $dates as $date ) {
			if ( (string) $date !== $day ) {
				break;
			}
			$day = self::shift( $day, 1 );
		}
		return $day;
	}

	/** Every day from the start date up to this one is closed (null when the start date is not closed). */
	public function closed_through(): ?string {
		$next = $this->next_to_close();
		return $next > $this->start_date() ? self::shift( $next, -1 ) : null;
	}

	/**
	 * @return array{report_date:string,closed_at:int,closed_by:int,summary:array<string,mixed>}|null
	 */
	public function closing( string $date ): ?array {
		$rows = $this->closings( $date, $date );
		return $rows[ $date ] ?? null;
	}

	/**
	 * @return array<string,array{report_date:string,closed_at:int,closed_by:int,summary:array<string,mixed>}>
	 */
	public function closings( string $from, string $to ): array {
		global $wpdb;
		$c    = Tables::name( 'closings' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT report_date, closed_at, closed_by, summary FROM {$c} WHERE shop_id = %d AND report_date BETWEEN %s AND %s ORDER BY report_date", $this->shop_id, $from, $to ),
			ARRAY_A
		);
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$summary                    = json_decode( (string) $row['summary'], true );
			$out[ $row['report_date'] ] = [
				'report_date' => (string) $row['report_date'],
				'closed_at'   => (int) $row['closed_at'],
				'closed_by'   => (int) $row['closed_by'],
				'summary'     => is_array( $summary ) ? $summary : [],
			];
		}
		return $out;
	}

	/**
	 * Why $date cannot be closed yet ('' when it can).
	 */
	public function readiness( string $date ): string {
		if ( ! $this->can_close() ) {
			return 'Shop này không còn kết nối hoặc đồng bộ đang dừng, nên chưa chốt sổ được.';
		}
		if ( $date >= self::today() ) {
			return 'Ngày chưa kết thúc.';
		}
		try {
			[ , $end ]    = self::bounds( $date );
			[ $start_ts ] = self::bounds( $this->start_date() );
		} catch ( SyncException $e ) {
			return $e->getMessage();
		}
		foreach ( [
			'orders'  => 'đơn hàng',
			'returns' => 'trả hàng',
		] as $job => $label ) {
			$inc = $this->state->get( $this->env, $this->shop_id, $job . '_incremental' );
			$to  = (int) ( $inc['last_to'] ?? 0 );
			if ( $to < $end ) {
				return 'Dữ liệu ' . $label . ' mới đồng bộ đến ' . ( $to ? Time::format( $to ) : '(chưa chạy)' ) . '.';
			}
			$back = $this->state->get( $this->env, $this->shop_id, $job . '_backfill' );
			if ( empty( $back['done'] ) && (int) ( $back['window_to'] ?? PHP_INT_MAX ) > $start_ts ) {
				return 'Lịch sử ' . $label . ' chưa tải tới ngày bắt đầu sổ.';
			}
		}
		$waiting = $this->escrow_waiting( $start_ts, $end );
		if ( $waiting > 0 ) {
			return 'Còn ' . $waiting . ' đơn chờ dữ liệu escrow từ Shopee (giá theo báo cáo đơn hàng của Shopee).';
		}
		$details = $this->return_details_waiting( $start_ts, $end );
		if ( $details > 0 ) {
			return 'Còn ' . $details . ' yêu cầu trả hàng chờ chi tiết từ Shopee (sản phẩm và tiền hoàn của từng dòng).';
		}
		return '';
	}

	/**
	 * How far orders and returns have come from Shopee (Unix time), null when the job has not run.
	 *
	 * @return array{orders:int|null,returns:int|null}
	 */
	public function synced_to(): array {
		$to = [];
		foreach ( [ 'orders', 'returns' ] as $job ) {
			$inc        = $this->state->get( $this->env, $this->shop_id, $job . '_incremental' );
			$last       = (int) ( $inc['last_to'] ?? 0 );
			$to[ $job ] = $last > 0 ? $last : null;
		}
		return [
			'orders'  => $to['orders'],
			'returns' => $to['returns'],
		];
	}

	/**
	 * Bought orders, not yet invoiced, whose escrow (Shopee's item prices, the source of the Seller Center order
	 * report) has not come while Shopee may still give it. A day waits for them so its invoice lines carry Shopee's
	 * prices; after OrderRepository::MAX_ESCROW_ATTEMPTS failures the order's own prices are used. Attempts are counted
	 * at most once an hour (once every 6 hours for passing errors such as rate limits), so that is about 4 hours of
	 * lasting errors, or about a day of passing ones, never a few minutes of retries.
	 */
	private function escrow_waiting( int $from, int $until ): int {
		global $wpdb;
		$o   = Tables::name( 'orders' );
		$oi  = Tables::name( 'order_income' );
		$l   = Tables::name( 'ledger' );
		$ex  = "'" . implode( "','", Rules::NOT_PURCHASED ) . "'";
		$sql = "SELECT COUNT(*) FROM {$o} o
			LEFT JOIN {$oi} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
			LEFT JOIN {$l} l ON l.shop_id = o.shop_id AND l.event = %s AND l.order_sn = o.order_sn AND l.ref_sn = ''
			WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status NOT IN ({$ex}) AND o.order_status <> ''
			AND i.id IS NULL AND l.id IS NULL AND o.escrow_dirty = 1 AND o.escrow_attempts < %d";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, Rules::INVOICE, $this->shop_id, $from, $until, OrderRepository::MAX_ESCROW_ATTEMPTS ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ chứa tên bảng và hằng số.
	}

	/**
	 * Close every unclosed day up to $date, in order.
	 *
	 * @return array{closed:string[],blocked:string,reason:string}
	 * @throws SyncException When another closing is running.
	 */
	public function close_until( string $date, int $user_id = 0, int $max_days = self::MAX_DAYS_PER_RUN ): array {
		if ( ! $this->lock->acquire( 'accounting_' . $this->shop_id, 600 ) ) {
			throw new SyncException( 'Đang có một lượt chốt sổ khác chạy. Thử lại sau ít phút.' );
		}
		$closed  = [];
		$blocked = '';
		$reason  = '';
		try {
			$left = $max_days;
			while ( $left > 0 ) {
				// Ngày chưa chốt đầu tiên: sau khi lùi ngày bắt đầu sổ, các ngày cũ được chốt trước.
				$day = $this->next_to_close();
				if ( $day > $date ) {
					break;
				}
				$why = $this->readiness( $day );
				if ( '' !== $why ) {
					$blocked = $day;
					$reason  = $why;
					break;
				}
				$this->close_day( $day, $user_id );
				$closed[] = $day;
				--$left;
			}
		} finally {
			$this->lock->release( 'accounting_' . $this->shop_id );
		}
		if ( $closed ) {
			// Báo n8n (CloseWebhook) sau khi đã nhả khóa: bên nhận có thể gọi API bot ngay.
			// Tên hook phải trùng CloseWebhook::HOOK (viết thẳng để PHPCS kiểm tra tiền tố).
			do_action( 'opl_shopee_days_closed', $closed, $this->shop_id, $this->closed_through() );
		}
		return [
			'closed'  => $closed,
			'blocked' => $blocked,
			'reason'  => $reason,
		];
	}

	/** Background job: close every finished day that is ready. */
	public function auto_close(): bool {
		if ( ! $this->can_close() ) {
			return true;
		}
		$result = $this->close_until( self::shift( self::today(), -1 ) );
		// Chưa xong chỉ khi còn ngày tồn đọng; nếu dữ liệu chưa sẵn sàng thì chờ lượt định kỳ sau.
		return '' !== $result['blocked'] || count( $result['closed'] ) < self::MAX_DAYS_PER_RUN;
	}

	/**
	 * @throws SyncException On invalid dates.
	 */
	private function close_day( string $date, int $user_id ): void {
		[ , $end ] = self::bounds( $date );
		$events    = $this->collect( $end, false );
		$now       = time();
		foreach ( $events as $e ) {
			self::insert_ignore(
				'ledger',
				[
					'shop_id'      => $this->shop_id,
					'report_date'  => $date,
					'event'        => $e['event'],
					'order_sn'     => $e['order_sn'],
					'ref_sn'       => $e['ref_sn'],
					'event_time'   => $e['event_time'],
					'amount'       => $e['amount'],
					'invoice_date' => $e['invoice_date'],
					'detail'       => (string) wp_json_encode( $e['detail'] ),
					'created_at'   => $now,
				]
			);
		}
		$summary = self::summarize( $this->events( $date ) );
		self::insert_ignore(
			'closings',
			[
				'shop_id'     => $this->shop_id,
				'report_date' => $date,
				'closed_at'   => $now,
				'closed_by'   => $user_id,
				'summary'     => (string) wp_json_encode( $summary ),
			]
		);
		$this->log->info(
			'accounting',
			sprintf(
				'Đã chốt sổ ngày %s: %d đơn xuất HĐ, %d hủy, %d giao thất bại, %d trả hàng.',
				Time::format( $end, 'd/m/Y' ),
				$summary[ Rules::INVOICE ]['count'],
				$summary[ Rules::CANCEL ]['count'],
				$summary[ Rules::FAILED ]['count'],
				$summary[ Rules::REFUND ]['count']
			)
		);
	}

	/**
	 * INSERT IGNORE one row; null values are written as SQL NULL.
	 *
	 * @param array<string,int|string|null> $row Column => value.
	 */
	private static function insert_ignore( string $table, array $row ): void {
		global $wpdb;
		$name   = Tables::name( $table );
		$cols   = [];
		$marks  = [];
		$values = [];
		foreach ( $row as $col => $value ) {
			$cols[] = $col;
			if ( null === $value ) {
				$marks[] = 'NULL';
				continue;
			}
			$marks[]  = is_int( $value ) ? '%d' : '%s';
			$values[] = $value;
		}
		$sql = "INSERT IGNORE INTO {$name} (" . implode( ', ', $cols ) . ') VALUES (' . implode( ', ', $marks ) . ')';
		$wpdb->query( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- cột cố định, giá trị qua placeholder.
	}

	/* ---------------------------------------------------------------------
	 * Report data
	 * ------------------------------------------------------------------ */

	/**
	 * Everything needed to show / export one day.
	 *
	 * A day not closed yet is counted when asked (provisional). The next day to close is counted by the closing rules
	 * up to now, so its provisional report is what closing it now would freeze, late payments of older orders
	 * included. A later day, while an earlier one is still open, only shows what happened during the day itself.
	 *
	 * @return array{date:string,status:string,provisional:bool,reason:string,closed_at:int,closed_by:int,start_date:string,events:array<int,array<string,mixed>>,summary:array<string,array{count:int,amount:int}>}
	 * @throws SyncException When the date is invalid.
	 */
	public function day_report( string $date ): array {
		[ $from, $end ] = self::bounds( $date );
		$start          = $this->start_date();
		$report         = [
			'date'        => $date,
			'status'      => self::STATUS_OPEN,
			'provisional' => false,
			'reason'      => '',
			'closed_at'   => 0,
			'closed_by'   => 0,
			'start_date'  => $start,
			'events'      => [],
			'summary'     => self::summarize( [] ),
		];
		$closing        = $this->closing( $date );
		if ( $closing ) {
			$report['status']    = self::STATUS_CLOSED;
			$report['closed_at'] = $closing['closed_at'];
			$report['closed_by'] = $closing['closed_by'];
			$report['events']    = $this->with_orders( $this->events( $date ) );
			$report['summary']   = self::summarize( $report['events'] );
			return $report;
		}
		if ( $date < $start ) {
			$report['status'] = self::STATUS_BEFORE_START;
			$report['reason'] = 'Ngày này trước ngày bắt đầu sổ kế toán (' . Time::format( self::bounds( $start )[0], 'd/m/Y' ) . ').';
			return $report;
		}
		if ( $date > self::today() ) {
			$report['status'] = self::STATUS_FUTURE;
			$report['reason'] = 'Ngày chưa tới.';
			return $report;
		}
		$report['provisional'] = true;
		$report['reason']      = $date === self::today() ? 'Ngày chưa kết thúc: số liệu tạm tính đến hiện tại.' : $this->readiness( $date );
		if ( '' === $report['reason'] ) {
			$report['reason'] = 'Chưa chốt sổ: số liệu tạm tính.';
		}
		$until             = min( $end, time() );
		$events            = $date === $this->next_to_close() ? $this->collect( $until, false ) : $this->collect( $until, true, $from );
		$report['events']  = $this->with_orders( $events );
		$report['summary'] = self::summarize( $report['events'] );
		return $report;
	}

	/**
	 * Frozen events of a closed day.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function events( string $date ): array {
		global $wpdb;
		$l    = Tables::name( 'ledger' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT event, order_sn, ref_sn, event_time, amount, invoice_date, detail FROM {$l} WHERE shop_id = %d AND report_date = %s ORDER BY FIELD(event, 'invoice', 'cancel', 'failed_delivery', 'return'), event_time, id", $this->shop_id, $date ),
			ARRAY_A
		);
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$detail = json_decode( (string) $row['detail'], true );
			$out[]  = [
				'event'        => (string) $row['event'],
				'order_sn'     => (string) $row['order_sn'],
				'ref_sn'       => (string) $row['ref_sn'],
				'event_time'   => (int) $row['event_time'],
				'amount'       => null === $row['amount'] ? null : (int) $row['amount'],
				'invoice_date' => null === $row['invoice_date'] ? null : (string) $row['invoice_date'],
				'detail'       => is_array( $detail ) ? $detail : [],
			];
		}
		return $out;
	}

	/**
	 * Per-day counts for a range (closed days from the ledger).
	 *
	 * @return array<int,array{date:string,status:string,closed_at:int,summary:array<string,mixed>}>
	 * @throws SyncException When the range is invalid.
	 */
	public function days( string $from, string $to ): array {
		Time::day_range( $from, $to );
		$closings = $this->closings( $from, $to );
		$start    = $this->start_date();
		$today    = self::today();
		$out      = [];
		for ( $day = $from; $day <= $to; $day = self::shift( $day, 1 ) ) {
			$closing = $closings[ $day ] ?? null;
			$status  = $closing ? self::STATUS_CLOSED : ( $day < $start ? self::STATUS_BEFORE_START : ( $day > $today ? self::STATUS_FUTURE : self::STATUS_OPEN ) );
			$out[]   = [
				'date'      => $day,
				'status'    => $status,
				'closed_at' => $closing ? $closing['closed_at'] : 0,
				'summary'   => $closing ? $closing['summary'] : [],
			];
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<string,array{count:int,amount:int}>
	 */
	public static function summarize( array $events ): array {
		$out = [];
		foreach ( Rules::EVENTS as $event ) {
			$out[ $event ] = [
				'count'  => 0,
				'amount' => 0,
			];
		}
		foreach ( $events as $e ) {
			$type = (string) ( $e['event'] ?? '' );
			if ( ! isset( $out[ $type ] ) ) {
				continue;
			}
			++$out[ $type ]['count'];
			$out[ $type ]['amount'] += (int) ( $e['amount'] ?? 0 );
		}
		return $out;
	}

	/**
	 * @param array<string,array<string,int>> $summary Summary from summarize().
	 */
	public static function has_activity( array $summary ): bool {
		foreach ( $summary as $row ) {
			if ( ! empty( $row['count'] ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------------
	 * Event collection
	 * ------------------------------------------------------------------ */

	/**
	 * Events for a day. Closing ($preview false) uses the ledger rules (also for the provisional report of the next
	 * day to close); a preview only looks at what happened during the day itself.
	 *
	 * @return array<int,array{event:string,order_sn:string,ref_sn:string,event_time:int,amount:int|null,invoice_date:string|null,detail:array<string,mixed>}>
	 * @throws SyncException On invalid dates.
	 */
	private function collect( int $until, bool $preview, int $day_start = 0 ): array {
		[ $start_ts ] = self::bounds( $this->start_date() );
		$floor        = $preview ? max( $start_ts, $day_start ) : $start_ts;
		$after        = $preview ? $day_start : 0;
		return array_merge(
			$this->invoices( $floor, $until ),
			$this->reversals( $start_ts, $after, $until ),
			$this->refunds( $start_ts, $after, $until )
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function invoices( int $from, int $until ): array {
		global $wpdb;
		$o  = Tables::name( 'orders' );
		$l  = Tables::name( 'ledger' );
		$ex = "'" . implode( "','", Rules::NOT_PURCHASED ) . "'";
		// Đơn đã hủy cũng vào sổ khi sổ đã ghi hủy cho đơn đó "ngoài sổ" (đơn đặt trước ngày bắt đầu sổ lúc chốt, rồi
		// ngày bắt đầu sổ được lùi lại): hóa đơn nằm ở ngày đặt, phần hủy đã có ở ngày hủy, kế toán thấy đủ cặp.
		$sql  = "SELECT o.order_sn, o.order_status, o.create_time, o.pay_time, o.payment_method, o.cod, o.total_amount, o.currency, o.item_count,
				(SELECT MIN(c.report_date) FROM {$l} c WHERE c.shop_id = o.shop_id AND c.order_sn = o.order_sn AND c.event IN (%s, %s) AND c.invoice_date IS NULL) AS cancelled_on
			FROM {$o} o LEFT JOIN {$l} l ON l.shop_id = o.shop_id AND l.event = %s AND l.order_sn = o.order_sn AND l.ref_sn = ''
			WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND l.id IS NULL
				AND ( ( o.order_status NOT IN ({$ex}) AND o.order_status <> '' )
					OR EXISTS (SELECT 1 FROM {$l} x WHERE x.shop_id = o.shop_id AND x.order_sn = o.order_sn AND x.event IN (%s, %s) AND x.invoice_date IS NULL) )
			ORDER BY o.create_time, o.id";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, Rules::CANCEL, Rules::FAILED, Rules::INVOICE, $this->shop_id, $from, $until, Rules::CANCEL, Rules::FAILED ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ chứa tên bảng và hằng số.
		$rows = (array) $rows;
		if ( ! $rows ) {
			return [];
		}
		$all = OrderLines::for_orders( $this->shop_id, array_column( $rows, 'order_sn' ) );
		$out = [];
		foreach ( $rows as $row ) {
			// Giá theo get_escrow_detail (nguồn của báo cáo đơn hàng trên Seller Center, chia đúng giá combo); chưa có
			// escrow thì theo get_order_detail.
			$sn     = (string) $row['order_sn'];
			$found  = $all[ $sn ] ?? null;
			$escrow = null !== $found && 'escrow' === $found['source'];
			$lines  = null !== $found ? $found['lines'] : [];
			$amount = Rules::lines_total( $lines );
			$amount = null !== $amount ? $amount : ( null === $row['total_amount'] ? null : (int) $row['total_amount'] );
			$out[]  = [
				'event'        => Rules::INVOICE,
				'order_sn'     => $sn,
				'ref_sn'       => '',
				'event_time'   => (int) ( $row['pay_time'] ? $row['pay_time'] : $row['create_time'] ),
				'amount'       => $amount,
				'invoice_date' => null,
				'detail'       => [
					'status'         => (string) $row['order_status'],
					'create_time'    => (int) $row['create_time'],
					'pay_time'       => (int) $row['pay_time'],
					'payment_method' => (string) $row['payment_method'],
					'cod'            => (int) $row['cod'],
					'total_amount'   => null === $row['total_amount'] ? null : (int) $row['total_amount'],
					'buyer_total'    => null !== $found && null !== $found['buyer_total'] ? $found['buyer_total'] : ( null === $row['total_amount'] ? null : (int) $row['total_amount'] ),
					'currency'       => (string) $row['currency'],
					'source'         => $escrow ? 'escrow' : 'order',
					'voucher_codes'  => null !== $found ? $found['voucher_codes'] : '',
					'note'           => null !== $row['cancelled_on'] ? 'Đơn đã hủy; phần hủy HĐ có trong sổ ngày ' . Time::format( self::bounds( (string) $row['cancelled_on'] )[0], 'd/m/Y' ) . '.' : '',
					'lines'          => $lines,
				],
			];
		}
		return $out;
	}

	/**
	 * Cancelled orders that need their invoice cancelled.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function reversals( int $start_ts, int $after, int $until ): array {
		global $wpdb;
		$o      = Tables::name( 'orders' );
		$l      = Tables::name( 'ledger' );
		$cols   = 'o.order_sn, o.update_time, o.create_time, o.cancel_by, o.cancel_reason, o.buyer_cancel_reason, o.pickup_done_time, o.total_amount, o.item_count';
		$bought = Rules::purchased_sql( 'o' );
		$no_ret = Rules::not_refunded_sql( 'o', Tables::name( 'returns' ) );

		$sql_in  = "SELECT {$cols}, l.report_date AS invoice_date, l.amount AS invoice_amount, l.detail AS invoice_detail
			FROM {$l} l JOIN {$o} o ON o.shop_id = l.shop_id AND o.order_sn = l.order_sn
			LEFT JOIN {$l} c ON c.shop_id = l.shop_id AND c.order_sn = l.order_sn AND c.event IN (%s, %s)
			WHERE l.shop_id = %d AND l.event = %s AND l.ref_sn = '' AND o.order_status = 'CANCELLED' AND o.update_time BETWEEN %d AND %d AND c.id IS NULL AND {$no_ret}";
		$invoice = (array) $wpdb->get_results( $wpdb->prepare( $sql_in, Rules::CANCEL, Rules::FAILED, $this->shop_id, Rules::INVOICE, $after, $until ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql_in chỉ chứa tên bảng và hằng số.

		$sql_out = "SELECT {$cols}, NULL AS invoice_date, NULL AS invoice_amount, NULL AS invoice_detail
			FROM {$o} o LEFT JOIN {$l} c ON c.shop_id = o.shop_id AND c.order_sn = o.order_sn AND c.event IN (%s, %s, %s)
			WHERE o.shop_id = %d AND o.create_time < %d AND o.order_status = 'CANCELLED' AND o.update_time BETWEEN %d AND %d AND {$bought} AND c.id IS NULL AND {$no_ret}";
		$outside = (array) $wpdb->get_results( $wpdb->prepare( $sql_out, Rules::INVOICE, Rules::CANCEL, Rules::FAILED, $this->shop_id, $start_ts, max( $start_ts, $after ), $until ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql_out chỉ chứa tên bảng và hằng số.

		// Đơn ngoài sổ chưa có dòng hóa đơn: lấy dòng hàng từ escrow / get_order_detail để kế toán đối chiếu.
		$extra = $outside ? OrderLines::for_orders( $this->shop_id, array_column( $outside, 'order_sn' ) ) : [];
		$out   = [];
		foreach ( array_merge( $invoice, $outside ) as $row ) {
			$detail = json_decode( (string) $row['invoice_detail'], true );
			$lines  = is_array( $detail ) && isset( $detail['lines'] ) ? $detail['lines'] : ( $extra[ (string) $row['order_sn'] ]['lines'] ?? [] );
			$amount = null !== $row['invoice_amount'] ? (int) $row['invoice_amount'] : ( null === $row['total_amount'] ? null : (int) $row['total_amount'] );
			$out[]  = [
				'event'        => Rules::cancel_event( $row ),
				'order_sn'     => (string) $row['order_sn'],
				'ref_sn'       => '',
				'event_time'   => (int) $row['update_time'],
				'amount'       => $amount,
				'invoice_date' => null === $row['invoice_date'] ? null : (string) $row['invoice_date'],
				'detail'       => [
					'cancel_by'           => (string) $row['cancel_by'],
					'cancel_reason'       => (string) $row['cancel_reason'],
					'buyer_cancel_reason' => (string) $row['buyer_cancel_reason'],
					'pickup_done_time'    => (int) $row['pickup_done_time'],
					'create_time'         => (int) $row['create_time'],
					'outside_ledger'      => null === $row['invoice_date'],
					'lines'               => $lines,
				],
			];
		}
		return $out;
	}

	/**
	 * Accepted returns / refunds.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function refunds( int $start_ts, int $after, int $until ): array {
		global $wpdb;
		$r      = Tables::name( 'returns' );
		$o      = Tables::name( 'orders' );
		$l      = Tables::name( 'ledger' );
		$status = "'" . implode( "','", Rules::REFUND_STATUSES ) . "'";
		$sql    = "SELECT r.return_sn, r.order_sn, r.status, r.reason, r.text_reason, r.refund_amount, r.create_time, COALESCE(r.update_time, r.create_time) AS changed, r.item_count, r.raw, r.detail_raw,
				l.report_date AS invoice_date, l.amount AS invoice_amount, l.detail AS invoice_detail, o.item_count AS order_qty, o.create_time AS order_time
			FROM {$r} r
			LEFT JOIN {$l} l ON l.shop_id = r.shop_id AND l.event = %s AND l.order_sn = r.order_sn AND l.ref_sn = ''
			LEFT JOIN {$l} x ON x.shop_id = r.shop_id AND x.event = %s AND x.order_sn = r.order_sn AND x.ref_sn = r.return_sn
			LEFT JOIN {$l} cx ON cx.shop_id = r.shop_id AND cx.order_sn = r.order_sn AND cx.event IN (%s, %s)
			LEFT JOIN {$o} o ON o.shop_id = r.shop_id AND o.order_sn = r.order_sn
			WHERE r.shop_id = %d AND r.status IN ({$status}) AND r.order_sn <> '' AND x.id IS NULL AND cx.id IS NULL
				AND COALESCE(r.update_time, r.create_time) BETWEEN %d AND %d
				AND (l.id IS NOT NULL OR COALESCE(r.update_time, r.create_time) >= %d)
			ORDER BY changed, r.id";
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( $sql, Rules::INVOICE, Rules::REFUND, Rules::CANCEL, Rules::FAILED, $this->shop_id, $after, $until, $start_ts ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ chứa tên bảng và hằng số.
		$out    = [];
		// Đơn ngoài sổ: dòng hàng từ escrow / get_order_detail để biết phân loại, giá ưu đãi, voucher, combo.
		$loose = [];
		foreach ( $rows as $row ) {
			if ( null === $row['invoice_detail'] ) {
				$loose[] = (string) $row['order_sn'];
			}
		}
		$extra = $loose ? OrderLines::for_orders( $this->shop_id, $loose ) : [];
		foreach ( $rows as $row ) {
			$raw     = json_decode( (string) $row['raw'], true );
			$full    = json_decode( (string) $row['detail_raw'], true );
			$invoice = json_decode( (string) $row['invoice_detail'], true );
			$bought  = is_array( $invoice ) && isset( $invoice['lines'] ) ? (array) $invoice['lines'] : ( $extra[ (string) $row['order_sn'] ]['lines'] ?? [] );
			$lines   = Rules::return_lines( is_array( $raw ) ? $raw : [], is_array( $full ) ? $full : [], $bought );
			$inv_qty = is_array( $invoice ) && isset( $invoice['lines'] ) ? Rules::lines_qty( (array) $invoice['lines'] ) : (int) $row['order_qty'];
			$ret_qty = $lines ? Rules::lines_qty( $lines ) : (int) $row['item_count'];
			$refund  = null === $row['refund_amount'] ? null : (int) $row['refund_amount'];
			$inv_amt = null === $row['invoice_amount'] ? null : (int) $row['invoice_amount'];
			$scope   = Rules::return_scope( $ret_qty, $inv_qty, $refund, $inv_amt );
			$out[]   = [
				'event'        => Rules::REFUND,
				'order_sn'     => (string) $row['order_sn'],
				'ref_sn'       => (string) $row['return_sn'],
				'event_time'   => (int) $row['changed'],
				'amount'       => $refund,
				'invoice_date' => null === $row['invoice_date'] ? null : (string) $row['invoice_date'],
				'detail'       => [
					'status'         => (string) $row['status'],
					'reason'         => (string) $row['reason'],
					'text_reason'    => (string) $row['text_reason'],
					'create_time'    => (int) $row['create_time'],
					'order_time'     => (int) $row['order_time'],
					'returned_qty'   => $ret_qty,
					'invoiced_qty'   => $inv_qty,
					'invoice_amount' => $inv_amt,
					'scope'          => $scope,
					'outside_ledger' => null === $row['invoice_date'],
					'lines'          => $lines,
				],
			];
		}
		return $out;
	}

	/**
	 * Accepted returns the closing would take whose get_return_detail has not come while Shopee may still give it
	 * (ReturnRepository::MAX_DETAIL_ATTEMPTS tries; after a passing error the next try waits hours, so a day may wait
	 * about one day at worst, as for escrow). After that the return list is used. Returns of orders the books already
	 * have as cancelled or failed never come in (as in refunds()), so they do not hold the day.
	 */
	private function return_details_waiting( int $from, int $until ): int {
		global $wpdb;
		$r      = Tables::name( 'returns' );
		$l      = Tables::name( 'ledger' );
		$status = "'" . implode( "','", Rules::REFUND_STATUSES ) . "'";
		$sql    = "SELECT COUNT(*) FROM {$r} r
			LEFT JOIN {$l} x ON x.shop_id = r.shop_id AND x.event = %s AND x.order_sn = r.order_sn AND x.ref_sn = r.return_sn
			WHERE r.shop_id = %d AND r.status IN ({$status}) AND r.order_sn <> '' AND x.id IS NULL
				AND NOT EXISTS (SELECT 1 FROM {$l} cx WHERE cx.shop_id = r.shop_id AND cx.order_sn = r.order_sn AND cx.event IN (%s, %s))
				AND COALESCE(r.update_time, r.create_time) BETWEEN %d AND %d
				AND r.detail_dirty = 1 AND r.detail_attempts < %d";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, Rules::REFUND, $this->shop_id, Rules::CANCEL, Rules::FAILED, $from, $until, ReturnRepository::MAX_DETAIL_ATTEMPTS ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ chứa tên bảng và hằng số.
	}

	/**
	 * Attach current order data (status, buyer) to events for display.
	 *
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<int,array<string,mixed>>
	 */
	private function with_orders( array $events ): array {
		global $wpdb;
		if ( ! $events ) {
			return [];
		}
		$o    = Tables::name( 'orders' );
		$info = [];
		foreach ( array_chunk( array_values( array_unique( array_column( $events, 'order_sn' ) ) ), 500 ) as $chunk ) {
			$in   = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$sql  = "SELECT order_sn, order_status, create_time, buyer_username, recipient_name, recipient_phone, recipient_full_address FROM {$o} WHERE shop_id = %d AND order_sn IN ({$in})";
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( [ $this->shop_id ], $chunk ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- danh sách %s sinh theo số phần tử.
			foreach ( (array) $rows as $row ) {
				$info[ (string) $row['order_sn'] ] = $row;
			}
		}
		// Sự kiện "ngoài sổ" chốt trước khi lùi ngày bắt đầu sổ: đơn có thể đã vào sổ sau đó (hóa đơn ngày cũ).
		$loose = [];
		foreach ( $events as $e ) {
			if ( Rules::INVOICE !== $e['event'] && null === $e['invoice_date'] ) {
				$loose[] = (string) $e['order_sn'];
			}
		}
		$later = [];
		$l     = Tables::name( 'ledger' );
		foreach ( array_chunk( array_values( array_unique( $loose ) ), 500 ) as $chunk ) {
			$in   = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$sql  = "SELECT order_sn, report_date FROM {$l} WHERE shop_id = %d AND event = %s AND ref_sn = '' AND order_sn IN ({$in})";
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( [ $this->shop_id, Rules::INVOICE ], $chunk ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- danh sách %s sinh theo số phần tử.
			foreach ( (array) $rows as $row ) {
				$later[ (string) $row['order_sn'] ] = (string) $row['report_date'];
			}
		}
		foreach ( $events as &$e ) {
			$e['order']            = $info[ (string) $e['order_sn'] ] ?? [];
			$e['invoice_date_now'] = $e['invoice_date'] ?? ( $later[ (string) $e['order_sn'] ] ?? null );
		}
		unset( $e );
		return $events;
	}
}
