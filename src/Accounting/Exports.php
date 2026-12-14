<?php
/**
 * Exports for the accountant: every time closed days are handed over, the export records which days, the exact
 * time range (to the second), when, by whom and through which channel. The next export starts where the last one
 * ended, so no day is sent twice or forgotten.
 *
 * - Only closed days are exported; a provisional report never counts as exported.
 * - An export covers the earliest run of consecutive closed days not exported yet, at most MAX_DAYS, so its time
 *   range never overlaps another export (days added later by moving the start date earlier form their own run).
 * - The bot reserves an export, sends the file, then commits it; a reservation not committed within RESERVE_TTL is
 *   released. A late commit is still taken while no other export holds its days or its number. The same request id
 *   always gives the same export, so a retry never makes a second one. The website commits at once. Only one
 *   reservation exists at a time.
 * - An administrator can void the latest export (with a reason): its days become pending again. Numbers are never
 *   reused.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Accounting;

use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class Exports {

	/** Số ngày tối đa mỗi lần xuất. */
	const MAX_DAYS = 62;

	/** Giây giữ chỗ một lần xuất chờ bot xác nhận đã gửi. */
	const RESERVE_TTL = 900;

	const STATE_RESERVED = 'reserved';
	const STATE_DONE     = 'done';
	const STATE_VOID     = 'void';
	const STATE_RELEASED = 'released';

	/** Lý do khi chỗ giữ hết hạn. */
	const EXPIRED = 'Hết hạn giữ chỗ';

	const CHANNELS = [
		'bot'    => 'Bot Telegram',
		'web'    => 'Website',
		'manual' => 'Ghi nhận đã gửi (không tạo file)',
	];

	/** @var Ledger */
	private $ledger;

	/** @var Lock */
	private $lock;

	/** @var Logger */
	private $log;

	public function __construct( Ledger $ledger, Lock $lock, Logger $log ) {
		$this->ledger = $ledger;
		$this->lock   = $lock;
		$this->log    = $log;
	}

	public static function new_request_id(): string {
		return bin2hex( random_bytes( 12 ) );
	}

	public static function valid_request_id( string $id ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-]{8,64}$/D', $id );
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/**
	 * Closed days from the start date that no done export holds, in order.
	 *
	 * @return string[]
	 */
	public function pending(): array {
		global $wpdb;
		$c       = Tables::name( 'closings' );
		$closed  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT report_date FROM {$c} WHERE shop_id = %d AND report_date >= %s ORDER BY report_date", $this->ledger->shop_id(), $this->ledger->start_date() ) );
		$covered = $this->covered();
		$out     = [];
		foreach ( $closed as $day ) {
			if ( ! isset( $covered[ (string) $day ] ) ) {
				$out[] = (string) $day;
			}
		}
		return $out;
	}

	/**
	 * Pending days as runs of consecutive days.
	 *
	 * @param string[]|null $pending Pending days (default: pending()).
	 * @return array<int,array{from:string,to:string,days:int}>
	 */
	public function runs( ?array $pending = null ): array {
		$runs = [];
		foreach ( $pending ?? $this->pending() as $day ) {
			$last = count( $runs ) - 1;
			if ( $last >= 0 && Ledger::shift( $runs[ $last ]['to'], 1 ) === $day ) {
				$runs[ $last ]['to'] = $day;
				++$runs[ $last ]['days'];
				continue;
			}
			$runs[] = [
				'from' => $day,
				'to'   => $day,
				'days' => 1,
			];
		}
		return $runs;
	}

	/**
	 * Days the next export would hold: the earliest run of pending days, at most MAX_DAYS.
	 *
	 * @param string $until Last day to take ('' for no limit).
	 * @return string[]
	 */
	public function next_days( string $until = '' ): array {
		$days = [];
		foreach ( $this->pending() as $day ) {
			if ( ( '' !== $until && $day > $until ) || count( $days ) >= self::MAX_DAYS ) {
				break;
			}
			if ( $days && Ledger::shift( (string) end( $days ), 1 ) !== $day ) {
				break;
			}
			$days[] = $day;
		}
		return $days;
	}

	/**
	 * The latest done export.
	 *
	 * @return array<string,mixed>|null
	 */
	public function last(): ?array {
		return $this->one( 'state = %s ORDER BY export_no DESC, id DESC', [ self::STATE_DONE ] );
	}

	/**
	 * The done export before this one ("tiếp nối lần #N").
	 *
	 * @param array<string,mixed> $export Export.
	 * @return array<string,mixed>|null
	 */
	public function previous( array $export ): ?array {
		return $this->one( 'state = %s AND export_no < %d ORDER BY export_no DESC, id DESC', [ self::STATE_DONE, (int) $export['no'] ] );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function get( int $id ): ?array {
		return $this->one( 'id = %d', [ $id ] );
	}

	/**
	 * The reservation waiting for the bot, if any (expired ones are released first).
	 *
	 * @return array<string,mixed>|null
	 */
	public function active(): ?array {
		$this->expire();
		return $this->one( 'state = %s ORDER BY id DESC', [ self::STATE_RESERVED ] );
	}

	/**
	 * Done and voided exports, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function history( int $limit = 10 ): array {
		global $wpdb;
		$t    = Tables::name( 'exports' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE shop_id = %d AND state IN (%s, %s) ORDER BY export_no DESC, id DESC LIMIT %d", $this->ledger->shop_id(), self::STATE_DONE, self::STATE_VOID, max( 1, min( 100, $limit ) ) ), ARRAY_A );
		return array_map( [ self::class, 'row' ], (array) $rows );
	}

	/**
	 * Where the exports stand: the latest export, the days still to export, the waiting reservation.
	 *
	 * @return array{last:array<string,mixed>|null,pending:array{count:int,from:string|null,to:string|null,runs:array<int,array{from:string,to:string,days:int}>,next:array{from:string,to:string,days:int}|null},active:array<string,mixed>|null}
	 */
	public function status(): array {
		$pending = $this->pending();
		$runs    = $this->runs( $pending );
		$next    = $this->next_days();
		return [
			'last'    => $this->last(),
			'pending' => [
				'count' => count( $pending ),
				'from'  => $pending ? $pending[0] : null,
				'to'    => $pending ? (string) end( $pending ) : null,
				'runs'  => array_slice( $runs, 0, 20 ),
				'next'  => $next ? [
					'from' => $next[0],
					'to'   => (string) end( $next ),
					'days' => count( $next ),
				] : null,
			],
			'active'  => $this->active(),
		];
	}

	/**
	 * Reports of the export's days (all closed, so always the same content).
	 *
	 * @param array<string,mixed> $export Export.
	 * @return array<int,array<string,mixed>>
	 * @throws SyncException When a day is invalid.
	 */
	public function reports( array $export ): array {
		$out = [];
		foreach ( (array) $export['days'] as $day ) {
			$out[] = $this->ledger->day_report( (string) $day );
		}
		return $out;
	}

	public static function filename( array $export ): string {
		return sprintf( 'shopee-ke-toan-lan-%03d_%s_%s.xlsx', (int) $export['no'], (string) $export['from_date'], (string) $export['to_date'] );
	}

	/* ---------------------------------------------------------------------
	 * Writing
	 * ------------------------------------------------------------------ */

	/**
	 * Reserve the next export. Repeating the call with the same request id returns the same export.
	 *
	 * @param string $channel bot | web | manual.
	 * @param string $until   Last day to take ('' for no limit).
	 * @return array<string,mixed>
	 * @throws SyncException When nothing is left to export, another reservation waits, or the request is invalid.
	 */
	public function reserve( string $channel, int $actor_id, string $actor_label, string $request_id, string $until = '' ): array {
		if ( ! isset( self::CHANNELS[ $channel ] ) || ! self::valid_request_id( $request_id ) ) {
			throw new SyncException( 'Yêu cầu xuất không hợp lệ.' );
		}
		$this->locked(
			function () use ( $channel, $actor_id, $actor_label, $request_id, $until ) {
				$this->expire();
				if ( null !== $this->by_request( $request_id ) ) {
					return;
				}
				$active = $this->one( 'state = %s ORDER BY id DESC', [ self::STATE_RESERVED ] );
				if ( null !== $active ) {
					throw new SyncException( 'Đang có lần xuất #' . $active['no'] . ' (' . $active['actor_label'] . ') chờ xác nhận đã gửi. Thử lại sau ít phút.' );
				}
				$days = $this->next_days( $until );
				if ( ! $days ) {
					throw new SyncException( 'Không còn ngày đã chốt sổ nào chưa xuất cho kế toán.' );
				}
				[ $from_ts ] = Ledger::bounds( $days[0] );
				[ , $to_ts ] = Ledger::bounds( (string) end( $days ) );
				$no          = $this->next_no();
				$row         = [
					'shop_id'     => $this->ledger->shop_id(),
					'export_no'   => $no,
					'state'       => self::STATE_RESERVED,
					'channel'     => $channel,
					'actor_id'    => max( 0, $actor_id ),
					'actor_label' => mb_substr( trim( $actor_label ), 0, 190 ),
					'request_id'  => $request_id,
					'from_date'   => $days[0],
					'to_date'     => (string) end( $days ),
					'days'        => (string) wp_json_encode( $days ),
					'from_ts'     => $from_ts,
					'to_ts'       => $to_ts,
					'summary'     => (string) wp_json_encode( $this->summary( $days ) ),
					'file_name'   => self::filename(
						[
							'no'        => $no,
							'from_date' => $days[0],
							'to_date'   => (string) end( $days ),
						]
					),
					'created_at'  => time(),
				];
				global $wpdb;
				if ( false === $wpdb->insert( Tables::name( 'exports' ), $row ) ) {
					throw new SyncException( 'Không ghi được lần xuất vào cơ sở dữ liệu.' );
				}
			}
		);
		$export = $this->by_request( $request_id );
		if ( null === $export ) {
			throw new SyncException( 'Không ghi được lần xuất vào cơ sở dữ liệu.' );
		}
		return $export;
	}

	/**
	 * Mark a reserved export as sent. Repeating it returns the export unchanged.
	 *
	 * @return array<string,mixed>
	 * @throws SyncException When the export is unknown or was released.
	 */
	public function commit( int $id, string $request_id ): array {
		$this->locked(
			function () use ( $id, $request_id ) {
				$this->expire();
				$export = $this->owned( $id, $request_id );
				if ( self::STATE_DONE === $export['state'] ) {
					return;
				}
				// Gửi xong sau khi chỗ giữ hết hạn: vẫn nhận nếu chưa lần xuất nào khác giữ các ngày hay số thứ tự này.
				$late = self::STATE_RELEASED === $export['state'] && self::EXPIRED === $export['void_reason'] && $this->free( $export );
				if ( self::STATE_RESERVED !== $export['state'] && ! $late ) {
					$why = self::EXPIRED === $export['void_reason'] ? 'hết hạn giữ chỗ và các ngày này đã thuộc lần xuất khác' : ( '' !== $export['void_reason'] ? $export['void_reason'] : $export['state'] );
					throw new SyncException( 'Lần xuất #' . $export['no'] . ' đã bị bỏ (' . $why . '). Hãy xuất lại.' );
				}
				$done = [
					'state'       => self::STATE_DONE,
					'exported_at' => time(),
					'void_reason' => '',
				];
				if ( 1 !== $this->set( $id, (string) $export['state'], $done ) ) {
					// expire() của một yêu cầu khác (active(), status() chạy ngoài khóa) vừa đổi chỗ giữ sang released:
					// đọc lại, vẫn nhận nếu chưa lần xuất nào khác giữ các ngày hay số thứ tự này.
					$again = (array) $this->get( $id );
					$late  = self::STATE_RELEASED === ( $again['state'] ?? '' ) && self::EXPIRED === ( $again['void_reason'] ?? '' ) && $this->free( $again );
					if ( ! $late || 1 !== $this->set( $id, self::STATE_RELEASED, $done ) ) {
						throw new SyncException( 'Lần xuất #' . $export['no'] . ' vừa đổi trạng thái ở yêu cầu khác. Hãy xuất lại.' );
					}
				}
				$this->log->info( 'accounting', sprintf( 'Đã xuất cho kế toán lần #%d: %s → %s (%d ngày), %s.', $export['no'], $export['from_date'], $export['to_date'], count( $export['days'] ), $export['actor_label'] ) );
			}
		);
		return (array) $this->get( $id );
	}

	/**
	 * Give a reservation up (the bot could not send the file). Repeating it is harmless.
	 *
	 * @return array<string,mixed>
	 * @throws SyncException When the export is unknown or already sent.
	 */
	public function release( int $id, string $request_id, string $reason = '' ): array {
		$this->locked(
			function () use ( $id, $request_id, $reason ) {
				$export = $this->owned( $id, $request_id );
				if ( self::STATE_DONE === $export['state'] ) {
					throw new SyncException( 'Lần xuất #' . $export['no'] . ' đã ghi nhận gửi xong, không bỏ được.' );
				}
				if ( self::STATE_RESERVED === $export['state'] ) {
					$this->set(
						$id,
						self::STATE_RESERVED,
						[
							'state'       => self::STATE_RELEASED,
							'void_reason' => mb_substr( '' !== trim( $reason ) ? trim( $reason ) : 'Gửi file không thành công', 0, 250 ),
						]
					);
				}
			}
		);
		return (array) $this->get( $id );
	}

	/**
	 * Reserve and commit at once (website download, or recording days already sent another way).
	 *
	 * @return array<string,mixed>
	 * @throws SyncException When nothing is left to export.
	 */
	public function export_now( string $channel, int $actor_id, string $actor_label, string $until = '' ): array {
		$request = self::new_request_id();
		$export  = $this->reserve( $channel, $actor_id, $actor_label, $request, $until );
		return $this->commit( (int) $export['id'], $request );
	}

	/**
	 * Void the latest export: its days become pending again.
	 *
	 * @return array<string,mixed>
	 * @throws SyncException When there is nothing to void or no reason is given.
	 */
	public function void_last( int $user_id, string $reason ): array {
		$reason = trim( $reason );
		if ( '' === $reason ) {
			throw new SyncException( 'Hãy ghi lý do hủy lần xuất.' );
		}
		$voided = 0;
		$this->locked(
			function () use ( $user_id, $reason, &$voided ) {
				$last = $this->last();
				if ( null === $last ) {
					throw new SyncException( 'Chưa có lần xuất nào để hủy.' );
				}
				$changed = $this->set(
					(int) $last['id'],
					self::STATE_DONE,
					[
						'state'       => self::STATE_VOID,
						'voided_at'   => time(),
						'voided_by'   => max( 0, $user_id ),
						'void_reason' => mb_substr( $reason, 0, 250 ),
					]
				);
				if ( 1 !== $changed ) {
					throw new SyncException( 'Lần xuất #' . $last['no'] . ' vừa đổi trạng thái ở yêu cầu khác. Tải lại trang rồi thử lại.' );
				}
				$voided = (int) $last['id'];
				$this->log->warning( 'accounting', sprintf( 'Người dùng #%d hủy lần xuất cho kế toán #%d (%s → %s): %s', $user_id, $last['no'], $last['from_date'], $last['to_date'], $reason ) );
			}
		);
		return (array) $this->get( $voided );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Run $work holding the shop's export lock.
	 *
	 * @throws SyncException When the lock is busy, or from $work.
	 */
	private function locked( callable $work ): void {
		$name = 'exports_' . $this->ledger->shop_id();
		if ( ! $this->lock->acquire( $name, 60, 5 ) ) {
			throw new SyncException( 'Đang có một thao tác xuất khác. Thử lại sau ít giây.' );
		}
		try {
			$work();
		} finally {
			$this->lock->release( $name );
		}
	}

	/** Release reservations older than RESERVE_TTL. */
	private function expire(): void {
		global $wpdb;
		$t = Tables::name( 'exports' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET state = %s, void_reason = %s WHERE shop_id = %d AND state = %s AND created_at < %d", self::STATE_RELEASED, self::EXPIRED, $this->ledger->shop_id(), self::STATE_RESERVED, time() - self::RESERVE_TTL ) );
	}

	/**
	 * Whether an expired reservation can still be committed: no done export holds its days, no reservation holds
	 * them, and no other export has its number.
	 *
	 * @param array<string,mixed> $export Export.
	 */
	private function free( array $export ): bool {
		$covered = $this->covered();
		foreach ( (array) $export['days'] as $day ) {
			if ( isset( $covered[ (string) $day ] ) ) {
				return false;
			}
		}
		$active = $this->one( 'state = %s ORDER BY id DESC', [ self::STATE_RESERVED ] );
		if ( null !== $active && array_intersect( (array) $active['days'], (array) $export['days'] ) ) {
			return false;
		}
		global $wpdb;
		$t = Tables::name( 'exports' );
		return 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE shop_id = %d AND export_no = %d AND id <> %d AND state IN (%s, %s, %s)", $this->ledger->shop_id(), (int) $export['no'], (int) $export['id'], self::STATE_DONE, self::STATE_VOID, self::STATE_RESERVED ) );
	}

	/**
	 * @param array<string,int|string> $set Columns.
	 */
	private function set( int $id, string $state, array $set ): int {
		global $wpdb;
		return (int) $wpdb->update(
			Tables::name( 'exports' ),
			$set,
			[
				'id'      => $id,
				'shop_id' => $this->ledger->shop_id(),
				'state'   => $state,
			]
		);
	}

	/**
	 * @return array<string,mixed>
	 * @throws SyncException When the export is unknown or the request id does not match.
	 */
	private function owned( int $id, string $request_id ): array {
		$export = $this->get( $id );
		if ( null === $export || ! hash_equals( (string) $export['request_id'], $request_id ) ) {
			throw new SyncException( 'Không tìm thấy lần xuất này.' );
		}
		return $export;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function by_request( string $request_id ): ?array {
		return $this->one( 'request_id = %s', [ $request_id ] );
	}

	/** Numbers count done and voided exports, so a number is never given twice. */
	private function next_no(): int {
		global $wpdb;
		$t = Tables::name( 'exports' );
		return 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(export_no) FROM {$t} WHERE shop_id = %d AND state IN (%s, %s)", $this->ledger->shop_id(), self::STATE_DONE, self::STATE_VOID ) );
	}

	/**
	 * Days held by done exports.
	 *
	 * @return array<string,int> Day => export number.
	 */
	private function covered(): array {
		global $wpdb;
		$t    = Tables::name( 'exports' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT export_no, days FROM {$t} WHERE shop_id = %d AND state = %s", $this->ledger->shop_id(), self::STATE_DONE ), ARRAY_A );
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$days = json_decode( (string) $row['days'], true );
			foreach ( is_array( $days ) ? $days : [] as $day ) {
				$out[ (string) $day ] = (int) $row['export_no'];
			}
		}
		return $out;
	}

	/**
	 * Totals of the closed days.
	 *
	 * @param string[] $days Days.
	 * @return array<string,array{count:int,amount:int}>
	 */
	private function summary( array $days ): array {
		$out      = Ledger::summarize( [] );
		$closings = $this->ledger->closings( $days[0], (string) end( $days ) );
		foreach ( $days as $day ) {
			foreach ( (array) ( $closings[ $day ]['summary'] ?? [] ) as $event => $sum ) {
				if ( isset( $out[ $event ] ) && is_array( $sum ) ) {
					$out[ $event ]['count']  += (int) ( $sum['count'] ?? 0 );
					$out[ $event ]['amount'] += (int) ( $sum['amount'] ?? 0 );
				}
			}
		}
		return $out;
	}

	/**
	 * One export of this shop.
	 *
	 * @param array<int,int|string> $args Values for the condition's placeholders.
	 * @return array<string,mixed>|null
	 */
	private function one( string $where, array $args ): ?array {
		global $wpdb;
		$t   = Tables::name( 'exports' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE shop_id = %d AND {$where} LIMIT 1", array_merge( [ $this->ledger->shop_id() ], $args ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where là điều kiện cố định trong lớp này, giá trị qua placeholder.
		return is_array( $row ) ? self::row( $row ) : null;
	}

	/**
	 * @param array<string,mixed> $row Database row.
	 * @return array<string,mixed>
	 */
	private static function row( array $row ): array {
		$days    = json_decode( (string) $row['days'], true );
		$summary = json_decode( (string) $row['summary'], true );
		$channel = (string) $row['channel'];
		return [
			'id'            => (int) $row['id'],
			'no'            => (int) $row['export_no'],
			'state'         => (string) $row['state'],
			'channel'       => $channel,
			'channel_label' => self::CHANNELS[ $channel ] ?? $channel,
			'actor_id'      => (int) $row['actor_id'],
			'actor_label'   => (string) $row['actor_label'],
			'request_id'    => (string) $row['request_id'],
			'from_date'     => (string) $row['from_date'],
			'to_date'       => (string) $row['to_date'],
			'days'          => is_array( $days ) ? array_values( array_map( 'strval', $days ) ) : [],
			'from_ts'       => (int) $row['from_ts'],
			'to_ts'         => (int) $row['to_ts'],
			'summary'       => is_array( $summary ) ? $summary : Ledger::summarize( [] ),
			'file_name'     => (string) $row['file_name'],
			'created_at'    => (int) $row['created_at'],
			'exported_at'   => (int) $row['exported_at'],
			'voided_at'     => (int) $row['voided_at'],
			'voided_by'     => (int) $row['voided_by'],
			'void_reason'   => (string) $row['void_reason'],
		];
	}

	/** "H:i:s d/m/Y" of a moment, '—' when empty. */
	public static function stamp( int $ts ): string {
		return Time::format( $ts, Workbooks::STAMP );
	}
}
