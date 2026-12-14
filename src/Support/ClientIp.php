<?php
/**
 * The address of whoever called the site, also when the site sits behind Cloudflare.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

defined( 'ABSPATH' ) || exit;

final class ClientIp {

	/**
	 * Cloudflare's addresses (https://www.cloudflare.com/ips/, 14/12/2026). A request that comes from one of them
	 * carries the caller's own address in CF-Connecting-IP. From any other address that header is ignored: anyone
	 * calling the server directly could write it. The filter opl_shopee_trusted_proxies changes the list.
	 */
	const CLOUDFLARE = [
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	];

	/**
	 * The caller of this request. When the web server already gives the caller's own address in REMOTE_ADDR (for
	 * OpenLiteSpeed: "Use Client IP in Header" with Cloudflare trusted), that address is not Cloudflare's and is used.
	 */
	public static function get(): string {
		$proxies = apply_filters( 'opl_shopee_trusted_proxies', self::CLOUDFLARE );
		return self::from(
			[
				'REMOTE_ADDR'           => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'HTTP_CF_CONNECTING_IP' => isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '',
			],
			is_array( $proxies ) ? $proxies : self::CLOUDFLARE
		);
	}

	/**
	 * @param array<string,mixed> $server  REMOTE_ADDR and HTTP_CF_CONNECTING_IP.
	 * @param array<int,mixed>    $proxies Ranges (CIDR) whose CF-Connecting-IP is trusted.
	 */
	public static function from( array $server, array $proxies ): string {
		$remote = self::valid( $server['REMOTE_ADDR'] ?? '' );
		if ( '' === $remote ) {
			return '';
		}
		$client = self::valid( $server['HTTP_CF_CONNECTING_IP'] ?? '' );
		return '' !== $client && self::in_ranges( $remote, $proxies ) ? $client : $remote;
	}

	/**
	 * @param array<int,mixed> $ranges Ranges (CIDR, or one address).
	 */
	public static function in_ranges( string $ip, array $ranges ): bool {
		foreach ( $ranges as $range ) {
			if ( is_string( $range ) && self::in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether $ip is in $cidr ("173.245.48.0/20", "2400:cb00::/32" or one address). An IPv4 address written as IPv6
	 * ("::ffff:173.245.48.1") counts as IPv4.
	 */
	public static function in_range( string $ip, string $cidr ): bool {
		$parts = explode( '/', trim( $cidr ), 2 );
		$addr  = self::packed( $ip );
		$net   = self::packed( $parts[0] );
		if ( '' === $addr || '' === $net || strlen( $addr ) !== strlen( $net ) ) {
			return false;
		}
		$size = strlen( $addr ) * 8;
		if ( isset( $parts[1] ) && ! preg_match( '/^\d{1,3}$/', $parts[1] ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : $size;
		if ( $bits > $size ) {
			return false;
		}
		$bytes = intdiv( $bits, 8 );
		if ( substr( $addr, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $addr[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask );
	}

	/** Binary form of an address (4 bytes for IPv4, IPv4-mapped IPv6 included; 16 for IPv6), '' when invalid. */
	private static function packed( string $ip ): string {
		$ip = trim( $ip );
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$bin = inet_pton( $ip );
		if ( ! is_string( $bin ) ) {
			return '';
		}
		if ( 16 === strlen( $bin ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $bin, 0, 12 ) ) {
			return substr( $bin, 12 );
		}
		return $bin;
	}

	/**
	 * @param mixed $value Address from the request.
	 */
	private static function valid( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return false !== filter_var( $value, FILTER_VALIDATE_IP ) ? $value : '';
	}
}
