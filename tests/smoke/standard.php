<?php
/**
 * Smoke test of "Chỉ nhận ảnh theo chuẩn": a product another program writes through the WooCommerce API stays a draft until
 * it shows its approved set, and after that its pictures cannot be replaced from there. Part of decor.php ($fake, $plugin,
 * $page), with its bucket still connected.
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\PhotoGuard;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Sync\Scheduler;

/** What the bot sends to the website, and what it gets back: status, code, body. */
function opl_smoke_bot( string $method, int $product, array $body ): array {
	wp_set_current_user( 1 );
	$request = new WP_REST_Request( $method, '/wc/v3/products' . ( $product ? '/' . $product : '' ) );
	$request->set_body_params( $body );
	$answer = rest_do_request( $request );
	$data   = $answer->get_data();
	return [ $answer->get_status(), $data['code'] ?? '', $data ];
}

( new DecorConfig() )->save_strict( true );
$approved = [];
foreach ( [ 1, 3, 4, 5, 6, 7, 8, 9 ] as $slot ) {
	$approved[ $slot ] = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/trang-tri/t75/duyet/' . ReadySet::number( $slot ) . '.jpg' );
}
// Tấm 02 có ảnh người đeo nên không nằm trong kho mã.
$worn = imagecreatetruecolor( 2000, 2000 );
imagefill( $worn, 0, 0, 0xC8A890 );
ob_start();
imagejpeg( $worn, null, 90 );
$approved[2] = (string) ob_get_clean();
ksort( $approved );
$raw  = [ opl_smoke_picture( 'tho1.png', 1100 ), opl_smoke_picture( 'tho2.png', 1100 ), opl_smoke_picture( 'tho3.png', 1100 ) ];
$said = '<li>Sản phẩm y hình, do Opalina tự chụp trên mẫu thật.</li>';
$body = [
	'name'          => 'Bông Tai Nụ Citrine 5 Li – Bạc S925',
	'sku'           => 'CHUAN-1',
	'status'        => 'draft',
	'regular_price' => '500000',
	'description'   => $said,
	'images'        => array_map( static function ( int $id ): array { return [ 'id' => $id ]; }, $raw ),
];

/* Sản phẩm mới từ bot: lưu nháp được, chưa công khai được. */

$made = opl_smoke_bot( 'POST', 0, $body );
$new  = (int) ( $made[2]['id'] ?? 0 );
opl_smoke_is( [ 201, 'draft', $raw, [ 'khoa' => true, 'da_duyet' => false ] ], [ $made[0], $made[2]['status'] ?? '', opl_smoke_gallery( $new ), $made[2][ PhotoGuard::FIELD ] ?? null ], 'Bot lưu được bản nháp, và được báo là chưa có bộ ảnh' );
$open = opl_smoke_bot( 'PUT', $new, [ 'status' => 'publish' ] );
opl_smoke_is( [ 409, 'opalina_anh_chua_duyet', 'draft' ], [ $open[0], $open[1], get_post_status( $new ) ], 'Chưa có Bộ 9 Ảnh thì bot không công khai được' );
opl_smoke_has( 'Bộ ảnh đã duyệt', $open[2]['message'], 'Nói rõ phải làm gì' );
$open = opl_smoke_bot( 'POST', 0, [ 'sku' => 'CHUAN-2', 'status' => 'publish' ] + $body );
opl_smoke_is( [ 409, 0 ], [ $open[0], (int) wc_get_product_id_by_sku( 'CHUAN-2' ) ], 'Tạo thẳng bản công khai cũng không được' );

/* Plugin cũng không ghép ảnh khác thay vào. */

do_action( Scheduler::H_CATALOG );
$press = [ 'style' => 'chin', 'trio' => '1', 'frames' => '1', 'old' => '0', 'to' => 'woo' ];
opl_smoke_post( 'decor_apply', $press + [ 'go' => 'rows', 'rows' => [ (string) $new ] ] );
opl_smoke_has( 'chưa có Bộ 9 Ảnh đã duyệt', opl_smoke_notice(), 'Chưa có bộ ảnh thì không tự ghép' );
opl_smoke_post( 'decor_item', [ 'item' => (string) $new, 'go' => 'apply', 'on' => array_map( 'strval', $raw ) ] + $press );
opl_smoke_has( 'chưa có Bộ 9 Ảnh đã duyệt', opl_smoke_notice(), 'Xem riêng từng món cũng vậy' );
opl_smoke_post( 'decor_apply', [ 'style' => 'vong', 'go' => 'rows', 'rows' => [ (string) $new ] ] + $press );
opl_smoke_has( 'mẫu này chưa theo chuẩn ảnh', opl_smoke_notice(), 'Các mẫu khung cũ không dùng cho sản phẩm' );
opl_smoke_is( $raw, opl_smoke_gallery( $new ), 'Ảnh chưa đổi' );
opl_smoke_has( 'Chưa theo chuẩn', opl_smoke_page( $page, [ 'view' => 'decor', 'part' => 'library' ] ), 'Kho mẫu nói mẫu nào chưa theo chuẩn' );
opl_smoke_has( 'Công khai sản phẩm', opl_smoke_page( $page, [ 'view' => 'decor', 'part' => 'watch' ] ), 'Theo dõi mẫu ghi đúng các bước' );
opl_smoke_has( '(website, bản nháp)', opl_smoke_page( $page, [ 'view' => 'decor', 'part' => 'ready' ] ), 'Có danh sách sản phẩm chưa có bộ ảnh' );

