<?php
/**
 * Shopee push endpoint: POST /wp-json/opalina-shopee/v1/push
 *
 * Shopee signs each push with HMAC-SHA256(url|body, partner_key) and expects
 * HTTP 2xx with an empty body. Work is queued, never done inline.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Push;

use Opalina\ShopeeSync\Api\Signer;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\ClientIp;
use Opalina\ShopeeSync\Sync\PushQueue;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class PushController {

	const NS    = 'opalina-shopee/v1';
	const ROUTE = '/push';

	const CODE_SHOP_AUTH       = 1;
	const CODE_SHOP_DEAUTH     = 2;
	const CODE_ORDER_STATUS    = 3;
	const CODE_TRACKING_NO     = 4;
	const CODE_AUTH_EXPIRY     = 12;
	const LAST_PUSH_OPTION     = 'opl_shopee_last_push';
	const INVALID_LOG_THROTTLE = 'opl_shopee_push_invalid_logged';

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_filter( 'rest_pre_serve_request', [ $this, 'empty_body' ], 10, 3 );
	}

	public function routes(): void {
		register_rest_route(
			self::NS,
			self::ROUTE,
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'handle' ],
					'permission_callback' => '__return_true', // Xác thực bằng chữ ký Shopee bên trong.
				],
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'ping' ],
					'permission_callback' => '__return_true',
				],
			]
		);
	}

	/** URL to paste into Shopee Open Platform Console → App → Push Mechanism. */
	public static function url(): string {
		return (string) apply_filters( 'opl_shopee_push_url', rest_url( self::NS . self::ROUTE ) );
	}

	public function ping(): \WP_REST_Response {
		return new \WP_REST_Response( null, 200 );
	}

	public function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$ok    = new \WP_REST_Response( null, 200 );
		$body  = (string) $request->get_body();
		$env   = $this->plugin->settings()->active_env();
		$creds = $this->plugin->credentials()->get( $env );
		// Shopee ký push bằng Push Partner Key riêng; Partner Key gọi API chỉ để dự phòng.
		$keys  = array_values( array_unique( array_filter( [ (string) $creds['push_key'], (string) $creds['partner_key'] ] ) ) );
		$auth  = (string) $request->get_header( 'authorization' );
		$valid = false;
		foreach ( '' !== $auth && strlen( $body ) <= 65536 ? $keys : [] as $key ) {
			$valid = $valid || $this->verified( $body, $key, $auth );
		}
		if ( ! $valid ) {
			if ( ! get_transient( self::INVALID_LOG_THROTTLE ) ) {
				set_transient( self::INVALID_LOG_THROTTLE, 1, 10 * MINUTE_IN_SECONDS );
				$this->plugin->logger()->warning( 'push', 'Bỏ qua push không có chữ ký hợp lệ.' . ( '' === (string) $creds['push_key'] ? ' Hãy nhập Push Partner Key ở Cài đặt (lấy ở Console → Push Mechanism).' : '' ), [ 'ip' => ClientIp::get() ] );
			}
			return $ok;
		}

		$push = json_decode( $body, true );
		if ( ! is_array( $push ) ) {
			return $ok;
		}
		$code    = (int) ( $push['code'] ?? 0 );
		$data    = is_array( $push['data'] ?? null ) ? $push['data'] : [];
		$shop_id = (int) ( $push['shop_id'] ?? ( $data['shop_id'] ?? 0 ) );

		update_option(
			self::LAST_PUSH_OPTION,
			[
				'time' => time(),
				'code' => $code,
			],
			false
		);

		if ( $shop_id && $shop_id !== (int) $creds['shop_id'] ) {
			$this->plugin->logger()->info( 'push', 'Bỏ qua push của shop khác (' . $shop_id . ').' );
			return $ok;
		}

		switch ( $code ) {
			case self::CODE_ORDER_STATUS:
			case self::CODE_TRACKING_NO:
				$sn = $data['ordersn'] ?? ( $data['order_sn'] ?? '' );
				if ( is_string( $sn ) && PushQueue::add( $sn, $code ) ) {
					$this->plugin->scheduler()->enqueue( Scheduler::H_PUSH, 10 );
				}
				break;
			case self::CODE_SHOP_DEAUTH:
				// Không dừng đồng bộ chỉ vì một tin push: nếu shop hủy thật, lần gọi Shopee tới bị từ chối và plugin tự báo lỗi kết nối.
				$this->plugin->logger()->warning( 'push', 'Shopee báo shop ' . $shop_id . ' hủy ủy quyền ứng dụng. Nếu đúng, lần đồng bộ tới sẽ báo lỗi kết nối và cần bấm "Kết nối lại" ở Cài đặt.' );
				break;
			case self::CODE_AUTH_EXPIRY:
				$this->plugin->notifier()->alert( 'auth_expiry', 'Shopee báo quyền truy cập shop ' . (int) $creds['shop_id'] . ' sắp hết hạn. Vào Shopee Sync → Cài đặt và bấm "Kết nối lại" để gia hạn.' );
				break;
			case self::CODE_SHOP_AUTH:
				$this->plugin->logger()->info( 'push', 'Shopee thông báo shop ' . $shop_id . ' vừa ủy quyền ứng dụng.' );
				break;
			default:
				$this->plugin->logger()->info( 'push', 'Nhận push mã ' . $code . ' (không xử lý).' );
		}
		return $ok;
	}

	private function verified( string $body, string $key, string $auth ): bool {
		$urls = [ self::url() ];
		if ( isset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'] ) ) {
			// Chỉ dùng để so khớp HMAC, giữ nguyên từng byte (bỏ ký tự điều khiển).
			$host   = preg_replace( '/[^\x21-\x7E]/', '', wp_unslash( $_SERVER['HTTP_HOST'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$uri    = preg_replace( '/[^\x21-\x7E]/', '', wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$urls[] = ( is_ssl() ? 'https' : 'http' ) . '://' . $host . $uri;
		}
		foreach ( array_unique( $urls ) as $url ) {
			if ( Signer::verify_push( $url, $body, $key, $auth ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Shopee wants an empty response body.
	 *
	 * @param bool             $served  Served.
	 * @param mixed            $result  Result.
	 * @param \WP_REST_Request $request Request.
	 */
	public function empty_body( $served, $result, $request ): bool {
		if ( $request instanceof \WP_REST_Request && '/' . self::NS . self::ROUTE === $request->get_route() ) {
			return true;
		}
		return (bool) $served;
	}
}
