<?php
/**
 * A Shopee listing drafted from a Woo product (pure functions): the website's text as Shopee wants it, the shop's usual
 * category, brand, parcel and shipping, and the checks before it may be created.
 *
 * Draft data: template, name, sku, description, category_id, brand, attributes, learned, images, weight, size, guessed,
 * channels, days, location, tiers, units, percent, chain, rules, tags, facts, link_stock, suggested, size_chart.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class ShopeeDraft {

	const NO_BRAND = 'No Brand';

	const MAX_TIERS = 2;

	const MAX_MODELS = 50;

	/** Câu nói về website hoặc hứa hẹn giao hàng: Shopee phạt nếu đưa vào mô tả. */
	const OFF_SITE = '/opalina\.vn|website|trang web|hotline|zalo|facebook|fanpage|instagram|freeship|miễn phí (?:vận chuyển|giao hàng|ship)|giao hàng toàn quốc|showroom/iu';

	/** Mô tả quá dài thì giữ các đoạn này trước, theo thứ tự quan trọng. */
	const KEEP_FIRST = [ 'thong so', 'tron bo', 'huong dan bao quan', 'y nghia', 'vi sao', 'phong thuy', 'san pham nay', 'cam ket', 'cau hoi' ];

	/**
	 * @param array<string,mixed>                                                       $product  WooCatalog::detail().
	 * @param array<string,mixed>                                                       $standard ShopeeStandard::learn().
	 * @param array<string,mixed>                                                       $rules    ShopeeStandard::shape().
	 * @param array{price:string,percent:int|float,chain?:int,weight:int,size:array<int,int>,buffer:int} $settings Price source (sale|regular), percent added, price of a chain inside a combo, grams, cm, units kept back.
	 * @param array<int,int[]>                                                          $suggested Attribute values Shopee suggests, attribute_id => value ids.
	 * @return array<string,mixed>
	 */
	public static function build( array $product, array $standard, array $rules, array $settings, array $suggested = [] ): array {
		$tiers  = self::tiers( $product, $rules );
		$weight = $standard['weight'] ? $standard['weight'] : $settings['weight'] / 1000;
		$size   = min( $standard['size'] ) > 0 ? $standard['size'] : $settings['size'];
		if ( min( $product['size'] ) > 0 ) {
			$size = array_map( 'intval', array_map( 'ceil', $product['size'] ) );
		}
		if ( $standard['brand']['id'] > 0 && $standard['category_id'] === $rules['category_id'] ) {
			// Danh sách thương hiệu của Shopee rất dài, plugin chỉ tải phần đầu: thương hiệu shop đang dùng luôn hợp lệ.
			$rules['brands'][ $standard['brand']['id'] ] = $standard['brand']['name'];
		}
		$ids   = array_column( $rules['channels'], 'id' );
		$usual = array_values( array_intersect( $standard['channels'], $ids ) );
		$data  = [
			'template'    => $standard['item_id'],
			'name'        => Text::clip( Text::clean_name( $product['name'] ), $rules['name'][1] ),
			'sku'         => $product['sku'],
			'description' => self::description( $product, $rules['description'][1] ),
			'category_id' => $rules['category_id'],
			'brand'       => $standard['brand'],
			'attributes'  => [],
			'learned'     => $standard['attributes'],
			'images'      => array_slice( $product['images'], 0, $rules['images'][1] ),
			'weight'      => $product['weight'] ? $product['weight'] : $weight,
			'size'        => $size,
			'guessed'     => ! $product['weight'] && ! $standard['weight'],
			'channels'    => $usual ? $usual : $ids,
			'days'        => $standard['days'],
			'location'    => $standard['location'],
			'tiers'       => $tiers,
			'units'       => self::units( $product, $tiers, $settings ),
			'percent'     => (float) $settings['percent'],
			'chain'       => $settings['chain'] ?? 0,
			'facts'       => $product['attributes'],
			'tags'        => $product['tags'],
			'link_stock'  => true,
			'suggested'   => $suggested,
			'size_chart'  => [
				'id'          => $standard['size_chart'],
				'category_id' => $standard['category_id'],
			],
		];
		return self::for_category( $data, $rules );
	}

	/**
	 * Fit a draft to a category: its rules, and the attributes filled from what the website says, then from the shop's
	 * similar listing, then with what Shopee suggests. Attributes that are filled already are kept.
	 *
	 * @param array<string,mixed> $data  Draft data.
	 * @param array<string,mixed> $rules ShopeeStandard::shape().
	 * @return array<string,mixed>
	 */
	public static function for_category( array $data, array $rules ): array {
		$filled = [];
		foreach ( $rules['attributes'] as $attribute ) {
			$id    = $attribute['id'];
			$value = $data['attributes'][ $id ] ?? null;
			if ( self::is_empty( $value ) ) {
				$value = self::from_facts( $attribute, $data['facts'] );
			}
			if ( ! $value && isset( $data['learned'][ $id ] ) ) {
				$value         = $data['learned'][ $id ];
				$value['from'] = 'shopee';
			}
			if ( $value && $attribute['values'] ) {
				$value['values'] = array_values( array_intersect( $value['values'], array_keys( $attribute['values'] ) ) );
			}
			if ( self::is_empty( $value ) && ! empty( $data['suggested'][ $id ] ) ) {
				$known = array_intersect( $data['suggested'][ $id ], array_keys( $attribute['values'] ) );
				$value = [
					'values' => array_slice( array_values( $known ), 0, $attribute['max'] ),
					'text'   => '',
					'unit'   => '',
					'from'   => 'suggest',
				];
			}
			if ( ! self::is_empty( $value ) ) {
				$filled[ $id ] = $value;
			}
		}
		$data['category_id'] = $rules['category_id'];
		$data['attributes']  = $filled;
		$data['rules']       = $rules;
		// Mã 0 có tên là shop hoặc người dùng đã chọn No Brand; mã 0 không tên là chưa biết.
		if ( $rules['brands'] && ( '' === $data['brand']['name'] || ! isset( $rules['brands'][ $data['brand']['id'] ] ) ) ) {
			$data['brand'] = self::brand( $rules['brands'], $data['brand']['name'] );
		}
		return $data;
	}

	/**
	 * @param array<string,mixed>|null $value Value of one attribute.
	 */
	private static function is_empty( ?array $value ): bool {
		return ! $value || ( ! $value['values'] && '' === $value['text'] );
	}

	/**
	 * @param array<int,string> $brands brand_id => name.
	 * @return array{id:int,name:string}
	 */
	private static function brand( array $brands, string $name ): array {
		foreach ( [ $name, 'opalina' ] as $wanted ) {
			foreach ( $brands as $id => $brand ) {
				if ( '' !== $wanted && Text::fold( $brand ) === Text::fold( $wanted ) ) {
					return [
						'id'   => (int) $id,
						'name' => $brand,
					];
				}
			}
		}
		return [
			'id'   => 0,
			'name' => self::NO_BRAND,
		];
	}

	/**
	 * @param array<string,mixed>                           $attribute Attribute of the rules.
	 * @param array<int,array{name:string,values:string[]}> $facts     Attributes of the Woo product.
	 * @return array{values:int[],text:string,unit:string,from:string}|null
	 */
	private static function from_facts( array $attribute, array $facts ): ?array {
		$wanted = Text::fold( $attribute['name'] );
		foreach ( $facts as $fact ) {
			$label = Text::fold( $fact['name'] );
			if ( '' === $label || '' === $wanted || ( false === strpos( $wanted, $label ) && false === strpos( $label, $wanted ) ) ) {
				continue;
			}
			$ids = [];
			foreach ( $fact['values'] as $text ) {
				$id = self::find_value( $attribute['values'], $text );
				if ( $id ) {
					$ids[] = $id;
				}
			}
			if ( $ids || in_array( $attribute['type'], ShopeeStandard::FREE, true ) ) {
				return [
					'values' => array_slice( array_values( array_unique( $ids ) ), 0, $attribute['max'] ),
					'text'   => $ids ? '' : implode( ', ', $fact['values'] ),
					'unit'   => $attribute['units'][0] ?? '',
					'from'   => 'woo',
				];
			}
		}
		return null;
	}

	/**
	 * @param array<int,string> $values value_id => name.
	 * @return int 0 = not in the list.
	 */
	private static function find_value( array $values, string $text ): int {
		$in = ' ' . Text::fold( $text ) . ' ';
		foreach ( $values as $id => $name ) {
			if ( ' ' . Text::fold( $name ) . ' ' === $in ) {
				return (int) $id;
			}
		}
		foreach ( $values as $id => $name ) {
			$word = Text::fold( $name );
			if ( strlen( $word ) > 2 && false !== strpos( $in, ' ' . $word . ' ' ) ) {
				return (int) $id; // "Bạc S925 xi bạch kim" → "Bạc".
			}
		}
		return 0;
	}

	/**
	 * @param array<string,mixed> $product WooCatalog::detail().
	 * @param array<string,mixed> $rules   Rules.
	 * @return array<int,array{name:string,options:string[],labels:string[]}> options as on Woo, labels as Shopee shows them.
	 */
	private static function tiers( array $product, array $rules ): array {
		$out = [];
		foreach ( $product['tiers'] as $i => $tier ) {
			$used    = array_column( array_column( $product['units'], 'options' ), $i );
			$options = array_values( array_intersect( $tier['options'], $used ) );
			$labels  = [];
			foreach ( $options as $option ) {
				$labels[] = self::short_option( $option, $rules['option'] );
			}
			$out[] = [
				'name'    => Text::clip( $tier['name'], $rules['tier'] ),
				'options' => $options,
				'labels'  => $labels,
			];
		}
		return $out;
	}

	/** "Combo (Mặt + Dây 42cm)" is 22 characters, Shopee takes 20: "Combo Mặt+Dây 42cm". */
	public static function short_option( string $option, int $max ): string {
		if ( mb_strlen( $option ) <= $max ) {
			return $option;
		}
		$option = (string) preg_replace( '/\s*([+\/&-])\s*/u', '$1', $option );
		$option = (string) preg_replace( '/[()\s]+/u', ' ', $option );
		return Text::clip( $option, $max );
	}

	/**
	 * @param array<string,mixed>                                                       $product  WooCatalog::detail().
	 * @param array<int,array{name:string,options:string[],labels:string[]}>            $tiers    tiers().
	 * @param array{price:string,percent:int|float,chain?:int,weight:int,size:array<int,int>,buffer:int} $settings Settings.
	 * @return array<int,array{id:int,sku:string,tier_index:int[],label:string,price:int,woo_price:int,stock:int,managed:bool,image:int}>
	 */
	private static function units( array $product, array $tiers, array $settings ): array {
		$rule = new PriceRule( 0.0, [], [], $settings['price'], $settings['chain'] ?? 0 );
		$from = [];
		foreach ( $product['units'] as $i => $unit ) {
			$from[ $i ] = [
				'sku'   => $unit['sku'],
				'price' => (float) ( PriceRule::REGULAR === $settings['price'] && $unit['regular'] > 0 ? $unit['regular'] : $unit['price'] ),
			];
		}
		$prices = $rule->to_shopee( $from, (float) $settings['percent'] );
		$out    = [];
		foreach ( $product['units'] as $at_unit => $unit ) {
			$index  = [];
			$labels = [];
			foreach ( $tiers as $i => $tier ) {
				$at       = (int) array_search( $unit['options'][ $i ] ?? '', $tier['options'], true );
				$index[]  = $at;
				$labels[] = $tier['labels'][ $at ] ?? '';
			}
			$out[] = [
				'id'         => $unit['id'],
				'sku'        => $unit['sku'],
				'tier_index' => $index,
				'label'      => implode( ', ', $labels ),
				'price'      => $prices[ $at_unit ],
				'woo_price'  => (int) round( $from[ $at_unit ]['price'] ),
				'stock'      => max( 0, (int) $unit['stock'] - $settings['buffer'] ),
				'managed'    => null !== $unit['stock'],
				'image'      => $unit['image'],
			];
		}
		return $out;
	}

	/**
	 * The website's description as Shopee wants it: plain text, nothing about the website, shortened by whole sections.
	 *
	 * @param array<string,mixed> $product WooCatalog::detail().
	 */
	public static function description( array $product, int $max ): string {
		$parts = [];
		foreach ( Text::sections( $product['description'] ) as $section ) {
			$text = Text::clean_for_shopee( Text::to_plain( self::without_off_site( $section['html'] ) ) );
			// Đoạn chỉ còn lại tiêu đề sau khi bỏ câu về website.
			if ( mb_strlen( $text ) < mb_strlen( $section['title'] ) + 20 ) {
				continue;
			}
			$rank = '' === $section['title'] ? 0 : count( self::KEEP_FIRST ) + 1;
			foreach ( self::KEEP_FIRST as $i => $title ) {
				if ( 0 === strpos( Text::fold( $section['title'] ), $title ) ) {
					$rank = $i + 1;
				}
			}
			$parts[] = [
				'rank' => $rank,
				'text' => $text,
			];
		}
		if ( ! $parts ) {
			$parts[] = [
				'rank' => 0,
				'text' => Text::clean_for_shopee( Text::to_plain( self::without_off_site( '<p>' . $product['short'] . '</p>' ) ) ),
			];
		}
		$tags  = self::hashtags( $product['tags'] );
		$room  = $max - mb_strlen( $tags ) - 4;
		$order = array_keys( $parts );
		usort(
			$order,
			static function ( int $a, int $b ) use ( $parts ): int {
				return [ $parts[ $a ]['rank'], $a ] <=> [ $parts[ $b ]['rank'], $b ];
			}
		);
		$kept = [];
		foreach ( $order as $i ) {
			$length = mb_strlen( $parts[ $i ]['text'] ) + 2;
			if ( $length <= $room ) {
				$kept[ $i ] = $parts[ $i ]['text'];
				$room      -= $length;
			} elseif ( ! $kept ) {
				$kept[ $i ] = Text::clip( $parts[ $i ]['text'], $room );
				break;
			}
		}
		ksort( $kept );
		return trim( implode( "\n\n", $kept ) . ( '' !== $tags ? "\n\n" . $tags : '' ) );
	}

	/** Drop the paragraphs and list items that talk about the website, and lines of hashtags (added again from the tags). */
	private static function without_off_site( string $html ): string {
		return (string) preg_replace_callback(
			'#<(p|li|h4)\b[^>]*>.*?</\1>#isu',
			static function ( array $m ): string {
				$text = Text::to_plain( $m[0] );
				return preg_match( self::OFF_SITE, $text ) || preg_match( '/^(?:#[\p{L}\p{N}_]+\s*)+$/u', $text ) ? '' : $m[0];
			},
			$html
		);
	}

	/**
	 * @param string[] $tags Product tags.
	 */
	private static function hashtags( array $tags ): string {
		$out = [];
		foreach ( $tags as $tag ) {
			$word = (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', mb_convert_case( $tag, MB_CASE_TITLE, 'UTF-8' ) );
			if ( '' !== $word && mb_strlen( $word ) <= 30 ) {
				$out[] = '#' . $word;
			}
		}
		return implode( ' ', array_slice( array_unique( $out ), 0, Text::MAX_HASHTAGS ) );
	}

	/**
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array{level:string,text:string}> Level bad = may not be created yet.
	 */
	public static function check( array $data ): array {
		$rules = $data['rules'];
		$bad   = Text::name_problems( $data['name'], $rules['name'][0], $rules['name'][1] );
		$warn  = [];
		if ( ! $rules['category_id'] || ! $rules['leaf'] ) {
			$bad[] = 'Chưa chọn ngành hàng cuối cùng (ngành không còn mục con).';
		}
		$length = mb_strlen( $data['description'] );
		if ( $length < $rules['description'][0] || $length > $rules['description'][1] ) {
			$bad[] = 'Mô tả dài ' . $length . ' ký tự, ngành này cần từ ' . $rules['description'][0] . ' đến ' . $rules['description'][1] . '.';
		}
		if ( Text::clean_for_shopee( $data['description'] ) !== trim( $data['description'] ) ) {
			$warn[] = 'Mô tả có liên kết, số điện thoại, email hoặc quá ' . Text::MAX_HASHTAGS . ' hashtag. Plugin sẽ bỏ các phần này khi đăng.';
		}
		$images = count( $data['images'] );
		$least  = max( 1, $rules['images'][0] );
		if ( $images < $least || $images > $rules['images'][1] ) {
			$bad[] = 'Có ' . $images . ' ảnh, Shopee cần từ ' . $least . ' đến ' . $rules['images'][1] . ' ảnh.';
		}
		if ( $data['weight'] <= 0 ) {
			$bad[] = 'Chưa có cân nặng.';
		} elseif ( ! empty( $data['guessed'] ) ) {
			$warn[] = 'Cân nặng đang lấy theo mặc định trong phần Tiêu chuẩn, hãy kiểm tra.';
		}
		if ( $rules['size'] && min( $data['size'] ) < 1 ) {
			$bad[] = 'Ngành này bắt buộc có kích thước gói hàng.';
		}
		if ( ! $data['channels'] ) {
			$bad[] = 'Chưa chọn đơn vị vận chuyển.';
		}
		foreach ( $rules['channels'] as $channel ) {
			if ( in_array( $channel['id'], $data['channels'], true ) && $channel['max'] > 0 && $data['weight'] > $channel['max'] ) {
				$bad[] = $channel['name'] . ' chỉ nhận hàng tới ' . $channel['max'] . ' kg.';
			}
		}
		if ( $data['brand']['id'] < 1 ) {
			if ( $rules['brand_required'] && ! isset( $rules['brands'][0] ) ) {
				$bad[] = 'Ngành này bắt buộc chọn thương hiệu.';
			} else {
				$warn[] = 'Sản phẩm sẽ đăng với thương hiệu "' . self::NO_BRAND . '".';
			}
		}
		foreach ( $rules['attributes'] as $attribute ) {
			$value = $data['attributes'][ $attribute['id'] ] ?? null;
			if ( self::is_empty( $value ) ) {
				if ( $attribute['required'] ) {
					$bad[] = 'Thuộc tính bắt buộc "' . $attribute['name'] . '" chưa có giá trị.';
				}
			} elseif ( 'shopee' === ( $value['from'] ?? '' ) ) {
				$warn[] = 'Thuộc tính "' . $attribute['name'] . '" chép từ sản phẩm Shopee tương tự, hãy kiểm tra.';
			} elseif ( 'suggest' === ( $value['from'] ?? '' ) ) {
				$warn[] = 'Thuộc tính "' . $attribute['name'] . '" theo gợi ý của Shopee cho tên sản phẩm này, hãy kiểm tra.';
			}
		}
		if ( ! empty( $rules['size_chart'] ) && ! self::size_chart( $data ) ) {
			$bad[] = 'Ngành này bắt buộc có bảng size, mà shop chưa có sản phẩm cùng ngành kèm bảng size để dùng lại. Hãy đăng trong Kênh Người Bán.';
		}
		if ( 'mandatory' === strtolower( $rules['gtin'] ) ) {
			$bad[] = 'Ngành này bắt buộc mã vạch GTIN, plugin chưa hỗ trợ. Hãy đăng trong Kênh Người Bán.';
		}
		$out = [];
		foreach ( $bad as $text ) {
			$out[] = Matcher::issue( Matcher::BAD, $text );
		}
		foreach ( $warn as $text ) {
			$out[] = Matcher::issue( Matcher::WARN, $text );
		}
		return array_merge( $out, self::check_tiers( $data ), self::check_units( $data ) );
	}

	/**
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array{level:string,text:string}>
	 */
	private static function check_tiers( array $data ): array {
		$max          = $data['rules']['option'];
		$out          = [];
		$combinations = 1;
		if ( count( $data['tiers'] ) > self::MAX_TIERS ) {
			$out[] = Matcher::issue( Matcher::BAD, 'Shopee chỉ cho ' . self::MAX_TIERS . ' nhóm phân loại, sản phẩm Woo có ' . count( $data['tiers'] ) . '.' );
		}
		foreach ( $data['tiers'] as $tier ) {
			$combinations *= max( 1, count( $tier['labels'] ) );
			if ( count( array_unique( array_map( 'mb_strtolower', $tier['labels'] ) ) ) !== count( $tier['labels'] ) ) {
				$out[] = Matcher::issue( Matcher::BAD, 'Nhóm "' . $tier['name'] . '" có hai phân loại trùng tên sau khi rút gọn.' );
			}
			foreach ( $tier['labels'] as $i => $label ) {
				if ( '' === trim( $label ) || mb_strlen( $label ) > $max ) {
					$out[] = Matcher::issue( Matcher::BAD, 'Tên phân loại "' . $tier['options'][ $i ] . '" phải có từ 1 đến ' . $max . ' ký tự trên Shopee.' );
				} elseif ( $label !== $tier['options'][ $i ] ) {
					$out[] = Matcher::issue( Matcher::INFO, 'Phân loại "' . $tier['options'][ $i ] . '" rút gọn thành "' . $label . '" (Shopee cho tối đa ' . $max . ' ký tự).' );
				}
			}
		}
		if ( $data['tiers'] && $combinations !== count( $data['units'] ) ) {
			$out[] = Matcher::issue( Matcher::BAD, 'Woo có ' . count( $data['units'] ) . ' biến thể nhưng các nhóm phân loại tạo ra ' . $combinations . ' tổ hợp. Shopee cần đủ mọi tổ hợp, hãy bổ sung biến thể còn thiếu trên Woo.' );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array{level:string,text:string}>
	 */
	private static function check_units( array $data ): array {
		[ $min, $max ] = $data['rules']['price'];
		$out           = [];
		$seen          = [];
		$prices        = [];
		if ( count( $data['units'] ) > self::MAX_MODELS ) {
			$out[] = Matcher::issue( Matcher::BAD, 'Shopee chỉ cho ' . self::MAX_MODELS . ' phân loại, sản phẩm Woo có ' . count( $data['units'] ) . '.' );
		}
		foreach ( $data['units'] as $unit ) {
			$label = '' !== $unit['label'] ? 'Phân loại "' . $unit['label'] . '"' : 'Sản phẩm';
			$key   = mb_strtolower( $unit['sku'] );
			if ( '' === $key ) {
				$out[] = Matcher::issue( Matcher::BAD, $label . ' chưa có SKU trên Woo: không có SKU thì không ghép được tồn kho hai sàn.' );
			} elseif ( isset( $seen[ $key ] ) ) {
				$out[] = Matcher::issue( Matcher::BAD, 'SKU ' . $unit['sku'] . ' bị trùng.' );
			}
			$seen[ $key ] = true;
			if ( $unit['price'] <= 0 || $unit['price'] < $min || ( $max && $unit['price'] > $max ) ) {
				$out[] = Matcher::issue( Matcher::BAD, $label . ': giá ' . $unit['price'] . ' nằm ngoài mức Shopee cho phép.' );
			} else {
				$prices[] = $unit['price'];
			}
			if ( ! $unit['managed'] ) {
				$out[] = Matcher::issue( Matcher::WARN, $label . ': Woo chưa quản lý số lượng tồn, Shopee sẽ để tồn 0.' );
			}
		}
		if ( $prices && max( $prices ) > 5 * min( $prices ) ) {
			$out[] = Matcher::issue( Matcher::WARN, 'Phân loại đắt nhất gấp hơn 5 lần phân loại rẻ nhất, Shopee có thể từ chối.' );
		}
		return $out;
	}

	/**
	 * Body of add_item. The product is created hidden.
	 *
	 * @param array<string,mixed> $data   Draft data.
	 * @param string[]            $images image_id of each picture, in order.
	 * @return array<string,mixed>
	 */
	public static function payload( array $data, array $images ): array {
		$rules = $data['rules'];
		$first = $data['units'][0];
		$stock = [ 'stock' => $first['stock'] ];
		if ( '' !== $data['location'] ) {
			$stock['location_id'] = $data['location'];
		}
		$channels = [];
		foreach ( $rules['channels'] as $channel ) {
			$channels[] = [
				'logistic_id' => $channel['id'],
				'enabled'     => $channel['forced'] || in_array( $channel['id'], $data['channels'], true ),
			];
		}
		$body = [
			'item_name'      => $data['name'],
			'description'    => Text::clean_for_shopee( $data['description'] ),
			'category_id'    => (int) $data['category_id'],
			'item_sku'       => $data['tiers'] ? $data['sku'] : $first['sku'],
			'item_status'    => 'UNLIST',
			'condition'      => 'NEW',
			'original_price' => $first['price'],
			'seller_stock'   => [ $stock ],
			'weight'         => round( (float) $data['weight'], 3 ),
			'image'          => [ 'image_id_list' => array_values( $images ) ],
			'logistic_info'  => $channels,
			'attribute_list' => self::attribute_list( $data ),
			'brand'          => [
				'brand_id'            => (int) $data['brand']['id'],
				'original_brand_name' => '' !== $data['brand']['name'] ? $data['brand']['name'] : self::NO_BRAND,
			],
		];
		if ( min( $data['size'] ) > 0 ) {
			$body['dimension'] = [
				'package_length' => (int) $data['size'][0],
				'package_width'  => (int) $data['size'][1],
				'package_height' => (int) $data['size'][2],
			];
		}
		if ( $data['days'] > 0 ) {
			$body['pre_order'] = [
				'is_pre_order' => true,
				'days_to_ship' => (int) $data['days'],
			];
		}
		if ( self::size_chart( $data ) ) {
			$body['size_chart_info'] = [ 'size_chart_id' => self::size_chart( $data ) ];
		}
		if ( 'flexible' === strtolower( $rules['gtin'] ) ) {
			$body['gtin_code'] = '00'; // Mã Shopee quy định cho sản phẩm không có mã vạch.
		}
		return $body;
	}

	/**
	 * The size chart of the shop's similar listing, which only fits its own category.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @return int 0 = none.
	 */
	private static function size_chart( array $data ): int {
		$chart = $data['size_chart'] ?? []; // Bản nháp soạn trước 0.17.0 không có.
		return $chart && (int) $chart['category_id'] === (int) $data['category_id'] ? (int) $chart['id'] : 0;
	}

	/**
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array<string,mixed>>
	 */
	private static function attribute_list( array $data ): array {
		$out = [];
		foreach ( $data['rules']['attributes'] as $attribute ) {
			$value = $data['attributes'][ $attribute['id'] ] ?? null;
			if ( self::is_empty( $value ) ) {
				continue;
			}
			$list = [];
			foreach ( $value['values'] as $id ) {
				$list[] = [
					'value_id'            => (int) $id,
					'original_value_name' => $attribute['values'][ $id ] ?? '',
				];
			}
			if ( '' !== $value['text'] ) {
				$custom = [
					'value_id'            => 0,
					'original_value_name' => $value['text'],
				];
				if ( '' !== $value['unit'] ) {
					$custom['value_unit'] = $value['unit'];
				}
				$list[] = $custom;
			}
			$out[] = [
				'attribute_id'         => $attribute['id'],
				'attribute_value_list' => $list,
			];
		}
		return $out;
	}
}
