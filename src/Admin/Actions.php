<?php
/**
 * admin-post.php handlers (all nonce + capability checked).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Accounting\Activity;
use Opalina\ShopeeSync\Accounting\CloseWebhook;
use Opalina\ShopeeSync\Accounting\Exports;
use Opalina\ShopeeSync\Accounting\Ledger;
use Opalina\ShopeeSync\Accounting\Workbooks;
use Opalina\ShopeeSync\Admin\Pages\ReportsPage;
use Opalina\ShopeeSync\Admin\Pages\SettingsPage;
use Opalina\ShopeeSync\Api\Environment;
use Opalina\ShopeeSync\Auth\BotToken;
use Opalina\ShopeeSync\Auth\CredentialStore;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;
use Opalina\ShopeeSync\Db\OrderRepository;
use Opalina\ShopeeSync\Db\ReturnRepository;
use Opalina\ShopeeSync\Db\Schema;
use Opalina\ShopeeSync\Db\ShopRepository;
use Opalina\ShopeeSync\Export\PriceList;
use Opalina\ShopeeSync\Export\Xlsx;
use Opalina\ShopeeSync\Db\WaybillRepository;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Stock\StockLevel;
use Opalina\ShopeeSync\Stock\StockList;
use Opalina\ShopeeSync\Stock\StockPlan;
use Opalina\ShopeeSync\Stock\StockRepository;
use Opalina\ShopeeSync\Stock\StockRule;
use Opalina\ShopeeSync\Stock\StockSync;
use Opalina\ShopeeSync\Support\Download;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\PushQueue;
use Opalina\ShopeeSync\Sync\Scheduler;
use Opalina\ShopeeSync\Updater\GitHubUpdater;
use Opalina\ShopeeSync\Sync\StateStore;

defined( 'ABSPATH' ) || exit;

final class Actions extends FormHandler {

	const EXPORT_TYPES = [
		'orders'      => 'don-hang',
		'order_items' => 'san-pham-trong-don',
		'finance'     => 'tai-chinh',
		'products'    => 'san-pham',
		'returns'     => 'tra-hang',
	];

	public function register(): void {
		foreach ( [ 'save_credentials', 'save_settings', 'run_job', 'sync_all', 'refresh', 'restart_backfill', 'requeue_escrow', 'purge', 'clear_log', 'dismiss_alert', 'export', 'xlsx', 'close_day', 'accounting_start', 'export_create', 'export_file', 'export_void', 'export_mark', 'bot_token', 'bot_settings', 'stock_settings', 'stock_select', 'stock_level', 'check_update', 'waybill', 'price_list' ] as $action ) {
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
			$key  = isset( $_POST['partner_key'] ) ? trim( (string) wp_unslash( $_POST['partner_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$push = isset( $_POST['push_key'] ) ? trim( (string) wp_unslash( $_POST['push_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( null === CredentialStore::constant( $env, 'PARTNER_ID' ) ) {
				if ( ! ctype_digit( $id ) || (int) $id < 1 || (int) $id > 4294967295 ) {
					throw new SyncException( 'Partner ID phải là số nguyên dương.' );
				}
			} else {
				$id = (string) $creds['partner_id'];
			}
			foreach ( [
				'Partner Key'      => $key,
				'Push Partner Key' => $push,
			] as $label => $typed ) {
				if ( '' !== $typed && ( strlen( $typed ) > 256 || ! preg_match( '/^[\x21-\x7E]+$/', $typed ) ) ) {
					throw new SyncException( $label . ' không hợp lệ (chỉ gồm ký tự in được, không có khoảng trắng).' );
				}
			}
			$data                = $creds;
			$data['partner_id']  = (int) $id;
			$data['partner_key'] = '' !== $key ? $key : (string) $creds['partner_key'];
			$data['push_key']    = '' !== $push ? $push : (string) $creds['push_key'];
			if ( (int) $creds['partner_id'] && (int) $creds['partner_id'] !== (int) $id ) {
				// Token thuộc về app cũ: bỏ đi, cần kết nối lại.
				$data = [
					'partner_id'  => $data['partner_id'],
					'partner_key' => $data['partner_key'],
					'push_key'    => '' !== $push ? $push : '',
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
		$raw     = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$values  = [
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
			'waybills'                 => ! empty( $raw['waybills'] ),
		];
		$values += array_intersect_key( $raw, array_flip( [ 'shop_kind', 'mall_images', 'mall_description', 'normal_images', 'normal_description' ] ) );
		$this->plugin->settings()->update( $values );
		delete_transient( Scheduler::CHECK_TRANSIENT );
		$this->plugin->scheduler()->ensure_schedules();
		$this->back_to( 'success', 'Đã lưu cài đặt.', SettingsPage::tab_url( SettingsPage::SYNC ) );
	}

	public function run_job(): void {
		$this->guard( 'opl_shopee_run_job' );
		$job  = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$hook = Scheduler::JOBS[ $job ] ?? '';
		if ( '' === $hook ) {
			$this->back( 'error', 'Tác vụ không hợp lệ.', 'sync' );
		}
		$back   = isset( $_POST['back'] ) && 'catalog' === $_POST['back'] ? 'catalog' : 'sync'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$result = $this->plugin->scheduler()->run( $hook );
		$status = $this->plugin->scheduler()->status( $hook );
		$label  = Scheduler::LABELS[ $hook ];
		if ( true === $result ) {
			$this->back( 'success', $label . ': đã chạy xong.', $back );
		} elseif ( false === $result ) {
			$this->back( 'success', $label . ': đã chạy một lượt, phần còn lại sẽ tiếp tục chạy nền.', $back );
		}
		$this->back( 'error', $label . ': ' . ( $status['message'] ?? 'không chạy được.' ), $back );
	}

	/**
	 * "Cập nhật ngay" at the top of a page: the data of that page, now, while the owner waits, then back to the same
	 * page, tab and filters. What does not fit in one go goes on in the background.
	 */
	public function refresh(): void {
		$this->guard( 'opl_shopee_refresh' );
		$bar = isset( $_POST['bar'] ) ? sanitize_key( wp_unslash( $_POST['bar'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( SyncBar::PAGES[ $bar ] ) ) {
			$this->back( 'error', 'Không rõ cần cập nhật dữ liệu nào.', 'sync' );
		}
		$url     = SyncBar::back( $bar, (string) wp_get_referer() );
		$blocker = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			$this->back_to( 'error', $blocker, $url );
		}
		$scheduler = $this->plugin->scheduler();
		$started   = time();
		$said      = [];
		$ok        = 0;
		$failed    = 0;
		foreach ( SyncBar::PAGES[ $bar ][1] as $hook ) {
			$name = SyncBar::NAMES[ $hook ];
			if ( SyncBar::off( $this->plugin, $hook ) ) {
				continue;
			}
			$left = Scheduler::BUDGET - ( time() - $started );
			if ( $left < 5 ) {
				$scheduler->run_soon( $hook );
				$said[] = $name . ': đang lấy ở nền';
				++$ok;
				continue;
			}
			$done = $scheduler->run( $hook, $left );
			if ( true === $done ) {
				$said[] = $name . ': đã lấy số mới nhất';
				++$ok;
			} elseif ( false === $done ) {
				$pause  = $scheduler->pause();
				$said[] = $name . ': ' . ( $pause > 0 ? 'Shopee đang giới hạn số lần hỏi, phần còn lại tự lấy tiếp sau khoảng ' . max( 1, (int) round( $pause / 60 ) ) . ' phút' : 'đã lấy một phần, phần còn lại tiếp tục ở nền' );
				++$ok;
			} else {
				$why    = rtrim( (string) ( $scheduler->status( $hook )['message'] ?? '' ), '. ' );
				$said[] = $name . ': ' . ( '' !== $why ? $why : 'chưa lấy được' );
				++$failed;
			}
		}
		if ( ! $said ) {
			$this->back_to( 'error', 'Dữ liệu của trang này đang tắt đồng bộ.', $url );
		}
		$this->back_to( $failed ? ( $ok ? 'warning' : 'error' ) : 'success', implode( '. ', $said ) . '.', $url );
	}

	/** "Cập nhật tất cả ngay": everything the owner looks at, in the background. */
	public function sync_all(): void {
		$this->guard( 'opl_shopee_sync_all' );
		$blocker = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			$this->back( 'error', $blocker, 'sync' );
		}
		$hooks = [ Scheduler::H_ORDERS, Scheduler::H_PRODUCTS, Scheduler::H_RETURNS, Scheduler::H_ESCROW ];
		if ( $this->plugin->settings()->get( 'stock_sync' ) ) {
			$hooks[] = Scheduler::H_STOCK;
		}
		if ( $this->plugin->settings()->get( 'ads_sync' ) ) {
			$hooks[] = Scheduler::H_ADS;
		}
		foreach ( $hooks as $hook ) {
			$this->plugin->scheduler()->run_soon( $hook );
		}
		$this->back( 'success', 'Đang cập nhật tất cả ở nền, thường xong trong 1–3 phút. Tải lại trang để xem kết quả.', 'sync' );
	}

	public function requeue_escrow(): void {
		$this->guard( 'opl_shopee_requeue_escrow' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to   = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$all  = ! empty( $_POST['all'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			$this->back( 'error', 'Chưa kết nối shop.', 'sync' );
		}
		try {
			[ $from_ts, $to_ts ] = Time::day_range( $from, $to );
			$orders              = ( new OrderRepository( $this->plugin->logger() ) )->requeue_escrow( (int) $shop['shop_id'], $from_ts, $to_ts, $all );
			$returns             = ( new ReturnRepository( $this->plugin->logger() ) )->requeue_details( (int) $shop['shop_id'], $from_ts, $to_ts, $all );
		} catch ( SyncException $e ) {
			$this->back( 'error', $e->getMessage(), 'sync' );
		}
		$range = Time::format( $from_ts, 'd/m/Y' ) . ' – ' . Time::format( $to_ts, 'd/m/Y' );
		if ( ! $orders && ! $returns ) {
			$this->back( 'success', 'Không có đơn hay yêu cầu trả hàng nào cần lấy lại (' . $range . ').', 'sync' );
		}
		$this->plugin->logger()->info( 'escrow', 'Xếp lại ' . $orders . ' đơn để lấy escrow và ' . $returns . ' yêu cầu trả hàng để lấy chi tiết (' . $range . ( $all ? ', cả phần đã có' : '' ) . ').' );
		if ( $orders ) {
			$this->plugin->scheduler()->run_soon( Scheduler::H_ESCROW );
		}
		if ( $returns ) {
			$this->plugin->scheduler()->run_soon( Scheduler::H_RETURN_DETAILS );
		}
		$this->back( 'success', 'Đã xếp lại ' . $orders . ' đơn (lấy escrow) và ' . $returns . ' yêu cầu trả hàng (lấy chi tiết), đặt hoặc có thay đổi ' . $range . '. Các tác vụ chạy nền trong ít phút.', 'sync' );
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
			$this->back_to( 'error', 'Gõ XOA để xác nhận xóa dữ liệu.', SettingsPage::tab_url( SettingsPage::SYSTEM ) );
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
		$this->back_to( 'success', 'Đã xóa dữ liệu đã đồng bộ. Nếu shop còn kết nối, dữ liệu sẽ được đồng bộ lại từ đầu.', SettingsPage::tab_url( SettingsPage::SYSTEM ) );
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

	/** Tải phiếu gửi hàng (PDF) của một đơn: có tên, SĐT, địa chỉ người nhận. */
	public function waybill(): void {
		if ( ! Caps::can_view_buyer() ) {
			wp_die( 'Bạn không có quyền xem thông tin người mua.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		$sn = isset( $_GET['sn'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['sn'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- kiểm tra ngay dưới.
		check_admin_referer( 'opl_shopee_waybill_' . $sn );
		$pdf = '' === $sn ? '' : ( new WaybillRepository() )->file( $this->plugin->report_shop_id(), $sn, time() );
		if ( '' === $pdf ) {
			wp_die( 'Chưa có phiếu của đơn này, hoặc phiếu đã quá ' . (int) WaybillRepository::DAYS . ' ngày và đã xóa.', 'Opalina Shopee Sync', [ 'response' => 404 ] );
		}
		$this->plugin->logger()->info( 'waybills', 'Người dùng #' . get_current_user_id() . ' tải phiếu gửi hàng đơn ' . $sn . '.' );
		Download::clean_buffers();
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="phieu-gui-hang-' . $sn . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nội dung file nhị phân.
		exit;
	}

	public static function waybill_url( string $order_sn ): string {
		return wp_nonce_url(
			add_query_arg(
				[
					'action' => 'opl_shopee_waybill',
					'sn'     => $order_sn,
				],
				admin_url( 'admin-post.php' )
			),
			'opl_shopee_waybill_' . $order_sn
		);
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

	/**
	 * Excel download: accounting day report or period summary.
	 */
	public function xlsx(): void {
		if ( ! Caps::can_view() ) {
			wp_die( 'Bạn không có quyền xuất dữ liệu.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		check_admin_referer( 'opl_shopee_xlsx' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- đã kiểm tra ở trên.
		$type       = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$with_buyer = ! empty( $_GET['buyer'] ) && Caps::can_view_buyer();
		$date       = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '';
		$from       = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to         = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$shop_id = $this->plugin->report_shop_id();
		$shop    = ( new ShopRepository() )->get( $shop_id );
		$label   = trim( ( $shop ? (string) $shop['shop_name'] : '' ) . ' (#' . $shop_id . ')' );
		try {
			if ( 'accounting' === $type ) {
				$ledger = $this->plugin->ledger();
				if ( ! $ledger || ! Time::parse_date( $date ) ) {
					throw new SyncException( 'Ngày không hợp lệ hoặc chưa có shop.' );
				}
				$at       = time();
				$report   = $ledger->day_report( $date );
				$xlsx     = Workbooks::accounting( $report, $label, $with_buyer, $at );
				$filename = Workbooks::accounting_filename( $date, $report['provisional'], $at );
			} elseif ( 'summary' === $type ) {
				Time::day_range( $from, $to );
				$xlsx     = Workbooks::summary( new Activity( $shop_id ), $from, $to, $label, $with_buyer );
				$filename = Workbooks::summary_filename( $from, $to );
			} else {
				throw new SyncException( 'Loại báo cáo không hợp lệ.' );
			}
		} catch ( SyncException $e ) {
			wp_die( esc_html( $e->getMessage() ) );
		}
		$this->plugin->logger()->info( 'export', 'Người dùng #' . get_current_user_id() . ' tải Excel ' . $filename . ( $with_buyer ? ' (kèm thông tin người mua)' : '' ) . '.' );
		Download::send( $xlsx->build(), $filename, Xlsx::MIME, 'attachment' );
	}

	/** Bảng giá sản phẩm Shopee (Excel): mức cơ bản, hoặc nâng cao khi đánh dấu ô tùy chọn. */
	public function price_list(): void {
		if ( ! Caps::can_view() ) {
			wp_die( 'Bạn không có quyền xuất dữ liệu.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		check_admin_referer( 'opl_shopee_price_list' );
		$full    = ! empty( $_POST['full'] );
		$from    = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to      = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$shop_id = $this->plugin->report_shop_id();
		$shop    = ( new ShopRepository() )->get( $shop_id );
		$at      = time();
		try {
			$xlsx = ( new PriceList( $shop_id ) )->build( $full, trim( ( $shop ? (string) $shop['shop_name'] : '' ) . ' (#' . $shop_id . ')' ), $from, $to, $full ? $this->categories() : [], $at );
		} catch ( SyncException $e ) {
			wp_die( esc_html( $e->getMessage() ), 'Opalina Shopee Sync', [ 'back_link' => true ] );
		}
		$filename = PriceList::filename( $full, $at );
		$this->plugin->logger()->info( 'export', 'Người dùng #' . get_current_user_id() . ' tải ' . $filename . '.' );
		Download::send( $xlsx->build(), $filename, Xlsx::MIME, 'attachment' );
	}

	/**
	 * Shopee's category names. Without a connection the file only has the ids.
	 *
	 * @return array<int,array{id:int,parent:int,name:string,leaf:bool}>
	 */
	private function categories(): array {
		try {
			return ShopeeStandard::categories( $this->plugin->context()->api );
		} catch ( SyncException $e ) {
			$this->plugin->logger()->warning( 'export', 'Bảng giá không có tên ngành hàng: ' . $e->getMessage() );
			return [];
		}
	}

	/**
	 * @param array<string,string> $args Query args (date or from/to).
	 */
	public static function xlsx_url( string $type, array $args, bool $buyer = false ): string {
		return wp_nonce_url(
			add_query_arg(
				array_merge(
					$args,
					[
						'action' => 'opl_shopee_xlsx',
						'type'   => $type,
						'buyer'  => $buyer ? 1 : 0,
					]
				),
				admin_url( 'admin-post.php' )
			),
			'opl_shopee_xlsx'
		);
	}

	public function close_day(): void {
		$this->guard( 'opl_shopee_close_day' );
		$date   = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ledger = $this->plugin->ledger();
		$back   = Html::url(
			ReportsPage::SLUG,
			[
				'tab'  => 'accounting',
				'date' => $date,
			]
		);
		if ( ! $ledger || ! Time::parse_date( $date ) || $date >= Ledger::today() ) {
			$this->back_to( 'error', 'Chỉ chốt được ngày đã kết thúc.', $back );
		}
		try {
			$result = $ledger->close_until( $date, get_current_user_id() );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $back );
		}
		$message = $result['closed'] ? 'Đã chốt sổ ' . count( $result['closed'] ) . ' ngày (' . implode( ', ', $result['closed'] ) . ').' : 'Không có ngày nào được chốt.';
		if ( '' !== $result['blocked'] ) {
			$message .= ' Dừng ở ngày ' . $result['blocked'] . ': ' . $result['reason'];
		}
		$this->back_to( '' !== $result['blocked'] ? 'warning' : 'success', $message, $back );
	}

	public function accounting_start(): void {
		$this->guard( 'opl_shopee_accounting_start' );
		$date   = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ledger = $this->plugin->ledger();
		$back   = Html::url( ReportsPage::SLUG, [ 'tab' => 'accounting' ] );
		if ( ! $ledger ) {
			$this->back_to( 'error', 'Chưa có shop.', $back );
		}
		try {
			$before = $ledger->start_date();
			$ledger->set_start_date( $date );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $back );
		}
		$this->plugin->logger()->info( 'accounting', 'Người dùng #' . get_current_user_id() . ' đổi ngày bắt đầu sổ kế toán: ' . $before . ' → ' . $date . '.' );
		$this->plugin->scheduler()->run_soon( Scheduler::H_ACCOUNTING );
		$stops = $date < $before ? $ledger->history_stops() : [];
		$this->back_to( 'success', 'Đã đặt ngày bắt đầu sổ: ' . $date . '. Các ngày đã kết thúc chưa chốt sẽ được chốt lần lượt từ ngày cũ nhất khi dữ liệu đủ, rồi nằm trong lần xuất cho kế toán tới.' . ( $stops ? ' Lưu ý, lịch sử từ Shopee có thể thiếu: ' . implode( ' ', $stops ) . ' Ngày cũ hơn mốc đó sẽ thiếu đơn.' : '' ), $back );
	}

	/**
	 * Export for the accountant from the website: the earliest closed days not exported yet. The file is built
	 * first; the export only counts as done once the file exists, then it is downloaded.
	 */
	public function export_create(): void {
		$this->guard( 'opl_shopee_export_create' );
		$with_buyer = ! empty( $_POST['buyer'] ) && Caps::can_view_buyer(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$exports    = $this->plugin->exports();
		$back       = Html::url( ReportsPage::SLUG, [ 'tab' => 'accounting' ] );
		if ( ! $exports ) {
			$this->back_to( 'error', 'Chưa có shop.', $back );
		}
		$user    = wp_get_current_user();
		$request = Exports::new_request_id();
		try {
			$export = $exports->reserve( 'web', get_current_user_id(), (string) $user->display_name, $request );
			try {
				$xlsx    = Workbooks::export( $export, $exports->reports( $export ), $exports->previous( $export ), $this->shop_label(), $with_buyer );
				$content = $xlsx->build();
			} catch ( \Throwable $e ) {
				$exports->release( (int) $export['id'], $request, 'Không tạo được file' );
				throw new SyncException( 'Không tạo được file: ' . $e->getMessage() );
			}
			$export = $exports->commit( (int) $export['id'], $request );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $back );
		}
		$this->plugin->logger()->info( 'export', 'Người dùng #' . get_current_user_id() . ' xuất cho kế toán lần #' . $export['no'] . ' (' . $export['from_date'] . ' → ' . $export['to_date'] . ')' . ( $with_buyer ? ', kèm thông tin người mua' : '' ) . '.' );
		Download::send( $content, Exports::filename( $export ), Xlsx::MIME, 'attachment' );
	}

	/** Download an export again (same content, marked as a copy). */
	public function export_file(): void {
		if ( ! Caps::can_view() ) {
			wp_die( 'Bạn không có quyền xuất dữ liệu.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		check_admin_referer( 'opl_shopee_export_file' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- đã kiểm tra ở trên.
		$id         = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$with_buyer = ! empty( $_GET['buyer'] ) && Caps::can_view_buyer();
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$exports = $this->plugin->exports();
		$export  = $exports ? $exports->get( $id ) : null;
		if ( ! $exports || null === $export || Exports::STATE_DONE !== $export['state'] ) {
			wp_die( 'Không có lần xuất này (hoặc đã hủy).' );
		}
		try {
			$xlsx = Workbooks::export( $export, $exports->reports( $export ), $exports->previous( $export ), $this->shop_label(), $with_buyer, true );
		} catch ( SyncException $e ) {
			wp_die( esc_html( $e->getMessage() ) );
		}
		$this->plugin->logger()->info( 'export', 'Người dùng #' . get_current_user_id() . ' tải lại file xuất cho kế toán lần #' . $export['no'] . ( $with_buyer ? ' (kèm thông tin người mua)' : '' ) . '.' );
		Download::send( $xlsx->build(), Exports::filename( $export ), Xlsx::MIME, 'attachment' );
	}

	public static function export_file_url( int $id, bool $buyer = false ): string {
		return wp_nonce_url(
			add_query_arg(
				[
					'action' => 'opl_shopee_export_file',
					'id'     => $id,
					'buyer'  => $buyer ? 1 : 0,
				],
				admin_url( 'admin-post.php' )
			),
			'opl_shopee_export_file'
		);
	}

	/** Void the latest export: its days are exported again next time. */
	public function export_void(): void {
		$this->guard( 'opl_shopee_export_void' );
		$reason  = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$exports = $this->plugin->exports();
		$back    = Html::url( ReportsPage::SLUG, [ 'tab' => 'accounting' ] );
		if ( ! $exports ) {
			$this->back_to( 'error', 'Chưa có shop.', $back );
		}
		try {
			$export = $exports->void_last( get_current_user_id(), $reason );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $back );
		}
		$this->back_to( 'success', 'Đã hủy lần xuất #' . $export['no'] . ' (' . $export['from_date'] . ' → ' . $export['to_date'] . '). Các ngày này sẽ nằm trong lần xuất tới.', $back );
	}

	/** Record days already handed over another way (no file), so the next export starts after them. */
	public function export_mark(): void {
		$this->guard( 'opl_shopee_export_mark' );
		$until   = isset( $_POST['until'] ) ? sanitize_text_field( wp_unslash( $_POST['until'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$exports = $this->plugin->exports();
		$back    = Html::url( ReportsPage::SLUG, [ 'tab' => 'accounting' ] );
		if ( ! $exports || ! Time::parse_date( $until ) ) {
			$this->back_to( 'error', 'Ngày không hợp lệ.', $back );
		}
		$user = wp_get_current_user();
		try {
			$export = $exports->export_now( 'manual', get_current_user_id(), (string) $user->display_name, $until );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $back );
		}
		$this->back_to( 'success', 'Đã ghi nhận lần #' . $export['no'] . ': các ngày ' . $export['from_date'] . ' → ' . $export['to_date'] . ' đã gửi kế toán (không tạo file).', $back );
	}

	private function shop_label(): string {
		$shop_id = $this->plugin->report_shop_id();
		$shop    = ( new ShopRepository() )->get( $shop_id );
		return trim( ( $shop ? (string) $shop['shop_name'] : '' ) . ' (#' . $shop_id . ')' );
	}

	public function bot_token(): void {
		$this->guard( 'opl_shopee_bot_token' );
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( 'revoke' === $op ) {
			BotToken::revoke();
			$this->plugin->logger()->warning( 'settings', 'Người dùng #' . get_current_user_id() . ' đã thu hồi khóa API của bot.' );
			$this->back_to( 'success', 'Đã thu hồi khóa API. Bot dùng khóa cũ sẽ không truy cập được nữa.', SettingsPage::tab_url( SettingsPage::BOT ) );
		}
		$token = BotToken::create();
		$this->plugin->logger()->warning( 'settings', 'Người dùng #' . get_current_user_id() . ' đã tạo khóa API mới cho bot.' );
		$this->back_to( 'warning', 'Khóa API mới (chỉ hiện một lần, hãy lưu vào Secret của Cloudflare Worker ngay): ' . $token, SettingsPage::tab_url( SettingsPage::BOT ) );
	}

	public function bot_settings(): void {
		$this->guard( 'opl_shopee_bot_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$is_webhook = isset( $_POST['op'] ) && 'webhook' === $_POST['op'];
		$raw        = isset( $_POST['close_webhook_url'] ) ? trim( esc_url_raw( wp_unslash( (string) $_POST['close_webhook_url'] ) ) ) : '';
		$on_close   = ! empty( $_POST['close_webhook_on_close'] );
		$test       = isset( $_POST['send_test'] );
		$buyer      = ! empty( $_POST['bot_include_buyer'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $is_webhook ) {
			$url = CloseWebhook::sanitize_url( $raw );
			if ( '' !== $raw && '' === $url ) {
				$this->back_to( 'error', 'Địa chỉ Webhook phải bắt đầu bằng https:// và không kèm tên đăng nhập, mật khẩu.', SettingsPage::tab_url( SettingsPage::BOT ) );
			}
			$this->plugin->settings()->update(
				[
					'close_webhook_url'      => $url,
					'close_webhook_on_close' => $on_close,
				]
			);
			if ( ! $test ) {
				if ( '' === $url ) {
					$this->back_to( $on_close ? 'warning' : 'success', $on_close ? 'Đã lưu, nhưng chưa có địa chỉ Webhook nên website không báo n8n khi chốt sổ.' : 'Đã lưu: không có địa chỉ Webhook, website không báo n8n.', SettingsPage::tab_url( SettingsPage::BOT ) );
				}
				$this->back_to( 'success', $on_close ? 'Đã lưu: báo n8n ngay khi chốt sổ.' : 'Đã lưu: không báo n8n khi chốt sổ. n8n gửi báo cáo theo lịch của nó.', SettingsPage::tab_url( SettingsPage::BOT ) );
			}
			$result = ( new CloseWebhook( $this->plugin->settings(), $this->plugin->logger() ) )->test( $this->plugin->report_shop_id() );
			if ( $result['ok'] ) {
				$this->back_to( 'success', 'Đã lưu và gửi thử: n8n trả HTTP ' . $result['code'] . '.', SettingsPage::tab_url( SettingsPage::BOT ) );
			}
			$this->back_to( 'error', 'Đã lưu, nhưng gửi thử không được: ' . $result['message'], SettingsPage::tab_url( SettingsPage::BOT ) );
		}
		$this->plugin->settings()->update( [ 'bot_include_buyer' => $buyer ] );
		$this->back_to( 'success', 'Đã lưu cài đặt bot.', SettingsPage::tab_url( SettingsPage::BOT ) );
	}

	/** Ask GitHub for a new version now, and let WordPress show it right away. */
	public function check_update(): void {
		$this->guard( 'opl_shopee_check_update' );
		$updater = new GitHubUpdater( $this->plugin->notifier() );
		$updater->flush();
		$release = $updater->release();
		if ( ! $release ) {
			$status = GitHubUpdater::status();
			$this->back_to( 'error', 'Không kiểm tra được bản mới. ' . ( $status ? $status['error'] : '' ), SettingsPage::tab_url( SettingsPage::SYSTEM ) );
		}
		wp_clean_plugins_cache( true );
		wp_update_plugins();
		if ( version_compare( $release['version'], OPL_SHOPEE_VERSION, '>' ) ) {
			$this->back_to( 'success', 'Có bản mới ' . $release['version'] . '. Bấm "Cập nhật lên ' . $release['version'] . '" ở mục Cập nhật plugin để cài.', SettingsPage::tab_url( SettingsPage::SYSTEM ) );
		}
		$this->back_to( 'success', 'Khóa GitHub dùng được. Website đang chạy bản mới nhất (' . OPL_SHOPEE_VERSION . ').', SettingsPage::tab_url( SettingsPage::SYSTEM ) );
	}

	/** Switch the stock sync on or off, and the units kept back. */
	public function stock_settings(): void {
		$this->guard( 'opl_shopee_stock_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$buffer  = isset( $_POST['stock_buffer'] ) ? absint( $_POST['stock_buffer'] ) : 0;
		$confirm = ! empty( $_POST['confirm'] );
		$on      = isset( $_POST['turn_on'] );
		$off     = isset( $_POST['turn_off'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$settings = $this->plugin->settings();
		$was_on   = (bool) $settings->get( 'stock_sync' );
		if ( $off ) {
			$settings->update( [ 'stock_sync' => false ] );
			$this->plugin->notifier()->clear( StockSync::ALERT );
			$this->plugin->logger()->warning( 'stock', 'Người dùng #' . get_current_user_id() . ' đã tắt đồng bộ tồn kho.' );
			$this->back( 'success', 'Đã tắt đồng bộ tồn kho. Shopee giữ số hiện tại.', 'stock' );
		}
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			$this->back( 'error', 'Chưa kết nối shop.', 'stock' );
		}
		$shop_id = (int) $shop['shop_id'];
		$repo    = new StockRepository();
		if ( $on && ! $was_on ) {
			if ( ! $confirm ) {
				$this->back( 'error', 'Chưa bật: hãy kiểm tra tồn Woo rồi đánh dấu ô xác nhận.', 'stock' );
			}
			if ( ! $repo->stats( $shop_id )['enabled'] ) {
				$this->back( 'error', 'Chưa bật: hãy chọn ít nhất một SKU ở bảng so sánh.', 'stock' );
			}
			try {
				$repo->restart( $shop_id, time() );
			} catch ( SyncException $e ) {
				$this->back( 'error', $e->getMessage(), 'stock' );
			}
			$settings->update(
				[
					'stock_sync'   => true,
					'stock_buffer' => $buffer,
				]
			);
			$this->plugin->logger()->warning( 'stock', 'Người dùng #' . get_current_user_id() . ' đã bật đồng bộ tồn kho Woo → Shopee.' );
			$this->plugin->scheduler()->run_soon( Scheduler::H_STOCK );
			$this->back( 'success', 'Đã bật đồng bộ tồn kho. Lượt đầu chạy nền trong ít phút; xem kết quả ở bảng và phần Lịch sử tồn kho.', 'stock' );
		}
		$settings->update( [ 'stock_buffer' => $buffer ] );
		if ( $was_on ) {
			try {
				$repo->mark_all( $shop_id );
			} catch ( SyncException $e ) {
				$this->back( 'error', $e->getMessage(), 'stock' );
			}
			$this->plugin->scheduler()->run_soon( Scheduler::H_STOCK );
		}
		$this->back( 'success', 'Đã lưu số giữ lại.', 'stock' );
	}

	/** One number for both platforms, from the preview of the stock page. */
	public function stock_level(): void {
		$this->guard( 'opl_shopee_stock_level' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$all  = isset( $_POST['go'] ) && 'all' === $_POST['go'];
		$rows = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['rows'] ) ) : [];
		$want = isset( $_POST['want'] ) && is_array( $_POST['want'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['want'] ) ) : [];
		$seen = isset( $_POST['seen'] ) && is_array( $_POST['seen'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['seen'] ) ) : [];
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$shop    = $this->plugin->connected_shop();
		$blocker = $this->plugin->sync_blocker();
		if ( ! $shop || '' !== $blocker ) {
			$this->back( 'error', $shop ? $blocker : 'Chưa kết nối shop.', 'stock' );
		}
		if ( StockLevel::state()['left'] ) {
			$this->back( 'error', 'Lần san bằng trước chưa xong, hãy chờ.', 'stock' );
		}
		$buffer = (int) $this->plugin->settings()->get( 'stock_buffer' );
		$write  = [];
		$moved  = 0;
		foreach ( StockLevel::groups( ( new StockList() )->rows( (int) $shop['shop_id'], $buffer ), $buffer ) as $id => $group ) {
			if ( ! isset( $want[ $id ] ) || ! ( $all || in_array( $id, $rows, true ) ) ) {
				continue;
			}
			if ( ! ctype_digit( $want[ $id ] ) || (int) $want[ $id ] > StockPlan::MAX_STOCK ) {
				$this->back( 'error', 'Số tồn của ' . $group['sku'] . ' phải là số nguyên từ 0 trở lên. Chưa ghi gì.', 'stock' );
			}
			if ( StockLevel::seen( $group ) !== ( $seen[ $id ] ?? '' ) ) {
				++$moved;
				continue;
			}
			$group['want'] = (int) $want[ $id ];
			$write[ $id ]  = $group;
		}
		$note = $moved ? ' ' . $moved . ' SKU vừa đổi số nên chưa ghi, xem lại ở bảng.' : '';
		if ( ! $write ) {
			$this->back( 'error', $moved ? trim( $note ) : 'Chưa đánh dấu SKU nào.', 'stock' );
		}
		StockLevel::start( (int) $shop['shop_id'], $write, get_current_user_id() );
		$this->plugin->logger()->warning( 'stock', 'Người dùng #' . get_current_user_id() . ' san bằng tồn hai sàn cho ' . count( $write ) . ' SKU.' );
		$this->plugin->scheduler()->run_soon( Scheduler::H_STOCK );
		$this->back( 'success', 'Đang ghi tồn của ' . count( $write ) . ' SKU lên hai sàn, thường mất một hai phút.' . $note, 'stock' );
	}

	/** Choose the SKUs the stock sync works on. */
	public function stock_select(): void {
		$this->guard( 'opl_shopee_stock_select' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$keys = isset( $_POST['models'] ) && is_array( $_POST['models'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['models'] ) ) : [];
		$rule = StockRule::sanitize( isset( $_POST['rule_mode'] ) ? sanitize_key( wp_unslash( $_POST['rule_mode'] ) ) : '', isset( $_POST['rule_value'] ) ? absint( $_POST['rule_value'] ) : 0 );
		$note = isset( $_POST['rule_note'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_note'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			$this->back( 'error', 'Chưa kết nối shop.', 'stock' );
		}
		if ( ! $keys && in_array( $op, [ 'add', 'remove', 'rule' ], true ) ) {
			$this->back( 'error', 'Chưa đánh dấu SKU nào.', 'stock' );
		}
		$shop_id = (int) $shop['shop_id'];
		$on      = (bool) $this->plugin->settings()->get( 'stock_sync' );
		$repo    = new StockRepository();
		$message = '';
		try {
			if ( 'add' === $op || 'add_all' === $op ) {
				$pairs   = [];
				$skipped = 0;
				foreach ( ( new StockList( $repo ) )->rows( $shop_id, 0 ) as $row ) {
					if ( $row['on'] || ( 'add' === $op && ! in_array( $row['key'], $keys, true ) ) ) {
						continue;
					}
					if ( '' !== $row['problem'] ) {
						++$skipped;
						continue;
					}
					$pairs[] = [ (int) $row['item_id'], (int) $row['model_id'] ];
				}
				$message = 'Đã chọn thêm ' . $repo->enable( $shop_id, $pairs, time() ) . ' SKU.';
				if ( $skipped && 'add' === $op ) {
					$message .= ' Bỏ qua ' . $skipped . ' SKU không đồng bộ được (xem lý do ở cột Trạng thái).';
				}
				$message .= $on ? ' Tồn Shopee của các SKU này đổi theo Woo trong ít phút.' : ' Đồng bộ đang tắt nên chưa có gì thay đổi trên Shopee.';
			} elseif ( 'remove' === $op ) {
				$message = 'Đã bỏ ' . $repo->disable( $shop_id, self::model_pairs( $keys ) ) . ' SKU khỏi đồng bộ.';
			} elseif ( 'rule' === $op ) {
				$pairs = self::model_pairs( $keys );
				$repo->set_rule( $shop_id, $pairs, $rule, $note, time() );
				$message = 'Đã đặt quy tắc tồn "' . ( StockRule::SHARED === $rule['mode'] ? StockRule::LABELS[''] : StockRule::describe( $rule ) ) . '" cho ' . count( $pairs ) . ' SKU.';
			} elseif ( 'push_all' === $op ) {
				$repo->mark_all( $shop_id );
				$message = 'Đã xếp kiểm tra lại mọi SKU đang chọn. Plugin chỉ ghi những SKU đang lệch.';
			}
		} catch ( SyncException $e ) {
			$this->back( 'error', $e->getMessage(), 'stock' );
		}
		if ( '' === $message ) {
			$this->back( 'error', 'Thao tác không hợp lệ.', 'stock' );
		}
		$this->plugin->logger()->info( 'stock', 'Người dùng #' . get_current_user_id() . ': ' . $message );
		if ( $on ) {
			$this->plugin->scheduler()->run_soon( Scheduler::H_STOCK );
		}
		$this->back( 'success', $message, 'stock' );
	}

	/**
	 * @param string[] $keys "item:model" from the form.
	 * @return array<int,array{0:int,1:int}> item_id, model_id.
	 */
	private static function model_pairs( array $keys ): array {
		$pairs = [];
		foreach ( $keys as $key ) {
			if ( preg_match( '/^(\d{1,19}):(\d{1,19})$/D', $key, $m ) ) {
				$pairs[] = [ (int) $m[1], (int) $m[2] ];
			}
		}
		return $pairs;
	}
}
