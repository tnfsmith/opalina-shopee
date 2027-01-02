<?php
/**
 * What the AI drew, measured and brought into the frame of the approved picture it was drawn after: white page, neutral
 * silver, the right colour of the stone, the same place and size. What cannot be put right is sent back with the reason,
 * in words the AI gets with the next try.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\PhotoException;

defined( 'ABSPATH' ) || exit;

final class MakePhoto {

	const SIDE = PhotoStandard::SIDE;

	/** Cạnh ảnh gửi cho AI, px. Ảnh nó trả về cũng chừng này. */
	const SENT = 1254;

	/** Ảnh nhỏ để đo, px mỗi cạnh. */
	const MAP = 250;

	/** Sáng từ mức này trở xuống là món hàng, trên đó là bóng đổ hoặc nền. */
	const INK = 190;

	/** Nền gần trắng trong khoảng này được kéo về trắng hẳn. Ngọc trai sáng hơn bạc nên chỉ kéo từ mức cao hơn. */
	const WHITE = [
		'silver' => [ 238, 251 ],
		'pearl'  => [ 243, 251 ],
	];

	/** Lệch góc màu: tới mức đầu là đúng, tới mức sau thì chỉnh được, hơn nữa phải vẽ lại. */
	const HUE_OK  = 10;
	const HUE_FIX = 25;

	/** Chỉ những điểm đậm từ mức này là mặt đá; bạc phản màu đá nhạt hơn. */
	const DEEP = 0.35;

	/** Tấm 07 nhìn gần có nhiều mảng sáng hơn: bộ T75 đã duyệt đo được 0,77, bốn tấm kia từ 0,83. */
	const CLOSE = 0.1;

	/** Chỗ món hàng được nằm trên khung 2.000 px: trái, trên, phải, dưới. Tấm bìa chừa logo và tên. */
	const ROOM = [
		1 => [ 120, 385, 1880, 1630 ],
		0 => [ 80, 300, 1920, 1920 ],
	];

	/** Cạnh dài của món chiếm ít nhất chừng này khung, như bìa T75, dù khuôn của mẫu dẹt hay cao hơn món. */
	const FULL = 0.76;

	/** Ảnh cùng dáng chỉ đổi đá thì ngoài viên đá phải gần như y ảnh gốc, thang 0–255. Thử thật: cùng món 4,7, khác món 30. */
	const SAME_MOST = 12.0;

	/**
	 * An approved picture as the AI gets it to see: without logo, lines and name.
	 *
	 * @param string $bytes JPG of the standard size.
	 * @return string JPG.
	 */
	public static function frame( string $bytes, int $slot ): string {
		$picture = self::open( $bytes );
		$white   = (int) imagecolorallocate( $picture, 255, 255, 255 );
		if ( 1 === $slot ) {
			imagefilledrectangle( $picture, 0, 0, self::SIDE, 372, $white );
			imagefilledrectangle( $picture, 0, 1655, self::SIDE, self::SIDE, $white );
		} else {
			imagefilledrectangle( $picture, 1625, 35, 1935, 275, $white );
		}
		return self::jpg( self::small( $picture, self::SENT ) );
	}

	/**
	 * The stone of an approved picture, to show its colour.
	 *
	 * @param int[] $box Left, top, right, bottom.
	 */
	public static function stone( string $bytes, array $box ): string {
		$picture = self::open( $bytes );
		$side    = max( $box[2] - $box[0], $box[3] - $box[1] );
		$out     = Picture::canvas( 700, 700, [ 255, 255, 255 ] );
		imagecopyresampled( $out, $picture, 40, 40, $box[0], $box[1], (int) ( 620 * ( $box[2] - $box[0] ) / $side ), (int) ( 620 * ( $box[3] - $box[1] ) / $side ), $box[2] - $box[0], $box[3] - $box[1] );
		return self::jpg( $out );
	}

	/**
	 * From what the AI sent to the picture on the page of 2.000 px, still without logo and words.
	 *
	 * @param string                                        $bytes PNG or JPG.
	 * @param string                                        $frame frame() it was drawn after.
	 * @param array{hue:int|null,light:int[]|null,deep?:float}|null $stone One of MakePlan::STONES, null = no number for it.
	 * @param bool                                          $pearl Pearl, rose silver or plain chain: pale colours stay.
	 * @param bool                                          $same  Only the stone was to change.
	 * @return array{png:string,box:float[],stone:float[]|null,hue:float|null,warn:string[],pale:bool}
	 * @throws PhotoException When it has to be drawn again; the message says why, getPrevious() says it for the AI.
	 */
	public static function finish( string $bytes, string $frame, int $slot, ?array $stone, bool $pearl, bool $same ): array {
		$info = Picture::info( $bytes );
		if ( ! $info || min( $info[0], $info[1] ) < 900 || abs( $info[0] - $info[1] ) > 0.02 * $info[0] ) {
			throw self::again( 'ảnh không vuông hoặc quá nhỏ', 'The picture must be square, 1:1, in full resolution.' );
		}
		wp_raise_memory_limit( 'image' );
		Picture::need_memory( (int) $info[0] * $info[1] + 2 * self::SIDE ** 2 );
		$picture = self::read( $bytes );
		$model   = self::read( $frame );
		$turn    = 0.0;
		$warn    = [];
		$colour  = null;
		$pale    = false;
		if ( $stone && null !== $stone['hue'] ) {
			$colour = self::colour( $picture );
			if ( ! $colour ) {
				throw self::again( 'không thấy màu của viên đá', 'The main stone had no colour. It must have exactly the colour that was described.' );
			}
			$turn = self::away( (float) $stone['hue'], $colour['hue'] );
			if ( abs( $turn ) > self::HUE_FIX ) {
				throw self::again( 'màu đá lệch ' . round( abs( $turn ) ) . '° so với màu chuẩn', 'The main stone had the wrong colour. Take exactly the colour of the picture that shows the stone.' );
			}
			if ( $colour['light'] < $stone['light'][0] - self::HUE_OK || $colour['light'] > $stone['light'][1] + self::HUE_OK ) {
				$warn[] = 'Viên đá ' . ( $colour['light'] < $stone['light'][0] ? 'tối' : 'sáng' ) . ' hơn bộ ảnh chuẩn.';
			}
			$pale = $colour['deep'] < ( $stone['deep'] ?? 0.0 ) - ( 7 === $slot ? self::CLOSE : 0.0 );
		}
		$picture = self::clean( $picture, self::WHITE[ $pearl ? 'pearl' : 'silver' ], ! $pearl, abs( $turn ) > self::HUE_OK / 2 ? $turn : 0.0 );
		$seen    = self::measure( $picture );
		$want    = self::measure( $model );
		if ( ! $seen || ! $want ) {
			throw self::again( 'không thấy món hàng trên nền trắng', 'The piece must be clearly visible on a pure white background.' );
		}
		$touch = array_diff( array_keys( array_filter( $seen['edge'] ) ), array_keys( array_filter( $want['edge'] ) ) );
		if ( $touch || $seen['grey'] > max( 0.04, $want['grey'] + 0.03 ) ) { // Khuôn cận cảnh có bóng mềm rộng thì được xám bằng khuôn.
			throw self::again( $touch ? 'món hàng chạm mép ảnh' : 'nền chưa trắng', 'The background must be pure white #ffffff up to all edges and the piece must not touch the edges.' );
		}
		$runs = (bool) array_filter( $seen['edge'] ); // Dây chạy ra ngoài khung như ảnh mẫu: giữ nguyên khung hình.
		if ( $same ) {
			$away = self::differs( $picture, $model );
			if ( $away > self::SAME_MOST ) {
				throw self::again( 'món hàng bị vẽ khác ảnh gốc', 'Nothing but the stone may change. Keep every line of the first picture where it is.' );
			}
		}
		if ( ! $runs && ! $same && $seen['box'][2] - $seen['box'][0] < 0.45 && $seen['box'][3] - $seen['box'][1] < 0.45 && ( $want['box'][2] - $want['box'][0] > 0.5 || $want['box'][3] - $want['box'][1] > 0.5 ) ) {
			throw self::again( 'món hàng quá nhỏ trong ảnh', 'The piece was too small in the frame. Make it as large as in the approved picture.' );
		}
		[ $left, $top, $side ] = $runs || $same ? [ 0.0, 0.0, (float) self::SIDE ] : self::place( $seen['box'], $want['box'], $slot );

		$page = Picture::canvas( self::SIDE, self::SIDE, [ 255, 255, 255 ] );
		imagecopyresampled( $page, $picture, (int) round( $left ), (int) round( $top ), 0, 0, (int) round( $side ), (int) round( $side ), imagesx( $picture ), imagesy( $picture ) );
		if ( ! self::clear( $page, $slot ) ) {
			throw self::again( 'món hàng lấn vào chỗ của logo', 'The upper right corner of the picture must stay empty and white.' );
		}
		$gem = $stone && null !== $stone['hue'] ? self::gem( $page ) : null; // Ngọc trai và đá trắng không tìm bằng màu được.
		ob_start();
		imagepng( $page, null, 6 );
		return [
			'png'   => (string) ob_get_clean(),
			'box'   => array_map(
				static function ( float $value, int $i ) use ( $left, $top, $side ): float {
					return round( ( $i % 2 ? $top : $left ) + $value * $side );
				},
				$seen['box'],
				[ 0, 1, 2, 3 ]
			),
			'stone' => $gem,
			'hue'   => $colour ? round( fmod( $colour['hue'] + ( abs( $turn ) > self::HUE_OK / 2 ? $turn : 0.0 ) + 360, 360 ) ) : null,
			'warn'  => $warn,
			'pale'  => $pale, // Nhẫn #1521 ngày 2027-01-02: AI giữ màu nhạt dưới đèn của ảnh chụp.
		];
	}

	/** What is wrong, for the owner, and for the AI. */
	private static function again( string $why, string $words ): PhotoException {
		return new PhotoException( $why, false, new \RuntimeException( $words ) );
	}

	/**
	 * @return resource The standard size, or an error.
	 * @throws PhotoException When it is another picture.
	 */
	private static function open( string $bytes ) {
		wp_raise_memory_limit( 'image' );
		Picture::need_memory( 2 * self::SIDE ** 2 );
		$picture = self::read( $bytes );
		if ( self::SIDE !== imagesx( $picture ) || self::SIDE !== imagesy( $picture ) ) {
			throw new PhotoException( 'Ảnh mẫu không đúng cỡ ' . self::SIDE . ' px.' );
		}
		return $picture;
	}

	/**
	 * @return resource
	 * @throws PhotoException When it cannot be read.
	 */
	private static function read( string $bytes ) {
		$picture = Picture::read( $bytes );
		if ( ! $picture ) {
			throw new PhotoException( 'Không mở được ảnh.' );
		}
		return $picture;
	}

	/**
	 * @param resource $picture Picture.
	 */
	private static function jpg( $picture ): string {
		ob_start();
		imagejpeg( $picture, null, 93 );
		return (string) ob_get_clean();
	}

	/**
	 * @param resource $picture Picture.
	 * @return resource The same, this wide and high.
	 */
	private static function small( $picture, int $side ) {
		$small = Picture::canvas( $side, $side, [ 255, 255, 255 ] );
		imagecopyresampled( $small, $picture, 0, 0, 0, 0, $side, $side, imagesx( $picture ), imagesy( $picture ) );
		return $small;
	}

	/** How far to turn from the second angle to the first, -180 to 180. */
	public static function away( float $to, float $from ): float {
		return fmod( $to - $from + 540, 360 ) - 180;
	}

	/**
	 * Hue in degrees and saturation from 0 to 1.
	 *
	 * @return array{0:float,1:float}
	 */
	private static function hue( int $red, int $green, int $blue ): array {
		$most = max( $red, $green, $blue );
		$wide = $most - min( $red, $green, $blue );
		if ( 0 === $wide ) {
			return [ 0.0, 0.0 ];
		}
		if ( $most === $red ) {
			$hue = 60 * ( $green - $blue ) / $wide;
		} elseif ( $most === $green ) {
			$hue = 120 + 60 * ( $blue - $red ) / $wide;
		} else {
			$hue = 240 + 60 * ( $red - $green ) / $wide;
		}
		return [ $hue < 0 ? $hue + 360 : $hue, $wide / $most ];
	}

	/**
	 * Colour of the stone, the way docs/trang-tri/mau-da/do.py measures it: only points that have a colour.
	 *
	 * @param resource $picture Picture.
	 * @return array{hue:float,light:int,deep:float}|null deep = how full the colour is, 0–1; null = hardly any.
	 */
	public static function colour( $picture ): ?array {
		$side  = 600;
		$small = self::small( $picture, $side );
		$x     = 0.0;
		$y     = 0.0;
		$light = [];
		$full  = [];
		for ( $row = 0; $row < $side; $row++ ) {
			for ( $column = 0; $column < $side; $column++ ) {
				$colour = imagecolorat( $small, $column, $row );
				$red    = ( $colour >> 16 ) & 255;
				$green  = ( $colour >> 8 ) & 255;
				$blue   = $colour & 255;
				if ( max( $red, $green, $blue ) - min( $red, $green, $blue ) < 0.2 * max( $red, $green, $blue ) ) {
					continue;
				}
				[ $hue, $deep ] = self::hue( $red, $green, $blue );
				$weight         = $deep * max( $red, $green, $blue );
				$x             += cos( deg2rad( $hue ) ) * $weight;
				$y             += sin( deg2rad( $hue ) ) * $weight;
				$light[]        = (int) ( 0.299 * $red + 0.587 * $green + 0.114 * $blue );
				if ( $deep >= self::DEEP ) {
					$full[] = $deep;
				}
			}
		}
		if ( count( $light ) < 200 ) {
			return null;
		}
		sort( $light );
		sort( $full );
		return [
			'hue'   => fmod( rad2deg( atan2( $y, $x ) ) + 360, 360 ),
			'light' => $light[ intdiv( count( $light ), 2 ) ],
			'deep'  => $full ? round( $full[ intdiv( count( $full ), 2 ) ], 2 ) : 0.0,
		];
	}

	/**
	 * White page, neutral silver, and the stone turned to its colour: docs/trang-tri/t77/nen.py.
	 *
	 * @param resource $picture Picture.
	 * @param int[]    $white   One of WHITE.
	 * @param bool     $grey    Pale colours become grey: silver has none of its own.
	 * @param float    $turn    Degrees.
	 * @return resource The same picture, changed.
	 */
	public static function clean( $picture, array $white, bool $grey, float $turn ) {
		$table = [];
		for ( $i = 0; $i < 256; $i++ ) {
			$table[] = $i <= $white[0] ? $i : min( 255, (int) round( $white[0] + ( $i - $white[0] ) * ( 255 - $white[0] ) / ( $white[1] - $white[0] ) ) );
		}
		$width  = imagesx( $picture );
		$height = imagesy( $picture );
		for ( $y = 0; $y < $height; $y++ ) {
			for ( $x = 0; $x < $width; $x++ ) {
				$colour = imagecolorat( $picture, $x, $y );
				if ( 0xFFFFFF === $colour ) {
					continue;
				}
				$red   = $table[ ( $colour >> 16 ) & 255 ];
				$green = $table[ ( $colour >> 8 ) & 255 ];
				$blue  = $table[ $colour & 255 ];
				$most  = max( $red, $green, $blue );
				$deep  = $most ? 255 * ( $most - min( $red, $green, $blue ) ) / $most : 0;
				if ( $grey && $deep > 0 && $deep < 60 ) {
					$keep  = $deep < 26 ? 0 : ( $deep - 26 ) / 34;
					$level = 0.299 * $red + 0.587 * $green + 0.114 * $blue;
					$red   = (int) round( $level + ( $red - $level ) * $keep );
					$green = (int) round( $level + ( $green - $level ) * $keep );
					$blue  = (int) round( $level + ( $blue - $level ) * $keep );
				}
				if ( 0.0 !== $turn && $deep > 40 ) {
					$part          = min( 1, ( $deep - 40 ) / 40 );
					[ $r, $g, $b ] = self::turned( $red, $green, $blue, $turn );

					$red   = (int) round( $red + ( $r - $red ) * $part );
					$green = (int) round( $green + ( $g - $green ) * $part );
					$blue  = (int) round( $blue + ( $b - $blue ) * $part );
				}
				imagesetpixel( $picture, $x, $y, ( $red << 16 ) | ( $green << 8 ) | $blue );
			}
		}
		return $picture;
	}

	/**
	 * @return int[] The colour with another hue, as deep and as bright as before.
	 */
	private static function turned( int $red, int $green, int $blue, float $turn ): array {
		[ $hue ] = self::hue( $red, $green, $blue );
		$hue     = fmod( $hue + $turn + 360, 360 ) / 60;
		$most    = max( $red, $green, $blue );
		$least   = min( $red, $green, $blue );
		$middle  = (int) round( $least + ( $most - $least ) * ( 1 - abs( fmod( $hue, 2 ) - 1 ) ) );
		return [
			[ $most, $middle, $least ],
			[ $middle, $most, $least ],
			[ $least, $most, $middle ],
			[ $least, $middle, $most ],
			[ $middle, $least, $most ],
			[ $most, $least, $middle ],
		][ (int) $hue % 6 ];
	}

	/**
	 * Where the piece is, without its shadow.
	 *
	 * @param resource $picture Picture.
	 * @return array{box:float[],edge:array<string,bool>,grey:float}|null Parts of 1; which edges it touches; part of the edge
	 *         that is neither white nor the piece. null = nothing there.
	 */
	public static function measure( $picture ): ?array {
		$side  = self::MAP;
		$small = self::small( $picture, $side );
		$rows  = array_fill( 0, $side, 0 );
		$cols  = array_fill( 0, $side, 0 );
		$grey  = 0;
		for ( $y = 0; $y < $side; $y++ ) {
			for ( $x = 0; $x < $side; $x++ ) {
				$colour = imagecolorat( $small, $x, $y );
				$least  = min( ( $colour >> 16 ) & 255, ( $colour >> 8 ) & 255, $colour & 255 );
				if ( $least < self::INK ) {
					++$rows[ $y ];
					++$cols[ $x ];
				} elseif ( $least < 244 && ( 0 === $x || 0 === $y || $side - 1 === $x || $side - 1 === $y ) ) {
					++$grey;
				}
			}
		}
		$is = static function ( int $count ): bool {
			return $count > 1; // Một điểm lẻ là hạt bụi.
		};

		$rows = array_keys( array_filter( $rows, $is ) );
		$cols = array_keys( array_filter( $cols, $is ) );
		if ( count( $rows ) < 5 || count( $cols ) < 5 ) {
			return null;
		}
		$box = [ min( $cols ) / $side, min( $rows ) / $side, ( max( $cols ) + 1 ) / $side, ( max( $rows ) + 1 ) / $side ];
		return [
			'box'  => $box,
			'edge' => [
				'left'   => $box[0] < 0.01,
				'top'    => $box[1] < 0.01,
				'right'  => $box[2] > 0.99,
				'bottom' => $box[3] > 0.99,
			],
			'grey' => $grey / ( 4 * $side ),
		];
	}

	/**
	 * Where the picture goes on the page, so that the piece stands where the one of the approved set stands: as large as
	 * that one, or larger when it has another shape and there is room.
	 *
	 * @param float[] $seen Box of the piece, parts of 1.
	 * @param float[] $want Box of the other piece, parts of 1.
	 * @return array{0:float,1:float,2:float} Left, top and side of the whole picture, px.
	 */
	public static function place( array $seen, array $want, int $slot ): array {
		$room = self::ROOM[ $slot ] ?? self::ROOM[0];
		$want = array_map(
			static function ( float $value ): float {
				return $value * self::SIDE;
			},
			$want
		);
		$room = 1 === $slot ? $room : [ min( $room[0], $want[0] ), min( $room[1], $want[1] ), max( $room[2], $want[2] ), max( $room[3], $want[3] ) ];
		$wide = $seen[2] - $seen[0];
		$high = $seen[3] - $seen[1];
		$fit  = min( ( $want[2] - $want[0] ) / $wide, ( $want[3] - $want[1] ) / $high );
		$even = sqrt( ( $want[2] - $want[0] ) * ( $want[3] - $want[1] ) / ( $wide * $high ) );
		$full = self::FULL * self::SIDE;
		$full = min( $full, max( $want[2] - $want[0], $want[3] - $want[1] ) ) / max( $wide, $high );
		$side = min( max( min( max( $fit, $even ), 1.3 * $fit ), $full ), ( $room[2] - $room[0] ) / $wide, ( $room[3] - $room[1] ) / $high );
		$x    = ( $want[0] + $want[2] ) / 2;
		$y    = ( $want[1] + $want[3] ) / 2;
		$x    = max( $room[0] + $wide * $side / 2, min( $room[2] - $wide * $side / 2, $x ) );
		$y    = max( $room[1] + $high * $side / 2, min( $room[3] - $high * $side / 2, $y ) );
		return [ $x - $side * ( $seen[0] + $seen[2] ) / 2, $y - $side * ( $seen[1] + $seen[3] ) / 2, $side ];
	}

	/**
	 * Is the place of the logo, and of the name on the cover, empty? Faint shadow there is wiped away.
	 *
	 * @param resource $page Page.
	 */
	private static function clear( $page, int $slot ): bool {
		$white = (int) imagecolorallocate( $page, 255, 255, 255 );
		foreach ( 1 === $slot ? [ [ 0, 0, self::SIDE - 1, 372 ], [ 0, 1655, self::SIDE - 1, self::SIDE - 1 ] ] : [ [ 1625, 35, 1935, 275 ] ] as [ $left, $top, $right, $bottom ] ) {
			for ( $y = $top; $y <= $bottom; $y += 4 ) {
				for ( $x = $left; $x <= $right; $x += 4 ) {
					$colour = imagecolorat( $page, $x, $y );
					if ( min( ( $colour >> 16 ) & 255, ( $colour >> 8 ) & 255, $colour & 255 ) < self::INK ) {
						return false;
					}
				}
			}
			imagefilledrectangle( $page, $left, $top, $right, $bottom, $white );
		}
		return true;
	}

	/**
	 * How different two pictures are where neither has a colour, 0 = the same.
	 *
	 * @param resource $one   Picture.
	 * @param resource $other Picture.
	 */
	public static function differs( $one, $other ): float {
		$side = 125;
		$one  = self::small( $one, $side );
		$two  = self::small( $other, $side );
		$skip = [];
		$away = [];
		for ( $y = 0; $y < $side; $y++ ) {
			for ( $x = 0; $x < $side; $x++ ) {
				$light = [];
				foreach ( [ $one, $two ] as $picture ) {
					$colour  = imagecolorat( $picture, $x, $y );
					$rgb     = [ ( $colour >> 16 ) & 255, ( $colour >> 8 ) & 255, $colour & 255 ];
					$light[] = 0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2];
					if ( max( $rgb ) - min( $rgb ) > 0.2 * max( $rgb ) ) {
						foreach ( [ -2, -1, 0, 1, 2 ] as $down ) {
							foreach ( [ -2, -1, 0, 1, 2 ] as $right ) {
								$skip[ ( $y + $down ) * $side + $x + $right ] = true;
							}
						}
					}
				}
				if ( min( $light ) < 250 ) {
					$away[ $y * $side + $x ] = abs( $light[0] - $light[1] );
				}
			}
		}
		$away = array_diff_key( $away, $skip );
		return $away ? array_sum( $away ) / count( $away ) : 0.0;
	}

	/**
	 * The stone, by its colour. Of a pair the one on the right.
	 *
	 * @param resource $page Page.
	 * @return int[]|null Left, top, right, bottom in px of the page; null = no colour to go by.
	 */
	public static function gem( $page ): ?array {
		$side  = 500;
		$small = self::small( $page, $side );
		$cols  = array_fill( 0, $side, 0 );
		$mask  = [];
		for ( $y = 0; $y < $side; $y++ ) {
			for ( $x = 0; $x < $side; $x++ ) {
				$colour = imagecolorat( $small, $x, $y );
				$rgb    = [ ( $colour >> 16 ) & 255, ( $colour >> 8 ) & 255, $colour & 255 ];
				if ( max( $rgb ) - min( $rgb ) > 0.35 * max( $rgb ) && max( $rgb ) > 40 ) {
					$mask[ $y ][ $x ] = true;
					++$cols[ $x ];
				}
			}
		}
		$runs = self::runs( $cols, 4 );
		if ( ! $runs ) {
			return null;
		}
		$most  = max( array_column( $runs, 2 ) );
		$left  = 0;
		$right = 0;
		foreach ( $runs as $run ) {
			if ( $run[2] >= 0.6 * $most ) {
				[ $left, $right ] = $run; // Bông tai có hai viên như nhau: lấy viên sau cùng, bên phải.
			}
		}
		$rows = array_fill( 0, $side, 0 );
		foreach ( $mask as $y => $points ) {
			foreach ( $points as $x => $on ) {
				if ( $x >= $left && $x <= $right ) {
					++$rows[ $y ];
				}
			}
		}
		$runs = self::runs( $rows, 4 );
		if ( ! $runs ) {
			return null;
		}
		usort(
			$runs,
			static function ( array $a, array $b ): int {
				return $b[2] <=> $a[2];
			}
		);
		$scale = self::SIDE / $side;
		return [ $left * $scale, $runs[0][0] * $scale, ( $right + 1 ) * $scale, ( $runs[0][1] + 1 ) * $scale ];
	}

	/**
	 * Stretches with something in them. A gap of less than four does not count.
	 *
	 * @param int[] $counts Points by place.
	 * @param int   $least  Less than this is nothing.
	 * @return array<int,array{0:int,1:int,2:int}> First and last place, points.
	 */
	private static function runs( array $counts, int $least ): array {
		$out = [];
		$at  = -1;
		foreach ( $counts as $place => $count ) {
			if ( $count < $least ) {
				continue;
			}
			if ( $at >= 0 && $place - $out[ $at ][1] < 4 ) {
				$out[ $at ][1]  = $place;
				$out[ $at ][2] += $count;
			} else {
				$out[] = [ $place, $place, $count ];
				++$at;
			}
		}
		return $out;
	}
}
