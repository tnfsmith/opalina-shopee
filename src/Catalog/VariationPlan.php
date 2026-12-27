<?php
/**
 * Which variations a listing on Shopee has, and what it would have after options are taken away or added (pure
 * functions). Works with whole options only ("50cm" with everything sold in it), because that is what Shopee takes.
 *
 * The models that stay keep their id, so their price, stock, sales and reviews stay: only their place is told again.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Mapper\ItemMapper;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class VariationPlan {

	/** Tên một lựa chọn dài nhất. */
	const MAX_NAME = 20;

	const MAX_MODELS = 50;

	/**
	 * What Shopee has now.
	 *
	 * @param array<string,mixed>      $base   get_item_base_info.
	 * @param array<string,mixed>|null $models Response of get_model_list, null when the item has no models.
	 * @return array{item:int,name:string,status:string,tiers:array<int,array{id:int,group:int,name:string,options:array<int,array{id:int,name:string,image:string}>}>,models:array<int,array{id:int,index:int[],sku:string,name:string,price:?int,now:?int,stock:?int,reserved:int,location:string,promo:bool}>,stamp:string}
	 *         Prices in whole đồng. stamp changes when options, models or SKUs do.
	 */
	public static function read( array $base, ?array $models ): array {
		$tiers = self::tiers( (array) $models );
		$out   = [];
		foreach ( is_array( $models['model'] ?? null ) ? $models['model'] : [] as $model ) {
			$id = (int) ( $model['model_id'] ?? 0 );
			if ( $id < 1 ) {
				continue;
			}
			$index = array_map( 'intval', array_values( (array) ( $model['tier_index'] ?? [] ) ) );
			$names = [];
			foreach ( $index as $tier => $at ) {
				$names[] = $tiers[ $tier ]['options'][ $at ]['name'] ?? '';
			}
			$price      = is_array( $model['price_info'] ?? null ) ? (array) reset( $model['price_info'] ) : [];
			$stock      = ItemMapper::live_stock( $model );
			$out[ $id ] = [
				'id'       => $id,
				'index'    => $index,
				'sku'      => trim( Field::str( $model['model_sku'] ?? '', 100 ) ),
				'name'     => implode( ', ', $names ),
				'price'    => self::whole( $price['original_price'] ?? null ),
				'now'      => self::whole( $price['current_price'] ?? null ),
				'stock'    => $stock['seller'],
				'reserved' => $stock['reserved'],
				'location' => $stock['locations'][0] ?? '',
				'promo'    => ! empty( $model['has_promotion'] ) || (int) ( $model['promotion_id'] ?? 0 ) > 0,
			];
		}
		ksort( $out );
		$seen = [];
		foreach ( $out as $model ) {
			$seen[] = [ $model['id'], $model['index'], $model['sku'] ];
		}
		return [
			'item'   => (int) ( $base['item_id'] ?? 0 ),
			'name'   => Field::str( $base['item_name'] ?? '', 255 ),
			'status' => Field::str( $base['item_status'] ?? '', 32 ),
			'tiers'  => $tiers,
			'models' => $out,
			'stamp'  => md5( (string) wp_json_encode( [ $tiers, $seen ] ) ),
		];
	}

	/**
	 * @param mixed $price Price as Shopee gives it.
	 */
	private static function whole( $price ): ?int {
		$minor = Money::minor_or_null( $price );
		return null === $minor ? null : intdiv( $minor, 100 );
	}

	/**
	 * @param array<string,mixed> $models Response of get_model_list.
	 * @return array<int,array{id:int,group:int,name:string,options:array<int,array{id:int,name:string,image:string}>}>
	 */
	private static function tiers( array $models ): array {
		$out = [];
		foreach ( is_array( $models['standardise_tier_variation'] ?? null ) ? $models['standardise_tier_variation'] : [] as $tier ) {
			$options = [];
			foreach ( is_array( $tier['variation_option_list'] ?? null ) ? $tier['variation_option_list'] : [] as $option ) {
				$options[] = [
					'id'    => (int) ( $option['variation_option_id'] ?? 0 ),
					'name'  => Field::str( $option['variation_option_name'] ?? '', 100 ),
					'image' => Field::str( $option['image_id'] ?? '', 191 ),
				];
			}
			$out[] = [
				'id'      => (int) ( $tier['variation_id'] ?? 0 ),
				'group'   => (int) ( $tier['variation_group_id'] ?? 0 ),
				'name'    => Field::str( $tier['variation_name'] ?? '', 100 ),
				'options' => $options,
			];
		}
		if ( $out ) {
			return $out;
		}
		foreach ( is_array( $models['tier_variation'] ?? null ) ? $models['tier_variation'] : [] as $tier ) {
			$options = [];
			foreach ( is_array( $tier['option_list'] ?? null ) ? $tier['option_list'] : [] as $option ) {
				$options[] = [
					'id'    => 0,
					'name'  => Field::str( $option['option'] ?? '', 100 ),
					'image' => Field::str( $option['image']['image_id'] ?? '', 191 ),
				];
			}
			$out[] = [
				'id'      => 0,
				'group'   => 0,
				'name'    => Field::str( $tier['name'] ?? '', 100 ),
				'options' => $options,
			];
		}
		return $out;
	}

	/**
	 * The models of one option.
	 *
	 * @param array<string,mixed> $live read().
	 * @return array<int,array<string,mixed>> model_id => model.
	 */
	public static function inside( array $live, int $tier, int $option ): array {
		return array_filter(
			$live['models'],
			static function ( array $model ) use ( $tier, $option ): bool {
				return ( $model['index'][ $tier ] ?? -1 ) === $option;
			}
		);
	}

	/**
	 * Options without any variation in them: taking them away loses nothing.
	 *
	 * @param array<string,mixed> $live read().
	 * @param string[]            $gone "tier:option".
	 * @return array<string,string> "tier:option" => name.
	 */
	public static function hollow( array $live, array $gone ): array {
		$out = [];
		foreach ( $gone as $one ) {
			[ $tier, $option ] = array_map( 'intval', explode( ':', $one . ':' ) );
			if ( isset( $live['tiers'][ $tier ]['options'][ $option ] ) && ! self::inside( $live, $tier, $option ) ) {
				$out[ $one ] = $live['tiers'][ $tier ]['options'][ $option ]['name'];
			}
		}
		return $out;
	}

	/**
	 * What the listing looks like after a choice.
	 *
	 * @param array<string,mixed>                                                      $live read().
	 * @param string[]                                                                 $gone Options to take away, "tier:option".
	 * @param array<int,array{name:string,sku:string,price:int,stock?:int,photo?:int}> $new  Variations to add.
	 * @return array{tiers:array<int,array{id:int,group:int,name:string,options:array<int,array<string,mixed>>}>,keep:array<int,int[]>,drop:int[],add:array<int,array<string,mixed>>,changed:bool}
	 *         keep: model_id => its new place; add: units with index; changed: the options themselves change.
	 * @throws SyncException When Shopee would not take it.
	 */
	public static function after( array $live, array $gone, array $new ): array {
		$out = self::without( $live, $gone );
		if ( ! $new ) {
			return $out;
		}
		if ( 1 !== count( $live['tiers'] ) ) {
			throw new SyncException( $live['tiers'] ? 'Bài này có ' . count( $live['tiers'] ) . ' nhóm phân loại nên phải thêm phân loại trong Kênh Người Bán, với đúng SKU của website.' : 'Bài này chưa có nhóm phân loại nào. Hãy mở bài trong Kênh Người Bán và tạo nhóm phân loại trước.' );
		}
		$names = [];
		foreach ( $out['tiers'][0]['options'] as $at => $option ) {
			$names[ mb_strtolower( $option['name'] ) ] = $at;
		}
		$taken = array_map(
			static function ( array $index ): int {
				return $index[0];
			},
			$out['keep']
		);
		$skus  = [];
		foreach ( array_intersect_key( $live['models'], $out['keep'] ) as $model ) {
			$skus[ WooStock::key( $model['sku'] ) ] = true;
		}
		foreach ( $new as $unit ) {
			$name = trim( $unit['name'] );
			$key  = mb_strtolower( $name );
			$sku  = WooStock::key( $unit['sku'] );
			if ( '' === $name || mb_strlen( $name ) > self::MAX_NAME ) {
				throw new SyncException( 'Tên phân loại "' . $name . '" phải có từ 1 đến ' . self::MAX_NAME . ' ký tự trên Shopee.' );
			}
			if ( '' === $sku ) {
				throw new SyncException( 'Phân loại "' . $name . '" chưa có SKU trên website. Đặt SKU trước rồi thêm.' );
			}
			if ( isset( $skus[ $sku ] ) ) {
				throw new SyncException( 'SKU ' . $unit['sku'] . ' đã có trong bài này.' );
			}
			if ( $unit['price'] < 1000 ) {
				throw new SyncException( 'Phân loại "' . $name . '" chưa có giá.' );
			}
			if ( isset( $names[ $key ] ) && in_array( $names[ $key ], $taken, true ) ) {
				throw new SyncException( 'Bài này đã có phân loại tên "' . $name . '". Đặt tên khác.' );
			}
			if ( ! isset( $names[ $key ] ) ) {
				$names[ $key ]                = count( $out['tiers'][0]['options'] );
				$out['tiers'][0]['options'][] = [
					'id'    => 0,
					'name'  => $name,
					'image' => '',
					'photo' => $unit['photo'] ?? 0,
				];
				$out['changed']               = true;
			}
			$skus[ $sku ] = true;
			$taken[]      = $names[ $key ];
			$out['add'][] = [ 'name' => $name ] + $unit + [ 'index' => [ $names[ $key ] ] ];
		}
		if ( count( $out['keep'] ) + count( $out['add'] ) > self::MAX_MODELS ) {
			throw new SyncException( 'Shopee chỉ cho ' . self::MAX_MODELS . ' phân loại mỗi bài.' );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $live read().
	 * @param string[]            $gone "tier:option".
	 * @return array{tiers:array<int,array{id:int,group:int,name:string,options:array<int,array<string,mixed>>}>,keep:array<int,int[]>,drop:int[],add:array<int,array<string,mixed>>,changed:bool}
	 * @throws SyncException When nothing would be left.
	 */
	private static function without( array $live, array $gone ): array {
		$out = [
			'tiers'   => [],
			'keep'    => [],
			'drop'    => [],
			'add'     => [],
			'changed' => (bool) $gone,
		];
		foreach ( $gone as $one ) {
			[ $tier, $option ] = array_map( 'intval', explode( ':', $one . ':' ) );
			if ( $tier . ':' . $option !== $one || ! isset( $live['tiers'][ $tier ]['options'][ $option ] ) ) {
				throw new SyncException( 'Lựa chọn cần gỡ không còn trên Shopee. Tải lại trang rồi chọn lại.' );
			}
		}
		$place = [];
		foreach ( $live['tiers'] as $t => $tier ) {
			$left = [];
			foreach ( $tier['options'] as $o => $option ) {
				if ( ! in_array( $t . ':' . $o, $gone, true ) ) {
					$place[ $t ][ $o ] = count( $left );
					$left[]            = $option;
				}
			}
			if ( ! $left ) {
				throw new SyncException( 'Nhóm "' . $tier['name'] . '" phải còn ít nhất một lựa chọn. Muốn ngừng bán cả bài thì ẩn bài trong Kênh Người Bán.' );
			}
			$tier['options'] = $left;
			$out['tiers'][]  = $tier;
		}
		foreach ( $live['models'] as $id => $model ) {
			$index = [];
			foreach ( $model['index'] as $t => $o ) {
				if ( isset( $place[ $t ][ $o ] ) ) {
					$index[] = $place[ $t ][ $o ];
				}
			}
			if ( count( $index ) === count( $live['tiers'] ) ) {
				$out['keep'][ $id ] = $index;
			} else {
				$out['drop'][] = $id;
			}
		}
		if ( $live['models'] && ! $out['keep'] ) {
			throw new SyncException( 'Bài phải còn ít nhất một phân loại. Muốn ngừng bán cả bài thì ẩn bài trong Kênh Người Bán.' );
		}
		return $out;
	}

	/**
	 * Did Shopee do exactly what was asked? The models that stay must be the same in everything else.
	 *
	 * @param array<string,mixed> $before read() before.
	 * @param array<string,mixed> $plan   after().
	 * @param array<string,mixed> $now    read() afterwards.
	 * @return string[] What is wrong.
	 */
	public static function differences( array $before, array $plan, array $now ): array {
		$out = [];
		foreach ( array_keys( $plan['keep'] ) as $id ) {
			$old = $before['models'][ $id ];
			$new = $now['models'][ $id ] ?? null;
			if ( ! $new ) {
				$out[] = 'phân loại "' . $old['name'] . '" (' . $old['sku'] . ') không còn trên Shopee';
				continue;
			}
			foreach ( [
				'sku'   => 'SKU',
				'name'  => 'tên',
				'price' => 'giá',
			] as $field => $label ) {
				if ( $old[ $field ] !== $new[ $field ] ) {
					$out[] = $label . ' của "' . $old['name'] . '" đổi từ ' . $old[ $field ] . ' thành ' . $new[ $field ];
				}
			}
		}
		foreach ( array_intersect( $plan['drop'], array_keys( $now['models'] ) ) as $id ) {
			$out[] = 'phân loại "' . $before['models'][ $id ]['name'] . '" vẫn còn';
		}
		foreach ( $before['tiers'] as $t => $tier ) {
			$left = array_diff( array_column( $now['tiers'][ $t ]['options'] ?? [], 'name' ), array_column( $plan['tiers'][ $t ]['options'] ?? [], 'name' ) );
			foreach ( $tier['options'] as $o => $option ) {
				if ( in_array( $option['name'], $left, true ) && ! self::inside( $before, $t, $o ) ) {
					$out[] = 'lựa chọn trống "' . $option['name'] . '" vẫn còn';
				}
			}
		}
		$there = array_map( [ WooStock::class, 'key' ], array_column( $now['models'], 'sku' ) );
		foreach ( $plan['add'] as $unit ) {
			if ( ! in_array( WooStock::key( $unit['sku'] ), $there, true ) ) {
				$out[] = 'chưa thấy phân loại mới "' . $unit['name'] . '" (' . $unit['sku'] . ')';
			}
		}
		return $out;
	}

	/**
	 * What the website sells of these products and the listing does not, with a price to begin with.
	 *
	 * @param array<string,mixed>            $live     read().
	 * @param array<int,array<string,mixed>> $products Linked products, WooCatalog::products().
	 * @param array<string,mixed>            $sold     SKU key => anything: what is on Shopee in any listing.
	 *         list: the website price the Shopee price starts from, the regular one when this listing follows that.
	 * @return array<int,array{id:int,owner:int,sku:string,option:string,name:string,web:int,list:int,price:int,percent:float,combo:bool,stock:?int,skip:bool}>
	 */
	public static function offers( array $live, array $products, array $sold, PriceRule $rule ): array {
		$known    = [];
		$full     = 0;
		$pendants = [];
		foreach ( $live['models'] as $model ) {
			if ( '' !== $model['sku'] && $model['price'] ) {
				$pendants += [ WooStock::key( $model['sku'] ) => $model['price'] ];
			}
		}
		foreach ( $products as $product ) {
			$percent = $rule->percent( $product['categories'] ?? [] );
			foreach ( $product['units'] as $unit ) {
				$list = $pendants[ WooStock::key( $unit['sku'] ) ] ?? 0;
				if ( $list && $unit['price'] !== $unit['regular'] ) {
					// Bài đăng theo giá gốc rồi giảm bằng chương trình, hay đăng thẳng giá đang bán?
					$full += abs( $list - PriceRule::up( intdiv( (int) $unit['regular'], 100 ), $percent ) ) < PriceCheck::NEAR ? 1 : -1;
				}
			}
			$known[ $product['id'] ] = $percent;
		}
		$field = $full > 0 || ( 0 === $full && PriceRule::REGULAR === $rule->base() ) ? 'regular' : 'price';
		$out   = [];
		foreach ( $products as $product ) {
			$from = [];
			foreach ( $product['units'] as $i => $unit ) {
				$from[ $i ] = [
					'sku'   => $unit['sku'],
					'price' => (float) intdiv( (int) ( $unit[ $field ] ?? $unit['price'] ), 100 ),
				];
			}
			$prices = $rule->to_shopee( $from, $known[ $product['id'] ], $pendants );
			foreach ( $product['units'] as $i => $unit ) {
				$key = WooStock::key( $unit['sku'] );
				if ( '' !== $key && isset( $sold[ $key ] ) ) {
					continue;
				}
				$out[] = [
					'id'      => (int) $unit['id'],
					'owner'   => (int) $product['id'],
					'sku'     => (string) $unit['sku'],
					'option'  => (string) $unit['name'],
					'name'    => ShopeeDraft::short_option( '' !== $unit['name'] ? $unit['name'] : $product['name'], self::MAX_NAME ),
					'web'     => intdiv( (int) $unit['price'], 100 ),
					'list'    => (int) $from[ $i ]['price'],
					'price'   => $prices[ $i ],
					'percent' => $known[ $product['id'] ],
					'combo'   => $rule->chain() > 0 && isset( $pendants[ WooStock::key( PriceRule::pendant( $unit['sku'] ) ) ] ) && '' !== PriceRule::pendant( $unit['sku'] ),
					'stock'   => $unit['stock'],
					'skip'    => ! empty( $unit['skip'] ),
				];
			}
		}
		return $out;
	}
}
