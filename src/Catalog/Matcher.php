<?php
/**
 * Puts the two catalogues side by side (pure functions). The SKU is the only key that links a Shopee unit to a Woo unit,
 * the same as in the stock sync and the reports; names are only used to suggest what may be the same product.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class Matcher {

	const LINKED  = 'linked';
	const PARTIAL = 'partial';
	const SHOPEE  = 'shopee';
	const WOO     = 'woo';

	const GROUPS = [
		self::SHOPEE  => 'Chỉ có trên Shopee',
		self::WOO     => 'Chỉ có trên Woo',
		self::PARTIAL => 'Thiếu phân loại',
		self::LINKED  => 'Đã khớp',
	];

	/** Tên giống nhau từ mức này thì gợi ý là cùng một sản phẩm. */
	const ALIKE = 0.55;

	const BAD  = 'bad';
	const WARN = 'warn';
	const INFO = 'info';

	const DUPLICATE = 'duplicate';

	/** Một dòng ghi chú kể tên nhiều nhất từng này SKU. */
	const NAMED = 6;

	/** Trạng thái của sản phẩm Woo mà khách chưa xem được. */
	const NOT_PUBLIC = [
		'draft'   => 'bản nháp',
		'pending' => 'chờ duyệt',
		'future'  => 'hẹn giờ đăng',
		'private' => 'riêng tư',
	];

	/**
	 * @param array<int,array<string,mixed>> $items    ShopeeCatalog::items().
	 * @param array<int,array<string,mixed>> $products WooCatalog::products().
	 * @param PriceRule|null                 $rule     How the prices of the two platforms belong together.
	 * @return array<int,array<string,mixed>> Rows: group (self::GROUPS), item (?Shopee item), product (?Woo product),
	 *         products (ids of every Woo product sharing this item, the one above first), others (how many more of them), missing_woo (Shopee units Woo does not have),
	 *         addable (those of them that could become Woo variations as they are, each with product = the one it belongs to),
	 *         missing_shopee (units of any of these products Shopee does not have, each with owner = its product; not those the
	 *         owner keeps off Shopee), prices (PriceCheck::pairs()), guess (?array{id:int,name:string,score:float}: the product
	 *         on the other side that looks the same), issues (array of array{level:string,text:string}).
	 */
	public static function rows( array $items, array $products, ?PriceRule $rule = null ): array {
		$rule    = $rule ?? new PriceRule();
		$woo     = self::index( $products );
		$shopee  = self::index( $items );
		$parents = [];
		foreach ( $products as $product ) {
			if ( $product['variable'] && '' !== $product['sku'] ) {
				$parents[ WooStock::key( $product['sku'] ) ] = $product['id'];
			}
		}
		$rows   = [];
		$linked = []; // product_id => SKU key có trên Shopee.
		foreach ( $items as $item ) {
			$counts  = [];
			$missing = [];
			$pairs   = [];
			$general = []; // SKU của cả sản phẩm Woo => số phân loại Shopee đang mang nó.
			$issues  = self::item_issues( $item, $shopee, $woo );
			foreach ( $item['units'] as $unit ) {
				$key   = WooStock::key( $unit['sku'] );
				$found = '' === $key ? [] : ( $woo[ $key ] ?? [] );
				if ( count( $found ) > 1 ) {
					$issues[] = self::issue( self::BAD, 'SKU ' . $unit['sku'] . ' có ở ' . count( $found ) . ' sản phẩm Woo.', self::DUPLICATE );
				}
				if ( ! $found ) {
					$missing[] = $unit;
					if ( '' !== $key && isset( $parents[ $key ] ) ) {
						$counts[ $parents[ $key ] ] = ( $counts[ $parents[ $key ] ] ?? 0 ) + 1;
						$linked[ $parents[ $key ] ] = $linked[ $parents[ $key ] ] ?? [];
						$general[ $unit['sku'] ]    = ( $general[ $unit['sku'] ] ?? 0 ) + 1;
					}
					continue;
				}
				$product_id                    = $found[0][0];
				$counts[ $product_id ]         = ( $counts[ $product_id ] ?? 0 ) + 1;
				$linked[ $product_id ][ $key ] = true;
				$issues                        = array_merge( $issues, self::unit_issues( $unit, $found[0][1] ) );
				$pairs[]                       = [ $unit, $found[0][1], $products[ $product_id ] ];
			}
			$prices = PriceCheck::pairs( $pairs, $rule );
			$issues = array_merge( $issues, self::price_issues( $prices, $rule->base() ) );
			foreach ( $general as $sku => $times ) {
				$issues[] = self::issue( self::BAD, 'SKU ' . $sku . ' là SKU chung của sản phẩm Woo, chưa chỉ rõ phân loại nào (' . $times . ' phân loại Shopee).' );
			}
			arsort( $counts );
			// Bài mang SKU của sản phẩm nào thì sản phẩm đó là chính, dù các món khác có nhiều phân loại hơn.
			$key  = WooStock::key( $item['sku'] );
			$self = '' === $key ? 0 : ( $parents[ $key ] ?? $woo[ $key ][0][0] ?? 0 );
			if ( isset( $counts[ $self ] ) ) {
				$counts = [ $self => $counts[ $self ] ] + $counts;
			}
			$product_id = (int) key( $counts );
			$product    = $products[ $product_id ] ?? null;
			if ( $product && Text::sizes_differ( $item['name'], $product['name'] ) ) {
				$issues[] = self::issue( self::BAD, 'Kích thước trong tên khác nhau: Shopee ' . implode( ', ', Text::sizes( $item['name'] ) ) . ', Woo ' . implode( ', ', Text::sizes( $product['name'] ) ) . '.' );
			}
			foreach ( array_keys( $counts ) as $id ) {
				if ( isset( self::NOT_PUBLIC[ $products[ $id ]['status'] ] ) ) {
					$issues[] = self::issue( self::INFO, 'Sản phẩm website #' . $id . ' chưa đăng (' . self::NOT_PUBLIC[ $products[ $id ]['status'] ] . ').' );
				}
			}
			$rows[] = [
				'group'          => $product ? ( $missing ? self::PARTIAL : self::LINKED ) : self::SHOPEE,
				'item'           => $item,
				'product'        => $product,
				'products'       => array_map( 'intval', array_keys( $counts ) ),
				'others'         => max( 0, count( $counts ) - 1 ),
				'missing_woo'    => $missing,
				'addable'        => $product ? self::addable( $missing, $item, $parents, array_intersect_key( $products, $counts ) ) : [],
				'missing_shopee' => [],
				'prices'         => $prices,
				'guess'          => null,
				'issues'         => array_values( array_column( $issues, null, 'text' ) ),
			];
		}
		foreach ( $rows as &$row ) {
			if ( ! $row['product'] ) {
				$row['guess'] = self::guess( $row['item']['name'], $products, $linked );
				continue;
			}
			// Bài bán nhiều sản phẩm thì thiếu phân loại của món nào cũng là thiếu, không riêng món chính.
			foreach ( $row['products'] as $id ) {
				foreach ( $products[ $id ]['units'] as $unit ) {
					$key = WooStock::key( $unit['sku'] );
					if ( empty( $unit['skip'] ) && ( '' === $key || ! isset( $linked[ $id ][ $key ] ) ) ) {
						$row['missing_shopee'][] = $unit + [ 'owner' => $id ];
						$row['group']            = self::PARTIAL;
					}
				}
			}
		}
		unset( $row );
		$used = [];
		foreach ( $rows as $row ) {
			if ( $row['product'] ) {
				$used[ $row['item']['id'] ] = true;
			}
		}
		foreach ( $products as $product ) {
			if ( isset( $linked[ $product['id'] ] ) ) {
				continue;
			}
			$rows[] = [
				'group'          => self::WOO,
				'item'           => null,
				'product'        => $product,
				'products'       => [ $product['id'] ],
				'others'         => 0,
				'missing_woo'    => [],
				'addable'        => [],
				'missing_shopee' => $product['units'],
				'prices'         => [],
				'guess'          => self::guess( $product['name'], $items, $used ),
				'issues'         => self::product_issues( $product, $woo ),
			];
		}
		return $rows;
	}

	/**
	 * Units without a SKU. The only unit of an item may rely on the SKU of the item itself.
	 *
	 * @param array<string,mixed> $owner Shopee item or Woo product.
	 */
	public static function without_sku( array $owner ): int {
		$out = 0;
		foreach ( $owner['units'] as $unit ) {
			if ( '' === ( $unit['own_sku'] ?? $unit['sku'] ) && ( '' === $unit['sku'] || count( $owner['units'] ) > 1 ) ) {
				++$out;
			}
		}
		return $out;
	}

	/**
	 * Missing units with a SKU that is only theirs, and that are another way to buy one of the linked products. The others
	 * first need their SKUs repaired, or are a product of their own: a Garnet pendant is no variation of the Moissanite one.
	 *
	 * @param array<int,array<string,mixed>> $missing Shopee units Woo does not have.
	 * @param array<string,mixed>            $item    Their item.
	 * @param array<string,int>              $parents SKU key of variable Woo products.
	 * @param array<int,array<string,mixed>> $linked  Woo products of this item.
	 * @return array<int,array<string,mixed>> With product.
	 */
	private static function addable( array $missing, array $item, array $parents, array $linked ): array {
		$times = array_count_values( array_map( [ WooStock::class, 'key' ], array_column( $item['units'], 'sku' ) ) );
		$out   = [];
		foreach ( $missing as $unit ) {
			$key = WooStock::key( $unit['own_sku'] );
			if ( '' !== $key && 1 === $times[ $key ] && ! isset( $parents[ $key ] ) ) {
				$home = self::home( $unit, $linked );
				if ( $home ) {
					$out[] = $unit + [ 'product' => $home ];
				}
			}
		}
		return $out;
	}

	/**
	 * Which of the linked products a new unit belongs to: the one whose SKUs begin the same, OPL-PC-MSG-6-C42 with
	 * OPL-PC-MSG-6, unless the names speak of different stones.
	 *
	 * @param array<string,mixed>            $unit   Shopee unit.
	 * @param array<int,array<string,mixed>> $linked Woo products.
	 * @return int 0 = none of them for certain.
	 */
	private static function home( array $unit, array $linked ): int {
		$best = 0;
		$most = -1;
		$own  = explode( '-', WooStock::key( $unit['own_sku'] ) );
		foreach ( $linked as $id => $product ) {
			if ( Kinds::apart( $unit['name'], $product['name'] ) ) {
				continue;
			}
			$same = 0;
			foreach ( array_merge( [ $product['sku'] ], array_column( $product['units'], 'sku' ) ) as $sku ) {
				$same = max( $same, count( array_intersect_assoc( $own, explode( '-', WooStock::key( $sku ) ) ) ) );
			}
			if ( $same === $most ) {
				$best = 0;
			} elseif ( $same > $most ) {
				$best = (int) $id;
				$most = $same;
			}
		}
		return $best;
	}

	/**
	 * The product on the other side whose name looks most like this one.
	 *
	 * @param array<int,array<string,mixed>> $list Items or products.
	 * @return array{id:int,name:string,score:float}|null
	 */
	public static function look_alike( string $name, array $list ): ?array {
		return self::guess( $name, $list, [] );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows rows().
	 * @return array<string,int> Group => count.
	 */
	public static function counts( array $rows ): array {
		$out = array_fill_keys( array_keys( self::GROUPS ), 0 );
		foreach ( $rows as $row ) {
			++$out[ $row['group'] ];
		}
		return $out;
	}

	/**
	 * Which Woo unit each Shopee unit stands for: by SKU first, then by the name of the option, then by the order when
	 * both sides have the same number of units left.
	 *
	 * @param array<int,array<string,mixed>> $shopee Units of one item.
	 * @param array<int,array<string,mixed>> $woo    Units of one product.
	 * @return array<int,int> model_id => Woo unit id (0 = no partner found).
	 */
	public static function pair_units( array $shopee, array $woo ): array {
		$out  = [];
		$left = array_column( $woo, null, 'id' );
		if ( 1 === count( $shopee ) && 1 === count( $woo ) ) {
			return [ (int) $shopee[0]['id'] => (int) $woo[0]['id'] ];
		}
		foreach ( $shopee as $unit ) {
			$out[ (int) $unit['id'] ] = 0;
			foreach ( $left as $id => $other ) {
				if ( '' !== $unit['sku'] && WooStock::key( $unit['sku'] ) === WooStock::key( $other['sku'] ) ) {
					$out[ (int) $unit['id'] ] = (int) $id;
					unset( $left[ $id ] );
					break;
				}
			}
		}
		foreach ( [ 1.0, 0.6 ] as $least ) {
			foreach ( $shopee as $unit ) {
				if ( $out[ (int) $unit['id'] ] ) {
					continue;
				}
				$best  = 0;
				$score = 0.0;
				foreach ( $left as $id => $other ) {
					$now = self::option_score( $unit['name'], $other['name'] );
					if ( $now >= $least && $now > $score ) {
						$best  = (int) $id;
						$score = $now;
					}
				}
				if ( $best ) {
					$out[ (int) $unit['id'] ] = $best;
					unset( $left[ $best ] );
				}
			}
		}
		return $out;
	}

	private static function option_score( string $a, string $b ): float {
		$wa = Text::filled( explode( ' ', Text::fold( $a ) ) );
		$wb = Text::filled( explode( ' ', Text::fold( $b ) ) );
		if ( ! $wa || ! $wb ) {
			return 0.0;
		}
		// "Size 8" và "Size 9" chỉ khác con số: khác số là khác phân loại.
		if ( array_diff( array_filter( $wa, 'is_numeric' ), $wb ) || array_diff( array_filter( $wb, 'is_numeric' ), $wa ) ) {
			return 0.0;
		}
		return 2 * count( array_intersect( $wa, $wb ) ) / ( count( $wa ) + count( $wb ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $list Items or products.
	 * @return array<string,array<int,array{0:int,1:array<string,mixed>}>> SKU key => [ owner id, unit ].
	 */
	private static function index( array $list ): array {
		$out = [];
		foreach ( $list as $owner ) {
			foreach ( $owner['units'] as $unit ) {
				$key = WooStock::key( $unit['sku'] );
				if ( '' !== $key ) {
					$out[ $key ][] = [ (int) $owner['id'], $unit ];
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $list  Items or products of the other side.
	 * @param array<int,mixed>               $taken Ids that already have a partner.
	 * @return array{id:int,name:string,score:float}|null
	 */
	private static function guess( string $name, array $list, array $taken ): ?array {
		$best = null;
		foreach ( $list as $other ) {
			if ( isset( $taken[ $other['id'] ] ) ) {
				continue;
			}
			$score = Text::score( $name, $other['name'] );
			if ( $score >= self::ALIKE && ( null === $best || $score > $best['score'] ) ) {
				$best = [
					'id'    => (int) $other['id'],
					'name'  => (string) $other['name'],
					'score' => $score,
				];
			}
		}
		return $best;
	}

	/**
	 * @param array<string,mixed>                                                     $item   Shopee item.
	 * @param array<string,array<int,array{0:int,1:array<string,mixed>}>> $shopee index() of the Shopee side.
	 * @param array<string,array<int,array{0:int,1:array<string,mixed>}>> $woo    index() of the Woo side.
	 * @return array<int,array{level:string,text:string}>
	 */
	private static function item_issues( array $item, array $shopee, array $woo ): array {
		$out       = [];
		$empty     = 0;
		$borrowed  = 0;
		$times     = [];
		$elsewhere = [];
		foreach ( $item['units'] as $unit ) {
			$key = WooStock::key( $unit['sku'] );
			if ( '' === $key ) {
				++$empty;
				continue;
			}
			if ( '' === $unit['own_sku'] ) {
				++$borrowed;
			} else {
				$times[ $unit['sku'] ] = ( $times[ $unit['sku'] ] ?? 0 ) + 1;
			}
			if ( count( array_unique( array_column( $shopee[ $key ], 0 ) ) ) > 1 ) {
				$elsewhere[] = $unit['sku'];
			}
		}
		foreach ( $times as $sku => $count ) {
			if ( $count < 2 ) {
				continue;
			}
			// Nhiều phân loại Shopee cùng là một phân loại Woo (vd. mặt dây bán kèm 42cm, 45cm) thì dùng chung SKU là đúng.
			$out[] = 1 === count( $woo[ WooStock::key( (string) $sku ) ] ?? [] )
				? self::issue( self::INFO, $count . ' phân loại Shopee dùng chung SKU ' . $sku . ': mỗi phân loại đều hiện đủ tồn Woo.' )
				: self::issue( self::BAD, $count . ' phân loại Shopee dùng chung SKU ' . $sku . '.', self::DUPLICATE );
		}
		if ( $empty ) {
			$out[] = self::issue( self::BAD, $empty . ' phân loại chưa có SKU trên Shopee.' );
		}
		if ( $borrowed && count( $item['units'] ) > 1 ) {
			$out[] = self::issue( self::BAD, $borrowed . ' phân loại chưa có SKU riêng, đang dùng SKU chung của sản phẩm (' . $item['sku'] . ').' );
		} elseif ( $borrowed ) {
			$out[] = self::issue( self::INFO, 'Phân loại duy nhất chưa có SKU riêng nên dùng SKU của sản phẩm (' . $item['sku'] . '). Vẫn khớp đúng.' );
		}
		$elsewhere = array_values( array_unique( $elsewhere ) );
		if ( $elsewhere ) {
			// Một món bán ở nhiều bài là chủ ý của shop, không phải lỗi SKU: nhắc một dòng, không đếm vào "Cần sửa".
			$more  = count( $elsewhere ) - self::NAMED;
			$out[] = self::issue( self::INFO, 'Cũng bán ở bài Shopee khác, nên bài nào cũng hiện đủ tồn Woo: ' . implode( ', ', array_slice( $elsewhere, 0, self::NAMED ) ) . ( $more > 0 ? ' và ' . $more . ' SKU khác' : '' ) . '.' );
		}
		if ( 'BANNED' === $item['status'] ) {
			$out[] = self::issue( self::BAD, 'Shopee đang khóa sản phẩm này.' );
		} elseif ( 'UNLIST' === $item['status'] ) {
			$out[] = self::issue( self::INFO, 'Đang ẩn trên Shopee.' );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed>                                                     $product Woo product.
	 * @param array<string,array<int,array{0:int,1:array<string,mixed>}>> $woo     index() of the Woo side.
	 * @return array<int,array{level:string,text:string}>
	 */
	private static function product_issues( array $product, array $woo ): array {
		$out       = [];
		$empty     = 0;
		$unmanaged = 0;
		foreach ( $product['units'] as $unit ) {
			$key = WooStock::key( $unit['sku'] );
			if ( '' === $key ) {
				++$empty;
			} elseif ( count( $woo[ $key ] ) > 1 ) {
				$out[] = self::issue( self::BAD, 'SKU ' . $unit['sku'] . ' bị trùng trên Woo.', self::DUPLICATE );
			}
			if ( null === $unit['stock'] ) {
				++$unmanaged;
			}
		}
		if ( $empty ) {
			$out[] = self::issue( self::BAD, $empty . ' phân loại chưa có SKU trên Woo.' );
		}
		if ( $unmanaged ) {
			$out[] = self::issue( self::WARN, 'Woo chưa quản lý số lượng tồn (' . $unmanaged . ' phân loại).' );
		}
		if ( 'publish' !== $product['status'] ) {
			$out[] = self::issue( self::INFO, 'Chưa đăng trên website (' . ( self::NOT_PUBLIC[ $product['status'] ] ?? $product['status'] ) . ').' );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $shopee Shopee unit.
	 * @param array<string,mixed> $woo    Woo unit with the same SKU.
	 * @return array<int,array{level:string,text:string}>
	 */
	private static function unit_issues( array $shopee, array $woo ): array {
		$out = [];
		if ( null === $woo['stock'] ) {
			$out[] = self::issue( self::WARN, $shopee['sku'] . ': Woo chưa quản lý số lượng tồn.' );
		} elseif ( null !== $shopee['stock'] && $shopee['stock'] !== $woo['stock'] ) {
			$out[] = self::issue( self::INFO, $shopee['sku'] . ': tồn Shopee ' . $shopee['stock'] . ', Woo ' . $woo['stock'] . '.' );
		}
		return $out;
	}

	/**
	 * Only prices that follow the rule neither before nor after a discount: a listing whose discount is running is no
	 * mistake.
	 *
	 * @param array<int,array<string,mixed>> $prices PriceCheck::pairs().
	 * @param string                         $base   PriceRule::base().
	 * @return array<int,array{level:string,text:string}>
	 */
	private static function price_issues( array $prices, string $base ): array {
		$out  = [];
		$said = PriceRule::REGULAR === $base ? [ ': giá gốc trên Shopee là ', ' (giá gốc website ' ] : [ ': Shopee đang bán ', ' (website ' ];
		foreach ( $prices as $price ) {
			if ( ! $price['agreed'] ) {
				$out[] = self::issue( self::INFO, $price['sku'] . $said[0] . Money::format( 100 * $price['have'] ) . ', theo tiêu chuẩn là ' . Money::format( 100 * $price['want'] ) . $said[1] . Money::format( 100 * $price['web'] ) . ( $price['percent'] > 0 ? ', cộng ' . PriceRule::text( $price['percent'] ) . ' %' : '' ) . ').' );
			}
		}
		return $out;
	}

	/**
	 * @param string $code What kind of issue, when other code has to recognise it.
	 * @return array{level:string,text:string,code?:string}
	 */
	public static function issue( string $level, string $text, string $code = '' ): array {
		$out = [
			'level' => $level,
			'text'  => $text,
		];
		if ( '' !== $code ) {
			$out['code'] = $code;
		}
		return $out;
	}
}
