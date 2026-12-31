<?php
/**
 * get_item_base_info (+ extra info, model list) -> items / models rows.
 *
 * Every sellable unit becomes a row in models: items without variations get a
 * single row with model_id = 0 so stock/SKU reports work uniformly.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Mapper;

use Opalina\ShopeeSync\Catalog\VariationPlan;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class ItemMapper {

	/** Thêm vào raw của phân loại: lựa chọn ở nhóm đầu, gồm tên và mã ảnh. Shopee trả phần này riêng với phân loại. */
	const OPTION = 'opl_option';

	/**
	 * @param array<string,mixed>      $base   Item from get_item_base_info.
	 * @param array<string,mixed>|null $extra  Item from get_item_extra_info.
	 * @param array<string,mixed>|null $models Response of get_model_list (null if the item has no models).
	 * @return array{item:array<string,int|string|null>,models:array<int,array<string,int|string|null>>}
	 * @throws SyncException When the item id is invalid.
	 */
	public static function map( array $base, ?array $extra, ?array $models, int $shop_id, int $now ): array {
		$item_id = Field::id( $base['item_id'] ?? null );
		if ( null === $item_id ) {
			throw new SyncException( 'Mã sản phẩm Shopee không hợp lệ.' );
		}
		$item_sku = Field::str( $base['item_sku'] ?? '' );
		$rows     = self::model_rows( $base, $models, $item_id, $item_sku, $shop_id, $now );

		$prices   = array_filter(
			array_column( $rows, 'current_price' ),
			static function ( $v ) {
				return null !== $v;
			}
		);
		$stocks   = array_filter(
			array_column( $rows, 'stock_available' ),
			static function ( $v ) {
				return null !== $v;
			}
		);
		$currency = '';
		foreach ( $rows as $row ) {
			if ( '' !== $row['currency'] ) {
				$currency = (string) $row['currency'];
				break;
			}
		}
		$rating = isset( $extra['rating_star'] ) && is_numeric( $extra['rating_star'] ) ? number_format( (float) $extra['rating_star'], 2, '.', '' ) : null;
		$images = Field::dig( $base, [ 'image', 'image_url_list' ] );

		$item = [
			'shop_id'       => $shop_id,
			'item_id'       => $item_id,
			'item_name'     => Field::str( $base['item_name'] ?? '', 2000 ),
			'item_sku'      => $item_sku,
			'item_status'   => strtoupper( Field::str( $base['item_status'] ?? '', 32 ) ),
			'category_id'   => Field::id( $base['category_id'] ?? null ),
			'brand_name'    => Field::str( Field::dig( $base, [ 'brand', 'original_brand_name' ] ) ?? '', 255 ),
			'has_model'     => Field::bool( $base['has_model'] ?? false ),
			'currency'      => $currency,
			'price_min'     => $prices ? (int) min( $prices ) : null,
			'price_max'     => $prices ? (int) max( $prices ) : null,
			'stock_total'   => $stocks ? (int) array_sum( $stocks ) : null,
			'sale'          => is_array( $extra ) ? Field::int( $extra['sale'] ?? null ) : null,
			'views'         => is_array( $extra ) ? Field::int( $extra['views'] ?? null ) : null,
			'likes'         => is_array( $extra ) ? Field::int( $extra['likes'] ?? null ) : null,
			'rating_star'   => $rating,
			'comment_count' => is_array( $extra ) ? Field::int( $extra['comment_count'] ?? null ) : null,
			'image_url'     => is_array( $images ) && $images ? Field::str( reset( $images ), 1000 ) : '',
			'create_time'   => Field::ts( $base['create_time'] ?? null ),
			'update_time'   => Field::ts( $base['update_time'] ?? null ),
			'raw'           => Field::json(
				[
					'base'  => $base,
					'extra' => $extra,
				]
			),
			'synced_at'     => $now,
		];

		return [
			'item'   => $item,
			'models' => $rows,
		];
	}

	/**
	 * @param array<string,mixed>      $base     Base info.
	 * @param array<string,mixed>|null $response Model list response.
	 * @return array<int,array<string,int|string|null>>
	 */
	private static function model_rows( array $base, ?array $response, int $item_id, string $item_sku, int $shop_id, int $now ): array {
		$models = is_array( $response ) && is_array( $response['model'] ?? null ) ? $response['model'] : [];
		if ( ! $models ) {
			[ $currency, $current, $original ] = self::price( $base['price_info'] ?? null );
			[ $available, $reserved ]          = self::stock( $base );
			return [
				[
					'shop_id'         => $shop_id,
					'item_id'         => $item_id,
					'model_id'        => 0,
					'model_sku'       => '',
					'sku'             => $item_sku,
					'model_name'      => '',
					'model_status'    => 'MODEL_NORMAL',
					'currency'        => $currency,
					'current_price'   => $current,
					'original_price'  => $original,
					'stock_available' => $available,
					'stock_reserved'  => $reserved,
					'stock_seller'    => self::live_stock( $base )['seller'],
					'raw'             => null,
					'synced_at'       => $now,
				],
			];
		}

		$tiers = is_array( $response['tier_variation'] ?? null ) ? array_values( $response['tier_variation'] ) : [];
		$first = VariationPlan::tiers( $response )[0]['options'] ?? [];
		$rows  = [];
		foreach ( $models as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$model_id = Field::id( $m['model_id'] ?? null );
			if ( null === $model_id ) {
				continue;
			}
			$model_sku                         = Field::str( $m['model_sku'] ?? '' );
			[ $currency, $current, $original ] = self::price( $m['price_info'] ?? null );
			[ $available, $reserved ]          = self::stock( $m );
			$rows[]                            = [
				'shop_id'         => $shop_id,
				'item_id'         => $item_id,
				'model_id'        => $model_id,
				'model_sku'       => $model_sku,
				'sku'             => '' !== $model_sku ? $model_sku : $item_sku,
				'model_name'      => self::model_name( $m, $tiers ),
				'model_status'    => Field::str( $m['model_status'] ?? '', 32 ),
				'currency'        => $currency,
				'current_price'   => $current,
				'original_price'  => $original,
				'stock_available' => $available,
				'stock_reserved'  => $reserved,
				'stock_seller'    => self::live_stock( $m )['seller'],
				'raw'             => Field::json( [ self::OPTION => $first[ (int) ( $m['tier_index'][0] ?? 0 ) ] ?? null ] + $m ),
				'synced_at'       => $now,
			];
		}
		return $rows;
	}

	/**
	 * Build "Đỏ, L" from tier_index + tier_variation option names.
	 *
	 * @param array<string,mixed>            $model Model.
	 * @param array<int,array<string,mixed>> $tiers Tier variations.
	 */
	public static function model_name( array $model, array $tiers ): string {
		if ( isset( $model['model_name'] ) && is_string( $model['model_name'] ) && '' !== trim( $model['model_name'] ) ) {
			return Field::str( $model['model_name'], 255 );
		}
		$parts = [];
		foreach ( (array) ( $model['tier_index'] ?? [] ) as $tier => $index ) {
			$option = Field::dig( $tiers, [ (int) $tier, 'option_list', (int) $index, 'option' ] );
			if ( is_string( $option ) && '' !== $option ) {
				$parts[] = $option;
			}
		}
		return Field::str( implode( ', ', $parts ), 255 );
	}

	/**
	 * @param mixed $price_info price_info list.
	 * @return array{0:string,1:?int,2:?int} currency, current, original
	 */
	private static function price( $price_info ): array {
		$first = is_array( $price_info ) ? reset( $price_info ) : null;
		if ( ! is_array( $first ) ) {
			return [ '', null, null ];
		}
		return [
			strtoupper( Field::str( $first['currency'] ?? '', 3 ) ),
			Field::money( $first['current_price'] ?? null ),
			Field::money( $first['original_price'] ?? null ),
		];
	}

	/**
	 * Everything about the stock of a model, or of an item without models (stock_info_v2).
	 *
	 * seller is the number update_stock sets: it includes units reserved for promotions. available is what buyers can
	 * order now (during a promotion, the promotion's own stock), so it is not the number to compare with.
	 *
	 * @param array<string,mixed> $source Model or base info.
	 * @return array{seller:?int,shopee:int,reserved:int,available:?int,locations:array<int,string>} seller is null when
	 *               the seller manages no stock here; locations has one entry per seller_stock row ('' = no id).
	 */
	public static function live_stock( array $source ): array {
		$info   = is_array( $source['stock_info_v2'] ?? null ) ? $source['stock_info_v2'] : [];
		$seller = null;
		$places = [];
		foreach ( is_array( $info['seller_stock'] ?? null ) ? $info['seller_stock'] : [] as $row ) {
			$stock = is_array( $row ) ? Field::int( $row['stock'] ?? null ) : null;
			if ( null !== $stock ) {
				$seller   = (int) $seller + $stock;
				$places[] = Field::str( $row['location_id'] ?? '', 64 );
			}
		}
		$shopee = 0;
		foreach ( is_array( $info['shopee_stock'] ?? null ) ? $info['shopee_stock'] : [] as $row ) {
			$shopee += is_array( $row ) ? (int) Field::int( $row['stock'] ?? null ) : 0;
		}
		return [
			'seller'    => $seller,
			'shopee'    => $shopee,
			'reserved'  => (int) Field::int( Field::dig( $info, [ 'summary_info', 'total_reserved_stock' ] ) ),
			'available' => Field::int( Field::dig( $info, [ 'summary_info', 'total_available_stock' ] ) ),
			'locations' => $places,
		];
	}

	/**
	 * @param array<string,mixed> $source Model or base info.
	 * @return array{0:?int,1:?int} available, reserved
	 */
	private static function stock( array $source ): array {
		$summary = Field::dig( $source, [ 'stock_info_v2', 'summary_info' ] );
		if ( is_array( $summary ) ) {
			return [ Field::int( $summary['total_available_stock'] ?? null ), Field::int( $summary['total_reserved_stock'] ?? null ) ];
		}
		$seller = Field::dig( $source, [ 'stock_info_v2', 'seller_stock' ] );
		if ( is_array( $seller ) ) {
			$total = 0;
			foreach ( $seller as $loc ) {
				$total += is_array( $loc ) ? (int) ( Field::int( $loc['stock'] ?? 0 ) ?? 0 ) : 0;
			}
			return [ $total, null ];
		}
		return [ null, null ];
	}
}
