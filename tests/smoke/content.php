<?php
/**
 * Second half of catalog.php, which requires this file: a product that is on both platforms gets the same pictures,
 * texts and video on both, a part Shopee refuses is tried again, everything can be put back, and nothing else changes.
 *
 * Uses $fake, $plugin, $page, $new (the Woo product made from Shopee 900) and $model (the one Shopee 1000 was made from).
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\PictureLooks;
use Opalina\ShopeeSync\Catalog\ShopeeMedia;
use Opalina\ShopeeSync\Catalog\ShopeeVideo;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Sync\ProductSync;
use Opalina\ShopeeSync\Sync\Scheduler;

/** Run the background job, with nobody signed in, until this comparison stops waiting. */
function opl_smoke_sync( Plugin $plugin, int $item ): array {
	$drafts = new DraftRepository();
	wp_set_current_user( 0 );
	for ( $i = 0; $i < 15; $i++ ) {
		$draft = $drafts->find( 1, DraftRepository::SYNC, $item );
		if ( DraftRepository::WAIT !== $draft['state'] ) {
			break;
		}
		$drafts->save( (int) $draft['id'], [ 'next_at' => 0 ] );
		as_unschedule_all_actions( Scheduler::H_CATALOG );
		do_action( Scheduler::H_CATALOG );
	}
	wp_set_current_user( 1 );
	return $draft;
}

/** What the browser sends for a comparison; null in $change = not ticked. */
function opl_smoke_form( array $draft, array $change = [] ): array {
	$data = $draft['data'];
	$post = [
		'id'              => $draft['id'],
		'has_pictures'    => '1',
		'on'              => array_map( 'strval', array_keys( array_filter( array_column( $data['pictures'], 'on' ) ) ) ),
		'pos'             => array_map( 'strval', range( 1, max( 1, count( $data['pictures'] ) ) ) ),
		'to_shopee'       => $data['to_shopee'] ? '1' : null,
		'to_woo'          => $data['to_woo'] ? '1' : null,
		'text_shopee'     => wp_slash( $data['texts']['shopee']['value'] ),
		'use_text_shopee' => $data['texts']['shopee']['on'] ? '1' : null,
		'text_woo'        => wp_slash( $data['texts']['woo']['value'] ),
		'use_text_woo'    => $data['texts']['woo']['on'] ? '1' : null,
		'name_shopee'     => wp_slash( $data['names']['shopee'] ),
		'name_woo'        => wp_slash( $data['names']['woo'] ),
		'has_video'       => '1',
		'video'           => (string) $data['video']['id'],
		'video_to_shopee' => $data['video']['to_shopee'] ? '1' : null,
		'video_to_woo'    => $data['video']['to_woo'] ? '1' : null,
	];
	return array_filter(
		$change + $post,
		static function ( $value ) {
			return null !== $value;
		}
	);
}

/** What the shop makes of a photo before it goes to Shopee: cut to a square, a frame, the logo, a dark foot. */
function opl_smoke_frame( string $bytes ): string {
	$photo = imagecreatefromstring( $bytes );
	$out   = imagecreatetruecolor( 1200, 1200 );
	imagefill( $out, 0, 0, imagecolorallocate( $out, 214, 190, 150 ) );
	imagecopyresampled( $out, $photo, 72, 132, 0, 0, 1056, 996, imagesx( $photo ), (int) ( imagesx( $photo ) * 996 / 1056 ) );
	imagefilledrectangle( $out, 0, 1116, 1200, 1200, imagecolorallocate( $out, 22, 34, 60 ) );
	imagestring( $out, 5, 540, 60, 'O P A L I N A', imagecolorallocate( $out, 90, 60, 40 ) );
	ob_start();
	imagejpeg( $out, null, 85 );
	return (string) ob_get_clean();
}

/** Pictures customers see, the cover first. */
function opl_smoke_gallery( int $product_id ): array {
	$product = wc_get_product( $product_id );
	return array_merge( [ (int) $product->get_image_id() ], array_map( 'intval', $product->get_gallery_image_ids() ) );
}

function opl_smoke_shows( Opl_Smoke_Catalog $fake, int $item ): array {
	return $fake->items[ $item ]['base']['image']['image_id_list'];
}

$drafts = new DraftRepository();
$garnet = $new->get_id();
$state  = static function ( int $item ): array {
	return ( new ContentCompare( 1 ) )->states()[ $item ]['state'];
};

/* Sản phẩm vừa tạo từ sàn kia thì hai bên đã thống nhất, không bị nhắc lại. */

$both = $state( 1000 );
opl_smoke_is( [ ContentSync::SAME, ContentSync::SAME, true ], [ $both['images'], $both['text'], $both['ok'] ], 'Sản phẩm Shopee vừa tạo từ website: ảnh và mô tả đã thống nhất' );
$both = $state( 900 );
opl_smoke_is( [ ContentSync::SAME, ContentSync::SAME, true ], [ $both['images'], $both['text'], $both['ok'] ], 'Sản phẩm Woo vừa tạo từ Shopee: ảnh và mô tả đã thống nhất' );

