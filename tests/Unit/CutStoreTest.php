<?php

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class CutStoreTest extends TestCase {

	/** Một "chiếc nhẫn" đỏ giữa ảnh; $back null = nền trong suốt. */
	private static function picture( int $width, int $height, ?array $back, string $type ): string {
		$picture = imagecreatetruecolor( $width, $height );
		imagealphablending( $picture, false );
		imagesavealpha( $picture, true );
		imagefill( $picture, 0, 0, $back ? imagecolorallocate( $picture, $back[0], $back[1], $back[2] ) : imagecolorallocatealpha( $picture, 0, 0, 0, 127 ) );
		imagefilledellipse( $picture, intdiv( $width, 2 ), intdiv( $height, 2 ), intdiv( $width, 2 ), intdiv( $height, 2 ), imagecolorallocate( $picture, 170, 20, 40 ) );
		ob_start();
		call_user_func( 'image' . $type, $picture );
		return (string) ob_get_clean();
	}

	public function test_the_name_says_which_photos(): void {
		$this->assertSame( [ 1554 ], CutStore::photos( '1554-mat-day.jpg' ) );
		$this->assertSame( [ 1510, 2095, 2096 ], CutStore::photos( '1510+2095+2096-nhan.jpg' ) );
		$this->assertSame( [ 7 ], CutStore::photos( '7+7.png' ), 'Không lặp mã.' );
		foreach ( [ 'nhan-1554.jpg', 'IMG_2020.jpg', '1554', '+5-a.jpg', '1554+-a.jpg', '12345678901-a.jpg', '' ] as $name ) {
			$this->assertSame( [], CutStore::photos( $name ), $name );
		}
	}

	public function test_a_picture_that_is_right_stays_as_it_is(): void {
		$jpg                      = self::picture( 1200, 1200, [ 255, 255, 255 ], 'jpeg' );
		[ $same, $small, $white ] = CutStore::prepare( $jpg );
		$this->assertSame( $jpg, $same, 'Không nén lại ảnh đã đạt.' );
		$this->assertSame( [ 800, 800, IMAGETYPE_JPEG ], array_slice( (array) Picture::info( $small ), 0, 3 ) );
		$this->assertEqualsWithDelta( [ 25, 25, 50, 50, 0, 1 ], $white, 2.0 );
	}

	public function test_a_transparent_picture_goes_on_white(): void {
		foreach ( [ 'png', 'webp' ] as $type ) {
			[ $bytes ] = CutStore::prepare( self::picture( 2600, 1300, null, $type ) );
			$this->assertSame( [ CutStore::MAX_SIDE, 1200, IMAGETYPE_JPEG ], array_slice( (array) Picture::info( $bytes ), 0, 3 ), $type );
			$this->assertLessThanOrEqual( Picture::MAX_BYTES, strlen( $bytes ) );
			$this->assertGreaterThan( 250, imagecolorat( imagecreatefromstring( $bytes ), 5, 5 ) & 255, 'Chỗ trong suốt thành trắng, không thành đen.' );
		}
	}

	public function test_what_is_no_cut_out_is_refused(): void {
		foreach ( [
			'Nền ảnh chưa trắng'      => self::picture( 1200, 1200, [ 200, 180, 160 ], 'jpeg' ),
			'cần ít nhất 500 px'      => self::picture( 300, 300, [ 255, 255, 255 ], 'jpeg' ),
			'không phải ảnh JPG, PNG' => 'Không phải ảnh',
		] as $why => $bytes ) {
			try {
				CutStore::prepare( $bytes );
				$this->fail( $why );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( $why, $e->getMessage() );
			}
		}
	}

	public function test_products_of_the_website_have_their_own_folder(): void {
		$spec = [ 'style' => 'tach', 'kind' => 'trio', 'sources' => [ 15, 16, 17 ] ];
		$this->assertSame( 'website/1541-nhan-ngoc/tach/ghep-ba-goc-15.jpg', SetStore::path( $spec, 1541, 'Nhan ngoc', true ) );
		$this->assertSame( 'san-pham/1541-nhan-ngoc/tach/ghep-ba-goc-15.jpg', SetStore::path( $spec, 1541, 'Nhan ngoc' ) );
	}
}
