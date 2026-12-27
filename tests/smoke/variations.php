<?php
/**
 * Smoke test of "Thêm, bớt phân loại trên Shopee": the option 50cm goes, two combos of the website come, the pendant
 * keeps its price and its id. Part of catalog.php ($fake, $plugin, $page, $necks, $wpdb), which it leaves as it was.
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Admin\Pages\CatalogVariations;
use Opalina\ShopeeSync\Catalog\WooCatalog;
use Opalina\ShopeeSync\Sync\ProductSync;

$attribute = new WC_Product_Attribute();
$attribute->set_name( 'Phân loại' );
$attribute->set_options( [ 'Mặt dây', 'Combo (Mặt + Dây 42cm)', 'Combo (Mặt + Dây 45cm)', 'Dây' ] );
$attribute->set_visible( true );
$attribute->set_variation( true );
$stone = new WC_Product_Variable();
$stone->set_props( [ 'name' => 'Mặt Dây Citrine Thử 4 Li', 'sku' => 'OPL-ZZ-CIT-4', 'attributes' => [ $attribute ], 'category_ids' => [ $necks ], 'image_id' => opl_smoke_picture( 'OPL-ZZ-CIT-4.png' ) ] );
$stone = $stone->save();
$units = [];
foreach ( [ 'Mặt dây' => [ 'M', 443000 ], 'Combo (Mặt + Dây 42cm)' => [ 'C42', 709000 ], 'Combo (Mặt + Dây 45cm)' => [ 'C', 709000 ], 'Dây' => [ 'D', 266000 ] ] as $option => $row ) {
	$variation = new WC_Product_Variation();
	$variation->set_props( [ 'parent_id' => $stone, 'sku' => 'OPL-ZZ-CIT-4-' . $row[0], 'regular_price' => (string) $row[1], 'manage_stock' => true, 'stock_quantity' => 20, 'attributes' => [ sanitize_title( 'Phân loại' ) => $option ] ] );
	$units[ $row[0] ] = $variation->save();
}
$option            = static function ( int $id, string $name ): array {
	return [ 'variation_option_id' => $id, 'variation_option_name' => $name, 'image_id' => 'a' ];
};
$fake->items[930]  = [
	'base'     => [ 'item_id' => 930, 'item_name' => 'Mặt dây Citrine thử 4 li', 'item_sku' => 'OPL-ZZ-CIT-4', 'item_status' => 'NORMAL', 'has_model' => true, 'category_id' => 100 ],
	'tiers'    => [ [ 'name' => 'Loại', 'option_list' => [ [ 'option' => 'Combo 50cm' ], [ 'option' => 'Mặt dây' ] ] ] ],
	'standard' => [ [ 'variation_id' => 7, 'variation_group_id' => 0, 'variation_name' => 'Loại', 'variation_option_list' => [ $option( 71, 'Combo 50cm' ), $option( 72, 'Mặt dây' ) ] ] ],
	'models'   => [ 1 => Opl_Smoke_Catalog::model( 1, 0, 'OPL-ZZ-CIT-4-C50', 2900000, 3 ), 2 => Opl_Smoke_Catalog::model( 2, 1, 'OPL-ZZ-CIT-4-M', 2149000, 5 ) ],
];
( new ProductSync( $plugin->context() ) )->process( [ 930 ] );
$fake->writes = [];
$view         = [ 'view' => CatalogVariations::VIEW, 'item' => '930' ];
$find         = [ 's' => 'citrine thử' ];

$list = html_entity_decode( opl_smoke_page( $page, $find ) );
opl_smoke_has( 'view=variations&item=930"', $list, 'Dòng của bài có nút thêm, bớt phân loại' );
opl_smoke_has( '3 phân loại Woo (màu đỏ) chưa có trên Shopee', $list, 'Báo đủ phân loại website có mà Shopee chưa có' );
$html = opl_smoke_page( $page, $view );
opl_smoke_has( 'website không bán 1 SKU màu đỏ', $html, 'Chỉ ra lựa chọn website không bán' );
opl_smoke_has( 'value="Combo Mặt+Dây 42cm"', $html, 'Tên phân loại rút gọn theo giới hạn Shopee' );
opl_smoke_is( 2, substr_count( $html, 'value="2548000"' ), 'Combo bằng giá mặt dây trên Shopee cộng tiền dây' );
opl_smoke_is( false, strpos( $html, 'value="write"' ), 'Chưa chọn thì chưa có nút ghi' );
foreach ( [ '0', '999999' ] as $odd ) {
	opl_smoke_has( 'nav-tab', opl_smoke_page( $page, [ 'item' => $odd ] + $view ), 'Bài không có thật thì chỉ báo' );
}

// Không bán trên Shopee: chỉ là dấu trên website.
opl_smoke_post( 'catalog_variations', [ 'item' => '930', 'go' => 'preview', 'units' => [ $units['D'] => [ 'do' => 'skip' ] ] ] );
opl_smoke_is( [ '1', [] ], [ get_post_meta( $units['D'], WooCatalog::SKIP_META, true ), $fake->writes ], 'Đánh dấu không bán, không ghi gì lên Shopee' );
opl_smoke_has( '2 phân loại Woo (màu đỏ) chưa có trên Shopee', opl_smoke_page( $page, $find ), 'Phân loại không bán thì không báo thiếu nữa' );

// Chọn sai thì báo, không ghi.
$add = static function ( string $unit, string $name, string $price = '2548000' ) use ( $units ): array {
	return [ $units[ $unit ] => [ 'do' => 'add', 'name' => $name, 'price' => $price ] ];
};
$all = [ 'item' => '930', 'units' => $add( 'C42', 'Combo 42cm' ) + $add( 'C', 'Combo 45cm', '2.548.000' ) + [ $units['D'] => [ 'do' => 'skip' ] ], 'gone' => [ '0:0', '5:5' ], 'link' => '1' ];
opl_smoke_post( 'catalog_variations', [ 'go' => 'preview', 'units' => $add( 'C42', 'mặt dây' ) ] + $all );
opl_smoke_has( 'đã có phân loại tên', opl_smoke_notice(), 'Trùng tên thì báo ngay' );
opl_smoke_post( 'catalog_variations', [ 'go' => 'preview', 'units' => [], 'gone' => [ '0:0', '0:1' ] ] + $all );
opl_smoke_has( 'ít nhất một lựa chọn', opl_smoke_notice(), 'Không cho gỡ hết' );
opl_smoke_post( 'catalog_variations', [ 'go' => 'write', 'stamp' => 'x' ] + $all );
opl_smoke_has( 'Chưa ghi gì', opl_smoke_notice(), 'Chưa xem trước thì không ghi' );
opl_smoke_is( [], $fake->writes, 'Chưa có lệnh ghi nào' );

// Bài đang trong combo khuyến mãi: báo trước. Shopee nhận lựa chọn mới nhưng không nhận phân loại, thì trả bài về như cũ.
opl_smoke_is( false, strpos( opl_smoke_page( $page, $view ), 'chương trình khuyến mãi:' ), 'Không có khuyến mãi thì không nhắc' );
$fake->promos[930] = [ [ 'promotion_type' => 'Bundle Deal', 'promotion_id' => 5, 'model_id' => 1, 'start_time' => time() - 86400, 'end_time' => time() + 4 * 86400 ], [ 'promotion_type' => 'Deep Discount', 'promotion_id' => 6, 'model_id' => 1, 'start_time' => time() + 9 * 86400, 'end_time' => time() + 10 * 86400 ] ];
opl_smoke_post( 'catalog_variations', [ 'go' => 'preview', 'gone' => [] ] + $all );
$html = opl_smoke_page( $page, $view );
opl_smoke_has( '<strong>Combo khuyến mãi</strong>: đang chạy, tới ', $html, 'Báo chương trình đang chạy và ngày hết' );
opl_smoke_has( '<strong>Giảm giá sâu (Deep Discount)</strong>: sắp chạy, từ ', $html, 'Báo chương trình sắp chạy' );
preg_match( '~name="stamp" value="([a-f0-9]{32})"~', $html, $stamp );
$fake->refuse_add = [ 'The product cannot create new variation because the product has promotion' ];
opl_smoke_post( 'catalog_variations', [ 'item' => '930', 'go' => 'write', 'stamp' => $stamp[1] ?? '' ] );
opl_smoke_has( 'bài trở lại như trước khi thêm', opl_smoke_notice(), 'Không để lại lựa chọn trống' );
opl_smoke_is( [ [ 'Combo 50cm', 'Mặt dây' ], [ 1, 2 ] ], [ array_column( $fake->items[930]['tiers'][0]['option_list'], 'option' ), array_keys( $fake->items[930]['models'] ) ], 'Lựa chọn và phân loại như cũ' );
$fake->promos = [];

// Xem trước, rồi Shopee từ chối vì khuyến mãi.
opl_smoke_post( 'catalog_variations', [ 'go' => 'preview' ] + $all );
$html = opl_smoke_page( $page, $view );
opl_smoke_has( 'Giữ nguyên <strong>1</strong> phân loại', $html, 'Bảng xem trước nói rõ số giữ lại' );
opl_smoke_has( 'không lấy lại được', $html, 'Nói rõ gỡ là mất' );
preg_match( '~name="stamp" value="([a-f0-9]{32})"~', $html, $stamp );
$write              = [ 'item' => '930', 'go' => 'write', 'stamp' => $stamp[1] ?? '' ];
$fake->refuse_tiers = 'product.error_cannt_delete_option_in_promotion';
opl_smoke_post( 'catalog_variations', $write );
opl_smoke_has( 'Kênh Marketing', opl_smoke_notice(), 'Bị khóa vì khuyến mãi thì chỉ chỗ gỡ' );
opl_smoke_is( [ 1, 2 ], array_keys( $fake->items[930]['models'] ), 'Bị từ chối thì không có gì đổi' );

// Ghi thật. Shopee chưa kịp thấy lựa chọn mới ở lần đầu.
$fake->refuse_add   = [ 'Model tier_index error. : model in position [1]' ];
$fake->refuse_tiers = '';
$fake->writes       = [];
$kept               = $fake->items[930]['models'][2];
opl_smoke_post( 'catalog_variations', $write );
opl_smoke_has( 'gỡ 1, thêm 2 phân loại. Đã đọc lại và đối chiếu', opl_smoke_notice(), 'Ghi xong thì đối chiếu' );
opl_smoke_is( [ '/api/v2/media_space/upload_image' => 2, '/api/v2/product/update_tier_variation' => 1, '/api/v2/product/add_model' => 2 ], array_map( 'count', $fake->writes ), 'Chỉ đúng ba loại lệnh' );
$sent = $fake->writes['/api/v2/product/update_tier_variation'][0];
opl_smoke_is( [ [ 'model_id' => 2, 'tier_index' => [ 0 ] ] ], $sent['model_list'], 'Mặt dây được giữ, dời về vị trí đầu' );
opl_smoke_is( [ [ 72, 'Mặt dây' ], [ 0, 'Combo 42cm' ], [ 0, 'Combo 45cm' ] ], array_map( static function ( $row ) { return [ $row['variation_option_id'], $row['variation_option_name'] ]; }, $sent['standardise_tier_variation'][0]['variation_option_list'] ), 'Lựa chọn cũ giữ mã, lựa chọn mới ở sau' );
opl_smoke_is( [ 3, 3 ], [ count( array_filter( array_column( $sent['standardise_tier_variation'][0]['variation_option_list'], 'image_id' ) ) ), count( $fake->items[930]['models'] ) ], 'Lựa chọn nào cũng có ảnh' );
$hold = (int) $plugin->settings()->get( 'stock_buffer' );
opl_smoke_is(
	[ [ 'OPL-ZZ-CIT-4-C42', 2548000, 20 - $hold ], [ 'OPL-ZZ-CIT-4-C', 2548000, 20 - $hold ] ],
	array_map( static function ( $row ) { return [ $row['model_sku'], $row['original_price'], $row['seller_stock'][0]['stock'] ]; }, $fake->writes['/api/v2/product/add_model'][0]['model_list'] ),
	'Phân loại mới đúng SKU, giá, tồn website'
);
opl_smoke_is( [ $kept['price_info'], $kept['stock_info_v2'] ], [ $fake->items[930]['models'][2]['price_info'], $fake->items[930]['models'][2]['stock_info_v2'] ], 'Giá và tồn của mặt dây không đổi' );
opl_smoke_is( [ '101', '102' ], $wpdb->get_col( "SELECT model_id FROM {$wpdb->prefix}opl_shopee_stock_sync WHERE item_id = 930 ORDER BY model_id" ), 'SKU mới vào đồng bộ tồn kho' );
opl_smoke_has( 'Mọi SKU có ở cả hai sàn', opl_smoke_page( $page, $find ), 'Bảng so sánh thấy đủ ngay' );
opl_smoke_is( false, strpos( opl_smoke_page( $page, $view ), 'value="write"' ), 'Ghi xong thì hết lựa chọn cũ' );
opl_smoke_post( 'catalog_variations', $write );
opl_smoke_is( 2, count( $fake->writes['/api/v2/product/add_model'] ), 'Bấm lại lần nữa không ghi thêm' );

// Một lựa chọn trống còn sót: bỏ được, và nói rõ.
$fake->items[930]['standard'][0]['variation_option_list'][] = $option( 75, 'Trống' );
opl_smoke_post( 'catalog_variations', [ 'item' => '930', 'go' => 'preview', 'gone' => [ '0:3' ] ] );
$html = opl_smoke_page( $page, $view );
opl_smoke_has( 'lựa chọn trống, không có phân loại nào bên trong', $html, 'Bảng xem trước có dòng lựa chọn trống' );
preg_match( '~name="stamp" value="([a-f0-9]{32})"~', $html, $stamp );
opl_smoke_post( 'catalog_variations', [ 'item' => '930', 'go' => 'write', 'stamp' => $stamp[1] ?? '' ] );
opl_smoke_has( 'bỏ 1 lựa chọn trống', opl_smoke_notice(), 'Nói đúng việc đã làm' );
opl_smoke_is( 3, count( $fake->items[930]['models'] ), 'Bỏ lựa chọn trống không mất phân loại nào' );

// Dọn để các bài thử sau thấy đúng số sản phẩm như cũ.
wp_delete_post( $stone, true );
foreach ( $units as $id ) {
	wp_delete_post( $id, true );
}
unset( $fake->items[930] );
foreach ( [ 'items', 'models', 'stock_sync' ] as $table ) {
	$wpdb->delete( $wpdb->prefix . 'opl_shopee_' . $table, [ 'item_id' => 930 ] );
}
$fake->writes = [];
