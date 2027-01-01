<?php
/**
 * The AI draws the nine pictures of new products: what it is told, what it is sent, and what the machine refuses.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ai\AiClient;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\SetMaker;
use Opalina\ShopeeSync\Catalog\Decor\MakePhoto;
use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Support\PhotoException;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class SetMakerTest extends TestCase {

	protected function setUp(): void {
		ini_set( 'memory_limit', '512M' ); // Mỗi lượt mở cùng lúc vài ảnh lớn.
	}

	private static function approved( int $slot ): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/trang-tri/t75/duyet/' . ReadySet::number( $slot ) . '.jpg' );
	}

	/** @param resource $picture Picture. */
	private static function png( $picture ): string {
		ob_start();
		imagepng( $picture );
		return (string) ob_get_clean();
	}

	public function test_names_say_type_stone_and_size(): void {
		foreach ( [
			'Nhẫn Moissanite Xanh Lá 7 Li – Bạc S925'       => [ MakePlan::RING, 'MSG', '7 mm' ],
			'Bông Tai Nụ Citrine Thiên Nhiên 4 Li'          => [ MakePlan::EARRING, 'CIT', '4 mm' ],
			'Mặt Dây 4 Cánh Hoa Garnet Thiên Nhiên 6 Li'    => [ MakePlan::PENDANT, 'GAR', '6 mm' ],
			'Dây Chuyền Xuyên Tâm Ngọc Trai Biển 8 Li'      => [ MakePlan::CHAIN, 'PRL', '8 mm' ],
			'Lắc Tay Cỏ Bốn Lá Ngọc Trai Biển 8 Li'         => [ MakePlan::BRACELET, 'PRL', '8 mm' ],
		] as $name => $want ) {
			$this->assertSame( $want, [ MakePlan::type( $name ), MakePlan::stone( $name ), MakePlan::size( $name ) ], $name );
		}
		$this->assertSame( MakePlan::form( 'Nhẫn Citrine Thiên Nhiên 7 Li' ), MakePlan::form( 'Nhẫn Moissanite Xanh Lá 7 Li' ), 'Cùng dáng, chỉ khác đá.' );
		$this->assertNotSame( MakePlan::form( 'Mặt Dây 4 Cánh Hoa Garnet 6 Li' ), MakePlan::form( 'Mặt Dây 3 Cánh Hoa Garnet 6 Li' ) );
	}

	public function test_papers_follow_the_stone(): void {
		$this->assertSame( [ 'gra', 'gra', 'dojilab', 'dojilab', '' ], array_map( [ MakePlan::class, 'paper' ], [ 'MSW', 'MSG', 'GAR', 'PRL', MakePlan::PLAIN ] ) );
		$models = [
			1 => [ 'type' => MakePlan::RING, 'code' => 'MSW' ],
			2 => [ 'type' => MakePlan::EARRING, 'code' => 'CIT' ],
			3 => [ 'type' => MakePlan::EARRING, 'code' => 'MSG' ],
		];
		$this->assertSame( [ 3, 1, 2, 0 ], [ MakeStore::donor( $models, MakePlan::EARRING, 'MSW' ), MakeStore::donor( $models, MakePlan::RING, 'MSG' ), MakeStore::donor( $models, MakePlan::RING, 'AME' ), MakeStore::donor( $models, MakePlan::PENDANT, 'MSW' ) ], 'GRA phải đúng loại trang sức, DOJILAB dùng chung.' );
	}

	public function test_the_table_leaves_unknown_things_empty(): void {
		$rows = MakePlan::rows( MakePlan::RING, 'CIT', 'Nhẫn Citrine Thiên Nhiên 7 Li', [ [ 'name' => 'Chất liệu', 'values' => [ 'Bạc S925 xi bạch kim' ] ] ], [ 'Size 8', 'Size 12', 'Size 17' ] );
		$this->assertSame( [ [ 'Đá chủ', 'Citrine thiên nhiên' ], [ 'Cỡ nhẫn', 'Size 8 đến 17' ], [ 'Chất liệu', 'Bạc S925 xi bạch kim' ], [ 'Giác cắt', '' ] ], $rows );
		$this->assertSame( [ 3, 5, 7 ], [ MakePlan::ruled( MakePlan::RING, 'CIT' ), MakePlan::ruled( MakePlan::BRACELET, 'PRL' ), MakePlan::ruled( MakePlan::CHAIN, MakePlan::PLAIN ) ] );
	}

	public function test_what_the_ai_is_told(): void {
		$job  = [ 'type' => MakePlan::RING, 'same' => false, 'code' => 'CIT', 'stone' => '', 'build' => '6 chấu' ];
		$sent = [ 'photos' => 2, 'made' => true, 'frame' => true, 'colour' => true ];
		$text = MakePlan::words( $job, 6, $sent, 'the prongs were too thick' );
		foreach ( [ '6 chấu', 'Picture 3', 'Picture 4', 'the prongs were too thick', 'No text, no logo' ] as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		$same = MakePlan::words( [ 'same' => true ] + $job, 3, [ 'photos' => 0, 'made' => false ] + $sent );
		$this->assertStringContainsString( 'Change ONLY the material of the main stone', $same );
		foreach ( [ $text, $same ] as $one ) {
			$this->assertStringNotContainsStringIgnoringCase( 'opalina', $one );
		}
	}

	public function test_people_are_never_sent(): void {
		$GLOBALS['opl_test_meta'] = [];
		foreach ( [ 1 => PhotoRole::WORN, 2 => PhotoRole::BOX, 3 => PhotoRole::ITEM ] as $photo => $role ) {
			PhotoRole::set( $photo, $role );
		}
		$this->assertSame( [ 3, 2 ], SetMaker::usable( [ 1, 2, 3, 4 ] ), 'Ảnh chưa ai xem cũng không gửi.' );
	}

	public function test_a_picture_is_asked_for_and_read(): void {
		$asked  = [];
		$client = static function ( string $answer ) use ( &$asked ): AiClient {
			return new AiClient(
				'https://ai.test/v1',
				'k',
				'm',
				static function ( $method, $url, $body ) use ( $answer, &$asked ) {
					$asked[] = [ $method, $url, json_decode( (string) $body, true ) ];
					return [ 200, $answer ];
				}
			);
		};
		$png = self::png( imagecreatetruecolor( 8, 8 ) );
		$this->assertSame( $png, $client( (string) json_encode( [ 'data' => [ [ 'b64_json' => base64_encode( $png ) ] ] ] ) )->draw( 'vẽ', [ 'a', 'b' ], AiConfig::IMAGE_MODEL ) );
		$this->assertSame( [ 'POST', 'https://ai.test/v1/images/generations?response_format=b64_json' ], array_slice( $asked[0], 0, 2 ) );
		$this->assertSame( [ AiConfig::IMAGE_MODEL, 'vẽ', [ 'data:image/jpeg;base64,YQ==', 'data:image/jpeg;base64,Yg==' ] ], [ $asked[0][2]['model'], $asked[0][2]['prompt'], $asked[0][2]['images'] ] );
		$this->assertSame( [ 'a/ve', 'b/ve' ], $client( '{"data":[{"id":"b/ve"},{"id":"a/ve"},{"id":"b/ve"}]}' )->image_models() );
		foreach ( [ '{"data":[]}', '{"data":[{"b64_json":"khong phai anh"}]}' ] as $answer ) {
			try {
				$client( $answer )->draw( 'vẽ', [ 'a' ], 'x/ve' );
				$this->fail( 'Không có ảnh thì phải báo.' );
			} catch ( SyncException $e ) {
				$this->assertTrue( $e->is_retryable() );
				$this->assertStringContainsString( 'x/ve không trả ảnh về', $e->getMessage() );
			}
		}
	}

	public function test_an_approved_picture_passes_again(): void {
		foreach ( [ 1, 3, 6 ] as $slot ) {
			$frame = MakePhoto::frame( self::approved( $slot ), $slot );
			$made  = MakePhoto::finish( $frame, $frame, $slot, MakePlan::STONES['CIT'], false, false );
			$size  = getimagesizefromstring( $made['png'] );
			$this->assertSame( [ 2000, 2000, IMAGETYPE_PNG, [] ], [ $size[0], $size[1], $size[2], $made['warn'] ], 'Tấm ' . $slot );
			$this->assertEqualsWithDelta( MakePlan::STONES['CIT']['hue'], $made['hue'], MakePhoto::HUE_OK );
			$this->assertNotNull( $made['stone'] );
			$page = imagecreatefromstring( $made['png'] );
			$this->assertSame( 0xFFFFFF, imagecolorat( $page, 1780, 100 ) & 0xFFFFFF, 'Chỗ logo để trống cho plugin đặt.' );
		}
	}

	public function test_wrong_pictures_are_drawn_again(): void {
		$frame = MakePhoto::frame( self::approved( 3 ), 3 );
		$white = imagecreatetruecolor( 1254, 1254 );
		imagefill( $white, 0, 0, 0xFFFFFF );
		$grey = imagecreatefromstring( $frame );
		imagefilter( $grey, IMG_FILTER_GRAYSCALE );
		$dark = imagecreatefromstring( $frame );
		imagefilter( $dark, IMG_FILTER_BRIGHTNESS, -60 );
		foreach ( [
			[ self::png( $white ), 'CIT', 'không thấy màu' ],
			[ self::png( $grey ), 'CIT', 'không thấy màu' ],
			[ $frame, 'GAR', 'màu đá lệch' ],
			[ self::png( $dark ), 'CIT', '' ],
			[ self::png( imagescale( $white, 600, 600 ) ), 'CIT', 'không vuông hoặc quá nhỏ' ],
		] as [ $bytes, $code, $why ] ) {
			try {
				MakePhoto::finish( $bytes, $frame, 3, MakePlan::STONES[ $code ], false, false );
				$this->fail( 'Phải vẽ lại: ' . $why );
			} catch ( PhotoException $e ) {
				$this->assertStringContainsString( $why, $e->getMessage() );
				$this->assertNotSame( '', $e->getPrevious() ? $e->getPrevious()->getMessage() : '', 'Có lời dặn cho lần vẽ sau.' );
			}
		}
	}
}
