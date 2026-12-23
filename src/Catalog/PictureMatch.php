<?php
/**
 * Do two pictures show the same photo? One may be cut, resized, or set in a frame with a logo and a few words, which is
 * what the shop does for Shopee (pure functions, needs GD).
 *
 * The middle of the first picture is looked for inside the second one, at any place and size. The same jewel with another
 * stone, taken in the same box from the same side, fits just as well, so the colours of what was found are compared too.
 * The limits were measured on the shop's own 257 pictures, every one on Shopee with every one of the website: within one
 * product all pairs were right. The same photo scores 0.978 or more; its stone may have been retouched, with a tint of up
 * to 29. Another stone in the same setting never scores more than 0.986, and nearly always has a tint of 26 or more. Only
 * photos worn on an ear, where the stone is a few dots, come closer: there the right one scores best.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class PictureMatch {

	const SCORE = 0.955;

	const TINT = 22.0;

	/** Khớp tới mức này thì chắc là cùng một ảnh: viên đá được phép chỉnh màu nhiều hơn. */
	const SURE = 0.99;

	const SURE_TINT = 30.0;

	/** Chỗ thấp nhất của phép so thô mà vẫn đáng so kỹ. */
	const HOPE = 0.64;

	/** Phần giữa ảnh, luôn nằm trong khung và không bị chữ che: trái, trên, phải, dưới. */
	const CORE = [ 0.14, 0.2, 0.86, 0.72 ];

	/** Phần rộng hơn để so màu: viên đá có khi nằm sát đáy ảnh. */
	const VIEW = [ 0.07, 0.13, 0.93, 0.86 ];

	const SMALL = 32;

	const GRID = [ 11, 8 ];

	/** Số ảnh đã giải nén được giữ lại trong một lượt. */
	const KEEP = 40;

	/** @var array<string,array<string,mixed>> Unpacked thumbs, by key. */
	private static $open = [];

	/** @var array<string,array<int,array{0:float,1:float,2:float,3:int[]}>> Places to look at, by the sizes of both pictures. */
	private static $places = [];

	/**
	 * @param array<string,mixed> $a PictureLook::of(); the one that may have a frame. Its middle is inside the frame, while the
	 *                               middle of a tall photo may reach over the frame of the other one.
	 * @param array<string,mixed> $b PictureLook::of().
	 * @return array{score:float,frame:bool}|false false = two different photos; frame = the same photo, but framed or cut
	 *                                             differently, so that customers see two different pictures.
	 */
	public static function compare( array $a, array $b ) {
		if ( $a['key'] === $b['key'] ) {
			return [
				'score' => 1.0,
				'frame' => false,
			];
		}
		$one   = self::open( $a );
		$two   = self::open( $b );
		$found = $one && $two ? self::coarse( $one, $two ) : [];
		if ( null === $found ) { // Gần như một màu ở giữa, ví dụ bảng chữ trên nền trắng: chỉ nhận khi cả tấm y hệt.
			[ $mean, $peak ] = PictureLook::distance( (string) $a['whole'], (string) $b['whole'] );
			return $mean <= 1.5 && $peak <= 6.0 ? [
				'score' => 1.0,
				'frame' => false,
			] : false;
		}
		$best = [ -1.0, 0.0, 0.0, 0.0 ];
		foreach ( $found as $place ) {
			$now  = self::climb( $one, $two, $place, [ 0.04, 0.025, 0.025 ], 22, 16 );
			$best = $now[0] > $best[0] ? $now : $best;
			if ( $best[0] >= 0.93 ) {
				break;
			}
		}
		if ( $best[0] < 0.88 ) {
			return false;
		}
		$best = self::climb( $one, $two, $best, [ 0.012, 0.006, 0.006 ], 40, 30 );
		if ( $best[0] < self::SCORE || self::tint( $one, $two, $best ) > ( $best[0] >= self::SURE ? self::SURE_TINT : self::TINT ) ) {
			return false;
		}
		return [
			'score' => round( $best[0], 4 ),
			'frame' => null === PictureLook::apart( $a, $b ),
		];
	}

	/** Forget what was unpacked. */
	public static function forget(): void {
		self::$open = [];
	}

	/**
	 * @param array<string,mixed> $look PictureLook::of().
	 * @return array<string,mixed>|null w, h, red, green, blue, grey (by row), sw, sh, small (the same, SMALL wide or high).
	 */
	private static function open( array $look ): ?array {
		$key = (string) $look['key'];
		if ( isset( self::$open[ $key ] ) ) {
			return self::$open[ $key ];
		}
		$picture = imagecreatefromstring( (string) base64_decode( (string) $look['thumb'], true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see PictureLook::thumb().
		if ( ! $picture ) {
			return null;
		}
		$w     = imagesx( $picture );
		$h     = imagesy( $picture );
		$scale = min( 1.0, self::SMALL / max( $w, $h ) );
		$sw    = max( 1, (int) round( $w * $scale ) );
		$sh    = max( 1, (int) round( $h * $scale ) );
		$small = Picture::canvas( $sw, $sh, [ 255, 255, 255 ] );
		imagecopyresampled( $small, $picture, 0, 0, 0, 0, $sw, $sh, $w, $h );
		if ( count( self::$open ) >= self::KEEP ) {
			array_shift( self::$open );
		}
		self::$open[ $key ] = self::pixels( $picture, $w, $h ) + [
			'w'     => $w,
			'h'     => $h,
			'sw'    => $sw,
			'sh'    => $sh,
			'small' => self::pixels( $small, $sw, $sh )['grey'],
		];
		return self::$open[ $key ];
	}

	/**
	 * @param resource $picture Picture.
	 * @return array{red:int[],green:int[],blue:int[],grey:float[]}
	 */
	private static function pixels( $picture, int $w, int $h ): array {
		$out = [
			'red'   => [],
			'green' => [],
			'blue'  => [],
			'grey'  => [],
		];
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$colour         = imagecolorat( $picture, $x, $y );
				$red            = $colour >> 16 & 255;
				$green          = $colour >> 8 & 255;
				$blue           = $colour & 255;
				$out['red'][]   = $red;
				$out['green'][] = $green;
				$out['blue'][]  = $blue;
				$out['grey'][]  = 0.3 * $red + 0.59 * $green + 0.11 * $blue;
			}
		}
		return $out;
	}

	/**
	 * Where a point of the first picture lies in the second one, 0–1.
	 *
	 * @param float[] $place [ score, width of the first picture in widths of the second one, middle x, middle y ].
	 * @param float   $shape Height of the first picture in its widths, times the width of the second one in its heights.
	 * @return array{0:float,1:float}
	 */
	private static function at( array $place, float $shape, float $x, float $y ): array {
		return [ $place[2] + ( $x - 0.5 ) * $place[1], $place[3] + ( $y - 0.5 ) * $place[1] * $shape ];
	}

	/**
	 * @param array<string,mixed> $a open().
	 * @param array<string,mixed> $b open().
	 */
	private static function shape( array $a, array $b ): float {
		return ( $a['h'] / $a['w'] ) * ( $b['w'] / $b['h'] );
	}

	/**
	 * Every place and size worth a look, as lists of pixels of the small second picture.
	 *
	 * @param array<string,mixed> $a open().
	 * @param array<string,mixed> $b open().
	 * @return array<int,array{0:float,1:float,2:float,3:int[]}>
	 */
	private static function places( array $a, array $b ): array {
		$key = implode( ' ', [ $a['w'], $a['h'], $b['w'], $b['h'] ] );
		if ( isset( self::$places[ $key ] ) ) {
			return self::$places[ $key ];
		}
		$shape = self::shape( $a, $b );
		$w     = $b['sw'];
		$h     = $b['sh'];
		$step  = 0.05 * min( 1.0, $w / $h );
		$most  = 0.12 * self::GRID[0] * self::GRID[1];
		$out   = [];
		for ( $size = 0.62; $size < 1.62; $size *= 1.07 ) {
			for ( $cx = 0.3; $cx < 0.71; $cx += 0.05 ) {
				for ( $cy = 0.2; $cy < 0.81; $cy += $step ) {
					$pixels = [];
					$beside = 0;
					for ( $j = 0; $j < self::GRID[1]; $j++ ) {
						for ( $i = 0; $i < self::GRID[0]; $i++ ) {
							[ $x, $y ] = self::at( [ 0.0, $size, $cx, $cy ], $shape, self::CORE[0] + ( self::CORE[2] - self::CORE[0] ) * ( $i + 0.5 ) / self::GRID[0], self::CORE[1] + ( self::CORE[3] - self::CORE[1] ) * ( $j + 0.5 ) / self::GRID[1] );
							$x         = (int) floor( $x * $w );
							$y         = (int) floor( $y * $h );
							$beside   += $x < 0 || $y < 0 || $x >= $w || $y >= $h ? 1 : 0;
							$pixels[]  = max( 0, min( $h - 1, $y ) ) * $w + max( 0, min( $w - 1, $x ) );
						}
					}
					if ( $beside <= $most ) {
						$out[] = [ $size, $cx, $cy, $pixels ];
					}
				}
			}
		}
		if ( count( self::$places ) >= 6 ) {
			array_shift( self::$places );
		}
		self::$places[ $key ] = $out;
		return $out;
	}

	/**
	 * @param array<string,mixed> $a open().
	 * @param array<string,mixed> $b open().
	 * @return array<int,float[]>|null The best places, [ score, size, x, y ]; null = the first picture is too plain to be found.
	 */
	private static function coarse( array $a, array $b ): ?array {
		$n     = self::GRID[0] * self::GRID[1];
		$model = self::sample( $a['small'], $a['sw'], $a['sh'], self::line( self::CORE[0], self::CORE[2], self::GRID[0] ), self::line( self::CORE[1], self::CORE[3], self::GRID[1] ) );
		$mean  = array_sum( $model ) / $n;
		$power = 0.0;
		foreach ( $model as $i => $value ) {
			$model[ $i ] = $value - $mean;
			$power      += $model[ $i ] * $model[ $i ];
		}
		if ( $power < 4 * $n ) {
			return null;
		}
		$grey = $b['small'];
		$out  = [];
		$last = self::HOPE;
		foreach ( self::places( $a, $b ) as $place ) {
			$sum    = 0.0;
			$square = 0.0;
			$both   = 0.0;
			foreach ( $place[3] as $i => $pixel ) {
				$value   = $grey[ $pixel ];
				$sum    += $value;
				$square += $value * $value;
				$both   += $model[ $i ] * $value;
			}
			$other = $square - $sum * $sum / $n;
			if ( $both <= 0 || $other < 4 * $n ) {
				continue;
			}
			$score = $both / sqrt( $power * $other );
			if ( $score > $last ) {
				$out[] = [ $score, $place[0], $place[1], $place[2] ];
				if ( count( $out ) > 3 ) {
					rsort( $out );
					array_pop( $out );
					$last = $out[2][0];
				}
			}
		}
		rsort( $out );
		return $out;
	}

	/**
	 * Move and resize step by step as long as the two pictures fit better.
	 *
	 * @param array<string,mixed> $a     open().
	 * @param array<string,mixed> $b     open().
	 * @param float[]             $place [ score, size, x, y ].
	 * @param float[]             $steps First steps of size, x and y.
	 * @return float[] Better place.
	 */
	private static function climb( array $a, array $b, array $place, array $steps, int $across, int $down ): array {
		$xs       = self::line( self::CORE[0], self::CORE[2], $across );
		$ys       = self::line( self::CORE[1], self::CORE[3], $down );
		$model    = self::sample( $a['grey'], $a['w'], $a['h'], $xs, $ys );
		$shape    = self::shape( $a, $b );
		$place[0] = self::fit( $model, $b, $place, $shape, $xs, $ys );
		for ( $round = 0; $round < 4; $round++ ) {
			for ( $turn = 0; $turn < 8; $turn++ ) {
				$before = $place[0];
				foreach ( [ 1, 2, 3 ] as $part ) {
					foreach ( [ 1, -1 ] as $way ) {
						$next          = $place;
						$next[ $part ] = 1 === $part ? $place[1] * ( 1 + $way * $steps[0] ) : $place[ $part ] + $way * $steps[ $part - 1 ];
						$next[0]       = self::fit( $model, $b, $next, $shape, $xs, $ys );
						if ( $next[0] > $place[0] ) {
							$place = $next;
							break;
						}
					}
				}
				if ( $place[0] <= $before ) {
					break;
				}
			}
			foreach ( $steps as $i => $step ) {
				$steps[ $i ] = $step / 2;
			}
		}
		return $place;
	}

	/**
	 * How well the second picture fits at this place, -1 to 1.
	 *
	 * @param float[]             $model The first picture at the points of the grid.
	 * @param array<string,mixed> $b     open().
	 * @param float[]             $place Place.
	 * @param float[]             $xs    Grid in the first picture.
	 * @param float[]             $ys    Grid in the first picture.
	 */
	private static function fit( array $model, array $b, array $place, float $shape, array $xs, array $ys ): float {
		[ $xs, $ys ] = self::moved( $place, $shape, $xs, $ys );
		$n           = 0;
		$sa          = 0.0;
		$sb          = 0.0;
		$aa          = 0.0;
		$bb          = 0.0;
		$ab          = 0.0;
		foreach ( self::sample( $b['grey'], $b['w'], $b['h'], $xs, $ys ) as $i => $value ) {
			if ( null === $value ) {
				continue;
			}
			$other = $model[ $i ];
			++$n;
			$sa += $other;
			$sb += $value;
			$aa += $other * $other;
			$bb += $value * $value;
			$ab += $other * $value;
		}
		if ( $n < 0.85 * count( $model ) ) {
			return -1.0;
		}
		$va = $aa - $sa * $sa / $n;
		$vb = $bb - $sb * $sb / $n;
		return $va < 4 * $n || $vb < 4 * $n ? -1.0 : ( $ab - $sa * $sb / $n ) / sqrt( $va * $vb );
	}

	/**
	 * @param float[] $place Place.
	 * @param float[] $xs    Grid in the first picture.
	 * @param float[] $ys    Grid in the first picture.
	 * @return array{0:float[],1:float[]} The same points in the second picture.
	 */
	private static function moved( array $place, float $shape, array $xs, array $ys ): array {
		foreach ( $xs as $i => $x ) {
			$xs[ $i ] = self::at( $place, $shape, $x, 0.5 )[0];
		}
		foreach ( $ys as $j => $y ) {
			$ys[ $j ] = self::at( $place, $shape, 0.5, $y )[1];
		}
		return [ $xs, $ys ];
	}

	/** @return float[] The middles of $n equal parts between two points. */
	private static function line( float $from, float $to, int $n ): array {
		$out = [];
		for ( $i = 0; $i < $n; $i++ ) {
			$out[] = $from + ( $to - $from ) * ( $i + 0.5 ) / $n;
		}
		return $out;
	}

	/**
	 * One channel at the points of a grid, between the pixels.
	 *
	 * @param array<int,int|float> $channel By row.
	 * @param float[]              $xs      0–1.
	 * @param float[]              $ys      0–1.
	 * @return array<int,float|null> By row; null = beside the picture.
	 */
	private static function sample( array $channel, int $w, int $h, array $xs, array $ys ): array {
		$columns = [];
		foreach ( $xs as $x ) {
			$x         = $x * $w - 0.5;
			$left      = (int) floor( $x );
			$columns[] = $x < -0.5 || $x > $w - 0.5 ? null : [ max( 0, $left ), min( $w - 1, $left + 1 ), $x - $left ];
		}
		$out = [];
		foreach ( $ys as $y ) {
			$y      = $y * $h - 0.5;
			$top    = (int) floor( $y );
			$beside = $y < -0.5 || $y > $h - 0.5;
			$share  = $y - $top;
			$upper  = max( 0, $top ) * $w;
			$lower  = min( $h - 1, $top + 1 ) * $w;
			foreach ( $columns as $column ) {
				if ( $beside || null === $column ) {
					$out[] = null;
					continue;
				}
				[ $a, $b, $part ] = $column;
				$above            = $channel[ $upper + $a ] + ( $channel[ $upper + $b ] - $channel[ $upper + $a ] ) * $part;
				$below            = $channel[ $lower + $a ] + ( $channel[ $lower + $b ] - $channel[ $lower + $a ] ) * $part;
				$out[]            = $above + ( $below - $above ) * $share;
			}
		}
		return $out;
	}

	/**
	 * The largest difference in colour, not in brightness, of a spot of 3 × 3 points. A tone over the whole picture does
	 * not count.
	 *
	 * @param array<string,mixed> $a     open().
	 * @param array<string,mixed> $b     open().
	 * @param float[]             $place Place.
	 */
	private static function tint( array $a, array $b, array $place ): float {
		$across      = 40;
		$down        = 30;
		$xs          = self::line( self::VIEW[0], self::VIEW[2], $across );
		$ys          = self::line( self::VIEW[1], self::VIEW[3], $down );
		[ $xt, $yt ] = self::moved( $place, self::shape( $a, $b ), $xs, $ys );
		$there       = [];
		$here        = [];
		foreach ( [ 'red', 'green', 'blue' ] as $channel ) {
			$here[ $channel ]  = self::sample( $a[ $channel ], $a['w'], $a['h'], $xs, $ys );
			$there[ $channel ] = self::sample( $b[ $channel ], $b['w'], $b['h'], $xt, $yt );
		}
		$out = 0.0;
		foreach ( [ 'red', 'blue' ] as $channel ) {
			$apart = [];
			$sum   = 0.0;
			$n     = 0;
			foreach ( $here[ $channel ] as $i => $value ) {
				if ( null === $value || null === $there[ $channel ][ $i ] ) {
					$apart[] = null;
					continue;
				}
				$apart[] = ( $value - $here['green'][ $i ] ) - ( $there[ $channel ][ $i ] - $there['green'][ $i ] );
				$sum    += end( $apart );
				++$n;
			}
			$mean = $sum / max( 1, $n );
			foreach ( $apart as $i => $value ) {
				$apart[ $i ] = null === $value ? 0.0 : $value - $mean;
			}
			for ( $y = 0; $y <= $down - 3; $y++ ) {
				for ( $x = 0; $x <= $across - 3; $x++ ) {
					$at  = $y * $across + $x;
					$out = max( $out, abs( $apart[ $at ] + $apart[ $at + 1 ] + $apart[ $at + 2 ] + $apart[ $at + $across ] + $apart[ $at + $across + 1 ] + $apart[ $at + $across + 2 ] + $apart[ $at + 2 * $across ] + $apart[ $at + 2 * $across + 1 ] + $apart[ $at + 2 * $across + 2 ] ) / 9 );
				}
			}
		}
		return $out;
	}
}