/* Hai bên bị sửa khác nhau. */

$old_text = 'Mặt dây Garnet cũ, ảnh thật, hàng có sẵn tại shop. Hãy chọn đúng loại trước khi đặt.';
$old_name = $fake->items[900]['base']['item_name'];
$fake->items[900]['base']['image']       = Opl_Smoke_Catalog::images( [ 'b', 'a', 'd' ] );
$fake->items[900]['base']['description'] = $old_text;
[ $file_a, $file_b ]                     = opl_smoke_gallery( $garnet );
$wide  = opl_smoke_picture( 'anh-ngang.webp', 1500, 1000 );
$tiny  = opl_smoke_picture( 'anh-nho.png', 300 );
$new   = wc_get_product( $garnet );
$embed = '<iframe src="https://www.youtube.com/embed/opalina"></iframe>';
$new->set_gallery_image_ids( [ $file_b, $wide, $tiny ] );
$new->set_description( $new->get_description() . "\n" . $embed );
$new->save();
( new ProductSync( $plugin->context() ) )->process( [ 900 ] );
$list = [ 'view' => 'content' ];
$html = opl_smoke_page( $page, $list );
opl_smoke_has( 'Đang xem 3 ảnh mới ở nền', $html, 'Ảnh mới được xem ở nền' );
opl_smoke_has( 'Đang chờ so ảnh', $html, 'Chưa xem ảnh thì chưa kết luận' );
do_action( Scheduler::H_CATALOG );
$html = opl_smoke_page( $page, $list );
opl_smoke_is( [ 'pictures' => 0, 'products' => 0 ], ( new ContentCompare( 1 ) )->pending(), 'Một lượt nền xem và so hết ảnh' );
opl_smoke_has( '1 ảnh chỉ có trên Shopee, 2 ảnh chỉ có trên website', $html, 'Nói đúng ảnh nào thiếu ở bên nào' );

/* Cập nhật plugin trong ngày: bản ghi ảnh của phiên bản cũ phải được xem lại ngay, không phải coi như ảnh hỏng rồi chờ một ngày. */

$seen_table = Tables::name( 'pictures' );
$pictures   = [];
foreach ( ( new ContentCompare( 1 ) )->rows() as $row ) {
	$pictures = array_merge( $pictures, array_column( $row['shopee']['images'], 'image' ), array_map( 'intval', ContentSync::attachments( $row['products'] ) ) );
}
$before = array_column( ( new ContentCompare( 1 ) )->states(), 'state' );
$GLOBALS['wpdb']->query( "UPDATE {$seen_table} SET look = REPLACE( look, '\"v\":" . PictureLooks::VERSION . ",', '\"v\":" . ( PictureLooks::VERSION - 1 ) . ",' )" );
opl_smoke_is( count( array_unique( $pictures ) ), ( new ContentCompare( 1 ) )->pending()['pictures'], 'Bản ghi của phiên bản cũ thì xem lại mọi ảnh' );
do_action( Scheduler::H_CATALOG );
opl_smoke_is( [ [ 'pictures' => 0, 'products' => 0 ], $before ], [ ( new ContentCompare( 1 ) )->pending(), array_column( ( new ContentCompare( 1 ) )->states(), 'state' ) ], 'Xem lại xong thì kết quả như trước' );
$GLOBALS['wpdb']->query( "UPDATE {$seen_table} SET look = '' WHERE image_id = 'd'" );
opl_smoke_has( '1 ảnh không đọc được nên chưa so', opl_smoke_page( $page, $list ), 'Ảnh hỏng thì nói rõ là không đọc được' );
$GLOBALS['wpdb']->query( "UPDATE {$seen_table} SET seen_at = 0 WHERE image_id = 'd'" );
do_action( Scheduler::H_CATALOG );
opl_smoke_is( $before, array_column( ( new ContentCompare( 1 ) )->states(), 'state' ), 'Qua một ngày thì thử lại ảnh hỏng' );
opl_smoke_has( 'Mô tả khác nhau', $html, 'Một bên sửa bài thì báo lại' );
opl_smoke_has( 'value="sync:item:900"', $html, 'Có nút So và đồng bộ' );
opl_smoke_has( "value=\"20\" selected='selected'", $html, 'Tab Ảnh và bài đăng mặc định 20 sản phẩm' );
opl_smoke_ids( $html, 900, $garnet, 'Ảnh và bài đăng' );
opl_smoke_ids( opl_smoke_page( $page, $list + [ 's' => 'Website #' . $garnet ] ), 900, $garnet, 'Tìm bằng ID website' );
opl_smoke_has( 'src="https://cf.shopee.vn/file/d_tn"', $html, 'Bảng dùng ảnh nhỏ của Shopee' );
foreach ( [ 'todo', 'images', 'odd', 'wide', 'text', 'poor', 'video', 'ok' ] as $show ) {
	opl_smoke_page( $page, $list + [ 'show' => $show ] );
}
opl_smoke_has( 'Không có sản phẩm nào khớp bộ lọc', opl_smoke_page( $page, $list + [ 's' => 'khong co gi' ] ), 'Tìm không thấy thì nói rõ' );
opl_smoke_has( 'sản phẩm có bộ ảnh hai bên khác nhau', opl_smoke_page( $page, [ 'view' => 'standard' ] ), 'Trang kiểm tra cấu hình báo ảnh khác nhau' );

