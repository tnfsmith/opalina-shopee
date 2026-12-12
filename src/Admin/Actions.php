<?php
/**
 * admin-post.php handlers (all nonce + capability checked).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Api\Environment;
use Opalina\ShopeeSync\Auth\CredentialStore;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Db\Schema;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\PushQueue;
use Opalina\ShopeeSync\Sync\Scheduler;
use Opalina\ShopeeSync\Sync\StateStore;

defined( 'ABSPATH' ) || exit;

final class Actions {

	const EXPORT_TYPES = [
		'orders'      => 'don-hang',
		'order_items' => 'san-pham-trong-don',
		'finance'     => 'tai-chinh',
		'products'    => 'san-pham',
		'returns'     => 'tra-hang',
	];

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		foreach ( [ 'save_credentials', 'save_settings', 'run_job', 'restart_backfill', 'purge', 'clear_log', 'dismiss_alert', 'export' ] as $action ) {
			add_action( 'admin_post_opl_shopee_' . $action, [ $this, $action ] );
		}
	}

	public function save_credentials(): void {
		$this->guard( 'opl_shopee_save_credentials' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		try {
			$env   = Environment::check( isset( $_POST['env'] ) ? sanitize_key( wp_unslash( $_POST['env'] ) ) : '' );
			$creds = $this->plugin->credentials()->get( $env, true );
			$id    = isset( $_POST['partner_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['partner_id'] ) ) ) : '';
			// Không sanitize_text_field khóa bí mật (có thể làm thay đổi ký tự); chỉ bỏ khoảng trắng hai đầu và kiểm tra ký tự in được.
			$key = isset( $_POST['partner_key'] ) ? trim( (string) wp_unslash( $_POST['partner_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( null === CredentialStore::constant( $env, 'PARTNER_ID' ) ) {
				if ( ! ctype_digit( $id ) || (int) $id < 1 || (int) $id > 4294967295 ) {
					throw new SyncException( 'Partner ID phải là số nguyên dương.' );
				}
			} else {
				$id = (string) $creds['partner_id'];
			}
			if ( '' !== $key && ( strlen( $key ) > 256 || ! preg_match( '/^[\x21-\x7E]+$/', $key ) ) ) {
				throw new SyncException( 'Partner Key không hợp lệ (chỉ gồm ký tự in được, không có khoảng trắng).' );
			}
			$data                = $creds;
			$data['partner_id']  = (int) $id;
			$data['partner_key'] = '' !== $key ? $key : (string) $creds['partner_key'];
			if ( (int) $creds['partner_id'] && (int) $creds['partner_id'] !== (int) $id ) {
				// Token thuộc về app cũ: bỏ đi, cần kết nối lại.
				$data = [
					'partner_id'  => $data['partner_id'],
					'partner_key' => $data['partner_key'],
				];
			}
			if ( '' === $data['partner_key'] ) {
				throw new SyncException( 'Hãy nhập Partner Key.' );
			}
			$this->plugin->credentials()->save( $env, $data );
			$this->plugin->logger()->info( 'settings', 'Đã cập nhật Partner ID/Key (' . Environment::label( $env ) . ').' );
			$this->back( 'success', 'Đã lưu thông tin ứng dụng ' . Environment::label( $env ) . ' (đã mã hóa).', 'settings' );
		} catch ( SyncException $e ) {
			$this->back( 'error', $e->getMessage(), 'settings' );
		}
	}

	public function save_settings(): void {
		$this->guard( 'opl_shopee_save_settings' );
		$raw    = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$values = [
			'active_env'               => $raw['active_env'] ?? $this->plugin->settings()->active_env(),
			'sync_paused'              => ! empty( $raw['sync_paused'] ),
			'orders_interval'          => (int) ( $raw['orders_interval'] ?? 15 ),
			'products_interval'        => (int) ( $raw['products_interval'] ?? 60 ),
			'returns_interval'         => (int) ( $raw['returns_interval'] ?? 60 ),
			'escrow_interval'          => (int) ( $raw['escrow_interval'] ?? 60 ),
			'notify_email'             => (string) ( $raw['notify_email'] ?? '' ),
			'buyer_retention_months'   => (int) ( $raw['buyer_retention_months'] ?? 0 ),
			'log_retention_days'       => (int) ( $raw['log_retention_days'] ?? 30 ),
			'delete_data_on_uninstall' => ! empty( $raw['delete_data_on_uninstall'] ),
		];
		$this->plugin->settings()->update( $values );
		delete_transient( Scheduler::CHECK_TRANSIENT );
		$this->plugin->scheduler()->ensure_schedules();
		$this->back( 'success', 'Đã lưu cài đặt.', 'settings' );
	}

	public function run_job(): void {
		$this->guard( 'opl_shopee_run_job' );
		$job  = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$hook = Scheduler::JOBS[ $job ] ?? '';
		if ( '' === $hook ) {
			$this->back( 'error', 'Tác vụ không hợp lệ.', 'sync' );
		}
		$result = $this->plugin->scheduler()->run( $hook );
		$status = $this->plugin->scheduler()->status( $hook );
		$label  = Scheduler::LABELS[ $hook ];
		if ( true === $result ) {
			$this->back( 'success', $label . ': đã chạy xong.', 'sync' );
		} elseif ( false === $result ) {
			$this->back( 'success', $label . ': đã chạy một lượt, phần còn lại sẽ tiếp tục chạy nền.', 'sync' );
		}
		$this->back( 'error', $label . ': ' . ( $status['message'] ?? 'không chạy được.' ), 'sync' );
	}

	public function restart_backfill(): void {
		$this->guard( 'opl_shopee_restart_backfill' );
		$what = isset( $_POST['what'] ) && 'returns' === $_POST['what'] ? 'returns' : 'orders'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$this->plugin->scheduler()->restart_backfill( $what );
		$this->back( 'success', 'Đã đặt lại quét lịch sử ' . ( 'returns' === $what ? 'trả hàng' : 'đơn hàng' ) . '. Tác vụ sẽ chạy nền trong ít phút.', 'sync' );
	}

	public function purge(): void {
		$this->guard( 'opl_shopee_purge' );
		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( 'XOA' !== strtoupper( $confirm ) ) {
			$this->back( 'error', 'Gõ XOA để xác nhận xóa dữ liệu.', 'settings' );
		}
		Schema::truncate_data();
		StateStore::delete_all();
		PushQueue::clear();
		foreach ( Scheduler::hooks() as $hook ) {
			delete_option( Scheduler::STATUS_PREFIX . $hook );
		}
		$this->plugin->logger()->warning( 'settings', 'Người dùng #' . get_current_user_id() . ' đã xóa toàn bộ dữ liệu đã đồng bộ.' );
		if ( $this->plugin->connected_shop() ) {
			$this->plugin->scheduler()->on_connected();
		}
		$this->back( 'success', 'Đã xóa dữ liệu đã đồng bộ. Nếu shop còn kết nối, dữ liệu sẽ được đồng bộ lại từ đầu.', 'settings' );
	}

	public function clear_log(): void {
		$this->guard( 'opl_shopee_clear_log' );
		$this->plugin->logger()->clear();
		$this->back( 'success', 'Đã xóa nhật ký.', 'sync' );
	}

	public function dismiss_alert(): void {
		$this->guard( 'opl_shopee_dismiss_alert' );
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->plugin->notifier()->clear( $type );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : Html::url( Admin::SLUG ) );
		exit;
	}

	public function export(): void {
		if ( ! Caps::can_view() ) {
			wp_die( 'Bạn không có quyền xuất dữ liệu.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		check_admin_referer( 'opl_shopee_export' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- đã kiểm tra ở trên.
		$type       = isset( $_REQUEST['type'] ) ? sanitize_key( wp_unslash( $_REQUEST['type'] ) ) : 'orders';
		$from       = isset( $_REQUEST['from'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['from'] ) ) : '';
		$to         = isset( $_REQUEST['to'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['to'] ) ) : '';
		$with_buyer = ! empty( $_REQUEST['buyer'] ) && Caps::can_view_buyer();
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( self::EXPORT_TYPES[ $type ] ) ) {
			wp_die( 'Loại dữ liệu không hợp lệ.' );
		}
		try {
			[ $from_ts, $to_ts ] = Time::day_range( $from, $to );
		} catch ( SyncException $e ) {
			wp_die( esc_html( $e->getMessage() ) );
		}
		$shop_id = $this->plugin->report_shop_id();
		$this->plugin->logger()->info( 'export', 'Người dùng #' . get_current_user_id() . ' xuất ' . $type . ' ' . $from . ' → ' . $to . ( $with_buyer ? ' (kèm thông tin người mua)' : '' ) . '.' );
		$filename = 'shopee-' . self::EXPORT_TYPES[ $type ] . ( 'products' === $type ? '-' . gmdate( 'Ymd' ) : '-' . $from . '_' . $to ) . '.csv';
		Csv::stream( $filename, ( new Queries( $shop_id ) )->export( $type, $from_ts, $to_ts, $with_buyer ) );
		exit;
	}

	public static function export_url( string $type, string $from, string $to, bool $buyer = false ): string {
		return wp_nonce_url(
			add_query_arg(
				[
					'action' => 'opl_shopee_export',
					'type'   => $type,
					'from'   => $from,
					'to'     => $to,
					'buyer'  => $buyer ? 1 : 0,
				],
				admin_url( 'admin-post.php' )
			),
			'opl_shopee_export'
		);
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
	private function back( string $type, string $message, string $page ): void {
		Notice::add( $type, $message );
		wp_safe_redirect( Html::url( Admin::SLUG . '-' . $page ) );
		exit;
	}
}
