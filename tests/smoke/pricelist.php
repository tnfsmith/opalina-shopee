<?php
/**
 * Presses "Xuất bảng giá" and writes the downloaded file to stdout. The button ends the request, so it runs in a process
 * of its own, after catalog.php on the same throwaway site:
 *
 *   wp eval-file tests/smoke/pricelist.php [full] --user=1 > bang-gia.xlsx
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Admin\Admin;
use Opalina\ShopeeSync\Plugin;

if ( 'opl-smoke' !== DB_NAME ) {
	WP_CLI::error( 'Chỉ chạy trên CSDL thử tên "opl-smoke".' );
}
require_once ABSPATH . 'wp-admin/includes/admin.php';
( new Admin( Plugin::instance() ) )->register();
add_filter(
	'pre_http_request',
	static function () {
		return new WP_Error( 'opl_smoke', 'Bài thử không gọi mạng.' );
	}
);
$_POST = [
	'from' => wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ),
	'to'   => wp_date( 'Y-m-d' ),
];
if ( in_array( 'full', $args, true ) ) {
	$_POST['full'] = '1';
}
$_REQUEST['_wpnonce'] = wp_create_nonce( 'opl_shopee_price_list' );
do_action( 'admin_post_opl_shopee_price_list' );
WP_CLI::error( 'Nút Xuất bảng giá không trả về file.' );
