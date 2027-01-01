<?php
/**
 * Smoke test of the stock sync on a real WordPress + WooCommerce + MySQL, with a fake Shopee behind the WordPress HTTP
 * API: database upgrade, admin page and buttons, stock hooks, Action Scheduler. Run by CI:
 *
 *   wp eval-file tests/smoke/stock.php
 *
 * Only for a throwaway site: it creates products and orders and switches the stock sync on.
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Admin\Admin;
use Opalina\ShopeeSync\Admin\Pages\OrdersPage;
use Opalina\ShopeeSync\Admin\Pages\SettingsPage;
use Opalina\ShopeeSync\Admin\Pages\StockPage;
use Opalina\ShopeeSync\Admin\Pages\SyncPage;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Db\Schema;
use Opalina\ShopeeSync\Db\WaybillRepository;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Stock\StockLevel;
use Opalina\ShopeeSync\Stock\StockList;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Sync\Scheduler;

require __DIR__ . '/lib.php';

/** Shop Shopee giả lập: có đơn thì tự trừ tồn, hủy thì tự cộng, update_stock đặt số tuyệt đối. */
final class Opl_Smoke_Shop {

	/** @var array<string,int> "item:model" => seller stock. */
	public $stock = [
		'500:0'  => 3,
		'600:11' => 1,
	];

	/** @var array<string,array<string,mixed>> */
	public $orders = [];

	/** @var array<int,array<string,mixed>> Bodies of update_stock. */
	public $updates = [];

	/** @var string[] */
	public $unknown = [];

	public function order( string $sn, int $item, int $model, string $sku, int $qty ): void {
		$this->orders[ $sn ]                = [
			'order_sn'     => $sn,
			'order_status' => 'UNPAID',
			'create_time'  => time(),
			'update_time'  => time(),
			'currency'     => 'VND',
			'item_list'    => [
				[
					'item_id'                  => $item,
					'model_id'                 => $model,
					'item_name'                => 'Smoke',
					'item_sku'                 => $sku,
					'model_sku'                => $model ? $sku : '',
					'model_quantity_purchased' => $qty,
				],
			],
		];
		$this->stock[ "{$item}:{$model}" ] -= $qty;
	}

	public function cancel( string $sn ): void {
		$line = $this->orders[ $sn ]['item_list'][0];
		$this->orders[ $sn ]['order_status'] = 'CANCELLED';
		++$this->orders[ $sn ]['update_time'];
		$this->stock[ $line['item_id'] . ':' . $line['model_id'] ] += $line['model_quantity_purchased'];
	}

	public function item( int $id ): array {
		$base = [
			'item_id'     => $id,
			'item_name'   => 'Sản phẩm ' . $id,
			'item_sku'    => 500 === $id ? 'SERUM' : '',
			'item_status' => 'NORMAL',
			'has_model'   => 600 === $id,
		];
		return 600 === $id ? $base : $base + [ 'stock_info_v2' => $this->info( "{$id}:0" ) ];
	}

	public function models(): array {
		return [
			'tier_variation' => [
				[
					'name'        => 'Màu',
					'option_list' => [ [ 'option' => 'Đỏ' ] ],
				],
			],
			'model'          => [
				[
					'model_id'      => 11,
					'tier_index'    => [ 0 ],
					'model_sku'     => 'SON-DO',
					'stock_info_v2' => $this->info( '600:11' ),
				],
			],
		];
	}

	private function info( string $key ): array {
		return [
			'summary_info' => [
				'total_reserved_stock'  => 0,
				'total_available_stock' => $this->stock[ $key ],
			],
			'seller_stock' => [ [ 'stock' => $this->stock[ $key ] ] ],
		];
	}