/* So hai bên. */

$fake->writes = [];
opl_smoke_post( 'catalog_queue', [ 'one' => 'sync:item:900' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ DraftRepository::DRAFT, '' ], [ $draft['state'], $draft['error'] ], 'So xong hai bên' );
$order = static function ( array $draft ): array {
	return array_map( static function ( $p ) { return $p['image'] . '/' . $p['id']; }, $draft['data']['pictures'] );
};
opl_smoke_is( [ 'both', [ "a/$file_a", "b/$file_b", "/$wide", "/$tiny", 'd/0' ] ], [ $draft['data']['lead'], $order( $draft ) ], 'Một bộ ảnh chung, ảnh giống nhau được gộp làm một' );
opl_smoke_is( [ true, true, true, false ], [ $draft['data']['to_shopee'], $draft['data']['to_woo'], $draft['data']['texts']['shopee']['on'], $draft['data']['texts']['woo']['on'] ], 'Đề xuất sẵn: ảnh cho cả hai bên, bài đầy đủ của website cho Shopee' );
$link = [ 'view' => 'draft', 'id' => $draft['id'] ];
$html = opl_smoke_page( $page, $link );
foreach ( [ 'Bộ ảnh dùng chung', 'Dùng bộ ảnh Shopee', 'Dùng bộ ảnh website', 'Quá nhỏ', 'Có ở cả hai', 'Chỉ có trên Shopee', 'Đồng bộ các phần đã chọn', 'Ảnh thứ 4 nhỏ hơn 500 px', 'data-opl-count="3000"' ] as $needle ) {
	opl_smoke_has( $needle, $html, 'Trang so sánh có: ' . $needle );
}
preg_match( '/name="go" value="([a-z_]+)"/', (string) strstr( $html, 'class="opl-draft"' ), $first );
opl_smoke_is( 'save', $first[1] ?? '', 'Nhấn Enter trong biểu mẫu là Lưu, không phải xếp lại ảnh' );
opl_smoke_post( 'catalog_queue', [ 'op' => 'sync', 'rows' => [ 'item:900' ] ] );
opl_smoke_is( $draft['id'], $drafts->find( 1, DraftRepository::SYNC, 900 )['id'], 'Bản đang chờ duyệt không bị soạn đè' );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'lead_shopee' ] ) );
$draft = $drafts->get( 1, (int) $draft['id'] );
opl_smoke_is( [ "b/$file_b", "a/$file_a", 'd/0', "/$wide", "/$tiny" ], $order( $draft ), 'Dùng bộ ảnh Shopee thì xếp theo Shopee' );
opl_smoke_is( [ [ true, true, true, false, false ], false, true ], [ array_column( $draft['data']['pictures'], 'on' ), $draft['data']['to_shopee'], $draft['data']['to_woo'] ], 'Dùng bộ ảnh Shopee thì chỉ website nhận ảnh, đúng các ảnh của Shopee' );
opl_smoke_has( 'Website sẽ bỏ 2 ảnh đang có', opl_smoke_page( $page, $link ), 'Báo trước website mất ảnh nào' );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'lead_both' ] ) );
$draft = $drafts->get( 1, (int) $draft['id'] );
opl_smoke_is( [ 5, true, true ], [ count( array_filter( array_column( $draft['data']['pictures'], 'on' ) ) ), $draft['data']['to_shopee'], $draft['data']['to_woo'] ], 'Gộp cả hai thì hai bên cùng nhận đủ ảnh' );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'save', 'pos' => [ '2', '1', '4', '5', '3' ] ] ) );
$draft = $drafts->get( 1, (int) $draft['id'] );
opl_smoke_is( [ "b/$file_b", "a/$file_a", 'd/0', "/$wide", "/$tiny" ], $order( $draft ), 'Tự xếp thứ tự được' );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'create', 'text_shopee' => wp_slash( $draft['data']['texts']['shopee']['value'] . "\nGọi 0901234567" ) ] ) );
opl_smoke_is( DraftRepository::DRAFT, $drafts->get( 1, (int) $draft['id'] )['state'], 'Bài có số điện thoại thì không cho ghi' );
opl_smoke_is( [], $fake->writes, 'Chưa duyệt thì chưa ghi gì lên Shopee' );
opl_smoke_is( [ $file_a, $file_b, $wide, $tiny ], opl_smoke_gallery( $garnet ), 'Chưa duyệt thì chưa đổi gì trên website' );

/* Ghi; Shopee từ chối tên vì đang khuyến mãi. */

