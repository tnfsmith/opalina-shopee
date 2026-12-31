<?php
/**
 * Smoke test of "Ảnh phân loại": the pictures of single variations go up into the bucket, one button changes them on a
 * listing and on a product of the website, and another one brings the old ones back. Part of decor.php ($fake, $plugin,
 * $page), with its bucket still connected.
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Catalog\Decor\OptionPhotos;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Sync\ProductSync;
use Opalina\ShopeeSync\Sync\Scheduler;

/** Upload one file at "Ảnh phân loại", as the page script does. */
function opl_smoke_upload_option( string $name, string $bytes ): array {
	$path = wp_tempnam( 'opl-smoke-phan-loai' );
	file_put_contents( $path, $bytes );
	$_FILES = [ 'file' => [ 'name' => $name, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen( $bytes ) ] ];
	$answer = opl_smoke_ajax( 'decor_option', 'decor_option', [] );
	$_FILES = [];
	unlink( $path );
	return [ $answer['ok'] ?? null, $answer['message'] ?? '' ];
}

/** Run the background job until no picture of a variation waits any more. */
function opl_smoke_options_run(): array {
	$drafts = new DraftRepository();
	wp_set_current_user( 0 );
	for ( $i = 0; $i < 15; $i++ ) {
		$wait = array_filter( $drafts->options( 1 ), static function ( array $draft ): bool { return DraftRepository::WAIT === $draft['state']; } );
		if ( ! $wait ) {
			break;
		}
		foreach ( $wait as $draft ) {
			$drafts->save( (int) $draft['id'], [ 'next_at' => 0 ] );
		}
		as_unschedule_all_actions( Scheduler::H_CATALOG );
		do_action( Scheduler::H_CATALOG );
	}
	wp_set_current_user( 1 );
	return $drafts->options( 1 );
}

$attribute = new WC_Product_Attribute();
$attribute->set_name( 'Phân loại' );
$attribute->set_options( [ 'Mặt dây', 'Combo 42cm' ] );
$attribute->set_visible( true );
$attribute->set_variation( true );
$chain = new WC_Product_Variable();
$chain->set_props( [ 'name' => 'Mặt Dây Peridot 6 Li', 'sku' => 'OPT-1', 'attributes' => [ $attribute ], 'image_id' => opl_smoke_picture( 'opt-bia.png' ) ] );
$chain = $chain->save();
$first = opl_smoke_picture( 'opt-cu.png' );
$kinds = [];
foreach ( [ 'Mặt dây' => $first, 'Combo 42cm' => 0 ] as $option => $image ) {
	$kid = new WC_Product_Variation();
	$kid->set_props( [ 'parent_id' => $chain, 'sku' => 'OPT-1-' . count( $kinds ), 'regular_price' => '700000', 'manage_stock' => true, 'stock_quantity' => 7, 'image_id' => $image ? $image : '', 'attributes' => [ sanitize_title( 'Phân loại' ) => $option ] ] );
	$kinds[] = $kid->save();
}
$option            = static function ( int $id, string $name, string $image ): array {
	return [ 'variation_option_id' => $id, 'variation_option_name' => $name, 'image_id' => $image ];
};
$fake->items[2081] = [
	'base'     => [ 'item_id' => 2081, 'item_name' => 'Mặt dây Peridot 6 li', 'item_sku' => 'OPT-1', 'item_status' => 'NORMAL', 'has_model' => true, 'category_id' => 101, 'image' => Opl_Smoke_Catalog::images( [ 'a' ] ) ],
	'tiers'    => [ [ 'name' => 'Loại', 'option_list' => [ [ 'option' => 'Mặt dây' ], [ 'option' => 'Combo 42cm' ], [ 'option' => 'Hộp quà' ] ] ] ],
	'standard' => [ [ 'variation_id' => 7, 'variation_group_id' => 0, 'variation_name' => 'Loại', 'variation_option_list' => [ $option( 1, 'Mặt dây', 'a' ), $option( 2, 'Combo 42cm', 'b' ), $option( 3, 'Hộp quà', 'c' ) ] ] ],
	'models'   => [ 1 => Opl_Smoke_Catalog::model( 1, 0, 'OPT-1-0', 700000, 7 ), 2 => Opl_Smoke_Catalog::model( 2, 1, 'OPT-1-1', 900000, 7 ), 3 => Opl_Smoke_Catalog::model( 3, 2, 'OPT-1-2', 50000, 7 ) ],
];
( new ProductSync( $plugin->context() ) )->process( [ 2081 ] );
$small  = [ 'view' => 'decor', 'part' => 'options' ];
$pieces = static function () use ( $fake ): array {
	return array_column( $fake->items[2081]['standard'][0]['variation_option_list'], 'image_id', 'variation_option_name' );
};
$worn   = static function () use ( $kinds ): array {
	return array_map( static function ( int $id ): int { return (int) wc_get_product( $id )->get_image_id( 'edit' ); }, $kinds );
};

