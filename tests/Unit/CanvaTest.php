<?php
/**
 * The connection to Canva: keys stay sealed, a renewal keeps the new refresh token, and one photo goes up, is cut out and
 * waits for the owner.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Admin\Pages\CatalogDecor;
use Opalina\ShopeeSync\Canva\CanvaClient;
use Opalina\ShopeeSync\Canva\CanvaConfig;
use Opalina\ShopeeSync\Canva\CanvaCutter;
use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\PhotoException;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class CanvaTest extends TestCase {

	const SECRET = 'cnvca-bi-mat-cua-ung-dung-1234567890';

	/** @var mixed */
	private $wpdb;

	/** @var array<int,array{0:string,1:array<string,mixed>}> Calls to Canva. */
	private $asked = [];

	/** @var array<string,string> Files in the fake bucket. */
	private $files = [];

	/** @var string */
	private $folder;

	protected function setUp(): void {
		$this->wpdb      = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class() {
			/** @var string */
			public $prefix = 'wp_';
			/** @var string */
			public $options = 'wp_options';
			/** @var string */
			public $postmeta = 'wp_postmeta';
			public function suppress_errors( $on ) {
				return $on;
			}
			public function prepare( $sql ) {
				return $sql;
			}
			public function get_var( $sql ) {
				return '1';
			}
			public function get_results( $sql ) {
				return [];
			}
			public function query( $sql ) {
				return 1;
			}
		};

		$GLOBALS['opl_test_meta']  = [];
		$GLOBALS['opl_test_files'] = [];
		delete_option( CanvaConfig::OPTION );
		delete_option( R2Stores::OPTION );
		StoreFiles::recount();
		delete_option( PhotoJob::OPTION );
		$this->folder = sys_get_temp_dir() . '/opl-canva-' . getmypid();
		@mkdir( $this->folder );
	}

	protected function tearDown(): void {
		array_map( 'unlink', (array) glob( $this->folder . '/*' ) );
		rmdir( $this->folder );
		$GLOBALS['wpdb'] = $this->wpdb;
		unset( $GLOBALS['opl_test_request'], $GLOBALS['opl_test_get'] );
	}

	/** @param callable $canva Path and request => [ code, data ]. */
	private function world( callable $canva ): void {
		$GLOBALS['opl_test_request'] = function ( string $url, array $args ) use ( $canva ): array {
			if ( 0 === strpos( $url, CanvaClient::API ) ) {
				$this->asked[] = [ substr( $url, strlen( CanvaClient::API ) ), $args ];
				[ $code, $data ] = $canva( substr( $url, strlen( CanvaClient::API ) ), $args );
				return [ $code, (string) json_encode( $data ) ];
			}
			$path = (string) parse_url( $url, PHP_URL_PATH );
			if ( 'PUT' === $args['method'] ) {
				$this->files[ $path ] = $args['body'];
			}
			return isset( $this->files[ $path ] ) ? [ 200, $this->files[ $path ] ] : [ 404, '<Error><Code>NoSuchKey</Code></Error>' ];
		};
	}

	/** @return array{0:int,1:array<string,mixed>} */
	private static function tokens( int $n, int $seconds = 14400 ): array {
		return [
			200,
			[
				'access_token'  => 'vao-' . $n,
				'refresh_token' => 'lai-' . $n,
				'expires_in'    => $seconds,
			],
		];
	}

	private function connected( int $seconds = 14400 ): CanvaConfig {
		$config = new CanvaConfig();
		$config->save_app( 'OC-AZ1234567890', self::SECRET );
		$this->world( static fn() => self::tokens( 1, $seconds ) );
		$config->accept( 'ma-cho-phep', 'v' );
		$this->asked = [];
		return new CanvaConfig();
	}

	private function bucket(): CutStore {
		$r2 = new R2Stores();
		$r2->check( $r2->save( '', 'https://0123456789abcdef0123456789abcdef.r2.cloudflarestorage.com/kho-thu', str_repeat( 'a1', 16 ), str_repeat( 'b2', 32 ) ) );
		$this->files = [];
		return new CutStore();
	}

	/** Một "chiếc nhẫn" đỏ; $back null = nền trong suốt. */
	private static function picture( ?array $back ): string {
		$picture = imagecreatetruecolor( 900, 900 );
		imagealphablending( $picture, false );
		imagesavealpha( $picture, true );
		imagefill( $picture, 0, 0, $back ? imagecolorallocate( $picture, ...$back ) : imagecolorallocatealpha( $picture, 0, 0, 0, 127 ) );
		imagefilledellipse( $picture, 450, 450, 400, 400, imagecolorallocate( $picture, 170, 20, 40 ) );
		ob_start();
		$back ? imagejpeg( $picture ) : imagepng( $picture );
		return (string) ob_get_clean();
	}

	private function photo( int $id, string $bytes ): void {
		$path = $this->folder . '/' . $id . '-nhan.jpg';
		file_put_contents( $path, $bytes );
		$GLOBALS['opl_test_files'][ $id ] = [ $path, $path ];
	}

	/* ---------- Khóa và cho phép ---------- */

	public function test_the_keys_of_the_app_are_checked_and_sealed(): void {
		$config = new CanvaConfig();
		foreach ( [ [ 'x', self::SECRET ], [ 'OC-AZ1234567890', '' ], [ 'OC-AZ1234567890', 'ngắn' ], [ '<b>OC</b>-AZ12345', self::SECRET ] ] as [ $id, $secret ] ) {
			try {
				$config->save_app( $id, $secret );
				$this->fail( $id );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( 'Chưa lưu', $e->getMessage() );
			}
		}
		$this->assertFalse( $config->has_app() );
		$config->save_app( ' OC-AZ1234567890 ', self::SECRET );
		$this->assertTrue( ( new CanvaConfig() )->has_app() );
		$this->assertFalse( $config->connected(), 'Có khóa chưa phải là đã được cho phép.' );
		$this->assertStringNotContainsString( self::SECRET, (string) json_encode( get_option( CanvaConfig::OPTION ) ) );
		$config->save_app( 'OC-AZ1234567890', '' );
		$this->assertTrue( ( new CanvaConfig() )->has_app(), 'Để trống thì giữ khóa cũ.' );
	}

	public function test_the_page_where_the_owner_allows_the_app(): void {
		$config = new CanvaConfig();
		$config->save_app( 'OC-AZ1234567890', self::SECRET );
		parse_str( (string) parse_url( $config->authorize_url( 'dau-hieu', 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' ), PHP_URL_QUERY ), $ask );
		$this->assertSame( 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', $ask['code_challenge'], 'Ví dụ trong RFC 7636.' );
		$this->assertSame( [ 's256', 'asset:read asset:write', 'code', 'OC-AZ1234567890', 'dau-hieu' ], [ $ask['code_challenge_method'], $ask['scope'], $ask['response_type'], $ask['client_id'], $ask['state'] ] );
		$this->assertStringNotContainsString( '?', $ask['redirect_uri'], 'Canva so từng chữ địa chỉ quay về.' );
	}

	public function test_yes_gives_tokens_that_are_sealed(): void {
		$config = $this->connected();
		$this->assertTrue( $config->connected() );
		$this->assertSame( 'vao-1', $config->token( new Lock() ) );
		$this->assertSame( [], $this->asked, 'Token còn hạn thì không hỏi lại.' );
		$this->assertStringNotContainsString( 'vao-1', (string) json_encode( get_option( CanvaConfig::OPTION ) ) );
	}

	public function test_a_renewal_keeps_the_new_refresh_token(): void {
		$config = $this->connected( 100 );
		$n      = 1;
		$this->world(
			static function () use ( &$n ) {
				return self::tokens( ++$n, 100 );
			}
		);
		$this->assertSame( 'vao-2', $config->token( new Lock() ) );
		$this->assertSame( 'vao-3', ( new CanvaConfig() )->token( new Lock() ) );
		$this->assertStringContainsString( 'refresh_token=lai-1', $this->asked[0][1]['body'] );
		$this->assertStringContainsString( 'refresh_token=lai-2', $this->asked[1][1]['body'], 'Canva đổi refresh token sau mỗi lần dùng.' );
		$this->assertSame( 'Basic ' . base64_encode( 'OC-AZ1234567890:' . self::SECRET ), $this->asked[0][1]['headers']['Authorization'] );
	}

	public function test_a_refusal_ends_the_connection_but_a_busy_server_does_not(): void {
		$config = $this->connected( 100 );
		$this->world( static fn() => [ 503, [] ] );
		try {
			$config->token( new Lock() );
			$this->fail( '503' );
		} catch ( SyncException $e ) {
			$this->assertTrue( $e->is_retryable() );
		}
		$this->assertTrue( ( new CanvaConfig() )->connected(), 'Máy chủ bận thì lần sau thử lại.' );

		$this->world( static fn() => [ 400, [ 'error' => 'invalid_grant' ] ] );
		try {
			$config->token( new Lock() );
			$this->fail( '400' );
		} catch ( SyncException $e ) {
			$this->assertStringContainsString( 'Nối với Canva', $e->getMessage() );
		}
		$this->assertFalse( ( new CanvaConfig() )->connected() );
		$this->assertNotSame( '', ( new CanvaConfig() )->problem() );
	}

	/* ---------- Câu trả lời của Canva ---------- */

	public function test_what_canva_says_is_told_in_plain_words(): void {
		$this->assertStringContainsString( 'hết lượt AI', CanvaClient::problem( 200, [ 'code' => 'quota_exceeded' ] ) );
		$this->assertStringContainsString( 'Nối lại', CanvaClient::problem( 401, [] ) );
		$this->assertSame( 'không làm được, mã 418 (la_lam).', CanvaClient::problem( 418, [ 'code' => 'la_lam', 'message' => 'khong duoc hien' ] ) );
		$this->assertSame( 'không làm được, mã 400.', CanvaClient::problem( 400, [ 'code' => '<script>' ] ) );
	}

	/** @return array<string,array{0:string,1:bool}> */
	public static function refusals(): array {
		return [
			'ảnh không có món nào' => [ 'no_foreground_found', true ],
			'ảnh quá nặng'         => [ 'file_too_big', true ],
			'hết lượt'             => [ 'quota_exceeded', false ],
			'thiếu quyền'          => [ 'missing_scope', false ],
		];
	}

	/** @dataProvider refusals */
	public function test_a_bad_photo_is_not_a_broken_connection( string $code, bool $photo ): void {
		$this->world( static fn() => [ 200, [ 'job' => [ 'id' => 'v1', 'status' => 'failed', 'error' => [ 'code' => $code, 'message' => 'x' ] ] ] ] );
		try {
			( new CanvaClient( 't' ) )->cut_state( 'v1' );
			$this->fail( $code );
		} catch ( SyncException $e ) {
			$this->assertSame( $photo, $e instanceof PhotoException );
		}
	}

	/** @return array<string,array{0:string,1:int,2:bool}> */
	public static function pauses(): array {
		return [
			'gọi nhanh quá thì chờ rồi thử lại'          => [ 'too_many_requests', 429, true ],
			'Canva hỏng tạm thời thì chờ rồi thử lại'    => [ 'internal_error', 503, true ],
			'hết lượt tháng thì dừng, dù mã cũng là 429' => [ 'quota_exceeded', 429, false ],
			'hết lượt tháng thì dừng'                    => [ 'credit_quota_exceeded', 402, false ],
		];
	}

	/** @dataProvider pauses */
	public function test_busy_is_not_the_same_as_used_up( string $code, int $status, bool $again ): void {
		$this->world( static fn() => [ $status, [ 'code' => $code, 'message' => 'x' ] ] );
		try {
			( new CanvaClient( 't' ) )->cut( 'Mabc', 'Opalina 77' );
			$this->fail( $code );
		} catch ( SyncException $e ) {
			$this->assertSame( $again, $e->is_retryable(), $e->getMessage() );
		}
	}

	/* ---------- Tách nền một ảnh ---------- */

	public function test_a_photo_goes_up_is_cut_out_and_waits_for_the_owner(): void {
		$config = $this->connected();
		$cuts   = $this->bucket();
		$this->photo( 77, self::picture( [ 90, 120, 160 ] ) );
		$this->world(
			static function ( string $path, array $args ): array {
				if ( '/asset-uploads' === $path ) {
					return [ 200, [ 'job' => [ 'id' => 'tai', 'status' => 'success', 'asset' => [ 'id' => 'Mabc' ] ] ] ];
				}
				if ( '/image-transformations' === $path ) {
					$ask = json_decode( $args['body'], true );
					return [ 200, [ 'job' => [ 'id' => 'Mabc' === $ask['asset_id'] && 'background_removal' === $ask['transformations'][0]['type'] ? 'tach' : 'sai', 'status' => 'in_progress' ] ] ];
				}
				return [ 200, [ 'job' => [ 'id' => 'tach', 'status' => 'success', 'result' => [ 'url' => 'https://canva.test/kq.png' ] ] ] ];
			}
		);
		$GLOBALS['opl_test_get'] = [ 200, self::picture( null ) ];

		$cutter = new CanvaCutter( $config, new Lock(), $cuts );
		$this->assertFalse( $cutter->step( 77, time() ), 'Hết giờ của lượt này thì để lượt sau làm tiếp.' );
		$this->assertSame( 'cut', get_post_meta( 77, CanvaCutter::META, true )['step'] );
		$this->assertTrue( $cutter->step( 77, time() ) );
		$this->assertSame( [ '/asset-uploads', '/image-transformations', '/image-transformations/tach' ], array_column( $this->asked, 0 ), 'Không tải lên lại từ đầu.' );
		$this->assertSame( "\xFF\xD8", substr( $this->asked[0][1]['body'], 0, 2 ), 'Gửi ảnh JPG.' );
		$this->assertSame( 'Bearer vao-1', $this->asked[0][1]['headers']['Authorization'] );
		$this->assertSame( '', get_post_meta( 77, CanvaCutter::META, true ), 'Xong thì không còn việc dở.' );

		$this->assertNull( $cuts->of( 77 ), 'Chưa duyệt thì chưa dùng.' );
		$this->assertArrayHasKey( 'path', $cuts->waiting( 77 ) );
		$this->assertCount( 2, $this->files, 'Bản lớn và bản nhỏ.' );
		$this->assertStringContainsString( '/tach-nen/nho/', $cuts->waiting_link( 77, true ) );
		$this->assertSame( 1, $cuts->decide( [ 77, 78 ], true ) );
		$this->assertNotNull( $cuts->of( 77 ) );
		$this->assertSame( [], $cuts->waiting( 77 ) );
	}

	public function test_a_refused_cut_out_is_not_used_and_not_made_again(): void {
		$cuts = $this->bucketWithWorld();
		$this->photo( 5, self::picture( [ 90, 120, 160 ] ) );
		$cuts->wait( 5, self::picture( null ) );
		$this->assertSame( 1, $cuts->decide( [ 5 ], false ) );
		$this->assertNull( $cuts->of( 5 ) );
		$this->assertSame( 1, $cuts->waiting( 5 )['no'] );
		$this->assertSame( 0, $cuts->decide( [ 5 ], true ), 'Đã bỏ thì không còn gì để duyệt.' );
		$this->assertSame( '', $cuts->waiting_link( 5, true ) );
		$GLOBALS['opl_test_files'][5] = [ $this->folder . '/khac.jpg', $this->folder . '/khac.jpg' ];
		$this->assertSame( [], $cuts->waiting( 5 ), 'Thay tệp thì là ảnh khác.' );
	}

	private function bucketWithWorld(): CutStore {
		$this->world( static fn() => [ 500, [] ] );
		return $this->bucket();
	}

	public function test_what_canva_gives_back_must_be_a_cut_out(): void {
		$cuts = $this->bucketWithWorld();
		$this->photo( 6, self::picture( [ 90, 120, 160 ] ) );
		foreach ( [ self::picture( [ 90, 120, 160 ] ), 'không phải ảnh' ] as $bytes ) {
			try {
				$cuts->wait( 6, $bytes );
				$this->fail( 'Phải từ chối.' );
			} catch ( PhotoException $e ) {
				$this->assertSame( [], $cuts->waiting( 6 ) );
			}
		}
		$this->expectException( PhotoException::class );
		CutStore::sheet( 999, 2400 );
	}

	/* ---------- Việc tự chạy ---------- */

	public function test_photos_nobody_looked_at_yet(): void {
		foreach ( [ 1, 2, 3, 4 ] as $id ) {
			$GLOBALS['opl_test_files'][ $id ] = [ "/a/$id.jpg", "/a/$id.jpg" ];
		}
		PhotoRole::learn( 2, PhotoRole::ITEM, null );
		CutStore::word( [ 3 ], true );
		$rows = [
			[
				'photos'   => [ 1, 2, 3 ],
				'products' => [ [ 'name' => 'Nhẫn' ] ],
			],
			[
				'photos'   => [ 1, 4 ],
				'products' => [ [ 'name' => 'Dây' ] ],
			],
		];
		$this->assertSame(
			[
				'Nhẫn' => [ 1 ],
				'Dây'  => [ 4 ],
			],
			PhotoJob::unread( $rows )
		);
	}

	public function test_a_new_day_starts_from_zero(): void {
		update_option( PhotoJob::OPTION, [ 'day' => '2020-01-01', 'cuts' => 20, 'asks' => 20, 'stop' => 1 ] );
		$this->assertSame( [ 0, 0, 0 ], [ PhotoJob::today()['cuts'], PhotoJob::today()['asks'], PhotoJob::today()['stop'] ] );
		update_option( PhotoJob::OPTION, [ 'day' => wp_date( 'Y-m-d' ), 'cuts' => 7, 'asks' => 2, 'stop' => 1 ] );
		PhotoJob::again();
		$this->assertSame( [ 7, 2, 0 ], [ PhotoJob::today()['cuts'], PhotoJob::today()['asks'], PhotoJob::today()['stop'] ], 'Thử lại, nhưng vẫn tính số đã dùng trong ngày.' );
	}

	public function test_a_new_version_looks_at_the_photos_before_pictures_are_made(): void {
		$this->assertFalse( PhotoJob::waits(), 'Chủ shop chưa bật tự xử lý thì không chờ gì.' );
		( new CanvaConfig() )->set_auto( true );
		$this->assertTrue( PhotoJob::waits() );
		update_option( PhotoJob::SEEN, OPL_SHOPEE_VERSION );
		$this->assertFalse( PhotoJob::waits(), 'Bản này đã xem hết ảnh.' );
		update_option( PhotoJob::SEEN, '0.1' );
		$this->assertTrue( PhotoJob::waits() );
		update_option( PhotoJob::OPTION, [ 'day' => wp_date( 'Y-m-d' ), 'stop' => 1 ] );
		$this->assertFalse( PhotoJob::waits(), 'AI hay Canva đã từ chối hôm nay thì không giữ kho ảnh lại.' );
	}

	public function test_the_button_for_all_waits_for_the_ai(): void {
		$rows = [
			1 => [ 'kind' => 'todo' ],
			2 => [ 'kind' => 'todo', 'unseen' => true ],
			3 => [ 'kind' => 'todo', 'busy' => true ],
			4 => [ 'kind' => 'done' ],
		];
		$this->assertSame( [ 1 ], array_keys( CatalogDecor::changeable( $rows ) ) );
	}
}
