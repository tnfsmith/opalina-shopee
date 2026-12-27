<?php
/**
 * The Shopee side of the catalogue, from the products already synced (no API call).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\ProductRepository;
use Opalina\ShopeeSync\Db\Tables;

defined( 'ABSPATH' ) || exit;

final class ShopeeCatalog {

	/**
	 * @return array<int,array{id:int,name:string,status:string,image:string,sku:string,units:array<int,array{id:int,sku:string,own_sku:string,name:string,price:?int,now:?int,stock:?int}>}>
	 *         item_id => item. Prices in minor units: price before discounts, now = what buyers pay. sku is the one orders carry (the item's SKU when the model has none).
	 */
	public function items( int $shop_id ): array {
		global $wpdb;
		$items    = Tables::name( 'items' );
		$models   = Tables::name( 'models' );
		$statuses = ProductRepository::ACTIVE_STATUSES;
		$in       = Db::placeholders( $statuses );
		$rows     = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT i.item_id, i.item_name, i.item_sku, i.item_status, i.image_url, m.model_id, m.sku, m.model_sku, m.model_name, m.original_price, m.current_price, m.stock_seller, m.stock_available
				FROM {$items} i JOIN {$models} m ON m.shop_id = i.shop_id AND m.item_id = i.item_id
				WHERE i.shop_id = %d AND i.item_status IN ({$in}) ORDER BY i.item_name, i.item_id, m.model_id",
				array_merge( [ $shop_id ], $statuses )
			),
			ARRAY_A
		);
		$out      = [];
		foreach ( (array) $rows as $row ) {
			$id = (int) $row['item_id'];
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = [
					'id'     => $id,
					'name'   => (string) $row['item_name'],
					'status' => (string) $row['item_status'],
					'image'  => (string) $row['image_url'],
					'sku'    => (string) $row['item_sku'],
					'units'  => [],
				];
			}
			$stock                 = $row['stock_seller'] ?? $row['stock_available'];
			$out[ $id ]['units'][] = [
				'id'      => (int) $row['model_id'],
				'sku'     => (string) $row['sku'],
				'own_sku' => (int) $row['model_id'] > 0 ? (string) $row['model_sku'] : (string) $row['item_sku'],
				'name'    => (string) $row['model_name'],
				'price'   => null === $row['original_price'] ? null : (int) $row['original_price'],
				'now'     => null === $row['current_price'] ? null : (int) $row['current_price'],
				'stock'   => null === $stock ? null : (int) $stock,
			];
		}
		return $out;
	}

	/**
	 * What Shopee said about the shop's products (get_item_base_info), for learning how the shop lists things.
	 *
	 * @return array<int,array<string,mixed>> item_id => base info.
	 */
	public function bases( int $shop_id, int $item_id = 0 ): array {
		global $wpdb;
		$items = Tables::name( 'items' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT item_id, raw FROM {$items} WHERE shop_id = %d AND item_status IN ('NORMAL','UNLIST') AND ( 0 = %d OR item_id = %d )", $shop_id, $item_id, $item_id ), ARRAY_A );
		$out   = [];
		foreach ( (array) $rows as $row ) {
			$raw = json_decode( (string) $row['raw'], true );
			if ( is_array( $raw['base'] ?? null ) ) {
				$out[ (int) $row['item_id'] ] = $raw['base'];
			}
		}
		return $out;
	}
}
