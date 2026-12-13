<?php
namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Api\Signer;
use PHPUnit\Framework\TestCase;

final class SignerTest extends TestCase {

	public function test_public_signature_concatenates_partner_path_timestamp(): void {
		$expected = hash_hmac( 'sha256', '1000001/api/v2/auth/token/get1700000000', 'secret' );
		$this->assertSame( $expected, Signer::sign( 1000001, '/api/v2/auth/token/get', 1700000000, 'secret' ) );
	}

	public function test_shop_signature_appends_token_and_shop(): void {
		$expected = hash_hmac( 'sha256', '1000001/api/v2/order/get_order_list1700000000tok123456', 'secret' );
		$this->assertSame( $expected, Signer::sign( 1000001, '/api/v2/order/get_order_list', 1700000000, 'secret', 'tok', '123456' ) );
	}

	public function test_verify_push(): void {
		$url  = 'https://opalina.vn/wp-json/opalina-shopee/v1/push';
		$body = '{"code":3,"shop_id":1,"data":{"ordersn":"ABC"}}';
		$auth = hash_hmac( 'sha256', $url . '|' . $body, 'key' );

		$this->assertTrue( Signer::verify_push( $url, $body, 'key', $auth ) );
		$this->assertTrue( Signer::verify_push( $url, $body, 'key', strtoupper( $auth ) ) );
		$this->assertFalse( Signer::verify_push( $url, $body . ' ', 'key', $auth ) );
		$this->assertFalse( Signer::verify_push( $url, $body, 'other', $auth ) );
		$this->assertFalse( Signer::verify_push( $url, $body, 'key', '' ) );
		$this->assertFalse( Signer::verify_push( $url, $body, '', $auth ) );
	}
}
