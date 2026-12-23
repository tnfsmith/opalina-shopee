<?php
/**
 * A picture the way Shopee wants product pictures: JPG or PNG, square (or 3:4), upright, no transparency, not too heavy.
 * The product is never cropped: a picture of another shape gets a border in its own background colour.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Picture {

	/** Shopee nhận tới 10 MB mỗi ảnh (tài liệu API); Kênh Người Bán chỉ cho 2 MB, nên giữ theo mức chặt hơn. */
	const MAX_BYTES = 2000000;

	const MAX_SIDE = 2000;

	/** Cạnh ngắn dưới mức này thì không gửi: ảnh vỡ, Shopee có thể từ chối. */
	const MIN_SIDE = 500;

	/** Từ mức này người mua mới phóng to được. */
	const GOOD_SIDE = 1024;

	const SQUARE = '1:1';
	const TALL   = '3:4';

	const RATIOS = [
		self::SQUARE => [ 1, 1 ],
		self::TALL   => [ 3, 4 ],
	];

	const TINY  = 'tiny';
	const SMALL = 'small';

	/** Lệch tỷ lệ tới mức này thì coi như đúng khuôn. */
	const NEARLY = 0.01;

	const QUALITY = [ 90, 84, 78, 70 ];

	/** GD giữ mỗi điểm ảnh 4 byte, cộng phần phụ. */
	const BYTES_PER_PIXEL = 5;

	/** Can this server work on pictures itself? */
	public static function available(): bool {
		return function_exists( 'imagecreatefromstring' ) && function_exists( 'imagejpeg' );
	}

	/**
	 * Size of the frame that holds the whole picture in the wanted shape.
	 *
	 * @return array{0:int,1:int,2:float} Width, height, and how much the picture is made smaller (1 = not at all).
	 */
	public static function frame( int $width, int $height, string $ratio = self::SQUARE ): array {
		[ $x, $y ] = self::RATIOS[ $ratio ] ?? self::RATIOS[ self::SQUARE ];
		$wide      = max( $width, (int) round( $height * $x / $y ) );
		$high      = max( $height, (int) round( $width * $y / $x ) );
		$scale     = min( 1.0, self::MAX_SIDE / max( 1, $wide, $high ) );
		return [ max( 1, (int) round( $wide * $scale ) ), max( 1, (int) round( $high * $scale ) ), $scale ];
	}

	/** '' = good, SMALL = may be sent but not sharp, TINY = must not be sent. */
	public static function grade( int $width, int $height, string $ratio = self::SQUARE ): string {
		if ( $width < 1 || $height < 1 ) {
			return '';
		}
		[ $wide, $high ] = self::frame( $width, $height, $ratio );
		$side            = min( $wide, $high );
		return $side < self::MIN_SIDE ? self::TINY : ( $side < self::GOOD_SIDE ? self::SMALL : '' );
	}

	/** Has the picture this shape already? */
	public static function has_shape( int $width, int $height, string $ratio = self::SQUARE ): bool {
		[ $x, $y ] = self::RATIOS[ $ratio ] ?? self::RATIOS[ self::SQUARE ];
		return $height > 0 && abs( $width * $y / ( $height * $x ) - 1 ) <= self::NEARLY;
	}

	/**
	 * A picture of the media library, ready to be sent.
	 *
	 * @return array{0:string,1:string,2:string} Bytes, mime type, file name.
	 * @throws SyncException When the file cannot be read or is too small.
	 */
	public static function for_shopee( int $attachment_id, string $ratio = self::SQUARE ): array {
		// Bản WordPress đã xoay đúng chiều và thu còn 2560 px, không phải tệp gốc từ máy ảnh.
		$path = (string) get_attached_file( $attachment_id );
		if ( '' === $path || ! is_readable( $path ) ) {
			$path = (string) wp_get_original_image_path( $attachment_id );
		}
		if ( '' === $path || ! is_readable( $path ) ) {
			throw new SyncException( 'Không đọc được ảnh #' . $attachment_id . ' trong thư viện.' );
		}
		wp_raise_memory_limit( 'image' );
		$name  = pathinfo( $path, PATHINFO_FILENAME );
		$bytes = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		try {
			[ $bytes, $mime ] = self::fit( $bytes, $ratio );
		} catch ( SyncException $e ) {
			throw new SyncException( 'Ảnh #' . $attachment_id . ' (' . basename( $path ) . '): ' . $e->getMessage(), false, $e );
		}
		if ( '' === $mime ) {
			$bytes = self::by_editor( $path, $attachment_id );
			$mime  = 'image/jpeg';
		}
		return [ $bytes, $mime, $name . ( 'image/png' === $mime ? '.png' : '.jpg' ) ];
	}

	/**
	 * Bring a picture into shape. One that is right already is returned untouched, so it loses no quality.
	 *
	 * @param string $bytes Any picture PHP can read.
	 * @return array{0:string,1:string} Bytes and mime type; mime type '' when this server cannot read the picture.
	 * @throws SyncException When the picture is too small or too big for the memory.
	 */
	public static function fit( string $bytes, string $ratio = self::SQUARE ): array {
		$info = self::info( $bytes );
		if ( ! $info ) {
			return [ $bytes, '' ];
		}
		$turn             = self::orientation( $bytes, (int) $info[2] );
		[ $width, $high ] = $turn >= 5 ? [ $info[1], $info[0] ] : $info;
		if ( self::TINY === self::grade( $width, $high, $ratio ) ) {
			throw new SyncException( 'chỉ có ' . $width . '×' . $high . ' px, Shopee cần ít nhất ' . self::MIN_SIDE . ' px. Hãy thay bằng ảnh lớn hơn.' );
		}
		$mime = (string) $info['mime'];
		if ( strlen( $bytes ) <= self::MAX_BYTES && $turn < 2 && max( $width, $high ) <= self::MAX_SIDE && self::has_shape( $width, $high, $ratio )
			&& ( ( 'image/jpeg' === $mime && 3 === (int) ( $info['channels'] ?? 3 ) ) || ( 'image/png' === $mime && ! self::may_be_transparent( $bytes ) ) ) ) {
			return [ $bytes, $mime ];
		}
		if ( ! self::available() ) {
			return [ $bytes, '' ];
		}
		[ $to_width, $to_height, $scale ] = self::frame( $width, $high, $ratio );
		self::need_memory( $width * $high + 2 * $to_width * $to_height );
		$picture = self::read( $bytes, $turn );
		if ( ! $picture ) {
			return [ $bytes, '' ];
		}
		$inner_width  = min( $to_width, max( 1, (int) round( $width * $scale ) ) );
		$inner_height = min( $to_height, max( 1, (int) round( $high * $scale ) ) );
		$canvas       = self::canvas( $to_width, $to_height, self::background( $picture, $inner_width < $to_width, $inner_height < $to_height ) );
		imagecopyresampled( $canvas, $picture, intdiv( $to_width - $inner_width, 2 ), intdiv( $to_height - $inner_height, 2 ), 0, 0, $inner_width, $inner_height, imagesx( $picture ), imagesy( $picture ) );
		unset( $picture );
		return [ self::jpeg( $canvas ), 'image/jpeg' ];
	}

	/**
	 * @return array<int|string,mixed>|null getimagesize(), null when it is not a picture PHP knows.
	 */
	public static function info( string $bytes ): ?array {
		$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- tệp hỏng thì trả false kèm cảnh báo.
		return is_array( $info ) ? $info : null;
	}

	/**
	 * Decode a picture: upright, on white where it is transparent.
	 *
	 * @param int $turn EXIF orientation, see orientation().
	 * @return resource|null A GdImage from PHP 8 on, like everywhere below.
	 */
	public static function read( string $bytes, int $turn = 1 ) {
		$picture = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- tệp hỏng thì trả false kèm cảnh báo.
		if ( ! $picture ) {
			return null;
		}
		$flat = self::canvas( imagesx( $picture ), imagesy( $picture ), [ 255, 255, 255 ] );
		imagecopy( $flat, $picture, 0, 0, 0, 0, imagesx( $picture ), imagesy( $picture ) );
		unset( $picture );
		if ( in_array( $turn, [ 2, 4, 5, 7 ], true ) ) {
			imageflip( $flat, in_array( $turn, [ 2, 5, 7 ], true ) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL );
		}
		$angle = [
			3 => 180,
			5 => 90,
			6 => 270,
			7 => 270,
			8 => 90,
		][ $turn ] ?? 0;
		$flat  = $angle ? imagerotate( $flat, $angle, 0 ) : $flat;
		return $flat ? $flat : null;
	}

	/**
	 * How the camera was held, from the EXIF data of a JPG: 1 = upright.
	 *
	 * @param int $type IMAGETYPE_*.
	 */
	public static function orientation( string $bytes, int $type ): int {
		if ( IMAGETYPE_JPEG !== $type ) {
			return 1;
		}
		// Đọc thẳng thẻ 0x0112 trong khối EXIF, vì phần mở rộng exif không có ở mọi máy chủ.
		$at = strpos( substr( $bytes, 0, 65536 ), "Exif\0\0" );
		if ( false === $at ) {
			return 1;
		}
		$tiff   = substr( $bytes, $at + 6, 65536 );
		$little = 0 === strpos( $tiff, 'II' );
		$word   = static function ( int $offset ) use ( $tiff, $little ): int {
			$part = substr( $tiff, $offset, 2 );
			return 2 === strlen( $part ) ? (int) unpack( $little ? 'v' : 'n', $part )[1] : 0;
		};
		$start  = substr( $tiff, 4, 4 );
		$start  = 4 === strlen( $start ) ? (int) unpack( $little ? 'V' : 'N', $start )[1] : 0;
		$count  = min( 64, $word( $start ) );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 0x0112 === $word( $start + 2 + 12 * $i ) ) {
				$turn = $word( $start + 2 + 12 * $i + 8 );
				return $turn >= 1 && $turn <= 8 ? $turn : 1;
			}
		}
		return 1;
	}

	private static function may_be_transparent( string $png ): bool {
		return in_array( ord( $png[25] ?? "\0" ), [ 4, 6 ], true ) || false !== strpos( substr( $png, 0, 8192 ), 'tRNS' );
	}

	/**
	 * @param int[] $colour Red, green, blue.
	 * @return resource
	 * @throws SyncException When there is no memory for it.
	 */
	public static function canvas( int $width, int $height, array $colour ) {
		$canvas = imagecreatetruecolor( max( 1, $width ), max( 1, $height ) );
		if ( ! $canvas ) {
			throw new SyncException( 'máy chủ không đủ bộ nhớ để xử lý ảnh.' );
		}
		imagefilledrectangle( $canvas, 0, 0, $width, $height, (int) imagecolorallocate( $canvas, $colour[0], $colour[1], $colour[2] ) );
		return $canvas;
	}

	/**
	 * Colour for the border: that of the edges it touches when they are even, else white.
	 *
	 * @param resource $picture Picture.
	 * @param bool              $sides   The border goes left and right.
	 * @param bool              $ends    The border goes above and below.
	 * @return int[] Red, green, blue.
	 */
	private static function background( $picture, bool $sides, bool $ends ): array {
		$width  = imagesx( $picture );
		$height = imagesy( $picture );
		$seen   = [];
		for ( $i = 0; $i < 64; $i++ ) {
			$x = (int) floor( $i * $width / 64 );
			$y = (int) floor( $i * $height / 64 );
			if ( $ends ) {
				$seen[] = imagecolorat( $picture, $x, 0 );
				$seen[] = imagecolorat( $picture, $x, $height - 1 );
			}
			if ( $sides ) {
				$seen[] = imagecolorat( $picture, 0, $y );
				$seen[] = imagecolorat( $picture, $width - 1, $y );
			}
		}
		if ( ! $seen ) {
			return [ 255, 255, 255 ];
		}
		$out = [];
		foreach ( [ 16, 8, 0 ] as $shift ) {
			$values = [];
			foreach ( $seen as $colour ) {
				$values[] = ( $colour >> $shift ) & 255;
			}
			$mean = array_sum( $values ) / count( $values );
			$away = 0.0;
			foreach ( $values as $value ) {
				$away += abs( $value - $mean );
			}
			if ( $away / count( $values ) > 10 ) {
				return [ 255, 255, 255 ];
			}
			$out[] = (int) round( $mean );
		}
		return $out;
	}

	/**
	 * @param resource $canvas Picture.
	 */
	private static function jpeg( $canvas ): string {
		while ( true ) {
			foreach ( self::QUALITY as $quality ) {
				ob_start();
				imagejpeg( $canvas, null, $quality );
				$bytes = (string) ob_get_clean();
				if ( strlen( $bytes ) <= self::MAX_BYTES ) {
					return $bytes;
				}
			}
			$width  = (int) round( imagesx( $canvas ) * 0.8 );
			$height = (int) round( imagesy( $canvas ) * 0.8 );
			if ( min( $width, $height ) < self::MIN_SIDE ) {
				return $bytes;
			}
			$less = self::canvas( $width, $height, [ 255, 255, 255 ] );
			imagecopyresampled( $less, $canvas, 0, 0, 0, 0, $width, $height, imagesx( $canvas ), imagesy( $canvas ) );
			$canvas = $less;
		}
	}

	/**
	 * @throws SyncException When the picture would exhaust the memory: that would kill the whole run.
	 */
	public static function need_memory( int $pixels ): void {
		$limit = (string) ini_get( 'memory_limit' );
		$bytes = (float) $limit * ( [
			'g' => 1073741824,
			'm' => 1048576,
			'k' => 1024,
		][ strtolower( substr( trim( $limit ), -1 ) ) ] ?? 1 );
		if ( $bytes > 0 && $pixels * self::BYTES_PER_PIXEL > $bytes - memory_get_usage( true ) - 8388608 ) {
			throw new SyncException( 'quá lớn so với bộ nhớ PHP của máy chủ (' . $limit . '). Hãy thu nhỏ ảnh còn khoảng 2.000 px.' );
		}
	}

	/**
	 * Without GD, or for a format GD does not know: WordPress makes a JPG, Shopee makes it square.
	 *
	 * @throws SyncException When the picture cannot be converted.
	 */
	private static function by_editor( string $path, int $attachment_id ): string {
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			throw new SyncException( 'Máy chủ không đổi được ảnh #' . $attachment_id . ' (' . basename( $path ) . ') sang JPG: ' . $editor->get_error_message() );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$bytes = '';
		foreach ( [ self::MAX_SIDE, 1600, self::GOOD_SIDE ] as $side ) {
			$size = $editor->get_size();
			if ( max( (int) ( $size['width'] ?? 0 ), (int) ( $size['height'] ?? 0 ) ) > $side ) {
				$editor->resize( $side, $side );
			}
			$editor->set_quality( 86 );
			$tmp   = wp_tempnam( 'opl-anh' );
			$saved = $editor->save( $tmp . '.jpg', 'image/jpeg' );
			wp_delete_file( $tmp );
			if ( is_wp_error( $saved ) ) {
				throw new SyncException( 'Không đổi được ảnh #' . $attachment_id . ' sang JPG: ' . $saved->get_error_message() );
			}
			$bytes = (string) file_get_contents( $saved['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			wp_delete_file( $saved['path'] );
			if ( strlen( $bytes ) <= self::MAX_BYTES ) {
				break;
			}
		}
		return $bytes;
	}
}