	/**
	 * @param mixed $short Short-circuit value.
	 * @param array<string,mixed> $args Request.
	 * @return mixed
	 */
	public function http( $short, $args, $url ) {
		if ( false === strpos( (string) wp_parse_url( $url, PHP_URL_HOST ), 'shopee' ) ) {
			return new WP_Error( 'smoke', 'Không gọi mạng khi chạy thử.' );
		}
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
		$response = [];
		switch ( $path ) {
			case '/api/v2/order/get_order_list':
				$response = [
					'more'       => false,
					'order_list' => array_values( array_map( static function ( $o ) { return [ 'order_sn' => $o['order_sn'] ]; }, $this->orders ) ),
				];
				break;
			case '/api/v2/order/get_order_detail':
				$response = [ 'order_list' => array_values( array_intersect_key( $this->orders, array_flip( explode( ',', $query['order_sn_list'] ) ) ) ) ];
				break;
			case '/api/v2/product/get_item_base_info':
				$response = [ 'item_list' => array_map( [ $this, 'item' ], array_map( 'intval', explode( ',', $query['item_id_list'] ) ) ) ];
				break;
			case '/api/v2/product/get_model_list':
				$response = $this->models();
				break;
			case '/api/v2/product/update_stock':
				$body            = json_decode( $args['body'], true );
				$this->updates[] = $body;
				foreach ( $body['stock_list'] as $row ) {
					$this->stock[ $body['item_id'] . ':' . $row['model_id'] ] = $row['seller_stock'][0]['stock'];
				}
				break;
			default:
				$this->unknown[] = $path;
		}
		return [
			'headers'  => [],
			'body'     => wp_json_encode(
				[
					'error'    => '',
					'response' => $response,
				]
			),
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
		];
	}
}

function opl_smoke_stock( int $product_id ): int {
	return (int) wc_get_product( $product_id )->get_stock_quantity();
}

/** Run the stock job the way Action Scheduler does, with orders last synced 10 minutes ago. */
function opl_smoke_run( Plugin $plugin ): void {
	as_unschedule_all_actions( Scheduler::H_STOCK );
	$plugin->context()->save_state( 'orders_incremental', [ 'last_to' => time() - 600 ] );
	do_action( Scheduler::H_STOCK );
	$status = $plugin->scheduler()->status( Scheduler::H_STOCK );
	opl_smoke_is( 'ok', $status['status'] ?? '', 'Tác vụ tồn kho chạy xong ' . ( $status['message'] ?? '' ) );
}

/** Run the orders job: new or changed orders have to queue the stock job by themselves. */
function opl_smoke_orders( Plugin $plugin ): void {
	as_unschedule_all_actions( Scheduler::H_STOCK );
	$plugin->context()->save_state( 'orders_incremental', [ 'last_to' => time() - 600 ] );
	do_action( Scheduler::H_ORDERS );
	opl_smoke_is( 'ok', $plugin->scheduler()->status( Scheduler::H_ORDERS )['status'] ?? '', 'Tác vụ đơn hàng chạy xong' );
	opl_smoke_is( true, $plugin->scheduler()->has_pending( Scheduler::H_STOCK ), 'Đơn mới hoặc đổi trạng thái xếp tác vụ tồn kho' );
}

global $wpdb, $submenu;
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
$shop   = new Opl_Smoke_Shop();
$plugin = Plugin::instance();
add_filter( 'pre_http_request', [ $shop, 'http' ], 10, 3 );
( new Admin( $plugin ) )->register();
do_action( 'admin_menu' );

/* ---------- Nâng cấp CSDL ---------- */

opl_smoke_is( '15', get_option( 'opl_shopee_db_version' ), 'CSDL lên phiên bản 15' );
foreach ( [ [ '14', AiConfig::IMAGE_MODEL, 'Lên 0.51.0 thì đổi model vẽ ảnh mặc định cũ sang bản đẹp nhất' ], [ '15', AiConfig::OLD_IMAGE_MODEL, 'Sau đó tự chọn lại Flare thì giữ nguyên' ] ] as [ $opl_from, $opl_want, $opl_what ] ) {
	( new Settings() )->update( [ 'ai_image_model' => AiConfig::OLD_IMAGE_MODEL ] );
	update_option( Schema::OPTION, $opl_from );
	Schema::install();
	opl_smoke_is( $opl_want, ( new Settings() )->get( 'ai_image_model' ), $opl_what );
}
( new Settings() )->update( [ 'ai_image_model' => AiConfig::IMAGE_MODEL ] );
$prefix = $wpdb->prefix . 'opl_shopee_';
foreach ( [ 'stock_sync', 'stock_moves', 'stock_log', 'stock_rules', 'catalog_drafts', 'waybills', 'decor' ] as $table ) {
	opl_smoke_is( $prefix . $table, $wpdb->get_var( "SHOW TABLES LIKE '{$prefix}{$table}'" ), 'Có bảng ' . $table );
}
opl_smoke_is( 'stock_seller', $wpdb->get_var( "SHOW COLUMNS FROM {$prefix}models LIKE 'stock_seller'" ), 'Có cột models.stock_seller' );
opl_smoke_is( 'stock_dirty', $wpdb->get_var( "SHOW COLUMNS FROM {$prefix}orders LIKE 'stock_dirty'" ), 'Có cột orders.stock_dirty' );
opl_smoke_is( true, in_array( StockPage::SLUG, array_column( $submenu[ Admin::SLUG ] ?? [], 2 ), true ), 'Menu có trang Tồn kho' );

