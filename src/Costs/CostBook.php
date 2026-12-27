<?php
/**
 * The owner's cost prices, entered per group of products: an amount per design, size and stone, and a percentage for
 * what is left empty. Percentages are taken from the price the website asks for that piece.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Costs;

use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Catalog\WooCatalog;

defined( 'ABSPATH' ) || exit;

final class CostBook {

	const OPTION = 'opl_shopee_costs';

	/** Số không có dấu % mà nhỏ chừng này thì chắc chắn là phần trăm, không phải tiền. */
	const MAX_PERCENT = 100;

	const MAX_AMOUNT = 100000000;

	/** Nhóm mà mỗi dòng của khung là tên một sản phẩm. */
	const BY_NAME = [ CostParts::NECKLACE, CostParts::OTHER ];

	/** Tên thuộc tính của website cho loại đá và cỡ đá. */
	const STONE_LABELS = [ 'da chu', 'loai da', 'da' ];
	const SIZE_LABELS  = [ 'kich thuoc da', 'co da', 'size da' ];

	/** @var array<int,array<string,mixed>> */
	private $products;

	/** @var array{parts:array<string,string>,groups:array<string,string>,packing:int} */
	private $saved;

	/** @var CostParts */
	private $parts;

	/** @var array<string,int> Part key => website price in minor units. */
	private $prices = [];

	/** @var array<string,string> Part key => first product of the website that needs it. */
	private $names = [];

	/**
	 * @param array<int,array<string,mixed>> $products WooCatalog::products(), each with "stone" and "stone_size".
	 * @param array<string,mixed>            $saved    Option.
	 */
	public function __construct( array $products, array $saved ) {
		$this->products = $products;
		$this->parts    = new CostParts( $products );

		$this->saved = [
			'parts'   => array_map( 'strval', is_array( $saved['parts'] ?? null ) ? $saved['parts'] : [] ),
			'groups'  => array_map( 'strval', is_array( $saved['groups'] ?? null ) ? $saved['groups'] : [] ),
			'packing' => (int) ( $saved['packing'] ?? 0 ),
		];

		$halves = [];
		foreach ( $this->units() as $unit ) {
			foreach ( array_keys( $unit['parts'] ) as $key ) {
				$this->names[ $key ] = $this->names[ $key ] ?? $unit['name'];
			}
			if ( 1 !== count( $unit['parts'] ) || $unit['price'] <= 0 ) {
				continue;
			}
			$key = (string) key( $unit['parts'] );
			if ( 1.0 === reset( $unit['parts'] ) ) {
				$this->prices[ $key ] = max( $this->prices[ $key ] ?? 0, $unit['price'] );
			} else {
				$halves[ $key ] = 2 * $unit['price']; // Chỉ bán lẻ từng chiếc.
			}
		}
		$this->prices += $halves;
	}

	public static function load(): self {
		$saved    = get_option( self::OPTION, [] );
		$products = array_filter(
			( new WooCatalog() )->products(),
			static function ( array $product ): bool {
				return in_array( $product['status'], [ 'publish', 'private' ], true );
			}
		);
		return new self( self::with_facts( $products ), is_array( $saved ) ? $saved : [] );
	}

	/**
	 * Add the stone and its size from the website's attributes.
	 *
	 * @param array<int,array<string,mixed>> $products WooCatalog::products().
	 * @return array<int,array<string,mixed>>
	 */
	private static function with_facts( array $products ): array {
		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$label = Text::fold( (string) $attribute->attribute_label );
			$field = in_array( $label, self::STONE_LABELS, true ) ? 'stone' : ( in_array( $label, self::SIZE_LABELS, true ) ? 'stone_size' : '' );
			if ( '' === $field || ! $products ) {
				continue;
			}
			$terms = wp_get_object_terms( array_keys( $products ), wc_attribute_taxonomy_name( $attribute->attribute_name ), [ 'fields' => 'all_with_object_id' ] );
			foreach ( is_array( $terms ) ? $terms : [] as $term ) {
				$products[ (int) ( $term->to_array()['object_id'] ?? 0 ) ][ $field ] = (string) $term->name;
			}
		}
		return $products;
	}

	public function parts(): CostParts {
		return $this->parts;
	}

	/** Box, cloth, card and bag of one order, in minor units. */
	public function packing(): int {
		return $this->saved['packing'] * 100;
	}

	/** Has the owner entered anything? */
	public function is_filled(): bool {
		return (bool) ( $this->saved['parts'] || $this->saved['groups'] );
	}

	/**
	 * Every unit the website sells.
	 *
	 * @return array<int,array{product:int,name:string,option:string,sku:string,price:int,parts:array<string,float>}>
	 */
	public function units(): array {
		$out = [];
		foreach ( $this->products as $product ) {
			foreach ( $product['units'] as $unit ) {
				$out[] = [
					'product' => (int) $product['id'],
					'name'    => $product['name'],
					'option'  => $unit['name'],
					'sku'     => $unit['sku'],
					'price'   => (int) $unit['price'],
					'parts'   => $this->parts->read( '' !== $unit['sku'] ? $unit['sku'] : $product['sku'], $product['name'], $unit['name'], (string) ( $product['stone'] ?? '' ), (string) ( $product['stone_size'] ?? '' ) ),
				];
			}
		}
		return $out;
	}

	/**
	 * The input frames: rows and columns that exist on the website, plus what was saved for pieces it no longer shows and
	 * pieces that only Shopee sells.
	 *
	 * @param array<string,array{name:string}> $sold Part key => a product that needs it, ShopEconomics::empty_cells().
	 * @return array<string,array{percent:string,rows:array<string,string>,stones:array<string,string>,cells:array<string,array<string,array{key:string,value:string,price:int,like:string}>>}>
	 *         Group => frame; cells by row and stone.
	 */
	public function frames( array $sold = [] ): array {
		$names = $this->names;
		foreach ( $sold as $key => $cell ) {
			$names[ $key ] = $names[ $key ] ?? $cell['name'];
		}
		$out = [];
		foreach ( array_keys( $names + $this->saved['parts'] ) as $key ) {
			$key = (string) $key;

			[ $group, $design, $size, $stone ] = CostParts::split( $key );
			if ( ! isset( CostParts::GROUPS[ $group ] ) ) {
				continue;
			}
			$listed = in_array( $group, self::BY_NAME, true );
			$row    = CostParts::rank( $key ) . '|' . $design . '|' . str_pad( $size, 2, '0', STR_PAD_LEFT );
			$cell   = [
				'key'   => $key,
				'value' => $this->saved['parts'][ $key ] ?? '',
				'price' => $this->prices[ $key ] ?? 0,
				'like'  => $this->like( $key ),
			];

			$out[ $group ]['rows'][ $row ]            = $listed ? ( $names[ $key ] ?? $design ) : CostParts::row_name( $key );
			$out[ $group ]['stones'][ $stone ]        = $this->parts->stone_name( $stone );
			$out[ $group ]['cells'][ $row ][ $stone ] = $cell;
		}
		$sorted = [];
		foreach ( array_keys( CostParts::GROUPS ) as $group ) {
			if ( isset( $out[ $group ] ) ) {
				ksort( $out[ $group ]['rows'] );
				ksort( $out[ $group ]['stones'] );
				$sorted[ $group ] = [ 'percent' => $this->saved['groups'][ $group ] ?? '' ] + $out[ $group ];
			}
		}
		return $sorted;
	}

	/**
	 * What one unit costs.
	 *
	 * @param array<string,float> $parts CostParts::read().
	 * @return array{cost:int,how:string,exact:bool}|null Minor units; exact = every part has an amount of its own. null =
	 *                                                    something is missing.
	 */
	public function cost( array $parts ): ?array {
		$total = 0.0;
		$how   = [];
		$exact = true;
		foreach ( $parts as $key => $count ) {
			[ $value, $own ] = $this->value( (string) $key );
			if ( null === $value ) {
				return null;
			}
			$total += $value * $count;
			$exact  = $exact && $own;
			$how[]  = ( 1.0 !== $count ? 'nửa ' : '' ) . $this->parts->name( (string) $key ) . ( $own ? '' : ' (theo % của nhóm)' );
		}
		return $how ? [
			'cost'  => (int) round( $total ),
			'how'   => implode( ' + ', $how ),
			'exact' => $exact,
		] : null;
	}

	/**
	 * Parts whose cost is not known: the cells the owner has yet to fill.
	 *
	 * @param array<string,float> $parts CostParts::read().
	 * @return string[] Part keys.
	 */
	public function empty_cells( array $parts ): array {
		$out = [];
		foreach ( array_keys( $parts ) as $key ) {
			if ( null === $this->value( (string) $key )[0] ) {
				$out[] = (string) $key;
			}
		}
		return $out;
	}

	/**
	 * Where the owner finds a cell on the tab "Giá vốn": its name and its frame.
	 *
	 * @param string $sold Product that needs it, for a piece the website does not have.
	 */
	public function cell_name( string $key, string $sold = '' ): string {
		$group = CostParts::split( $key )[0];
		$name  = in_array( $group, self::BY_NAME, true ) ? ( $this->names[ $key ] ?? $sold ) : '';
		return '"' . ( '' !== $name ? $name : $this->parts->name( $key ) ) . '" ở khung ' . ( CostParts::GROUPS[ $group ] ?? $group );
	}

	/**
	 * @return array{0:?float,1:bool} Minor units for one whole piece, and whether the owner entered it for this piece.
	 */
	private function value( string $key ): array {
		$price = $this->prices[ $key ] ?? 0;
		foreach ( $this->alike( $key ) as $same ) {
			$value = self::amount( $this->saved['parts'][ $same ] ?? '', $price > 0 ? $price : ( $this->prices[ $same ] ?? 0 ) );
			if ( null !== $value ) {
				return [ $value, true ];
			}
		}
		if ( 0 === $price ) {
			foreach ( $this->alike( $key ) as $same ) {
				$price = max( $price, $this->prices[ $same ] ?? 0 );
			}
		}
		return [ self::amount( $this->saved['groups'][ CostParts::split( $key )[0] ] ?? '', $price ), false ];
	}

	/**
	 * A chain sold without its length costs what the same chain with a length costs, the dearest one first.
	 *
	 * @return string[] The key itself first.
	 */
	private function alike( string $key ): array {
		[ $group, $design, $size ] = CostParts::split( $key );
		$out                       = [];
		if ( CostParts::CHAIN === $group ) {
			foreach ( array_keys( $this->saved['parts'] + $this->prices ) as $other ) {
				$part = CostParts::split( (string) $other );
				if ( $part[0] === $group && $part[1] === $design && $part[2] !== $size ) {
					$out[ $other ] = (int) $part[2];
				}
			}
			arsort( $out );
		}
		return array_merge( [ $key ], array_map( 'strval', array_keys( $out ) ) );
	}

	/** The piece whose cost stands in for an empty cell: "Dây bán kèm mặt 45cm"; '' = none. */
	private function like( string $key ): string {
		foreach ( $this->alike( $key ) as $same ) {
			if ( '' !== ( $this->saved['parts'][ $same ] ?? '' ) ) {
				return $same === $key ? '' : $this->parts->name( $same );
			}
		}
		return '';
	}

	/**
	 * @param string $value Saved value: "250000" or "40%".
	 * @param int    $price Minor units the percentage is taken from, 0 = unknown.
	 * @return float|null Minor units.
	 */
	private static function amount( string $value, int $price ): ?float {
		if ( '' === $value ) {
			return null;
		}
		if ( '%' === substr( $value, -1 ) ) {
			return $price > 0 ? $price * (float) $value / 100 : null;
		}
		return (float) $value * 100;
	}

	/**
	 * What was typed, cleaned: "250.000" and "250k" → "250000", "37,5 %" and "40" → "37.5%" and "40%".
	 *
	 * @param mixed $typed   Text.
	 * @param bool  $percent Only a percentage makes sense here.
	 * @return string|null '' = empty, null = not understood.
	 */
	public static function clean( $typed, bool $percent = false ): ?string {
		$text = str_replace( [ ' ', "\u{00A0}", '₫', 'đ', 'Đ' ], '', is_scalar( $typed ) ? trim( (string) $typed ) : '' );
		if ( '' === $text ) {
			return '';
		}
		if ( preg_match( '/^(\d{1,3}(?:[.,]\d{1,2})?)%?$/D', $text, $m ) ) {
			$number = (float) str_replace( ',', '.', $m[1] );
			return $number > 0 && $number <= self::MAX_PERCENT ? rtrim( rtrim( number_format( $number, 2, '.', '' ), '0' ), '.' ) . '%' : null;
		}
		if ( $percent || ! preg_match( '/^(\d{1,3}(?:[.,]\d{3})+|\d+)(k?)$/iD', $text, $m ) ) {
			return null;
		}
		$amount = (int) preg_replace( '/\D/', '', $m[1] ) * ( '' !== $m[2] ? 1000 : 1 );
		return $amount > self::MAX_PERCENT && $amount <= self::MAX_AMOUNT ? (string) $amount : null;
	}

	/**
	 * Save the form. Costs of pieces that are not on the form are kept.
	 *
	 * @param array<int|string,mixed> $cells   Part key => typed.
	 * @param array<int|string,mixed> $groups  Group => typed percentage.
	 * @param mixed                   $packing Typed amount.
	 * @return string[] What was not understood and therefore not changed.
	 */
	public static function save( array $cells, array $groups, $packing ): array {
		$saved = get_option( self::OPTION, [] );
		$out   = [
			'parts'   => is_array( $saved['parts'] ?? null ) ? $saved['parts'] : [],
			'groups'  => is_array( $saved['groups'] ?? null ) ? $saved['groups'] : [],
			'packing' => (int) ( $saved['packing'] ?? 0 ),
		];
		$wrong = [];
		foreach ( [
			'parts'  => $cells,
			'groups' => $groups,
		] as $list => $typed ) {
			foreach ( $typed as $key => $text ) {
				$key = (string) $key;
				if ( ! isset( CostParts::GROUPS[ CostParts::split( $key )[0] ] ) || strlen( $key ) > 120 || preg_match( '/[<>"]/', $key ) ) {
					continue;
				}
				$value = self::clean( $text, 'groups' === $list );
				if ( null === $value ) {
					$wrong[] = (string) $text;
				} elseif ( '' === $value ) {
					unset( $out[ $list ][ $key ] );
				} else {
					$out[ $list ][ $key ] = $value;
				}
			}
		}
		$value = self::clean( $packing );
		if ( null === $value || '%' === substr( $value, -1 ) ) {
			$wrong[] = (string) $packing;
		} else {
			$out['packing'] = (int) $value;
		}
		update_option( self::OPTION, $out, false );
		return $wrong;
	}
}
