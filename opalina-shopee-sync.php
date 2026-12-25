<?php
/**
 * Plugin Name:       Opalina Shopee Sync
 * Plugin URI:        https://github.com/tnfsmith/opalina-shopee
 * Description:       Đồng bộ sản phẩm, đơn hàng, tài chính và trả hàng từ một gian hàng Shopee về WordPress/WooCommerce để báo cáo; tùy chọn đưa tồn kho WooCommerce lên Shopee và tạo sản phẩm còn thiếu ở cả hai sàn.
 * Version:           0.35.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Opalina
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       opalina-shopee-sync
 * Update URI:        https://github.com/tnfsmith/opalina-shopee
 * WC requires at least: 8.0
 *
 * @package OpalinaShopeeSync
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'OPL_SHOPEE_VERSION' ) ) {
	return;
}

define( 'OPL_SHOPEE_VERSION', '0.35.4' );
define( 'OPL_SHOPEE_FILE', __FILE__ );
define( 'OPL_SHOPEE_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPL_SHOPEE_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Opalina Shopee Sync cần PHP 7.4 trở lên.', 'opalina-shopee-sync' ) . '</p></div>';
		}
	);
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
\Opalina\ShopeeSync\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, [ \Opalina\ShopeeSync\Installer::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \Opalina\ShopeeSync\Installer::class, 'deactivate' ] );

add_action( 'plugins_loaded', [ \Opalina\ShopeeSync\Plugin::class, 'boot' ], 20 );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			// Plugin chỉ dùng bảng riêng, không đụng tới bảng đơn hàng của WooCommerce.
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
