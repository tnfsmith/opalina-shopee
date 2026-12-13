<?php
/**
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Auth\BotToken;
use PHPUnit\Framework\TestCase;

final class BotTokenTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	protected function tearDown(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	public function test_key_is_stored_only_as_hash(): void {
		$this->assertNull( BotToken::info() );
		$this->assertFalse( BotToken::verify( 'oplbot_anything' ) );

		$key = BotToken::create();
		$this->assertMatchesRegularExpression( '/^oplbot_[0-9a-f]{48}$/', $key );
		$this->assertTrue( BotToken::verify( $key ) );
		$this->assertFalse( BotToken::verify( $key . 'x' ) );
		$this->assertFalse( BotToken::verify( substr( $key, 7 ) ) );
		$this->assertFalse( BotToken::verify( '' ) );

		$stored = (string) json_encode( $GLOBALS['opl_test_options'] );
		$this->assertStringNotContainsString( substr( $key, 7 ), $stored );
		$info = BotToken::info();
		$this->assertNotNull( $info );
		$this->assertSame( hash( 'sha256', $key ), $info['hash'] );
		$this->assertStringNotContainsString( substr( $key, 7, 40 ), (string) $info['hint'] );
	}

	public function test_new_key_replaces_old_and_revoke_disables(): void {
		$old = BotToken::create();
		$new = BotToken::create();
		$this->assertFalse( BotToken::verify( $old ) );
		$this->assertTrue( BotToken::verify( $new ) );

		BotToken::touch();
		$this->assertGreaterThan( 0, (int) BotToken::info()['last_used'] );

		BotToken::revoke();
		$this->assertFalse( BotToken::verify( $new ) );
		$this->assertNull( BotToken::info() );
	}
}
