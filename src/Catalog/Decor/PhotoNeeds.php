<?php
/**
 * Which photos a product still needs for a whole set, what to call the files, and where a file with such a name goes.
 *
 * The name says it all: "OPL-RG-GAR-7_deo-that.jpg" is the photo of someone wearing OPL-RG-GAR-7. A name that fits no
 * product, or two, is never guessed. Added photos wait beside the product: its page changes only with the next change of
 * its pictures.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\PictureLook;
use Opalina\ShopeeSync\Catalog\PictureMatch;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class PhotoNeeds {

	/** Ảnh thêm cho bộ ảnh của sản phẩm, chưa nằm trong thư viện ảnh trên trang bán. */
	const META = '_opl_shopee_more';

	/** Cạnh ngắn của ảnh phải có chừng này px: nhỏ hơn thì lên Shopee bị mờ. */
	const LEAST = 1000;

	/** Máy chủ phải mở được ảnh để xem. */
	const MAX_UPLOAD = 31457280;

	const WHITE = 'nen-trang';
	const WORN  = 'deo-that';
	const CLOSE = 'can-canh';
	const SIDE2 = 'goc-2';
	const SIDE3 = 'goc-3';
	const SET   = 'phoi-bo';
	const BOX   = 'trong-hop';
	const CERT  = 'kiem-dinh';

	/** Chỗ trong bộ ảnh, viết trong tên tệp => tên gọi, chụp thế nào, ảnh cho thấy gì (PhotoRole). */
	const PLACES = [
		self::WHITE => [ 'Ảnh đại diện nền trắng', 'Món hàng chính diện, thấy trọn, nền trắng trơn hoặc PNG đã tách nền', PhotoRole::ITEM ],
		self::WORN  => [ 'Đeo thật', 'Người thật đang đeo, món hàng rõ nét ở giữa', PhotoRole::WORN ],
		self::CLOSE => [ 'Cận cảnh', 'Máy đặt sát viên đá hoặc chi tiết đẹp nhất, chiếm gần nửa ảnh', PhotoRole::ITEM ],
		self::SIDE2 => [ 'Góc nhìn thứ hai', 'Cùng món hàng, chụp nghiêng hoặc từ bên cạnh', PhotoRole::ITEM ],
		self::SIDE3 => [ 'Góc nhìn thứ ba', 'Mặt sau, khóa cài, hoặc nhìn từ trên xuống', PhotoRole::ITEM ],
		self::SET   => [ 'Phối cùng bộ', 'Món hàng bên cạnh trang sức Opalina khác hợp màu', PhotoRole::SET ],
		self::BOX   => [ 'Trong hộp', 'Món hàng nằm trong hộp Opalina đang mở', PhotoRole::BOX ],
		self::CERT  => [ 'Giấy kiểm định', 'Thẻ hoặc giấy kiểm định của đúng món này', PhotoRole::CERT ],
	];

	/** Có thì tốt, chỉ nhắc khi bộ ảnh chưa đủ. */
	const EXTRA = [ self::SET, self::BOX, self::CERT ];

	/** Một ảnh của chỗ này có thể thuộc nhiều sản phẩm. */
	const SHARED = [ PhotoRole::SET, PhotoRole::BOX, PhotoRole::CERT ];

	/**
	 * Photos that were added for the pictures of a product.
	 *
	 * @return int[]
	 */
	public static function added( int $product_id ): array {
		$saved = get_post_meta( $product_id, self::META, true );
		// Nhân bản sản phẩm thì WooCommerce chép cả dòng này: ảnh của món cũ không được theo sang món mới.
		return is_array( $saved ) && ( $saved['of'] ?? 0 ) === $product_id ? array_values( array_filter( array_map( 'intval', (array) ( $saved['photos'] ?? [] ) ) ) ) : [];
	}

	/**
	 * Places to take a photo for, the most useful first.
	 *
	 * @param array<string,string> $lacks NineSet::missing().
	 * @param bool                 $white The cover stands on white.
	 * @param int                  $sides Photos of the product alone.
	 * @param bool                 $cert  This line comes with a certificate.
	 * @param int                  $have  Pictures the set has already.
	 * @return string[] Of PLACES.
	 */
	public static function places( array $lacks, bool $white, int $sides, bool $cert, int $have ): array {
		$out = array_keys(
			array_filter(
				[
					self::WORN  => isset( $lacks[ PhotoRole::WORN ] ),
					self::CLOSE => isset( $lacks[ Frames::CLOSE ] ),
					self::WHITE => ! $white,
					self::SIDE2 => $sides < 2,
					self::SIDE3 => $sides < 3,
				]
			)
		);
		foreach ( $cert ? self::EXTRA : array_diff( self::EXTRA, [ self::CERT ] ) as $place ) {
			if ( $have + count( $out ) < NineSet::WHOLE ) {
				$out[] = $place;
			}
		}
		return $out;
	}

	/**
	 * What one product has and needs.
	 *
	 * @param array<string,mixed> $row One of DecorRows::every().
	 * @return array{have:int,full:int,places:string[],facts:string[]} have = pictures from its own material, full = with more
	 *         views of the same photos, facts = data the product lacks.
	 */
	public static function of( DecorRows $decor, array $row, string $style ): array {
		if ( $decor->frames->nine( $style ) && ReadySet::of( $row, 'woo' ) ) {
			return [
				'have'   => NineSet::WHOLE,
				'full'   => NineSet::WHOLE,
				'places' => [],
				'facts'  => [],
			]; // Bộ ảnh đã duyệt là đủ, không cần chụp thêm.
		}
		$bare  = $decor->own( $row, $style, false );
		$lead  = $decor->lead( $style, $row['use'] );
		$roles = $decor->roles( $lead );
		$lacks = NineSet::missing( array_column( $bare, 'kind' ), $roles, $row['products'][0]['name'] );
		$sides = count( array_intersect( $roles, [ PhotoRole::ITEM, PhotoRole::OTHER ] ) );
		$have  = min( NineSet::WHOLE, count( $bare ) );
		return [
			'have'   => $have,
			'full'   => min( NineSet::WHOLE, count( $decor->own( $row, $style, true ) ) ),
			'places' => self::places( $lacks, $lead && $decor->whole( $style, $lead[0] ), $sides, 'moi' === $row['line'] && ! in_array( PhotoRole::CERT, $roles, true ), $have ),
			'facts'  => array_values( array_intersect_key( $lacks, array_flip( [ Frames::SPEC, Frames::SIZE, Frames::CHAIN ] ) ) ),
		];
	}

	/* ---------- Tên tệp ---------- */

	/**
	 * Codes that stand for a product in the name of a file.
	 *
	 * @param array<int,array{0:int,1:string}> $skus Product and one of its SKUs, its own or that of a variation.
	 * @return array<string,int> Code in capitals => product, 0 = several products have it.
	 */
	public static function codes( array $skus ): array {
		$out = [];
		foreach ( $skus as [ $product, $sku ] ) {
			$code = self::code( $sku );
			if ( '' !== $code ) {
				$out[ $code ] = $product === ( $out[ $code ] ?? $product ) ? $product : 0;
			}
		}
		return $out;
	}

	/**
	 * Every SKU of the website that is not in the bin.
	 *
	 * @return array<string,int> codes().
	 */
	public static function all_codes(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT p.ID, p.post_parent, p.post_type, m.meta_value AS sku FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_sku' WHERE p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft') AND m.meta_value <> ''", ARRAY_A );
		return self::codes(
			array_map(
				static function ( array $row ): array {
					return [ (int) ( 'product' === $row['post_type'] ? $row['ID'] : $row['post_parent'] ), (string) $row['sku'] ];
				},
				(array) $rows
			)
		);
	}

	/** A SKU as it can stand in the name of a file, '' = it cannot. */
	private static function code( string $sku ): string {
		$sku = strtoupper( trim( $sku ) );
		return preg_match( '/^[A-Z0-9](?:[A-Z0-9._-]*[A-Z0-9])?$/D', $sku ) && ! preg_match( '/^W\d+$/D', $sku ) ? $sku : '';
	}

	/**
	 * What to call the file.
	 *
	 * @param array<string,int> $codes codes().
	 */
	public static function file( int $product, string $sku, string $place, array $codes ): string {
		$code = self::code( $sku );
		return ( '' !== $code && ( $codes[ $code ] ?? 0 ) === $product ? $code : 'W' . $product ) . '_' . $place . '.jpg';
	}

	/**
	 * Where a file goes, by its name.
	 *
	 * @param array<string,int> $codes    codes().
	 * @param int[]             $products Products that can get a photo.
	 * @return array{product:int,place:string,why:string} 0 and '' = to be chosen by hand; why = what is not clear.
	 */
	public static function find( string $name, array $codes, array $products ): array {
		$name  = (string) preg_replace( '/\.[A-Za-z0-9]{2,5}$/D', '', wp_basename( str_replace( '\\', '/', trim( $name ) ) ) );
		$name  = (string) preg_replace( '/(?:\s*\(\d+\)|\s*-\s*(?:copy|bản sao)|-scaled)+$/iuD', '', $name ); // Máy tính tự thêm khi tải trùng tên.
		$split = strrpos( $name, '_' );
		$code  = strtoupper( trim( false === $split ? $name : substr( $name, 0, $split ) ) );
		$place = false === $split ? '' : strtolower( trim( substr( $name, $split + 1 ) ) );
		if ( preg_match( '/^goc(?:-\d)?$/D', $place ) ) {
			$place = in_array( $place, [ 'goc', self::SIDE2 ], true ) ? self::SIDE2 : self::SIDE3;
		} elseif ( ! isset( self::PLACES[ $place ] ) ) {
			$place = (string) preg_replace( '/-\d+$/D', '', $place ); // deo-that-2: thêm một ảnh cho cùng một chỗ.
			$place = isset( self::PLACES[ $place ] ) ? $place : '';
		}
		$product = preg_match( '/^W(\d+)$/D', $code, $found ) ? (int) $found[1] : ( $codes[ $code ] ?? -1 );
		$why     = '';
		if ( 0 === $product ) {
			$why = 'SKU ' . $code . ' đang dùng cho nhiều sản phẩm.';
		} elseif ( ! in_array( $product, $products, true ) ) {
			$why = 'Không có sản phẩm nào mang mã ' . ( '' !== $code ? $code : 'này' ) . '.';
		} elseif ( '' === $place ) {
			$why = 'Tên tệp chưa ghi ảnh này để làm gì.';
		}
		return [
			'product' => in_array( $product, $products, true ) ? $product : 0,
			'place'   => $place,
			'why'     => $why,
		];
	}

	/* ---------- Nhận ảnh ---------- */

	/**
	 * Is this a photo for this place, and not one of another product?
	 *
	 * @param array<int,array<string,mixed>> $rows    DecorRows::every().
	 * @param string                         $bytes   The file.
	 * @param string                         $print   Picture::print_of() of it.
	 * @param bool                           $sure    Somebody chose the product by hand: only the very same file is refused then.
	 * @throws SyncException When it cannot be used.
	 */
	public static function check( DecorRows $decor, array $rows, int $product, string $place, string $bytes, string $print, bool $sure ): void {
		$info = Picture::info( $bytes );
		if ( ! $info ) {
			throw new SyncException( 'Tệp không phải ảnh JPG, PNG hay WebP.' );
		}
		if ( min( $info[0], $info[1] ) < self::LEAST ) {
			throw new SyncException( 'Ảnh chỉ ' . $info[0] . '×' . $info[1] . ' px, cạnh ngắn cần từ ' . self::LEAST . ' px để lên Shopee còn nét.' );
		}
		$owners = [];
		foreach ( $rows as $row ) {
			foreach ( $row['products'] as $one ) {
				foreach ( DecorRows::originals( $one ) as $photo ) {
					$owners[ $photo ][ $one['id'] ] = $one['name'];
				}
			}
		}
		$shared = in_array( self::PLACES[ $place ][2], self::SHARED, true );
		$same   = $decor->is_there( $print );
		if ( $same ) {
			self::refuse( $same, $owners[ $same ] ?? [], $product, $shared, true );
		}
		$look = PictureLook::of( $bytes );
		foreach ( $look ? $decor->looks( array_keys( $owners ) ) : [] as $photo => $known ) {
			$mine = isset( $owners[ $photo ][ $product ] );
			if ( ! $mine && ( $shared || $sure ) ) {
				continue;
			}
			$found = PictureMatch::compare( $look, $known );
			if ( $found && $found['score'] >= PictureMatch::SURE && ( ! $mine || ! $found['frame'] ) ) { // Ảnh cắt lại từ ảnh khác của chính món này thì được.
				self::refuse( $photo, $owners[ $photo ], $product, $shared, false );
			}
		}
	}

	/**
	 * @param array<int,string> $owners Products that show the photo => name.
	 * @throws SyncException When the photo belongs to another product, or the product has it.
	 */
	private static function refuse( int $photo, array $owners, int $product, bool $shared, bool $exact ): void {
		if ( isset( $owners[ $product ] ) ) {
			throw new SyncException( 'Sản phẩm đã có ảnh này (ảnh #' . $photo . ').' );
		}
		if ( $owners && ! $shared ) {
			throw new SyncException( ( $exact ? 'Đây là' : 'Ảnh trông giống hệt' ) . ' ảnh #' . $photo . ' của sản phẩm khác: ' . implode( ', ', $owners ) . '. Kiểm tra lại tên tệp.' );
		}
	}

	/**
	 * Forget a photo that was added; the file stays in the media library.
	 *
	 * @return bool false = it was not there.
	 */
	public static function drop( int $product, int $photo ): bool {
		$photos = self::added( $product );
		if ( ! in_array( $photo, $photos, true ) ) {
			return false;
		}
		self::keep( $product, array_diff( $photos, [ $photo ] ) );
		return true;
	}

	/** @param int[] $photos Photos. */
	private static function keep( int $product, array $photos ): void {
		if ( ! $photos ) {
			delete_post_meta( $product, self::META );
			return;
		}
		update_post_meta(
			$product,
			self::META,
			[
				'of'     => $product,
				'photos' => array_values( array_unique( $photos ) ),
			]
		);
	}

	/**
	 * Remember a photo of the media library for the pictures of this product.
	 */
	public static function add( int $product, int $photo, string $place ): void {
		self::keep( $product, array_merge( self::added( $product ), [ $photo ] ) );
		PhotoRole::set( $photo, self::PLACES[ $place ][2] );
		DecorConfig::join( $product, $photo, self::CLOSE === $place );
	}
}
