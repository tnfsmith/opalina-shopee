<?php
/**
 * What the owner typed in the form of a draft, cleaned and merged into its data. Fields the form does not have are
 * kept as they are, so a missing or forged field can never change them.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class DraftInput {

	const MAX_PRICE = 1000000000;

	/**
	 * @param array<string,mixed> $data WooDraft data.
	 * @param array<string,mixed> $post Unslashed form fields.
	 * @return array<string,mixed>
	 */
	public static function woo( array $data, array $post ): array {
		$data = self::rename_options( $data, $post, 100 );
		foreach ( $data['units'] as &$unit ) {
			$row             = self::row( $post, 'units', $unit['id'] );
			$unit['sku']     = isset( $row['sku'] ) ? self::sku( $row['sku'] ) : $unit['sku'];
			$unit['regular'] = isset( $row['regular'] ) ? self::price( $row['regular'] ) : $unit['regular'];
			$unit['sale']    = isset( $row['sale'] ) ? self::price( $row['sale'] ) : $unit['sale'];
		}
		unset( $unit );
		$data['write_skus'] = ! empty( $post['write_skus'] );
		$data['link_stock'] = ! empty( $post['link_stock'] );
		if ( WooDraft::ADD_VARIATIONS === $data['mode'] ) {
			return $data;
		}
		$data['name'] = self::line( $post, 'name', $data['name'], 200 );
		$data['sku']  = $data['tiers'] ? self::sku( $post['sku'] ?? $data['sku'] ) : $data['units'][0]['sku'];
		if ( isset( $post['short'] ) ) {
			$data['short'] = trim( sanitize_textarea_field( self::text( $post['short'] ) ) );
		}
		if ( isset( $post['description'] ) ) {
			$data['description'] = trim( wp_kses_post( self::text( $post['description'] ) ) );
		}
		if ( isset( $post['tags'] ) ) {
			$tags         = array_map( 'trim', explode( ',', sanitize_text_field( self::text( $post['tags'] ) ) ) );
			$data['tags'] = array_slice( array_values( array_unique( Text::filled( $tags ) ) ), 0, 30 );
		}
		$data['categories'] = self::ids( $post['categories'] ?? [] );
		$data['images']     = self::kept( $data['images'], $post );
		foreach ( $data['attributes'] as $taxonomy => $attribute ) {
			$data['attributes'][ $taxonomy ]['term'] = isset( $post['attributes'][ $taxonomy ] ) ? (int) self::text( $post['attributes'][ $taxonomy ] ) : $attribute['term'];
		}
		foreach ( [
			'title'       => 120,
			'description' => 300,
			'keyword'     => 120,
		] as $field => $max ) {
			$data['seo'][ $field ] = self::line( $post, 'seo_' . $field, $data['seo'][ $field ], $max );
		}
		return $data;
	}

	/**
	 * @param array<string,mixed> $data ShopeeDraft data.
	 * @param array<string,mixed> $post Unslashed form fields.
	 * @return array<string,mixed> The category is not changed here: it needs Shopee's rules, see Drafter::change_category().
	 */
	public static function shopee( array $data, array $post ): array {
		$data         = self::rename_options( $data, $post, 100 );
		$data['name'] = self::line( $post, 'name', $data['name'], 255 );
		foreach ( $data['units'] as &$unit ) {
			$row            = self::row( $post, 'units', $unit['id'] );
			$unit['price']  = isset( $row['price'] ) ? (int) self::price( $row['price'] ) : $unit['price'];
			$labels         = [];
			foreach ( $unit['tier_index'] as $tier => $at ) {
				$labels[] = $data['tiers'][ $tier ]['labels'][ $at ] ?? '';
			}
			$unit['label'] = implode( ', ', $labels );
		}
		unset( $unit );
		if ( isset( $post['description'] ) ) {
			$data['description'] = trim( str_replace( "\r", '', sanitize_textarea_field( self::text( $post['description'] ) ) ) );
		}
		if ( isset( $post['weight'] ) ) {
			$weight = max( 0, min( 100000, (int) self::text( $post['weight'] ) ) ) / 1000;
			if ( abs( $weight - $data['weight'] ) > 0.0005 ) {
				$data['guessed'] = false;
			}
			$data['weight'] = $weight;
		}
		foreach ( [ 'length', 'width', 'height' ] as $i => $side ) {
			$data['size'][ $i ] = isset( $post[ $side ] ) ? max( 0, min( 500, (int) self::text( $post[ $side ] ) ) ) : $data['size'][ $i ];
		}
		if ( isset( $post['days'] ) ) {
			$data['days'] = max( 0, min( 60, (int) self::text( $post['days'] ) ) );
		}
		if ( isset( $post['brand'] ) ) {
			$id            = (int) self::text( $post['brand'] );
			$data['brand'] = [
				'id'   => isset( $data['rules']['brands'][ $id ] ) ? $id : 0,
				'name' => $data['rules']['brands'][ $id ] ?? ShopeeDraft::NO_BRAND,
			];
		}
		$data['channels']   = array_values( array_intersect( array_column( $data['rules']['channels'], 'id' ), self::ids( $post['channels'] ?? [] ) ) );
		$data['images']     = self::kept( $data['images'], $post );
		$data['attributes'] = self::attributes( $data, $post );
		$data['link_stock'] = ! empty( $post['link_stock'] );
		return $data;
	}

	/**
	 * @param array<string,mixed> $data ShopeeDraft data.
	 * @param array<string,mixed> $post Form.
	 * @return array<int,array<string,mixed>>
	 */
	private static function attributes( array $data, array $post ): array {
		$out = $data['attributes'];
		foreach ( $data['rules']['attributes'] as $attribute ) {
			$id  = $attribute['id'];
			$row = self::row( $post, 'attributes', $id );
			if ( ! $row ) {
				continue;
			}
			$values = array_values( array_intersect( self::ids( $row['values'] ?? [] ), array_keys( $attribute['values'] ) ) );
			$text   = in_array( $attribute['type'], ShopeeStandard::FREE, true ) ? mb_substr( trim( sanitize_text_field( self::text( $row['text'] ?? '' ) ) ), 0, 100 ) : '';
			$unit   = self::text( $row['unit'] ?? '' );
			$new    = [
				'values' => array_slice( $values, 0, $attribute['max'] ),
				'text'   => $text,
				'unit'   => in_array( $unit, $attribute['units'], true ) ? $unit : ( $attribute['units'][0] ?? '' ),
			];
			$old    = $data['attributes'][ $id ] ?? null;
			// Không sửa gì thì vẫn nhớ giá trị lấy từ đâu, để lời nhắc "hãy kiểm tra" còn đó.
			$new['from'] = $old && $old['values'] === $new['values'] && $old['text'] === $new['text'] ? ( $old['from'] ?? '' ) : 'user';
			if ( $new['values'] || '' !== $new['text'] ) {
				$out[ $id ] = $new;
			} else {
				unset( $out[ $id ] );
			}
		}
		return $out;
	}

	/**
	 * New names of variation options: options[tier][position].
	 *
	 * @param array<string,mixed> $data Draft data. WooDraft units carry the option names, ShopeeDraft tiers have labels.
	 * @param array<string,mixed> $post Form.
	 * @return array<string,mixed>
	 */
	private static function rename_options( array $data, array $post, int $max ): array {
		foreach ( $data['tiers'] as $t => $tier ) {
			$key = isset( $tier['labels'] ) ? 'labels' : 'options';
			foreach ( $tier[ $key ] as $i => $old ) {
				$new = isset( $post['options'][ $t ][ $i ] ) ? mb_substr( trim( sanitize_text_field( self::text( $post['options'][ $t ][ $i ] ) ) ), 0, $max ) : $old;
				if ( '' === $new || $new === $old || in_array( $new, $data['tiers'][ $t ][ $key ], true ) ) {
					continue;
				}
				$data['tiers'][ $t ][ $key ][ $i ] = $new;
				foreach ( 'options' === $key ? array_keys( $data['units'] ) : [] as $u ) {
					if ( ( $data['units'][ $u ]['options'][ $t ] ?? null ) === $old ) {
						$data['units'][ $u ]['options'][ $t ] = $new;
					}
				}
			}
		}
		return $data;
	}

	/**
	 * Pictures whose box is still ticked, in their order. The form sends positions, never addresses.
	 *
	 * @param array<int,string|int> $images Pictures of the draft.
	 * @param array<string,mixed>   $post   Form.
	 * @return array<int,string|int>
	 */
	private static function kept( array $images, array $post ): array {
		return empty( $post['has_images'] ) ? $images : array_values( array_intersect_key( $images, array_flip( self::ids( $post['images'] ?? [], true ) ) ) );
	}

	/**
	 * @param array<string,mixed> $post Form.
	 * @return array<string,mixed>
	 */
	private static function row( array $post, string $name, int $id ): array {
		return is_array( $post[ $name ][ $id ] ?? null ) ? $post[ $name ][ $id ] : [];
	}

	/**
	 * @param array<string,mixed> $post Form.
	 */
	private static function line( array $post, string $name, string $old, int $max ): string {
		return isset( $post[ $name ] ) ? mb_substr( trim( sanitize_text_field( self::text( $post[ $name ] ) ) ), 0, $max ) : $old;
	}

	/**
	 * @param mixed $value Field.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * @param mixed $value Field.
	 */
	public static function sku( $value ): string {
		return mb_substr( trim( sanitize_text_field( self::text( $value ) ) ), 0, SkuMerge::MAX_SKU );
	}

	/**
	 * "1.250.000", "1,250,000 ₫" or "1250000" → 1250000.
	 *
	 * @param mixed $value Field.
	 */
	private static function price( $value ): ?int {
		$digits = (string) preg_replace( '/\D+/', '', self::text( $value ) );
		$price  = (int) substr( $digits, 0, 12 );
		return $price > 0 && $price <= self::MAX_PRICE ? $price : null;
	}

	/**
	 * @param mixed $values Field.
	 * @param bool  $zero   Also keep 0.
	 * @return int[]
	 */
	private static function ids( $values, bool $zero = false ): array {
		$out = [];
		foreach ( is_array( $values ) ? $values : [ $values ] as $value ) {
			$text = self::text( $value );
			if ( ctype_digit( $text ) && ( $zero || (int) $text > 0 ) ) {
				$out[] = (int) $text;
			}
		}
		return array_values( array_unique( $out ) );
	}
}