$fake->refuse = [ 'item_name' => 'product.error_item_in_promotion_lock' ];
$new_name     = 'Mặt dây chuyền Garnet tròn 6 li bạc S925 xi bạch kim';
$text         = $draft['data']['texts']['shopee']['value'];
$sent         = count( $fake->sent );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'create', 'name_shopee' => $new_name ] ) );
opl_smoke_has( 'Đang ghi ở nền', opl_smoke_notice(), 'Bấm Đồng bộ thì ghi ở nền' );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( DraftRepository::ERROR, $draft['state'], 'Còn phần chưa ghi được thì báo' );
opl_smoke_has( 'Xong: Ảnh trên Shopee, Mô tả trên Shopee, Ảnh trên website. Chưa xong – Tên trên Shopee: sản phẩm đang chạy khuyến mãi', $draft['error'], 'Nói rõ phần nào xong, phần nào chưa và vì sao' );
$writes = $fake->writes['/api/v2/product/update_item'];
opl_smoke_is( [ [ 'item_id', 'image' ], [ 'item_id', 'description', 'description_type' ], [ 'item_id', 'item_name' ] ], array_map( 'array_keys', $writes ), 'Mỗi lần chỉ gửi một nhóm, không có giá, tồn kho hay SKU' );
opl_smoke_is( [], array_diff( array_keys( $fake->writes ), [ '/api/v2/product/update_item', '/api/v2/media_space/upload_image' ] ), 'Không gọi API ghi nào khác' );
$image = 'img' . $fake->uploads;
opl_smoke_is( [ 'b', 'a', 'd', $image ], opl_smoke_shows( $fake, 900 ), 'Shopee nhận đúng ảnh, đúng thứ tự, bỏ ảnh quá nhỏ' );
opl_smoke_is( [ 1, [ 1500, 1500, 'image/jpeg' ] ], [ count( $fake->sent ) - $sent, array_slice( end( $fake->sent ), 0, 3 ) ], 'Chỉ gửi ảnh Shopee chưa có; ảnh ngang WebP thành khung vuông JPG' );
opl_smoke_is( $text, $fake->items[900]['base']['description'], 'Mô tả Shopee là bài đã duyệt' );
$file_d = ShopeeMedia::files( [ 'd' ] )['d'][0] ?? 0;
opl_smoke_is( [ $file_b, $file_a, $file_d, $wide, $tiny ], opl_smoke_gallery( $garnet ), 'Website nhận cùng bộ ảnh, cùng thứ tự' );
opl_smoke_is( [ 'Mặt Dây Garnet Tròn 6 Li Opalina – ảnh 3', 0 ], [ get_post_meta( $file_d, '_wp_attachment_image_alt', true ), strpos( basename( (string) get_attached_file( $file_d ) ), 'OPL-PT-GAR-6-3' ) ], 'Ảnh tải về có tên theo SKU và chữ thay thế' );
$new = wc_get_product( $garnet );
opl_smoke_has( $embed, $new->get_description(), 'Ghi ở nền không làm mất đoạn nhúng trong bài' );
$units = [];
foreach ( $new->get_children() as $child ) {
	$units[] = wc_get_product( $child )->get_image_id( 'edit' ) > 0;
}
opl_smoke_is( 1, count( array_filter( $units ) ), 'Ảnh của phân loại giữ nguyên' );
opl_smoke_has( 'Thử lại', opl_smoke_page( $page, $link ), 'Trang có nút Thử lại' );

/* Thử lại chỉ làm phần còn thiếu. */

$fake->refuse = [];
$fake->writes = [];
opl_smoke_post( 'catalog_draft', [ 'id' => $draft['id'], 'go' => 'retry' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ DraftRepository::DONE, '' ], [ $draft['state'], $draft['error'] ], 'Thử lại thì xong' );
opl_smoke_is( [ '/api/v2/product/update_item' => [ [ 'item_id' => 900, 'item_name' => $new_name ] ] ], $fake->writes, 'Thử lại không gửi lại phần đã xong' );
opl_smoke_has( 'Đã ghi: Ảnh trên Shopee, Mô tả trên Shopee, Tên trên Shopee, Ảnh trên website.', opl_smoke_page( $page, $link ), 'Trang nói đã ghi những gì' );
$both = $state( 900 );
opl_smoke_is( [ ContentSync::SAME, ContentSync::SAME, true ], [ $both['images'], $both['text'], $both['ok'] ], 'Sau khi ghi, bảng báo đã thống nhất' );

/* Khôi phục. */

