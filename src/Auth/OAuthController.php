<?php
/**
 * Shop authorization (OAuth-style) with Shopee.
 *
 * Connect: admin-post.php?action=opl_shopee_connect (POST, nonce) → Shopee
 * Callback: admin-post.php?action=opl_shopee_callback&code=…&shop_id=…&state=…
 *
 * The state is random, single-use, valid 10 minutes and bound to the WordPress
 * login session that started the flow.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Auth;

use Opalina\ShopeeSync\Admin\Notice;
use Opalina\ShopeeSync\Api\Environment;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class OAuthController {

	const META = 'opl_shopee_oauth';
	const TTL  = 600;

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'admin_post_opl_shopee_connect', [ $this, 'connect' ] );
		add_action( 'admin_post_opl_shopee_callback', [ $this, 'callback' ] );
		add_action( 'admin_post_nopriv_opl_shopee_callback', [ $this, 'callback_logged_out' ] );
		add_action( 'admin_post_opl_shopee_disconnect', [ $this, 'disconnect' ] );
	}

	public static function callback_url(): string {
		return admin_url( 'admin-post.php?action=opl_shopee_callback' );
	}

	public static function settings_url(): string {
		return admin_url( 'admin.php?page=opl-shopee-settings' );
	}

	public function connect(): void {
		$this->guard( 'opl_shopee_connect' );
		try {
			$env   = Environment::check( isset( $_POST['env'] ) ? sanitize_key( wp_unslash( $_POST['env'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
			$creds = $this->plugin->credentials()->get( $env, true );
			if ( ! CredentialStore::has_partner( $creds ) ) {
				throw new SyncException( 'Hãy lưu Partner ID và Partner Key của môi trường ' . Environment::label( $env ) . ' trước.' );
			}
			if ( Plugin::legacy_active() ) {
				throw new SyncException( 'Hãy tắt snippet cũ "Opalina Shopee Reports" trước khi kết nối.' );
			}
			$state = bin2hex( random_bytes( 24 ) );
			update_user_meta(
				get_current_user_id(),
				self::META,
				[
					'hash'       => hash( 'sha256', $state ),
					'env'        => $env,
					'expires'    => time() + self::TTL,
					'binding'    => self::session_binding(),
					'partner_id' => (int) $creds['partner_id'],
				]
			);
			$url  = add_query_arg(
				[
					'partner_id'    => (int) $creds['partner_id'],
					'auth_type'     => 'seller',
					'redirect_uri'  => rawurlencode( self::callback_url() ),
					'response_type' => 'code',
					'state'         => $state,
				],
				Environment::auth_host( $env ) . '/auth'
			);
			$host = (string) wp_parse_url( Environment::auth_host( $env ), PHP_URL_HOST );
			add_filter(
				'allowed_redirect_hosts',
				static function ( $hosts ) use ( $host ) {
					$hosts[] = $host;
					return $hosts;
				}
			);
			wp_safe_redirect( $url );
			exit;
		} catch ( SyncException $e ) {
			$this->back( 'error', $e->getMessage() );
		}
	}

	public function callback(): void {
		if ( ! Caps::can_manage() ) {
			wp_die( 'Bạn không có quyền kết nối Shopee.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Bảo vệ bằng state một lần gắn với phiên đăng nhập.
		$state   = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code    = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$shop_id = isset( $_GET['shop_id'] ) ? absint( $_GET['shop_id'] ) : 0;
		$main_id = isset( $_GET['main_account_id'] ) ? absint( $_GET['main_account_id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$user_id = get_current_user_id();
		$saved   = get_user_meta( $user_id, self::META, true );
		// Xóa trước khi dùng: state chỉ hợp lệ một lần kể cả khi hai request đến cùng lúc.
		if ( ! is_array( $saved ) || ! delete_user_meta( $user_id, self::META, $saved ) ) {
			$this->back( 'error', 'Phiên kết nối không hợp lệ hoặc đã được dùng. Hãy bấm "Kết nối shop" lại.' );
		}
		try {
			if ( '' === $state || ! hash_equals( (string) $saved['hash'], hash( 'sha256', $state ) )
				|| (int) $saved['expires'] < time()
				|| ! hash_equals( (string) $saved['binding'], self::session_binding() ) ) {
				throw new SyncException( 'Phiên kết nối đã hết hạn hoặc không khớp. Hãy bấm "Kết nối shop" lại.' );
			}
			if ( $main_id && ! $shop_id ) {
				throw new SyncException( 'Bạn đã ủy quyền tài khoản chính (main account). Plugin chỉ hỗ trợ ủy quyền một shop: hãy chọn shop khi ủy quyền.' );
			}
			if ( $shop_id < 1 || ! preg_match( '/^[A-Za-z0-9_-]{1,256}$/', $code ) ) {
				throw new SyncException( 'Shopee không trả mã ủy quyền hợp lệ.' );
			}
			$env   = Environment::check( (string) $saved['env'] );
			$creds = $this->plugin->credentials()->get( $env, true );
			if ( (int) $creds['partner_id'] !== (int) $saved['partner_id'] ) {
				throw new SyncException( 'Partner ID đã thay đổi trong lúc kết nối. Hãy kết nối lại.' );
			}
			$previous = (int) $creds['shop_id'];
			$this->plugin->tokens()->exchange_code( $env, $code, $shop_id );
			$this->plugin->settings()->update( [ 'active_env' => $env ] );
			update_option( Plugin::REPORT_SHOP_OPTION, $shop_id, false );
			$this->plugin->notifier()->clear( 'auth' );
			$this->plugin->notifier()->clear( 'auth_expiry' );
			$this->plugin->scheduler()->on_connected();
			$this->plugin->logger()->info( 'auth', 'Đã kết nối shop ' . $shop_id . ' (' . Environment::label( $env ) . ').' );
			$message = 'Đã kết nối shop ' . $shop_id . ' (' . Environment::label( $env ) . '). Đồng bộ dữ liệu sẽ bắt đầu trong ít phút.';
			if ( $previous && $previous !== $shop_id ) {
				$message .= ' Lưu ý: shop trước đó (' . $previous . ') đã được thay thế; dữ liệu cũ vẫn giữ trong CSDL.';
			}
			$this->back( 'success', $message );
		} catch ( SyncException $e ) {
			$this->plugin->logger()->error( 'auth', 'Kết nối shop thất bại: ' . $e->getMessage() );
			$this->back( 'error', 'Kết nối thất bại: ' . $e->getMessage() );
		}
	}

	public function callback_logged_out(): void {
		wp_die(
			'Phiên đăng nhập WordPress đã hết. Hãy <a href="' . esc_url( wp_login_url( self::settings_url() ) ) . '">đăng nhập</a> rồi bấm "Kết nối shop" lại.',
			'Opalina Shopee Sync',
			[ 'response' => 401 ]
		);
	}

	public function disconnect(): void {
		$this->guard( 'opl_shopee_disconnect' );
		try {
			$env = Environment::check( isset( $_POST['env'] ) ? sanitize_key( wp_unslash( $_POST['env'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
			$this->plugin->credentials()->disconnect( $env );
			delete_transient( \Opalina\ShopeeSync\Sync\Scheduler::CHECK_TRANSIENT );
			$this->plugin->scheduler()->ensure_schedules();
			$this->plugin->logger()->info( 'auth', 'Đã ngắt kết nối shop (' . Environment::label( $env ) . ').' );
			$this->back( 'success', 'Đã ngắt kết nối. Dữ liệu đã đồng bộ vẫn được giữ lại.' );
		} catch ( SyncException $e ) {
			$this->back( 'error', $e->getMessage() );
		}
	}

	private function guard( string $action ): void {
		if ( ! Caps::can_manage() ) {
			wp_die( 'Bạn không có quyền thực hiện thao tác này.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		check_admin_referer( $action );
	}

	/**
	 * @return never
	 */
	private function back( string $type, string $message ): void {
		Notice::add( $type, $message );
		wp_safe_redirect( self::settings_url() );
		exit;
	}

	private static function session_binding(): string {
		return hash_hmac( 'sha256', (string) wp_get_session_token(), wp_salt( 'nonce' ) );
	}
}
