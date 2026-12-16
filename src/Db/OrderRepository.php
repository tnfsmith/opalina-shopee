<?php
/**
 * Orders, order items and order income persistence.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Accounting\Rules;
use Opalina\ShopeeSync\Mapper\EscrowMapper;
use Opalina\ShopeeSync\Mapper\OrderMapper;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class OrderRepository {

	/** Đơn chưa thanh toán/đã hủy trước thanh toán không có escrow. */
	const NO_ESCROW_STATUSES = [ 'UNPAID', 'PENDING' ];

	/**
	 * Lượt thử escrow tối đa của một đơn; hết lượt thì sổ kế toán thôi chờ và chốt theo get_order_detail.
	 * Mỗi đơn chỉ tính tối đa một lượt trong mỗi khoảng ESCROW_GAP (lỗi bền) hoặc ESCROW_GAP_TRANSIENT (lỗi tạm thời),
	 * nên giới hạn này là thời gian chứ không phải số lần gọi: khoảng 4 giờ lỗi bền, khoảng 24 giờ lỗi tạm thời.
	 */
	const MAX_ESCROW_ATTEMPTS = 5;

	/** Lỗi bền (thiếu quyền API, Shopee báo lỗi riêng cho đơn): tối đa một lượt mỗi giờ. */
	const ESCROW_GAP = 3600;

	/** Lỗi tạm thời (giới hạn tốc độ, mạng, 5xx, Shopee bảo trì): tối đa một lượt mỗi 6 giờ. */
	const ESCROW_GAP_TRANSIENT = 21600;

	/** Lấy lại escrow một lần nữa khi yêu cầu trả hàng đã hoàn tiền được 1 ngày (Shopee có thể ghi khoản hoàn muộn). */
	const REFUND_RECHECK_DELAY = DAY_IN_SECONDS;

	/** Chỉ xét các yêu cầu hoàn tiền thay đổi trong 14 ngày gần nhất. */
	const REFUND_RECHECK_WINDOW = 14 * DAY_IN_SECONDS;

	/** @var Logger */
	private $log;

	public function __construct( Logger $log ) {
		$this->log = $log;
	}

	/**
	 * Map and store orders from get_order_detail. Invalid orders are logged and skipped.
	 *
	 * @param array<int,array<string,mixed>> $orders Raw orders.
	 * @return int Number of orders stored.
	 */
	public function save_orders( array $orders, int $shop_id ): int {
		global $wpdb;
		$now    = time();
		$mapped = [];
		foreach ( $orders as $raw ) {
			try {
				$m                                 = OrderMapper::map( $raw, $shop_id, $now );
				$mapped[ $m['order']['order_sn'] ] = $m;
			} catch ( SyncException $e ) {
				$this->log->warning( 'orders', $e->getMessage() );
			}
		}
		if ( ! $mapped ) {
			return 0;
		}

		$table   = Tables::name( 'orders' );
		$sns     = array_keys( $mapped );
		$known   = [];
		$in      = Db::placeholders( $sns );
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT order_sn, update_time, order_status FROM {$table} WHERE shop_id = %d AND order_sn IN ({$in})",
				array_merge( [ $shop_id ], $sns )
			),
			ARRAY_A
		);
		foreach ( (array) $results as $row ) {
			$known[ $row['order_sn'] ] = $row;
		}

		$items_table = Tables::name( 'order_items' );
		foreach ( $mapped as $sn => $m ) {
			$order = $m['order'];
			$prev  = $known[ $sn ] ?? null;
			// Escrow cần lấy (lại) khi đơn mới hoặc vừa thay đổi.
			$changed = null === $prev
				|| (int) $prev['update_time'] !== (int) $order['update_time']
				|| $prev['order_status'] !== $order['order_status'];
			if ( $changed ) {
				$order['escrow_dirty']     = 1;
				$order['escrow_attempts']  = 0;
				$order['escrow_failed_at'] = 0;
			}
			Db::upsert( $table, $order, [ 'shop_id', 'order_sn' ] );

			// Dòng hàng: thay toàn bộ để luôn khớp với Shopee.
			Db::check( $wpdb->query( $wpdb->prepare( "DELETE FROM {$items_table} WHERE shop_id = %d AND order_sn = %s", $shop_id, $sn ) ) );
			Db::insert_many( $items_table, $m['items'] );
			if ( $changed ) {
				// Đồng bộ tồn kho (Stock\StockSync) xét lại đơn. Đánh dấu sau khi dòng hàng đã ghi xong.
				Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET stock_dirty = 1 WHERE shop_id = %d AND order_sn = %s", $shop_id, $sn ) ) );
			}
		}
		return count( $mapped );
	}

	/**
	 * Orders whose escrow should be (re)fetched: those never failed first (newest first), then the ones that failed
	 * longest ago, so a few orders Shopee keeps refusing cannot hold up the rest.
	 *
	 * @param string[] $exclude Orders already tried in this run.
	 * @return string[]
	 */
	public function escrow_queue( int $shop_id, int $limit, array $exclude = [] ): array {
		global $wpdb;
		$table = Tables::name( 'orders' );
		$skip  = Db::placeholders( self::NO_ESCROW_STATUSES );
		// Đơn đã hủy mà chưa từng thanh toán thì không có escrow.
		Db::check(
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET escrow_dirty = 0 WHERE shop_id = %d AND escrow_dirty = 1 AND (order_status IN ({$skip}) OR (order_status IN ('CANCELLED','IN_CANCEL') AND pay_time IS NULL))", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					array_merge( [ $shop_id ], self::NO_ESCROW_STATUSES )
				)
			)
		);
		$exclude = array_values( array_map( 'strval', $exclude ) );
		$not_in  = $exclude ? ' AND order_sn NOT IN (' . Db::placeholders( $exclude ) . ')' : '';
		$col     = $wpdb->get_col(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge: 3 %d và các placeholder của $not_in.
				"SELECT order_sn FROM {$table} WHERE shop_id = %d AND escrow_dirty = 1 AND escrow_attempts < %d{$not_in} ORDER BY escrow_failed_at, update_time DESC LIMIT %d",
				array_merge( [ $shop_id, self::MAX_ESCROW_ATTEMPTS ], $exclude, [ $limit ] )
			)
		);
		return array_map( 'strval', (array) $col );
	}

	/**
	 * @param array<string,mixed> $detail escrow_detail.
	 * @throws SyncException When the payload is invalid.
	 */
	public function save_income( array $detail, int $shop_id ): string {
		global $wpdb;
		$row = EscrowMapper::map( $detail, $shop_id, time() );
		Db::upsert( Tables::name( 'order_income' ), $row, [ 'shop_id', 'order_sn' ] );
		$orders = Tables::name( 'orders' );
		Db::check(
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$orders} SET escrow_dirty = 0, escrow_attempts = 0, escrow_failed_at = 0, escrow_synced_at = %d WHERE shop_id = %d AND order_sn = %s",
					time(),
					$shop_id,
					$row['order_sn']
				)
			)
		);
		return (string) $row['order_sn'];
	}

	/**
	 * Count a failed escrow fetch, at most once per order in each gap: ESCROW_GAP for a lasting error, the longer
	 * ESCROW_GAP_TRANSIENT for a passing one. A burst of retries in a few minutes is one attempt, so the books keep
	 * waiting for Shopee's prices instead of closing on get_order_detail.
	 *
	 * @param string[] $order_sns Orders whose escrow could not be fetched.
	 * @param bool     $lasting   false for a passing error (rate limit, network, 5xx, maintenance).
	 * @param int|null $now       Unix time (tests).
	 */
	public function escrow_failed( array $order_sns, int $shop_id, bool $lasting = true, ?int $now = null ): void {
		global $wpdb;
		if ( ! $order_sns ) {
			return;
		}
		$now    = $now ?? time();
		$gap    = $lasting ? self::ESCROW_GAP : self::ESCROW_GAP_TRANSIENT;
		$orders = Tables::name( 'orders' );
		$in     = Db::placeholders( $order_sns );
		Db::check(
			$wpdb->query(
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge: 3 %d và các placeholder của IN.
					"UPDATE {$orders} SET escrow_attempts = escrow_attempts + 1, escrow_failed_at = %d WHERE shop_id = %d AND escrow_failed_at <= %d AND order_sn IN ({$in})",
					array_merge( [ $now, $shop_id, $now - $gap ], array_values( $order_sns ) )
				)
			)
		);
	}

	/**
	 * Fetch the escrow of these orders again (a return was created or changed status), with fresh attempts.
	 *
	 * @param string[] $order_sns Orders.
	 */
	public function refresh_escrow( array $order_sns, int $shop_id ): void {
		global $wpdb;
		$orders = Tables::name( 'orders' );
		foreach ( array_chunk( array_values( array_map( 'strval', $order_sns ) ), 200 ) as $chunk ) {
			$in = Db::placeholders( $chunk );
			Db::check(
				$wpdb->query(
					$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge: 1 %d và các placeholder của IN.
						"UPDATE {$orders} SET escrow_dirty = 1, escrow_attempts = 0, escrow_failed_at = 0 WHERE shop_id = %d AND order_sn IN ({$in})",
						array_merge( [ $shop_id ], $chunk )
					)
				)
			);
		}
	}

	/**
	 * Shopee may write the refund into the escrow some time after the return is accepted. Once a refund is
	 * REFUND_RECHECK_DELAY old, fetch the order's escrow one more time if it was last fetched before that (looking
	 * back REFUND_RECHECK_WINDOW). Orders still waiting or out of attempts are left alone.
	 *
	 * @param int|null $now Unix time (tests).
	 * @return int Orders queued.
	 */
	public function requeue_after_refunds( int $shop_id, ?int $now = null ): int {
		global $wpdb;
		$now      = $now ?? time();
		$orders   = Tables::name( 'orders' );
		$returns  = Tables::name( 'returns' );
		$statuses = Db::placeholders( Rules::REFUND_STATUSES );
		$result   = $wpdb->query(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge: 1 %d, các trạng thái và 3 %d.
				"UPDATE {$orders} SET escrow_dirty = 1, escrow_attempts = 0, escrow_failed_at = 0
				WHERE shop_id = %d AND escrow_dirty = 0 AND EXISTS (
					SELECT 1 FROM {$returns} r WHERE r.shop_id = {$orders}.shop_id AND r.order_sn = {$orders}.order_sn
						AND r.status IN ({$statuses}) AND r.update_time BETWEEN %d AND %d
						AND COALESCE({$orders}.escrow_synced_at, 0) < r.update_time + %d
				)",
				array_merge( [ $shop_id ], Rules::REFUND_STATUSES, [ $now - self::REFUND_RECHECK_WINDOW, $now - self::REFUND_RECHECK_DELAY, self::REFUND_RECHECK_DELAY ] )
			)
		);
		Db::check( $result );
		return (int) $result;
	}

	/**
	 * Queue the escrow of orders placed or updated in [from, to] again, with fresh attempts, so the books for those
	 * days close on Shopee's prices. By default only orders without an escrow or out of attempts; $all also takes
	 * orders that have one. Orders that never have an escrow (unpaid, cancelled before payment) are skipped.
	 *
	 * @return int Orders queued.
	 */
	public function requeue_escrow( int $shop_id, int $from, int $to, bool $all = false ): int {
		global $wpdb;
		$orders = Tables::name( 'orders' );
		$skip   = Db::placeholders( self::NO_ESCROW_STATUSES );
		$which  = $all ? '' : ' AND (escrow_synced_at IS NULL OR escrow_dirty = 1)';
		$where  = "shop_id = %d AND (create_time BETWEEN %d AND %d OR update_time BETWEEN %d AND %d) AND order_status NOT IN ({$skip})
			AND NOT (order_status IN ('CANCELLED','IN_CANCEL') AND pay_time IS NULL){$which}";
		$params = array_merge( [ $shop_id, $from, $to, $from, $to ], self::NO_ESCROW_STATUSES );
		$count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$orders} WHERE {$where}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders live in $where.
		if ( $count > 0 ) {
			Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$orders} SET escrow_dirty = 1, escrow_attempts = 0, escrow_failed_at = 0 WHERE {$where}", $params ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders live in $where.
		}
		return $count;
	}

	/** Orders whose escrow Shopee kept refusing (the books closed them on get_order_detail). */
	public function escrow_exhausted( int $shop_id ): int {
		global $wpdb;
		$table = Tables::name( 'orders' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE shop_id = %d AND escrow_dirty = 1 AND escrow_attempts >= %d", $shop_id, self::MAX_ESCROW_ATTEMPTS ) );
	}

	/**
	 * Xóa thông tin cá nhân người mua của đơn cũ hơn $before.
	 */
	public function purge_buyer_data( int $before ): int {
		global $wpdb;
		$orders  = Tables::name( 'orders' );
		$income  = Tables::name( 'order_income' );
		$returns = Tables::name( 'returns' );
		$count   = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$orders} SET buyer_username = '', recipient_name = '', recipient_phone = '', recipient_town = '', recipient_full_address = '', message_to_seller = '', note = '', raw = NULL, buyer_purged = 1 WHERE create_time < %d AND buyer_purged = 0",
				$before
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$income} i JOIN {$orders} o ON o.shop_id = i.shop_id AND o.order_sn = i.order_sn SET i.buyer_user_name = '', i.raw = NULL WHERE o.create_time < %d",
				$before
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$returns} SET buyer_username = '', buyer_email = '', raw = NULL WHERE create_time < %d",
				$before
			)
		);
		return $count;
	}

	public function count( int $shop_id ): int {
		global $wpdb;
		$table = Tables::name( 'orders' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE shop_id = %d", $shop_id ) );
	}

	/**
	 * @return array{oldest:int,newest:int}
	 */
	public function time_span( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'orders' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT MIN(create_time) AS oldest, MAX(create_time) AS newest FROM {$table} WHERE shop_id = %d", $shop_id ), ARRAY_A );
		return [
			'oldest' => (int) ( $row['oldest'] ?? 0 ),
			'newest' => (int) ( $row['newest'] ?? 0 ),
		];
	}

	public function pending_escrow( int $shop_id ): int {
		global $wpdb;
		$table = Tables::name( 'orders' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE shop_id = %d AND escrow_dirty = 1 AND escrow_attempts < %d", $shop_id, self::MAX_ESCROW_ATTEMPTS ) );
	}
}
