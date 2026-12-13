<?php
/**
 * Orders, order items and order income persistence.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Mapper\EscrowMapper;
use Opalina\ShopeeSync\Mapper\OrderMapper;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class OrderRepository {

	/** Đơn chưa thanh toán/đã hủy trước thanh toán không có escrow. */
	const NO_ESCROW_STATUSES = [ 'UNPAID', 'PENDING' ];

	const MAX_ESCROW_ATTEMPTS = 5;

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
				$order['escrow_dirty']    = 1;
				$order['escrow_attempts'] = 0;
			}
			Db::upsert( $table, $order, [ 'shop_id', 'order_sn' ] );

			// Dòng hàng: thay toàn bộ để luôn khớp với Shopee.
			Db::check( $wpdb->query( $wpdb->prepare( "DELETE FROM {$items_table} WHERE shop_id = %d AND order_sn = %s", $shop_id, $sn ) ) );
			Db::insert_many( $items_table, $m['items'] );
		}
		return count( $mapped );
	}

	/**
	 * Orders whose escrow should be (re)fetched.
	 *
	 * @return string[]
	 */
	public function escrow_queue( int $shop_id, int $limit ): array {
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
		$col = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT order_sn FROM {$table} WHERE shop_id = %d AND escrow_dirty = 1 AND escrow_attempts < %d ORDER BY update_time DESC LIMIT %d",
				$shop_id,
				self::MAX_ESCROW_ATTEMPTS,
				$limit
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
					"UPDATE {$orders} SET escrow_dirty = 0, escrow_attempts = 0, escrow_synced_at = %d WHERE shop_id = %d AND order_sn = %s",
					time(),
					$shop_id,
					$row['order_sn']
				)
			)
		);
		return (string) $row['order_sn'];
	}

	/**
	 * @param string[] $order_sns Orders whose escrow could not be fetched.
	 */
	public function escrow_failed( array $order_sns, int $shop_id ): void {
		global $wpdb;
		if ( ! $order_sns ) {
			return;
		}
		$orders = Tables::name( 'orders' );
		$in     = Db::placeholders( $order_sns );
		Db::check(
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$orders} SET escrow_attempts = escrow_attempts + 1 WHERE shop_id = %d AND order_sn IN ({$in})",
					array_merge( [ $shop_id ], array_values( $order_sns ) )
				)
			)
		);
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
