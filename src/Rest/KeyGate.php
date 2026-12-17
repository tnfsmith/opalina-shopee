<?php
/**
 * Lets a program in with its own key: header "X-Opl-Token: <key>" or "Authorization: Bearer <key>".
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Rest;

use Opalina\ShopeeSync\Auth\ApiKey;
use Opalina\ShopeeSync\Support\ClientIp;

defined( 'ABSPATH' ) || exit;

final class KeyGate {

	/** Số lần sai khóa tối đa mỗi IP trong FAIL_WINDOW giây. */
	const MAX_FAILS   = 20;
	const FAIL_WINDOW = 900;

	/**
	 * @param class-string<ApiKey> $kind Which key opens this door.
	 * @return true|\WP_Error
	 */
	public static function check( \WP_REST_Request $request, string $kind ) {
		$token = trim( (string) $request->get_header( 'x-opl-token' ) );
		if ( '' === $token ) {
			$auth = (string) $request->get_header( 'authorization' );
			if ( 0 === stripos( $auth, 'Bearer ' ) ) {
				$token = trim( substr( $auth, 7 ) );
			}
		}
		// Khóa đúng luôn qua: sau Cloudflare, REMOTE_ADDR có thể là IP chung của Cloudflare, nên người đoán khóa
		// không làm bot bị chặn theo. Chỉ các lần sai khóa bị đếm và chặn.
		if ( '' !== $token && $kind::verify( $token ) ) {
			$kind::touch();
			return true;
		}
		$key   = 'opl_shopee_bot_fail_' . md5( ClientIp::get() );
		$fails = (int) get_transient( $key );
		if ( $fails >= self::MAX_FAILS ) {
			return new \WP_Error( 'opl_bot_throttled', 'Sai khóa API quá nhiều lần. Thử lại sau 15 phút.', [ 'status' => 429 ] );
		}
		set_transient( $key, $fails + 1, self::FAIL_WINDOW );
		return new \WP_Error( 'opl_bot_unauthorized', 'Khóa API không hợp lệ hoặc chưa tạo.', [ 'status' => 401 ] );
	}
}
