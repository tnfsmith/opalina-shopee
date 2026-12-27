<?php
/**
 * A Woo product drafted from a Shopee product (pure functions): what Shopee returns, cleaned and laid out the way this
 * website writes its products, and the checks before it may be created.
 *
 * Draft data: mode (new|add), product_id (add: the Woo product that gets the missing variations), template, name, sku,
 * short, description, categories, tags, brands, attributes, tiers, units, percent (taken off the Shopee prices), images,
 * seo, write_skus, link_stock.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Mapper\ItemMapper;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class WooDraft {

	const NEW_PRODUCT    = 'new';
	const ADD_VARIATIONS = 'add';

	const MAX_IMAGES = 12;

	/** Độ dài tên nên có trên website (các sản phẩm đang bán dài 51–78 ký tự). */
	const NAME_RANGE = [ 30, 90 ];

	const SHORT_MAX = 270;

	/**
	 * @param array<string,mixed>      $base     get_item_base_info.
	 * @param array<string,mixed>|null $models   get_model_list, null when the item has no models.
	 * @param array<string,mixed>      $standard WooStandard::learn().
	 * @return array<string,mixed>
	 */
	public static function build( array $base, ?array $models, array $standard ): array {
		$name  = Text::clean_name( Field::str( $base['item_name'] ?? '', 255 ) );
		$tiers = self::tiers( $models, (string) $standard['variation_name'] );
		$units = self::units( $base, $models, $tiers );
		$text  = self::description( $base );
		$sku   = Field::str( $base['item_sku'] ?? '', 100 );
		if ( $tiers && ( '' === $sku || in_array( $sku, array_column( $units, 'sku' ), true ) ) ) {
			$sku = self::common_sku( array_column( $units, 'sku' ) );
		} elseif ( ! $tiers ) {
			$sku = $units[0]['sku'];
		}
		if ( $tiers && '' !== $sku ) {
			foreach ( $units as &$unit ) {
				if ( '' === $unit['sku'] ) {
					$unit['sku'] = self::unit_sku( $sku, $unit['options'], $standard['endings'] );
				}
			}
			unset( $unit );
		}
		$facts = self::facts( $base );
		$short = self::first_paragraph( $text );
		return [
			'mode'        => self::NEW_PRODUCT,
			'product_id'  => 0,
			'template'    => (int) $standard['product_id'],
			'name'        => $name,
			'sku'         => $sku,
			'short'       => $short,
			'description' => self::compose( $text, $facts, $standard['sections'], $standard['fengshui'] ),
			'source_text' => $text,
			'facts'       => $facts,
			'categories'  => $standard['categories'],
			'tags'        => array_slice( $standard['tags'], 0, 15 ),
			'brands'      => $standard['brands'],
			'attributes'  => $standard['attributes'],
			'tiers'       => $tiers,
			'units'       => $units,
			'images'      => array_slice( self::images( $base ), 0, self::MAX_IMAGES ),
			'seo'         => [
				'title'       => Text::clip( $name, 60 ),
				'description' => Text::clip( $short, 155 ),
				'keyword'     => self::keyword( $name ),
			],
			'write_skus'  => true,
			'link_stock'  => true,
		];
	}

	/**
	 * @param array<string,mixed>|null $models Response of get_model_list.
	 * @return array<int,array{name:string,options:array<int,string>,images:array<int,string>}>
	 */
	private static function tiers( ?array $models, string $usual_name ): array {
		$out = [];
		foreach ( is_array( $models['tier_variation'] ?? null ) ? $models['tier_variation'] : [] as $tier ) {
			$options = [];
			$images  = [];
			foreach ( is_array( $tier['option_list'] ?? null ) ? $tier['option_list'] : [] as $option ) {
				$options[] = Field::str( $option['option'] ?? '', 100 );
				$images[]  = Field::str( $option['image']['image_url'] ?? '', 1000 );
			}
			if ( $options ) {
				$out[] = [
					'name'    => Field::str( $tier['name'] ?? '', 100 ),
					'options' => $options,
					'images'  => $images,
				];
			}
		}
		if ( 1 === count( $out ) ) {
			$out[0]['name'] = $usual_name; // Website gọi mọi phân loại bằng một tên ("Phân loại").
		}
		return $out;
	}

	/**
	 * @param array<string,mixed>                                                                   $base   Base info.
	 * @param array<string,mixed>|null                                                              $models Response of get_model_list.
	 * @param array<int,array{name:string,options:array<int,string>,images:array<int,string>}> $tiers  Tiers.
	 * @return array<int,array{id:int,sku:string,shopee_sku:string,options:string[],regular:?int,sale:?int,on_shopee:array{0:?int,1:?int},stock:?int,image:string}> Prices in whole units; on_shopee stays what Shopee said.
	 */
	private static function units( array $base, ?array $models, array $tiers ): array {
		$out = [];
		foreach ( $tiers && is_array( $models['model'] ?? null ) ? $models['model'] : [] as $model ) {
			$options = [];
			$image   = '';
			foreach ( is_array( $model['tier_index'] ?? null ) ? $model['tier_index'] : [] as $tier => $index ) {
				$options[] = $tiers[ $tier ]['options'][ $index ] ?? '';
				$image     = 0 === $tier ? ( $tiers[0]['images'][ $index ] ?? '' ) : $image;
			}
			$out[] = self::unit( (int) ( $model['model_id'] ?? 0 ), Field::str( $model['model_sku'] ?? '', 100 ), $options, $model, $image );
		}
		return $out ? $out : [ self::unit( 0, Field::str( $base['item_sku'] ?? '', 100 ), [], $base, '' ) ];
	}

	/**
	 * @param string[]            $options Option names.
	 * @param array<string,mixed> $source  Model or base info.
	 * @return array{id:int,sku:string,shopee_sku:string,options:string[],regular:?int,sale:?int,on_shopee:array{0:?int,1:?int},stock:?int,image:string}
	 */
	private static function unit( int $id, string $sku, array $options, array $source, string $image ): array {
		$price   = is_array( $source['price_info'] ?? null ) ? (array) reset( $source['price_info'] ) : [];
		$regular = Money::minor_or_null( $price['original_price'] ?? null );
		$sale    = Money::minor_or_null( $price['current_price'] ?? null );
		$regular = $regular ? $regular : $sale;
		$sale    = $sale && $sale < $regular ? intdiv( $sale, 100 ) : null;
		$regular = $regular ? intdiv( $regular, 100 ) : null;
		return [
			'id'         => $id,
			'sku'        => $sku,
			'shopee_sku' => $sku,
			'options'    => $options,
			'regular'    => $regular,
			'sale'       => $sale,
			'on_shopee'  => [ $regular, $sale ],
			'stock'      => ItemMapper::live_stock( $source )['seller'],
			'image'      => $image,
		];
	}

	/**
	 * Website prices from the Shopee prices: the percent of the category is taken off again.
	 *
	 * @param array<string,mixed>                        $data       Draft data with every unit of the listing.
	 * @param int[]                                      $categories Categories of the website product.
	 * @param array<string,array{regular:int,sale:?int}> $own        Prices the website product has already, see PriceRule::to_woo().
	 * @return array<string,mixed>
	 */
	public static function price( array $data, PriceRule $rule, array $categories, array $own = [] ): array {
		$from = [];
		foreach ( $data['units'] as $i => $unit ) {
			$from[ $i ] = [
				'sku'     => $unit['sku'],
				'regular' => $unit['on_shopee'][0],
				'sale'    => $unit['on_shopee'][1],
			];
		}
		$data['percent'] = $rule->percent( $categories );
		foreach ( $rule->to_woo( $from, $data['percent'], $own ) as $i => $price ) {
			$data['units'][ $i ]         = array_merge( $data['units'][ $i ], $price );
			$data['units'][ $i ]['auto'] = array_values( $price );
		}
		return $data;
	}

	/**
	 * Another category may have another percent: prices nobody typed follow it.
	 *
	 * @param array<string,mixed> $data Draft data after the form was read.
	 * @return array<string,mixed>
	 */
	public static function reprice( array $data, PriceRule $rule ): array {
		if ( ! isset( $data['percent'] ) || self::NEW_PRODUCT !== $data['mode'] || $rule->percent( $data['categories'] ) === (float) $data['percent'] ) {
			return $data;
		}
		$new = self::price( $data, $rule, $data['categories'] );
		foreach ( $data['units'] as $i => $unit ) {
			if ( [ $unit['regular'], $unit['sale'] ] !== $unit['auto'] ) {
				$new['units'][ $i ]['regular'] = $unit['regular'];
				$new['units'][ $i ]['sale']    = $unit['sale'];
			}
		}
		return $new;
	}

	/**
	 * Plain text of the description, of both kinds Shopee has.
	 *
	 * @param array<string,mixed> $base Base info.
	 */
	public static function description( array $base ): string {
		$fields = Field::dig( $base, [ 'description_info', 'extended_description', 'field_list' ] );
		$parts  = [];
		foreach ( is_array( $fields ) ? $fields : [] as $field ) {
			if ( 'text' === ( $field['field_type'] ?? '' ) && is_string( $field['text'] ?? null ) ) {
				$parts[] = trim( $field['text'] );
			}
		}
		$text = $parts ? implode( "\n", $parts ) : ( is_string( $base['description'] ?? null ) ? $base['description'] : '' );
		return trim( $text );
	}

	/**
	 * @param array<string,mixed> $base Base info.
	 * @return array<int,array{name:string,value:string}> Attributes stated on Shopee.
	 */
	public static function facts( array $base ): array {
		$out = [];
		foreach ( is_array( $base['attribute_list'] ?? null ) ? $base['attribute_list'] : [] as $attribute ) {
			$values = [];
			foreach ( is_array( $attribute['attribute_value_list'] ?? null ) ? $attribute['attribute_value_list'] : [] as $value ) {
				$values[] = trim( Field::str( $value['original_value_name'] ?? '' ) . ' ' . Field::str( $value['value_unit'] ?? '' ) );
			}
			$values = Text::filled( $values );
			$name   = Field::str( $attribute['original_attribute_name'] ?? '' );
			if ( $values && '' !== $name ) {
				$out[] = [
					'name'  => $name,
					'value' => implode( ', ', $values ),
				];
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $base Base info.
	 * @return string[]
	 */
	private static function images( array $base ): array {
		$urls = Field::dig( $base, [ 'image', 'image_url_list' ] );
		return array_values( array_unique( Text::filled( array_map( 'strval', is_array( $urls ) ? $urls : [] ) ) ) );
	}

	/**
	 * The website's layout without AI: Shopee's text, the facts as a list, then the website's fixed sections.
	 *
	 * @param array<int,array{name:string,value:string}> $facts    Facts.
	 * @param array<int,array{title:string,html:string}> $sections Fixed sections of the model product.
	 * @param bool                                       $fengshui See layout().
	 */
	public static function compose( string $text, array $facts, array $sections, bool $fengshui = false ): string {
		$html = Text::to_html( Text::clean_for_shopee( $text ) );
		if ( $facts && ! self::has_section( $html, 'thong so' ) ) {
			$html .= "\n<h3>Thông số sản phẩm</h3>\n<ul>\n";
			foreach ( $facts as $fact ) {
				$html .= '<li><strong>' . Text::escape( $fact['name'] ) . ':</strong> ' . Text::escape( $fact['value'] ) . "</li>\n";
			}
			$html .= "</ul>\n";
		}
		return self::layout( $html, $sections, $fengshui );
	}

	/**
	 * Put the website's fixed sections where the website has them: before the questions, else at the end.
	 *
	 * @param array<int,array{title:string,html:string}> $sections Fixed sections of the model product.
	 * @param bool                                       $fengshui The website puts the feng shui section in a box of its own.
	 */
	public static function layout( string $html, array $sections, bool $fengshui = false ): string {
		$fixed = '';
		foreach ( $sections as $section ) {
			if ( ! self::has_section( $html, implode( ' ', array_slice( explode( ' ', Text::fold( $section['title'] ) ), 0, 2 ) ) ) ) {
				$fixed .= $section['html'] . "\n";
			}
		}
		$out = '';
		foreach ( Text::sections( $html ) as $part ) {
			$title = Text::fold( $part['title'] );
			if ( '' !== $fixed && 0 === strpos( $title, 'cau hoi thuong gap' ) ) {
				$out  .= $fixed;
				$fixed = '';
			}
			$box  = $fengshui && 0 === strpos( $title, 'phong thuy' ) && false === strpos( $part['html'], '<div' );
			$out .= ( $box ? "<div class=\"opl-fengshui\">\n" . $part['html'] . "\n</div>" : $part['html'] ) . "\n";
		}
		return trim( $out . $fixed );
	}

	private static function has_section( string $html, string $start ): bool {
		foreach ( Text::sections( $html ) as $part ) {
			if ( '' !== $start && 0 === strpos( Text::fold( $part['title'] ), $start ) ) {
				return true;
			}
		}
		return false;
	}

	private static function first_paragraph( string $text ): string {
		foreach ( (array) preg_split( '/\r\n|\r|\n/', Text::clean_for_shopee( $text ) ) as $line ) {
			$line = trim( (string) $line, " \t-–•*+" );
			if ( mb_strlen( $line ) >= 60 && false === strpos( $line, '#' ) ) {
				return Text::clip( $line, self::SHORT_MAX );
			}
		}
		return '';
	}

	/** "Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925" → "mặt dây cỏ bốn lá amethyst 6 li". */
	private static function keyword( string $name ): string {
		$parts = (array) preg_split( '/\s+[–|-]\s+/u', $name );
		return mb_strtolower( Text::clip( (string) reset( $parts ), 60 ) );
	}

	/**
	 * What the SKUs of the variations share: "OPL-PC-AME-6-MAT", "OPL-PC-AME-6-DAY" → "OPL-PC-AME-6".
	 *
	 * @param string[] $skus SKUs.
	 */
	public static function common_sku( array $skus ): string {
		$skus = array_values( Text::filled( $skus ) );
		if ( count( $skus ) < 2 ) {
			return '';
		}
		$common = (array) preg_split( '/[-_.]/', $skus[0] );
		foreach ( $skus as $sku ) {
			$same = [];
			foreach ( (array) preg_split( '/[-_.]/', $sku ) as $i => $part ) {
				if ( ! isset( $common[ $i ] ) || $common[ $i ] !== $part ) {
					break;
				}
				$same[] = $part;
			}
			$common = $same;
		}
		$sku = implode( '-', $common );
		return count( $common ) >= 2 && ! in_array( $sku, $skus, true ) ? $sku : '';
	}

	/**
	 * A SKU for a variation that has none, in the website's style: "Size 8" is S8, "Mặt dây" is M.
	 *
	 * @param string[]             $options Option names.
	 * @param array<string,string> $endings SkuGuide::endings().
	 */
	public static function unit_sku( string $parent, array $options, array $endings = [] ): string {
		$option = Text::fold( implode( ' ', $options ) );
		$tail   = $endings[ $option ] ?? strtoupper( str_replace( ' ', '-', (string) preg_replace( '/^size (\d+)$/', 's$1', $option ) ) );
		return substr( $parent . ( '' !== $tail ? '-' . $tail : '' ), 0, 100 );
	}

	/**
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array{level:string,text:string}> Level bad = may not be created yet.
	 */
	public static function check( array $data ): array {
		$out  = [];
		$bad  = static function ( string $text ) use ( &$out ): void {
			$out[] = Matcher::issue( Matcher::BAD, $text );
		};
		$warn = static function ( string $text ) use ( &$out ): void {
			$out[] = Matcher::issue( Matcher::WARN, $text );
		};
		$new  = self::NEW_PRODUCT === $data['mode'];
		$seen = $new && $data['tiers'] && '' !== $data['sku'] ? [ mb_strtolower( $data['sku'] ) => true ] : [];
		foreach ( $data['units'] as $unit ) {
			$label = implode( ', ', $unit['options'] );
			$label = '' !== $label ? 'Phân loại "' . $label . '"' : 'Sản phẩm';
			$key   = mb_strtolower( $unit['sku'] );
			if ( '' === $key ) {
				$bad( $label . ' chưa có SKU: không có SKU thì không ghép được tồn kho hai sàn.' );
			} elseif ( isset( $seen[ $key ] ) ) {
				$bad( 'SKU ' . $unit['sku'] . ' bị trùng trong bản nháp.' );
			} elseif ( $unit['sku'] !== $unit['shopee_sku'] ) {
				$warn( $label . ': SKU ' . $unit['sku'] . ' khác SKU trên Shopee (' . ( '' !== $unit['shopee_sku'] ? $unit['shopee_sku'] : 'trống' ) . ').' . ( ! empty( $data['write_skus'] ) ? ' Plugin sẽ ghi SKU này lên Shopee.' : ' Hãy bật "Ghi SKU lên Shopee", nếu không hai bên không khớp.' ) );
			}
			$seen[ $key ] = true;
			if ( ! $unit['regular'] ) {
				$bad( $label . ' chưa có giá.' );
			} elseif ( $unit['sale'] && $unit['sale'] >= $unit['regular'] ) {
				$bad( $label . ': giá khuyến mãi phải thấp hơn giá gốc.' );
			}
			if ( null === $unit['stock'] ) {
				$warn( $label . ': Shopee không trả tồn kho do shop quản lý, Woo sẽ để tồn 0.' );
			}
		}
		if ( ! $new ) {
			return $out;
		}
		if ( '' === trim( $data['name'] ) ) {
			$bad( 'Chưa có tên sản phẩm.' );
		} else {
			$length = mb_strlen( $data['name'] );
			if ( $length < self::NAME_RANGE[0] || $length > self::NAME_RANGE[1] ) {
				$warn( 'Tên dài ' . $length . ' ký tự; tên trên website thường dài 50–80 ký tự.' );
			}
		}
		if ( ! $data['images'] ) {
			$bad( 'Chưa có ảnh.' );
		}
		if ( ! $data['categories'] ) {
			$bad( 'Chưa chọn danh mục.' );
		}
		foreach ( $data['attributes'] as $attribute ) {
			if ( ! $attribute['term'] ) {
				$warn( 'Chưa rõ "' . $attribute['label'] . '": hãy chọn giá trị đúng.' );
			}
		}
		if ( '' === trim( $data['short'] ) ) {
			$warn( 'Chưa có mô tả ngắn.' );
		}
		$length = mb_strlen( Text::to_plain( $data['description'] ) );
		if ( $length < 1500 ) {
			$warn( 'Mô tả mới có ' . $length . ' ký tự; bài trên website thường dài trên 5.000 ký tự. Dùng "Viết lại bằng AI" hoặc bổ sung trước khi đăng.' );
		}
		if ( Text::sizes_differ( $data['name'], (string) ( $data['source_text'] ?? '' ) ) ) {
			$warn( 'Kích thước trong tên không thấy trong mô tả Shopee, hãy kiểm tra lại.' );
		}
		return $out;
	}

	/**
	 * @param array<int,array{level:string,text:string}> $issues check().
	 */
	public static function blocked( array $issues ): bool {
		return in_array( Matcher::BAD, array_column( $issues, 'level' ), true );
	}
}
