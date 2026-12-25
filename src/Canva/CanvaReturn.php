<?php
/**
 * The way to Canva and back: the owner presses "Nối với Canva", allows the app there, and Canva sends the browser to
 * /wp-json/opalina-shopee/v1/canva with a code. That address only passes the code on to the admin page, where the login
 * is known. The state is random, single-use, valid for 10 minutes and bound to the login that started it.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Canva;

use Opalina\ShopeeSync\Rest\BotController;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CanvaReturn {

	const NS    = BotController::NS;
	const ROUTE = '/canva';

	const ACTION = 'opl_shopee_decor_canva_back';

	const META = 'opl_shopee_canva_oauth';
	const TTL  = 600;

	public function register(): void {
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					self::NS,
					self::ROUTE,
					[
						'methods'             => 'GET',
						'callback'            => [ self::class, 'pass' ],
						'permission_callback' => '__return_true', // Không làm gì ngoài chuyển tiếp về trang quản trị, nơi kiểm tra quyền và phiên.
					]
				);
			}
		);
	}

	/** Only letters a code or state can have. */
	private static function clean( $value ): string {
		return is_string( $value ) && preg_match( '/^[A-Za-z0-9._~\/+=-]{1,4096}$/', $value ) ? $value : '';
	}

	public static function pass( \WP_REST_Request $request ): \WP_REST_Response {
		$url = add_query_arg(
			[
				'action' => self::ACTION,
				'state'  => rawurlencode( self::clean( $request->get_param( 'state' ) ) ),
				'code'   => rawurlencode( self::clean( $request->get_param( 'code' ) ) ),
			],
			admin_url( 'admin-post.php' )
		);
		return new \WP_REST_Response(
			null,
			302,
			[
				'Location'        => $url,
				'Cache-Control'   => 'no-store',
				'Referrer-Policy' => 'no-referrer',
			]
		);
	}

	private static function binding(): string {
		return hash_hmac( 'sha256', (string) wp_get_session_token(), wp_salt( 'nonce' ) );
	}

	/** @return string Page of Canva to send the owner to. */
	public static function start( CanvaConfig $config ): string {
		$state    = bin2hex( random_bytes( 24 ) );
		$verifier = bin2hex( random_bytes( 40 ) );
		update_user_meta(
			get_current_user_id(),
			self::META,
			[
				'hash'     => hash( 'sha256', $state ),
				'verifier' => $verifier,
				'expires'  => time() + self::TTL,
				'binding'  => self::binding(),
			]
		);
		return $config->authorize_url( $state, $verifier );
	}

	/**
	 * The owner is back.
	 *
	 * @throws SyncException When this is not the visit that was started, or Canva refuses.
	 */
	public static function finish( CanvaConfig $config, string $state, string $code ): void {
		$user  = get_current_user_id();
		$saved = get_user_meta( $user, self::META, true );
		// Xóa trước khi dùng: state chỉ hợp lệ một lần kể cả khi hai yêu cầu đến cùng lúc.
		if ( ! is_array( $saved ) || ! delete_user_meta( $user, self::META, $saved ) ) {
			throw new SyncException( 'phiên nối không hợp lệ hoặc đã được dùng. Bấm "Nối với Canva" lại.' );
		}
		if ( '' === $state || ! hash_equals( (string) $saved['hash'], hash( 'sha256', $state ) ) || (int) $saved['expires'] < time() || ! hash_equals( (string) $saved['binding'], self::binding() ) ) {
			throw new SyncException( 'phiên nối đã hết hạn hoặc không khớp. Bấm "Nối với Canva" lại.' );
		}
		if ( '' === self::clean( $code ) ) {
			throw new SyncException( 'Canva chưa cho phép. Bấm "Nối với Canva" lại rồi chọn Allow.' );
		}
		$config->accept( $code, (string) $saved['verifier'] );
	}
}
