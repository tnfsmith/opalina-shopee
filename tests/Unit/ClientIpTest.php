<?php
/**
 * The caller's address behind Cloudflare (issue #8).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Support\ClientIp;
use PHPUnit\Framework\TestCase;

final class ClientIpTest extends TestCase {

	public function test_cloudflare_header_is_trusted_only_from_cloudflare(): void {
		$cf = ClientIp::CLOUDFLARE;
		$this->assertSame( '113.161.5.6', ClientIp::from( [ 'REMOTE_ADDR' => '162.158.12.34', 'HTTP_CF_CONNECTING_IP' => '113.161.5.6' ], $cf ) );
		$this->assertSame( '2001:db8::7', ClientIp::from( [ 'REMOTE_ADDR' => '2606:4700:10::6816:1', 'HTTP_CF_CONNECTING_IP' => '2001:db8::7' ], $cf ) );
		$this->assertSame( '113.161.5.6', ClientIp::from( [ 'REMOTE_ADDR' => '::ffff:172.70.1.2', 'HTTP_CF_CONNECTING_IP' => '113.161.5.6' ], $cf ) );

		// Gọi thẳng vào máy chủ với header giả: bỏ qua header.
		$this->assertSame( '113.161.5.6', ClientIp::from( [ 'REMOTE_ADDR' => '113.161.5.6', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4' ], $cf ) );
		// Máy chủ đã khôi phục IP thật (OpenLiteSpeed "Trusted IP Only"): dùng REMOTE_ADDR.
		$this->assertSame( '113.161.5.6', ClientIp::from( [ 'REMOTE_ADDR' => '113.161.5.6' ], $cf ) );
		// Header không phải địa chỉ IP: dùng REMOTE_ADDR.
		$this->assertSame( '162.158.12.34', ClientIp::from( [ 'REMOTE_ADDR' => '162.158.12.34', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4, 5.6.7.8' ], $cf ) );
		$this->assertSame( '162.158.12.34', ClientIp::from( [ 'REMOTE_ADDR' => '162.158.12.34', 'HTTP_CF_CONNECTING_IP' => '' ], $cf ) );
		$this->assertSame( '', ClientIp::from( [], $cf ) );
		$this->assertSame( '', ClientIp::from( [ 'REMOTE_ADDR' => 'not-an-ip', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4' ], $cf ) );
		// Không tin proxy nào.
		$this->assertSame( '162.158.12.34', ClientIp::from( [ 'REMOTE_ADDR' => '162.158.12.34', 'HTTP_CF_CONNECTING_IP' => '113.161.5.6' ], [] ) );
	}

	public function test_in_range(): void {
		$this->assertTrue( ClientIp::in_range( '173.245.48.0', '173.245.48.0/20' ) );
		$this->assertTrue( ClientIp::in_range( '173.245.63.255', '173.245.48.0/20' ) );
		$this->assertFalse( ClientIp::in_range( '173.245.64.0', '173.245.48.0/20' ) );
		$this->assertFalse( ClientIp::in_range( '173.245.47.255', '173.245.48.0/20' ) );
		$this->assertTrue( ClientIp::in_range( '162.159.255.255', '162.158.0.0/15' ) );
		$this->assertFalse( ClientIp::in_range( '162.160.0.0', '162.158.0.0/15' ) );
		$this->assertTrue( ClientIp::in_range( '2a06:98c7:ffff::1', '2a06:98c0::/29' ) );
		$this->assertFalse( ClientIp::in_range( '2a06:98c8::1', '2a06:98c0::/29' ) );
		$this->assertTrue( ClientIp::in_range( '10.1.2.3', '0.0.0.0/0' ) );
		$this->assertTrue( ClientIp::in_range( '10.1.2.3', '10.1.2.3' ) );
		$this->assertFalse( ClientIp::in_range( '10.1.2.4', '10.1.2.3' ) );
		// Khác họ địa chỉ, tiền tố sai, địa chỉ sai.
		$this->assertFalse( ClientIp::in_range( '2400:cb00::1', '173.245.48.0/20' ) );
		$this->assertFalse( ClientIp::in_range( '10.1.2.3', '10.0.0.0/33' ) );
		$this->assertFalse( ClientIp::in_range( '10.1.2.3', '10.0.0.0/x' ) );
		$this->assertFalse( ClientIp::in_range( '10.1.2.3', '10.0.0.0/' ) );
		$this->assertFalse( ClientIp::in_range( 'x', '10.0.0.0/8' ) );
		$this->assertTrue( ClientIp::in_ranges( '104.21.1.1', ClientIp::CLOUDFLARE ) );
		$this->assertFalse( ClientIp::in_ranges( '104.28.1.1', ClientIp::CLOUDFLARE ) );
		$this->assertFalse( ClientIp::in_ranges( '8.8.8.8', ClientIp::CLOUDFLARE ) );
	}
}
