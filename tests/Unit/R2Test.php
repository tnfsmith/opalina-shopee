<?php
/**
 * The private picture bucket: requests are signed the way Amazon documents it, keys never leave the vault in the
 * clear, and only an address at Cloudflare is accepted.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Storage\AwsV4;
use Opalina\ShopeeSync\Storage\R2;
use Opalina\ShopeeSync\Storage\R2Config;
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
		$this->assertSame( self::URL, R2Config::address( ' ' . self::URL . '/ ' ) );
		$this->assertSame( self::URL, R2Config::address( substr( self::URL, 8 ) ) );
		$this->assertSame( str_replace( '.r2.', '.eu.r2.', self::URL ), R2Config::address( str_replace( '.r2.', '.eu.r2.', self::URL ) ) );
		foreach ( [ '', 'opalina-trang-tri', dirname( self::URL ), str_replace( 'https', 'http', self::URL ), self::URL . '/anh', self::URL . '?a=1', str_replace( '.com', '.com.example.net', self::URL ), 'https://pub-0123456789abcdef0123456789abcdef.r2.dev/anh', "https://a@evil.example/\n" . self::URL ] as $bad ) {
			$this->assertSame( '', R2Config::address( $bad ), $bad );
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
		$config = new R2Config();
		$this->assertTrue( $config->save( self::URL, $id, $secret ) );
		$this->assertNull( ( new R2Config() )->client(), 'Chưa thử nối thì chưa dùng.' );
		$config->check();
		$this->assertStringNotContainsString( $secret, (string) wp_json_encode( $GLOBALS['opl_test_options'] ) );
		$this->assertStringNotContainsString( $id, (string) wp_json_encode( $GLOBALS['opl_test_options'] ) );
		$saved = new R2Config();
		$this->assertSame( [ 'opalina-trang-tri', 'a1a1' ], [ $saved->bucket(), $saved->tail() ] );
		$r2 = $saved->client();
		$this->assertInstanceOf( R2::class, $r2 );
		$this->assertStringNotContainsString( $secret, $r2->link( 'a/b.jpg' ) );
		$this->assertFalse( $saved->save( self::URL, '', '' ), 'Để trống thì giữ khóa cũ.' );
		$this->assertTrue( $saved->save( self::URL . '-2', '', '' ), 'Kho khác.' );
		foreach ( [ [ $id, '' ], [ '', $secret ], [ 'x', $secret ] ] as [ $one, $two ] ) {
			try {
				( new R2Config() )->save( self::URL, $one, $two );
				$this->fail( 'Phải có đủ hai khóa.' );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( 'Secret Access Key', $e->getMessage() );
			}
		}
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
