<?php
/**
 * Shopee v2 request signatures and push (webhook) verification.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Api;

defined( 'ABSPATH' ) || exit;

final class Signer {

	/**
	 * Public API: partner_id + path + timestamp.
	 * Shop API:   partner_id + path + timestamp + access_token + shop_id.
	 */
	public static function sign( int $partner_id, string $path, int $timestamp, string $partner_key, string $access_token = '', string $shop_id = '' ): string {
		return hash_hmac( 'sha256', $partner_id . $path . $timestamp . $access_token . $shop_id, $partner_key );
	}

	/**
	 * Push mechanism: Authorization = hex(HMAC-SHA256(url + "|" + raw body, partner_key)).
	 */
	public static function verify_push( string $url, string $body, string $partner_key, string $authorization ): bool {
		$authorization = strtolower( trim( $authorization ) );
		if ( '' === $authorization || '' === $partner_key || '' === $url ) {
			return false;
		}
		return hash_equals( hash_hmac( 'sha256', $url . '|' . $body, $partner_key ), $authorization );
	}
}
