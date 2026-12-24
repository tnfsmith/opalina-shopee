<?php
/**
 * Photos of newer phones and cameras carry a wider range of colours (Display P3, Adobe RGB) and a profile that says so.
 * GD forgets the profile, and the stones would look pale. So the colours are brought to sRGB, which everything shows right.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class Colours {

	/** Ba màu gốc của sRGB trong hồ sơ ICC (XYZ, D50), lần lượt đỏ, lục, lam. */
	const SRGB = [ 0.43607, 0.22249, 0.01392, 0.38515, 0.71687, 0.09708, 0.14307, 0.06061, 0.71410 ];

	/** XYZ (D50) về sRGB tuyến tính. */
	const FROM_XYZ = [ 3.1338561, -1.6168667, -0.4906146, -0.9787684, 1.9161415, 0.0334540, 0.0719453, -0.2289914, 1.4052427 ];

	/** Lệch dưới mức này thì là sRGB. */
	const NEARLY = 0.004;

	/** Số bậc của bảng đổi từ tuyến tính về 0–255. */
	const STEPS = 8192;

	/**
	 * Tables that turn the colours of this picture into sRGB.
	 *
	 * @param string $bytes JPG, PNG or WebP.
	 * @return array{0:array<int,float[]>,1:float[]}|null Per channel value => light, and the matrix; null = nothing to do.
	 */
	public static function of( string $bytes ): ?array {
		$icc = self::profile( $bytes );
		if ( strlen( $icc ) < 132 || 'RGB ' !== substr( $icc, 16, 4 ) || 'XYZ ' !== substr( $icc, 20, 4 ) ) {
			return null;
		}
		$tags = [];
		for ( $i = 0, $count = min( 100, self::u32( $icc, 128 ) ); $i < $count; $i++ ) {
			$at                             = 132 + 12 * $i;
			$tags[ substr( $icc, $at, 4 ) ] = substr( $icc, self::u32( $icc, $at + 4 ), self::u32( $icc, $at + 8 ) );
		}
		$base   = [];
		$curves = [];
		foreach ( [ 'r', 'g', 'b' ] as $channel ) {
			$xyz   = $tags[ $channel . 'XYZ' ] ?? '';
			$curve = self::curve( $tags[ $channel . 'TRC' ] ?? '' );
			if ( strlen( $xyz ) < 20 || ! $curve ) {
				return null; // Hồ sơ kiểu bảng tra (máy in, máy quét): để nguyên.
			}
			array_push( $base, self::fixed( $xyz, 8 ), self::fixed( $xyz, 12 ), self::fixed( $xyz, 16 ) );
			$curves[] = $curve;
		}
		$away = 0.0;
		foreach ( self::SRGB as $i => $value ) {
			$away = max( $away, abs( $value - $base[ $i ] ) );
		}
		if ( $away <= self::NEARLY ) {
			return null;
		}
		$matrix = [];
		for ( $row = 0; $row < 3; $row++ ) {
			for ( $channel = 0; $channel < 3; $channel++ ) {
				$sum = 0.0;
				for ( $i = 0; $i < 3; $i++ ) {
					$sum += self::FROM_XYZ[ 3 * $row + $i ] * $base[ 3 * $channel + $i ];
				}
				$matrix[] = $sum;
			}
		}
		return [ $curves, $matrix ];
	}

	/**
	 * @param resource                                    $picture Picture, changed in place.
	 * @param array{0:array<int,float[]>,1:float[]}|null $tables  See of().
	 */
	public static function fix( $picture, ?array $tables ): void {
		if ( ! $tables ) {
			return;
		}
		[ [ $red, $green, $blue ], [ $a, $b, $c, $d, $e, $f, $g, $h, $i ] ] = $tables;
		$back = [];
		for ( $step = 0; $step <= self::STEPS; $step++ ) {
			$light  = $step / self::STEPS;
			$back[] = (int) round( 255 * ( $light <= 0.0031308 ? 12.92 * $light : 1.055 * $light ** ( 1 / 2.4 ) - 0.055 ) );
		}
		$most   = self::STEPS;
		$width  = imagesx( $picture );
		$height = imagesy( $picture );
		$last   = -1;
		$new    = 0;
		for ( $y = 0; $y < $height; $y++ ) {
			for ( $x = 0; $x < $width; $x++ ) {
				$old = imagecolorat( $picture, $x, $y ) & 0xFFFFFF;
				if ( $old !== $last ) {
					$last = $old;
					$r    = $red[ $old >> 16 ];
					$n    = $green[ $old >> 8 & 255 ];
					$l    = $blue[ $old & 255 ];
					$new  = $back[ max( 0, min( $most, (int) ( $most * ( $a * $r + $b * $n + $c * $l ) + 0.5 ) ) ) ] << 16
						| $back[ max( 0, min( $most, (int) ( $most * ( $d * $r + $e * $n + $f * $l ) + 0.5 ) ) ) ] << 8
						| $back[ max( 0, min( $most, (int) ( $most * ( $g * $r + $h * $n + $i * $l ) + 0.5 ) ) ) ];
				}
				if ( $new !== $old ) {
					imagesetpixel( $picture, $x, $y, $new );
				}
			}
		}
	}

	/** The ICC profile inside a picture, '' = none. */
	public static function profile( string $bytes ): string {
		if ( 0 === strncmp( $bytes, "\xFF\xD8", 2 ) ) {
			$parts = [];
			$end   = strlen( $bytes ) - 4;
			for ( $at = 2; $at < $end && "\xFF" === $bytes[ $at ]; ) {
				$mark = ord( $bytes[ $at + 1 ] );
				if ( 0xFF === $mark ) {
					++$at;
					continue;
				}
				if ( 0xDA === $mark ) {
					break;
				}
				$long = (int) unpack( 'n', substr( $bytes, $at + 2, 2 ) )[1];
				if ( 0xE2 === $mark && "ICC_PROFILE\0" === substr( $bytes, $at + 4, 12 ) ) {
					$parts[ ord( $bytes[ $at + 16 ] ) ] = substr( $bytes, $at + 18, $long - 16 );
				}
				$at += 2 + $long;
			}
			ksort( $parts );
			return implode( '', $parts );
		}
		if ( "\x89PNG" === substr( $bytes, 0, 4 ) ) {
			$end = strlen( $bytes ) - 12;
			for ( $at = 8; $at < $end; $at += 12 + $long ) {
				$long = self::u32( $bytes, $at );
				$name = substr( $bytes, $at + 4, 4 );
				if ( 'iCCP' === $name ) {
					$data = substr( $bytes, $at + 8, $long );
					$icc  = @gzuncompress( substr( $data, (int) strpos( $data, "\0" ) + 2 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- hồ sơ hỏng thì coi như không có.
					return is_string( $icc ) ? $icc : '';
				}
				if ( 'IDAT' === $name ) {
					break;
				}
			}
			return '';
		}
		if ( 'RIFF' === substr( $bytes, 0, 4 ) && 'VP8X' === substr( $bytes, 12, 4 ) && 'ICCP' === substr( $bytes, 30, 4 ) ) {
			return substr( $bytes, 38, (int) unpack( 'V', substr( $bytes, 34, 4 ) )[1] );
		}
		return '';
	}

	/**
	 * How much light each value 0–255 stands for.
	 *
	 * @return float[] Empty when the kind of curve is not known.
	 */
	private static function curve( string $tag ): array {
		$kind = substr( $tag, 0, 4 );
		$out  = [];
		if ( 'curv' === $kind && strlen( $tag ) >= 12 ) {
			$count = self::u32( $tag, 8 );
			if ( strlen( $tag ) < 12 + 2 * $count ) {
				return [];
			}
			$points = $count ? array_values( (array) unpack( 'n*', substr( $tag, 12, 2 * $count ) ) ) : [];
			for ( $i = 0; $i < 256; $i++ ) {
				if ( $count < 2 ) {
					$out[] = ( $i / 255 ) ** ( $count ? $points[0] / 256 : 1 );
					continue;
				}
				$spot  = $i / 255 * ( $count - 1 );
				$low   = (int) floor( $spot );
				$high  = min( $count - 1, $low + 1 );
				$out[] = ( $points[ $low ] + ( $points[ $high ] - $points[ $low ] ) * ( $spot - $low ) ) / 65535;
			}
			return $out;
		}
		$many = 'para' === $kind && strlen( $tag ) >= 12 ? ( [ 1, 3, 4, 5, 7 ][ (int) unpack( 'n', substr( $tag, 8, 2 ) )[1] ] ?? 0 ) : 0;
		if ( ! $many || strlen( $tag ) < 12 + 4 * $many ) {
			return [];
		}
		$p = [ 1.0, 1.0, 0.0, 0.0, 0.0, 0.0, 0.0 ];
		for ( $i = 0; $i < $many; $i++ ) {
			$p[ $i ] = self::fixed( $tag, 12 + 4 * $i );
		}
		[ $power, $a, $b, $c, $d, $e, $f ] = $p;
		if ( $many < 5 ) { // Hai kiểu ngắn: dưới -b/a là hằng số c.
			$d = $many > 1 && 0.0 !== $a ? -$b / $a : 0.0;
			$e = $c;
			$f = $c;
			$c = 0.0;
		}
		for ( $i = 0; $i < 256; $i++ ) {
			$value = $i / 255;
			$out[] = max( 0.0, min( 1.0, $value >= $d ? max( 0.0, $a * $value + $b ) ** $power + $e : $c * $value + $f ) );
		}
		return $out;
	}

	private static function u32( string $bytes, int $at ): int {
		$part = substr( $bytes, $at, 4 );
		return 4 === strlen( $part ) ? (int) unpack( 'N', $part )[1] : 0;
	}

	/** A number with 16 bits before and 16 after the point, may be below zero. */
	private static function fixed( string $bytes, int $at ): float {
		$value = self::u32( $bytes, $at );
		return ( $value >= 0x80000000 ? $value - 0x100000000 : $value ) / 65536;
	}
}