$fake->writes = [];
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'restore' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ DraftRepository::DONE, '' ], [ $draft['state'], $draft['error'] ], 'Khôi phục xong' );
opl_smoke_is( [ [ 'b', 'a', 'd' ], $old_text, $old_name ], [ opl_smoke_shows( $fake, 900 ), $fake->items[900]['base']['description'], $fake->items[900]['base']['item_name'] ], 'Shopee về đúng ảnh, bài, tên cũ' );
opl_smoke_is( [ $file_a, $file_b, $wide, $tiny ], opl_smoke_gallery( $garnet ), 'Website về đúng bộ ảnh cũ' );
opl_smoke_is( false, isset( $fake->writes['/api/v2/media_space/upload_image'] ), 'Khôi phục không phải gửi lại ảnh' );
$html = opl_smoke_page( $page, $link );
opl_smoke_has( 'Đã khôi phục: ', $html, 'Trang nói đã khôi phục' );
opl_smoke_has( 'Xong rồi, không cần bấm gì thêm.', $html, 'Trang nói không phải làm gì nữa' );
opl_smoke_is( [ true, false ], [ false !== strpos( $html, '>Hoàn tác lần khôi phục</button>' ), false !== strpos( $html, 'Khôi phục như trước lần ghi này' ) ], 'Khôi phục xong thì nút đổi tên, không mời bấm khôi phục lần nữa' );
opl_smoke_is( false, $state( 900 )['ok'], 'Khôi phục rồi thì lại là khác nhau' );
foreach ( [ 'drafts', 'content', '' ] as $view ) {
	opl_smoke_has( '>Đã khôi phục</span>', opl_smoke_page( $page, [ 's' => '900' ] + ( '' === $view ? [] : [ 'view' => $view ] ) ), 'Danh sách "' . $view . '" ghi rõ là đã khôi phục' );
}

/* Hoàn tác lần khôi phục, rồi khôi phục lại. */

opl_smoke_has( '<span class="opl-strip__side">Ảnh trên website</span><ol><li>', $html, 'Cho xem trước ảnh nào trở lại' );
opl_smoke_has( '<li class="opl-strip__none">5 ảnh</li>', $html, 'Ghi rõ bao nhiêu ảnh trở lại' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'restore' ] );
opl_smoke_has( 'Đang hoàn tác lần khôi phục ở nền', opl_smoke_notice(), 'Bấm nút thì nói đúng việc đang làm' );
$draft = opl_smoke_sync( $plugin, 900 );
$html  = opl_smoke_page( $page, $link );
opl_smoke_is( [ DraftRepository::DONE, [ $file_b, $file_a, $file_d, $wide, $tiny ], [ 'b', 'a', 'd', $image ] ], [ $draft['state'], opl_smoke_gallery( $garnet ), opl_smoke_shows( $fake, 900 ) ], 'Hoàn tác thì hai bên lại như sau lần đồng bộ ' . $draft['error'] );
opl_smoke_has( 'Đã hoàn tác lần khôi phục: ', $html, 'Trang nói đã hoàn tác' );
opl_smoke_has( '>Khôi phục như trước lần ghi này</button>', $html, 'Nút lại là khôi phục' );
opl_smoke_is( true, $state( 900 )['ok'], 'Bản đã duyệt trở lại thì vẫn tính là đã thống nhất' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'restore' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ DraftRepository::DONE, [ $file_a, $file_b, $wide, $tiny ], [ 'b', 'a', 'd' ], $old_text ], [ $draft['state'], opl_smoke_gallery( $garnet ), opl_smoke_shows( $fake, 900 ), $fake->items[900]['base']['description'] ], 'Khôi phục lại vẫn đúng bản gốc ' . $draft['error'] );

/* Có người sửa trên Shopee sau khi soạn: không ghi đè. */

opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'again' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ DraftRepository::DRAFT, true ], [ $draft['state'], count( $draft['data']['history'] ) >= 2 ], 'So lại từ đầu vẫn nhớ các lần ghi trước' );
$fake->items[900]['base']['description'] = 'Chủ shop vừa sửa bài này trong Kênh Người Bán, đừng ghi đè lên.';
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'create' ] ) );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_has( 'Mô tả trên Shopee: đã bị sửa sau khi soạn, nên không ghi đè', $draft['error'], 'Bài vừa bị sửa thì không ghi đè' );
opl_smoke_has( 'Chủ shop vừa sửa', $fake->items[900]['base']['description'], 'Bài vừa sửa còn nguyên' );
opl_smoke_is( [ 'a', 'b', 'img' . $fake->uploads, 'd' ], opl_smoke_shows( $fake, 900 ), 'Phần không bị sửa vẫn được ghi' );

/* Hai bên đã đúng: không ghi gì. */

opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'again' ] );
$draft        = opl_smoke_sync( $plugin, 900 );
$fake->writes = [];
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'agree' ] ) );
opl_smoke_is( [ DraftRepository::DONE, [], true ], [ $drafts->get( 1, (int) $draft['id'] )['state'], $fake->writes, $state( 900 )['ok'] ], 'Bấm "Hai bên đã đúng" thì không ghi gì và hết bị nhắc' );
opl_smoke_has( 'Mô tả đã duyệt', opl_smoke_page( $page, $list + [ 's' => '900' ] ), 'Hai bài khác chữ đã duyệt thì không gọi là giống nhau' );
$fake->items[900]['base']['description'] .= ' Thêm một câu.';
( new ProductSync( $plugin->context() ) )->process( [ 900 ] );
opl_smoke_is( ContentSync::DIFFER, $state( 900 )['text'], 'Một bên sửa bài thì nhắc lại' );

/* Video Shopee → website (WoodMart), rồi bỏ ảnh đang gắn video. */

