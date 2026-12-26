<?php
/**
 * A picture the way Shopee wants product pictures: JPG or PNG, square (or 3:4), upright, no transparency, not too heavy.
 * The product is never cropped: a picture of another shape gets a border in its own background colour.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Support\PhotoException;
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

	/**
	 * Lấy mức cao nhất còn dưới MAX_BYTES. Shopee thu ảnh về 1024 px nhưng giữ mức nén và độ màu của tệp nhận được, nên gửi
	 * càng nét thì người mua thấy càng nét.
	 */
	const QUALITY = [ 98, 96, 94, 92, 90, 86, 80, 74, 68 ];

	/** Ảnh đặt trên website: cùng cỡ, nhẹ hơn nhiều để trang mở nhanh. */
	const WEB_QUALITY = 90;

	/** Nén lại mà không nhẹ đi tới mức này thì giữ tệp cũ. */
	const LIGHTER = 0.9;

	/** Loại tệp GD đọc được chắc chắn. */
	const READABLE = [ IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ];

	/** GD giữ mỗi điểm ảnh 4 byte, cộng phần phụ. */
	const BYTES_PER_PIXEL = 5;

	/** Mỗi đoạn của tệp được đọc để nhận ra ảnh tải lên hai lần, tính bằng byte. */
	const PIECE = 16384;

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

	/** The file that was uploaded, when WordPress only made it smaller or turned it; otherwise the one in use. */
	private static function uploaded( int $attachment_id ): string {
		$used  = (string) get_attached_file( $attachment_id );
		$first = (string) wp_get_original_image_path( $attachment_id );
		if ( '' === $first || $first === $used ) {
			$first = self::forgotten( $used );
		}
		if ( '' === $first || ! is_readable( $first ) ) {
			return $used;
		}
		if ( '' === $used || ! is_readable( $used ) ) {
			return $first;
		}
		$name = pathinfo( $first, PATHINFO_FILENAME );
		return in_array( pathinfo( $used, PATHINFO_FILENAME ), [ $name . '-scaled', $name . '-rotated' ], true ) ? $first : $used; // Đã được cắt, sửa trong Thư viện: tệp gốc là ảnh khác.
	}

	/**
	 * The uploaded file WordPress no longer knows of: tools that compress or rebuild pictures drop the note about it, while
	 * the file still lies next to its smaller copy.
	 *
	 * @param string $used The file in use.
	 * @return string '' = there is none, or the file with that name is another picture.
	 */
	private static function forgotten( string $used ): string {
		$name  = pathinfo( $used, PATHINFO_FILENAME );
		$first = (string) preg_replace( '/-(?:scaled|rotated)$/D', '', $name );
		if ( '' === $first || $first === $name || ! is_readable( $used ) ) {
			return '';
		}
		$end = pathinfo( $used, PATHINFO_EXTENSION );
		foreach ( [ $end, strtoupper( $end ) ] as $ending ) { // WordPress viết thường đuôi của bản thu nhỏ.
			$path = dirname( $used ) . '/' . $first . '.' . $ending;
			$old  = is_readable( $path ) ? @getimagesize( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- tệp hỏng thì trả false kèm cảnh báo.
			$now  = $old ? @getimagesize( $used ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- như trên.
			if ( ! $old || ! $now ) {
				continue;
			}
			$turn = self::orientation( (string) file_get_contents( $path, false, null, 0, 65536 ), (int) $old[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			if ( $turn > 4 ) {
				$old = [ $old[1], $old[0] ];
			}
			if ( $old[0] >= $now[0] && $old[1] >= $now[1] && abs( $old[0] * $now[1] / ( $old[1] * $now[0] ) - 1 ) <= self::NEARLY ) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * How heavy the uploaded file is when WordPress forgot it and only this plugin found it again.
	 *
	 * @return int 0 = nothing was forgotten.
	 */
	public static function found( int $attachment_id ): int {
		$used = (string) get_attached_file( $attachment_id );
		if ( ! in_array( (string) wp_get_original_image_path( $attachment_id ), [ '', $used ], true ) ) {
			return 0;
		}
		$first = self::forgotten( $used );
		return '' === $first ? 0 : (int) filesize( $first );
	}

	/**
	 * Two pictures of the media library with the same one are the same file uploaded twice. Their copies in use may differ:
	 * the website compresses each upload on its own. Looking alike is not enough: one photo with other words on it is
	 * another picture.
	 *
	 * @return string '' = the file cannot be read.
	 */
	public static function fingerprint( int $attachment_id ): string {
		return self::print_of( self::uploaded( $attachment_id ) );
	}

	/** The same of a file that is not in the media library yet. */
	public static function print_of( string $path ): string {
		$size = '' !== $path && is_readable( $path ) ? (int) filesize( $path ) : 0;
		$out  = '';
		foreach ( $size ? [ 0, intdiv( $size, 2 ), max( 0, $size - self::PIECE ) ] : [] as $at ) { // Đầu, giữa, cuối tệp: khỏi đọc cả trăm MB mỗi lần mở trang.
			$out .= (string) file_get_contents( $path, false, null, $at, self::PIECE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		}
		return '' === $out ? '' : $size . ':' . md5( $out );
	}

	/**
	 * The best file there is of a picture: the one that was uploaded, when WordPress only made it smaller or turned it.
	 * Its own copy is 2560 px and was compressed again, sometimes twice.
	 */
	public static function source( int $attachment_id ): string {
		$used  = (string) get_attached_file( $attachment_id );
		$first = self::uploaded( $attachment_id );
		if ( $first === $used || '' === $used || ! is_readable( $used ) ) {
			return $first;
		}
		$info = @getimagesize( $first ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- tệp hỏng thì trả false kèm cảnh báo.
		if ( ! $info || ! in_array( (int) $info[2], self::READABLE, true ) ) {
			return $used;
		}
		wp_raise_memory_limit( 'image' );
		$turn = self::orientation( (string) file_get_contents( $first, false, null, 0, 65536 ), (int) $info[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		return self::has_memory( self::weight( $info, $turn ) + 3 * self::MAX_SIDE ** 2 ) ? $first : $used;
	}

	/**
	 * A picture of the media library, ready to be sent.
	 *
	 * @return array{0:string,1:string,2:string} Bytes, mime type, file name.
	 * @throws SyncException When the file cannot be read or is too small.
	 */
	public static function for_shopee( int $attachment_id, string $ratio = self::SQUARE ): array {
		$path = self::source( $attachment_id );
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
		$wide = Colours::of( $bytes );
		if ( ( ! $wide || ! self::available() ) && strlen( $bytes ) <= self::MAX_BYTES && $turn < 2 && max( $width, $high ) <= self::MAX_SIDE && self::has_shape( $width, $high, $ratio )
			&& ( ( 'image/jpeg' === $mime && 3 === (int) ( $info['channels'] ?? 3 ) ) || ( 'image/png' === $mime && ! self::may_be_transparent( $bytes ) ) ) ) {
			return [ $bytes, $mime ];
		}
		if ( ! self::available() ) {
			return [ $bytes, '' ];
		}
		[ $to_width, $to_height, $scale ] = self::frame( $width, $high, $ratio );
		self::need_memory( self::weight( $info, $turn ) + 2 * $to_width * $to_height );
		$picture = self::read( $bytes, $turn );
		if ( ! $picture ) {
			return [ $bytes, '' ];
		}
		$inner_width  = min( $to_width, max( 1, (int) round( $width * $scale ) ) );
		$inner_height = min( $to_height, max( 1, (int) round( $high * $scale ) ) );
		$canvas       = self::canvas( $to_width, $to_height, self::background( $picture, $inner_width < $to_width, $inner_height < $to_height ) );
		imagecopyresampled( $canvas, $picture, intdiv( $to_width - $inner_width, 2 ), intdiv( $to_height - $inner_height, 2 ), 0, 0, $inner_width, $inner_height, imagesx( $picture ), imagesy( $picture ) );
		unset( $picture );
		Colours::fix( $canvas, $wide );
		return [ self::jpeg( $canvas ), 'image/jpeg' ];
	}

	/**
	 * How many pixels are in the memory at once while read() works.
	 *
	 * @param array<int|string,mixed> $info info().
	 * @param int                     $turn orientation().
	 */
	public static function weight( array $info, int $turn = 1 ): int {
		return (int) $info[0] * (int) $info[1] * ( IMAGETYPE_JPEG === (int) $info[2] && $turn < 3 ? 1 : 2 );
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
		$flat = $picture;
		if ( 0 !== strncmp( $bytes, "\xFF\xD8", 2 ) ) { // Ảnh JPG không có chỗ trong suốt, khỏi tốn bộ nhớ gấp đôi.
			$flat = self::canvas( imagesx( $picture ), imagesy( $picture ), [ 255, 255, 255 ] );
			imagecopy( $flat, $picture, 0, 0, 0, 0, imagesx( $picture ), imagesy( $picture ) );
		}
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
	 * The sharpest JPG that is not too heavy.
	 *
	 * @param resource $canvas Picture.
	 */
	public static function jpeg( $canvas ): string {
		while ( true ) {
			$magick = self::magick( $canvas );
			foreach ( self::QUALITY as $quality ) {
				$bytes = self::pack( $canvas, $magick, $quality );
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
	 * GD keeps only half of the colour resolution (4:2:0), whatever the quality; thin gold lines and small stones turn dull.
	 * ImageMagick keeps all of it from quality 90 on.
	 *
	 * @param resource $canvas Picture.
	 * @return \Imagick|null null = this server does not have it.
	 */
	private static function magick( $canvas ) {
		if ( ! class_exists( '\Imagick' ) || ! function_exists( 'imagebmp' ) ) {
			return null;
		}
		ob_start();
		imagebmp( $canvas, null, false );
		$raw = (string) ob_get_clean();
		try {
			$magick = new \Imagick();
			$magick->readImageBlob( $raw, 'anh.bmp' );
			$magick->setImageFormat( 'jpeg' );
			return $magick;
		} catch ( \Exception $e ) {
			return null; // Máy chủ cấm hoặc giới hạn ImageMagick: GD vẫn làm được.
		}
	}

	/**
	 * @param resource      $canvas Picture.
	 * @param \Imagick|null $magick The same picture, see magick().
	 */
	private static function pack( $canvas, $magick, int $quality ): string {
		if ( $magick ) {
			try {
				$magick->setImageCompressionQuality( $quality );
				$bytes = $magick->getImageBlob();
				$info  = self::info( $bytes );
				if ( $info && IMAGETYPE_JPEG === $info[2] && imagesx( $canvas ) === $info[0] ) {
					return $bytes;
				}
			} catch ( \Exception $e ) {
				$bytes = ''; // Như trên: để GD làm.
			}
		}
		ob_start();
		imagejpeg( $canvas, null, $quality );
		return (string) ob_get_clean();
	}

	/**
	 * The same picture for the website: as large, but a lighter file.
	 *
	 * @param string $bytes JPG.
	 */
	public static function lighter( string $bytes ): string {
		$picture = self::read( $bytes );
		if ( ! $picture ) {
			return $bytes;
		}
		$light = self::pack( $picture, null, self::WEB_QUALITY );
		return '' !== $light && strlen( $light ) <= self::LIGHTER * strlen( $bytes ) ? $light : $bytes;
	}

	/**
	 * The same picture for a place that wants it this wide and no heavier than that.
	 *
	 * @param string $bytes JPG.
	 * @param int    $width Px, 0 = as it is.
	 * @throws SyncException When it cannot be done.
	 */
	public static function sized( string $bytes, int $width, int $most ): string {
		$info = self::info( $bytes );
		if ( $info && ( ! $width || $width === $info[0] ) && strlen( $bytes ) <= $most ) {
			return $bytes;
		}
		$picture = $info ? self::read( $bytes ) : null;
		if ( ! $picture ) {
			throw new SyncException( 'không đọc lại được ảnh vừa ghép.' );
		}
		if ( $width && $width !== $info[0] ) {
			$less = self::canvas( $width, (int) round( $width * $info[1] / $info[0] ), [ 255, 255, 255 ] );
			imagecopyresampled( $less, $picture, 0, 0, 0, 0, imagesx( $less ), imagesy( $less ), $info[0], $info[1] );
			$picture = $less;
		}
		$magick = self::magick( $picture );
		foreach ( self::QUALITY as $quality ) {
			$small = self::pack( $picture, $magick, $quality );
			if ( strlen( $small ) <= $most ) {
				return $small;
			}
		}
		throw new SyncException( 'ảnh nặng hơn mức Shopee nhận.' );
	}

	private static function has_memory( int $pixels ): bool {
		$limit = (string) ini_get( 'memory_limit' );
		$bytes = (float) $limit * ( [
			'g' => 1073741824,
			'm' => 1048576,
			'k' => 1024,
		][ strtolower( substr( trim( $limit ), -1 ) ) ] ?? 1 );
		return $bytes <= 0 || $pixels * self::BYTES_PER_PIXEL <= $bytes - memory_get_usage( true ) - 8388608;
	}

	/**
	 * @throws SyncException When the picture would exhaust the memory: that would kill the whole run.
	 */
	public static function need_memory( int $pixels ): void {
		if ( ! self::has_memory( $pixels ) ) {
			throw new PhotoException( 'quá lớn so với bộ nhớ PHP của máy chủ (' . ini_get( 'memory_limit' ) . '). Hãy thu nhỏ ảnh còn khoảng 2.000 px.' );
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
