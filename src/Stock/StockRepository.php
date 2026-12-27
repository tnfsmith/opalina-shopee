<?php
/**
 * Tables of the stock sync.
 *
 * - stock_sync: the Shopee models chosen for the sync. dirty: 0 = nothing to do, 1 = check and push, 2 = being
 *   pushed (a change in WooCommerce meanwhile sets it back to 1, so it is never lost).
 * - stock_moves: units each Shopee order keeps out of the Woo stock, one row per order + model, so an order seen
 *   many times is only counted once.
 * - stock_rules: SKUs whose Shopee stock does not follow the shared rule (StockRule). Kept when the SKU leaves the sync.
 * - stock_log: what was changed, on which side, for the owner to check.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Stock;

use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\ProductRepository;
use Opalina\ShopeeSync\Db\Tables;

defined( 'ABSPATH' ) || exit;

final class StockRepository {

	const IDLE    = 0;
	const DIRTY   = 1;
	const PUSHING = 2;

	const LOG_PUSH    = 'push';
	const LOG_ORDER   = 'order';
	const LOG_RESTORE = 'restore';
	const LOG_SKIP    = 'skip';
	const LOG_FAIL    = 'fail';
	const LOG_LEVEL   = 'level';

	/** Giữ lịch sử tồn kho (ngày). */
	const KEEP_LOG_DAYS = 180;

	/** Từ số lần lỗi liên tiếp này thì cảnh báo. */
	const ALERT_ATTEMPTS = 3;

	/**
	 * Choose models for the sync. Orders placed from now on count; the stock is pushed at the next run.
	 *
	 * @param array<int,array{0:int,1:int}> $pairs item_id, model_id.
	 * @return int Models added (those already chosen are left as they are).
	 */
	public function enable( int $shop_id, array $pairs, int $now ): int {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		$added = 0;
		foreach ( $pairs as $pair ) {
			$result = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$table} (shop_id, item_id, model_id, since, dirty) VALUES (%d, %d, %d, %d, %d)",
					$shop_id,
					$pair[0],
					$pair[1],
					$now,
					self::DIRTY
				)
			);
			Db::check( $result );
			$added += (int) $result;
		}
		return $added;
	}

	/**
	 * @param array<int,array{0:int,1:int}> $pairs item_id, model_id.
	 */
	public function disable( int $shop_id, array $pairs ): int {
		global $wpdb;
		$table   = Tables::name( 'stock_sync' );
		$removed = 0;
		foreach ( $pairs as $pair ) {
			$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE shop_id = %d AND item_id = %d AND model_id = %d", $shop_id, $pair[0], $pair[1] ) );
			Db::check( $result );
			$removed += (int) $result;
		}
		return $removed;
	}

	/**
	 * Give models their own stock rule, or the shared one again. Chosen models are compared again at the next run.
	 *
	 * @param array<int,array{0:int,1:int}>     $pairs item_id, model_id.
	 * @param array{mode:string,value:int} $rule  StockRule::sanitize().
	 */
	public function set_rule( int $shop_id, array $pairs, array $rule, string $note, int $now ): void {
		global $wpdb;
		$table = Tables::name( 'stock_rules' );
		$sync  = Tables::name( 'stock_sync' );
		foreach ( $pairs as $pair ) {
			if ( StockRule::SHARED === $rule['mode'] ) {
				Db::check( $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE shop_id = %d AND item_id = %d AND model_id = %d", $shop_id, $pair[0], $pair[1] ) ) );
			} else {
				Db::upsert(
					$table,
					[
						'shop_id'    => $shop_id,
						'item_id'    => $pair[0],
						'model_id'   => $pair[1],
						'rule_mode'  => $rule['mode'],
						'rule_value' => $rule['value'],
						'rule_note'  => self::cut( $note ),
						'updated_at' => $now,
					],
					[ 'shop_id', 'item_id', 'model_id' ]
				);
			}
			Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$sync} SET dirty = %d, next_at = 0 WHERE shop_id = %d AND item_id = %d AND model_id = %d", self::DIRTY, $shop_id, $pair[0], $pair[1] ) ) );
		}
	}

	/** The sync is being switched on: orders count from now, every chosen model is compared again. */
	public function restart( int $shop_id, int $now ): void {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET since = %d, dirty = %d, next_at = 0, attempts = 0, last_error = '', note = '' WHERE shop_id = %d", $now, self::DIRTY, $shop_id ) ) );
	}

	/** Check every chosen model again at the next run. */
	public function mark_all( int $shop_id ): void {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET dirty = %d, next_at = 0 WHERE shop_id = %d", self::DIRTY, $shop_id ) ) );
	}

	/**
	 * The quantity of a Woo product changed.
	 *
	 * @param int $product_id Product or variation that holds the quantity.
	 * @return int Models to push.
	 */
	public function mark_woo( int $product_id ): int {
		global $wpdb;
		$table  = Tables::name( 'stock_sync' );
		$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET dirty = %d, next_at = 0 WHERE woo_id = %d OR stock_id = %d", self::DIRTY, $product_id, $product_id ) );
		Db::check( $result );
		return (int) $result;
	}

	/**
	 * Compare these models again at the next run. Those already waiting keep their turn (a refused one its backoff).
	 *
	 * @param int[] $ids stock_sync ids whose Shopee number is, or may be, not the wanted one.
	 */
	public function mark_ids( array $ids ): void {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		foreach ( array_chunk( $ids, 300 ) as $chunk ) {
			$in = Db::placeholders( $chunk, '%d' );
			Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET dirty = 1, next_at = 0 WHERE dirty = 0 AND id IN ({$in})", $chunk ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		}
	}

	/** Pushes interrupted halfway (time limit, crash) start over. Only call while holding the job's lock. */
	public function reclaim( int $shop_id ): void {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET dirty = %d WHERE shop_id = %d AND dirty = %d", self::DIRTY, $shop_id, self::PUSHING ) ) );
	}

	/**
	 * Chosen models with their SKU and last known Shopee stock.
	 *
	 * @param bool $due   Only those to push now.
	 * @param int  $limit 0 = all.
	 * @return array<int,array<string,mixed>>
	 */
	public function rows( int $shop_id, bool $due = false, int $limit = 0, ?int $now = null ): array {
		global $wpdb;
		$sync   = Tables::name( 'stock_sync' );
		$models = Tables::name( 'models' );
		$items  = Tables::name( 'items' );
		$rules  = Tables::name( 'stock_rules' );
		$where  = '';
		$params = [ $shop_id ];
		if ( $due ) {
			$where    = ' AND s.dirty = %d AND s.next_at <= %d';
			$params[] = self::DIRTY;
			$params[] = $now ?? time();
		}
		$tail = '';
		if ( $limit > 0 ) {
			$tail     = ' LIMIT %d';
			$params[] = $limit;
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built above.
				"SELECT s.*, m.sku, m.stock_seller, m.stock_available, m.stock_reserved, i.item_status, r.rule_mode, r.rule_value FROM {$sync} s
				LEFT JOIN {$models} m ON m.shop_id = s.shop_id AND m.item_id = s.item_id AND m.model_id = s.model_id
				LEFT JOIN {$items} i ON i.shop_id = s.shop_id AND i.item_id = s.item_id
				LEFT JOIN {$rules} r ON r.shop_id = s.shop_id AND r.item_id = s.item_id AND r.model_id = s.model_id
				WHERE s.shop_id = %d{$where} ORDER BY s.next_at, s.item_id, s.model_id{$tail}",
				$params
			),
			ARRAY_A
		);
		return (array) $rows;
	}

	/**
	 * Every model the shop has on Shopee, with its sync row when it has one (sync_id = null otherwise).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function catalog( int $shop_id ): array {
		global $wpdb;
		$sync     = Tables::name( 'stock_sync' );
		$models   = Tables::name( 'models' );
		$items    = Tables::name( 'items' );
		$rules    = Tables::name( 'stock_rules' );
		$statuses = ProductRepository::ACTIVE_STATUSES;
		$in       = Db::placeholders( $statuses );
		$rows     = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT m.item_id, m.model_id, m.sku, m.model_name, m.stock_seller, m.stock_available, m.stock_reserved, m.synced_at, i.item_name, i.item_status, i.image_url,
					s.id AS sync_id, s.dirty, s.attempts, s.last_error, s.note, s.pushed_stock, s.pushed_at, s.next_at,
					r.rule_mode, r.rule_value, r.rule_note
				FROM {$models} m JOIN {$items} i ON i.shop_id = m.shop_id AND i.item_id = m.item_id
				LEFT JOIN {$sync} s ON s.shop_id = m.shop_id AND s.item_id = m.item_id AND s.model_id = m.model_id
				LEFT JOIN {$rules} r ON r.shop_id = m.shop_id AND r.item_id = m.item_id AND r.model_id = m.model_id
				WHERE m.shop_id = %d AND i.item_status IN ({$in}) ORDER BY i.item_name, m.item_id, m.model_id",
				array_merge( [ $shop_id ], $statuses )
			),
			ARRAY_A
		);
		return (array) $rows;
	}

	/**
	 * @return array{enabled:int,waiting:int,failing:int,last_push:int}
	 */
	public function stats( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS enabled, SUM(CASE WHEN dirty > 0 THEN 1 ELSE 0 END) AS waiting, SUM(CASE WHEN attempts >= %d THEN 1 ELSE 0 END) AS failing, MAX(pushed_at) AS last_push FROM {$table} WHERE shop_id = %d",
				self::ALERT_ATTEMPTS,
				$shop_id
			),
			ARRAY_A
		);
		return [
			'enabled'   => (int) ( $row['enabled'] ?? 0 ),
			'waiting'   => (int) ( $row['waiting'] ?? 0 ),
			'failing'   => (int) ( $row['failing'] ?? 0 ),
			'last_push' => (int) ( $row['last_push'] ?? 0 ),
		];
	}

	/** Is there a model to push now, or a changed order that may concern a chosen model? */
	public function has_work( int $shop_id, ?int $now = null ): bool {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		$since = $this->oldest_since( $shop_id );
		if ( null === $since ) {
			return false;
		}
		$due = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE shop_id = %d AND dirty > 0 AND next_at <= %d", $shop_id, $now ?? time() ) );
		if ( $due > 0 ) {
			return true;
		}
		$orders = Tables::name( 'orders' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$orders} WHERE shop_id = %d AND stock_dirty = 1 AND (create_time >= %d OR order_status = 'CANCELLED')", $shop_id, $since ) ) > 0;
	}

	/** Take a row for pushing. A change in WooCommerce from here on marks it dirty again. */
	public function claim( int $id ): void {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET dirty = %d WHERE id = %d", self::PUSHING, $id ) ) );
	}

	public function link( int $id, int $woo_id, int $stock_id ): void {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET woo_id = %d, stock_id = %d WHERE id = %d", $woo_id, $stock_id, $id ) ) );
	}

	/**
	 * A claimed row is settled (pushed, already right, or cannot be pushed). Stays dirty when WooCommerce changed
	 * meanwhile.
	 *
	 * @param string   $note    Why the number is not the wanted one ('' when it is).
	 * @param int|null $pushed  Stock written to Shopee, null when nothing was written.
	 * @param int      $next_at With a note: do not look again before this time unless WooCommerce changes.
	 */
	public function settle( int $id, string $note, ?int $pushed, int $next_at, int $now ): void {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET attempts = 0, last_error = '', note = %s, checked_at = %d WHERE id = %d", self::cut( $note ), $now, $id ) ) );
		if ( null !== $pushed ) {
			Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET pushed_stock = %d, pushed_at = %d WHERE id = %d", $pushed, $now, $id ) ) );
		}
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET dirty = %d, next_at = %d WHERE id = %d AND dirty = %d", self::IDLE, $next_at, $id, self::PUSHING ) ) );
	}

	/** Shopee refused: try again later, less and less often. */
	public function fail( int $id, int $attempts, string $error, int $now ): void {
		global $wpdb;
		$table    = Tables::name( 'stock_sync' );
		$attempts = min( 200, $attempts + 1 );
		Db::check(
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET dirty = %d, attempts = %d, last_error = %s, next_at = %d, checked_at = %d WHERE id = %d",
					self::DIRTY,
					$attempts,
					self::cut( $error ),
					$now + StockPlan::backoff( $attempts ),
					$now,
					$id
				)
			)
		);
	}

	/**
	 * Keep the synced product tables in step with what Shopee has (or has just been given).
	 *
	 * @param int|null $available Stock on sale.
	 */
	public function save_shopee_stock( int $shop_id, int $item_id, int $model_id, int $seller, ?int $available ): void {
		global $wpdb;
		$models = Tables::name( 'models' );
		$items  = Tables::name( 'items' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$models} SET stock_seller = %d WHERE shop_id = %d AND item_id = %d AND model_id = %d", $seller, $shop_id, $item_id, $model_id ) ) );
		if ( null === $available ) {
			return;
		}
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$models} SET stock_available = %d WHERE shop_id = %d AND item_id = %d AND model_id = %d", max( 0, $available ), $shop_id, $item_id, $model_id ) ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(stock_available) FROM {$models} WHERE shop_id = %d AND item_id = %d", $shop_id, $item_id ) );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$items} SET stock_total = %d WHERE shop_id = %d AND item_id = %d", $total, $shop_id, $item_id ) ) );
	}

	/** Oldest start time among the chosen models, null when none is chosen. */
	public function oldest_since( int $shop_id ): ?int {
		global $wpdb;
		$table = Tables::name( 'stock_sync' );
		$since = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(since) FROM {$table} WHERE shop_id = %d", $shop_id ) );
		return null === $since ? null : (int) $since;
	}

	/**
	 * Orders from before the sync started never change the Woo stock. Cancelled ones stay in the queue: Shopee has
	 * just raised its own stock, so it has to be compared again.
	 */
	public function skip_old_orders( int $shop_id, int $since ): void {
		global $wpdb;
		$orders = Tables::name( 'orders' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$orders} SET stock_dirty = 0 WHERE shop_id = %d AND stock_dirty = 1 AND create_time < %d AND order_status <> 'CANCELLED'", $shop_id, $since ) ) );
	}

	/**
	 * New or changed orders, oldest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function changed_orders( int $shop_id, int $after_id, int $limit ): array {
		global $wpdb;
		$orders = Tables::name( 'orders' );
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, order_sn, order_status, create_time, update_time, pickup_done_time, cancel_reason, fulfillment_flag, synced_at FROM {$orders} WHERE shop_id = %d AND stock_dirty = 1 AND id > %d ORDER BY id LIMIT %d",
				$shop_id,
				$after_id,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * The order has been counted. Left for the next run when it changed again meanwhile.
	 *
	 * @param array<string,mixed> $order Row of changed_orders().
	 */
	public function order_done( int $shop_id, array $order ): void {
		global $wpdb;
		$orders = Tables::name( 'orders' );
		Db::check(
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$orders} SET stock_dirty = 0 WHERE shop_id = %d AND order_sn = %s AND update_time = %d AND order_status = %s",
					$shop_id,
					$order['order_sn'],
					$order['update_time'],
					$order['order_status']
				)
			)
		);
	}

	/**
	 * Units per model of each order.
	 *
	 * @param string[] $order_sns Orders.
	 * @return array<string,array<string,array{qty:int,sku:string}>> order_sn => "item:model" => units.
	 */
	public function order_lines( int $shop_id, array $order_sns ): array {
		global $wpdb;
		if ( ! $order_sns ) {
			return [];
		}
		$table = Tables::name( 'order_items' );
		$in    = Db::placeholders( $order_sns );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT order_sn, item_id, model_id, MAX(sku) AS sku, SUM(quantity) AS qty FROM {$table} WHERE shop_id = %d AND order_sn IN ({$in}) GROUP BY order_sn, item_id, model_id",
				array_merge( [ $shop_id ], $order_sns )
			),
			ARRAY_A
		);
		$out   = [];
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['order_sn'] ][ $row['item_id'] . ':' . $row['model_id'] ] = [
				'qty' => max( 0, (int) $row['qty'] ),
				'sku' => (string) $row['sku'],
			];
		}
		return $out;
	}

	/**
	 * @param string[] $order_sns Orders.
	 * @return array<string,array<string,array<string,mixed>>> order_sn => "item:model" => row.
	 */
	public function moves( int $shop_id, array $order_sns ): array {
		global $wpdb;
		if ( ! $order_sns ) {
			return [];
		}
		$table = Tables::name( 'stock_moves' );
		$in    = Db::placeholders( $order_sns );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT * FROM {$table} WHERE shop_id = %d AND order_sn IN ({$in})",
				array_merge( [ $shop_id ], $order_sns )
			),
			ARRAY_A
		);
		$out   = [];
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['order_sn'] ][ $row['item_id'] . ':' . $row['model_id'] ] = $row;
		}
		return $out;
	}

	/**
	 * First time an order is seen for a model: a row with no units taken yet.
	 *
	 * @param int $woo_id 0 when no Woo product takes part: the order is then never counted for this model.
	 * @return array<string,mixed>
	 */
	public function add_move( int $shop_id, string $order_sn, int $item_id, int $model_id, int $woo_id, int $now ): array {
		global $wpdb;
		$table = Tables::name( 'stock_moves' );
		Db::check(
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$table} (shop_id, order_sn, item_id, model_id, woo_id, qty, shipped, created_at, updated_at) VALUES (%d, %s, %d, %d, %d, 0, 0, %d, %d)",
					$shop_id,
					$order_sn,
					$item_id,
					$model_id,
					$woo_id,
					$now,
					$now
				)
			)
		);
		return (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND order_sn = %s AND item_id = %d AND model_id = %d", $shop_id, $order_sn, $item_id, $model_id ), ARRAY_A );
	}

	/**
	 * Record the units an order now holds. Compare-and-swap: false when another process already changed the row.
	 */
	public function set_move( int $id, int $from, int $to, bool $shipped, int $now ): bool {
		global $wpdb;
		$table  = Tables::name( 'stock_moves' );
		$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET qty = %d, shipped = %d, updated_at = %d WHERE id = %d AND qty = %d", $to, $shipped ? 1 : 0, $now, $id, $from ) );
		Db::check( $result );
		return 1 === (int) $result;
	}

	/**
	 * @param array{item_id?:int,model_id?:int,woo_id?:int,sku?:string,order_sn?:string,old?:?int,new?:?int,note?:string} $entry Entry.
	 */
	public function log( int $shop_id, string $kind, array $entry, int $now ): void {
		Db::insert_many(
			Tables::name( 'stock_log' ),
			[
				[
					'shop_id'    => $shop_id,
					'created_at' => $now,
					'kind'       => $kind,
					'item_id'    => (int) ( $entry['item_id'] ?? 0 ),
					'model_id'   => (int) ( $entry['model_id'] ?? 0 ),
					'woo_id'     => (int) ( $entry['woo_id'] ?? 0 ),
					'sku'        => (string) ( $entry['sku'] ?? '' ),
					'order_sn'   => (string) ( $entry['order_sn'] ?? '' ),
					'old_qty'    => $entry['old'] ?? null,
					'new_qty'    => $entry['new'] ?? null,
					'note'       => self::cut( (string) ( $entry['note'] ?? '' ) ),
				],
			]
		);
	}

	/**
	 * @return array<int,array<string,mixed>> Newest first.
	 */
	public function recent_log( int $shop_id, int $limit, string $search = '' ): array {
		global $wpdb;
		$table  = Tables::name( 'stock_log' );
		$where  = '';
		$params = [ $shop_id ];
		if ( '' !== $search ) {
			$where    = ' AND (sku = %s OR order_sn = %s)';
			$params[] = $search;
			$params[] = $search;
		}
		$params[] = $limit;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d{$where} ORDER BY id DESC LIMIT %d", $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built above.
	}

	public static function prune_log( int $now ): int {
		global $wpdb;
		$table = Tables::name( 'stock_log' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %d", $now - self::KEEP_LOG_DAYS * DAY_IN_SECONDS ) );
	}

	private static function cut( string $text ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 250 ) : substr( $text, 0, 250 );
	}
}
