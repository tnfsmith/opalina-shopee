<?php
/**
 * Returns / refunds persistence and the queue of returns whose get_return_detail must be (re)fetched.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Accounting\Rules;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Mapper\ReturnMapper;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class ReturnRepository {

	/**
	 * Lượt thử get_return_detail tối đa của một yêu cầu. Như escrow, mỗi yêu cầu chỉ tính tối đa một lượt mỗi
	 * OrderRepository::ESCROW_GAP (lỗi bền) hoặc ESCROW_GAP_TRANSIENT (lỗi tạm thời).
	 */
	const MAX_DETAIL_ATTEMPTS = 5;

	/** Yêu cầu vừa lỗi chờ ít nhất chừng này giây mới được gọi lại. */
	const DETAIL_RETRY_AFTER = 3600;

	/** @var Logger */
	private $log;

	public function __construct( Logger $log ) {
		$this->log = $log;
	}

	/**
	 * Store returns from get_return_list. A return that is new or changed (update_time or status) has its detail
	 * fetched again; a return that is new or changed status also has the order's escrow fetched again, so the
	 * escrow carries the refund (seller_return_refund, prorated_*_offset_return_items, drc_adjustable_refund).
	 *
	 * @param array<int,array<string,mixed>> $returns Raw returns.
	 */
	public function save_returns( array $returns, int $shop_id ): int {
		$table  = Tables::name( 'returns' );
		$now    = time();
		$mapped = [];
		foreach ( $returns as $raw ) {
			try {
				$row                                  = ReturnMapper::map( $raw, $shop_id, $now );
				$mapped[ (string) $row['return_sn'] ] = $row;
			} catch ( SyncException $e ) {
				$this->log->warning( 'returns', $e->getMessage() );
			}
		}
		if ( ! $mapped ) {
			return 0;
		}
		$changes = self::changes( $this->known( $shop_id, array_map( 'strval', array_keys( $mapped ) ) ), $mapped );
		$detail  = array_flip( $changes['detail'] );
		$saved   = 0;
		foreach ( $mapped as $sn => $row ) {
			if ( isset( $detail[ (string) $sn ] ) ) {
				$row['detail_dirty']     = 1;
				$row['detail_attempts']  = 0;
				$row['detail_failed_at'] = 0;
			}
			try {
				Db::upsert( $table, $row, [ 'shop_id', 'return_sn' ] );
				++$saved;
			} catch ( SyncException $e ) {
				$this->log->warning( 'returns', $e->getMessage() );
			}
		}
		if ( $changes['orders'] ) {
			( new OrderRepository( $this->log ) )->refresh_escrow( $changes['orders'], $shop_id );
		}
		return $saved;
	}

	/**
	 * What a page of returns changes, against the stored rows.
	 *
	 * @param array<string,array<string,mixed>> $known  Stored rows by return_sn (status, update_time).
	 * @param array<string,array<string,mixed>> $mapped New rows by return_sn.
	 * @return array{detail:string[],orders:string[]} Returns whose detail must be fetched; orders whose escrow must be.
	 */
	public static function changes( array $known, array $mapped ): array {
		$detail = [];
		$orders = [];
		foreach ( $mapped as $sn => $row ) {
			$sn   = (string) $sn;
			$prev = $known[ $sn ] ?? null;
			if ( null === $prev ) {
				$status  = true;
				$updated = true;
			} else {
				$status  = (string) $prev['status'] !== (string) $row['status'];
				$updated = (int) $prev['update_time'] !== (int) $row['update_time'];
			}
			if ( $status || $updated ) {
				$detail[] = $sn;
			}
			if ( $status && '' !== (string) $row['order_sn'] ) {
				$orders[ (string) $row['order_sn'] ] = true;
			}
		}
		return [
			'detail' => $detail,
			'orders' => array_map( 'strval', array_keys( $orders ) ),
		];
	}

	/**
	 * @param string[] $sns Return numbers.
	 * @return array<string,array<string,mixed>>
	 */
	private function known( int $shop_id, array $sns ): array {
		global $wpdb;
		$table = Tables::name( 'returns' );
		$in    = Db::placeholders( $sns );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge: 1 %d và các placeholder của IN.
				"SELECT return_sn, status, update_time FROM {$table} WHERE shop_id = %d AND return_sn IN ({$in})",
				array_merge( [ $shop_id ], $sns )
			),
			ARRAY_A
		);
		$out   = [];
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['return_sn'] ] = $row;
		}
		return $out;
	}

	/**
	 * Returns whose detail should be fetched: never failed first, then those that failed longest ago. Within that,
	 * returns accepted for a refund come first, since the accounting ledger waits for their detail before closing a
	 * day (Ledger::readiness), then the most recently updated. A return that failed less than DETAIL_RETRY_AFTER ago
	 * waits.
	 *
	 * @param string[] $exclude Returns already tried in this run.
	 * @return string[]
	 */
	public function detail_queue( int $shop_id, int $limit, array $exclude = [], ?int $now = null ): array {
		global $wpdb;
		$table    = Tables::name( 'returns' );
		$now      = $now ?? time();
		$exclude  = array_values( array_map( 'strval', $exclude ) );
		$not_in   = $exclude ? ' AND return_sn NOT IN (' . Db::placeholders( $exclude ) . ')' : '';
		$statuses = Db::placeholders( Rules::REFUND_STATUSES );
		$col      = $wpdb->get_col(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge: 3 %d, các placeholder của $not_in, của trạng thái hoàn tiền và LIMIT.
				"SELECT return_sn FROM {$table} WHERE shop_id = %d AND detail_dirty = 1 AND detail_attempts < %d AND detail_failed_at <= %d{$not_in}
				ORDER BY detail_failed_at, CASE WHEN status IN ({$statuses}) THEN 0 ELSE 1 END, update_time DESC LIMIT %d",
				array_merge( [ $shop_id, self::MAX_DETAIL_ATTEMPTS, $now - self::DETAIL_RETRY_AFTER ], $exclude, Rules::REFUND_STATUSES, [ $limit ] )
			)
		);
		return array_map( 'strval', (array) $col );
	}

	/**
	 * Store a get_return_detail response (without the buyer's personal data, see ReturnMapper::detail). When the
	 * response is older than the stored return (Shopee updated the return again in the meantime), the detail is
	 * kept but the return stays queued, and this counts as a failed attempt so it cannot loop.
	 *
	 * @param array<string,mixed> $detail Response.
	 */
	public function save_detail( int $shop_id, string $return_sn, array $detail, ?int $now = null ): void {
		global $wpdb;
		$table   = Tables::name( 'returns' );
		$now     = $now ?? time();
		$updated = Field::ts( $detail['update_time'] ?? null ) ?? $now;
		Db::check(
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET detail_raw = %s, detail_synced_at = %d,
						detail_dirty = CASE WHEN COALESCE(update_time, 0) <= %d THEN 0 ELSE 1 END,
						detail_attempts = CASE WHEN COALESCE(update_time, 0) <= %d THEN 0 ELSE detail_attempts + 1 END,
						detail_failed_at = CASE WHEN COALESCE(update_time, 0) <= %d THEN 0 ELSE %d END
					WHERE shop_id = %d AND return_sn = %s",
					ReturnMapper::detail( $detail ),
					$now,
					$updated,
					$updated,
					$updated,
					$now,
					$shop_id,
					$return_sn
				)
			)
		);
	}

	/**
	 * Count a failed detail fetch, at most once per return in each gap (same rule as the escrow, see
	 * OrderRepository::escrow_failed).
	 *
	 * @param string[] $return_sns Returns whose detail could not be fetched.
	 * @param bool     $lasting    false for a passing error (rate limit, network, 5xx, maintenance).
	 * @param int|null $now        Unix time (tests).
	 */
	public function detail_failed( array $return_sns, int $shop_id, bool $lasting = true, ?int $now = null ): void {
		global $wpdb;
		if ( ! $return_sns ) {
			return;
		}
		$now   = $now ?? time();
		$gap   = $lasting ? OrderRepository::ESCROW_GAP : OrderRepository::ESCROW_GAP_TRANSIENT;
		$table = Tables::name( 'returns' );
		$in    = Db::placeholders( $return_sns );
		Db::check(
			$wpdb->query(
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge: 3 %d và các placeholder của IN.
					"UPDATE {$table} SET detail_attempts = detail_attempts + 1, detail_failed_at = %d WHERE shop_id = %d AND detail_failed_at <= %d AND return_sn IN ({$in})",
					array_merge( [ $now, $shop_id, $now - $gap ], array_values( $return_sns ) )
				)
			)
		);
	}

	/**
	 * Queue the detail of returns created or updated in [from, to] again, with fresh attempts. By default only
	 * returns without an up-to-date detail (waiting or out of attempts); $all also takes those that have one.
	 *
	 * @return int Returns queued.
	 */
	public function requeue_details( int $shop_id, int $from, int $to, bool $all = false ): int {
		global $wpdb;
		$table  = Tables::name( 'returns' );
		$where  = 'shop_id = %d AND (create_time BETWEEN %d AND %d OR update_time BETWEEN %d AND %d)' . ( $all ? '' : ' AND detail_dirty = 1' );
		$params = [ $shop_id, $from, $to, $from, $to ];
		$count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders live in $where.
		if ( $count > 0 ) {
			Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET detail_dirty = 1, detail_attempts = 0, detail_failed_at = 0 WHERE {$where}", $params ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders live in $where.
		}
		return $count;
	}

	/** Returns whose detail can be fetched now (for scheduling). */
	public function details_due( int $shop_id, ?int $now = null ): int {
		global $wpdb;
		$table = Tables::name( 'returns' );
		$now   = $now ?? time();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE shop_id = %d AND detail_dirty = 1 AND detail_attempts < %d AND detail_failed_at <= %d",
				$shop_id,
				self::MAX_DETAIL_ATTEMPTS,
				$now - self::DETAIL_RETRY_AFTER
			)
		);
	}

	/**
	 * @return array{total:int,synced:int,pending:int,exhausted:int} synced: has a detail that is up to date;
	 *         pending: waiting for a (new) detail; exhausted: out of attempts.
	 */
	public function detail_stats( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'returns' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total, SUM(detail_dirty = 0) AS synced, SUM(detail_dirty = 1 AND detail_attempts < %d) AS pending, SUM(detail_dirty = 1 AND detail_attempts >= %d) AS exhausted FROM {$table} WHERE shop_id = %d",
				self::MAX_DETAIL_ATTEMPTS,
				self::MAX_DETAIL_ATTEMPTS,
				$shop_id
			),
			ARRAY_A
		);
		return [
			'total'     => (int) ( $row['total'] ?? 0 ),
			'synced'    => (int) ( $row['synced'] ?? 0 ),
			'pending'   => (int) ( $row['pending'] ?? 0 ),
			'exhausted' => (int) ( $row['exhausted'] ?? 0 ),
		];
	}

	public function count( int $shop_id ): int {
		global $wpdb;
		$table = Tables::name( 'returns' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE shop_id = %d", $shop_id ) );
	}
}
