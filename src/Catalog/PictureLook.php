<?php
/**
 * What a picture looks like, in a few kilobytes, so that both platforms can be compared without downloading anything
 * again (pure functions, needs GD). PictureMatch tells whether two of them show the same photo.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class PictureLook {

	const CELLS = 14;

	const SAMPLE = 224;

	/** Cạnh dài của bản thu nhỏ cho PictureMatch. */
	const THUMB = 96;

	/** Viền coi là nền khi lệch màu góc ảnh không quá mức này. */
	const BORDER = 14;

	/** Trung bình các ô được lệch tới mức này (thang 0–255)... */
	const MAX_MEAN = 5.0;

	/** ...và các ô lệch nhất tới mức này. */
	const MAX_PEAK = 22.0;

	const PEAK_CELLS = 5;

	/** Mép ảnh sáng từ mức này, không ngả màu quá WHITE_TINT và chiếm từ WHITE_EDGE quanh ảnh thì là nền trắng. */
	const WHITE      = 240;
	const WHITE_TINT = 8;
	const WHITE_EDGE = 0.9;

	/** Món hàng nhỏ hơn chừng này so với ảnh nền trắng thì không phóng lên: sẽ mờ. */
	const WHITE_PART = 0.2;

	/** Tỷ lệ rộng/cao của phần có hình được lệch tới mức này. */
	const MAX_SHAPE = 0.06;

	/**
	 * @return array{w:int,h:int,whole:string,centre:string,shape:float,thumb:string,key:string}|null null when the picture
	 *         cannot be read. whole = without its plain border, centre = the middle square; both base64 of CELLS × CELLS × RGB;
	 *         thumb = base64 of a small JPG, key = its fingerprint.
	 */
	public static function of( string $bytes ): ?array {
		$info = Picture::info( $bytes );
		if ( ! $info || ! Picture::available() ) {
			return null;
		}
		Picture::need_memory( 2 * $info[0] * $info[1] );
		$picture = Picture::read( $bytes, Picture::orientation( $bytes, (int) $info[2] ) );
		if ( ! $picture ) {
			return null;
		}
		$width  = imagesx( $picture );
		$height = imagesy( $picture );
		$scale  = min( 1.0, self::SAMPLE / max( $width, $height ) );
		$w      = max( 1, (int) round( $width * $scale ) );
		$h      = max( 1, (int) round( $height * $scale ) );
		$small  = Picture::canvas( $w, $h, [ 255, 255, 255 ] );
		imagecopyresampled( $small, $picture, 0, 0, 0, 0, $w, $h, $width, $height );
		unset( $picture );

		[ $left, $top, $right, $bottom ] = self::inside( $small, $w, $h );
		$side                            = min( $w, $h );
		$thumb                           = self::thumb( $small, $w, $h );
		return [
			'w'      => $width,
			'h'      => $height,
			'whole'  => self::cells( $small, $left, $top, $right - $left + 1, $bottom - $top + 1 ),
			'centre' => self::cells( $small, intdiv( $w - $side, 2 ), intdiv( $h - $side, 2 ), $side, $side ),
			'shape'  => round( ( $right - $left + 1 ) / ( $bottom - $top + 1 ), 4 ),
			'thumb'  => $thumb,
			'key'    => md5( $thumb ),
		];
	}

	/**
	 * @param resource $picture Small picture.
	 */
	private static function thumb( $picture, int $width, int $height ): string {
		$scale = min( 1.0, self::THUMB / max( $width, $height ) );
		$w     = max( 1, (int) round( $width * $scale ) );
		$h     = max( 1, (int) round( $height * $scale ) );
		$small = Picture::canvas( $w, $h, [ 255, 255, 255 ] );
		imagecopyresampled( $small, $picture, 0, 0, 0, 0, $w, $h, $width, $height );
		ob_start();
		imagejpeg( $small, null, 92 );
		return base64_encode( (string) ob_get_clean() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- dữ liệu nhị phân trong cột chữ.
	}

	/**
	 * Is it a product on a white background, and where in the picture is it?
	 *
	 * @param array<string,mixed> $look of().
	 * @return array{0:float,1:float,2:float,3:float,4:int,5:float}|null Left, top, width and height of the product in percent of
	 *         the picture (top 0 = it runs out of the picture there), how much the background is darker than white, width /
	 *         height of the picture. null = no white background.
	 */
	public static function white( array $look ): ?array {
		$bytes = (string) base64_decode( (string) ( $look['thumb'] ?? '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see thumb().
		$small = '' !== $bytes ? @imagecreatefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dữ liệu hỏng thì trả false kèm cảnh báo.
		if ( ! $small ) {
			return null;
		}
		$w     = imagesx( $small );
		$h     = imagesy( $small );
		$edge  = 0;
		$light = [];
		$box   = [ $w, $h, -1, -1 ];
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$colour = imagecolorat( $small, $x, $y );
				$parts  = [ $colour >> 16 & 255, $colour >> 8 & 255, $colour & 255 ];
				$tint   = max( $parts ) - min( $parts );
				if ( 0 === $x || 0 === $y || $w - 1 === $x || $h - 1 === $y ) {
					++$edge;
					if ( min( $parts ) >= self::WHITE && $tint <= self::WHITE_TINT ) {
						$light[] = min( $parts );
					}
				}
				// Ảnh nhỏ nén JPG lem nhẹ quanh chỗ đậm màu: chỉ tính chỗ tối hẳn đi hoặc có màu rõ.
				if ( 0.299 * $parts[0] + 0.587 * $parts[1] + 0.114 * $parts[2] < self::WHITE - self::BORDER || $tint > 3 * self::BORDER ) {
					$box = [ min( $box[0], $x ), min( $box[1], $y ), max( $box[2], $x ), max( $box[3], $y ) ];
				}
			}
		}
		$wide = $box[2] - $box[0] + 1;
		$high = $box[3] - $box[1] + 1;
		if ( count( $light ) < self::WHITE_EDGE * $edge || max( $wide / $w, $high / $h ) < self::WHITE_PART ) {
			return null;
		}
		sort( $light );
		return [
			round( 100 * $box[0] / $w, 2 ),
			round( 100 * $box[1] / $h, 2 ),
			round( 100 * $wide / $w, 2 ),
			round( 100 * $high / $h, 2 ),
			255 - $light[ intdiv( count( $light ), 2 ) ],
			round( $look['w'] / $look['h'], 4 ),
		];
	}

	/**
	 * The part of the picture inside its plain border. A picture that was given a border may have two of them, one inside
	 * the other: its own background and the new one.
	 *
	 * @param resource $picture Small picture.
	 * @return array{0:int,1:int,2:int,3:int} Left, top, right, bottom.
	 */
	private static function inside( $picture, int $width, int $height ): array {
		$box = [ 0, 0, $width - 1, $height - 1 ];
		for ( $round = 0; $round < 3; $round++ ) {
			$less = self::trim( $picture, $box );
			if ( $less === $box ) {
				break;
			}
			$box = $less;
		}
		return $box;
	}

	/**
	 * @param resource                      $picture Small picture.
	 * @param array{0:int,1:int,2:int,3:int} $box     Left, top, right, bottom of the part to look at.
	 * @return array{0:int,1:int,2:int,3:int} The same without the border in the colour of its first corner.
	 */
	private static function trim( $picture, array $box ): array {
		$corner = imagecolorat( $picture, $box[0], $box[1] );
		$out    = [ $box[2] + 1, $box[3] + 1, -1, -1 ];
		for ( $y = $box[1]; $y <= $box[3]; $y++ ) {
			for ( $x = $box[0]; $x <= $box[2]; $x++ ) {
				$colour = imagecolorat( $picture, $x, $y );
				if ( abs( ( $colour >> 16 & 255 ) - ( $corner >> 16 & 255 ) ) > self::BORDER || abs( ( $colour >> 8 & 255 ) - ( $corner >> 8 & 255 ) ) > self::BORDER || abs( ( $colour & 255 ) - ( $corner & 255 ) ) > self::BORDER ) {
					$out = [ min( $out[0], $x ), min( $out[1], $y ), max( $out[2], $x ), max( $out[3], $y ) ];
				}
			}
		}
		// Ảnh một màu, hoặc phần có hình quá nhỏ để so: giữ nguyên.
		return $out[2] - $out[0] < 8 || $out[3] - $out[1] < 8 ? $box : $out;
	}

	/**
	 * @param resource $picture Small picture.
	 */
	private static function cells( $picture, int $x, int $y, int $width, int $height ): string {
		$grid = Picture::canvas( self::CELLS, self::CELLS, [ 255, 255, 255 ] );
		imagecopyresampled( $grid, $picture, 0, 0, $x, $y, self::CELLS, self::CELLS, $width, $height );
		$out = '';
		for ( $row = 0; $row < self::CELLS; $row++ ) {
			for ( $column = 0; $column < self::CELLS; $column++ ) {
				$colour = imagecolorat( $grid, $column, $row );
				$out   .= chr( $colour >> 16 & 255 ) . chr( $colour >> 8 & 255 ) . chr( $colour & 255 );
			}
		}
		return base64_encode( $out ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- dữ liệu nhị phân trong cột chữ.
	}

	/**
	 * How far apart two pictures look as a whole, 0 = the same. A small stone of another colour goes unnoticed here: ask
	 * PictureMatch whether they show the same photo.
	 *
	 * @param array<string,mixed> $a of().
	 * @param array<string,mixed> $b of().
	 * @return float|null null = customers see two different pictures.
	 */
	public static function apart( array $a, array $b ): ?float {
		$out = null;
		foreach ( [ 'whole', 'centre' ] as $part ) {
			if ( 'whole' === $part && abs( log( max( 0.01, (float) $a['shape'] ) / max( 0.01, (float) $b['shape'] ) ) ) > self::MAX_SHAPE ) {
				continue;
			}
			[ $mean, $peak ] = self::distance( (string) $a[ $part ], (string) $b[ $part ] );
			if ( $mean <= self::MAX_MEAN && $peak <= self::MAX_PEAK ) {
				$out = null === $out ? $mean : min( $out, $mean );
			}
		}
		return $out;
	}

	/**
	 * Certainly two different pictures, even if one was edited a little.
	 *
	 * @param array<string,mixed> $a of().
	 * @param array<string,mixed> $b of().
	 */
	public static function clash( array $a, array $b ): bool {
		return min( self::distance( (string) $a['whole'], (string) $b['whole'] )[0], self::distance( (string) $a['centre'], (string) $b['centre'] )[0] ) > 4 * self::MAX_MEAN;
	}

	/**
	 * @return array{0:float,1:float} Mean difference of the cells, and of the PEAK_CELLS that differ most.
	 */
	public static function distance( string $a, string $b ): array {
		$a = (string) base64_decode( $a, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see cells().
		$b = (string) base64_decode( $b, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see cells().
		$n = 3 * self::CELLS * self::CELLS;
		if ( strlen( $a ) !== $n || strlen( $b ) !== $n ) {
			return [ 255.0, 255.0 ];
		}
		$cells = [];
		for ( $i = 0; $i < $n; $i += 3 ) {
			$cells[] = max( abs( ord( $a[ $i ] ) - ord( $b[ $i ] ) ), abs( ord( $a[ $i + 1 ] ) - ord( $b[ $i + 1 ] ) ), abs( ord( $a[ $i + 2 ] ) - ord( $b[ $i + 2 ] ) ) );
		}
		rsort( $cells );
		return [ array_sum( $cells ) / count( $cells ), array_sum( array_slice( $cells, 0, self::PEAK_CELLS ) ) / self::PEAK_CELLS ];
	}
}
