<?php
/**
 * The private picture bucket: requests are signed the way Amazon documents it, keys never leave the vault in the
 * clear, and only an address at Cloudflare is accepted.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Storage\AwsV4;
use Opalina\ShopeeSync\Storage\R2;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class R2Test extends TestCase {

	/** The example keys of Amazon's own documentation of Signature Version 4. */
	const KEY = [ 'us-east-1', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY' ];

	const URL = 'https://0123456789abcdef0123456789abcdef.r2.cloudflarestorage.com/opalina-trang-tri';

	protected function setUp(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	public function test_signatures_are_those_of_the_documentation(): void {
		$at  = gmmktime( 0, 0, 0, 5, 24, 2013 );
		$get = AwsV4::headers( 'GET', 'https://examplebucket.s3.amazonaws.com/test.txt', [ 'range' => 'bytes=0-9' ], '', self::KEY, $at );
		$this->assertStringEndsWith( 'SignedHeaders=host;range;x-amz-content-sha256;x-amz-date,Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41', $get['authorization'] );
		$this->assertArrayNotHasKey( 'host', $get );
		$put = AwsV4::headers(
			'PUT',
			'https://examplebucket.s3.amazonaws.com/test%24file.text',
			[
				'date'                => 'Fri, 24 May 2013 00:00:00 GMT',
				'x-amz-storage-class' => 'REDUCED_REDUNDANCY',
			],
			'Welcome to Amazon S3.',
			self::KEY,
			$at
		);
		$this->assertStringEndsWith( 'Signature=98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd', $put['authorization'] );
		$this->assertStringEndsWith( '&X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', AwsV4::link( 'https://examplebucket.s3.amazonaws.com/test.txt', 86400, self::KEY, $at ) );
	}

	public function test_only_a_bucket_at_cloudflare(): void {
		$this->assertSame( self::URL, R2Stores::address( ' ' . self::URL . '/ ' ) );
		$this->assertSame( self::URL, R2Stores::address( substr( self::URL, 8 ) ) );
		$this->assertSame( str_replace( '.r2.', '.eu.r2.', self::URL ), R2Stores::address( str_replace( '.r2.', '.eu.r2.', self::URL ) ) );
		foreach ( [ '', 'opalina-trang-tri', dirname( self::URL ), str_replace( 'https', 'http', self::URL ), self::URL . '/anh', self::URL . '?a=1', str_replace( '.com', '.com.example.net', self::URL ), 'https://pub-0123456789abcdef0123456789abcdef.r2.dev/anh', "https://a@evil.example/\n" . self::URL ] as $bad ) {
			$this->assertSame( '', R2Stores::address( $bad ), $bad );
		}
	}

	public function test_keys_are_sealed_and_used_only_after_a_good_check(): void {
		$files                       = [];
		$GLOBALS['opl_test_request'] = static function ( string $url, array $args ) use ( &$files ): array {
			if ( 'PUT' === $args['method'] ) {
				$files[ $url ] = $args['body'];
			}
			return isset( $files[ $url ] ) ? [ 200, $files[ $url ] ] : [ 404, '<Error><Code>NoSuchKey</Code></Error>' ];
		};
		$id     = str_repeat( 'a1', 16 );
		$secret = str_repeat( 'c3', 32 );
		$stores = new R2Stores();
		$kho    = $stores->save( '', self::URL, $id, $secret );
		$this->assertNull( ( new R2Stores() )->client( $kho ), 'Chưa thử nối thì chưa dùng.' );
		$stores->check( $kho );
		$this->assertStringNotContainsString( $secret, (string) wp_json_encode( $GLOBALS['opl_test_options'] ) );
		$this->assertStringNotContainsString( $id, (string) wp_json_encode( $GLOBALS['opl_test_options'] ) );
		$saved = new R2Stores();
		$one   = $saved->all()[ $kho ];
		$this->assertSame( [ 'opalina-trang-tri', 'a1a1', true, false ], [ $one['name'], $one['tail'], $one['ok'], isset( $one['keys'] ) ] );
		$r2 = $saved->client( $kho );
		$this->assertInstanceOf( R2::class, $r2 );
		$this->assertStringNotContainsString( $secret, $r2->link( 'a/b.jpg' ) );
		$this->assertSame( $kho, $saved->save( $kho, self::URL . '-2', '', '', 'Kho chính' ), 'Kho đã có ảnh thì giữ địa chỉ; để trống thì giữ khóa cũ.' );
		$this->assertSame( 'Kho chính', $saved->name( $kho ) );
		foreach ( [ [ $id, '' ], [ '', $secret ], [ 'x', $secret ], [ '', '' ] ] as [ $key, $code ] ) {
			try {
				( new R2Stores() )->save( '', self::URL . '-2', $key, $code );
				$this->fail( 'Phải có đủ hai khóa.' );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( 'Secret Access Key', $e->getMessage() );
			}
		}
		$GLOBALS['opl_test_request'] = static function (): array {
			return [ 500, '' ];
		};
		try {
			$saved->check( $kho );
			$this->fail( 'Kho hỏng.' );
		} catch ( SyncException $e ) {
			$this->assertFalse( $saved->all()[ $kho ]['ok'] );
			$this->assertNotNull( $saved->client( $kho ), 'Lỡ một lần thì ảnh cũ vẫn mở được.' );
		}
	}

	public function test_the_one_bucket_of_before_becomes_the_first_of_the_list(): void {
		$GLOBALS['opl_test_options'][ R2Stores::OPTION ] = [
			'url'  => self::URL,
			'keys' => 'x',
			'ok'   => true,
			'at'   => 1766000000,
		];
		$stores = new R2Stores();
		$this->assertSame( [ md5( self::URL ) ], array_keys( $stores->all() ) );
		$this->assertTrue( $stores->ready() );
		$this->assertSame( md5( self::URL ), $stores->pick( [] ) );
	}

	/**
	 * Three buckets a, b and c.
	 *
	 * @param array<string,array<string,mixed>> $more What is different.
	 */
	private static function three( string $mode, array $more = [] ): R2Stores {
		$stores = [];
		foreach ( [ 'a', 'b', 'c' ] as $id ) {
			$stores[ $id ] = ( $more[ $id ] ?? [] ) + [
				'url'   => self::URL . '-' . $id,
				'ok'    => true,
				'since' => 1,
				'full'  => 1,
			];
		}
		$GLOBALS['opl_test_options'][ R2Stores::OPTION ] = [
			'mode'   => $mode,
			'stores' => $stores,
		];
		return new R2Stores();
	}

	public function test_where_a_new_file_goes(): void {
		$full = R2Stores::GB;
		$one  = self::three( R2Stores::ONE );
		$this->assertSame( 'a', $one->pick( [ 'a' => $full - 1 ] ) );
		$this->assertSame( 'b', $one->pick( [ 'a' => $full ] ), 'Kho chính đầy thì sang kho kế tiếp.' );
		$this->assertSame( 'c', self::three( R2Stores::ONE, [ 'a' => [ 'off' => true ], 'b' => [ 'ok' => false ] ] )->pick( [] ), 'Bỏ qua kho tạm dừng và kho không nối được.' );

		$turn = self::three( R2Stores::TURN );
		$this->assertSame( 'b', $turn->pick( [ 'a' => 50, 'b' => 10, 'c' => 10 ] ), 'Kho đang chứa ít nhất.' );
		$this->assertSame( 'a', $turn->pick( [ 'a' => 50, 'b' => 10, 'c' => 10 ], 'a' ), 'Ảnh của một sản phẩm nằm chung một kho.' );
		$this->assertSame( 'b', $turn->pick( [ 'a' => $full, 'b' => 10, 'c' => 20 ], 'a' ) );

		$time = self::three( R2Stores::TIME, [ 'b' => [ 'from' => '2027-01-01' ], 'c' => [ 'from' => '2027-07-01' ] ] );
		$this->assertSame( [ 'a', 'b', 'b', 'c' ], [ $time->pick( [], '', '2026-12-31' ), $time->pick( [], '', '2027-01-01' ), $time->pick( [], '', '2027-06-30' ), $time->pick( [], '', '2028-01-01' ) ] );
		$this->assertSame( 'b', $time->pick( [ 'c' => $full ], '', '2028-01-01' ), 'Đợt mới đầy thì về đợt trước.' );
		$this->assertSame( 'c', $time->pick( [ 'a' => $full, 'b' => $full ], '', '2026-12-31' ), 'Thà dùng sớm còn hơn không cất được.' );

		$this->expectException( SyncException::class );
		$one->pick( [ 'a' => $full, 'b' => $full, 'c' => $full ] );
	}

	public function test_the_rules_have_to_make_sense(): void {
		$rule = static function ( string $from = '', bool $off = false ): array {
			return [
				'from' => $from,
				'full' => 9,
				'off'  => $off,
			];
		};
		foreach ( [
			'ít nhất một kho'   => [ R2Stores::ONE, [ 'a' => $rule( '', true ), 'b' => $rule( '', true ), 'c' => $rule( '', true ) ] ],
			'ghi ngày bắt đầu'  => [ R2Stores::TIME, [ 'a' => $rule( '31/12/2026' ) ] ],
			'cùng ngày bắt đầu' => [ R2Stores::TIME, [ 'a' => $rule( '2027-01-01' ), 'b' => $rule( '2027-01-01' ) ] ],
		] as $why => [ $mode, $rules ] ) {
			try {
				self::three( R2Stores::ONE )->rule( $mode, $rules, false );
				$this->fail( $why );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( $why, $e->getMessage() );
				$this->assertSame( R2Stores::ONE, ( new R2Stores() )->mode(), 'Sai thì không lưu gì.' );
			}
		}
		self::three( R2Stores::ONE )->rule( R2Stores::TIME, [ 'b' => $rule( '2027-01-01' ) ], true );
		$saved = new R2Stores();
		$this->assertSame( [ R2Stores::TIME, true, '2027-01-01', 9 ], [ $saved->mode(), $saved->originals(), $saved->all()['b']['from'], $saved->all()['b']['full'] ] );
		$saved->lead( 'c' );
		$this->assertSame( [ 'c', 'a', 'b' ], array_keys( ( new R2Stores() )->all() ) );
	}

	public function test_what_a_bucket_says_it_has(): void {
		$asked                       = [];
		$hash                        = md5( 'x' );
		$GLOBALS['opl_test_request'] = static function ( string $url ) use ( &$asked, $hash ): array {
			$asked[] = $url;
			return [ 200, '<ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/"><IsTruncated>' . ( 1 === count( $asked ) ? 'true' : 'false' ) . '</IsTruncated><Contents><Key>a &amp; b/' . count( $asked ) . '.jpg</Key><Size>7</Size><ETag>&quot;' . $hash . '&quot;</ETag></Contents></ListBucketResult>' ];
		};
		$r2  = new R2( self::URL, 'id', 'secret' );
		$one = $r2->files();
		$this->assertSame( [ 'a & b/1.jpg' => [ 'bytes' => 7, 'hash' => $hash ] ], $one['files'] );
		$this->assertSame( '', $r2->files( $one['next'] )['next'] );
		$this->assertSame( self::URL . '?list-type=2&max-keys=1000&start-after=a%20%26%20b%2F1.jpg', $asked[1] );
	}

	/** @dataProvider half_lists */
	public function test_half_a_list_is_not_a_loss( string $answer ): void {
		$GLOBALS['opl_test_request'] = static function () use ( $answer ): array {
			return [ 200, $answer ];
		};
		$this->expectException( SyncException::class );
		( new R2( self::URL, 'id', 'secret' ) )->files();
	}

	/** @return array<string,string[]> */
	public static function half_lists(): array {
		return [
			'trang khác'    => [ '<html><body>OK</body></html>' ],
			'trống'         => [ '' ],
			'đứt giữa'      => [ '<ListBucketResult><IsTruncated>false</IsTruncated><Contents><Key>a.jpg</Key><Size>7</Size></Contents><Conte' ],
			'còn mà không có' => [ '<ListBucketResult><IsTruncated>true</IsTruncated></ListBucketResult>' ],
		];
	}

	public function test_an_audit_finds_what_is_lost_and_what_is_old(): void {
		$file    = static function ( int $bytes, string $hash ): array {
			return [
				'bytes' => $bytes,
				'hash'  => $hash,
			];
		};
		$records = [
			[ 'id' => 1, 'files' => [ 'a.jpg' => $file( 7, 'x' ) ] ],
			[ 'id' => 2, 'files' => [ 'b.jpg' => $file( 7, 'x' ), 'nho/b.jpg' => $file( 0, '' ) ] ],
			[ 'id' => 3, 'files' => [ 'c.jpg' => $file( 7, 'x' ) ] ],
			[ 'id' => 4, 'files' => [ 'd.jpg' => $file( 7, 'x' ) ] ],
			[ 'id' => 5, 'files' => [ 'e.jpg' => $file( 0, '' ) ] ],
		];
		$found   = StoreFiles::compare(
			$records,
			[
				'a.jpg'     => $file( 7, 'x' ),
				'b.jpg'     => $file( 7, 'x' ),
				'c.jpg'     => $file( 8, 'x' ),
				'd.jpg'     => $file( 7, 'y' ),
				'e.jpg'     => $file( 9, 'z' ),
				'cu.jpg'    => $file( 1, 'q' ),
				R2::PROBE   => $file( 1, 'q' ),
			]
		);
		$this->assertSame( [ 2, 3, 4 ], array_column( $found['lost'], 'id' ), 'Thiếu bản nhỏ, khác cỡ, khác nội dung.' );
		$this->assertSame( [ 'cu.jpg' ], $found['extra'] );
	}

	public function test_errors_say_what_to_do_and_never_repeat_the_answer(): void {
		$this->assertStringContainsString( 'Object Read & Write', R2::problem( 403, '<Error><Code>AccessDenied</Code><Message>x</Message></Error>' ) );
		$this->assertSame( 'trả lời mã 503 (SlowDown).', R2::problem( 503, '<Error><Code>SlowDown</Code></Error>' ) );
		$this->assertSame( 'trả lời mã 403.', R2::problem( 403, '<html><Code>khóa abc</Code></html>' ) );
		foreach ( [ 500 => true, 429 => true, 403 => false ] as $code => $again ) {
			$GLOBALS['opl_test_request'] = static function () use ( $code ): array {
				return [ $code, '' ];
			};
			try {
				( new R2( self::URL, 'id', 'secret' ) )->get( 'x.jpg' );
				$this->fail( 'Mã ' . $code . ' là lỗi.' );
			} catch ( SyncException $e ) {
				$this->assertSame( $again, $e->is_retryable() );
			}
		}
	}

	public function test_names_in_the_bucket_can_be_read(): void {
		$spec = [
			'style'   => 'vong',
			'kind'    => 'cover',
			'sources' => [ 15, 16 ],
		];
		$this->assertSame( 'cover-15', SetStore::slot( $spec ) );
		$this->assertSame( 'san-pham/2001-nhan-ngoc-dep/vong/dai-dien-15.jpg', SetStore::path( $spec, 2001, 'Nhan ngoc đep' ) );
		$this->assertSame( 'gian-hang/vong/dai-dien-15.jpg', SetStore::path( $spec, 0, '' ) );
		$this->assertLessThan( 191, strlen( SetStore::path( [ 'style' => str_repeat( 'x', 32 ) ] + $spec, PHP_INT_MAX, str_repeat( 'mat day ', 40 ) ) ) );
	}
}
