<?php
/**
 * The WooCommerce side of the catalogue: an overview of every product for the comparison, and everything about one
 * product for a Shopee draft.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class WooCatalog {

	/** Mã sản phẩm Shopee mà sản phẩm Woo này được ghép với (ghi khi tạo từ bản nháp). */
	const LINK_META = '_opl_shopee_item_id';

	/** Đánh dấu ở biến thể: món này cố ý không bán trên Shopee, đừng báo thiếu. */
	const SKIP_META = '_opl_shopee_skip';

	const TYPES = [ 'simple', 'variable' ];

	/**
	 * Straight from the database: the page compares everything at once.
	 *
	 * @return array<int,array{id:int,name:string,status:string,sku:string,variable:bool,categories:int[],units:array<int,array{id:int,sku:string,name:string,price:?int,regular:?int,stock:?int,skip:bool}>}>
	 *         product_id => product. A product without variations is its own only unit. price is what customers pay now;
	 *         stock null = not managed; skip = the owner does not sell it on Shopee.
	 */
	public function products(): array {
		global $wpdb;
		$lookup = Tables::woo( 'wc_product_meta_lookup' );
		if ( '' === $lookup ) {
			return [];
		}
		$rows  = $wpdb->get_results(
			"SELECT p.ID, p.post_type, p.post_parent, p.post_title, p.post_status, CASE WHEN p.post_type = 'product_variation' THEN p.post_excerpt ELSE '' END AS summary,
				l.sku, l.min_price, l.stock_quantity
			FROM {$wpdb->posts} p LEFT JOIN {$lookup} l ON l.product_id = p.ID
			WHERE p.post_type IN ('product','product_variation') AND p.post_status IN ('publish','private','draft','pending','future')
			ORDER BY p.post_title, p.ID", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no values.
			ARRAY_A
		);
		$meta  = self::meta();
		$in    = self::categories();
		$out   = [];
		$stock = [];
		foreach ( (array) $rows as $row ) {
			if ( 'product' !== $row['post_type'] ) {
				continue;
			}
			$id           = (int) $row['ID'];
			$out[ $id ]   = [
				'id'         => $id,
				'name'       => (string) $row['post_title'],
				'status'     => (string) $row['post_status'],
				'sku'        => trim( (string) $row['sku'] ),
				'variable'   => false,
				'categories' => $in[ $id ] ?? [],
				'units'      => [ self::unit( $row, '', null, $meta[ $id ] ?? [] ) ],
			];
			$stock[ $id ] = null === $row['stock_quantity'] ? null : (int) floor( (float) $row['stock_quantity'] );
		}
		foreach ( (array) $rows as $row ) {
			$parent = (int) $row['post_parent'];
			if ( 'product_variation' !== $row['post_type'] || ! isset( $out[ $parent ] ) ) {
				continue;
			}
			if ( ! $out[ $parent ]['variable'] ) {
				$out[ $parent ]['variable'] = true;
				$out[ $parent ]['units']    = [];
			}
			$out[ $parent ]['units'][] = self::unit( $row, self::option_names( (string) $row['summary'] ), $stock[ $parent ], $meta[ (int) $row['ID'] ] ?? [] );
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,string>> Product or variation id => its price before a sale, and whether it is skipped.
	 */
	private static function meta(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s) AND meta_value <> ''", '_regular_price', self::SKIP_META ), ARRAY_A );
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['post_id'] ][ (string) $row['meta_key'] ] = (string) $row['meta_value'];
		}
		return $out;
	}

	/**
	 * @return array<int,int[]> Product => its categories.
	 */
	private static function categories(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT r.object_id, t.term_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE t.taxonomy = 'product_cat' ORDER BY t.term_id", ARRAY_A );
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['object_id'] ][] = (int) $row['term_id'];
		}
		return $out;
	}

	/** WooCommerce keeps "Phân loại: Mặt dây, Size: 8" in the excerpt of a variation. */
	private static function option_names( string $summary ): string {
		return trim( (string) preg_replace( '/(^|, )[^:,]+: /u', '$1', $summary ) );
	}

	/**
	 * @param array<string,mixed>  $row    Row.
	 * @param int|null             $parent Stock of the parent, used when the variation has none of its own.
	 * @param array<string,string> $meta   meta() of this one.
	 * @return array{id:int,sku:string,name:string,price:?int,regular:?int,stock:?int,skip:bool}
	 */
	private static function unit( array $row, string $name, ?int $parent, array $meta ): array {
		$price = null === $row['min_price'] ? null : Money::minor_or_null( (string) $row['min_price'] );
		return [
			'id'      => (int) $row['ID'],
			'sku'     => trim( (string) $row['sku'] ),
			'name'    => $name,
			'price'   => $price,
			'regular' => Money::minor_or_null( $meta['_regular_price'] ?? '' ) ?? $price,
			'stock'   => null === $row['stock_quantity'] ? $parent : (int) floor( (float) $row['stock_quantity'] ),
			'skip'    => ! empty( $meta[ self::SKIP_META ] ),
		];
	}

	/**
	 * Everything a Shopee listing needs from one product.
	 *
	 * @return array{id:int,name:string,sku:string,status:string,short:string,description:string,images:int[],tags:string[],categories:int[],attributes:array<int,array{name:string,values:string[]}>,weight:?float,size:array<int,float>,tiers:array<int,array{name:string,options:string[]}>,units:array<int,array{id:int,sku:string,options:string[],price:float,regular:float,stock:?int,image:int}>}|null
	 *         null when it does not exist or is not a simple or variable product. images are attachment ids, weight in kg, size in cm.
	 */
	public function detail( int $product_id ): ?array {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof \WC_Product || ! in_array( $product->get_type(), self::TYPES, true ) ) {
			return null;
		}
		[ $facts, $tiers ] = self::attributes( $product );

		$units = [];
		if ( $product instanceof \WC_Product_Variable ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child instanceof \WC_Product_Variation && 'publish' === $child->get_status() ) {
					$units[] = self::detail_unit( $child, $tiers );
				}
			}
		} else {
			$units[] = self::detail_unit( $product, [] );
		}
		$tags = get_the_terms( $product_id, 'product_tag' );
		return [
			'id'          => $product_id,
			'name'        => $product->get_name(),
			'sku'         => $product->get_sku(),
			'status'      => $product->get_status(),
			'short'       => $product->get_short_description(),
			'description' => $product->get_description(),
			'images'      => self::images( $product ),
			'tags'        => is_array( $tags ) ? array_map( 'strval', wp_list_pluck( $tags, 'name' ) ) : [],
			'categories'  => array_map( 'intval', $product->get_category_ids() ),
			'attributes'  => $facts,
			'weight'      => is_numeric( $product->get_weight() ) ? (float) wc_get_weight( (float) $product->get_weight(), 'kg' ) : null,
			'size'        => array_map(
				static function ( $value ): float {
					return is_numeric( $value ) ? (float) wc_get_dimension( (float) $value, 'cm' ) : 0.0;
				},
				[ $product->get_length(), $product->get_width(), $product->get_height() ]
			),
			'tiers'       => array_values( $tiers ),
			'units'       => $units,
		];
	}

	/**
	 * What a product shows to customers: texts, pictures in order, videos.
	 *
	 * @return array{id:int,name:string,sku:string,status:string,short:string,description:string,tags:string[],categories:int[],images:int[],videos:int[]}|null
	 *         null when it does not exist. images and videos are attachment ids.
	 */
	public function content( int $product_id ): ?array {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof \WC_Product || ! in_array( $product->get_type(), self::TYPES, true ) || 'trash' === $product->get_status() ) {
			return null;
		}
		$tags = get_the_terms( $product_id, 'product_tag' );
		return [
			'id'          => $product_id,
			'name'        => $product->get_name(),
			'sku'         => $product->get_sku(),
			'status'      => $product->get_status(),
			'short'       => $product->get_short_description(),
			'description' => $product->get_description(),
			'tags'        => is_array( $tags ) ? array_map( 'strval', wp_list_pluck( $tags, 'name' ) ) : [],
			'categories'  => array_map( 'intval', $product->get_category_ids() ),
			'images'      => self::images( $product ),
			'videos'      => ShopeeVideo::of_product( $product_id ),
		];
	}

	/**
	 * What the product says of itself, and what a customer can choose.
	 *
	 * @return array{0:array<int,array{name:string,values:string[]}>,1:string[]} Facts, and every option of every choice.
	 */
	public static function facts( int $product_id ): array {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof \WC_Product ) {
			return [ [], [] ];
		}
		[ $facts, $tiers ] = self::attributes( $product );
		return [ $facts, array_merge( [], ...array_column( array_values( $tiers ), 'options' ) ) ];
	}

	/**
	 * @return array{0:array<int,array{name:string,values:string[]}>,1:array<string,array{name:string,options:string[]}>} Facts, and
	 *         the attributes that make the variations, by slug.
	 */
	private static function attributes( \WC_Product $product ): array {
		$facts = [];
		$tiers = [];
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}
			$values = $attribute->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attribute->get_name(), [ 'fields' => 'names' ] ) : $attribute->get_options();
			$values = array_values( Text::filled( array_map( 'strval', is_array( $values ) ? $values : [] ) ) );
			$label  = wc_attribute_label( $attribute->get_name(), $product );
			if ( $attribute->get_variation() && $product->is_type( 'variable' ) ) {
				$tiers[ sanitize_title( $attribute->get_name() ) ] = [
					'name'    => $label,
					'options' => $values,
				];
			} elseif ( $values ) {
				$facts[] = [
					'name'   => $label,
					'values' => $values,
				];
			}
		}
		return [ $facts, $tiers ];
	}

	/**
	 * @return int[] Attachment ids, the cover first; files that were deleted are left out.
	 */
	public static function images( \WC_Product $product ): array {
		return self::pictures( $product->get_image_id(), $product->get_gallery_image_ids() );
	}

	/**
	 * @param mixed $cover   Attachment id.
	 * @param mixed $gallery Attachment ids.
	 * @return int[] The same for what is saved, see images().
	 */
	public static function pictures( $cover, $gallery ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', array_merge( [ $cover ], (array) $gallery ) ) ) ) );
		return array_values( array_filter( $ids, 'wp_attachment_is_image' ) );
	}

	/**
	 * @param \WC_Product                                          $product Simple product or variation.
	 * @param array<string,array{name:string,options:string[]}> $tiers   Attributes that make the variations, by slug.
	 * @return array{id:int,sku:string,options:string[],price:float,regular:float,stock:?int,image:int}
	 */
	private static function detail_unit( \WC_Product $product, array $tiers ): array {
		$options = [];
		$chosen  = $product instanceof \WC_Product_Variation ? $product->get_attributes() : [];
		foreach ( $tiers as $slug => $tier ) {
			$value = (string) ( $chosen[ $slug ] ?? '' );
			foreach ( $tier['options'] as $option ) {
				if ( '' !== $value && sanitize_title( $option ) === sanitize_title( $value ) ) {
					$value = $option; // Thuộc tính dùng chung lưu slug, Shopee cần tên.
					break;
				}
			}
			$options[] = $value;
		}
		return [
			'id'      => $product->get_id(),
			'sku'     => $product instanceof \WC_Product_Variation ? (string) $product->get_sku( 'edit' ) : $product->get_sku(),
			'options' => $options,
			'price'   => (float) $product->get_price(),
			'regular' => (float) $product->get_regular_price(),
			'stock'   => $product->managing_stock() ? max( 0, (int) $product->get_stock_quantity() ) : null,
			'image'   => (int) ( $product instanceof \WC_Product_Variation ? $product->get_image_id( 'edit' ) : 0 ),
			'skip'    => (bool) $product->get_meta( self::SKIP_META ),
		];
	}
}
