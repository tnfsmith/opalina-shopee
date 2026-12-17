<?php
namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class VaultTest extends TestCase {

	public function test_round_trip(): void {
		$vault  = new Vault();
		$data   = [
			'partner_id'  => 123,
			'partner_key' => 'abc/def+ghi',
			'note'        => 'Tiếng Việt',
		];
		$sealed = $vault->seal( $data );
		$this->assertStringNotContainsString( 'abc/def', $sealed );
		$this->assertSame( $data, $vault->unseal( $sealed ) );
	}

	public function test_each_seal_uses_a_new_iv(): void {
		$vault = new Vault();
		$this->assertNotSame( $vault->seal( [ 'a' => 1 ] ), $vault->seal( [ 'a' => 1 ] ) );
	}

	public function test_tampering_is_detected(): void {
		$vault  = new Vault();
		$raw    = base64_decode( $vault->seal( [ 'a' => 1 ] ) );
		$raw[30] = chr( ord( $raw[30] ) ^ 1 );
		$this->expectException( SyncException::class );
		$vault->unseal( base64_encode( $raw ) );
	}

	public function test_contexts_are_isolated(): void {
		$sealed = Vault::legacy()->seal( [ 'a' => 1 ] );
		$this->assertSame( [ 'a' => 1 ], Vault::legacy()->unseal( $sealed ) );
		$this->expectException( SyncException::class );
		( new Vault() )->unseal( $sealed );
	}

	public function test_garbage_is_rejected(): void {
		$this->expectException( SyncException::class );
		( new Vault() )->unseal( 'not-base64!' );
	}

	/** Push Partner Key được lưu riêng, giữ lại khi ngắt kết nối shop, và wp-config.php thắng CSDL. */
	public function test_the_push_key_is_kept_apart(): void {
		$GLOBALS['opl_test_options'] = [];
		$store                       = new \Opalina\ShopeeSync\Auth\CredentialStore();
		$store->save( 'sandbox', [ 'partner_id' => 7, 'partner_key' => 'api-key', 'push_key' => 'push-key', 'shop_id' => 9, 'access_token' => 'a', 'refresh_token' => 'r' ] );
		$this->assertSame( [ 'api-key', 'push-key' ], [ $store->get( 'sandbox' )['partner_key'], $store->get( 'sandbox' )['push_key'] ] );
		$this->assertStringNotContainsString( 'push-key', (string) get_option( \Opalina\ShopeeSync\Auth\CredentialStore::PREFIX . 'sandbox' ) );
		$store->disconnect( 'sandbox' );
		$this->assertSame( [ 'push-key', 0 ], [ $store->get( 'sandbox' )['push_key'], $store->get( 'sandbox' )['shop_id'] ] );
		$GLOBALS['opl_test_options'] = [];
	}
}
