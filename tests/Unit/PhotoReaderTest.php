<?php
/**
 * The AI looks at photos: it must really see them, and only a usable answer counts.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ai\AiClient;
use Opalina\ShopeeSync\Ai\PhotoReader;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class PhotoReaderTest extends TestCase {

	/** @var array<int,array<string,mixed>> */
	private $asked = [];

	protected function setUp(): void {
		$GLOBALS['opl_test_meta']  = [];
		$GLOBALS['opl_test_files'] = [];
		delete_option( PhotoReader::EYES );
	}

	private function client( callable $answer ): AiClient {
		return new AiClient(
			'https://ai.test/v1',
			'k',
			'mat-tinh',
			function ( $method, $url, $body ) use ( $answer ) {
				$ask           = json_decode( $body, true );
				$this->asked[] = $ask;
				return [ 200, (string) json_encode( [ 'choices' => [ [ 'message' => [ 'content' => $answer( $ask ) ], 'finish_reason' => 'stop' ] ] ] ) ];
			}
		);
	}

	public function test_a_blind_model_is_found_out(): void {
		try {
			( new PhotoReader(
				$this->client(
					static function (): string {
						return 'Số trong ảnh là 12';
					}
				)
			) )->test();
			$this->fail( 'Model không thấy ảnh phải bị phát hiện.' );
		} catch ( SyncException $e ) {
			$this->assertStringContainsString( 'mat-tinh không xem được ảnh', $e->getMessage() );
		}
		$this->assertFalse( get_option( PhotoReader::EYES ) );
		[ $text, $picture ] = $this->asked[0]['messages'][1]['content'];
		$this->assertSame( [ 'text', 'image_url' ], [ $text['type'], $picture['type'] ] );
		$this->assertStringStartsWith( 'data:image/jpeg;base64,/9j/', $picture['image_url']['url'] );
	}

	public function test_photos_are_sorted_and_remembered(): void {
		$file = tempnam( sys_get_temp_dir(), 'opl' );
		imagejpeg( imagecreatetruecolor( 1600, 1200 ), $file );
		$GLOBALS['opl_test_files'] = [ 5 => [ $file ], 6 => [ '/khong/co.jpg' ], 7 => [ $file ] ];
		$reader                    = new PhotoReader(
			$this->client(
				static function (): string {
					return 'Đây: {"anh":[{"so":1,"loai":"Worn","da":[50,40,10]},{"so":2,"loai":"item","da":null},{"so":3,"loai":"box"}]}';
				}
			)
		);
		$this->assertSame( [ 5 => 'worn', 7 => 'item' ], $reader->read( [ 5, 6, 7 ], 'Nhẫn' ), 'Tệp hỏng bị bỏ, thứ tự vẫn đúng ảnh.' );
		$this->assertSame( [ 0.5, 0.4, 0.1 ], PhotoRole::saved( 5 )['spot'] );
		$content = $this->asked[0]['messages'][1]['content'];
		$this->assertCount( 3, $content, 'Một câu hỏi và hai ảnh.' );
		$sheet = getimagesizefromstring( base64_decode( substr( $content[1]['image_url']['url'], 23 ) ) );
		$this->assertSame( [ PhotoReader::SIDE, 576 ], [ $sheet[0], $sheet[1] ] );
		$this->assertSame( [], $reader->read( [ 6 ], 'Nhẫn' ) );
		unlink( $file );
	}

	public function test_the_ai_is_asked_for_both_earrings(): void {
		$this->assertStringContainsString( 'cả hai chiếc', PhotoReader::question( 'Bông Tai Nụ Garnet 5 Li', 2 ) );
		$this->assertStringNotContainsString( 'cả hai chiếc', PhotoReader::question( 'Nhẫn Garnet 7 Li', 2 ) );
	}

	public function test_only_a_usable_answer_counts(): void {
		$this->assertSame( [ 1 => [ 'set', [ 0.5, 0.5, 0.2 ], null ] ], PhotoReader::answers( '{"anh":[{"so":9,"loai":"item"},{"so":2,"loai":"set","da":[0.5,0.5,0.2]},{"so":1,"loai":"nhẫn"}]}', 2 ) );
		$this->assertSame( [ [ 'item', null, null ] ], PhotoReader::answers( '{"anh":[{"so":1,"loai":"item","da":[120,40,10]}]}', 1 ), 'Vị trí ngoài ảnh thì bỏ.' );
		$this->assertSame( [ [ 'item', [ 0.3, 0.5, 0.1 ], [ 0.2, 0.4, 0.7, 0.6 ] ] ], PhotoReader::answers( '{"anh":[{"so":1,"loai":"item","da":[30,50,10],"khung":[20,40,70,60]}]}', 1 ) );
		$this->assertSame( [ [ 'item', [ 0.3, 0.5, 0.1 ], null ] ], PhotoReader::answers( '{"anh":[{"so":1,"loai":"item","da":[30,50,10],"khung":[50,40,70,60]}]}', 1 ), 'Viên đá không nằm trong khung thì không tin khung.' );
		foreach ( [ '{"anh":[]}', '{}', 'xin lỗi' ] as $answer ) {
			try {
				PhotoReader::answers( $answer, 2 );
				$this->fail( $answer );
			} catch ( SyncException $e ) {
				$this->assertTrue( $e->is_retryable() );
			}
		}
	}
}
