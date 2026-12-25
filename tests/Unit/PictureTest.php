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

	/** Shopee giữ mức nén và độ màu của tệp nhận được, nên gửi mức cao nhất còn dưới 2 MB. */
	public function test_a_picture_is_as_sharp_as_the_limit_allows(): void {
		$picture = self::draw( 2000, 2000 );
		$line    = imagecolorallocate( $picture, 210, 30, 40 );
		imageline( $picture, 100, 101, 1900, 101, $line );
		mt_srand( 7 ); // Vân đá, ánh bạc: ảnh trơn thì mức nén nào cũng nặng như nhau.
		for ( $i = 0; $i < 4000; $i++ ) {
			$x = mt_rand( 0, 1990 );
			$y = mt_rand( 300, 1990 );
			imagefilledrectangle( $picture, $x, $y, $x + mt_rand( 2, 9 ), $y + mt_rand( 2, 9 ), imagecolorallocate( $picture, mt_rand( 120, 250 ), mt_rand( 120, 250 ), mt_rand( 120, 250 ) ) );
		}
		$best = Picture::jpeg( $picture );
		$this->assertSame( [ 2000, 2000, IMAGETYPE_JPEG ], array_slice( getimagesizefromstring( $best ), 0, 3 ) );
		$this->assertColour( [ 240, 236, 230 ], self::colour( $best, 20, 20 ) );
		if ( class_exists( 'Imagick' ) ) {
			$this->assertStringContainsString( "\x07\xD0\x07\xD0\x03\x01\x11", $best, 'Đủ màu: 4:4:4.' );
			$this->assertColour( [ 210, 30, 40 ], self::colour( $best, 1000, 101 ), 'nét mảnh 1 px giữ đúng màu' );
		} else {
			$this->assertSame( self::jpeg( $picture, 98 ), $best );
		}
		$this->assertLessThanOrEqual( Picture::MAX_BYTES, strlen( $best ) );
		$light = Picture::lighter( $best );
		$this->assertLessThan( strlen( $best ), strlen( $light ), 'Bản cho website nhẹ hơn.' );
		$this->assertSame( [ 2000, 2000 ], array_slice( getimagesizefromstring( $light ), 0, 2 ), 'Vẫn đủ cỡ.' );
		$this->assertSame( $light, Picture::lighter( $light ), 'Không nén đi nén lại.' );
	}

	/** Website nén mỗi lần tải lên một khác, nên phải so tệp gốc; cùng tấm chụp mà khác chữ thì là hai ảnh. */
	public function test_a_file_uploaded_twice_is_recognised(): void {
		$folder = sys_get_temp_dir() . '/opl-trung-' . getmypid();
		mkdir( $folder );
		$make = static function ( string $name, string $bytes ) use ( $folder ): string {
			file_put_contents( $folder . '/' . $name, $bytes );
			return $folder . '/' . $name;
		};
		$photo = self::draw( 600, 600 );
		$bytes = self::jpeg( $photo, 95 );
		$files = [
			1 => [ $make( 'a-scaled.jpg', self::jpeg( $photo, 60 ) ), $make( 'a.jpg', $bytes ) ],
			2 => [ $make( 'b-scaled.jpg', self::jpeg( $photo, 80 ) ), $make( 'b.jpg', $bytes ) ],
			3 => [ $make( 'c.jpg', $bytes ), $folder . '/c.jpg' ],
			4 => [ $make( 'd-e1700.jpg', self::jpeg( self::draw( 300, 300 ) ) ), $make( 'd.jpg', $bytes ) ],
			5 => [ $folder . '/khong-co.jpg', $folder . '/khong-co.jpg' ],
			7 => [ $folder . '/b-scaled.jpg', $folder . '/b-scaled.jpg' ],
		];
		imagestring( $photo, 5, 200, 20, 'Ngoc trai 8 li', imagecolorallocate( $photo, 20, 20, 20 ) );
		$files[6] = [ $make( 'e.jpg', self::jpeg( $photo, 95 ) ), $folder . '/e.jpg' ];

		$GLOBALS['opl_test_files'] = $files;
		$print                     = array_map( [ Picture::class, 'fingerprint' ], array_combine( array_keys( $files ), array_keys( $files ) ) );
		unset( $GLOBALS['opl_test_files'] );
		$this->assertSame( [ $print[1], $print[1], $print[1] ], [ $print[2], $print[3], $print[7] ], 'Cùng tệp gốc, kể cả khi WordPress quên tệp đó.' );
		$this->assertNotSame( $print[1], $print[4], 'Đã cắt lại trong Thư viện thì là ảnh khác.' );
		$this->assertSame( '', $print[5], 'Không đọc được thì không coi là trùng.' );
		$this->assertNotSame( $print[1], $print[6], 'Cùng tấm chụp, khác chữ.' );
		array_map( 'unlink', (array) glob( $folder . '/*' ) );
		rmdir( $folder );
	}

	/** WordPress thu ảnh lớn thành bản "-scaled" đã nén lại; ảnh gốc còn đó thì dùng ảnh gốc. */
	public function test_the_uploaded_file_is_preferred(): void {
		$folder = sys_get_temp_dir() . '/opl-anh-' . getmypid();
		mkdir( $folder );
		$make = static function ( string $name, string $bytes ) use ( $folder ): string {
			file_put_contents( $folder . '/' . $name, $bytes );
			return $folder . '/' . $name;
		};
		$small = self::jpeg( self::draw( 40, 60 ) );
		$first = $make( 'nhan.jpg', $small );
		$used  = $make( 'nhan-scaled.jpg', $small );
		$cases = [
			'bản thu nhỏ'        => [ $used, $first, $first ],
			'bản xoay'           => [ $make( 'nhan-rotated.jpg', $small ), $first, $first ],
			'đã cắt trong máy'   => [ $make( 'nhan-scaled-e1700.jpg', $small ), $first, $folder . '/nhan-scaled-e1700.jpg' ],
			'không thu nhỏ'      => [ $first, $first, $first ],
			'mất ghi chép gốc'   => [ $used, $used, $first ],
			'trùng tên, ảnh khác' => [ $make( 'vong-scaled.jpg', $small ), $make( 'vong.jpg', self::jpeg( self::draw( 60, 60 ) ) ) ? $folder . '/vong-scaled.jpg' : '', $folder . '/vong-scaled.jpg' ],
			'trùng tên, nhỏ hơn'  => [ $make( 'tai-scaled.jpg', $small ), $make( 'tai.jpg', self::jpeg( self::draw( 20, 30 ) ) ) ? $folder . '/tai-scaled.jpg' : '', $folder . '/tai-scaled.jpg' ],
			'gốc không đọc được' => [ $used, $make( 'nhan.heic', 'heic' ), $used ],
			'gốc đã bị dọn'      => [ $used, $folder . '/khong-co.jpg', $used ],
			'bản dùng bị mất'    => [ $folder . '/khong-co-scaled.jpg', $first, $first ],
		];
		foreach ( $cases as $what => [ $attached, $original, $wanted ] ) {
			$GLOBALS['opl_test_files'] = [ 7 => [ $attached, $original ] ];
			$this->assertSame( $wanted, Picture::source( 7 ), $what );
			$this->assertSame( 'mất ghi chép gốc' === $what ? strlen( $small ) : 0, Picture::found( 7 ), $what );
		}
		$limit = ini_get( 'memory_limit' );
		$large = $make( 'lon.jpg', substr_replace( $small, "\x40\x00\x40\x00", (int) strpos( $small, "\x00\x3C\x00\x28" ), 4 ) );
		$copy  = $make( 'lon-scaled.jpg', $small );
		ini_set( 'memory_limit', '512M' );
		$GLOBALS['opl_test_files'] = [ 7 => [ $copy, $large ] ];
		$this->assertSame( $copy, Picture::source( 7 ), 'Ảnh gốc quá lớn so với bộ nhớ thì dùng bản thu nhỏ, không làm hỏng lượt chạy.' );
		ini_set( 'memory_limit', (string) $limit );
		unset( $GLOBALS['opl_test_files'] );
		array_map( 'unlink', (array) glob( $folder . '/*' ) );
		rmdir( $folder );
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

	public function test_a_product_on_white_is_found(): void {
		$white = static function ( string $bytes ): ?array {
			return PictureLook::white( (array) PictureLook::of( $bytes ) );
		};
		$box   = (array) $white( self::jpeg( self::draw( 1500, 1200, [ 250, 250, 250 ] ) ) );
		foreach ( [ 22, 15, 56, 70, 5, 1.25 ] as $i => $about ) {
			$this->assertEqualsWithDelta( $about, $box[ $i ], $i < 4 ? 5 : 1.01, 'số ' . $i );
		}
		$chain = self::draw( 1200, 1200, [ 255, 255, 255 ] );
		imagefilledrectangle( $chain, 590, 0, 610, 400, imagecolorallocate( $chain, 120, 120, 128 ) );
		$this->assertSame( 0.0, (float) ( (array) $white( self::jpeg( $chain ) ) )[1], 'Dây chuyền chạm mép trên vẫn là ảnh nền trắng.' );

		// Màu đậm lem quanh nó khi nén JPG: đừng tưởng món hàng chạm mép.
		$bleed = imagecreatetruecolor( 48, 96 );
		imagefill( $bleed, 0, 0, imagecolorallocate( $bleed, 248, 248, 248 ) );
		imagefilledrectangle( $bleed, 18, 6, 29, 89, imagecolorallocate( $bleed, 200, 30, 30 ) );
		foreach ( [ 95, 92, 75 ] as $quality ) {
			$found = PictureLook::white( [ 'w' => 48, 'h' => 96, 'thumb' => base64_encode( self::jpeg( $bleed, $quality ) ) ] );
			$this->assertEqualsWithDelta( 6.25, $found[1] ?? -1, 1.1, 'mức nén ' . $quality );
			$this->assertEqualsWithDelta( 87.5, $found[3] ?? -1, 2.2, 'mức nén ' . $quality );
		}

		$cut = self::draw( 1000, 1000, [ 255, 255, 255 ] );
		imagecolortransparent( $cut, imagecolorallocate( $cut, 255, 255, 255 ) );
		$this->assertSame( 0, ( (array) $white( self::png( $cut ) ) )[4], 'Ảnh PNG đã tách nền.' );

		foreach ( [ [ 240, 236, 230 ], [ 255, 250, 240 ], [ 225, 225, 225 ], [ 30, 30, 34 ] ] as $back ) {
			$this->assertNull( $white( self::jpeg( self::draw( 1200, 1200, $back ) ) ), implode( ',', $back ) );
		}
		$this->assertNull( PictureLook::white( [] ) );
		$blank = imagecreatetruecolor( 900, 900 );
		imagefill( $blank, 0, 0, imagecolorallocate( $blank, 255, 255, 255 ) );
		$this->assertNull( $white( self::jpeg( $blank ) ), 'Tấm trắng trơn không có món hàng nào.' );
	}

	public function test_a_picture_for_a_place_with_a_size_of_its_own(): void {
		$bytes = self::jpeg( self::draw( 1200, 900 ), 98 );
		$this->assertSame( $bytes, Picture::sized( $bytes, 1200, Picture::MAX_BYTES ), 'Đã đúng thì không nén thêm lần nữa.' );
		$less = Picture::sized( $bytes, 600, Picture::MAX_BYTES );
		$this->assertSame( [ 600, 450 ], array_slice( (array) Picture::info( $less ), 0, 2 ) );
		$most  = (int) ( strlen( $bytes ) * 0.7 );
		$light = Picture::sized( $bytes, 0, $most );
		$this->assertLessThanOrEqual( $most, strlen( $light ) );
		$this->assertSame( [ 1200, 900 ], array_slice( (array) Picture::info( $light ), 0, 2 ), 'Nhẹ hơn nhưng không nhỏ đi.' );
		$this->expectException( SyncException::class );
		Picture::sized( $bytes, 0, 100 );
	}
}
