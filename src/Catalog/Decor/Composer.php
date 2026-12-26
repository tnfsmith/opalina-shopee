<?php
/**
 * Puts photos into a frame, with GD: the photos first, the frame with its transparent windows on top, then the icons
 * and the words, which are not the same for every product.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Colours;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Composer {

	/** Tăng khi cách ghép cho ra ảnh khác trước, để ảnh đã ghép được làm lại. */
	const MADE = 2;

	/** Chữ dài thì thu nhỏ, nhưng không nhỏ hơn mức này; vẫn không vừa thì bớt chữ. */
	const SMALLEST = 0.62;

	/** Ảnh nằm quá mép khung một chút, để không hở viền trắng. */
	const BLEED = 2;

	/** Món hàng chụp nền trắng chiếm chừng này chỗ đặt ảnh, để không chạm mép. */
	const ROOM = 0.96;

	/** Dây chuyền bị cắt ở mép trên của ảnh nền trắng: mờ dần trong chừng này chiều cao. */
	const FADE = 0.1;

	/** Vùng trong suốt nhỏ hơn mức này thì sản phẩm chiếm dưới 40% ảnh, trái quy định của Shopee. */
	const LEAST_WINDOW = 0.4;

	/** Why this server cannot make decorated pictures, '' = it can. */
	public static function problem(): string {
		if ( ! Picture::available() ) {
			return 'Máy chủ chưa bật phần mở rộng GD của PHP nên không ghép được ảnh. Nhờ nơi cho thuê máy chủ bật GD.';
		}
		$missing = array_filter(
			[
				function_exists( 'imagettftext' ) ? '' : 'FreeType (để viết chữ)',
				function_exists( 'imagecreatefromwebp' ) ? '' : 'WebP (để đọc khung)',
			]
		);
		return $missing ? 'Phần mở rộng GD của PHP trên máy chủ thiếu ' . implode( ' và ', $missing ) . ' nên không ghép được ảnh. Nhờ nơi cho thuê máy chủ bật thêm.' : '';
	}

	/**
	 * @param array<string,mixed>                             $frame   Frames::kind().
	 * @param string                                          $overlay File of the frame.
	 * @param string                                          $icons   File with the row of icons.
	 * @param array<int,array{0:string,1:float,2:float,3:float,4?:array<int,float|int>}> $photos  Bytes, focus left to right and top to bottom (0–100), how much closer (1 = whole photo); PictureLook::white() when the product has to be seen whole.
	 * @param array<string,string>                            $texts   Key in the frame => words.
	 * @param string[]                                        $marks   Names of the icons, in the order of the frame.
	 * @return string JPG.
	 * @throws SyncException When a file cannot be read or there is no memory for it.
	 */
	public static function draw( array $frame, string $overlay, string $icons, array $photos, array $texts, array $marks ): string {
		$problem = self::problem();
		if ( '' !== $problem ) {
			throw new SyncException( $problem );
		}
		$top    = self::smaller( self::open( $overlay ) );
		$width  = imagesx( $top );
		$height = imagesy( $top );
		$scale  = $width / $frame['w'];
		$canvas = Picture::canvas( $width, $height, [ 255, 255, 255 ] );
		foreach ( $frame['photos'] as $i => $slot ) {
			$photo = $photos[ $i ] ?? null;
			if ( $photo ) {
				self::photo( $canvas, $slot, $scale, $photo );
			}
		}
		imagealphablending( $canvas, true );
		imagecopy( $canvas, $top, 0, 0, 0, 0, $width, $height );
		unset( $top );
		if ( $frame['icons'] && $marks ) {
			self::icons( $canvas, $frame['icons'], $scale, $icons, $marks );
		}
		foreach ( $frame['texts'] as $spot ) {
			$words = (string) ( $texts[ $spot['k'] ] ?? '' );
			if ( '' !== $words ) {
				self::text( $canvas, $spot, $scale, $words );
			}
		}
		return Picture::jpeg( $canvas );
	}

	/**
	 * @return resource Picture with its transparency.
	 * @throws SyncException When it cannot be read.
	 */
	private static function open( string $file ) {
		$bytes   = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$picture = '' !== $bytes ? @imagecreatefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- tệp hỏng thì trả false kèm cảnh báo.
		if ( ! $picture ) {
			throw new SyncException( 'Không đọc được khung ' . basename( $file ) . '. Nếu là khung tự tải lên thì hãy tải lại.' );
		}
		if ( ! imageistruecolor( $picture ) ) {
			imagepalettetotruecolor( $picture );
		}
		return $picture;
	}

	/**
	 * An uploaded frame may be larger than what Shopee takes.
	 *
	 * @param resource $frame Frame.
	 * @return resource
	 */
	private static function smaller( $frame ) {
		$width  = imagesx( $frame );
		$height = imagesy( $frame );
		$scale  = Picture::MAX_SIDE / max( $width, $height );
		if ( $scale >= 1 ) {
			return $frame;
		}
		$small = Picture::canvas( (int) round( $width * $scale ), (int) round( $height * $scale ), [ 255, 255, 255 ] );
		imagealphablending( $small, false );
		imagecopyresampled( $small, $frame, 0, 0, 0, 0, imagesx( $small ), imagesy( $small ), $width, $height );
		return $small;
	}

	/**
	 * The part of the photo that fills the window, the same as background-size: cover with background-position in a browser.
	 *
	 * @return array{0:float,1:float,2:float,3:float} Left, top, width, height in the photo.
	 */
	public static function crop( int $width, int $height, float $slot_width, float $slot_height, float $x, float $y, float $zoom ): array {
		$scale  = max( $slot_width / $width, $slot_height / $height ) * max( 1.0, $zoom );
		$wide   = min( (float) $width, $slot_width / $scale );
		$high   = min( (float) $height, $slot_height / $scale );
		$within = static function ( float $percent ): float {
			return max( 0.0, min( 100.0, $percent ) ) / 100;
		};
		return [ ( $width - $wide ) * $within( $x ), ( $height - $high ) * $within( $y ), $wide, $high ];
	}

	/**
	 * Where a product on white goes, so that all of it is seen. The numbers for the focus mean the same as in crop().
	 *
	 * @param bool $round The window is a circle: the corners of the product have to be inside it too.
	 * @param bool $hangs Its chain leaves the photo at the top. In a circle it then hangs from the rim, and only its lower
	 *                    corners have to be inside.
	 * @return array{0:float,1:float,2:float,3:float} Left, top, width, height in the window; more than the window when zoomed.
	 */
	public static function place( float $width, float $height, float $slot_width, float $slot_height, float $x, float $y, float $zoom, bool $round = false, bool $hangs = false ): array {
		$fits = min( $slot_width / $width, $slot_height / $height );
		if ( $round ) {
			$fits = min( $fits, min( $slot_width, $slot_height ) * ( $hangs ? $height / ( $height ** 2 + $width ** 2 / 4 ) : 1 / hypot( $width, $height ) ) );
		}
		$scale = self::ROOM * $fits * max( 1.0, $zoom );
		return [ ( $slot_width - $width * $scale ) * $x / 100, ( $slot_height - $height * $scale ) * ( $round && $hangs ? $y / 50 - 1 : $y / 100 ), $width * $scale, $height * $scale ];
	}

	/**
	 * @param resource                                                        $window  White, as large as the window.
	 * @param resource                                                        $picture Photo on a white background.
	 * @param array{0:string,1:float,2:float,3:float,4:array<int,float|int>} $photo   See draw().
	 * @param array{0:float,1:float,2:float,3:float}                          $room    Left, top, width, height of the part of the window that no logo or promise covers.
	 * @param bool                                                            $round   The window is a circle.
	 */
	private static function whole( $window, $picture, array $photo, array $room, bool $round ): void {
		[ $left, $top, $wide, $high, $dark ] = $photo[4];

		// Đặt cả tấm ảnh, không cắt theo món hàng: bóng mờ quanh món vẫn còn. Phần nằm ngoài chỗ đặt ảnh thì bỏ.
		$width  = imagesx( $picture );
		$height = imagesy( $picture );
		$to     = self::place( $width * $wide / 100, $height * $high / 100, $room[2], $room[3], $photo[1], $photo[2], $photo[3], $round, $top <= 0 );
		$scale  = $to[2] / ( $width * $wide / 100 );
		$x      = $room[0] + $to[0] - $width * $scale * $left / 100;
		$y      = $room[1] + $to[1] - $height * $scale * $top / 100;
		$from   = [ max( 0.0, $x ), max( 0.0, $y ) ];
		$size   = [ min( (float) imagesx( $window ), $x + $width * $scale ) - $from[0], min( (float) imagesy( $window ), $y + $height * $scale ) - $from[1] ];
		imagecopyresampled( $window, $picture, (int) round( $from[0] ), (int) round( $from[1] ), (int) round( ( $from[0] - $x ) / $scale ), (int) round( ( $from[1] - $y ) / $scale ), (int) round( $size[0] ), (int) round( $size[1] ), max( 1, (int) round( $size[0] / $scale ) ), max( 1, (int) round( $size[1] / $scale ) ) );
		if ( $dark > 0 ) {
			imagefilter( $window, IMG_FILTER_BRIGHTNESS, (int) $dark ); // Nền gần trắng thành trắng hẳn, để liền với trang.
		}
		if ( $top <= 0 ) {
			$rows = (int) round( self::FADE * $to[3] );
			for ( $i = 0; $i < $rows; $i++ ) {
				$line = (int) round( $y ) + $i;
				imagefilledrectangle( $window, 0, $line, imagesx( $window ), $line, (int) imagecolorallocatealpha( $window, 255, 255, 255, (int) round( 127 * $i / $rows ) ) );
			}
		}
	}

	/**
	 * @param resource                                                         $canvas Picture.
	 * @param array<string,mixed>                                              $slot   x, y, w, h; round = a circle; safe = the part (left, top, width, height) nothing covers, when that is not all of it.
	 * @param array{0:string,1:float,2:float,3:float,4?:array<int,float|int>} $photo  See draw().
	 * @throws SyncException When it cannot be read.
	 */
	private static function photo( $canvas, array $slot, float $scale, array $photo ): void {
		$info = Picture::info( $photo[0] );
		if ( ! $info ) {
			throw new SyncException( 'một ảnh gốc không đọc được.' );
		}
		$left   = (int) floor( $slot['x'] * $scale ) - self::BLEED;
		$top    = (int) floor( $slot['y'] * $scale ) - self::BLEED;
		$width  = (int) ceil( $slot['w'] * $scale ) + 2 * self::BLEED;
		$height = (int) ceil( $slot['h'] * $scale ) + 2 * self::BLEED;
		$turn   = Picture::orientation( $photo[0], (int) $info[2] );
		Picture::need_memory( Picture::weight( $info, $turn ) + $width * $height );
		$picture = Picture::read( $photo[0], $turn );
		if ( ! $picture ) {
			throw new SyncException( 'một ảnh gốc không đọc được.' );
		}
		$window = Picture::canvas( $width, $height, [ 255, 255, 255 ] );
		if ( ! empty( $photo[4] ) ) {
			$safe = $slot['safe'] ?? null;
			self::whole( $window, $picture, $photo, $safe ? [ $safe[0] * $scale + self::BLEED, $safe[1] * $scale + self::BLEED, $safe[2] * $scale, $safe[3] * $scale ] : [ 0.0, 0.0, (float) $width, (float) $height ], ! empty( $slot['round'] ) );
		} else {
			$from = self::crop( imagesx( $picture ), imagesy( $picture ), $width, $height, $photo[1], $photo[2], $photo[3] );
			imagecopyresampled( $window, $picture, 0, 0, (int) round( $from[0] ), (int) round( $from[1] ), $width, $height, max( 1, (int) round( $from[2] ) ), max( 1, (int) round( $from[3] ) ) );
		}
		unset( $picture );
		Colours::fix( $window, Colours::of( $photo[0] ) );
		if ( empty( $slot['round'] ) ) {
			imagecopy( $canvas, $window, $left, $top, 0, 0, $width, $height );
			return;
		}
		// Hai vòng tròn đứng cạnh nhau: chỉ vẽ trong vòng, để góc ảnh này không đè lên ảnh kia.
		$radius = $height / 2;
		for ( $row = 0; $row < $height; $row++ ) {
			$half = (int) floor( sqrt( max( 0.0, $radius ** 2 - ( $row + 0.5 - $radius ) ** 2 ) ) );
			$from = max( 0, intdiv( $width, 2 ) - $half );
			if ( $half > 0 ) {
				imagecopy( $canvas, $window, $left + $from, $top + $row, $from, $row, min( $width - $from, 2 * $half ), 1 );
			}
		}
	}

	/**
	 * @param resource                       $canvas Picture.
	 * @param array<int,array<string,mixed>> $spots  x, y (middle) and s.
	 * @param string[]                       $marks  Names, see Frames::ICONS.
	 * @throws SyncException When the icons cannot be read.
	 */
	private static function icons( $canvas, array $spots, float $scale, string $file, array $marks ): void {
		$row   = self::open( $file );
		$side  = imagesy( $row );
		$order = array_flip( array_keys( Frames::ICONS ) );
		foreach ( $spots as $i => $spot ) {
			if ( isset( $marks[ $i ], $order[ $marks[ $i ] ] ) ) {
				$size = (int) round( $spot['s'] * $scale * 96 / 88 ); // Hình vẽ chiếm 88 trên 96 px của ô.
				imagecopyresampled( $canvas, $row, (int) round( $spot['x'] * $scale - $size / 2 ), (int) round( $spot['y'] * $scale - $size / 2 ), $side * $order[ $marks[ $i ] ], 0, $size, $size, $side, $side );
			}
		}
	}

	/**
	 * @param resource            $canvas Picture.
	 * @param array<string,mixed> $spot   x, y (base line), s, a (start, middle, end), c, f, w (room, 0 = any).
	 */
	private static function text( $canvas, array $spot, float $scale, string $words ): void {
		$words           = function_exists( 'normalizer_normalize' ) ? (string) normalizer_normalize( $words ) : $words;
		$font            = Frames::font( (string) $spot['f'] );
		[ $size, $said ] = self::fit( $words, $font, $spot['s'] * $scale, $spot['w'] * $scale );
		$long            = self::length( $said, $font, $size );
		$x               = $spot['x'] * $scale - ( 'middle' === $spot['a'] ? $long / 2 : ( 'end' === $spot['a'] ? $long : 0 ) );
		$colour          = array_map( 'hexdec', str_split( ltrim( (string) $spot['c'], '#' ), 2 ) );
		imagettftext( $canvas, $size * 0.75, 0, (int) round( $x ), (int) round( $spot['y'] * $scale ), (int) imagecolorallocate( $canvas, $colour[0], $colour[1], $colour[2] ), $font, $said );
	}

	/**
	 * Size and words that fit into the room.
	 *
	 * @param float $room 0 = as much as it needs.
	 * @return array{0:float,1:string}
	 */
	public static function fit( string $words, string $font, float $size, float $room ): array {
		$long = self::length( $words, $font, $size );
		if ( $room <= 0 || $long <= $room ) {
			return [ $size, $words ];
		}
		$least = self::SMALLEST * $size;
		$small = max( $least, $size * $room / $long * 0.995 );
		// Bề ngang chữ không nhỏ đi đều theo cỡ: thu thêm từng chút rồi mới tính tới việc bỏ bớt từ.
		while ( $small > $least && self::length( $words, $font, $small ) > $room ) {
			$small = max( $least, $small * 0.99 );
		}
		while ( self::length( $words, $font, $small ) > $room && false !== mb_strrpos( $words, ' ' ) ) {
			$words = rtrim( mb_substr( $words, 0, (int) mb_strrpos( $words, ' ' ) ), ' ,;–-' );
		}
		return [ $small, $words ];
	}

	/** Length in px of words written in this size (px). */
	private static function length( string $words, string $font, float $size ): float {
		$box = imagettfbbox( $size * 0.75, 0, $font, $words );
		return is_array( $box ) ? (float) abs( $box[2] - $box[0] ) : 0.0;
	}

	/**
	 * Where the photo goes in a frame the owner uploaded: the transparent part around its middle.
	 *
	 * @param string $bytes PNG or WebP.
	 * @return array{x:int,y:int,w:int,h:int} In units of 1200.
	 * @throws SyncException When it is not a frame.
	 */
	public static function window( string $bytes ): array {
		$info = Picture::info( $bytes );
		if ( ! $info || ! in_array( $info['mime'], [ 'image/png', 'image/webp' ], true ) ) {
			throw new SyncException( 'Khung phải là tệp PNG hoặc WebP có phần trong suốt để đặt ảnh.' );
		}
		if ( ! Picture::has_shape( $info[0], $info[1] ) || $info[0] < Picture::GOOD_SIDE ) {
			throw new SyncException( 'Khung phải vuông, cạnh từ ' . Picture::GOOD_SIDE . ' px. Tệp này là ' . $info[0] . '×' . $info[1] . ' px.' );
		}
		Picture::need_memory( $info[0] * $info[1] );
		$picture = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- tệp hỏng thì trả false kèm cảnh báo.
		if ( ! $picture ) {
			throw new SyncException( 'Không đọc được tệp khung này.' );
		}
		if ( ! imageistruecolor( $picture ) ) {
			imagepalettetotruecolor( $picture );
		}
		$cells = 200;
		$open  = [];
		for ( $y = 0; $y < $cells; $y++ ) {
			for ( $x = 0; $x < $cells; $x++ ) {
				$open[ $y * $cells + $x ] = ( ( imagecolorat( $picture, (int) ( ( $x + 0.5 ) * $info[0] / $cells ), (int) ( ( $y + 0.5 ) * $info[1] / $cells ) ) >> 24 ) & 127 ) > 100;
			}
		}
		// Loang từ ô trong suốt gần tâm nhất: phần trong suốt ở mép ngoài khung không phải chỗ đặt ảnh.
		$start = -1;
		$best  = PHP_INT_MAX;
		foreach ( array_keys( array_filter( $open ) ) as $cell ) {
			$away = ( intdiv( $cell, $cells ) - $cells / 2 ) ** 2 + ( $cell % $cells - $cells / 2 ) ** 2;
			if ( $away < $best ) {
				$best  = $away;
				$start = $cell;
			}
		}
		$queue = $start < 0 ? [] : [ $start ];
		$seen  = array_fill_keys( $queue, true );
		$box   = [ $cells, $cells, -1, -1 ];
		for ( $i = 0; $i < count( $queue ); $i++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall.NotAllowed,Squiz.PHP.DisallowSizeFunctionsInLoops.Found -- hàng đợi dài thêm trong vòng lặp.
			$x   = $queue[ $i ] % $cells;
			$y   = intdiv( $queue[ $i ], $cells );
			$box = [ min( $box[0], $x ), min( $box[1], $y ), max( $box[2], $x ), max( $box[3], $y ) ];
			foreach ( [ [ $x - 1, $y ], [ $x + 1, $y ], [ $x, $y - 1 ], [ $x, $y + 1 ] ] as [ $a, $b ] ) {
				$next = $b * $cells + $a;
				if ( $a >= 0 && $b >= 0 && $a < $cells && $b < $cells && $open[ $next ] && ! isset( $seen[ $next ] ) ) {
					$seen[ $next ] = true;
					$queue[]       = $next;
				}
			}
		}
		if ( count( $queue ) < self::LEAST_WINDOW * $cells * $cells ) {
			throw new SyncException( 'Phần trong suốt ở giữa khung chỉ chiếm ' . (int) round( 100 * count( $queue ) / $cells / $cells ) . '% ảnh. Shopee yêu cầu sản phẩm chiếm từ 40%, nên hãy mở rộng chỗ đặt ảnh.' );
		}
		$unit = 1200 / $cells;
		$from = [ max( 0, $box[0] - 1 ), max( 0, $box[1] - 1 ) ];
		return [
			'x' => (int) ( $from[0] * $unit ),
			'y' => (int) ( $from[1] * $unit ),
			'w' => (int) ( ( min( $cells, $box[2] + 2 ) - $from[0] ) * $unit ),
			'h' => (int) ( ( min( $cells, $box[3] + 2 ) - $from[1] ) * $unit ),
		];
	}
}