add_filter( 'template', static function () { return 'woodmart'; } );
$mp4                                    = "\0\0\0\x18ftypmp42\0\0\0\0mp42isom" . str_repeat( 'x', 5000 );
$fake->files['clip1.mp4']               = $mp4;
$fake->items[900]['base']['video_info'] = [ [ 'video_url' => 'https://cvf.shopee.vn/file/clip1.mp4', 'thumbnail_url' => '', 'duration' => 15 ] ];
( new ProductSync( $plugin->context() ) )->process( [ 900 ] );
opl_smoke_is( 'shopee', $state( 900 )['video'], 'Thấy video chỉ có trên Shopee' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'again' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'create', 'to_shopee' => null, 'to_woo' => null, 'use_text_shopee' => null ] ) );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ DraftRepository::DONE, '', [] ], [ $draft['state'], $draft['error'], $draft['issues'] ], 'Đưa video vào website xong' );
$gallery = opl_smoke_gallery( $garnet );
$last    = (int) end( $gallery );
$clip    = ShopeeMedia::files( [ 'clip1' ] )['clip1'][0] ?? 0;
opl_smoke_is( [ [ $last => (string) $clip ], 'video/mp4' ], [ array_map( static function ( $row ) { return $row['upload_video_id']; }, (array) get_post_meta( $garnet, ShopeeVideo::WOODMART_META, true ) ), get_post_mime_type( $clip ) ], 'Video hiện ở ảnh cuối của bộ ảnh' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'again' ] );
$draft = opl_smoke_sync( $plugin, 900 );
$keep  = array_keys( array_filter( $draft['data']['pictures'], static function ( $p ) use ( $last ) { return $p['id'] !== $last; } ) );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'create', 'on' => array_map( 'strval', $keep ), 'to_woo' => '1', 'to_shopee' => null, 'use_text_shopee' => null, 'video_to_shopee' => null ] ) );
$draft   = opl_smoke_sync( $plugin, 900 );
$gallery = opl_smoke_gallery( $garnet );
opl_smoke_is( [ DraftRepository::DONE, false, [ (int) end( $gallery ) ] ], [ $draft['state'], in_array( $last, $gallery, true ), array_keys( (array) get_post_meta( $garnet, ShopeeVideo::WOODMART_META, true ) ) ], 'Bỏ ảnh đang gắn video thì video chuyển sang ảnh khác, không mất ' . $draft['error'] );

/* Video website → Shopee, gửi từng phần và chờ Shopee chuyển đổi. */

$upload = wp_upload_bits( 'amethyst.mp4', null, $mp4 . str_repeat( 'y', 5000000 ) );
$video  = wp_insert_attachment( [ 'post_title' => 'amethyst', 'post_mime_type' => 'video/mp4' ], $upload['file'], $model );
wp_update_attachment_metadata( $video, [ 'length' => 20, 'width' => 720, 'height' => 720, 'filesize' => filesize( $upload['file'] ) ] );
opl_smoke_is( 'woo', $state( 1000 )['video'], 'Thấy video chỉ có trên website' );
opl_smoke_post( 'catalog_queue', [ 'one' => 'sync:item:1000' ] );
$draft = opl_smoke_sync( $plugin, 1000 );
opl_smoke_is( [ $video, true ], [ $draft['data']['video']['id'], $draft['data']['video']['to_shopee'] ], 'Đề xuất gửi video của sản phẩm' );
opl_smoke_has( 'amethyst.mp4 (20 giây, 4.8 MB, 720×720)', opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] ), 'Trang nói rõ thông số video' );
$fake->writes = [];
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'create' ] ) );
$draft = opl_smoke_sync( $plugin, 1000 );
opl_smoke_is( [ DraftRepository::DONE, '' ], [ $draft['state'], $draft['error'] ], 'Gửi video lên Shopee xong' );
opl_smoke_is( [ ShopeeVideo::PART, (int) filesize( $upload['file'] ) - ShopeeVideo::PART ], $fake->parts, 'Video đi từng phần 4 MB' );
opl_smoke_is( [ 1, [ 'item_id', 'video_upload_id' ] ], [ count( $fake->writes['/api/v2/product/update_item'] ), array_keys( $fake->writes['/api/v2/product/update_item'][0] ) ], 'Chỉ gắn video, không đụng phần khác' );
opl_smoke_is( [ ContentSync::SAME, true ], [ $state( 1000 )['video'], $state( 1000 )['ok'] ], 'Hai bên đều có video' );

/* Một bài Shopee bán nhiều sản phẩm website, và sản phẩm chưa có ảnh nào. */

opl_smoke_post( 'catalog_queue', [ 'op' => 'sync', 'rows' => [ 'item:920', 'item:910' ] ] );
$draft = opl_smoke_sync( $plugin, 920 );
$html  = opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] );
opl_smoke_is( DraftRepository::DRAFT, $draft['state'], 'So được bài bán nhiều sản phẩm ' . $draft['error'] );
opl_smoke_has( 'và 1 sản phẩm website khác</summary>', $html, 'Bài bán nhiều sản phẩm thì liệt kê đủ từng ID' );
opl_smoke_has( 'Bài Shopee này bán 2 sản phẩm của website', $html, 'Nói rõ bài bán nhiều sản phẩm' );
opl_smoke_has( '<select name="main">', $html, 'Chọn được sản phẩm website để so' );
opl_smoke_has( 'Cả hai bên đều chưa có ảnh', $html, 'Sản phẩm chưa có ảnh vẫn mở được trang' );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, [ 'go' => 'create', 'to_shopee' => '1' ] ) );
opl_smoke_is( DraftRepository::DRAFT, $drafts->get( 1, (int) $draft['id'] )['state'], 'Không có ảnh thì không ghi được ảnh' );
opl_smoke_page( $page, $list );
opl_smoke_page( $page, [ 'view' => 'drafts' ] );

