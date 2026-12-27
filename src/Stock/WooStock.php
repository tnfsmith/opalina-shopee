<?php
/**
 * WooCommerce side of the stock sync: find products by SKU, read and change their stock.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Stock;

use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;

defined( 'ABSPATH' ) || exit;

final class WooStock {

	const PROBLEMS = [
		'no_sku'    => 'Chưa có SKU trên Shopee.',
		'missing'   => 'Không có SKU này trên Woo.',
		'many'      => 'SKU này có ở nhiều sản phẩm Woo.',
		'unmanaged' => 'Sản phẩm Woo chưa bật quản lý số lượng tồn.',
	];

	/** @var callable|null */
	private $adjuster;

	/**
	 * @param callable|null $adjuster fn( woo_id, delta ): array{old:int,new:int}|null, replaces WooCommerce in tests.
	 */
	public function __construct( ?callable $adjuster = null ) {
		$this->adjuster = $adjuster;
	}

	/** SKUs are compared the way the database does it: ignoring case. */
	public static function key( string $sku ): string {
		$sku = trim( $sku );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $sku ) : strtolower( $sku );
	}

	/**
	 * Look up products by SKU, straight from WooCommerce's lookup table (never a cached product object).
	 *
	 * @param string[] $skus SKUs.
	 * @return array<string,array{woo_id:int,stock_id:int,qty:int,problem:string}> keyed by self::key(). stock_id is the
	 *                       product that holds the quantity: the parent when a variation follows its parent's stock.
	 */
	public function find( array $skus ): array {
		global $wpdb;
		$out  = [];
		$list = [];
		foreach ( $skus as $sku ) {
			$sku = trim( (string) $sku );
			$key = self::key( $sku );
			if ( isset( $out[ $key ] ) ) {
				continue;
			}
			$out[ $key ] = self::match( '' === $sku ? 'no_sku' : 'missing' );
			if ( '' !== $sku ) {
				$list[] = $sku;
			}
		}
		$lookup = Tables::woo( 'wc_product_meta_lookup' );
		if ( ! $list || '' === $lookup ) {
			return $out;
		}
		$found   = [];
		$parents = [];
		foreach ( array_chunk( $list, 300 ) as $chunk ) {
			$in   = Db::placeholders( $chunk );
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT l.product_id, l.sku, l.stock_quantity, p.post_type, p.post_parent FROM {$lookup} l JOIN {$wpdb->posts} p ON p.ID = l.product_id
					WHERE l.sku IN ({$in}) AND p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft')", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					$chunk
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				$found[ self::key( (string) $row['sku'] ) ][] = $row;
				if ( null === $row['stock_quantity'] && 'product_variation' === $row['post_type'] && (int) $row['post_parent'] > 0 ) {
					$parents[ (int) $row['post_parent'] ] = null;
				}
			}
		}
		foreach ( array_chunk( array_keys( $parents ), 300 ) as $chunk ) {
			$in   = Db::placeholders( $chunk, '%d' );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT product_id, stock_quantity FROM {$lookup} WHERE product_id IN ({$in})", $chunk ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			foreach ( (array) $rows as $row ) {
				$parents[ (int) $row['product_id'] ] = $row['stock_quantity'];
			}
		}
		// Tắt quản lý kho chung của WooCommerce thì bảng tra cứu vẫn còn số cũ: không được lấy số đó ghi lên Shopee.
		$managed = 'yes' === get_option( 'woocommerce_manage_stock' );
		foreach ( $found as $key => $rows ) {
			if ( ! isset( $out[ $key ] ) ) {
				continue;
			}
			if ( count( $rows ) > 1 ) {
				$out[ $key ] = self::match( 'many' );
				continue;
			}
			$woo_id   = (int) $rows[0]['product_id'];
			$stock_id = $woo_id;
			$qty      = $rows[0]['stock_quantity'];
			if ( null === $qty && isset( $parents[ (int) $rows[0]['post_parent'] ] ) ) {
				$stock_id = (int) $rows[0]['post_parent'];
				$qty      = $parents[ $stock_id ];
			}
			$out[ $key ] = null === $qty || ! $managed ? self::match( 'unmanaged', $woo_id, $woo_id ) : self::match( '', $woo_id, $stock_id, (int) floor( (float) $qty ) );
		}
		return $out;
	}

	/**
	 * Add (or, when negative, take) units. WooCommerce updates the quantity in one SQL statement, so orders placed on
	 * the website at the same moment are not lost.
	 *
	 * @return array{old:int,new:int}|null null when the product is gone or its quantity is not managed.
	 */
	public function adjust( int $woo_id, int $delta ): ?array {
		if ( null !== $this->adjuster ) {
			return call_user_func( $this->adjuster, $woo_id, $delta );
		}
		$product = wc_get_product( $woo_id );
		if ( ! $product instanceof \WC_Product || ! $product->managing_stock() ) {
			return null;
		}
		$new = wc_update_product_stock( $product, abs( $delta ), $delta < 0 ? 'decrease' : 'increase' );
		if ( ! is_numeric( $new ) ) {
			return null;
		}
		$new = (int) floor( (float) $new );
		return [
			'old' => $new - $delta,
			'new' => $new,
		];
	}

	/**
	 * Give one product or variation this quantity of its own; managing it is switched on when it was not.
	 *
	 * @return bool false when the product is gone or its quantity is that of its variations.
	 */
	public function set( int $woo_id, int $qty ): bool {
		$product = wc_get_product( $woo_id );
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variable' ) ) {
			return false;
		}
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $qty );
		$product->save(); // WooCommerce tự tính lại còn hàng hay hết hàng, cả ở sản phẩm cha.
		return true;
	}

	/**
	 * @return array{woo_id:int,stock_id:int,qty:int,problem:string}
	 */
	private static function match( string $problem, int $woo_id = 0, int $stock_id = 0, int $qty = 0 ): array {
		return [
			'woo_id'   => $woo_id,
			'stock_id' => $stock_id,
			'qty'      => $qty,
			'problem'  => $problem,
		];
	}
}