/* ---------- Dữ liệu ---------- */

$serum = new WC_Product_Simple();
$serum->set_props( [ 'name' => 'Serum', 'sku' => 'SERUM', 'regular_price' => '100000', 'manage_stock' => true, 'stock_quantity' => 10 ] );
$serum = $serum->save();
$color = new WC_Product_Attribute();
$color->set_name( 'Màu' );
$color->set_options( [ 'Đỏ' ] );
$color->set_variation( true );
$son = new WC_Product_Variable();
$son->set_props( [ 'name' => 'Son', 'manage_stock' => true, 'stock_quantity' => 6, 'attributes' => [ $color ] ] );
$son = $son->save();
$red = new WC_Product_Variation();
$red->set_props( [ 'parent_id' => $son, 'sku' => 'SON-DO', 'regular_price' => '90000', 'attributes' => [ 'mau' => 'Đỏ' ] ] );
$red = $red->save();

$settings = $plugin->settings();
$env      = $settings->active_env();
$page     = new StockPage( $plugin );
opl_smoke_is( true, false !== strpos( opl_smoke_page( $page ), 'Chưa kết nối shop' ), 'Trang Tồn kho khi chưa kết nối shop' );
$plugin->credentials()->save(
	$env,
	[
		'partner_id'         => 1000001,
		'partner_key'        => 'smoke',
		'shop_id'            => 1,
		'access_token'       => 'smoke',
		'refresh_token'      => 'smoke',
		'expires_at'         => time() + 10000,
		'refresh_expires_at' => time() + 100000,
		'connected_at'       => time() - 3600,
	]
);
$plugin->context()->products->save_item( $shop->item( 500 ), null, null, 1 );
$plugin->context()->products->save_item( $shop->item( 600 ), null, $shop->models(), 1 );

/* Trang Sản phẩm: phân loại dùng chung tồn của sản phẩm cha, SKU khác chữ hoa thường, sản phẩm trong thùng rác. */
$queries = new Queries( 1 );
$rows    = array_column( $queries->products( [ 'match' => 'matched' ] )['rows'], null, 'sku' );
opl_smoke_is( [ [ $red, 6 ], [ $serum, 10 ] ], [ [ $rows['SON-DO']['woo_id'], $rows['SON-DO']['woo_stock'] ], [ $rows['SERUM']['woo_id'], $rows['SERUM']['woo_stock'] ] ], 'Tồn Woo của phân loại lấy theo sản phẩm cha' );
opl_smoke_is( $red, $queries->woo_by_sku( [ 'son-do' ] )['son-do']['product_id'] ?? 0, 'SKU viết hoa hay thường đều khớp' );
$gone = new WC_Product_Simple();
$gone->set_props( [ 'name' => 'Bỏ', 'sku' => 'BO-DI', 'regular_price' => '1000', 'manage_stock' => true, 'stock_quantity' => 3 ] );
$gone = $gone->save();
opl_smoke_is( 3, (int) ( $queries->woo_by_sku( [ 'BO-DI' ] )['bo-di']['stock_quantity'] ?? 0 ), 'Sản phẩm đang bán thì thấy' );
wp_trash_post( $gone );
opl_smoke_is( [], $queries->woo_by_sku( [ 'BO-DI' ] ), 'Sản phẩm trong thùng rác không tính' );
wp_delete_post( $gone, true );

/* ---------- Đang tắt ---------- */

$html = opl_smoke_page( $page );
opl_smoke_is( true, false !== strpos( $html, 'Đang tắt' ) && false !== strpos( $html, 'SON-DO' ) && false !== strpos( $html, 'Lệch 7' ), 'Trang so sánh tồn khi đang tắt' );
wc_update_product_stock( $serum, 10 );
opl_smoke_is( false, $plugin->scheduler()->has_pending( Scheduler::H_STOCK ), 'Đang tắt thì tồn Woo đổi không xếp tác vụ' );

/* ---------- Chọn SKU và bật ---------- */

