<?php
/**
 * Decorated pictures are drawn as shown in the page, in the size Shopee takes, and an uploaded frame is understood.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\PictureLook;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class ComposerTest extends TestCase {

	protected function setUp(): void {
		if ( '' !== Composer::problem() ) {
			$this->markTestSkipped( Composer::problem() );
		}
	}

	/** One colour, so it is easy to see where the photo went. */
	private static function photo( int $width, int $height, array $colour ): string {
		$picture = imagecreatetruecolor( $width, $height );
		imagefill( $picture, 0, 0, imagecolorallocate( $picture, $colour[0], $colour[1], $colour[2] ) );
		ob_start();
		imagejpeg( $picture, null, 95 );
		return (string) ob_get_clean();
	}

	/** @param int[] $hole Left, top, right, bottom. */
	private static function frame( int $width, int $height, array $hole ): string {
		$picture = imagecreatetruecolor( $width, $height );
		imagealphablending( $picture, false );
		imagesavealpha( $picture, true );
		imagefill( $picture, 0, 0, imagecolorallocate( $picture, 90, 20, 40 ) );
		imagefilledrectangle( $picture, $hole[0], $hole[1], $hole[2], $hole[3], imagecolorallocatealpha( $picture, 0, 0, 0, 127 ) );
		ob_start();
		imagepng( $picture );
		return (string) ob_get_clean();
	}

	public function test_the_crop_is_the_same_as_in_the_browser(): void {
		$this->assertSame( [ 200.0, 0.0, 800.0, 800.0 ], Composer::crop( 1200, 800, 100, 100, 50, 50, 1 ), 'Ảnh ngang: cắt đều hai bên.' );
		$this->assertSame( [ 0.0, 400.0, 800.0, 800.0 ], Composer::crop( 800, 1200, 100, 100, 50, 100, 1 ), 'Ảnh dọc: lấy phần dưới.' );
		$this->assertSame( [ 150.0, 300.0, 600.0, 600.0 ], Composer::crop( 1200, 1200, 300, 300, 25, 50, 2 ) );
		$this->assertSame( [ 0.0, 0.0, 1000.0, 1000.0 ], Composer::crop( 1000, 1000, 1500, 1500, 0, 0, 0.2 ), 'Không bao giờ thu nhỏ hơn khung.' );
		foreach ( [ [ 700, 1300, 100, 60 ], [ 1300, 700, 0, 100 ] ] as [ $width, $height, $x, $y ] ) {
			[ $left, $top, $wide, $high ] = Composer::crop( $width, $height, 440, 361, $x, $y, 2.4 );
			$this->assertTrue( $left >= 0 && $top >= 0 && $left + $wide <= $width + 0.01 && $top + $high <= $height + 0.01 );
			$this->assertEqualsWithDelta( 440 / 361, $wide / $high, 0.001 );
		}
	}

	public function test_a_picture_shopee_takes(): void {
		$frames = new Frames();
		$lines  = ( new DecorConfig() )->lines();
		foreach ( [ [ 'vong', 'cover', 2000, 2000 ], [ 'lua', 'trio', 2000, 2000 ], [ 'dem', 'shop', 1200, 518 ] ] as [ $style, $kind, $width, $height ] ) {
			$frame             = (array) $frames->kind( $style, $kind );
			[ $texts, $icons ] = DecorPlan::words( $frame, $lines['moi'], 'Nhẫn Moissanite 5 Li' );
			$photos            = [];
			foreach ( [ [ 200, 30, 30 ], [ 30, 160, 60 ], [ 30, 60, 200 ] ] as $colour ) {
				$photos[] = [ self::photo( 900, 700, $colour ), 50.0, 50.0, 1.0 ];
			}
			$bytes = Composer::draw( $frame, $frames->overlay( $style, $kind ), $frames->icons( $style ), $photos, $texts, $icons );
			$info  = (array) Picture::info( $bytes );
			$this->assertSame( [ $width, $height, 'image/jpeg' ], [ $info[0], $info[1], $info['mime'] ], $style . ' ' . $kind );
			$this->assertLessThan( Picture::MAX_BYTES, strlen( $bytes ) );
			$made = imagecreatefromstring( $bytes );
			foreach ( $frame['photos'] as $i => $slot ) {
				$scale = $width / $frame['w'];
				$at    = imagecolorsforindex( $made, imagecolorat( $made, (int) ( ( $slot['x'] + $slot['w'] / 2 ) * $scale ), (int) ( ( $slot['y'] + $slot['h'] / 2 ) * $scale ) ) );
				arsort( $at );
				$this->assertSame( [ 'red', 'green', 'blue' ][ $i ], array_key_first( $at ), $style . ' ' . $kind . ': ảnh ' . $i . ' đúng chỗ' );
			}
		}
	}

	public function test_a_round_window_cuts_no_corner(): void {
		$out = static function ( float $x, float $y ): float {
			return hypot( $x - 200, $y - 200 ) - 200;
		};
		foreach ( [ [ 100, 100 ], [ 300, 80 ], [ 60, 150 ] ] as [ $width, $height ] ) {
			[ $left, $top, $wide, $high ] = Composer::place( $width, $height, 400, 400, 50, 50, 1, true );
			$this->assertLessThan( 0, max( $out( $left, $top ), $out( $left + $wide, $top ), $out( $left, $top + $high ), $out( $left + $wide, $top + $high ) ), "Món hàng {$width}×{$height} nằm trọn trong vòng." );
			$this->assertGreaterThan( 380, hypot( $wide, $high ), 'Vẫn to hết mức.' );
			[ $left, $top, $wide, $high ] = Composer::place( $width, $height, 400, 400, 50, 50, 1, true, true );
			$this->assertSame( 0.0, $top, 'Dây treo từ mép trên của vòng.' );
			$this->assertLessThan( 0, max( $out( $left, $high ), $out( $left + $wide, $high ) ), 'Phần dưới không mất góc.' );
		}

		$photo = imagecreatetruecolor( 1000, 1000 );
		imagefill( $photo, 0, 0, imagecolorallocate( $photo, 255, 255, 255 ) );
		imagefilledrectangle( $photo, 200, 200, 799, 799, imagecolorallocate( $photo, 200, 30, 30 ) );
		ob_start();
		imagejpeg( $photo, null, 95 );
		$bytes  = (string) ob_get_clean();
		$frames = new Frames();
		$frame  = (array) $frames->kind( 'chin', 'care' );
		$slot   = $frame['photos'][0];
		$this->assertNotEmpty( $slot['round'] );
		$made  = imagecreatefromstring( Composer::draw( $frame, $frames->overlay( 'chin', 'care' ), $frames->icons( 'chin' ), [ [ $bytes, 50.0, 50.0, 1.0, PictureLook::white( (array) PictureLook::of( $bytes ) ) ] ], [], [] ) );
		$scale = imagesx( $made ) / $frame['w'];
		$half  = 0.33 * $slot['w'];
		foreach ( [ [ -1, -1 ], [ 1, -1 ], [ -1, 1 ], [ 1, 1 ] ] as [ $right, $down ] ) {
			$at = imagecolorsforindex( $made, imagecolorat( $made, (int) ( ( $slot['x'] + $slot['w'] / 2 + $right * $half ) * $scale ), (int) ( ( $slot['y'] + $slot['h'] / 2 + $down * $half ) * $scale ) ) );
			$this->assertGreaterThan( 150, $at['red'] - $at['green'], 'Cả bốn góc món hàng đều thấy được trong ảnh bảo hành.' );
		}
	}

	public function test_a_product_on_white_is_shown_whole(): void {
		$this->assertSame( [ 276.0, 10.0, 48.0, 480.0 ], array_map( static function ( float $n ): float { return round( $n, 3 ); }, Composer::place( 100, 1000, 600, 500, 50, 50, 1 ) ), 'Nằm giữa, không chạm mép.' );
		$this->assertSame( [ 0.0, 0.0 ], array_slice( Composer::place( 100, 1000, 600, 500, 0, 0, 1 ), 0, 2 ) );
		$this->assertSame( -460.0, round( Composer::place( 100, 1000, 600, 500, 50, 100, 2 )[1], 3 ), 'Phóng to thì phần thừa nằm ngoài chỗ đặt ảnh.' );

		$photo = imagecreatetruecolor( 800, 1600 );
		imagefill( $photo, 0, 0, imagecolorallocate( $photo, 248, 248, 248 ) );
		imagefilledrectangle( $photo, 300, 100, 499, 1499, imagecolorallocate( $photo, 200, 30, 30 ) );
		ob_start();
		imagejpeg( $photo, null, 95 );
		$bytes  = (string) ob_get_clean();
		$box    = PictureLook::white( (array) PictureLook::of( $bytes ) );
		$frames = new Frames();
		$frame  = (array) $frames->kind( 'trang', 'cover' );
		$made   = imagecreatefromstring( Composer::draw( $frame, $frames->overlay( 'trang', 'cover' ), '', [ [ $bytes, 50.0, 50.0, 1.0, $box ] ], [], [] ) );
		$slot   = $frame['photos'][0];
		$at     = static function ( float $x, float $y ) use ( $made, $slot, $frame ): array {
			return array_slice( array_values( imagecolorsforindex( $made, imagecolorat( $made, (int) ( ( $slot['x'] + $x * $slot['w'] ) * 2000 / $frame['w'] ), (int) ( ( $slot['y'] + $y * $slot['h'] ) * 2000 / $frame['w'] ) ) ) ), 0, 3 );
		};
		foreach ( [ 0.06, 0.5, 0.94 ] as $y ) {
			$this->assertTrue( $at( 0.5, $y )[0] > 180 && $at( 0.5, $y )[1] < 60, 'Thấy cả đầu lẫn cuối món hàng: ' . $y );
		}
		foreach ( [ [ 0.1, 0.5 ], [ 0.42, 0.5 ], [ 0.9, 0.1 ] ] as [ $x, $y ] ) {
			$this->assertGreaterThanOrEqual( 253, min( $at( $x, $y ) ), 'Nền gần trắng thành trắng hẳn: ' . $x );
		}
	}

	public function test_a_product_stays_clear_of_logo_and_promises(): void {
		$bytes = self::photo( 900, 900, [ 200, 30, 30 ] );
		$frame = [
			'w'      => 1200,
			'h'      => 1200,
			'photos' => [ [ 'x' => 0, 'y' => 0, 'w' => 1200, 'h' => 1200, 'safe' => [ 100, 300, 600, 600 ] ] ],
			'texts'  => [],
			'icons'  => [],
		];
		$file  = (string) tempnam( sys_get_temp_dir(), 'opl' );
		file_put_contents( $file, self::frame( 1200, 1200, [ 0, 0, 1199, 1199 ] ) );
		$made = imagecreatefromstring( Composer::draw( $frame, $file, '', [ [ $bytes, 50.0, 50.0, 1.0, [ 0, 0, 100, 100, 0, 1 ] ] ], [], [] ) );
		unlink( $file );
		$red = static function ( int $x, int $y ) use ( $made ): bool {
			$colour = imagecolorat( $made, $x, $y );
			return ( $colour >> 16 & 255 ) > 150 && ( $colour & 255 ) < 90;
		};
		$this->assertSame( [ true, true, true ], [ $red( 400, 600 ), $red( 125, 600 ), $red( 675, 600 ) ], 'Món hàng nằm gọn trong chỗ trống.' );
		$this->assertSame( [ false, false, false, false ], [ $red( 90, 600 ), $red( 715, 600 ), $red( 400, 290 ), $red( 400, 915 ) ], 'Không chui xuống dưới logo hay cột cam kết.' );
	}

	/** A frame left behind when its drawing changed is not noticed by eye: every product line has its own. */
	public function test_every_gift_frame_shows_the_newest_drawing(): void {
		$flat = static function ( string $file ) {
			$from = imagecreatefromwebp( $file );
			$to   = imagecreatetruecolor( 240, 240 );
			imagefill( $to, 0, 0, 0xFFFFFF );
			imagecopyresampled( $to, $from, 0, 0, 0, 0, 240, 240, imagesx( $from ), imagesy( $from ) );
			return $to;
		};
		$root = dirname( __DIR__, 2 );
		foreach ( [
			'gift'     => 'qua',
			'gift-moi' => 'qua-moi',
			'gift-the' => 'qua', // Đá quý và ngọc trai: không có thẻ GRA trong cảnh.
		] as $frame => $drawing ) {
			$want = $flat( "$root/docs/trang-tri/img/$drawing.webp" );
			foreach ( [ '', '-s' ] as $size ) {
				$have = $flat( "$root/assets/frames/chin/$frame$size.webp" );
				$off  = 0;
				// Between the heading and the strip of words: only the scene.
				for ( $y = 50; $y < 218; $y++ ) {
					for ( $x = 0; $x < 240; $x++ ) {
						$a    = imagecolorat( $want, $x, $y );
						$b    = imagecolorat( $have, $x, $y );
						$off += abs( ( $a >> 8 & 255 ) - ( $b >> 8 & 255 ) );
					}
				}
				$this->assertLessThan( 5, $off / ( 168 * 240 ), "$frame$size.webp chưa được xuất lại từ $drawing.webp: xem docs/trang-tri/README.md." );
			}
		}
	}

	public function test_long_words_are_made_to_fit(): void {
		$font = Frames::font( 'serif-bold' );
		$this->assertSame( [ 40.0, 'Nhẫn' ], Composer::fit( 'Nhẫn', $font, 40.0, 900.0 ) );
		[ $size, $words ] = Composer::fit( 'Mặt Dây 3 Cánh Hoa Garnet Thiên Nhiên', $font, 50.0, 700.0 );
		$this->assertSame( 'Mặt Dây 3 Cánh Hoa Garnet Thiên Nhiên', $words );
		$this->assertLessThan( 50.0, $size );
		[ $size, $words ] = Composer::fit( str_repeat( 'Mặt Dây Garnet ', 8 ), $font, 50.0, 500.0 );
		$this->assertTrue( mb_strlen( $words ) < 60 && $size >= 0.62 * 50 - 0.001, 'Dài quá thì bỏ bớt chữ cuối, không nhỏ đến mức không đọc được.' );
	}

	public function test_an_uploaded_frame_is_understood(): void {
		$slot = Composer::window( self::frame( 1200, 1200, [ 120, 60, 1080, 1020 ] ) );
		foreach ( [ 'x' => 114, 'y' => 54, 'w' => 972, 'h' => 972 ] as $side => $about ) {
			$this->assertEqualsWithDelta( $about, $slot[ $side ], 7, $side );
		}
		foreach ( [
			'vuông'      => self::frame( 1200, 900, [ 100, 100, 1000, 800 ] ),
			'cạnh từ'    => self::frame( 600, 600, [ 50, 50, 550, 550 ] ),
			'chỉ chiếm'  => self::frame( 1200, 1200, [ 500, 500, 700, 700 ] ),
			'trong suốt' => self::photo( 1200, 1200, [ 1, 2, 3 ] ),
		] as $says => $bytes ) {
			try {
				Composer::window( $bytes );
				$this->fail( 'Phải từ chối: ' . $says );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( $says, $e->getMessage() );
			}
		}
	}
}