/* Ảnh website đã đóng khung trước khi đăng Shopee: là một ảnh, nhưng lấy bản nào thì phải chọn. */

$fake->files['khung1']           = opl_smoke_frame( $fake->files['a'] );
$fake->files['khung2']           = opl_smoke_frame( $fake->files['b'] );
$fake->items[900]['base']['image'] = Opl_Smoke_Catalog::images( [ 'khung1', 'khung2' ] );
$ours                            = opl_smoke_gallery( $garnet );
( new ProductSync( $plugin->context() ) )->process( [ 900 ] );
do_action( Scheduler::H_CATALOG );
opl_smoke_is( [ 2, 0 ], [ $state( 900 )['framed'], $state( 900 )['only_shopee'] ], 'Nhận ra ảnh website trong khung của shop' );
$html = opl_smoke_page( $page, $list + [ 's' => '900' ] );
opl_smoke_has( '2 ảnh trùng nhưng khác khung', $html, 'Bảng nói rõ ảnh trùng nhưng khác khung' );
opl_smoke_has( '<li class="opl-strip__frame"', $html, 'Ảnh khác khung có viền riêng' );
$draft = $drafts->find( 1, DraftRepository::SYNC, 900 );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'again' ] );
$draft = opl_smoke_sync( $plugin, 900 );
$quiet = [ 'use_text_shopee' => null, 'use_text_woo' => null, 'video_to_shopee' => null, 'video_to_woo' => null ];
opl_smoke_is( [ DraftRepository::DRAFT, false, false, count( $ours ) ], [ $draft['state'], $draft['data']['to_shopee'], $draft['data']['to_woo'], count( $draft['data']['pictures'] ) ], 'Khác khung thì không tự chọn ghi bên nào, không ảnh nào hiện hai lần ' . $draft['error'] );
opl_smoke_has( '2 ảnh giống nhau nhưng một bên đóng khung', opl_smoke_page( $page, $link ), 'Trang so sánh giải thích ảnh khác khung' );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, $quiet + [ 'go' => 'lead_shopee' ] ) );
$draft = $drafts->get( 1, (int) $draft['id'] );
$html  = opl_smoke_page( $page, $link );
opl_smoke_has( 'dùng bản Shopee', $html, 'Ô ảnh ghi rõ dùng bản nào' );
opl_smoke_has( 'Google Mua sắm không nhận ảnh như vậy', $html, 'Nhắc chuẩn ảnh của Google khi đưa ảnh có khung vào website' );
opl_smoke_has( 'Website sẽ thay 2 ảnh bằng bản của Shopee', $html, 'Báo trước ảnh nào bị thay' );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, $quiet + [ 'go' => 'lead_woo' ] ) );
$draft = $drafts->get( 1, (int) $draft['id'] );
opl_smoke_post( 'catalog_sync', opl_smoke_form( $draft, $quiet + [ 'go' => 'create' ] ) );
$draft = opl_smoke_sync( $plugin, 900 );
$shown = opl_smoke_shows( $fake, 900 );
opl_smoke_is( [ DraftRepository::DONE, false, $ours ], [ $draft['state'], (bool) array_intersect( $shown, [ 'khung1', 'khung2' ] ), opl_smoke_gallery( $garnet ) ], 'Dùng bộ ảnh website thì Shopee nhận bản của website, website giữ nguyên ' . $draft['error'] );
opl_smoke_is( [ ContentSync::SAME, 0 ], [ $state( 900 )['images'], $state( 900 )['framed'] ], 'Ghi xong thì hai bên giống nhau' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'restore' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ 'khung1', 'khung2' ], opl_smoke_shows( $fake, 900 ), 'Khôi phục thì Shopee về lại ảnh có khung' );

/* Chọn sẵn bộ ảnh chuẩn cho cả shop. */

opl_smoke_post( 'catalog_settings', [ 'catalog_pictures' => 'shopee', 'shopee_price' => 'sale' ] );
opl_smoke_has( '<option value="shopee" selected=\'selected\'>Bộ ảnh Shopee</option>', opl_smoke_page( $page, [ 'view' => 'standard' ] ), 'Lưu được bộ ảnh chuẩn' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'again' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ 'shopee', false, true ], [ $draft['data']['lead'], $draft['data']['to_shopee'], $draft['data']['to_woo'] ], 'Bộ ảnh chuẩn được chọn sẵn, vẫn chờ duyệt' );

/* Hai bên không chung ảnh nào: có thể SKU ghép nhầm hai món khác nhau. */