opl_smoke_post( 'stock_settings', [ 'turn_on' => '1', 'confirm' => '1', 'stock_buffer' => '1' ] );
opl_smoke_is( false, $settings->get( 'stock_sync' ), 'Chưa chọn SKU thì không bật được' );
opl_smoke_post( 'stock_select', [ 'op' => 'add', 'models' => [ '500:0', '600:11' ] ] );
opl_smoke_is( '2', $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}stock_sync" ), 'Đã chọn 2 SKU' );
opl_smoke_post( 'stock_settings', [ 'turn_on' => '1', 'stock_buffer' => '1' ] );
opl_smoke_is( false, $settings->get( 'stock_sync' ), 'Chưa xác nhận thì không bật được' );
opl_smoke_is( [], $shop->updates, 'Chưa bật thì chưa ghi gì lên Shopee' );
opl_smoke_post( 'stock_settings', [ 'turn_on' => '1', 'confirm' => '1', 'stock_buffer' => '1' ] );
opl_smoke_is( true, $settings->get( 'stock_sync' ), 'Đã bật' );
opl_smoke_is( true, $plugin->scheduler()->has_pending( Scheduler::H_STOCK ), 'Bật xong có tác vụ chờ chạy' );

opl_smoke_run( $plugin );
opl_smoke_is( [ '500:0' => 9, '600:11' => 5 ], $shop->stock, 'Shopee = tồn Woo trừ 1 giữ lại' );
opl_smoke_is( 2, count( $shop->updates ), 'Mỗi sản phẩm một lệnh ghi' );
opl_smoke_run( $plugin );
opl_smoke_is( 2, count( $shop->updates ), 'Đã bằng nhau thì không ghi nữa' );

/* ---------- Đơn Shopee ---------- */

$shop->order( 'SMOKE0001', 500, 0, 'SERUM', 2 );
$shop->order( 'SMOKE0002', 600, 11, 'SON-DO', 1 );
opl_smoke_orders( $plugin );
opl_smoke_run( $plugin );
opl_smoke_run( $plugin );
opl_smoke_is( 8, opl_smoke_stock( $serum ), 'Đơn Shopee trừ tồn Woo một lần' );
opl_smoke_is( 5, opl_smoke_stock( $son ), 'Biến thể theo tồn cha thì trừ ở sản phẩm cha' );
opl_smoke_is( [ '500:0' => 7, '600:11' => 4 ], $shop->stock, 'Tồn Shopee vẫn đúng sau khi bán' );
opl_smoke_is( 2, count( $shop->updates ), 'Không ghi lại số Shopee vừa tự trừ' );

/* ---------- Đơn web ---------- */

as_unschedule_all_actions( Scheduler::H_STOCK );
$order = wc_create_order();
$order->add_product( wc_get_product( $serum ), 1 );
$order->calculate_totals();
$order->update_status( 'processing' );
opl_smoke_is( 7, opl_smoke_stock( $serum ), 'Đơn web trừ tồn Woo' );
opl_smoke_is( true, $plugin->scheduler()->has_pending( Scheduler::H_STOCK ), 'Đơn web xếp tác vụ tồn kho' );
opl_smoke_run( $plugin );
opl_smoke_is( 6, $shop->stock['500:0'], 'Shopee theo tồn Woo sau đơn web' );

/* ---------- Hủy đơn ---------- */

$shop->cancel( 'SMOKE0001' );
opl_smoke_orders( $plugin );
opl_smoke_run( $plugin );
opl_smoke_is( 9, opl_smoke_stock( $serum ), 'Hủy đơn Shopee chưa gửi thì cộng lại Woo' );
opl_smoke_is( 8, $shop->stock['500:0'], 'Tồn Shopee đúng sau khi hủy' );

/* ---------- Quy tắc tồn riêng ---------- */

opl_smoke_post( 'stock_select', [ 'op' => 'rule', 'models' => [ '600:11' ], 'rule_mode' => 'fixed', 'rule_value' => '20', 'rule_note' => 'Hàng đặt làm' ] );
opl_smoke_run( $plugin );
opl_smoke_is( [ '500:0' => 8, '600:11' => 20 ], $shop->stock, 'SKU có quy tắc riêng ghi đúng số riêng' );
$html = opl_smoke_page( $page, [ 'show' => 'rule' ] );
opl_smoke_is( true, false !== strpos( $html, 'Hàng đặt làm' ) && false !== strpos( $html, 'Luôn 20' ), 'Bảng hiện quy tắc riêng' );
opl_smoke_post( 'stock_select', [ 'op' => 'rule', 'models' => [ '600:11' ], 'rule_mode' => '' ] );
opl_smoke_run( $plugin );
opl_smoke_is( [ '500:0' => 8, '600:11' => 4 ], $shop->stock, 'Bỏ quy tắc riêng thì theo Woo trở lại' );