/* Tải lên: chưa đổi gì, tệp sai thì nói rõ. */

$html = opl_smoke_page( $page, $small );
opl_smoke_has( 'Chưa có bảng gán', $html, 'Chưa có bảng gán thì nói rõ' );
opl_smoke_has( 'id="opl-decor-data"', $html, 'Trang có dữ liệu để decor.js chạy, ô tải tệp mới dùng được' );
$plan = wp_json_encode( [ 'shopee' => [ 2081 => [ 'Mặt dây' => 'mat-opt', 'Combo 42cm' => 'bia-' . $chain ] ], 'website' => [ $chain => [ $kinds[0] => 'mat-opt', $kinds[1] => 'day-opt' ] ], 'alt' => [ 'mat-opt' => 'Mặt dây Peridot, 6 li' ] ] );
$art  = [];
foreach ( [ 'mat-opt', 'day-opt', 'bia' ] as $name ) {
	$art[ $name ] = opl_smoke_photo( $name, 1200, 1200, 'jpeg' );
}
$fake->writes = [];
opl_smoke_is( false, opl_smoke_upload_option( 'phan-cong.json', '{"x":1}' )[0], 'Không nhận bảng gán sai' );
opl_smoke_is( false, opl_smoke_upload_option( 'Anh 1.jpg', $art['bia'] )[0], 'Không nhận tên tệp sai' );
opl_smoke_is( [ [ true, '' ], [ true, '' ] ], [ opl_smoke_upload_option( 'phan-cong.json', $plan ), opl_smoke_upload_option( 'mat-opt.jpg', $art['mat-opt'] ) ], 'Nhận bảng gán và ảnh' );
$html = opl_smoke_page( $page, $small );
opl_smoke_has( 'kho còn thiếu ảnh bia-' . $chain, $html, 'Thiếu ảnh nào thì nói, chưa cho đổi dòng đó' );
opl_smoke_has( 'Đổi cả 0 dòng', $html, 'Dòng thiếu ảnh thì chưa đếm' );
opl_smoke_is( [ [ true, '' ], [ true, '' ] ], [ opl_smoke_upload_option( 'day-opt.jpg', $art['day-opt'] ), opl_smoke_upload_ready( $chain . '-01.jpg', $art['bia'] ) ], 'Tải nốt ảnh còn thiếu' );
$fake->promos[2081] = [ [ 'promotion_type' => 'Bundle Deal', 'promotion_id' => 5, 'model_id' => 1, 'start_time' => time() - 86400, 'end_time' => time() + 86400 ] ];
$html               = opl_smoke_page( $page, $small );
foreach ( [ 'Đổi cả 2 dòng trên hai sàn', '1 phân loại chưa gán ảnh', 'Đang khuyến mãi', 'cf.shopee.vn/file/b_tn' ] as $text ) {
	opl_smoke_has( $text, $html, 'Trang Ảnh phân loại có: ' . $text );
}
opl_smoke_is( [ [], [ 'Mặt dây' => 'a', 'Combo 42cm' => 'b', 'Hộp quà' => 'c' ], [ $first, 0 ] ], [ $fake->writes, $pieces(), $worn() ], 'Tải lên và xem trước chưa đổi gì' );

/* Shopee từ chối vì khuyến mãi: website vẫn đổi, bài Shopee còn nguyên. */

$fake->refuse_tiers = 'product.error_cannt_edit_in_promotion';
opl_smoke_post( 'decor_options', [ 'go' => 'all' ] );
$drafts             = opl_smoke_options_run();
$fake->refuse_tiers = '';
$fake->promos       = [];
opl_smoke_is( [ DraftRepository::ERROR, DraftRepository::DONE ], [ $drafts[2081]['state'], $drafts[ $chain ]['state'] ], 'Hai sàn không chờ nhau ' . $drafts[ $chain ]['error'] );
opl_smoke_has( 'Kênh Marketing', $drafts[2081]['error'], 'Nói vì sao và làm gì' );
opl_smoke_is( [ 'a', 'b', 'c' ], array_values( $pieces() ), 'Bị từ chối thì ảnh trên Shopee còn nguyên' );
opl_smoke_is( [ md5( $art['mat-opt'] ), md5( $art['day-opt'] ) ], array_map( static function ( int $id ): string { return (string) md5_file( get_attached_file( $id ) ); }, $worn() ), 'Biến thể hiện đúng tệp đã duyệt' );
opl_smoke_is( 'Mặt dây Peridot, 6 li', get_post_meta( $worn()[0], '_wp_attachment_image_alt', true ), 'Ảnh có lời mô tả' );
opl_smoke_is( [ 'OPT-1-0', '700000', 7 ], [ wc_get_product( $kinds[0] )->get_sku(), wc_get_product( $kinds[0] )->get_regular_price(), wc_get_product( $kinds[0] )->get_stock_quantity() ], 'SKU, giá, tồn của biến thể giữ nguyên' );

