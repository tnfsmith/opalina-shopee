<?php
namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Api\Client;
use Opalina\ShopeeSync\Api\Signer;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase {

	public function test_build_query_repeats_array_keys_and_spells_booleans(): void {
		$this->assertSame(
			'item_status=NORMAL&item_status=BANNED&flag=true&off=false&name=a%20b',
			Client::build_query(
				[
					'item_status' => [ 'NORMAL', 'BANNED' ],
					'flag'        => true,
					'off'         => false,
					'name'        => 'a b',
				]
			)
		);
	}

	public function test_decode_success_keeps_big_ints_as_strings(): void {
		$data = Client::decode( 200, '{"error":"","response":{"id":12345678901234567890}}' );
		$this->assertSame( '12345678901234567890', $data['response']['id'] );
	}

	public function test_decode_error_classification(): void {
		try {
			Client::decode( 200, '{"error":"error_auth","message":"Invalid access_token","request_id":"r1"}' );
			$this->fail( 'Expected exception' );
		} catch ( ApiException $e ) {
			$this->assertTrue( $e->is_auth_error() );
			$this->assertFalse( $e->is_retryable() );
			$this->assertSame( 'r1', $e->request_id() );
		}
		try {
			Client::decode( 429, '{"error":"","message":"too many"}' );
			$this->fail( 'Expected exception' );
		} catch ( ApiException $e ) {
			$this->assertTrue( $e->is_rate_limited() );
		}
		try {
			Client::decode( 502, '<html>' );
			$this->fail( 'Expected exception' );
		} catch ( ApiException $e ) {
			$this->assertTrue( $e->is_retryable() );
		}
	}

	public function test_shop_request_signs_and_sends_get(): void {
		$seen   = [];
		$client = new Client(
			'sandbox',
			1000001,
			'key',
			static function ( $method, $url, $body ) use ( &$seen ) {
				$seen = [ $method, $url, $body ];
				return [ 200, '{"error":"","response":{"ok":true}}' ];
			},
			0
		);
		$data = $client->shop_request( 'GET', '/api/v2/order/get_order_list', [ 'page_size' => 100 ], 55, 'tok' );
		$this->assertTrue( $data['response']['ok'] );
		$this->assertSame( 'GET', $seen[0] );
		$this->assertNull( $seen[2] );
		parse_str( (string) parse_url( $seen[1], PHP_URL_QUERY ), $query );
		$this->assertSame( '55', $query['shop_id'] );
		$this->assertSame( '100', $query['page_size'] );
		$this->assertSame( Signer::sign( 1000001, '/api/v2/order/get_order_list', (int) $query['timestamp'], 'key', 'tok', '55' ), $query['sign'] );
		$this->assertStringStartsWith( 'https://openplatform.sandbox.test-stable.shopee.sg/api/v2/order/get_order_list?', $seen[1] );
	}

	public function test_write_endpoints_are_refused(): void {
		$client = new Client(
			'live',
			1,
			'key',
			static function () {
				return [ 200, '{}' ];
			}
		);
		$this->expectException( SyncException::class );
		$client->shop_request( 'POST', '/api/v2/product/update_price', [], 1, 'tok' );
	}

	/** Ghi được: tồn kho, sản phẩm mới, SKU. Không bao giờ: giá của sản phẩm đang bán, đơn hàng, giao hàng, xóa. */
	public function test_what_can_be_written(): void {
		$this->assertSame( [ '/api/v2/product/update_stock' ], Client::WRITE_PATHS );
		$this->assertSame(
			[ '/api/v2/product/add_item', '/api/v2/product/init_tier_variation', '/api/v2/product/update_item', '/api/v2/product/update_model', '/api/v2/product/unlist_item' ],
			array_keys( Client::CATALOG_PATHS )
		);
		$sent   = [];
		$client = new Client(
			'live',
			1,
			'key',
			static function ( $method, $url, $body ) use ( &$sent ) {
				$sent[] = [ $method, (string) parse_url( $url, PHP_URL_PATH ), $body ];
				return [ 200, '{"error":"","response":{}}' ];
			}
		);
		$client->shop_write( '/api/v2/product/update_stock', [ 'item_id' => 5 ], 1, 'tok' );
		$this->assertSame( [ [ 'POST', '/api/v2/product/update_stock', '{"item_id":5}' ] ], $sent );
		foreach ( [ '/api/v2/product/update_price', '/api/v2/order/cancel_order', '/api/v2/logistics/ship_order', '/api/v2/product/delete_item', '/api/v2/product/delete_model' ] as $path ) {
			try {
				$client->shop_write( $path, [], 1, 'tok' );
				$this->fail( $path );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( 'không nằm trong danh sách', $e->getMessage() );
			}
		}
		// Sản phẩm đang bán chỉ được sửa SKU.
		$client->shop_write( '/api/v2/product/update_item', [ 'item_id' => 5, 'item_sku' => 'A' ], 1, 'tok' );
		$client->shop_write( '/api/v2/product/update_model', [ 'item_id' => 5, 'model' => [ [ 'model_id' => 1, 'model_sku' => 'A' ] ] ], 1, 'tok' );
		$this->assertCount( 3, $sent );
		foreach ( [
			'/api/v2/product/update_item'  => [ 'item_id' => 5, 'original_price' => 1 ],
			'/api/v2/product/update_model' => [ 'item_id' => 5, 'model' => [ [ 'model_id' => 1, 'original_price' => 1 ] ] ],
		] as $path => $body ) {
			try {
				$client->shop_write( $path, $body, 1, 'tok' );
				$this->fail( $path );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( 'original_price', $e->getMessage() );
			}
		}
		$this->assertCount( 3, $sent );
		// Đường đọc không ghi được tồn.
		$this->expectException( SyncException::class );
		$client->shop_request( 'POST', '/api/v2/product/update_stock', [], 1, 'tok' );
	}

	/** Mạng đứt giữa chừng khi tạo sản phẩm: gửi lại ngay là có hai sản phẩm giống nhau. */
	public function test_creating_a_product_is_never_sent_twice(): void {
		$calls  = 0;
		$client = new Client(
			'live',
			1,
			'key',
			static function () use ( &$calls ) {
				++$calls;
				throw new ApiException( 'transport', 'timeout' );
			},
			2
		);
		try {
			$client->shop_write( '/api/v2/product/add_item', [ 'item_name' => 'A' ], 1, 'tok' );
			$this->fail( 'Expected exception' );
		} catch ( ApiException $e ) {
			$this->assertTrue( $e->is_retryable() );
		}
		$this->assertSame( 1, $calls );
	}

	public function test_upload_image_is_multipart_and_signed_without_the_token(): void {
		$seen   = [];
		$client = new Client(
			'live',
			7,
			'key',
			static function ( $method, $url, $body, $type ) use ( &$seen ) {
				$seen = [ $method, $url, $body, $type ];
				return [ 200, '{"error":"","response":{"image_info":{"image_id":"img1"}}}' ];
			}
		);
		$data = $client->upload_image( "\xFF\xD8\xFFbytes", 'image/jpeg', 'OPL PC"1.jpg' );
		$this->assertSame( 'img1', $data['response']['image_info']['image_id'] );
		parse_str( (string) parse_url( $seen[1], PHP_URL_QUERY ), $query );
		$this->assertSame( [ 'partner_id', 'timestamp', 'sign' ], array_keys( $query ) );
		$this->assertSame( Signer::sign( 7, Client::UPLOAD_PATH, (int) $query['timestamp'], 'key' ), $query['sign'] );
		$this->assertSame( 1, preg_match( '#^multipart/form-data; boundary=(\w+)$#', $seen[3], $m ) );
		$this->assertStringContainsString( "--{$m[1]}\r\nContent-Disposition: form-data; name=\"image\"; filename=\"OPL-PC-1.jpg\"\r\nContent-Type: image/jpeg\r\n\r\n\xFF\xD8\xFFbytes\r\n", $seen[2] );
		$this->assertStringEndsWith( "--{$m[1]}--\r\n", $seen[2] );
	}

	public function test_retries_transient_errors_only(): void {
		$calls  = 0;
		$client = new Client(
			'live',
			1,
			'key',
			static function () use ( &$calls ) {
				++$calls;
				return [ 200, '{"error":"error_param","message":"bad"}' ];
			},
			2
		);
		try {
			$client->shop_request( 'GET', '/api/v2/shop/get_shop_info', [], 1, 'tok' );
		} catch ( ApiException $e ) {
			$this->assertSame( 'error_param', $e->error_code() );
		}
		$this->assertSame( 1, $calls );
	}
}