$framed = $fake->items[900]['base']['image'];
foreach ( [ 'mon1', 'mon2' ] as $id ) {
	$fake->files[ $id ] = opl_smoke_photo( $id, 1200 );
}
$fake->items[900]['base']['image'] = Opl_Smoke_Catalog::images( [ 'mon1', 'mon2' ] );
( new ProductSync( $plugin->context() ) )->process( [ 900 ] );
do_action( Scheduler::H_CATALOG );
opl_smoke_is( ContentSync::ODD, $state( 900 )['images'], 'Không chung ảnh nào thì nghi ghép nhầm' );
$html = opl_smoke_page( $page, $list + [ 'show' => 'odd' ] );
opl_smoke_has( 'hai bên không chung ảnh nào, xem lại SKU', $html, 'Bảng nhắc xem lại SKU' );
opl_smoke_has( '<a class="button button-primary" href="http://smoke.test/wp-admin/admin.php?page=opl-shopee-catalog&view=link&item=900&product=' . $garnet . '">Xem và sửa SKU</a>', html_entity_decode( $html ), 'Nghi ghép nhầm thì nút chính là sửa SKU' );
opl_smoke_has( 'có thể ghép nhầm SKU', opl_smoke_page( $page, [ 'view' => 'standard' ] ), 'Trang kiểm tra cấu hình báo SKU có thể ghép nhầm' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'again' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ false, false, false, false, false ], [ $draft['data']['to_shopee'], $draft['data']['to_woo'], $draft['data']['texts']['shopee']['on'], $draft['data']['texts']['woo']['on'], $draft['data']['video']['to_woo'] ], 'Nghi ghép nhầm thì không chọn sẵn gì, kể cả khi đã đặt bộ ảnh chuẩn' );
opl_smoke_has( 'có thể SKU đang ghép nhầm', opl_smoke_page( $page, $link ), 'Trang so sánh nói tên hai món đang ghép' );
$fake->items[900]['base']['image'] = $framed;
( new ProductSync( $plugin->context() ) )->process( [ 900 ] );
do_action( Scheduler::H_CATALOG );
opl_smoke_is( [ false, 2 ], [ ContentSync::ODD === $state( 900 )['images'], $state( 900 )['framed'] ], 'Sửa lại đúng món thì hết báo' );

/* Bài Shopee bán thêm loại đá website chưa ghép: không đổ hết vào một sản phẩm. */

$fake->items[900]['tiers'][0]['option_list'] = [ [ 'option' => 'Garnet' ], [ 'option' => 'Citrine' ] ];
$fake->items[900]['models'][2]['model_sku']  = '';
( new ProductSync( $plugin->context() ) )->process( [ 900 ] );
opl_smoke_is( [ ContentSync::WIDE, [ 'Citrine' ] ], [ $state( 900 )['images'], $state( 900 )['wide'] ], 'Nhận ra bài Shopee bán nhiều loại hơn' );
opl_smoke_has( 'Shopee bán cả Citrine', opl_smoke_page( $page, $list + [ 'show' => 'wide' ] ), 'Bảng nói rõ loại nào chưa ghép' );
opl_smoke_has( 'bán nhiều loại hơn sản phẩm website', opl_smoke_page( $page, [ 'view' => 'standard' ] ), 'Trang kiểm tra cấu hình báo bài bán nhiều loại' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'again' ] );
$draft = opl_smoke_sync( $plugin, 900 );
opl_smoke_is( [ false, false, false, false, false ], [ $draft['data']['to_shopee'], $draft['data']['to_woo'], $draft['data']['texts']['shopee']['on'], $draft['data']['texts']['woo']['on'], $draft['data']['video']['to_woo'] ], 'Bài bán nhiều loại thì không chọn sẵn gì, kể cả khi đã đặt bộ ảnh chuẩn' );
opl_smoke_has( 'Đừng đưa ảnh và bài của các loại đó vào sản phẩm này', opl_smoke_page( $page, $link ), 'Trang so sánh dặn ghép SKU trước' );
opl_smoke_post( 'catalog_settings', [ 'catalog_pictures' => 'la', 'shopee_price' => 'sale' ] );
opl_smoke_is( 'auto', $plugin->settings()->get( 'catalog_pictures' ), 'Giá trị lạ thì về tự chọn' );

/* Mọi ảnh từng gửi lên Shopee, kể cả khi tạo sản phẩm, đều đúng chuẩn. */

$wrong = array_filter(
	$fake->sent,
	static function ( array $image ): bool {
		return $image[0] !== $image[1] || $image[0] < Picture::MIN_SIDE || $image[0] > Picture::MAX_SIDE || $image[3] > Picture::MAX_BYTES || ! in_array( $image[2], [ 'image/jpeg', 'image/png' ], true );
	}
);
opl_smoke_is( [ true, [] ], [ count( $fake->sent ) >= 3, $wrong ], 'Mọi ảnh gửi lên Shopee đều vuông, 500–2000 px, dưới 2 MB, JPG hoặc PNG' );
opl_smoke_keep_pictures( $fake->files );
