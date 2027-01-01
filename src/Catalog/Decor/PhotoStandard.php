<?php
/**
 * What a finished picture has to look like before it is taken: measured, so that the answer is the same whoever or whatever
 * made the picture. Shadow, silver, prongs and stone colour are for the eye of the owner, see docs/trang-tri/QUY-TAC-ANH-SAN-PHAM.md.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class PhotoStandard {

	/** Cạnh của mọi tấm, px. */
	const SIDE = 2000;

	/** Chỗ của logo: tệp mẫu, x, y, rộng, cao. Cắt từ mẫu chuẩn T75. */
	const LOGOS = [
		'giua' => [ 'logo-giua.png', 786, 50, 428, 320 ],
		'goc'  => [ 'logo-goc.png', 1640, 50, 280, 210 ],
	];

	/** Tấm nào có logo ở đâu. Tấm 02 (người đeo), 08 (gói quà) không có logo và nền trắng; 10 là bảng size. */
	const SLOTS = [
		1 => 'giua',
		3 => 'goc',
		4 => 'goc',
		5 => 'goc',
		6 => 'goc',
		7 => 'goc',
		9 => 'goc',
	];

	/** Lệch tối đa so với logo mẫu, thang 0–255. 51 bộ đã duyệt lệch dưới 0,1; ảnh cũ lệch từ 11,8 trở lên. */
	const LOGO_MOST = 6.0;

	/** Phần viền ảnh phải trắng, và sáng từ mức nào thì gọi là trắng. */
	const WHITE_LEAST = 0.75;
	const WHITE_FROM  = 244;

	/** Độ rộng khi so logo, px. */
	const SMALL = 56;

	/**
	 * @param int $slot Number of the picture, one of ReadySet::SLOTS.
	 * @throws SyncException When it does not meet the standard.
	 */
	public static function check( string $bytes, int $slot ): void {
		if ( $slot > ReadySet::NEED ) {
			return;
		}
		$info = Picture::info( $bytes );
		if ( ! $info || self::SIDE !== (int) $info[0] || self::SIDE !== (int) $info[1] ) {
			throw new SyncException( 'Chưa đúng chuẩn: ảnh phải đúng ' . self::SIDE . ' × ' . self::SIDE . ' px.' );
		}
		$place = self::SLOTS[ $slot ] ?? '';
		if ( '' === $place || ! Picture::available() ) {
			return;
		}
		Picture::need_memory( self::SIDE * self::SIDE );
		$picture = Picture::read( $bytes );
		if ( ! $picture ) {
			throw new SyncException( 'Không mở được ảnh.' );
		}
		if ( self::logo( $picture, $place ) > self::LOGO_MOST ) {
			throw new SyncException( 'Chưa đúng chuẩn: logo Opalina ở ' . ( 'giua' === $place ? 'giữa phía trên' : 'góc trên bên phải' ) . ' bị thiếu, lệch chỗ hoặc không phải logo gốc.' );
		}
		if ( self::white( $picture ) < self::WHITE_LEAST ) {
			throw new SyncException( 'Chưa đúng chuẩn: tấm này phải có nền trắng.' );
		}
	}

	/**
	 * How far the place of the logo is from the real one, 0 = the same.
	 *
	 * @param resource $picture 2000 × 2000.
	 * @param string   $place   One of LOGOS.
	 */
	public static function logo( $picture, string $place ): float {
		[ $file, $x, $y, $width, $height ] = self::LOGOS[ $place ];

		$logo = imagecreatefromstring( (string) file_get_contents( dirname( __DIR__, 3 ) . '/assets/chuan/' . $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tệp đi kèm plugin.
		$want = self::grey( $logo, 0, 0, $width, $height );
		$sum  = 0;
		foreach ( self::grey( $picture, $x, $y, $width, $height ) as $i => $value ) {
			$sum += abs( $value - $want[ $i ] );
		}
		return $sum / count( $want );
	}

	/**
	 * @param resource $picture Picture.
	 * @return float[] Brightness of a part of it, made small.
	 */
	private static function grey( $picture, int $x, int $y, int $width, int $height ): array {
		$high  = (int) round( self::SMALL * $height / $width );
		$small = Picture::canvas( self::SMALL, $high, [ 255, 255, 255 ] );
		imagecopyresampled( $small, $picture, 0, 0, $x, $y, self::SMALL, $high, $width, $height );
		$out = [];
		for ( $row = 0; $row < $high; $row++ ) {
			for ( $column = 0; $column < self::SMALL; $column++ ) {
				$colour = imagecolorat( $small, $column, $row );
				$out[]  = 0.299 * ( ( $colour >> 16 ) & 255 ) + 0.587 * ( ( $colour >> 8 ) & 255 ) + 0.114 * ( $colour & 255 );
			}
		}
		return $out;
	}

	/**
	 * Part of the edge that is white.
	 *
	 * @param resource $picture Picture.
	 */
	public static function white( $picture ): float {
		$side  = 100;
		$small = Picture::canvas( $side, $side, [ 255, 255, 255 ] );
		imagecopyresampled( $small, $picture, 0, 0, 0, 0, $side, $side, imagesx( $picture ), imagesy( $picture ) );
		$white = 0;
		$all   = 0;
		for ( $i = 0; $i < $side; $i++ ) {
			foreach ( [ [ $i, 0 ], [ $i, $side - 1 ], [ 0, $i ], [ $side - 1, $i ] ] as [ $x, $y ] ) {
				$colour = imagecolorat( $small, $x, $y );
				$white += min( ( $colour >> 16 ) & 255, ( $colour >> 8 ) & 255, $colour & 255 ) >= self::WHITE_FROM ? 1 : 0;
				++$all;
			}
		}
		return $white / $all;
	}
}
