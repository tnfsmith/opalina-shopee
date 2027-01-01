<?php
/**
 * Admin menu, assets and global notices.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\AdsPage;
use Opalina\ShopeeSync\Admin\Pages\AiPage;
use Opalina\ShopeeSync\Admin\Pages\CatalogPage;
use Opalina\ShopeeSync\Admin\Pages\DashboardPage;
use Opalina\ShopeeSync\Admin\Pages\FinancePage;
use Opalina\ShopeeSync\Admin\Pages\OrdersPage;
use Opalina\ShopeeSync\Admin\Pages\ProductsPage;
use Opalina\ShopeeSync\Admin\Pages\ReportsPage;
use Opalina\ShopeeSync\Admin\Pages\ReturnsPage;
use Opalina\ShopeeSync\Admin\Pages\SettingsPage;
use Opalina\ShopeeSync\Admin\Pages\StockPage;
use Opalina\ShopeeSync\Admin\Pages\SyncPage;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const SLUG = 'opl-shopee';

	/** @var Plugin */
	private $plugin;

	/** @var string[] */
	private $hooks = [];

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'assets' ] );
		add_action( 'admin_notices', [ $this, 'notices' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( OPL_SHOPEE_FILE ), [ $this, 'action_links' ] );
		( new Actions( $this->plugin ) )->register();
		( new CatalogActions( $this->plugin ) )->register();
		( new ContentActions( $this->plugin ) )->register();
		( new DecorActions( $this->plugin ) )->register();
		( new NeedActions( $this->plugin ) )->register();
		( new MakeActions( $this->plugin ) )->register();
		( new StoreActions( $this->plugin ) )->register();
		( new AdsActions( $this->plugin ) )->register();
	}

	public function menu(): void {
		$pages         = [
			self::SLUG               => [ 'Tổng quan', Caps::VIEW_REPORTS, [ new DashboardPage( $this->plugin ), 'render' ] ],
			ReportsPage::SLUG        => [ 'Báo cáo', Caps::VIEW_REPORTS, [ new ReportsPage( $this->plugin ), 'render' ] ],
			self::SLUG . '-orders'   => [ 'Đơn hàng', Caps::VIEW_REPORTS, [ new OrdersPage( $this->plugin ), 'render' ] ],
			self::SLUG . '-products' => [ 'Sản phẩm', Caps::VIEW_REPORTS, [ new ProductsPage( $this->plugin ), 'render' ] ],
			CatalogPage::SLUG        => [ 'Ghép 2 sàn', Caps::MANAGE, [ new CatalogPage( $this->plugin ), 'render' ] ],
			StockPage::SLUG          => [ 'Tồn kho', Caps::MANAGE, [ new StockPage( $this->plugin ), 'render' ] ],
			AdsPage::SLUG            => [ 'Quảng cáo', Caps::VIEW_REPORTS, [ new AdsPage( $this->plugin ), 'render' ] ],
			self::SLUG . '-finance'  => [ 'Tài chính', Caps::VIEW_REPORTS, [ new FinancePage( $this->plugin ), 'render' ] ],
			self::SLUG . '-returns'  => [ 'Trả hàng', Caps::VIEW_REPORTS, [ new ReturnsPage( $this->plugin ), 'render' ] ],
			self::SLUG . '-sync'     => [ 'Đồng bộ', Caps::MANAGE, [ new SyncPage( $this->plugin ), 'render' ] ],
			AiPage::SLUG             => [ 'Cấu hình AI', Caps::MANAGE, [ new AiPage( $this->plugin ), 'render' ] ],
			self::SLUG . '-settings' => [ 'Cài đặt', Caps::MANAGE, [ new SettingsPage( $this->plugin ), 'render' ] ],
		];
		$open          = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc.
		$counts        = ( new MenuBadges( $this->plugin ) )->counts( $open );
		$this->hooks[] = (string) add_menu_page( 'Shopee Sync', 'Shopee Sync', Caps::VIEW_REPORTS, self::SLUG, $pages[ self::SLUG ][2], 'dashicons-store', 56 );
		foreach ( $pages as $slug => $page ) {
			$this->hooks[] = (string) add_submenu_page( self::SLUG, $page[0] . ' – Shopee Sync', $page[0] . MenuBadges::bubble( $counts[ $slug ] ?? 0 ), $page[1], $slug, $page[2] );
		}
		self::top_bubble( (int) array_sum( $counts ) );
		foreach ( $this->hooks as $hook ) {
			add_action( 'load-' . $hook, [ $this, 'load' ] );
		}
	}

	/**
	 * The count on the top menu item. Added after the item exists: WordPress names the hooks of the pages after the
	 * title of the top item, so the title itself must not change with the count.
	 */
	private static function top_bubble( int $count ): void {
		global $menu;
		foreach ( is_array( $menu ) && $count > 0 ? $menu : [] as $i => $item ) {
			if ( isset( $item[2] ) && self::SLUG === $item[2] ) {
				$menu[ $i ][0] .= MenuBadges::bubble( $count ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- thêm số vào menu, như WordPress làm với bình luận.
			}
		}
	}

	/** On the plugin's own pages numbers read the Vietnamese way, whatever the language of the user. */
	public function load(): void {
		add_filter(
			'number_format_i18n',
			static function ( $formatted, $number, $decimals ) {
				return Money::number( (float) $number, (int) $decimals );
			},
			10,
			3
		);
	}

	public function assets( string $hook ): void {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'opl-shopee-admin', OPL_SHOPEE_URL . 'assets/admin.css', [], OPL_SHOPEE_VERSION );
		wp_enqueue_script( 'opl-shopee-admin', OPL_SHOPEE_URL . 'assets/admin.js', [], OPL_SHOPEE_VERSION, true );
		if ( isset( $_GET['page'] ) && self::SLUG . '-settings' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ chọn tệp giao diện.
			wp_enqueue_style( 'opl-shopee-decor', OPL_SHOPEE_URL . 'assets/decor.css', [], OPL_SHOPEE_VERSION ); // Bảng các kho ảnh dùng chung kiểu với tab Trang trí.
		}
		if ( isset( $_GET['page'], $_GET['view'] ) && CatalogPage::SLUG === $_GET['page'] && 'decor' === $_GET['view'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ chọn tệp giao diện.
			wp_enqueue_style( 'opl-shopee-decor', OPL_SHOPEE_URL . 'assets/decor.css', [], OPL_SHOPEE_VERSION );
			wp_enqueue_script( 'opl-shopee-decor', OPL_SHOPEE_URL . 'assets/decor.js', [], OPL_SHOPEE_VERSION, true );
			if ( 'make' === ( $_GET['part'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ chọn tệp giao diện.
				wp_enqueue_script( 'opl-shopee-make', OPL_SHOPEE_URL . 'assets/make.js', [], OPL_SHOPEE_VERSION, true );
			}
		}
	}

	public function notices(): void {
		if ( ! Caps::can_manage() ) {
			return;
		}
		foreach ( $this->plugin->notifier()->all() as $type => $alert ) {
			printf(
				'<div class="notice notice-%1$s opl-notice"><p><strong>Opalina Shopee Sync:</strong> %2$s</p><p><a class="button button-primary button-small" href="%3$s">Xem</a> <a class="button button-small" href="%4$s">Ẩn</a></p></div>',
				'ads_advice' === $type ? 'info' : 'warning',
				esc_html( $alert['message'] ),
				esc_url( self::alert_url( (string) $type ) ),
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=opl_shopee_dismiss_alert&type=' . rawurlencode( (string) $type ) ), 'opl_shopee_dismiss_alert' ) )
			);
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( Plugin::legacy_active() && ( ! $screen || false !== strpos( (string) $screen->id, self::SLUG ) || 'plugins' === $screen->id ) ) {
			echo '<div class="notice notice-error"><p><strong>Opalina Shopee Sync:</strong> snippet cũ "Opalina Shopee Reports" vẫn đang bật. Hãy tắt snippet đó (Code Snippets / functions.php). Đồng bộ đang tạm dừng để hai bên không cùng làm mới token Shopee.</p></div>';
		}
	}

	/** The page an alert is about. */
	public static function alert_url( string $type ): string {
		if ( in_array( $type, [ 'ads_advice', 'ads_write' ], true ) ) {
			return Html::url( AdsPage::SLUG, [ 'view' => 'advice' ] );
		}
		if ( 0 === strpos( $type, 'job_' ) ) {
			return Html::url( self::SLUG . '-sync' );
		}
		if ( 'updater' === $type ) {
			return SettingsPage::tab_url( SettingsPage::SYSTEM );
		}
		return Html::url( MenuBadges::ALERTS[ $type ] ?? self::SLUG . '-sync' );
	}

	/**
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ): array {
		array_unshift( $links, '<a href="' . esc_url( Html::url( self::SLUG . '-settings' ) ) . '">Cài đặt</a>' );
		return (array) $links;
	}
}
