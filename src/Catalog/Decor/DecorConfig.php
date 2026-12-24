<?php
/**
 * What the owner set for decorated pictures: the promises, the words on the banners, own frames, and per product the
 * photos, their centre, the promises and the short name.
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
		'da'    => [ 'Đá quý thiên nhiên', [ [ 'gem', 'Đá quý', 'thiên nhiên' ], [ 'cert', 'Kiểm định GRA', 'theo yêu cầu' ], [ 'shield', 'Bảo hành', '12 tháng' ] ] ],
		'ngoc'  => [ 'Ngọc trai nước mặn', [ [ 'pearl', 'Ngọc trai', 'nước mặn' ], [ 'gem', 'Bạc S925', 'cao cấp' ], [ 'shield', 'Bảo hành', '12 tháng' ] ] ],
		'chung' => [ 'Trang sức bạc khác', [ [ 'gem', 'Bạc S925', 'cao cấp' ], [ 'shine', 'Làm sạch', 'trọn đời' ], [ 'shield', 'Bảo hành', '12 tháng' ] ] ],
	];

	/** Chữ dài hơn mức này thì không vừa khung. */
	const MAX_WORDS  = 22;
	const MAX_BANNER = 48;
	const MAX_NAME   = 70;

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
	 * @return string[] Two lines and a small one.
	 */
	public function banner( string $id, array $style ): array {
		return (array) ( $this->saved['banner'][ $id ] ?? $style['banner'] );
	}

	/** @param mixed $raw Form: three texts. */
	public function save_banner( string $id, $raw ): void {
		$raw    = is_array( $raw ) ? array_values( $raw ) : [];
		$banner = (array) ( $this->saved['banner'] ?? [] );
		$words  = [];
		for ( $i = 0; $i < 3; $i++ ) {
			$words[] = self::clean( (string) ( $raw[ $i ] ?? '' ), self::MAX_BANNER );
		}
		if ( implode( '', $words ) ) {
			$banner[ $id ] = $words;
		} else {
			unset( $banner[ $id ] ); // Để trống cả ba ô là lấy lại lời có sẵn.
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

	/** @param mixed $value Value. */
	private function put( string $key, $value ): void {
		$this->saved[ $key ] = $value;
		update_option( self::OPTION, $this->saved, false );
	}

	/**
	 * What was chosen for one product.
	 *
	 * @return array{photos:int[],focus:array<int,array{0:float,1:float,2:float}>,line:string,name:string} photos [] = all in
	 *         the order of the website; line '' = chosen by the name.
	 */
	public static function product( int $product_id ): array {
		$saved = get_post_meta( $product_id, self::META, true );
		$saved = is_array( $saved ) ? $saved : [];
		$focus = [];
		foreach ( (array) ( $saved['focus'] ?? [] ) as $id => $value ) {
			$focus[ (int) $id ] = DecorPlan::focus( $value );
		}
		$line = (string) ( $saved['line'] ?? '' );
		return [
			'photos' => array_map( 'intval', (array) ( $saved['photos'] ?? [] ) ),
			'focus'  => $focus,
			'line'   => isset( self::LINES[ $line ] ) || DecorPlan::NO_LINE === $line ? $line : '',
			'name'   => (string) ( $saved['name'] ?? '' ),
		];
	}

	/**
	 * @param int[] $photos  Ticked photos in order.
	 * @param mixed $focus   Form: photo => three numbers.
	 * @param int[] $allowed Photos this product can use.
	 */
	public static function save_product( int $product_id, array $photos, $focus, string $line, string $name, array $allowed ): void {
		$keep = [];
		foreach ( is_array( $focus ) ? $focus : [] as $id => $value ) {
			$value = DecorPlan::focus( $value );
			if ( in_array( (int) $id, $allowed, true ) && DecorPlan::FOCUS !== $value ) {
				$keep[ (int) $id ] = $value;
			}
		}
		$photos = array_values( array_intersect( array_map( 'intval', $photos ), $allowed ) );
		update_post_meta(
			$product_id,
			self::META,
			[
				'photos' => $photos === $allowed ? [] : $photos, // Đúng thứ tự website thì ảnh mới thêm sau này được dùng luôn.
				'focus'  => $keep,
				'line'   => isset( self::LINES[ $line ] ) || DecorPlan::NO_LINE === $line ? $line : '',
				'name'   => self::clean( $name, self::MAX_NAME ),
			]
		);
	}
}
