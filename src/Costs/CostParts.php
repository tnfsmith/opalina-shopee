<?php
/**
 * What a piece of jewellery is made of, as far as its cost goes (pure functions): a combo is a pendant plus a chain, one
 * earring is half a pair, every ring size costs the same.
 *
 * A part has a key "group|design|size|stone". The website's SKUs say all of it ("OPL-PC-GAR-6-C42": four petals, Garnet,
 * 6 li, with a 42cm chain); attributes and names fill in where a SKU does not.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Costs;

use Opalina\ShopeeSync\Catalog\Text;

defined( 'ABSPATH' ) || exit;

final class CostParts {

	const RING     = 'ring';
	const EARRING  = 'earring';
	const PENDANT  = 'pendant';
	const NECKLACE = 'necklace';
	const CHAIN    = 'chain';
	const OTHER    = 'other';

	const GROUPS = [
		self::RING     => 'Nhẫn',
		self::EARRING  => 'Bông tai',
		self::PENDANT  => 'Mặt dây',
		self::NECKLACE => 'Dây chuyền ngọc trai, dây chuyền gắn đá',
		self::CHAIN    => 'Dây chuyền trơn',
		self::OTHER    => 'Sản phẩm khác',
	];

	/** Nhóm nhập theo bảng kiểu × đá; các nhóm còn lại nhập theo danh sách. */
	const BY_STONE = [ self::RING, self::EARRING, self::PENDANT ];

	/** Mã loại trong SKU của website => nhóm, tên kiểu. */
	const KINDS = [
		'RG' => [ self::RING, 'Nhẫn' ],
		'E3' => [ self::EARRING, 'Nụ trơn' ],
		'E4' => [ self::EARRING, 'Nụ 4 cánh hoa' ],
		'PP' => [ self::PENDANT, 'Một viên đá' ],
		'PF' => [ self::PENDANT, '3 cánh hoa' ],
		'PC' => [ self::PENDANT, '4 cánh hoa' ],
		'NK' => [ self::NECKLACE, 'Dây chuyền gắn sẵn' ],
		'CH' => [ self::CHAIN, 'Dây trơn' ],
	];

	/** Kiểu dây trơn. Dây bán kèm mặt là một loại riêng, rẻ hơn dây bán lẻ. */
	const WITH_PENDANT = 'kem';

	const CHAINS = [
		self::WITH_PENDANT => 'Dây bán kèm mặt',
		'mac xich'         => 'Dây mắc xích',
		'cham bi'          => 'Dây chấm bi',
		''                 => 'Dây trơn khác',
	];

	const CHAIN_STYLES = [ 'mac xich', 'cham bi' ];

	/** Mã đá trong SKU, dùng khi website chưa có sản phẩm nào để học. */
	const STONES = [
		'GAR' => 'Garnet',
		'AME' => 'Amethyst',
		'CIT' => 'Citrine',
		'TPZ' => 'Topaz',
		'PER' => 'Peridot',
		'MSW' => 'Moissanite Trắng',
		'MSG' => 'Moissanite Xanh Lá',
		'PRL' => 'Ngọc Trai Biển',
	];

	/** @var array<string,string> Code in the SKU => stone as a key. */
	private $codes = [];

	/** @var array<string,string> Stone as a key => its name. */
	private $stones = [];

	/**
	 * @param array<int,array<string,mixed>> $products WooCatalog::products(), each with "stone" and "stone_size" from its attributes.
	 */
	public function __construct( array $products = [] ) {
		foreach ( self::STONES as $code => $name ) {
			$this->learn( $code, $name );
		}
		foreach ( $products as $product ) {
			$stone = (string) ( $product['stone'] ?? '' );
			if ( '' !== $stone ) {
				$code = explode( '-', strtoupper( (string) $product['sku'] ) )[2] ?? '';
				$this->learn( preg_match( '/^[A-Z]{2,5}$/D', $code ) ? $code : '', $stone );
			}
		}
	}

	private function learn( string $code, string $name ): void {
		$key = Text::fold( $name );
		if ( '' === $key ) {
			return;
		}
		$this->stones[ $key ] = $name;
		if ( '' !== $code ) {
			$this->codes[ $code ] = $key;
		}
	}

	public function stone_name( string $stone ): string {
		return $this->stones[ $stone ] ?? $stone;
	}

	/**
	 * The parts of one unit that is sold.
	 *
	 * @param string $sku        Its SKU, '' = none.
	 * @param string $name       Name of the product.
	 * @param string $option     Name of the variation, '' = none.
	 * @param string $stone      Main stone from the attributes, '' = not said.
	 * @param string $stone_size Size of the stone from the attributes ("6 li"), '' = not said.
	 * @return array<string,float> Part key => how many; [] when it cannot be told.
	 */
	public function read( string $sku, string $name, string $option = '', string $stone = '', string $stone_size = '' ): array {
		$codes = explode( '-', strtoupper( trim( $sku ) ) );
		$kind  = isset( self::KINDS[ $codes[1] ?? '' ] ) ? $codes[1] : self::kind_of( Text::fold( $name ) );
		$text  = Text::fold( $option );
		if ( '' === $kind && '' === trim( $sku ) ) {
			return self::plain_chain( Text::fold( $name ), $text );
		}
		if ( '' === $kind ) {
			return [ self::key( self::OTHER, self::model( $codes, '' === $text ? 0 : 1 ) ) => 1.0 ];
		}
		$group = self::KINDS[ $kind ][0];
		if ( '' === $text ) {
			$text = self::ending( (string) end( $codes ) );
		}
		if ( self::NECKLACE === $group ) {
			return isset( self::KINDS[ $codes[1] ?? '' ] ) ? [ self::key( $group, self::model( $codes, 0 ) ) => 1.0 ] : [];
		}
		if ( self::CHAIN === $group ) {
			return [ self::chain( $text, $text . ' ' . Text::fold( $sku ), '' ) => 1.0 ];
		}

		$combo = self::PENDANT === $group && ( 1 === preg_match( '/\b(combo|kem day|va day|full|tron bo)\b/', $text ) || false !== strpos( $option, '+' ) );
		if ( self::PENDANT === $group && ! $combo && 1 === preg_match( '/^day\b/', $text ) ) {
			return [ self::chain( $text, $text, self::WITH_PENDANT ) => 1.0 ];
		}
		$stone = $this->stone( $codes, $text, Text::fold( $name ), $stone );
		$size  = self::size( $text, $codes, $stone_size, Text::fold( $name ) );
		if ( '' === $stone || '' === $size ) {
			return [];
		}
		$one = self::EARRING === $group && 1 === preg_match( '/\b(1|mot) chiec\b|^chiec\b/', $text );
		$out = [ self::key( $group, $kind, $size, $stone ) => $one ? 0.5 : 1.0 ];
		if ( $combo ) {
			$out[ self::chain( $text, $text, self::WITH_PENDANT ) ] = 1.0;
		}
		return $out;
	}

	private static function key( string $group, string $design, string $size = '', string $stone = '' ): string {
		return $group . '|' . $design . '|' . $size . '|' . $stone;
	}

	/**
	 * @return array{0:string,1:string,2:string,3:string} Group, design, size, stone.
	 */
	public static function split( string $key ): array {
		return array_pad( explode( '|', $key, 4 ), 4, '' );
	}

	/**
	 * "OPL-NK-PRL-1" → "NK-PRL-1": each of these models has a cost of its own.
	 *
	 * @param string[] $codes Pieces of the SKU.
	 * @param int      $drop  Pieces at the end that name the variation.
	 */
	private static function model( array $codes, int $drop ): string {
		$model = array_slice( $codes, count( $codes ) > 2 ? 1 : 0 );
		return implode( '-', $drop && count( $model ) > 2 ? array_slice( $model, 0, -$drop ) : $model );
	}

	/** The design, when only a name says it. */
	private static function kind_of( string $name ): string {
		$petals = preg_match( '/\b([34]) canh\b|\bco (bon|4) la\b/', $name, $m ) ? ( '3' === $m[1] ? 3 : 4 ) : 0;
		if ( preg_match( '/\b(bong tai|khuyen tai|hoa tai)\b/', $name ) ) {
			return 4 === $petals ? 'E4' : 'E3';
		}
		if ( preg_match( '/\bmat day\b/', $name ) ) {
			return 3 === $petals ? 'PF' : ( 4 === $petals ? 'PC' : 'PP' );
		}
		return preg_match( '/\bnhan\b/', $name ) ? 'RG' : '';
	}

	/**
	 * A plain chain sold without a SKU, by its names alone: "Dây mắc xích,42cm". A chain with a stone or a pearl on it is not
	 * one, even when its name tells the kind of chain.
	 *
	 * @param string $name   Name of the product, folded.
	 * @param string $option Name of the variation, folded.
	 * @return array<string,float> Part key => 1; nothing when it cannot be told.
	 */
	private static function plain_chain( string $name, string $option ): array {
		if ( preg_match( '/\b(dinh|gan|mat|da|ngoc trai|moissanite|kim cuong|canh hoa|co bon la|charm)\b/', $name . ' ' . $option ) || false === strpos( $name . ' ' . $option, 'day' ) ) {
			return [];
		}
		foreach ( [ $option, $name ] as $text ) {
			$styles = array_filter(
				self::CHAIN_STYLES,
				static function ( string $style ) use ( $text ): bool {
					return false !== strpos( $text, $style );
				}
			);
			if ( $styles ) {
				return 1 === count( $styles ) ? [ self::chain( $text, $option, '' ) => 1.0 ] : [];
			}
		}
		return [];
	}

	/** What the website's SKU endings stand for, as the option would be called. */
	private static function ending( string $code ): string {
		if ( preg_match( '/^(DOI|CHIEC)(\d+)$/D', $code, $m ) ) {
			return ( 'DOI' === $m[1] ? '1 doi ' : '1 chiec ' ) . $m[2] . ' li';
		}
		if ( preg_match( '/^C(\d*)$/D', $code, $m ) ) {
			return 'combo day ' . ( '' === $m[1] ? '45' : $m[1] ) . 'cm';
		}
		return [
			'M' => 'mat day',
			'D' => 'day',
		][ $code ] ?? '';
	}

	/**
	 * @param string $text   Option, folded.
	 * @param string $search Where the length is looked for.
	 * @param string $style  '' = read it from the text.
	 */
	private static function chain( string $text, string $search, string $style ): string {
		if ( '' === $style ) {
			foreach ( self::CHAIN_STYLES as $known ) {
				$style = false !== strpos( $text, $known ) ? $known : $style;
			}
		}
		$length = preg_match( '/\b(\d{2}) ?cm\b/', $search, $m ) ? $m[1] : '';
		return self::key( self::CHAIN, $style, $length );
	}

	/**
	 * @param string[] $codes Pieces of the SKU.
	 * @param string   $fact  Stone from the attributes.
	 */
	private function stone( array $codes, string $option, string $name, string $fact ): string {
		$said = $this->stones_in( $option );
		if ( 1 === count( $said ) ) {
			return $said[0]; // Một bài Shopee bán nhiều loại đá: phân loại nói đúng loại nào.
		}
		if ( '' !== $fact ) {
			return Text::fold( $fact );
		}
		if ( isset( $this->codes[ $codes[2] ?? '' ] ) ) {
			return $this->codes[ $codes[2] ];
		}
		$said = $this->stones_in( $name );
		return 1 === count( $said ) ? $said[0] : '';
	}

	/**
	 * @return string[] Stones named in a text.
	 */
	private function stones_in( string $text ): array {
		$out = [];
		foreach ( array_keys( $this->stones ) as $stone ) {
			$words = explode( ' ', $stone );
			$short = count( $words ) > 2 ? implode( ' ', array_slice( $words, 0, 2 ) ) : $stone; // "Ngọc trai biển" cũng được gọi là "ngọc trai".
			if ( 1 === preg_match( '/\b' . preg_quote( $short, '/' ) . '\b/', $text ) ) {
				$out[] = $stone;
			}
		}
		return $out;
	}

	/**
	 * @param string[] $codes Pieces of the SKU.
	 * @param string   $fact  Size from the attributes.
	 */
	private static function size( string $option, array $codes, string $fact, string $name ): string {
		foreach ( [ $option, Text::fold( $fact ) ] as $text ) {
			if ( preg_match( '/\b(\d{1,2}) ?(?:li|ly|mm)\b/', $text, $m ) ) {
				return $m[1];
			}
		}
		if ( preg_match( '/^\d{1,2}$/D', $codes[3] ?? '' ) ) {
			return $codes[3];
		}
		return preg_match( '/\b(\d{1,2}) ?(?:li|ly|mm)\b/', $name, $m ) ? $m[1] : '';
	}

	/** Place of a design in its frame, as a letter: simple designs first, chains sold with a pendant before the others. */
	public static function rank( string $key ): string {
		[ $group, $design ] = self::split( $key );
		$order              = array_map( 'strval', array_keys( self::CHAIN === $group ? self::CHAINS : self::KINDS ) );
		$at                 = array_search( $design, $order, true );
		return chr( ord( 'a' ) + ( false === $at ? count( $order ) : (int) $at ) );
	}

	/** Name of the row a part stands in. */
	public static function row_name( string $key ): string {
		[ $group, $design, $size ] = self::split( $key );
		if ( self::CHAIN === $group ) {
			return ( self::CHAINS[ $design ] ?? $design ) . ( '' !== $size ? ' ' . $size . 'cm' : ', không ghi độ dài' );
		}
		return in_array( $group, self::BY_STONE, true ) ? ( self::KINDS[ $design ][1] ?? $design ) . ' ' . $size . ' li' : $design;
	}

	/** Full name of a part, for the explanation of a cost. */
	public function name( string $key ): string {
		[ $group, , , $stone ] = self::split( $key );
		$row                   = self::row_name( $key );
		$lead                  = [
			self::EARRING => 'Bông tai ',
			self::PENDANT => 'Mặt ',
		][ $group ] ?? '';
		return $lead . ( '' !== $lead ? mb_strtolower( $row ) : $row ) . ( '' !== $stone ? ' ' . $this->stone_name( $stone ) : '' );
	}
}