/* ---------- Trang khi đang bật, tắt ---------- */

foreach ( [ [], [ 'show' => 'on' ], [ 'show' => 'diff' ], [ 's' => 'serum' ], [ 'log' => 'SMOKE0001' ] ] as $get ) {
	$html = opl_smoke_page( $page, $get );
	opl_smoke_is( true, false !== strpos( $html, 'Đang bật' ) && false !== strpos( $html, 'Lịch sử tồn kho' ), 'Trang Tồn kho ' . wp_json_encode( $get ) );
}
opl_smoke_is( true, false !== strpos( $html, 'Đơn Shopee trừ tồn Woo' ) && false !== strpos( $html, 'cộng lại Woo' ), 'Lịch sử có dòng trừ và cộng lại' );
opl_smoke_is( true, false !== strpos( opl_smoke_page( new SyncPage( $plugin ) ), 'Tồn kho Woo → Shopee' ), 'Trang Đồng bộ có tác vụ tồn kho' );
opl_smoke_post( 'stock_select', [ 'op' => 'push_all' ] );
opl_smoke_post( 'stock_select', [ 'op' => 'remove', 'models' => [ '600:11' ] ] );
opl_smoke_is( '1', $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}stock_sync" ), 'Bỏ chọn 1 SKU' );
opl_smoke_post( 'stock_settings', [ 'turn_off' => '1' ] );
opl_smoke_is( false, $settings->get( 'stock_sync' ), 'Đã tắt' );

/* ---------- San bằng tồn một lần, đồng bộ vẫn tắt ---------- */

$settings->update( [ 'stock_buffer' => 0 ] );
$resync = static function () use ( $plugin, $shop ): void {
	$plugin->context()->products->save_item( $shop->item( 500 ), null, null, 1 );
	$plugin->context()->products->save_item( $shop->item( 600 ), null, $shop->models(), 1 );
};
$form   = static function ( array $want = [] ): array {
	$groups = StockLevel::groups( ( new StockList() )->rows( 1, 0 ), 0 );
	return [
		'want' => array_map( 'strval', $want + array_column( array_map( null, array_keys( $groups ), array_column( $groups, 'want' ) ), 1, 0 ) ),
		'seen' => array_map( [ StockLevel::class, 'seen' ], $groups ),
	];
};
$shop->stock = [ '500:0' => 14, '600:11' => 4 ];
$resync();
opl_smoke_is( [ '500:0' => 14, '600:11' => 5 ], array_map( static function ( $g ) { return $g['want']; }, StockLevel::groups( ( new StockList() )->rows( 1, 0 ), 0 ) ), 'Lấy số lớn hơn của hai sàn' );
opl_smoke_has( '>Ghi cả 2 SKU lên hai sàn</button>', opl_smoke_page( $page ), 'Thẻ San bằng tồn' );
opl_smoke_post( 'stock_level', [ 'go' => 'all' ] + $form( [ '600:11' => '-1' ] ) );
opl_smoke_has( 'phải là số nguyên', opl_smoke_notice(), 'Số sai thì không ghi gì' );
opl_smoke_post( 'stock_level', [ 'go' => 'rows' ] + $form() );
opl_smoke_has( 'Chưa đánh dấu SKU nào', opl_smoke_notice(), 'Chưa đánh dấu thì không ghi gì' );
opl_smoke_is( [], StockLevel::state()['left'], 'Không có việc nào được xếp' );
opl_smoke_post( 'stock_level', [ 'go' => 'all' ] + $form( [ '600:11' => '50' ] ) );
opl_smoke_has( 'Còn 2 SKU', opl_smoke_page( $page ), 'Trang báo đang ghi' );
opl_smoke_run( $plugin );
$own = wc_get_product( $red );
opl_smoke_is( [ 14, 50, true, 5 ], [ opl_smoke_stock( $serum ), (int) $own->get_stock_quantity(), $own->get_manage_stock(), opl_smoke_stock( $son ) ], 'Website có số mới, phân loại có tồn riêng, sản phẩm cha giữ nguyên' );
opl_smoke_is( [ '500:0' => 14, '600:11' => 50 ], $shop->stock, 'Shopee có cùng số' );
$state = StockLevel::state();
opl_smoke_is( [ [], 2, 1, [] ], [ $state['left'], $state['woo'], $state['shopee'], $state['skipped'] ], 'Đếm đúng việc đã làm, số đã đúng thì không gửi lại' );
opl_smoke_has( 'Mọi SKU khớp đang bằng nhau', opl_smoke_page( $page ), 'Xong thì không còn SKU lệch' );
opl_smoke_is( false, $settings->get( 'stock_sync' ), 'Đồng bộ liên tục vẫn tắt' );

