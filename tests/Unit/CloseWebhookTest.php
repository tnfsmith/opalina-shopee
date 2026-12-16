<?php
/**
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Accounting\CloseWebhook;
use Opalina\ShopeeSync\Auth\BotToken;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class CloseWebhookTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	protected function tearDown(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	public function test_signature_can_be_checked_with_the_bot_key(): void {
		$key  = BotToken::create();
		$info = BotToken::info();
		$this->assertNotNull( $info );
		$body = (string) wp_json_encode( CloseWebhook::payload( CloseWebhook::EVENT_CLOSED, [ '2026-12-14' ], 7, '2026-12-14' ) );

		// n8n chỉ có khóa bot: tính SHA-256 (hex) của khóa rồi HMAC thân yêu cầu.
		$expected = 'sha256=' . hash_hmac( 'sha256', $body, hash( 'sha256', $key ) );
		$this->assertSame( $expected, CloseWebhook::signature( $body, $info['hash'] ) );
		$this->assertNotSame( $expected, CloseWebhook::signature( $body . ' ', $info['hash'] ) );
	}

	public function test_payload_has_dates_only(): void {
		$p = CloseWebhook::payload( CloseWebhook::EVENT_CLOSED, [ '2026-12-14', '2026-12-13' ], 7, '2026-12-14' );
		$this->assertSame( [ 'event', 'site', 'shop_id', 'dates', 'from', 'to', 'closed_through', 'sent_at', 'version' ], array_keys( $p ) );
		$this->assertSame( [ '2026-12-13', '2026-12-14' ], $p['dates'] );
		$this->assertSame( '2026-12-13', $p['from'] );
		$this->assertSame( '2026-12-14', $p['to'] );
		$this->assertSame( 7, $p['shop_id'] );

		$test = CloseWebhook::payload( CloseWebhook::EVENT_TEST, [], 7, null );
		$this->assertSame( [], $test['dates'] );
		$this->assertNull( $test['from'] );
		$this->assertNull( $test['to'] );
	}

	public function test_url_must_be_plain_https(): void {
		$ok = 'https://n8n.example.com/webhook/0f6c2a9e-opl-ke-toan';
		$this->assertSame( $ok, CloseWebhook::sanitize_url( '  ' . $ok . ' ' ) );
		$this->assertSame( 'https://n8n.example.com:8443/webhook/x?a=1', CloseWebhook::sanitize_url( 'https://n8n.example.com:8443/webhook/x?a=1' ) );
		$this->assertSame( '', CloseWebhook::sanitize_url( 'http://n8n.example.com/webhook/x' ) );
		$this->assertSame( '', CloseWebhook::sanitize_url( 'https://user:pass@n8n.example.com/webhook/x' ) );
		$this->assertSame( '', CloseWebhook::sanitize_url( 'https:///webhook/x' ) );
		$this->assertSame( '', CloseWebhook::sanitize_url( 'https://n8n.example.com/web hook' ) );
		$this->assertSame( '', CloseWebhook::sanitize_url( 'javascript:alert(1)' ) );
		$this->assertSame( '', CloseWebhook::sanitize_url( 'https://n8n.example.com/' . str_repeat( 'a', 500 ) ) );
		$this->assertSame( '', CloseWebhook::sanitize_url( null ) );
		$this->assertSame( '', CloseWebhook::sanitize_url( '' ) );
	}

	public function test_sends_on_closing_only_when_switched_on(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$saved                    = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb']          = new SqliteWpdb();
		$GLOBALS['opl_test_http'] = [];
		$GLOBALS['wpdb']->exec( 'CREATE TABLE wp_opl_shopee_log (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at INTEGER, level TEXT, channel TEXT, message TEXT, context TEXT)' );
		BotToken::create();
		$url = 'https://n8n.example.com/webhook/x';
		try {
			// Bản 0.12.0 chỉ lưu địa chỉ: nâng cấp xong là không gửi khi chốt sổ nữa, địa chỉ vẫn còn.
			update_option( Settings::OPTION, [ 'close_webhook_url' => $url ] );
			$settings = new Settings();
			$hook     = new CloseWebhook( $settings, new Logger() );
			$this->assertSame( $url, $settings->get( 'close_webhook_url' ) );
			$this->assertFalse( $settings->get( 'close_webhook_on_close' ) );
			$hook->on_closed( [ '2026-12-14' ], 7, '2026-12-14' );
			$this->assertSame( [], $GLOBALS['opl_test_http'] );

			// Gửi thử vẫn chạy khi đang tắt.
			$this->assertTrue( $hook->test( 7 )['ok'] );
			$this->assertCount( 1, $GLOBALS['opl_test_http'] );

			$settings->update( [ 'close_webhook_on_close' => true ] );
			$this->assertTrue( ( new Settings() )->get( 'close_webhook_on_close' ) );
			$hook->on_closed( [ '2026-12-14' ], 7, '2026-12-14' );
			$this->assertCount( 2, $GLOBALS['opl_test_http'] );
			$this->assertSame( $url, $GLOBALS['opl_test_http'][1][0] );
			$body = json_decode( $GLOBALS['opl_test_http'][1][1]['body'], true );
			$this->assertSame( [ '2026-12-14' ], $body['dates'] );

			// Bật mà không có địa chỉ, hoặc không có ngày mới: không gửi.
			$hook->on_closed( [], 7, '2026-12-14' );
			$settings->update( [ 'close_webhook_url' => '' ] );
			$hook->on_closed( [ '2026-12-15' ], 7, '2026-12-15' );
			$this->assertCount( 2, $GLOBALS['opl_test_http'] );
		} finally {
			$GLOBALS['wpdb'] = $saved;
		}
	}
}
