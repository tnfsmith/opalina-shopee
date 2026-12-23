<?php
/**
 * Pictures sent to Shopee: always in shape, never cropped, never too heavy. And: which pictures are the same one.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\PictureLook;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class PictureTest extends TestCase {

	protected function setUp(): void {
		if ( ! Picture::available() ) {
			$this->markTestSkipped( 'Cần GD.' );
		}
	}

	/**
	 * A drawn pendant on a plain background.
	 *
	 * @param int[] $back  Background.
	 * @param int[] $stone Colour of the stone.
	 * @return resource
	 */
	private static function draw( int $width, int $height, array $back = [ 240, 236, 230 ], array $stone = [ 150, 20, 40 ], int $kind = 0 ) {
		$picture = imagecreatetruecolor( $width, $height );
		imagefill( $picture, 0, 0, imagecolorallocate( $picture, $back[0], $back[1], $back[2] ) );
		$side   = min( $width, $height );
		$silver = imagecolorallocate( $picture, 170, 172, 178 );
		$colour = imagecolorallocate( $picture, $stone[0], $stone[1], $stone[2] );
		$x      = intdiv( $width, 2 );
		$y      = intdiv( $height, 2 );
		if ( 0 === $kind ) {
			imagefilledellipse( $picture, $x, $y, (int) ( 0.7 * $side ), (int) ( 0.7 * $side ), $silver );
			imagefilledellipse( $picture, $x, $y, (int) ( 0.45 * $side ), (int) ( 0.45 * $side ), $colour );
		} else {
			imagefilledrectangle( $picture, (int) ( $x - 0.4 * $side ), (int) ( $y - 0.1 * $side ), (int) ( $x + 0.4 * $side ), (int) ( $y + 0.1 * $side ), $silver );
			imagefilledellipse( $picture, (int) ( $x - 0.2 * $side ), $y, (int) ( 0.3 * $side ), (int) ( 0.3 * $side ), $colour );
		}
		return $picture;
	}

	/** @param resource $picture Picture. */
	private static function jpeg( $picture, int $quality = 90 ): string {
		ob_start();
		imagejpeg( $picture, null, $quality );
		return (string) ob_get_clean();
	}

	/** @param resource $picture Picture. */
	private static function png( $picture ): string {
		ob_start();
		imagepng( $picture );
		return (string) ob_get_clean();
	}

	/**
	 * @return int[]
	 */
	private static function colour( string $bytes, int $x, int $y ): array {
		$colour = imagecolorat( imagecreatefromstring( $bytes ), $x, $y );
		return [ $colour >> 16 & 255, $colour >> 8 & 255, $colour & 255 ];
	}

	/**
	 * @param int[] $wanted Colour.
	 * @param int[] $found  Colour.
	 */
	private function assertColour( array $wanted, array $found, string $what = '' ): void {
		foreach ( $wanted as $i => $value ) {
			$this->assertEqualsWithDelta( $value, $found[ $i ], 8, $what . ' ' . implode( ',', $found ) );
		}
	}

	public function test_a_picture_that_is_right_is_not_touched(): void {
		$bytes = self::jpeg( self::draw( 1200, 1200 ) );
		$this->assertSame( [ $bytes, 'image/jpeg' ], Picture::fit( $bytes ) );
		$png = self::png( self::draw( 1100, 1100 ) );
		$this->assertSame( [ $png, 'image/png' ], Picture::fit( $png ) );
	}

	public function test_a_long_picture_gets_a_background_and_loses_nothing(): void {
		[ $bytes, $mime ] = Picture::fit( self::jpeg( self::draw( 1500, 1000 ) ) );
		$this->assertSame( 'image/jpeg', $mime );
		$this->assertSame( [ 1500, 1500 ], array_slice( getimagesizefromstring( $bytes ), 0, 2 ) );
		// Nền thêm vào cùng màu nền ảnh, món hàng vẫn ở giữa và đủ bề ngang.
		$this->assertColour( [ 240, 236, 230 ], self::colour( $bytes, 5, 5 ), 'nền' );
		$this->assertColour( [ 150, 20, 40 ], self::colour( $bytes, 750, 750 ), 'đá' );
		$this->assertColour( [ 170, 172, 178 ], self::colour( $bytes, 750, 420 ), 'viền bạc' );
	}

	public function test_a_huge_picture_becomes_smaller_and_light(): void {
		$picture = imagecreatetruecolor( 2600, 2600 );
		mt_srand( 5 );
		for ( $i = 0; $i < 60000; $i++ ) { // Ảnh nhiều chi tiết thì tệp nặng.
			$x = mt_rand( 0, 2599 );
			$y = mt_rand( 0, 2599 );
			imagefilledrectangle( $picture, $x, $y, $x + 9, $y + 9, mt_rand( 0, 0xFFFFFF ) );
		}
		$heavy = self::jpeg( $picture, 100 );
		unset( $picture );
		ini_set( 'memory_limit', '256M' ); // WordPress cũng nâng lên mức này khi xử lý ảnh.
		$this->assertGreaterThan( Picture::MAX_BYTES, strlen( $heavy ) );
		[ $bytes ] = Picture::fit( $heavy );
		$size      = getimagesizefromstring( $bytes );
		$this->assertLessThanOrEqual( Picture::MAX_BYTES, strlen( $bytes ) );
		$this->assertLessThanOrEqual( Picture::MAX_SIDE, $size[0] );
		$this->assertGreaterThanOrEqual( Picture::GOOD_SIDE, $size[0] );
		$this->assertSame( $size[0], $size[1] );
	}

	public function test_transparent_parts_become_white(): void {
		$picture = imagecreatetruecolor( 1100, 1100 );
		imagealphablending( $picture, false );
		imagesavealpha( $picture, true );
		imagefill( $picture, 0, 0, imagecolorallocatealpha( $picture, 0, 0, 0, 127 ) );
		imagefilledellipse( $picture, 550, 550, 600, 600, imagecolorallocatealpha( $picture, 20, 120, 60, 0 ) );
		[ $bytes, $mime ] = Picture::fit( self::png( $picture ) );
		$this->assertSame( 'image/jpeg', $mime );
		$this->assertColour( [ 255, 255, 255 ], self::colour( $bytes, 10, 10 ) );
		$this->assertColour( [ 20, 120, 60 ], self::colour( $bytes, 550, 550 ) );
	}

	/** Ảnh chụp dọc bằng điện thoại: điểm ảnh nằm ngang, kèm ghi chú "xoay 90 độ". */
	public function test_a_turned_photo_is_put_upright(): void {
		$picture = self::draw( 1400, 1050 );
		imagefilledrectangle( $picture, 0, 0, 200, 1049, imagecolorallocate( $picture, 10, 60, 200 ) ); // Cạnh trái, sau khi xoay phải là cạnh trên.
		$plain  = self::jpeg( $picture );
		$tiff   = "II*\0" . pack( 'V', 8 ) . pack( 'v', 1 ) . pack( 'vvVV', 0x0112, 3, 1, 6 ) . pack( 'V', 0 );
		$block  = "Exif\0\0" . $tiff;
		$turned = substr( $plain, 0, 2 ) . "\xFF\xE1" . pack( 'n', strlen( $block ) + 2 ) . $block . substr( $plain, 2 );
		$this->assertSame( 6, Picture::orientation( $turned, IMAGETYPE_JPEG ) );
		[ $bytes ] = Picture::fit( $turned );
		$this->assertSame( [ 1400, 1400 ], array_slice( getimagesizefromstring( $bytes ), 0, 2 ) );
		$this->assertColour( [ 10, 60, 200 ], self::colour( $bytes, 700, 60 ), 'cạnh trên' );
		$this->assertColour( [ 240, 236, 230 ], self::colour( $bytes, 700, 1380 ), 'cạnh dưới' );
	}

	public function test_a_tiny_picture_is_refused_with_its_size(): void {
		$this->assertSame( [ Picture::TINY, Picture::SMALL, '' ], [ Picture::grade( 400, 300 ), Picture::grade( 800, 600 ), Picture::grade( 1024, 700 ) ] );
		$this->expectException( SyncException::class );
		$this->expectExceptionMessage( '400×300' );
		Picture::fit( self::jpeg( self::draw( 400, 300 ) ) );
	}

	public function test_what_is_no_picture_is_left_to_wordpress(): void {
		$this->assertSame( [ 'không phải ảnh', '' ], Picture::fit( 'không phải ảnh' ) );
	}

	public function test_the_tall_frame(): void {
		[ $bytes ] = Picture::fit( self::jpeg( self::draw( 1200, 1200 ) ), Picture::TALL );
		$this->assertSame( [ 1200, 1600 ], array_slice( getimagesizefromstring( $bytes ), 0, 2 ) );
	}

	/** Cùng một ảnh sau khi Shopee nén, thu nhỏ, hoặc plugin thêm nền vẫn phải nhận ra. */
	public function test_the_same_picture_is_recognised(): void {
		$picture = self::draw( 1500, 1000 );
		$own     = PictureLook::of( self::jpeg( $picture ) );
		$small   = imagescale( $picture, 700 );
		$framed  = Picture::fit( self::jpeg( $picture ) )[0];
		$copies  = [
			'nén mạnh' => self::jpeg( $picture, 55 ),
			'thu nhỏ'  => self::jpeg( $small ),
			'thêm nền' => $framed,
			'nền, nhỏ' => self::jpeg( imagescale( imagecreatefromstring( $framed ), 640 ), 75 ),
		];
		foreach ( $copies as $what => $bytes ) {
			$look = PictureLook::of( $bytes );
			$this->assertNotNull( PictureLook::apart( $own, $look ), $what );
			$this->assertFalse( PictureLook::clash( $own, $look ), $what );
		}
	}

	public function test_different_pictures_are_not_taken_for_one(): void {
		$own = PictureLook::of( self::jpeg( self::draw( 1200, 1200 ) ) );
		foreach ( [
			'đá màu khác'  => self::draw( 1200, 1200, [ 240, 236, 230 ], [ 110, 60, 170 ] ),
			'món khác'     => self::draw( 1200, 1200, [ 240, 236, 230 ], [ 150, 20, 40 ], 1 ),
			'nền tối'      => self::draw( 1200, 1200, [ 30, 30, 34 ] ),
		] as $what => $other ) {
			$this->assertNull( PictureLook::apart( $own, PictureLook::of( self::jpeg( $other ) ) ), $what );
		}
		$this->assertTrue( PictureLook::clash( $own, PictureLook::of( self::jpeg( self::draw( 1200, 1200, [ 30, 30, 34 ], [ 20, 200, 90 ], 1 ) ) ) ) );
		$this->assertNull( PictureLook::of( 'không phải ảnh' ) );
	}
}
