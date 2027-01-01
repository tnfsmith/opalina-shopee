<?php
/**
 * What the owner set for decorated pictures: the promises, the words on the banners, own frames, and per product the
 * photos, their centre, the promises, the short name and the part of a photo that is shown from nearby.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class DecorConfig {

	const OPTION = 'opl_shopee_decor';

	/** Lựa chọn riêng của một sản phẩm website. */
	const META = '_opl_shopee_decor';

	const LINES = [
		'moi'   => [ 'Moissanite', [ [ 'gem', 'Bạc S925', 'cao cấp' ], [ 'cert', 'Moissanite', 'kiểm định GRA' ], [ 'shield', 'Bảo hành', '12 tháng' ] ] ],
		'da'    => [ 'Đá quý thiên nhiên', [ [ 'gem', 'Đá quý', 'thiên nhiên' ], [ 'cert', 'Kiểm định', 'theo yêu cầu' ], [ 'shield', 'Bảo hành', '12 tháng' ] ] ],
		'ngoc'  => [ 'Ngọc trai nước mặn', [ [ 'pearl', 'Ngọc trai', 'nước mặn' ], [ 'gem', 'Bạc S925', 'cao cấp' ], [ 'shield', 'Bảo hành', '12 tháng' ] ] ],
		'chung' => [ 'Trang sức bạc khác', [ [ 'gem', 'Bạc S925', 'cao cấp' ], [ 'shine', 'Làm sạch', 'trọn đời' ], [ 'shield', 'Bảo hành', '12 tháng' ] ] ],
		'pha'   => [ 'Bài bán cả Moissanite và đá quý', [ [ 'gem', 'Bạc S925', 'cao cấp' ], [ 'cert', 'Kiểm định', 'theo từng loại đá' ], [ 'shield', 'Bảo hành', '12 tháng' ] ] ],
	];

	/** Bài Shopee bán cả Moissanite lẫn đá quý. Chỉ plugin tự chọn dòng này, không chọn được cho một sản phẩm. */
	const MIXED = 'pha';

	/** Lời đặt sẵn cũ của đá quý. Từ 0.41.0 GRA chỉ dành cho Moissanite; ai từng bấm Lưu mà không sửa lời này thì cũng đổi theo. */
	const OLD_CERT = [ 'cert', 'Kiểm định GRA', 'theo yêu cầu' ];

	/** Chữ dài hơn mức này thì không vừa khung. */
	const MAX_WORDS  = 22;
	const MAX_BANNER = 48;

	/** Bốn lời đầu của ảnh bìa được phép để trống, các lời sau là nhãn của từng món. */
	const TITLES   = 4;
	const MAX_NAME = 70;

	/** Ảnh cận cảnh: không làm tấm này. */
	const NO_CLOSE = -1;

	/** @var array<string,mixed> */
	private $saved;

	public function __construct() {
		$saved       = get_option( self::OPTION, [] );
		$this->saved = is_array( $saved ) ? $saved : [];
	}

	private static function clean( string $text, int $max ): string {
		return mb_substr( trim( sanitize_text_field( $text ) ), 0, $max );
	}

	/**
	 * @return array<string,array<int,array{0:string,1:string,2:string}>> Line => icon and two parts, three times.
	 */
	public function lines(): array {
		$out = [];
		foreach ( self::LINES as $id => [ , $pairs ] ) {
			$out[ $id ] = (array) ( $this->saved['lines'][ $id ] ?? $pairs );
			foreach ( 'da' === $id ? array_keys( $out[ $id ], self::OLD_CERT, true ) : [] as $i ) {
				$out[ $id ][ $i ] = $pairs[1];
			}
		}
		return $out;
	}

	/**
	 * @param mixed $raw Form: line => [ [ icon, first, second ], … ].
	 */
	public function save_lines( $raw ): void {
		$lines = [];
		foreach ( self::LINES as $id => [ , $pairs ] ) {
			foreach ( $pairs as $i => $pair ) {
				$given = is_array( $raw[ $id ][ $i ] ?? null ) ? array_values( array_filter( $raw[ $id ][ $i ], 'is_scalar' ) ) : $pair;
				$words = [ self::clean( (string) ( $given[1] ?? '' ), self::MAX_WORDS ), self::clean( (string) ( $given[2] ?? '' ), self::MAX_WORDS ) ];

				$lines[ $id ][ $i ] = '' === $words[0] ? $pair : [ isset( Frames::ICONS[ $given[0] ?? '' ] ) ? (string) $given[0] : $pair[0], $words[0], $words[1] ];
			}
		}
		$this->put( 'lines', $lines );
	}

	/**
	 * @param array<string,mixed> $style Frames::styles() entry.
	 * @return string[] Two lines, a small one, and what a ready-made cover has besides: DecorPlan::BANNER.
	 */
	public function banner( string $id, array $style ): array {
		return self::labels( (array) ( $this->saved['banner'][ $id ] ?? $style['banner'] ), $style['banner'] );
	}

	/**
	 * The words with every name of a piece filled in: those stand in a drawn border, which must not stay empty.
	 *
	 * @param string[] $words Words of the owner.
	 * @param string[] $ready Words of the cover.
	 * @return string[]
	 */
	public static function labels( array $words, array $ready ): array {
		foreach ( array_slice( $ready, self::TITLES, null, true ) as $i => $text ) {
			$words[ $i ] = '' !== ( $words[ $i ] ?? '' ) ? $words[ $i ] : $text;
		}
		$words += $words ? array_fill( 0, max( array_keys( $words ) ), '' ) : [];
		ksort( $words );
		return $words;
	}

	/** @param mixed $raw Form: the texts in the order of DecorPlan::BANNER. */
	public function save_banner( string $id, $raw ): void {
		$raw    = is_array( $raw ) ? array_values( $raw ) : [];
		$banner = (array) ( $this->saved['banner'] ?? [] );
		$words  = [];
		$count  = max( 3, min( count( $raw ), count( DecorPlan::BANNER ) ) );
		for ( $i = 0; $i < $count; $i++ ) {
			$words[] = self::clean( (string) ( $raw[ $i ] ?? '' ), self::MAX_BANNER );
		}
		if ( implode( '', array_slice( $words, 0, 3 ) ) ) {
			$banner[ $id ] = $words;
		} else {
			unset( $banner[ $id ] ); // Để trống ba ô đầu là lấy lại lời có sẵn.
		}
		$this->put( 'banner', $banner );
	}

	/**
	 * @return array<string,array{name:string,when:string,file:int,slot:array<string,int>}> Frames the owner uploaded.
	 */
	public function own(): array {
		return array_filter(
			(array) ( $this->saved['own'] ?? [] ),
			static function ( $frame ): bool {
				return is_array( $frame ) && is_readable( (string) get_attached_file( (int) ( $frame['file'] ?? 0 ) ) );
			}
		);
	}

	/**
	 * @param array{x:int,y:int,w:int,h:int} $slot Composer::window().
	 */
	public function add_own( string $name, string $when, int $file, array $slot ): string {
		$id  = 'own' . $file;
		$own = (array) ( $this->saved['own'] ?? [] );

		$own[ $id ] = [
			'name' => self::clean( $name, 40 ),
			'when' => self::clean( $when, 80 ),
			'file' => $file,
			'slot' => $slot,
		];
		$this->put( 'own', $own );
		return $id;
	}

	/** The file stays in the media library; pictures already made with it stay too. */
	public function remove_own( string $id ): bool {
		$own   = (array) ( $this->saved['own'] ?? [] );
		$there = isset( $own[ $id ] );
		unset( $own[ $id ] );
		$this->put( 'own', $own );
		return $there;
	}

	/**
	 * The style each side should have, so that StyleWatch can tell what does not.
	 *
	 * @param Frames|null $frames To leave out styles that are gone.
	 * @return array{shopee:string,woo:string} '' = nobody chose one.
	 */
	public function goals( ?Frames $frames = null ): array {
		$out = [];
		foreach ( array_keys( StyleWatch::SIDES ) as $side ) {
			$style        = $this->saved['goals'][ $side ] ?? '';
			$out[ $side ] = is_string( $style ) && ( ! $frames || isset( $frames->styles()[ $style ] ) ) ? $style : '';
		}
		return $out;
	}

	/** @param array<string,string> $goals Side => style. */
	public function save_goals( array $goals ): void {
		$this->put( 'goals', array_filter( array_intersect_key( $goals, StyleWatch::SIDES ) ) );
	}

	/** Are only pictures taken that meet the standard? Yes, until the owner says otherwise. */
	public function strict(): bool {
		return (bool) ( $this->saved['strict'] ?? true );
	}

	public function save_strict( bool $on ): void {
		$this->put( 'strict', $on );
	}

	/** @param mixed $value Value. */
	private function put( string $key, $value ): void {
		$this->saved[ $key ] = $value;
		update_option( self::OPTION, $this->saved, false );
	}

	/**
	 * What was chosen for one product.
	 *
	 * @return array{photos:int[],off:int[],known:int[],focus:array<int,array{0:float,1:float,2:float}>,line:string,name:string,close:array{photo:int,at:array{0:float,1:float,2:float}}}
	 *         photos [] = all in the order of the website; off = photos no picture may be made of, on either side; known =
	 *         photos that were off at some time: the website may show no picture of them, so nothing else tells they belong here; line '' = chosen by the name; close photo 0 = chosen by what is
	 *         known of the photos, NO_CLOSE = no such picture.
	 */
	public static function product( int $product_id ): array {
		$saved = get_post_meta( $product_id, self::META, true );
		$saved = is_array( $saved ) ? $saved : [];
		$focus = [];
		foreach ( (array) ( $saved['focus'] ?? [] ) as $id => $value ) {
			$focus[ (int) $id ] = DecorPlan::focus( $value );
		}
		$line = (string) ( $saved['line'] ?? '' );
		$mine = ( $saved['of'] ?? 0 ) === $product_id ? $saved : []; // Nhân bản sản phẩm thì WooCommerce chép cả dòng này.
		return [
			'photos' => array_map( 'intval', (array) ( $saved['photos'] ?? [] ) ),
			'off'    => array_map( 'intval', (array) ( $mine['off'] ?? [] ) ),
			'known'  => array_map( 'intval', (array) ( $mine['known'] ?? [] ) ),
			'focus'  => $focus,
			'line'   => self::usable( $line ),
			'name'   => (string) ( $saved['name'] ?? '' ),
			'close'  => self::close( $saved['close'] ?? [] ),
		];
	}

	/** Promises one product can have; '' = by its name. */
	private static function usable( string $line ): string {
		return ( isset( self::LINES[ $line ] ) && self::MIXED !== $line ) || DecorPlan::NO_LINE === $line ? $line : '';
	}

	/**
	 * @param mixed $value Raw: photo, at.
	 * @return array{photo:int,at:array{0:float,1:float,2:float}}
	 */
	private static function close( $value ): array {
		$value = is_array( $value ) ? $value : [];
		return [
			'photo' => max( self::NO_CLOSE, (int) ( is_scalar( $value['photo'] ?? 0 ) ? $value['photo'] ?? 0 : 0 ) ),
			'at'    => DecorPlan::focus( $value['at'] ?? [] ),
		];
	}

	/**
	 * A photo was added to a product: use it, also when the owner chose the photos one by one before.
	 *
	 * @param bool $close It is the picture from nearby, as it was taken.
	 */
	public static function join( int $product_id, int $photo, bool $close ): void {
		$saved = self::product( $product_id );
		if ( $saved['photos'] ) {
			$saved['photos'] = array_values( array_unique( array_merge( $saved['photos'], [ $photo ] ) ) );
		}
		$saved['off'] = array_values( array_diff( $saved['off'], [ $photo ] ) );
		$saved['of']  = $product_id;
		if ( $close ) {
			$saved['close'] = [
				'photo' => $photo,
				'at'    => DecorPlan::FOCUS,
			];
		}
		if ( ! $saved['close']['photo'] ) {
			unset( $saved['close'] );
		}
		update_post_meta( $product_id, self::META, $saved );
	}

	/**
	 * @param int[] $photos  Ticked photos in order.
	 * @param mixed $focus   Form: photo => three numbers.
	 * @param int[] $allowed Photos this product can use.
	 * @param mixed $close   Form: photo and at (three numbers), null = the form did not ask.
	 * @param bool  $both    The photos that are not ticked are not for the website either. Not so when the listing sells other
	 *                       products too: there the ticks say what goes on Shopee.
	 */
	public static function save_product( int $product_id, array $photos, $focus, string $line, string $name, array $allowed, $close = null, bool $both = true ): void {
		$keep = [];
		foreach ( is_array( $focus ) ? $focus : [] as $id => $value ) {
			$value = DecorPlan::focus( $value );
			if ( in_array( (int) $id, $allowed, true ) && DecorPlan::FOCUS !== $value ) {
				$keep[ (int) $id ] = $value;
			}
		}
		$photos = array_values( array_intersect( array_map( 'intval', $photos ), $allowed ) );
		$before = self::product( $product_id );
		$close  = null === $close ? $before['close'] : self::close( $close );
		$off    = array_values( array_diff( $both ? $allowed : $before['off'], $photos ) );
		$close  = $close['photo'] <= 0 || in_array( $close['photo'], $allowed, true ) ? $close : self::close( [] );
		update_post_meta(
			$product_id,
			self::META,
			[
				'photos' => $photos === $allowed ? [] : $photos, // Đúng thứ tự website thì ảnh mới thêm sau này được dùng luôn.
				'off'    => $off,
				'known'  => array_values( array_unique( array_merge( $before['known'], $off ) ) ),
				'of'     => $product_id,
				'focus'  => $keep,
				'line'   => self::usable( $line ),
				'name'   => self::clean( $name, self::MAX_NAME ),
			] + ( $close['photo'] ? [ 'close' => $close ] : [] )
		);
	}
}
