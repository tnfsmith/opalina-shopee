<?php
/**
 * Items and models persistence.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Mapper\ItemMapper;

defined( 'ABSPATH' ) || exit;

final class ProductRepository {

	/** Trạng thái coi là "đang tồn tại" trên Shopee. */
	const ACTIVE_STATUSES = [ 'NORMAL', 'UNLIST', 'BANNED', 'REVIEWING' ];

	/**
	 * @param array<string,mixed>      $base   Base info.
	 * @param array<string,mixed>|null $extra  Extra info.
	 * @param array<string,mixed>|null $models Model list response.
	 */
	public function save_item( array $base, ?array $extra, ?array $models, int $shop_id ): int {
		global $wpdb;
		$mapped  = ItemMapper::map( $base, $extra, $models, $shop_id, time() );
		$item    = $mapped['item'];
		$item_id = (int) $item['item_id'];
		if ( null === $extra ) {
			// Không ghi đè số liệu lượt bán/xem khi lần này không lấy được extra info.
			foreach ( [ 'sale', 'views', 'likes', 'rating_star', 'comment_count' ] as $column ) {
				unset( $item[ $column ] );
			}
		}
		Db::upsert( Tables::name( 'items' ), $item, [ 'shop_id', 'item_id' ] );

		$table = Tables::name( 'models' );
		$keep  = [];
		foreach ( $mapped['models'] as $row ) {
			Db::upsert( $table, $row, [ 'shop_id', 'item_id', 'model_id' ] );
			$keep[] = (int) $row['model_id'];
		}
		// Xóa biến thể không còn trên Shopee.
		if ( $keep ) {
			$in = Db::placeholders( $keep, '%d' );
			Db::check(
				$wpdb->query(
					$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
						"DELETE FROM {$table} WHERE shop_id = %d AND item_id = %d AND model_id NOT IN ({$in})",
						array_merge( [ $shop_id, $item_id ], $keep )
					)
				)
			);
		}
		return $item_id;
	}

	/**
	 * Update only the status (deleted items cannot be fetched in detail).
	 *
	 * @param array<int,array{item_id:int,item_status:string,update_time:int}> $items Items.
	 */
	public function update_statuses( array $items, int $shop_id ): void {
		global $wpdb;
		$table = Tables::name( 'items' );
		foreach ( $items as $item ) {
			Db::check(
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET item_status = %s, update_time = %d, synced_at = %d WHERE shop_id = %d AND item_id = %d",
						$item['item_status'],
						$item['update_time'],
						time(),
						$shop_id,
						$item['item_id']
					)
				)
			);
		}
	}

	/** Đánh dấu sản phẩm không còn thấy sau một lượt quét toàn bộ. */
	public function mark_missing( int $shop_id, int $before ): int {
		global $wpdb;
		$table = Tables::name( 'items' );
		$in    = Db::placeholders( self::ACTIVE_STATUSES );
		return (int) $wpdb->query(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"UPDATE {$table} SET item_status = 'MISSING' WHERE shop_id = %d AND synced_at < %d AND item_status IN ({$in})",
				array_merge( [ $shop_id, $before ], self::ACTIVE_STATUSES )
			)
		);
	}

	/**
	 * @return array{items:int,models:int}
	 */
	public function counts( int $shop_id ): array {
		global $wpdb;
		$items  = Tables::name( 'items' );
		$models = Tables::name( 'models' );
		return [
			'items'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$items} WHERE shop_id = %d", $shop_id ) ),
			'models' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$models} WHERE shop_id = %d", $shop_id ) ),
		];
	}
}