/* Bản nháp Shopee của sản phẩm chưa có bộ ảnh thì bị chặn. */

opl_smoke_post( 'catalog_queue', [ 'op' => 'to_shopee', 'rows' => [ 'product:' . $new ] ] );
$draft = opl_smoke_draft( $plugin, DraftRepository::TO_SHOPEE, $new );
opl_smoke_has( 'Ảnh chưa phải Bộ 9 Ảnh đã duyệt', opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] ), 'Bản nháp Shopee báo thiếu bộ ảnh' );

/* Kiểm từng tấm khi tải lên. */

foreach ( [
	[ 1, $approved[3], 'giữa phía trên' ],
	[ 3, $approved[1], 'góc trên bên phải' ],
	[ 5, opl_smoke_photo( 'la', 2000, 2000, 'jpeg' ), 'logo Opalina' ],
	[ 2, opl_smoke_photo( 'nho', 1200, 1200, 'jpeg' ), '2000 × 2000' ],
] as [ $slot, $bytes, $why ] ) {
	$answer = opl_smoke_upload_ready( sprintf( '%d-%02d.jpg', $new, $slot ), $bytes );
	opl_smoke_is( [ false, true ], [ $answer[0], false !== strpos( $answer[1], $why ) ], 'Không nhận tấm sai chuẩn: ' . $answer[1] );
}
opl_smoke_is( true, opl_smoke_upload_set( $new, $approved ), 'Nhận bộ đúng chuẩn' );
opl_smoke_post( 'decor_apply', $press + [ 'go' => 'rows', 'rows' => [ (string) $new ] ] );
$web = opl_smoke_decorate( $plugin, $new );
opl_smoke_is( [ DraftRepository::DONE, array_map( 'md5', array_values( $approved ) ) ], [ $web['state'], opl_smoke_prints( $new ) ], 'Bản nháp nhận đủ chín tấm ' . $web['error'] );
$nine = opl_smoke_gallery( $new );

/* Có bộ ảnh rồi thì công khai được, và bot không thay được ảnh. */

$again = opl_smoke_bot( 'POST', $new, $body );
opl_smoke_is( [ 200, $nine, false ], [ $again[0], opl_smoke_gallery( $new ), strpos( wc_get_product( $new )->get_description(), 'tự chụp' ) ], 'Bot lưu lại bản nháp: giữ chín ảnh, câu về ảnh vẫn đúng' );
$open = opl_smoke_bot( 'PUT', $new, [ 'status' => 'publish' ] );
opl_smoke_is( [ 200, 'publish', [ 'khoa' => true, 'da_duyet' => true ] ], [ $open[0], get_post_status( $new ), $open[2][ PhotoGuard::FIELD ] ?? null ], 'Đủ bộ ảnh thì công khai được ' . $open[1] );
$mixed = array_map( static function ( int $id ): array { return [ 'id' => $id ]; }, array_merge( $raw, $nine ) );
foreach ( [ $body['images'], $mixed, array_reverse( $mixed ) ] as $images ) {
	$swap = opl_smoke_bot( 'PUT', $new, [ 'images' => $images ] );
	opl_smoke_is( [ 409, 'opalina_anh_da_duyet', $nine ], [ $swap[0], $swap[1], opl_smoke_gallery( $new ) ], 'Cập nhật ảnh từ bot không chen được ảnh gốc' );
}
$price = opl_smoke_bot( 'PUT', $new, [ 'regular_price' => '550000' ] );
opl_smoke_is( [ 200, '550000', $nine ], [ $price[0], wc_get_product( $new )->get_regular_price(), opl_smoke_gallery( $new ) ], 'Giá và chữ vẫn sửa được như thường' );

/* Tắt thì như trước. */

( new DecorConfig() )->save_strict( false );
$swap = opl_smoke_bot( 'PUT', $new, [ 'images' => $body['images'] ] );
opl_smoke_is( [ 200, $raw ], [ $swap[0], opl_smoke_gallery( $new ) ], 'Tắt công tắc thì bot đổi được ảnh' );

wp_delete_post( $new, true );
( new DraftRepository() )->delete( 1, (int) $draft['id'] );
$wpdb->delete( Tables::name( 'decor_sets' ), [ 'style' => ReadySet::STYLE ] );
ReadySet::forget();