/* Hết khuyến mãi, bấm lại: chỉ còn bài Shopee. */

$models       = $fake->items[2081]['models'];
$fake->writes = [];
opl_smoke_has( 'Đổi cả 1 dòng trên hai sàn', opl_smoke_page( $page, $small ), 'Chỉ còn bài Shopee phải đổi' );
opl_smoke_post( 'decor_options', [ 'go' => 'rows', 'rows' => [ 's-2081' ] ] );
$drafts = opl_smoke_options_run();
opl_smoke_is( DraftRepository::DONE, $drafts[2081]['state'], 'Bấm lại thì đổi được ' . $drafts[2081]['error'] );
opl_smoke_is( [ [], [ md5( $art['mat-opt'] ), md5( $art['bia'] ) ], 'c' ], [ $drafts[2081]['issues'], [ md5( $fake->files[ $pieces()['Mặt dây'] ] ), md5( $fake->files[ $pieces()['Combo 42cm'] ] ) ], $pieces()['Hộp quà'] ], 'Shopee nhận đúng tệp, phân loại chưa gán giữ ảnh cũ' );
$by_field = static function ( array $model ): array {
	ksort( $model ); // Shopee trả các trường theo thứ tự nào cũng được, chỉ so nội dung.
	return $model;
};
opl_smoke_is( array_map( $by_field, $models ), array_map( $by_field, $fake->items[2081]['models'] ), 'Phân loại, giá, tồn, SKU giữ nguyên' );
opl_smoke_is( [ '/api/v2/media_space/upload_image' => 2, '/api/v2/product/update_tier_variation' => 1 ], array_map( 'count', $fake->writes ), 'Chỉ đúng hai loại lệnh' );
$html = opl_smoke_page( $page, $small );
opl_smoke_has( 'Đổi cả 0 dòng trên hai sàn', $html, 'Đổi xong thì không đòi đổi lại' );
opl_smoke_has( 'value="back:s-2081"', $html, 'Có nút khôi phục từng dòng' );
opl_smoke_is( false, strpos( opl_smoke_page( $page, [ 'view' => 'drafts' ] ), 'Ảnh phân loại</' ), 'Không lẫn vào tab Bản nháp' );

/* Kho mất tệp thì lấy lại từ Thư viện website. */

$lost = (string) current( preg_grep( '~^anh-phan-loai/day-opt-[a-f0-9]{8}\.jpg$~', array_keys( $fake->bucket ) ) );
unset( $fake->bucket[ $lost ] );
$stores = new R2Stores();
$audit  = StoreFiles::check( $stores, (string) array_key_first( $stores->all() ) );
opl_smoke_is( [ [], md5( $art['day-opt'] ) ], [ $audit['ready'], md5( $fake->bucket[ $lost ] ?? '' ) ], 'Kiểm kê cất lại ảnh phân loại bị mất' );

/* Khôi phục, và đọc lại từ Shopee sau khi có người đổi tay. */

opl_smoke_post( 'decor_options', [ 'go' => 'back:s-2081' ] );
opl_smoke_post( 'decor_options', [ 'go' => 'back', 'rows' => [ 'w-' . $chain ] ] );
$drafts = opl_smoke_options_run();
opl_smoke_is( [ [ 'a', 'b', 'c' ], [ $first, 0 ] ], [ array_values( $pieces() ), $worn() ], 'Ảnh cũ về đủ trên hai sàn ' . $drafts[2081]['error'] . $drafts[ $chain ]['error'] );
$fake->items[2081]['standard'][0]['variation_option_list'][0]['image_id'] = 'd';
opl_smoke_post( 'decor_options', [ 'go' => 'read' ] );
opl_smoke_has( 'Đã đọc lại ảnh phân loại của 1 bài', opl_smoke_notice(), 'Nút đọc lại từ Shopee' );
opl_smoke_has( 'cf.shopee.vn/file/d_tn', opl_smoke_page( $page, $small ), 'Trang hiện ảnh vừa đổi tay' );

wp_delete_post( $chain, true );
unset( $fake->items[2081] );
foreach ( [ OptionPhotos::STYLE, ReadySet::STYLE ] as $style ) {
	$wpdb->delete( Tables::name( 'decor_sets' ), [ 'style' => $style ] );
}
delete_option( OptionPhotos::LIST );
OptionPhotos::forget();
ReadySet::forget();
