<?php
/**
 * How this shop lists products on Shopee: what it can copy from the shop's own most similar listing (category, brand,
 * weight, parcel size, shipping channels, attributes) and the rules Shopee sets for that category.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Api\ShopApi;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Mapper\ItemMapper;

defined( 'ABSPATH' ) || exit;

final class ShopeeStandard {

	/** input_type của get_attribute_tree. */
	const SINGLE      = 1;
	const COMBO       = 2;
	const TEXT        = 3;
	const MULTI       = 4;
	const MULTI_COMBO = 5;

	/** Kiểu cho nhập chữ ngoài danh sách. */
	const FREE = [ self::COMBO, self::TEXT, self::MULTI_COMBO ];

	const MAX_VALUES = 300;

	const CATEGORY_CACHE = 'opl_shopee_categories';

	/**
	 * The shop's listing that looks most like this name.
	 *
	 * @param array<int,array<string,mixed>> $bases     ShopeeCatalog::bases().
	 * @param int                            $preferred Item chosen by the user (0 = choose).
	 * @return array<string,mixed>|null Base info.
	 */
	public static function pick( array $bases, string $name, int $preferred = 0 ): ?array {
		if ( isset( $bases[ $preferred ] ) ) {
			return $bases[ $preferred ];
		}
		$best = null;
		$top  = -1.0;
		foreach ( $bases as $base ) {
			$score = empty( $base['category_id'] ) ? -2.0 : Text::score( $name, Field::str( $base['item_name'] ?? '', 255 ) );
			if ( $score > $top ) {
				$best = $base;
				$top  = $score;
			}
		}
		return $best;
	}

	/**
	 * @param array<string,mixed>|null $base pick().
	 * @return array{item_id:int,name:string,description:string,category_id:int,brand:array{id:int,name:string},weight:float,size:array<int,int>,channels:int[],days:int,location:string,size_chart:int,attributes:array<int,array{values:int[],text:string,unit:string}>}
	 *         Zeros and empty lists for what the listing does not say.
	 */
	public static function learn( ?array $base ): array {
		$base     = $base ?? [];
		$channels = [];
		foreach ( is_array( $base['logistic_info'] ?? null ) ? $base['logistic_info'] : [] as $channel ) {
			if ( ! empty( $channel['enabled'] ) && ! empty( $channel['logistic_id'] ) ) {
				$channels[] = (int) $channel['logistic_id'];
			}
		}
		$attributes = [];
		foreach ( is_array( $base['attribute_list'] ?? null ) ? $base['attribute_list'] : [] as $attribute ) {
			$values = [];
			$text   = '';
			$unit   = '';
			foreach ( is_array( $attribute['attribute_value_list'] ?? null ) ? $attribute['attribute_value_list'] : [] as $value ) {
				if ( ! empty( $value['value_id'] ) ) {
					$values[] = (int) $value['value_id'];
				} else {
					$text = Field::str( $value['original_value_name'] ?? '' );
				}
				$unit = Field::str( $value['value_unit'] ?? '', 20 );
			}
			$attributes[ (int) ( $attribute['attribute_id'] ?? 0 ) ] = [
				'values' => $values,
				'text'   => $text,
				'unit'   => $unit,
			];
		}
		$size = is_array( $base['dimension'] ?? null ) ? $base['dimension'] : [];
		return [
			'size_chart'  => (int) ( $base['size_chart_id'] ?? 0 ),
			'item_id'     => (int) ( $base['item_id'] ?? 0 ),
			'name'        => Field::str( $base['item_name'] ?? '', 255 ),
			'description' => WooDraft::description( $base ),
			'category_id' => (int) ( $base['category_id'] ?? 0 ),
			'brand'       => [
				'id'   => (int) ( $base['brand']['brand_id'] ?? 0 ),
				'name' => Field::str( $base['brand']['original_brand_name'] ?? '' ),
			],
			'weight'      => is_numeric( $base['weight'] ?? null ) ? (float) $base['weight'] : 0.0,
			'size'        => [ (int) ( $size['package_length'] ?? 0 ), (int) ( $size['package_width'] ?? 0 ), (int) ( $size['package_height'] ?? 0 ) ],
			'channels'    => $channels,
			'days'        => ! empty( $base['pre_order']['is_pre_order'] ) ? (int) ( $base['pre_order']['days_to_ship'] ?? 0 ) : 0,
			'location'    => ItemMapper::live_stock( $base )['locations'][0] ?? '',
			'attributes'  => $attributes,
		];
	}

	/**
	 * Ask Shopee for everything that limits a listing in one category.
	 *
	 * @param array{images:int,description:int} $declared ShopLimits::declared().
	 * @return array<string,mixed> See shape().
	 */
	public static function rules( ShopApi $api, int $category_id, array $declared ): array {
		$path  = self::path( self::categories( $api ), $category_id );
		$limit = $api->item_limit( $category_id );
		ShopLimits::remember( $category_id, $limit );
		return self::shape( $category_id, $path, ShopLimits::cap( $limit, $declared ), $api->attribute_tree( $category_id ), $api->brand_list( $category_id ), $api->channels() );
	}

	/**
	 * @param array<int,array{id:int,parent:int,name:string,leaf:bool}> $categories categories().
	 * @return array{name:string,leaf:bool} Name with the parents.
	 */
	public static function path( array $categories, int $category_id ): array {
		$names = [];
		$leaf  = $categories[ $category_id ]['leaf'] ?? false;
		$id    = $category_id;
		for ( $level = 0; $level < 6 && isset( $categories[ $id ] ); $level++ ) {
			array_unshift( $names, $categories[ $id ]['name'] );
			$id = $categories[ $id ]['parent'];
		}
		return [
			'name' => implode( ' › ', $names ),
			'leaf' => $leaf,
		];
	}

	/**
	 * @return array<int,array{id:int,parent:int,name:string,leaf:bool}> category_id => category, kept for a day.
	 */
	public static function categories( ShopApi $api ): array {
		$saved = get_transient( self::CATEGORY_CACHE );
		if ( ! is_array( $saved ) || ! $saved ) {
			$saved = array_column( $api->categories(), null, 'id' );
			set_transient( self::CATEGORY_CACHE, $saved, DAY_IN_SECONDS );
		}
		return $saved;
	}

	/**
	 * @param array{name:string,leaf:bool}                   $path     path().
	 * @param array<string,mixed>                            $limit    get_item_limit.
	 * @param array<int,array<string,mixed>>                 $tree     get_attribute_tree.
	 * @param array{brands:array<int,string>,mandatory:bool} $brands   brand_list().
	 * @param array<int,array<string,mixed>>                 $channels get_channel_list.
	 * @return array{category_id:int,category:string,leaf:bool,name:int[],description:int[],price:int[],stock:int[],images:int[],tier:int,option:int,days:int[],size:bool,size_chart:bool,gtin:string,brand_required:bool,brands:array<int,string>,attributes:array<int,array{id:int,name:string,required:bool,type:int,units:string[],max:int,values:array<int,string>}>,channels:array<int,array{id:int,name:string,min:float,max:float,forced:bool}>}
	 *         Pairs are [ min, max ]; 0 = Shopee gave no limit.
	 */
	public static function shape( int $category_id, array $path, array $limit, array $tree, array $brands, array $channels ): array {
		$pair       = static function ( string $key, int $min, int $max ) use ( $limit ): array {
			return self::pair( $limit, $key, $min, $max );
		};
		$attributes = [];
		foreach ( $tree as $row ) {
			$info   = is_array( $row['attribute_info'] ?? null ) ? $row['attribute_info'] : [];
			$units  = 2 === (int) ( $info['format_type'] ?? 1 ) && is_array( $info['attribute_unit_list'] ?? null ) ? $info['attribute_unit_list'] : [];
			$values = [];
			foreach ( array_slice( is_array( $row['attribute_value_list'] ?? null ) ? $row['attribute_value_list'] : [], 0, self::MAX_VALUES ) as $value ) {
				$values[ (int) ( $value['value_id'] ?? 0 ) ] = self::local_name( $value );
			}
			$attributes[] = [
				'id'       => (int) ( $row['attribute_id'] ?? 0 ),
				'name'     => self::local_name( $row ),
				'required' => ! empty( $row['mandatory'] ),
				'type'     => (int) ( $info['input_type'] ?? self::TEXT ),
				'units'    => array_values( array_map( 'strval', $units ) ),
				'max'      => max( 1, min( 5, (int) ( $info['max_value_count'] ?? 1 ) ) ),
				'values'   => $values,
			];
		}
		$list = [];
		foreach ( $channels as $channel ) {
			// Kênh con của một kênh chung thì Shopee tự bật theo kênh chung.
			if ( empty( $channel['enabled'] ) || ! empty( $channel['mask_channel_id'] ) ) {
				continue;
			}
			$list[] = [
				'id'     => (int) ( $channel['logistics_channel_id'] ?? 0 ),
				'name'   => Field::str( $channel['logistics_channel_name'] ?? '' ),
				'min'    => (float) ( $channel['weight_limit']['item_min_weight'] ?? 0 ),
				'max'    => (float) ( $channel['weight_limit']['item_max_weight'] ?? 0 ),
				'forced' => ! empty( $channel['force_enable'] ) || ! empty( $channel['compulsory_channel'] ),
			];
		}
		$days = is_array( $limit['dts_limit']['days_to_ship_limit'] ?? null ) ? $limit['dts_limit']['days_to_ship_limit'] : [];
		return [
			'category_id'    => $category_id,
			'category'       => $path['name'],
			'leaf'           => $path['leaf'],
			'price'          => $pair( 'price_limit', 1000, 0 ),
			'stock'          => $pair( 'stock_limit', 0, 0 ),
			'tier'           => $pair( 'tier_variation_name_length_limit', 1, 14 )[1],
			'option'         => $pair( 'tier_variation_option_length_limit', 1, 20 )[1],
			'days'           => [ (int) ( $days['min_limit'] ?? 0 ), (int) ( $days['max_limit'] ?? 0 ) ],
			'size'           => ! empty( $limit['dimension_limit']['dimension_mandatory'] ),
			'size_chart'     => ! empty( $limit['size_chart_limit']['size_chart_mandatory'] ),
			'gtin'           => Field::str( $limit['gtin_limit']['gtin_validation_rule'] ?? '', 20 ),
			'brand_required' => $brands['mandatory'],
			'brands'         => $brands['brands'],
			'attributes'     => $attributes,
			'channels'       => $list,
		] + self::limits( $limit );
	}

	/**
	 * What limits the texts and pictures of a listing.
	 *
	 * @param array<string,mixed> $limit get_item_limit, [] = the usual limits.
	 * @return array{name:int[],description:int[],images:int[]} Pairs of [ min, max ].
	 */
	public static function limits( array $limit ): array {
		return [
			'name'        => self::pair( $limit, 'item_name_length_limit', 10, 120 ),
			'description' => self::pair( $limit, 'item_description_length_limit', 100, 3000 ),
			'images'      => self::pair( $limit, 'item_image_count_limit', 1, 9 ),
		];
	}

	/**
	 * @param array<string,mixed> $limit get_item_limit.
	 * @return int[] [ min, max ].
	 */
	private static function pair( array $limit, string $key, int $min, int $max ): array {
		return [
			is_numeric( $limit[ $key ]['min_limit'] ?? null ) ? (int) $limit[ $key ]['min_limit'] : $min,
			! empty( $limit[ $key ]['max_limit'] ) ? (int) $limit[ $key ]['max_limit'] : $max,
		];
	}

	/**
	 * @param array<string,mixed> $row Attribute or value with name and multi_lang.
	 */
	private static function local_name( array $row ): string {
		foreach ( is_array( $row['multi_lang'] ?? null ) ? $row['multi_lang'] : [] as $text ) {
			if ( in_array( strtolower( (string) ( $text['language'] ?? '' ) ), [ 'vi', 'vn' ], true ) && ! empty( $text['value'] ) ) {
				return Field::str( $text['value'] );
			}
		}
		return Field::str( $row['name'] ?? '' );
	}
}
