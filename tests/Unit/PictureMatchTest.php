<?php
/**
 * The shop puts its photos in a frame before they go to Shopee, and takes every stone in the same box from the same side.
 * The first must be recognised as the same photo, the second must not. The pictures here are drawn, but built the way the
 * shop's own are: a tall photo, cut to a square and set in a cream frame with a logo, small print and a dark foot.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\PictureLook;
use Opalina\ShopeeSync\Catalog\PictureMatch;
use PHPUnit\Framework\TestCase;

final class PictureMatchTest extends TestCase {

	const GARNET   = [ 150, 20, 40 ];
	const AMETHYST = [ 110, 50, 160 ];
	const CITRINE  = [ 225, 170, 40 ];

	protected function setUp(): void {
		if ( ! Picture::available() ) {
			$this->markTestSkipped( 'Cần GD.' );
		}
		PictureMatch::forget();
	}

	/**
	 * A photo: soft light, a box, folds of cloth, a pair of earrings.
	 *
	 * @param int   $scene Another number is another place and light.
	 * @param int[] $stone Colour of the stones.
	 * @param float $low   Where the stones are, 0–1 from the top.
	 * @return resource
	 */
	private static function photo( int $scene, array $stone, float $low = 0.45, int $w = 640, int $h = 960 ) {
		mt_srand( $scene );
		$picture = imagecreatetruecolor( $w, $h );
		$light   = [ mt_rand( 150, 220 ), mt_rand( 140, 200 ), mt_rand( 130, 190 ) ];
		for ( $y = 0; $y < $h; $y++ ) {
			$fall = 0.75 + 0.25 * cos( $y / $h * ( 2 + $scene % 5 ) );
			imageline( $picture, 0, $y, $w, $y, imagecolorallocate( $picture, (int) ( $light[0] * $fall ), (int) ( $light[1] * $fall ), (int) ( $light[2] * $fall ) ) );
		}
		for ( $i = 0; $i < 14; $i++ ) {
			$shade = mt_rand( -45, 35 );
			imagefilledellipse( $picture, mt_rand( 0, $w ), mt_rand( 0, $h ), mt_rand( 80, 340 ), mt_rand( 60, 300 ), imagecolorallocate( $picture, max( 0, min( 255, $light[0] + $shade ) ), max( 0, min( 255, $light[1] + $shade ) ), max( 0, min( 255, $light[2] + $shade ) ) ) );
		}
		$silver = imagecolorallocate( $picture, 205, 207, 212 );
		$colour = imagecolorallocate( $picture, $stone[0], $stone[1], $stone[2] );
		foreach ( [ 0.43, 0.57 ] as $x ) {
			imagefilledellipse( $picture, (int) ( $x * $w ), (int) ( $low * $h ), 78, 78, $silver );
			imagefilledellipse( $picture, (int) ( $x * $w ), (int) ( $low * $h ), 60, 60, $colour );
		}
		mt_srand();
		return $picture;
	}

	/**
	 * What the shop makes of a photo for Shopee.
	 *
	 * @param resource $photo Tall photo.
	 * @return resource
	 */
	private static function framed( $photo, float $top = 0.18 ) {
		$out   = imagecreatetruecolor( 1000, 1000 );
		$cream = imagecolorallocate( $out, 246, 232, 208 );
		$gold  = imagecolorallocate( $out, 190, 160, 100 );
		$navy  = imagecolorallocate( $out, 22, 34, 60 );
		$ink   = imagecolorallocate( $out, 90, 60, 40 );
		imagefill( $out, 0, 0, $cream );
		imagefilledrectangle( $out, 0, 930, 1000, 1000, $navy );
		imagefilledrectangle( $out, 26, 92, 974, 974, $gold );
		$w = imagesx( $photo );
		imagecopyresampled( $out, $photo, 30, 96, 0, (int) ( $top * imagesy( $photo ) ), 940, 874, $w, (int) ( $w * 874 / 940 ) );
		imagestring( $out, 5, 440, 40, 'O P A L I N A', $ink );
		foreach ( [ 110, 400, 700 ] as $x ) {
			imagefilledellipse( $out, $x, 920, 50, 50, $navy );
			imagestring( $out, 5, $x + 34, 912, 'ANH THAT 100%', $navy );
		}
		return $out;
	}

	/** @param resource $picture Picture. */
	private static function look( $picture, int $quality = 88 ): array {
		ob_start();
		imagejpeg( $picture, null, $quality );
		return (array) PictureLook::of( (string) ob_get_clean() );
	}

	public function test_a_framed_photo_is_the_same_photo(): void {
		foreach ( range( 1, 6 ) as $scene ) {
			$photo = self::photo( $scene, self::GARNET );
			$match = PictureMatch::compare( self::look( self::framed( $photo ), 80 ), self::look( $photo ) );
			$this->assertIsArray( $match, 'Cảnh ' . $scene );
			$this->assertTrue( $match['frame'], 'Người mua thấy hai tấm khác nhau.' );
		}
	}

	/** Shop hay chỉnh màu viên đá cho nổi trước khi đăng Shopee: vẫn là một ảnh. */
	public function test_a_retouched_stone_is_the_same_photo(): void {
		foreach ( [ 3, 4, 6 ] as $scene ) {
			$bright = self::look( self::framed( self::photo( $scene, [ 168, 22, 42 ] ) ), 80 );
			$this->assertIsArray( PictureMatch::compare( $bright, self::look( self::photo( $scene, self::GARNET ) ) ), 'Cảnh ' . $scene );
		}
	}

	/** Cùng hộp, cùng góc chụp, khác viên đá: là ảnh của món khác. */
	public function test_another_stone_in_the_same_setting_is_another_photo(): void {
		foreach ( [ 0.45, 0.66 ] as $low ) {
			$photo  = self::photo( 3, self::GARNET, $low );
			$plain  = self::look( $photo );
			$framed = self::look( self::framed( $photo ) );
			foreach ( [ self::AMETHYST, self::CITRINE, [ 235, 238, 240 ], [ 60, 150, 200 ] ] as $stone ) {
				$photo = self::photo( 3, $stone, $low );
				$other = self::look( $photo );
				$this->assertFalse( PictureMatch::compare( $plain, $other ), 'Không khung ' . implode( ',', $stone ) );
				$this->assertFalse( PictureMatch::compare( $framed, $other ), 'Một bên có khung ' . implode( ',', $stone ) );
				$this->assertFalse( PictureMatch::compare( $framed, self::look( self::framed( $photo ) ) ), 'Cả hai có khung ' . implode( ',', $stone ) );
			}
		}
	}

	public function test_other_scenes_are_other_photos(): void {
		$looks = [];
		foreach ( range( 1, 6 ) as $scene ) {
			$looks[] = self::look( self::framed( self::photo( $scene, self::GARNET ) ) );
		}
		foreach ( $looks as $i => $look ) {
			foreach ( array_slice( $looks, $i + 1 ) as $other ) {
				$this->assertFalse( PictureMatch::compare( $look, $other ), 'Chung khung nhưng khác ảnh.' );
			}
		}
	}

	public function test_a_copy_without_a_frame_looks_the_same(): void {
		$photo = self::photo( 2, self::CITRINE );
		$own   = self::look( $photo );
		$this->assertSame( [ 1.0, false ], array_values( (array) PictureMatch::compare( $own, $own ) ) );
		$match = PictureMatch::compare( self::look( imagescale( $photo, 400 ), 60 ), $own );
		$this->assertSame( false, $match['frame'] ?? null, 'Nén và thu nhỏ.' );
		ob_start();
		imagejpeg( $photo );
		$match = PictureMatch::compare( (array) PictureLook::of( Picture::fit( (string) ob_get_clean() )[0] ), $own );
		$this->assertSame( false, $match['frame'] ?? null, 'Plugin thêm nền cho đủ khung vuông.' );
	}

	/** Bảng chữ trên nền trắng gần như không có gì để dò: chỉ nhận khi y hệt. */
	public function test_a_plain_picture_is_only_the_same_when_it_is_identical(): void {
		$sheet = static function ( int $lines ) {
			$out = imagecreatetruecolor( 800, 800 );
			imagefill( $out, 0, 0, imagecolorallocate( $out, 255, 255, 255 ) );
			for ( $i = 0; $i < $lines; $i++ ) {
				imagestring( $out, 5, 60, 40 + 14 * $i, 'Bang size nhan', imagecolorallocate( $out, 20, 20, 20 ) );
			}
			return $out;
		};
		$this->assertIsArray( PictureMatch::compare( self::look( $sheet( 6 ), 92 ), self::look( $sheet( 6 ), 88 ) ) );
		$this->assertFalse( PictureMatch::compare( self::look( $sheet( 6 ) ), self::look( self::photo( 1, self::GARNET ) ) ) );
	}
}