$plain = wc_get_product( $serum );
$plain->set_manage_stock( false );
$plain->save();
$html = opl_smoke_page( $page );
opl_smoke_has( 'chưa quản lý', $html, 'Website chưa quản lý tồn thì nói rõ' );
opl_smoke_post( 'stock_level', [ 'go' => 'rows', 'rows' => [ '500:0' ] ] + $form( [ '500:0' => '20' ] ) );
$shop->stock['500:0'] = 13; // Có người vừa mua, plugin chưa đọc lại.
opl_smoke_run( $plugin );
opl_smoke_is( [ 20, 13 ], [ opl_smoke_stock( $serum ), $shop->stock['500:0'] ], 'Tồn Shopee vừa đổi thì không ghi đè' );
opl_smoke_has( 'vừa đổi từ 14 thành 13', opl_smoke_page( $page ), 'Trang nói rõ chỗ bỏ qua' );
opl_smoke_post( 'stock_level', [ 'go' => 'all' ] + $form() );
opl_smoke_run( $plugin );
opl_smoke_is( [ 20, 20 ], [ opl_smoke_stock( $serum ), $shop->stock['500:0'] ], 'Bấm lại sau khi xem thì ghi' );

/* ---------- Phiếu in đơn hàng: cột tải PDF, chỉ khi bật ---------- */

$order_sn = (string) $wpdb->get_var( "SELECT order_sn FROM {$prefix}orders ORDER BY create_time DESC LIMIT 1" );
opl_smoke_is( true, '' !== $order_sn, 'Có đơn để thử phiếu in' );
$html = opl_smoke_page( new OrdersPage( $plugin ) );
opl_smoke_is( false, false !== strpos( $html, 'Tải PDF' ), 'Chưa bật thì trang Đơn hàng không có cột Phiếu in' );
opl_smoke_is( true, false !== strpos( $html, 'Phiếu in đơn hàng' ) && false !== strpos( $html, 'Bật ở trang Cài đặt' ), 'Thanh dữ liệu chỉ chỗ bật phiếu in' );
$settings->update( [ 'waybills' => true ] );
( new WaybillRepository() )->keep( Plugin::instance()->report_shop_id(), $order_sn, "%PDF-1.4\nsmoke", 'NORMAL_AIR_WAYBILL', time() );
$html = opl_smoke_page( new OrdersPage( $plugin ) );
opl_smoke_is( true, false !== strpos( $html, '>Phiếu in<' ) && false !== strpos( $html, 'Tải PDF' ) && false !== strpos( $html, 'opl_shopee_waybill' ), 'Bật rồi thì có nút Tải PDF' );
opl_smoke_is( "%PDF-1.4\nsmoke", ( new WaybillRepository() )->file( Plugin::instance()->report_shop_id(), $order_sn, time() ), 'Đọc lại được phiếu đã mã hóa' );
$html = opl_smoke_page( new SettingsPage( $plugin ), [ 'tab' => 'sync' ] );
opl_smoke_is( true, false !== strpos( $html, 'settings[waybills]' ), 'Trang Cài đặt có công tắc phiếu in' );
$settings->update( [ 'waybills' => false ] );

/* ---------- Thẻ Cập nhật plugin (không có mạng) ---------- */

opl_smoke_post( 'check_update', [] );
$html = opl_smoke_page( new SettingsPage( $plugin ), [ 'tab' => 'system' ] );
opl_smoke_is( true, false !== strpos( $html, 'Cập nhật plugin' ) && false !== strpos( $html, 'Không kết nối được GitHub' ), 'Trang Cài đặt báo lý do không kiểm tra được bản mới' );

opl_smoke_is( [], $shop->unknown, 'Không gọi API Shopee nào khác' );
opl_smoke_no_errors();
opl_smoke_done( 'Đồng bộ tồn kho chạy đúng trên WordPress + WooCommerce thật.' );
