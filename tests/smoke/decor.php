<?php
/**
 * Third part of catalog.php, which requires this file: decorated pictures. Many products change in one go after a look
 * at them, change to another style from the original photos again, go back to how they were; limits always hold.
 *
 * Uses $fake, $plugin and $page.
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\DecorStore;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\Originals;
use Opalina\ShopeeSync\Catalog\Decor\PhotoNeeds;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\Redrawn;
use Opalina\ShopeeSync\Catalog\Decor\SetJob;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\ProductSync;
use Opalina\ShopeeSync\Sync\Scheduler;

/** Run the background job until nothing waits any more. */
function opl_smoke_decorate( Plugin $plugin, int $item ): array {
	$drafts = new DraftRepository();
	wp_set_current_user( 0 );
	for ( $i = 0; $i < 25; $i++ ) {
		$wait = array_filter(
			$drafts->all( 1 ),
			static function ( array $draft ): bool {
				return DraftRepository::DECOR === $draft['direction'] && DraftRepository::WAIT === $draft['state'];
			}
		);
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
	return $drafts->find( 1, DraftRepository::DECOR, $item );
}

/** A product of the website with these photos, and the listing that sells it with those pictures. */
function opl_smoke_pair( Opl_Smoke_Catalog $fake, int $item, string $name, string $text, array $photos, array $shown ): int {
	$files = array_map(
		static function ( string $photo ): int {
			return opl_smoke_picture( $photo, 1100, 1100 );
		},
		$photos
	);
	$woo = new WC_Product_Simple();
	$woo->set_props( [ 'name' => $name, 'sku' => 'DECO-' . $item, 'regular_price' => '500000', 'description' => $text, 'image_id' => array_shift( $files ), 'gallery_image_ids' => $files ] );
	$id = $woo->save();
	foreach ( $shown as $photo ) {
		$fake->files[ 's-' . $photo ] = opl_smoke_photo( $photo, 700 );
	}
	$fake->items[ $item ] = [
		'base'   => [
			'item_id'       => $item,
			'item_name'     => $name,
			'item_sku'      => 'DECO-' . $item,
			'item_status'   => 'NORMAL',
			'has_model'     => false,
			'category_id'   => 101,
			'description'   => $text,
			'image'         => Opl_Smoke_Catalog::images( array_map( static function ( $photo ) { return 's-' . $photo; }, $shown ) ),
			'stock_info_v2' => Opl_Smoke_Catalog::stock( 5 ),
		],
		'tiers'  => [],
		'models' => [],
	];
	return $id;
}

/** Style and kind of what a listing shows: "vong cover", or the id of a picture without a frame. */
function opl_smoke_styles( Opl_Smoke_Catalog $fake, int $item ): array {
	$shown = opl_smoke_shows( $fake, $item );
	$made  = DecorStore::made( $shown, [] )[0];
	return array_map(
		static function ( string $image ) use ( $made ): string {
			return isset( $made[ $image ] ) ? $made[ $image ]['style'] . ' ' . $made[ $image ]['kind'] : 'ảnh gốc';
		},
		$shown
	);
}

function opl_smoke_sorted( array $list ): array {
	sort( $list );
	return $list;
}

/** The JPG a button answers with. */
function opl_smoke_jpg( string $action, array $get, array $post ): array {
	$size = getimagesizefromstring( opl_smoke_file( $action, $get, $post ) );
	return $size ? [ $size[0], $size[1], $size['mime'] ] : [];
}

/** The file a button sends. */
function opl_smoke_file( string $action, array $get, array $post ): string {
	$bytes = '';
	$take  = static function ( string $file ) use ( &$bytes ) {
		$bytes = $file;
		throw new Opl_Smoke_Redirect( 'tệp ảnh' );
	};
	add_action( 'opl_shopee_file', $take );
	$_GET = $get;
	opl_smoke_post( $action, $post );
	$_GET = [];
	remove_action( 'opl_shopee_file', $take );
	return $bytes;
}

$five = [ 'nhan1.png', 'nhan2.png', 'nhan3.png', 'nhan4.png', 'nhan5.png' ];
$ten  = array_map( static function ( $i ) { return 'day' . $i . '.png'; }, range( 1, 10 ) );
$gem  = opl_smoke_pair( $fake, 2001, 'Nhẫn Moissanite 5 Li – Bạc S925', 'Nhẫn bạc S925 đính Moissanite trắng.', $five, [ 'nhan1.png', 'nhan2.png', 'nhan3.png', 'rieng.png' ] );
$sea  = opl_smoke_pair( $fake, 2002, 'Dây Chuyền Ngọc Trai Biển 8 Li', 'Ngọc trai nước mặn, dây bạc S925.', $ten, [ 'day1.png', 'day2.png' ] );
$gift = opl_smoke_pair( $fake, 2003, 'Hộp quà nhung', 'Hộp nhung đựng quà.', [ 'hop1.png' ], [ 'hop1.png' ] );
( new ProductSync( $plugin->context() ) )->process( [ 2001, 2002, 2003 ] );
do_action( Scheduler::H_CATALOG );
$first = opl_smoke_shows( $fake, 2001 );
$ours  = opl_smoke_gallery( $gem );
$mine  = [ 'view' => 'decor', 's' => 'deco-' ];
$pick  = [ 'style' => 'vong', 'trio' => '1', 'frames' => '1', 'to' => 'shopee', 'show' => '', 's' => 'deco-' ];

/* Xem trước: chưa ghi gì. */

$fake->writes = [];
$html         = opl_smoke_page( $page, $mine + $pick );
foreach ( [ 'Vòng Ngọc', 'Lụa Ngà', 'Đêm Ngọc', 'Xuân Son', 'Ảnh gốc, không khung' ] as $name ) {
	opl_smoke_has( '<strong>' . $name . '</strong>', $html, 'Có mẫu ' . $name );
}
opl_smoke_has( '>Đổi cả 3 sản phẩm sang Vòng Ngọc</button>', $html, 'Nút đổi hàng loạt ghi đúng số sản phẩm' );
opl_smoke_has( 'Shopee sau khi đổi', $html, 'Bảng có ảnh sau khi đổi' );
opl_smoke_has( '2 ảnh không đủ chỗ', $html, 'Nói rõ mấy ảnh vượt mức 9' );
opl_smoke_has( 'Không viết cam kết', $html, 'Món không rõ chất liệu thì không viết cam kết' );
opl_smoke_has( '"name":"Nhẫn Moissanite 5 Li"', html_entity_decode( str_replace( '\u1eab', 'ẫ', $html ) ), 'Tên ngắn trên ảnh' );
opl_smoke_is( [], $fake->writes, 'Xem trước không ghi gì lên Shopee' );

/* Bấm một lần, đổi cả ba. */

opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'all' ] );
opl_smoke_has( 'cho 3 sản phẩm ở nền', opl_smoke_notice(), 'Một nút đổi cả ba sản phẩm' );
opl_smoke_has( 'Đang đổi ảnh ở nền, còn 3 sản phẩm', opl_smoke_page( $page, $mine ), 'Trang báo đang chạy' );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2001' ] ] );
opl_smoke_has( 'đang được đổi ở nền', opl_smoke_notice(), 'Bấm lần hai khi đang chạy thì không xếp hai lần' );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ DraftRepository::DONE, '' ], [ $draft['state'], $draft['error'] ], 'Đổi ảnh xong' );
opl_smoke_is( [ 'vong cover', 'vong trio', 'vong photo', 'vong photo', 'vong photo', 'ảnh gốc', 'ảnh gốc' ], opl_smoke_styles( $fake, 2001 ), 'Đúng thứ tự: đại diện, ghép ba góc, khung mỏng, ảnh thật, rồi ảnh chỉ có trên Shopee' );
opl_smoke_is( 's-rieng.png', opl_smoke_shows( $fake, 2001 )[6], 'Ảnh chỉ có trên Shopee được giữ' );
opl_smoke_is( [ 9, 'ảnh gốc' ], [ count( opl_smoke_shows( $fake, 2002 ) ), opl_smoke_styles( $fake, 2002 )[8] ], 'Mười ảnh thì chỉ gửi đúng 9, tấm cuối là ảnh thật' );
opl_smoke_is( [ 'vong cover', 'ảnh gốc' ], opl_smoke_styles( $fake, 2003 ), 'Một ảnh thì vừa có khung vừa để nguyên' );
opl_smoke_is( [ '/api/v2/media_space/upload_image', '/api/v2/product/update_item' ], array_values( array_unique( array_keys( $fake->writes ) ) ), 'Chỉ gửi ảnh và đổi bộ ảnh' );
$fields = array_unique( array_merge( ...array_map( 'array_keys', $fake->writes['/api/v2/product/update_item'] ) ) );
opl_smoke_is( [ 'item_id', 'image' ], array_values( $fields ), 'Không đụng tên, giá, tồn, mô tả' );
opl_smoke_is( $ours, opl_smoke_gallery( $gem ), 'Website giữ nguyên' );
$both = ( new ContentCompare( 1 ) )->states()[2001]['state'];
opl_smoke_is( [ ContentSync::SAME, 0 ], [ $both['images'], $both['only_woo'] ], 'Tab Ảnh và bài đăng vẫn hiểu là cùng một bộ ảnh' );
$html = opl_smoke_page( $page, $mine + $pick );
opl_smoke_has( '>Đổi cả 0 sản phẩm sang Vòng Ngọc</button>', $html, 'Đổi xong thì không còn gì để đổi' );
opl_smoke_is( 3, substr_count( $html, 'Đã đúng mẫu này' ), 'Bảng ghi đã đúng mẫu' );
opl_smoke_has( '3 sản phẩm đang dùng', $html, 'Thẻ mẫu ghi số sản phẩm đang dùng' );

/* Đổi sang mẫu khác: làm lại từ ảnh gốc, không chồng khung lên khung. */

$sent = $fake->uploads;
$pick = [ 'style' => 'dem' ] + $pick;
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'all' ] );
opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ 'dem cover', 'dem trio', 'dem photo', 'dem photo', 'dem photo', 'ảnh gốc', 'ảnh gốc' ], opl_smoke_styles( $fake, 2001 ), 'Đổi sang mẫu khác' );
$made = array_values( DecorStore::made( opl_smoke_shows( $fake, 2001 ), [] )[0] );
opl_smoke_is( [ [ $ours[0] ], array_slice( $ours, 0, 3 ), [ $ours[1] ] ], array_slice( array_column( $made, 'sources' ), 0, 3 ), 'Khung mới ghép từ ảnh gốc' );
opl_smoke_is( [ 'dem photo', 'ảnh gốc' ], opl_smoke_styles( $fake, 2003 ), 'Món không rõ chất liệu thì dùng khung mỏng, không có chỗ trống cho lời cam kết' );
opl_smoke_is( true, $fake->uploads - $sent <= 5 + 8 + 1, 'Ảnh thật đang có trên Shopee thì dùng lại, không gửi lại' );

/* Shopee khóa ảnh vì đang khuyến mãi, rồi đổi lại được. */

$fake->refuse = [ 'image' => 'product.error_item_in_promotion_lock' ];
$pick         = [ 'style' => 'xuan' ] + $pick;
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2001', '920' ] ] );
opl_smoke_has( 'Bỏ qua 1: ', opl_smoke_notice(), 'Sản phẩm chưa đổi được thì nói lý do' );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ DraftRepository::ERROR, 'dem cover' ], [ $draft['state'], opl_smoke_styles( $fake, 2001 )[0] ], 'Shopee từ chối thì ảnh cũ còn nguyên' );
opl_smoke_has( 'đang chạy khuyến mãi', opl_smoke_page( $page, $mine + $pick ), 'Bảng nói rõ vì sao chưa đổi được' );
$fake->refuse = [];
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2001' ] ] );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ DraftRepository::DONE, 'xuan cover' ], [ $draft['state'], opl_smoke_styles( $fake, 2001 )[0] ], 'Hết khóa thì đổi được ' . $draft['error'] );

/* Khôi phục một lần, và về ảnh trước khi trang trí. */

$link = [ 'view' => 'draft', 'id' => $draft['id'] ];
opl_smoke_has( 'Khôi phục như trước lần ghi này', opl_smoke_page( $page, $link ), 'Lần đổi ảnh có nút khôi phục' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'restore' ] );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ DraftRepository::DONE, 'dem cover' ], [ $draft['state'], opl_smoke_styles( $fake, 2001 )[0] ], 'Khôi phục về mẫu liền trước ' . $draft['error'] );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'before', 'rows' => [ '2001', '2003' ] ] );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ DraftRepository::DONE, $first ], [ $draft['state'], opl_smoke_shows( $fake, 2001 ) ], 'Về đúng bộ ảnh trước khi trang trí lần đầu ' . $draft['error'] );
opl_smoke_is( [ 's-hop1.png' ], opl_smoke_shows( $fake, 2003 ), 'Nhiều sản phẩm cùng về được' );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'before', 'rows' => [ '2001' ] ] );
opl_smoke_has( 'chưa từng trang trí hoặc đang như trước khi trang trí', opl_smoke_notice(), 'Đã về rồi thì không làm lại' );

/* Chỉnh riêng một sản phẩm. */

$item = [ 'view' => 'decor', 'item' => '2001' ] + $pick;
$html = opl_smoke_page( $page, $item );
opl_smoke_has( 'Shopee sau khi đổi: 7 ảnh', $html, 'Trang một sản phẩm cho xem đủ ảnh' );
opl_smoke_has( 'Tự chọn theo tên (Moissanite: Bạc S925 cao cấp, Moissanite kiểm định GRA, Bảo hành 12 tháng)', $html, 'Moissanite mặc định có kiểm định GRA' );
$form = [
	'item'  => '2001',
	'on'    => [ (string) $ours[0], (string) $ours[2], (string) $ours[3] ],
	'pos'   => [ $ours[0] => '2', $ours[2] => '1', $ours[3] => '3' ],
	'focus' => [ $ours[2] => [ '30', '70', '1.5' ] ],
	'line'  => 'chung',
	'name'  => 'Nhẫn Sao Mai',
] + $pick;
opl_smoke_post( 'decor_item', $form + [ 'go' => 'save' ] );
opl_smoke_is( $first, opl_smoke_shows( $fake, 2001 ), 'Lưu thì chưa ghi lên Shopee' );
$html = html_entity_decode( opl_smoke_page( $page, $item ) );
opl_smoke_has( ',30,70,1.5]', $html, 'Bản xem trước dùng chỗ canh vừa lưu' );
opl_smoke_has( 'value="Nhẫn Sao Mai"', $html, 'Nhớ tên ngắn' );
opl_smoke_is( [ 2000, 2000, 'image/jpeg' ], opl_smoke_jpg( 'decor_picture', [ 'item' => '2001', 'side' => 'shopee', 'at' => '0' ] + $pick, [] ), 'Mở được ảnh thật trước khi gửi' );
opl_smoke_post( 'decor_item', [ 'to' => 'both' ] + $form + [ 'go' => 'apply' ] );
$draft = opl_smoke_decorate( $plugin, 2001 );
$made  = array_values( DecorStore::made( opl_smoke_shows( $fake, 2001 ), [] )[0] );
opl_smoke_is( [ DraftRepository::DONE, [ $ours[2] ], [ $ours[2], $ours[0], $ours[3] ] ], [ $draft['state'], $made[0]['sources'], $made[1]['sources'] ], 'Dùng đúng ảnh và thứ tự đã chọn ' . $draft['error'] );

/* Website cũng đổi, ảnh gốc không mất, đổi mẫu tiếp vẫn từ ảnh gốc. */

$shown = opl_smoke_gallery( $gem );
$made  = DecorStore::made( [], $shown )[1];
opl_smoke_is( [ 'cover', 'trio' ], array_slice( array_column( $made, 'kind' ), 0, 2 ), 'Website dùng ảnh có khung' );
opl_smoke_is( [], array_filter( $ours, static function ( $id ) { return ! wp_attachment_is_image( $id ); } ), 'Ảnh gốc vẫn ở trong Thư viện' );
opl_smoke_is( ContentSync::SAME, ( new ContentCompare( 1 ) )->states()[2001]['state']['images'], 'Hai bên vẫn tính là cùng ảnh' );
opl_smoke_has( 'Google Mua sắm không nhận ảnh có khung', opl_smoke_page( $page, [ 'to' => 'both' ] + $mine + $pick ), 'Nhắc Google Mua sắm khi ghi vào website' );
opl_smoke_post( 'decor_apply', [ 'style' => 'lua', 'to' => 'both' ] + $pick + [ 'go' => 'rows', 'rows' => [ '2001' ] ] );
opl_smoke_decorate( $plugin, 2001 );
$made = DecorStore::made( [], opl_smoke_gallery( $gem ) )[1];
opl_smoke_is( [ 'lua', [ $ours[2] ] ], [ array_values( $made )[0]['style'], array_values( $made )[0]['sources'] ], 'Đổi mẫu trên website cũng từ ảnh gốc' );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'before', 'rows' => [ '2001' ] ] );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ $first, $ours ], [ opl_smoke_shows( $fake, 2001 ), opl_smoke_gallery( $gem ) ], 'Cả hai bên về bộ ảnh ban đầu ' . $draft['error'] );

/* Mức tối đa hạ xuống: không bao giờ gửi quá. */

$plugin->settings()->update( [ 'shop_kind' => 'normal', 'normal_images' => 4 ] );
opl_smoke_has( 'Tối đa 4 ảnh mỗi sản phẩm Shopee', opl_smoke_page( $page, $mine ), 'Trang dùng mức của shop thường' );
opl_smoke_post( 'decor_apply', [ 'style' => 'vong' ] + $pick + [ 'go' => 'rows', 'rows' => [ '2002' ] ] );
$plugin->settings()->update( [ 'normal_images' => 3 ] );
$draft = opl_smoke_decorate( $plugin, 2002 );
opl_smoke_is( [ DraftRepository::DONE, [ 'vong cover', 'vong trio', 'ảnh gốc' ] ], [ $draft['state'], opl_smoke_styles( $fake, 2002 ) ], 'Hạ mức sau khi bấm thì vẫn không gửi quá, còn đủ ảnh thật ' . $draft['error'] );
opl_smoke_post( 'catalog_queue', [ 'op' => 'sync', 'rows' => [ 'item:2002' ] ] );
$sync = opl_smoke_sync( $plugin, 2002 );
opl_smoke_is( [ DraftRepository::DRAFT, true ], [ $sync['state'], (bool) strpos( opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $sync['id'] ] ), 'Ảnh trang trí' ) ], 'So hai bên vẫn mở được, ảnh trang trí được gọi đúng tên ' . $sync['error'] );
$plugin->settings()->update( [ 'shop_kind' => 'mall', 'normal_images' => 9 ] );

/* Kho mẫu: lời cam kết, khung riêng. */

$html = opl_smoke_page( $page, [ 'view' => 'decor', 'part' => 'library' ] );
opl_smoke_has( 'Lời cam kết trên ảnh', $html, 'Kho mẫu có chỗ sửa lời cam kết' );
opl_smoke_post( 'decor_lines', [ 'lines' => [ 'da' => [ 1 => [ 'cert', 'Kiểm định', 'khi yêu cầu' ] ] ] ] );
opl_smoke_is( [ [ 'cert', 'Kiểm định', 'khi yêu cầu' ], [ 'cert', 'Moissanite', 'kiểm định GRA' ] ], [ ( new DecorConfig() )->lines()['da'][1], ( new DecorConfig() )->lines()['moi'][1] ], 'Lưu được lời cam kết từng dòng hàng' );
delete_option( DecorConfig::OPTION );
( new DecorConfig() )->save_strict( false ); // Các bài thử này dùng cả những mẫu chưa theo chuẩn, xem standard.php.
opl_smoke_post( 'decor_frame', [ 'go' => 'add', 'name' => 'Thiếu tệp' ] );
opl_smoke_has( 'Cần tên khung và một tệp PNG', opl_smoke_notice(), 'Thiếu tệp thì nói rõ' );
$border = imagecreatetruecolor( 1200, 1200 );
imagesavealpha( $border, true );
imagealphablending( $border, false );
imagefill( $border, 0, 0, imagecolorallocate( $border, 120, 20, 40 ) );
imagefilledrectangle( $border, 100, 100, 1099, 999, imagecolorallocatealpha( $border, 0, 0, 0, 127 ) );
ob_start();
imagepng( $border );
$bytes  = (string) ob_get_clean();
$upload = wp_upload_bits( 'khung-rieng.png', null, $bytes );
$frame  = wp_insert_attachment( [ 'post_title' => 'khung', 'post_mime_type' => 'image/png' ], $upload['file'] );
wp_update_attachment_metadata( $frame, [ 'width' => 1200, 'height' => 1200, 'file' => _wp_relative_upload_path( $upload['file'] ) ] );
$own = ( new DecorConfig() )->add_own( 'Sinh nhật shop', 'Tháng 6', $frame, Composer::window( $bytes ) );
opl_smoke_has( 'Sinh nhật shop', opl_smoke_page( $page, [ 'view' => 'decor', 'part' => 'library' ] ), 'Khung riêng có trong kho' );
opl_smoke_post( 'decor_apply', [ 'style' => $own ] + $pick + [ 'go' => 'rows', 'rows' => [ '2003' ] ] );
$draft = opl_smoke_decorate( $plugin, 2003 );
opl_smoke_is( [ DraftRepository::DONE, [ $own . ' cover', 'ảnh gốc' ] ], [ $draft['state'], opl_smoke_styles( $fake, 2003 ) ], 'Khung riêng dùng được cho sản phẩm ' . $draft['error'] );
opl_smoke_post( 'decor_frame', [ 'go' => 'delete', 'frame' => $own ] );
opl_smoke_is( [ [], true ], [ ( new DecorConfig() )->own(), wp_attachment_is_image( $frame ) ], 'Bỏ khung khỏi kho, tệp vẫn còn' );
opl_smoke_page( $page, $mine );

/* Ảnh gốc lớn: WordPress thu nhỏ và nén lại, plugin vẫn lấy tệp đã tải lên. */

$large = opl_smoke_picture( 'anh-lon.jpeg', 2600, 3000 );
add_filter( 'intermediate_image_sizes_advanced', '__return_empty_array' );
wp_update_attachment_metadata( $large, wp_generate_attachment_metadata( $large, get_attached_file( $large ) ) );
remove_filter( 'intermediate_image_sizes_advanced', '__return_empty_array' );
opl_smoke_is( [ 'anh-lon-scaled.jpeg', 'anh-lon.jpeg' ], [ basename( get_attached_file( $large ) ), basename( Picture::source( $large ) ) ], 'Dùng ảnh gốc, không dùng bản thu nhỏ' );
[ $bytes, $mime ] = Picture::for_shopee( $large );
opl_smoke_is( [ 2000, 2000, 'image/jpeg', true ], [ getimagesizefromstring( $bytes )[0], getimagesizefromstring( $bytes )[1], $mime, strlen( $bytes ) <= Picture::MAX_BYTES ], 'Ảnh không khung gửi lên cũng lấy từ ảnh gốc' );
wp_delete_attachment( $large, true );

/* Kho ảnh R2: nối, cất bộ ảnh ghép sẵn, lấy ra dùng, kho hỏng thì vẫn đổi được ảnh. */

/** Run the job that fills the bucket until everything is there. */
function opl_smoke_fill(): void {
	for ( $i = 0; $i < 20 && SetJob::waits(); $i++ ) {
		as_unschedule_all_actions( Scheduler::H_SETS );
		do_action( Scheduler::H_SETS );
	}
	opl_smoke_is( false, SetJob::waits(), 'Cất xong bộ ảnh' );
}

$there  = [ 'view' => 'decor', 'part' => 'sets' ];
$secret = str_repeat( 'b1', 32 );
$bucket = 'https://' . str_repeat( 'c', 32 ) . '.r2.cloudflarestorage.com/kho-thu';
$setup  = new Opalina\ShopeeSync\Admin\Pages\SettingsPage( $plugin );
$tab    = [ 'tab' => 'r2' ];
$kho    = R2Stores::id( $bucket );
opl_smoke_has( 'tab=r2', opl_smoke_page( $page, $there ), 'Chưa nối thì chỉ sang trang Cài đặt' );
opl_smoke_has( 'Object Read &amp; Write', opl_smoke_page( $setup, $tab ), 'Chưa nối thì chỉ cách lấy khóa' );
foreach ( [ '' => 'Partner Key', 'sync' => 'Giới hạn đăng bài', 'bot' => 'X-Opl-Token', 'system' => 'Bản đang chạy' ] as $one => $text ) {
	opl_smoke_has( $text, opl_smoke_page( $setup, [ 'tab' => (string) $one ] ), 'Trang Cài đặt có tab ' . $one );
}
opl_smoke_post( 'decor_sets', [ 'go' => 'start', 'styles' => [ 'vong' ] ] );
opl_smoke_has( 'Chưa nối với Cloudflare R2', opl_smoke_notice(), 'Chưa nối thì không chạy' );
opl_smoke_post( 'store_save', [ 'url' => 'https://opalina.vn/kho', 'key_id' => str_repeat( 'A', 32 ), 'secret' => $secret ] );
opl_smoke_has( 'địa chỉ kho không đúng', opl_smoke_notice(), 'Chỉ nhận địa chỉ của Cloudflare R2' );
opl_smoke_post( 'store_save', [ 'url' => $bucket . 'x', 'key_id' => str_repeat( 'A', 32 ), 'secret' => $secret ] );
opl_smoke_has( 'không có kho nào tên này', opl_smoke_notice(), 'Sai tên kho thì nói rõ' );
opl_smoke_has( 'chưa nối được kho', opl_smoke_page( $setup, $tab ), 'Chưa nối được thì chưa dùng' );
opl_smoke_post( 'store_save', [ 'store' => R2Stores::id( $bucket . 'x' ), 'url' => $bucket . '/', 'key_id' => '', 'secret' => '' ] );
opl_smoke_has( 'ghi và đọc đều được', opl_smoke_notice(), 'Sửa tên kho, giữ khóa đã lưu' );
opl_smoke_is( false, strpos( wp_json_encode( get_option( R2Stores::OPTION ) ), 'b1b1' ), 'Khóa được mã hóa khi lưu' );
$fake->bucket = [];
opl_smoke_post( 'decor_sets', [ 'go' => 'start', 'styles' => [ 'vong', 'khong-co' ] ] );
opl_smoke_is( [ 'vong' ], SetJob::state()['styles'], 'Chỉ nhận mẫu có trong kho mẫu' );
opl_smoke_has( 'Đang cất ở nền', opl_smoke_page( $page, $there ), 'Trang báo đang cất' );
$fake->writes = [];
opl_smoke_fill();
opl_smoke_is( [], $fake->writes, 'Cất ảnh vào kho không ghi gì lên Shopee' );
$mine_there = preg_grep( '~^san-pham/2001-nhan-moissanite-5-li-bac-s925/vong/(?:dai-dien|ghep-ba-goc|khung-mong)-\d+\.jpg$~', array_keys( $fake->bucket ) );
opl_smoke_is( true, count( $mine_there ) >= 4 && isset( $fake->bucket[ 'san-pham/2001-nhan-moissanite-5-li-bac-s925/vong/dai-dien-' . $ours[2] . '.jpg' ] ), 'Tên tệp trong kho đọc được: ' . implode( ' ', array_keys( $fake->bucket ) ) );
opl_smoke_is( [], array_filter( $fake->bucket, static function ( string $file ): bool { return 'image/jpeg' !== ( getimagesizefromstring( $file )['mime'] ?? '' ); } ), 'Trong kho toàn ảnh JPG' );
$html = opl_smoke_page( $page, $there );
opl_smoke_has( count( $fake->bucket ) . ' trên ' . count( $fake->bucket ) . ' ảnh', $html, 'Trang ghi đủ số ảnh đã cất' );
opl_smoke_has( '<td>' . count( $fake->bucket ) . ' ảnh đang dùng.', $html, 'Trang nói trong kho có những gì' );
opl_smoke_is( false, strpos( $html . opl_smoke_page( $setup, $tab ), $secret ), 'Khóa không hiện lại' );
$html = opl_smoke_page( $page, $there + [ 'item' => '2001', 'style' => 'vong' ] );
opl_smoke_has( 'X-Amz-Signature=', $html, 'Xem được bộ ảnh bằng liên kết có hạn' );
opl_smoke_has( 'Ảnh đại diện · ' . size_format( strlen( $fake->bucket[ 'san-pham/2001-nhan-moissanite-5-li-bac-s925/vong/dai-dien-' . $ours[2] . '.jpg' ] ), 1 ), $html, 'Mỗi ảnh ghi dung lượng' );
$poor = array_filter(
	$fake->bucket,
	static function ( string $file ): bool {
		$size = getimagesizefromstring( $file );
		$full = ! class_exists( 'Imagick' ) || false !== strpos( $file, "\x07\xD0\x07\xD0\x03\x01\x11" );
		return [ 2000, 2000 ] !== [ $size[0], $size[1] ] || strlen( $file ) > Picture::MAX_BYTES || ! $full;
	}
);
opl_smoke_is( [], array_map( 'strlen', $poor ), 'Ảnh có khung đủ 2000 px, đủ màu, dưới 2 MB' );
$put = $fake->bucket;
opl_smoke_is( false, SetJob::waits(), 'Cất xong thì nghỉ' );
update_option( SetJob::OPTION, [ 'made' => 1 ] + get_option( SetJob::OPTION ), false );
opl_smoke_is( true, SetJob::waits(), 'Plugin đổi cách ghép thì tự làm lại kho' );
SetJob::restart();
$fake->bucket = [];
opl_smoke_fill();
opl_smoke_is( [], $fake->bucket, 'Ảnh đã có thì không cất lại' );
$fake->bucket = $put;

$pick = [ 'style' => 'vong', 'old' => '0' ] + $pick;
opl_smoke_has( 'Bỏ 1 ảnh cũ', opl_smoke_page( $page, $mine + $pick ), 'Nói rõ sẽ bỏ ảnh cũ chỉ có trên Shopee' );
$fake->reads = [];
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2001' ] ] );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ DraftRepository::DONE, [ 'vong cover', 'vong trio', 'vong photo', 'ảnh gốc' ] ], [ $draft['state'], opl_smoke_styles( $fake, 2001 ) ], 'Bỏ ảnh cũ, chỉ còn bộ mới ' . $draft['error'] );
opl_smoke_is( 3, count( $fake->reads ), 'Ảnh đưa lên Shopee lấy từ kho, không ghép lại' );
opl_smoke_is( true, in_array( $fake->files[ opl_smoke_shows( $fake, 2001 )[0] ], $fake->bucket, true ), 'Shopee nhận đúng tệp trong kho' );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'before', 'rows' => [ '2001' ] ] );
opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( $first, opl_smoke_shows( $fake, 2001 ), 'Ảnh cũ đã bỏ vẫn đưa về được' );

unset( $fake->bucket[ $fake->reads[0] ] );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2001' ] ] );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ DraftRepository::DONE, 'vong cover' ], [ $draft['state'], opl_smoke_styles( $fake, 2001 )[0] ], 'Tệp trong kho bị xóa thì ghép tại chỗ ' . $draft['error'] );
SetJob::restart();
opl_smoke_fill();
opl_smoke_is( count( $put ), count( $fake->bucket ), 'Tệp thiếu được cất lại' );

/* Nhiều kho: kiểm kê, thêm kho, chia theo cách đã chọn, chuyển kho, bản gốc. */

unset( $fake->bucket[ $fake->reads[0] ] );
opl_smoke_post( 'store_do', [ 'go' => 'audit', 'store' => $kho ] );
opl_smoke_has( 'Thiếu 1 tệp, plugin tự cất lại', opl_smoke_notice(), 'Kiểm kê thấy tệp bị mất' );
opl_smoke_fill();
opl_smoke_is( count( $put ), count( $fake->bucket ), 'Tệp mất được cất lại sau khi kiểm kê' );
opl_smoke_post( 'store_do', [ 'go' => 'audit', 'store' => $kho ] );
opl_smoke_has( 'Đủ, không thiếu tệp nào', opl_smoke_notice(), 'Kiểm kê lại thì đủ' );
$two = str_replace( 'kho-thu', 'kho-hai', $bucket );
$hai = R2Stores::id( $two );
opl_smoke_post( 'store_save', [ 'url' => $bucket, 'key_id' => str_repeat( 'A', 32 ), 'secret' => $secret ] );
opl_smoke_has( 'đã có trong danh sách', opl_smoke_notice(), 'Không thêm một kho hai lần' );
opl_smoke_post( 'store_save', [ 'name' => 'Kho năm sau', 'url' => $two, 'key_id' => str_repeat( 'A', 32 ), 'secret' => $secret ] );
opl_smoke_has( 'Đã nối với kho Kho năm sau', opl_smoke_notice(), 'Thêm được kho thứ hai' );
opl_smoke_post( 'store_rule', [ 'mode' => 'time', 'stores' => [ $kho => [ 'on' => '1', 'full' => '9' ], $hai => [ 'on' => '1', 'full' => '9' ] ] ] );
opl_smoke_has( 'ghi ngày bắt đầu', opl_smoke_notice(), 'Chia theo đợt thì phải có ngày' );
opl_smoke_post( 'store_rule', [ 'mode' => 'time', 'originals' => '1', 'stores' => [ $kho => [ 'on' => '1', 'full' => '9' ], $hai => [ 'on' => '1', 'full' => '9', 'from' => wp_date( 'Y-m-d' ) ] ] ] );
opl_smoke_has( 'Đã lưu cách cất ảnh mới', opl_smoke_notice(), 'Lưu được cách chia' );
$kept = $fake->bucket;
$fake->writes = [];
as_unschedule_all_actions( Scheduler::H_SETS );
do_action( Scheduler::H_SETS );
opl_smoke_is( [ $kept, [] ], [ $fake->bucket, $fake->writes ], 'Đổi cách chia thì ảnh cũ nằm yên, không ghi gì lên Shopee' );
$state = Originals::state();
$copies = array_values( preg_grep( '~^ban-goc/~', array_keys( $fake->second ) ) );
opl_smoke_is( [ true, $state['files'], $state['files'] ], [ $state['done'], $state['kept'], count( $copies ) ], 'Bản gốc vào kho đang tới đợt: ' . wp_json_encode( $state ) );
opl_smoke_is( [], array_values( preg_grep( '~^ban-goc/\d+(?:-[a-z0-9]+)+/\d+(?:-[a-z0-9]+)*\.(?:jpe?g|png|webp|mp4)$~', $copies, PREG_GREP_INVERT ) ), 'Tên bản gốc đọc là biết của sản phẩm nào' );
opl_smoke_has( 'Kho năm sau', opl_smoke_page( $setup, $tab ), 'Trang liệt kê các kho' );
opl_smoke_post( 'store_do', [ 'go' => 'move', 'store' => $kho, 'to' => $hai ] );
opl_smoke_has( 'Đang chép ảnh sang Kho năm sau', opl_smoke_notice(), 'Bắt đầu chuyển kho' );
for ( $i = 0; $i < 10 && StoreFiles::moving(); $i++ ) {
	as_unschedule_all_actions( Scheduler::H_SETS );
	do_action( Scheduler::H_SETS );
}
unset( $kept[ Opalina\ShopeeSync\Storage\R2::PROBE ] );
opl_smoke_is( [ null, [], true ], [ StoreFiles::moving(), array_diff_assoc( $kept, $fake->second ), $kept === array_intersect_key( $fake->bucket, $kept ) ], 'Chuyển đủ sang kho mới, kho cũ còn nguyên' );
opl_smoke_is( [ $hai ], array_keys( StoreFiles::counts() ), 'Mọi tệp được dùng ở kho mới' );
opl_smoke_post( 'store_do', [ 'go' => 'forget', 'store' => $hai ] );
opl_smoke_has( 'Chưa bỏ kho', opl_smoke_notice(), 'Kho đang có ảnh thì không bỏ khi chưa xác nhận' );
opl_smoke_post( 'store_rule', [ 'mode' => 'one', 'stores' => [ $kho => [ 'on' => '1', 'full' => '9' ], $hai => [ 'on' => '1', 'full' => '9' ] ] ] );
opl_smoke_post( 'store_do', [ 'go' => 'move', 'store' => $hai, 'to' => $kho ] );
for ( $i = 0; $i < 10 && StoreFiles::moving(); $i++ ) {
	as_unschedule_all_actions( Scheduler::H_SETS );
	do_action( Scheduler::H_SETS );
}
opl_smoke_post( 'store_do', [ 'go' => 'forget', 'store' => $hai ] );
opl_smoke_has( 'Đã xóa khóa của kho Kho năm sau', opl_smoke_notice(), 'Kho trống thì bỏ được ngay' );
opl_smoke_is( [ [ $kho ], [ 'vong' ] ], [ array_keys( ( new R2Stores() )->all() ), SetJob::state()['styles'] ], 'Còn lại một kho, vẫn giữ các mẫu' );

/* Ảnh bìa gian hàng. */

$cover = [ 'view' => 'decor', 'part' => 'cover', 'style' => 'dem', 'item' => '2001' ];
opl_smoke_has( 'https://banhang.shopee.vn/portal/decoration/?tab=homepage', opl_smoke_page( $page, $cover ), 'Có đường tới Trang trí shop' );
$form = [ 'style' => 'dem', 'item' => '2001', 'photo' => (string) $ours[0], 'words' => [ 'Mùa lễ', 'sáng cùng Opalina', 'opalina' ], 'focus' => [ '50', '40', '1.2' ] ];
opl_smoke_is( [ 1200, 518, 'image/jpeg' ], opl_smoke_jpg( 'decor_banner', [], $form + [ 'go' => 'shop' ] ), 'Tải được ảnh bìa shop đúng cỡ Shopee' );
opl_smoke_is( [ 1920, 960, 'image/jpeg' ], opl_smoke_jpg( 'decor_banner', [], $form + [ 'go' => 'wide' ] ), 'Tải được banner' );
opl_smoke_post( 'decor_banner', $form + [ 'go' => 'save' ] );
opl_smoke_has( 'value="sáng cùng Opalina"', opl_smoke_page( $page, $cover ), 'Nhớ lời của banner' );

/* Bộ ảnh bìa dựng sẵn theo dịp. */

$ready = [ 'view' => 'decor', 'part' => 'cover' ];
$html  = opl_smoke_page( $page, $ready );
foreach ( Frames::covers() as $one ) {
	opl_smoke_has( '<strong>' . $one['name'] . '</strong>', $html, 'Có bộ ảnh bìa ' . $one['name'] );
}
opl_smoke_is( 1, substr_count( $html, 'Hợp lúc này' ), 'Gợi ý một bộ hợp với tháng này' );
opl_smoke_is( count( Frames::covers() ), substr_count( $html, 'aria-label="Mẫu ' ), 'Thẻ chọn bộ nào cũng hiện ảnh có chữ' );
foreach ( [ 'Trên điện thoại', 'Trên máy tính', 'Shopee nhận ảnh thế nào', '300 KB' ] as $text ) {
	opl_smoke_has( $text, $html, 'Trang ảnh bìa có: ' . $text );
}
$form9 = [ 'cover' => 'tet', 'words' => [ 1 => [ 'Mừng xuân', 'mừng Opalina', 'quà Tết' ], 3 => [ 'Quà Tết', 'cho cả họ', 'bạc S925' ] ] ];
foreach ( [ 'wide' => [ 2000, 1000 ], 'wide-1200' => [ 1200, 600 ], 'square' => [ 2000, 2000 ], 'square-600' => [ 600, 600 ], 'shop' => [ 1200, 518 ], 'card' => [ 720, 1108 ] ] as $go => $size ) {
	opl_smoke_is( [ $size[0], $size[1], 'image/jpeg' ], opl_smoke_jpg( 'decor_banner', [], $form9 + [ 'go' => $go . '.1' ] ), 'Tải được ảnh bìa cỡ ' . $go );
}
opl_smoke_is( false, opl_smoke_file( 'decor_banner', [], $form9 + [ 'go' => 'shop.1' ] ) === opl_smoke_file( 'decor_banner', [], $form9 + [ 'go' => 'shop.2' ] ), 'Ảnh 2 khác ảnh 1' );
opl_smoke_post( 'decor_banner', $form9 + [ 'go' => 'save' ] );
opl_smoke_has( 'value="mừng Opalina"', opl_smoke_page( $page, $ready + [ 'cover' => 'tet' ] ), 'Nhớ lời của bộ ảnh bìa' );
opl_smoke_has( 'value="cho cả họ"', opl_smoke_page( $page, $ready + [ 'cover' => 'tet' ] ), 'Mỗi ảnh trong bộ nhớ lời riêng' );
opl_smoke_is( false, strpos( opl_smoke_page( $page, $ready + [ 'cover' => 'lua' ] ), 'value="mừng Opalina"' ), 'Lời của bộ nào nằm ở bộ đó' );
$zip   = opl_smoke_file( 'decor_banner', [], [ 'cover' => 'tet', 'go' => 'zip' ] );
$path  = wp_tempnam( 'opl' );
file_put_contents( $path, $zip );
$open  = new ZipArchive();
opl_smoke_is( [ 'PK', true, 19 ], [ substr( $zip, 0, 2 ), $open->open( $path ), $open->numFiles ], 'Tải cả bộ: mười tám ảnh và một tệp ghi chú' );
$sizes = [];
for ( $i = 0; $i < $open->numFiles - 1; $i++ ) {
	$bytes = (string) $open->getFromIndex( $i );
	$size  = getimagesizefromstring( $bytes );
	$name  = $size[0] . 'x' . $size[1] . '.jpg';
	opl_smoke_is( $name, substr( (string) $open->getNameIndex( $i ), -strlen( $name ) ), 'Tên tệp ghi đúng cỡ ảnh' );
	opl_smoke_is( true, strlen( $bytes ) <= ( 720 === $size[0] ? 300000 : 2000000 ), 'Ảnh trong tệp nén nhẹ hơn mức Shopee nhận: ' . $name );
	$sizes[ $name ] = ( $sizes[ $name ] ?? 0 ) + 1;
}
opl_smoke_is( [ 3 ], array_values( array_unique( $sizes ) ), 'Cỡ nào cũng đủ ba ảnh' );
$open->close();
unlink( $path );
$form9 = [ 'cover' => 'suong', 'words' => [ 1 => [ 'MỖI NGÀY', 'MỘT MÀU', '', '', '', 'Garnet đỏ' ] ] ];
opl_smoke_is( [ 720, 1108, 'image/jpeg' ], opl_smoke_jpg( 'decor_banner', [], $form9 + [ 'go' => 'card.1' ] ), 'Tải được bộ kiểu phẳng' );
opl_smoke_post( 'decor_banner', $form9 + [ 'go' => 'save' ] );
$html = opl_smoke_page( $page, $ready + [ 'cover' => 'suong' ] );
foreach ( [ 'value="Garnet đỏ"', 'value="Topaz" placeholder="Topaz"', 'Nhãn món 6', 'Kiểu phẳng, tinh giản', 'Cảnh dựng theo dịp' ] as $text ) {
	opl_smoke_has( $text, $html, 'Bộ kiểu phẳng có ô sửa nhãn: ' . $text );
}
opl_smoke_post( 'decor_banner', [ 'cover' => 'la', 'words' => [], 'go' => 'wide.1' ] );
opl_smoke_has( 'Chọn bộ ảnh bìa trước', opl_smoke_notice(), 'Không có bộ này thì nói rõ' );

/* Ảnh bìa đã tải cũng nằm trong kho; kho không trả lời thì mọi việc vẫn chạy. */

opl_smoke_is( [ 'gian-hang/dem/banner-' . $ours[0] . '.jpg', 'gian-hang/dem/bia-shop-' . $ours[0] . '.jpg' ], array_values( preg_grep( '~^gian-hang/~', opl_smoke_sorted( array_keys( $fake->bucket ) ) ) ), 'Ảnh bìa và banner được cất vào kho' );
opl_smoke_has( 'Đêm Ngọc, banner', opl_smoke_page( $page, $there ), 'Kho có mục ảnh bìa' );
$fake->bucket_error = 500;
SetJob::restart();
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'before', 'rows' => [ '2001' ] ] );
opl_smoke_decorate( $plugin, 2001 );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2001' ] ] );
$draft = opl_smoke_decorate( $plugin, 2001 );
opl_smoke_is( [ DraftRepository::DONE, 'vong cover' ], [ $draft['state'], opl_smoke_styles( $fake, 2001 )[0] ], 'Kho không trả lời thì ghép tại chỗ ' . $draft['error'] );
opl_smoke_is( [ 1200, 518, 'image/jpeg' ], opl_smoke_jpg( 'decor_banner', [], [ 'words' => [ 'Khác' ] ] + $form + [ 'go' => 'shop' ] ), 'Kho hỏng vẫn tải được ảnh bìa' );
$rows_there = SetStore::all();
opl_smoke_is( true, isset( $rows_there['vong'][2001] ), 'Kho hỏng một lúc thì không quên ảnh đã cất' );
opl_smoke_post( 'store_do', [ 'go' => 'check', 'store' => $kho ] );
opl_smoke_has( 'trả lời mã 500', opl_smoke_notice(), 'Thử nối lại báo đúng lỗi' );
$fake->bucket_error = 0;
opl_smoke_post( 'store_do', [ 'go' => 'forget', 'store' => $kho, 'sure' => '1' ] );
opl_smoke_is( [ false, [] ], [ get_option( R2Stores::OPTION ), SetJob::state()['styles'] ], 'Xóa được khóa' );

/* Mẫu Nền Trắng: ảnh nền trắng tự lên làm ảnh đại diện, thấy trọn món hàng, không đổi gì ở các mẫu khác. */

$bare = opl_smoke_pair( $fake, 2004, 'Nhẫn Moissanite 6 Li – Bạc S925', 'Nhẫn bạc S925 đính Moissanite trắng.', [ 'canh1.png', 'trang1.png', 'canh2.png' ], [ 'canh1.png', 'trang1.png' ] );
( new ProductSync( $plugin->context() ) )->process( [ 2004 ] );
do_action( Scheduler::H_CATALOG );
$ours = opl_smoke_gallery( $bare );
$pick = [ 'style' => 'trang', 'old' => '1' ] + $pick;
$html = opl_smoke_page( $page, $mine + $pick );
opl_smoke_has( '5 trên 6 sản phẩm chưa có ảnh nền trắng', $html, 'Nói rõ mấy sản phẩm chưa có ảnh nền trắng' );
opl_smoke_is( 3, substr_count( $html, 'ảnh đại diện vẫn thấy cảnh chụp</' ), 'Đánh dấu đúng dòng chưa có ảnh nền trắng' );
$html = opl_smoke_page( $page, [ 'view' => 'decor', 'item' => '2004' ] + $pick );
opl_smoke_has( '>Nền trắng</span>', $html, 'Trang một sản phẩm chỉ ra ảnh nền trắng' );
opl_smoke_has( 'lấy ảnh nền trắng đầu tiên làm ảnh đại diện', $html, 'Nói rõ mẫu này chọn ảnh nào' );
opl_smoke_has( ',50,50,1,[', html_entity_decode( $html ), 'Bản xem trước biết chỗ của món hàng trong ảnh' );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2004' ] ] );
$draft = opl_smoke_decorate( $plugin, 2004 );
opl_smoke_is( [ DraftRepository::DONE, [ 'trang cover', 'trang trio', 'trang photo', 'ảnh gốc' ] ], [ $draft['state'], opl_smoke_styles( $fake, 2004 ) ], 'Đổi sang mẫu Nền Trắng ' . $draft['error'] );
$made = array_values( DecorStore::made( opl_smoke_shows( $fake, 2004 ), [] )[0] );
opl_smoke_is( [ [ $ours[1] ], [ $ours[1], $ours[0], $ours[2] ] ], [ $made[0]['sources'], $made[1]['sources'] ], 'Ảnh nền trắng làm ảnh đại diện' );
$shown = imagecreatefromstring( $fake->files[ opl_smoke_shows( $fake, 2004 )[0] ] );
$tones = array_map( static function ( array $at ) use ( $shown ): int { return imagecolorat( $shown, $at[0], $at[1] ) & 255; }, [ [ 100, 400 ], [ 100, 1000 ], [ 1900, 1500 ] ] );
opl_smoke_is( [ 2000, true ], [ imagesx( $shown ), min( $tones ) >= 253 ], 'Ảnh lên Shopee trắng liền tới mép: ' . implode( ' ', $tones ) );
$html = opl_smoke_page( $page, [ 'view' => 'decor', 'item' => '2004', 'style' => 'vong' ] + $pick );
opl_smoke_is( false, strpos( (string) strstr( html_entity_decode( $html ), 'opl-deco-grid' ), ',50,50,1,[' ), 'Mẫu khác vẫn đặt ảnh như cũ' );

/* Mẫu Nền Trắng Tách Nền: tải ảnh đã tách nền lên kho, dùng ngay cho Shopee và website, ảnh gốc giữ nguyên. */

/** A photo with its background taken away: one thing in one colour on nothing. */
function opl_smoke_cut_out( int $red, int $green, int $blue, int $side = 1300 ): string {
	$picture = imagecreatetruecolor( $side, $side );
	imagesavealpha( $picture, true );
	imagealphablending( $picture, false );
	imagefill( $picture, 0, 0, imagecolorallocatealpha( $picture, 0, 0, 0, 127 ) );
	imagefilledellipse( $picture, (int) ( $side / 2 ), (int) ( $side / 2 ), (int) ( 0.7 * $side ), (int) ( 0.8 * $side ), imagecolorallocate( $picture, $red, $green, $blue ) );
	ob_start();
	imagepng( $picture );
	return (string) ob_get_clean();
}

/** Upload one file at "Ảnh tách nền", as the page script does. */
function opl_smoke_upload_cut( string $name, string $bytes, int $photo = 0 ): array {
	$path = wp_tempnam( 'opl-smoke-cut' );
	file_put_contents( $path, $bytes );
	$_FILES = [ 'file' => [ 'name' => $name, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen( $bytes ) ] ];
	$answer = opl_smoke_ajax( 'decor_cut', 'decor_cut', [ 'photo' => (string) $photo ] );
	$_FILES = [];
	unlink( $path );
	return [ $answer['ok'] ?? null, $answer['message'] ?? '' ];
}

/** Red, green and blue in the middle of a picture. */
function opl_smoke_middle( string $bytes ): array {
	$picture = imagecreatefromstring( $bytes );
	$colour  = imagecolorat( $picture, (int) ( imagesx( $picture ) / 2 ), (int) ( imagesy( $picture ) / 2 ) );
	return [ $colour >> 16 & 255, $colour >> 8 & 255, $colour & 255 ];
}

$cuts_page = [ 'view' => 'decor', 'part' => 'cuts' ];
$ruby      = opl_smoke_cut_out( 190, 20, 40 );
opl_smoke_has( 'Nối kho ở', opl_smoke_page( $page, $cuts_page ), 'Chưa nối kho thì chỉ chỗ nối' );
opl_smoke_is( [ false, 'Chưa nối với Cloudflare R2.' ], opl_smoke_upload_cut( $ours[0] . '-canh1.png', $ruby ), 'Chưa nối kho thì không nhận ảnh' );
opl_smoke_post( 'store_save', [ 'url' => $bucket, 'key_id' => str_repeat( 'A', 32 ), 'secret' => $secret ] );
$html = opl_smoke_page( $page, $cuts_page );
opl_smoke_has( 'Chưa có ảnh tách nền (', $html, 'Trang liệt kê ảnh chưa tách nền' );
opl_smoke_has( 'Nền đã trắng sẵn (', $html, 'Ảnh vốn nền trắng thì không đòi tách' );
foreach ( [
	'mat-day.png'                 => [ $ruby, 'Tên tệp phải bắt đầu bằng mã ảnh' ],
	'999999-mat-day.png'          => [ $ruby, 'Thư viện không có ảnh nào mã #999999' ],
	$ours[0] . '-con-nen.png'     => [ opl_smoke_photo( 'canh1.png', 900 ), 'Nền ảnh chưa trắng trơn' ],
	$ours[0] . '-nho.png'         => [ opl_smoke_cut_out( 9, 9, 9, 300 ), 'cần ít nhất 500 px' ],
	$ours[0] . '-khong-phai.jpg'  => [ 'không phải ảnh', 'không phải ảnh JPG, PNG hay WebP' ],
] as $file => [ $bytes, $why ] ) {
	$answer = opl_smoke_upload_cut( $file, $bytes );
	opl_smoke_is( [ false, true ], [ $answer[0], false !== strpos( $answer[1], $why ) ], 'Không nhận tệp sai: ' . $answer[1] );
}
opl_smoke_is( [ true, '' ], opl_smoke_upload_cut( $ours[0] . '-canh1.png', $ruby ), 'Nhận ảnh PNG đã tách nền' );
$stored = array_values( preg_grep( '~^tach-nen/' . $ours[0] . '-canh1-[a-f0-9]{8}\.jpg$~', array_keys( $fake->bucket ) ) );
opl_smoke_is( [ 1, true ], [ count( $stored ), isset( $fake->bucket[ str_replace( 'tach-nen/', 'tach-nen/nho/', (string) ( $stored[0] ?? '' ) ) ] ) ], 'Ảnh tách nền và bản nhỏ nằm trong thư mục riêng của kho' );
$corner = imagecolorat( imagecreatefromstring( $fake->bucket[ $stored[0] ] ), 5, 5 );
opl_smoke_is( [ 0xFFFFFF, true ], [ $corner & 0xFFFFFF, opl_smoke_middle( $fake->bucket[ $stored[0] ] )[0] > 170 ], 'Nền trong thành nền trắng, món hàng giữ đúng màu' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'keep' ] );
opl_smoke_has( 'Chưa đánh dấu ảnh nào', opl_smoke_notice(), 'Chưa đánh dấu thì nói rõ' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'keep', 'photos' => [ (string) $ours[2] ] ] );
$html = opl_smoke_page( $page, $cuts_page );
foreach ( [ 'Đã tách nền (1)', 'Giữ nguyên nền (1)', 'tach-nen/nho/' . $ours[0] . '-canh1-' ] as $text ) {
	opl_smoke_has( $text, $html, 'Trang Ảnh tách nền ghi ' . $text );
}

$pick = [ 'style' => 'tach' ] + $pick;
$html = opl_smoke_page( $page, $mine + $pick );
opl_smoke_has( '<strong>Nền Trắng Tách Nền</strong>', $html, 'Kho mẫu có mẫu thứ sáu' );
opl_smoke_has( 'Chưa có ảnh tách nền</', $html, 'Dòng nào chưa có ảnh tách nền thì nói rõ' );
$html = html_entity_decode( opl_smoke_page( $page, [ 'view' => 'decor', 'item' => '2004' ] + $pick ) );
opl_smoke_has( 'tach-nen/nho/' . $ours[0] . '-canh1-', $html, 'Bản xem trước dùng ảnh tách nền' );
opl_smoke_post( 'decor_apply', [ 'to' => 'both' ] + $pick + [ 'go' => 'rows', 'rows' => [ '2004' ] ] );

$fake->bucket_error = 500;
do_action( Scheduler::H_CATALOG );
$draft = ( new DraftRepository() )->find( 1, DraftRepository::DECOR, 2004 );
opl_smoke_is( [ DraftRepository::WAIT, 'trang cover' ], [ $draft['state'], opl_smoke_styles( $fake, 2004 )[0] ], 'Kho hỏng thì chờ rồi thử lại, bài trên Shopee còn nguyên' );
$fake->bucket_error = 0;
$draft = opl_smoke_decorate( $plugin, 2004 );
opl_smoke_is( [ DraftRepository::DONE, [ 'tach cover', 'tach trio', 'tach photo', 'ảnh gốc' ] ], [ $draft['state'], opl_smoke_styles( $fake, 2004 ) ], 'Kho chạy lại thì đổi xong ' . $draft['error'] );
$made = array_values( DecorStore::made( opl_smoke_shows( $fake, 2004 ), [] )[0] );
opl_smoke_is( [ $ours[0] ], $made[0]['sources'], 'Ảnh tách nền đứng trước ảnh nền trắng có sẵn' );
$tone = opl_smoke_middle( $fake->files[ opl_smoke_shows( $fake, 2004 )[0] ] );
opl_smoke_is( true, $tone[0] > 160 && $tone[1] < 70, 'Ảnh lên Shopee là ảnh đã tách nền: ' . implode( ' ', $tone ) );
$made = array_values( DecorStore::made( [], opl_smoke_gallery( $bare ) )[1] );
opl_smoke_is( [ 'tach', 'cover' ], [ $made[0]['style'], $made[0]['kind'] ], 'Website cũng đổi' );

/* Ảnh tách nền bị thay sau khi đã xem trước: không gửi ảnh chưa ai xem. */

opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'before', 'rows' => [ '2004' ] ] );
opl_smoke_decorate( $plugin, 2004 );
opl_smoke_post( 'decor_apply', [ 'trio' => '0' ] + $pick + [ 'go' => 'rows', 'rows' => [ '2004' ] ] );
$queued = ( new DraftRepository() )->find( 1, DraftRepository::DECOR, 2004 );
$spec   = $queued['data']['want']['shopee_images'][0];
opl_smoke_is( true, isset( $spec['image'] ) || isset( $spec['deco']['cut'][0] ), 'Việc đang chờ nhớ đúng ảnh tách nền đã xem' );
opl_smoke_decorate( $plugin, 2004 );
opl_smoke_is( [ true, '' ], opl_smoke_upload_cut( 'anh-moi.png', opl_smoke_cut_out( 20, 60, 190 ), $ours[0] ), 'Thay ảnh tách nền của một ảnh' );
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2004' ] ] );
opl_smoke_is( [ true, '' ], opl_smoke_upload_cut( 'anh-moi-nua.png', opl_smoke_cut_out( 20, 150, 60 ), $ours[0] ), 'Thay lần nữa khi việc còn chờ' );
$shown = opl_smoke_shows( $fake, 2004 );
$draft = opl_smoke_decorate( $plugin, 2004 );
opl_smoke_is( [ DraftRepository::ERROR, $shown, true ], [ $draft['state'], opl_smoke_shows( $fake, 2004 ), false !== strpos( $draft['error'], 'vừa được thay' ) ], 'Ảnh đã đổi sau khi xem thì dừng, nói rõ: ' . $draft['error'] );

/* Shopee trả bộ ảnh cũ một lúc sau khi nhận bộ mới: chờ rồi đọc lại; quá lâu thì báo, không ghi nhầm. */

$fake->stale = 4;
opl_smoke_post( 'decor_apply', $pick + [ 'go' => 'rows', 'rows' => [ '2004' ] ] );
$draft = opl_smoke_decorate( $plugin, 2004 );
$tone  = opl_smoke_middle( $fake->files[ opl_smoke_shows( $fake, 2004 )[0] ] );
opl_smoke_is( [ DraftRepository::DONE, [], 'tach cover', true ], [ $draft['state'], $draft['issues'], opl_smoke_styles( $fake, 2004 )[0], $tone[1] > 120 && $tone[0] < 70 ], 'Shopee cập nhật chậm thì chờ, không báo sai ' . $draft['error'] );
$fake->stale = 99;
opl_smoke_post( 'decor_apply', [ 'style' => 'lua' ] + $pick + [ 'go' => 'rows', 'rows' => [ '2004' ] ] );
$draft = opl_smoke_decorate( $plugin, 2004 );
opl_smoke_is( [ DraftRepository::DONE, true ], [ $draft['state'], false !== strpos( (string) wp_json_encode( $draft['issues'], JSON_UNESCAPED_UNICODE ), 'vẫn trả bộ ảnh cũ' ) ], 'Chờ mãi không thấy thì nhắc mở bài xem lại' );
$fake->stale = 0;
( new ProductSync( $plugin->context() ) )->process( [ 2004 ] );
opl_smoke_is( 'lua', ( new DecorRows( 1, $plugin->settings() ) )->one( 2004 )['using']['shopee'], 'Shopee trả đúng rồi thì plugin nhận ra bộ ảnh đang dùng' );
foreach ( [ 'tach' => 2, 'lua' => 3 ] as $style => $times ) { // Trả bộ cũ ở lần đọc này, bộ mới ở lần đọc kế: đã gặp với bài thật ngày 2026-12-26.
	$fake->stale = $times;
	opl_smoke_post( 'decor_apply', [ 'style' => $style ] + $pick + [ 'go' => 'rows', 'rows' => [ '2004' ] ] );
	$draft       = opl_smoke_decorate( $plugin, 2004 );
	$fake->stale = 0;
	$kept        = ( new DecorRows( 1, $plugin->settings() ) )->one( 2004 );
	opl_smoke_is( [ DraftRepository::DONE, [], $style, opl_smoke_shows( $fake, 2004 ) ], [ $draft['state'], $draft['issues'], $kept['using']['shopee'], array_column( $kept['shopee']['images'], 'image' ) ], 'Báo xong thì danh sách trong plugin cũng là bộ ảnh mới ' . $draft['error'] );
}

/* Sản phẩm website chưa có bài Shopee: đổi được trên website, không đụng tới Shopee. */

$twin = opl_smoke_picture( 'lan-hai.png', 1100 ); // Tấm đầu được tải lên hai lần và website nén mỗi lần một khác, như album thật.
$first = get_attached_file( $twin );
$used  = dirname( $first ) . '/lan-hai-scaled.png';
file_put_contents( $first, opl_smoke_photo( 'mai1.png', 1100 ) );
file_put_contents( $used, opl_smoke_photo( 'mai1.png', 1000 ) );
update_attached_file( $twin, $used );
wp_update_attachment_metadata( $twin, [ 'file' => _wp_relative_upload_path( $used ) ] + wp_get_attachment_metadata( $twin ) );
opl_smoke_is( [ $used, $first, filesize( $first ) ], [ wp_get_original_image_path( $twin ), Picture::source( $twin ), Picture::found( $twin ) ], 'WordPress quên tệp gốc thì plugin tự tìm lại' );
$solo = new WC_Product_Simple();
$solo->set_props( [ 'name' => 'Mặt Dây Bạc Hoa Mai', 'sku' => 'DECO-SOLO', 'regular_price' => '400000', 'description' => 'Mặt dây bạc S925.', 'image_id' => opl_smoke_picture( 'mai1.png', 1100 ), 'gallery_image_ids' => [ opl_smoke_picture( 'mai2.png', 1100 ), $twin, opl_smoke_picture( 'mai3.png', 1100 ) ] ] );
$solo_id = $solo->save();
$plain   = opl_smoke_gallery( $solo_id );
do_action( Scheduler::H_CATALOG );
$there = [ 'to' => 'woo', 'style' => 'dem' ] + $pick;
opl_smoke_has( 'Chọn <strong>Ghi vào: Chỉ website</strong>', opl_smoke_page( $page, $mine + $pick ), 'Trang nhắc còn sản phẩm chỉ có trên website' );
$html = opl_smoke_page( $page, $mine + $there );
opl_smoke_has( '>Mặt Dây Bạc Hoa Mai</strong>', $html, 'Chọn Chỉ website thì có cả sản phẩm chưa có bài Shopee' );
opl_smoke_has( '1 ảnh trùng', $html, 'Bảng nói có ảnh tải lên hai lần' );
$rows = new DecorRows( 1, $plugin->settings() );
$row  = $rows->one( $solo_id );
$off  = [ 'trio' => false, 'frames' => false, 'old' => true ];
opl_smoke_is( [ [ $plain[0], $plain[1], $plain[3] ], [ $plain[2] => $plain[0] ] ], [ $row['photos'], $row['twins'] ], 'Ảnh tải lên hai lần chỉ dùng một lần' );
opl_smoke_is( true, $rows->plan( $row, Frames::PLAIN, $off )['same']['woo'], 'Chưa trang trí thì Bỏ khung không đụng tới, dù có ảnh trùng' );
$row['shopee'] = [ 'images' => [ [ 'image' => 'a', 'url' => '' ], [ 'image' => 'b', 'url' => '' ], [ 'image' => 'c', 'url' => '' ], [ 'image' => 'd', 'url' => '' ] ] ] + $row['shopee'];
$row['pairs']  = array_combine( [ 'a', 'b', 'c', 'd' ], $plain );
$row['others'] = [];
$row['max']    = 9;
$planned       = $rows->plan( $row, Frames::PLAIN, $off );
opl_smoke_is( [ [ 'a', 'b', 'd' ], true ], [ array_column( $planned['shopee'], 'image' ), $planned['same']['shopee'] ], 'Bài Shopee có ảnh trùng cũng vậy' );
$html = opl_smoke_page( $page, [ 'view' => 'decor', 'item' => (string) $solo_id ] + $pick );
opl_smoke_has( 'Sản phẩm này chưa có bài Shopee', $html, 'Trang một sản phẩm nói rõ chỉ đổi trên website' );
$fake->writes = [];
opl_smoke_post( 'decor_apply', $there + [ 'go' => 'rows', 'rows' => [ (string) $solo_id ] ] );
$draft = opl_smoke_decorate( $plugin, $solo_id );
$kinds = array_column( DecorStore::made( [], opl_smoke_gallery( $solo_id ) )[1], 'kind' );
opl_smoke_is( [ DraftRepository::DONE, [ 'cover', 'trio', 'photo' ], 4 ], [ $draft['state'], $kinds, count( opl_smoke_gallery( $solo_id ) ) ], 'Đổi ảnh sản phẩm chỉ có trên website, ảnh trùng chỉ hiện một lần ' . $draft['error'] );
opl_smoke_has( 'Khôi phục như trước lần ghi này', opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] ), 'Lần đổi trên website cũng khôi phục được' );
opl_smoke_page( $page, [ 's' => 'hoa mai' ] );
opl_smoke_has( 'Trang trí ảnh, riêng website', opl_smoke_page( $page, [ 'view' => 'drafts', 's' => 'hoa mai' ] ), 'Danh sách ghi rõ lần đổi chỉ trên website' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'restore' ] );
$draft = opl_smoke_decorate( $plugin, $solo_id );
opl_smoke_is( [ DraftRepository::DONE, $plain ], [ $draft['state'], opl_smoke_gallery( $solo_id ) ], 'Khôi phục về ảnh cũ ' . $draft['error'] );
opl_smoke_is( [], $fake->writes, 'Không ghi gì lên Shopee' );

/* Kho có đủ bộ ảnh cho mọi sản phẩm, mọi ảnh, kể cả sản phẩm chỉ có trên website. */

as_unschedule_all_actions( Scheduler::H_SETS );
$plugin->scheduler()->enqueue( Scheduler::H_SETS, 300 );
opl_smoke_post( 'decor_sets', [ 'go' => 'start', 'styles' => [ 'dem', 'tach' ] ] );
opl_smoke_is( true, $plugin->scheduler()->next_run( Scheduler::H_SETS ) <= time(), 'Bấm cất thì chạy ngay, không chờ lượt đã hẹn' );
opl_smoke_fill();
$folder = array_keys( $fake->bucket );
foreach ( $ours as $photo ) {
	opl_smoke_is( 1, count( preg_grep( '~^san-pham/2004-[a-z0-9-]+/tach/khung-mong-' . $photo . '\.jpg$~', $folder ) ), 'Kho có khung mỏng cho ảnh #' . $photo . ', kể cả tấm cuối' );
}
opl_smoke_is( 5, count( preg_grep( '~^website/' . $solo_id . '-[a-z0-9-]+/dem/~', $folder ) ), 'Sản phẩm chưa có bài Shopee cũng có đủ bộ: đại diện, ghép ba góc, ba khung mỏng' );
$html = opl_smoke_page( $page, [ 'view' => 'decor', 'part' => 'sets' ] );
opl_smoke_has( 'dùng riêng cho website', $html, 'Bảng kho ghi rõ bộ nào của website' );
opl_smoke_is( 0, preg_match( '~style=(?:dem|tach)[^>]*><span class="opl-badge opl-badge--(?:warn|muted)">\d+/\d+ ảnh~', $html ), 'Mọi ô của hai mẫu đã chọn đều đủ' );
opl_smoke_page( $page, [ 'view' => 'decor', 'part' => 'sets', 'item' => (string) $solo_id, 'style' => 'tach' ] );

/* Ảnh đã là một tấm thiết kế có chữ, giá: không lồng khung, không làm ảnh đại diện. */

$words = static function ( string $style ) use ( $plugin, $solo_id ): array {
	$rows = new DecorRows( 1, $plugin->settings() );
	return array_map(
		static function ( array $entry ): string {
			return isset( $entry['deco'] ) ? $entry['deco']['kind'] . ' ' . $entry['deco']['sources'][0] . ( isset( $entry['deco']['cut'][0], $entry['deco']['white'][0] ) ? ' tách nền' : '' ) : 'gốc ' . $entry['id'];
		},
		$rows->plan( $rows->one( $solo_id ), $style, [ 'trio' => true, 'frames' => true, 'old' => true ] )['woo']
	);
};
$three = [ $plain[0], $plain[1], $plain[3] ];
opl_smoke_is( [ 'cover ' . $three[0], 'trio ' . $three[0], 'photo ' . $three[1], 'gốc ' . $three[2] ], $words( 'dem' ), 'Ảnh thường thì xếp như cũ' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'words', 'photos' => [ (string) $three[0] ] ] );
opl_smoke_has( '1 ảnh có chữ sẽ không bị lồng khung', opl_smoke_notice(), 'Đánh dấu ảnh có chữ' );
foreach ( [ 'dem', 'trang', 'tach' ] as $style ) {
	opl_smoke_is( [ 'cover ' . $three[1], 'gốc ' . $three[2], 'gốc ' . $three[0] ], $words( $style ), 'Ảnh có chữ đứng cuối và để nguyên, mẫu ' . $style );
}
opl_smoke_is( [ 'gốc ' . $three[0], 'gốc ' . $three[1], 'gốc ' . $three[2] ], $words( Frames::PLAIN ), 'Bỏ khung thì thứ tự như cũ' );
opl_smoke_has( 'Ảnh có chữ hoặc khung sẵn (1)', opl_smoke_page( $page, $cuts_page ), 'Trang Ảnh tách nền có nhóm riêng' );
opl_smoke_has( 'Ảnh có chữ: không lồng khung, đứng cuối.', opl_smoke_page( $page, [ 'view' => 'decor', 'item' => (string) $solo_id ] + $there + $pick ), 'Trang chỉnh ảnh nói rõ' );
$rows = new DecorRows( 1, $plugin->settings() );
$set  = array_keys( $rows->set( $rows->one( $solo_id ), 'dem' ) );
opl_smoke_is( [], preg_grep( '~-' . $three[0] . '$~', $set ), 'Kho không ghép khung cho ảnh có chữ' );
opl_smoke_post( 'decor_apply', $there + [ 'go' => 'rows', 'rows' => [ (string) $solo_id ] ] );
$draft = opl_smoke_decorate( $plugin, $solo_id );
opl_smoke_is( [ DraftRepository::DONE, [ $three[2], $three[0] ] ], [ $draft['state'], array_slice( opl_smoke_gallery( $solo_id ), 1 ) ], 'Website nhận đúng thứ tự đó ' . $draft['error'] );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'restore' ] );
$draft = opl_smoke_decorate( $plugin, $solo_id );
opl_smoke_is( [ DraftRepository::DONE, $plain ], [ $draft['state'], opl_smoke_gallery( $solo_id ) ], 'Khôi phục về ảnh cũ ' . $draft['error'] );
opl_smoke_is( [ true, '' ], opl_smoke_upload_cut( $three[0] . '-co-chu.png', $ruby ), 'Ảnh có chữ vẫn nhận bản tách nền' );
opl_smoke_is( [ 'cover ' . $three[0] . ' tách nền', 'trio ' . $three[0] . ' tách nền', 'photo ' . $three[1], 'gốc ' . $three[2] ], $words( 'dem' ), 'Có bản tách nền thì mẫu nào cũng dùng bản đó' );
$rows = new DecorRows( 1, $plugin->settings() );
$tone = opl_smoke_middle( DecorStore::picture( $rows->plan( $rows->one( $solo_id ), 'dem', [ 'trio' => true, 'frames' => true, 'old' => true ] )['woo'][0]['deco'] ) );
opl_smoke_is( true, $tone[0] > 170 && $tone[1] < 70, 'Trong khung là món hàng đã tách nền' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'words', 'photos' => [ (string) $three[2] ] ] );
opl_smoke_is( [ 'cover ' . $three[0] . ' tách nền', 'gốc ' . $three[1], 'gốc ' . $three[2] ], $words( 'dem' ), 'Tấm để nguyên là ảnh thật, tấm có chữ sau cùng' );
opl_smoke_is( [ true, '' ], opl_smoke_upload_cut( $three[2] . '-co-chu.png', opl_smoke_cut_out( 20, 40, 190 ) ), 'Thêm một ảnh có chữ đã tách nền' );
opl_smoke_is( 'photo ' . $three[2] . ' tách nền', $words( 'dem' )[3], 'Tấm cuối có chữ thì dùng bản tách nền' );
opl_smoke_is( [ true, '' ], opl_smoke_upload_cut( $three[0] . '+' . $three[2] . '-co-chu.png', $ruby ), 'Hai ảnh dùng chung một bản tách nền' );
opl_smoke_is( [ 'cover ' . $three[0] . ' tách nền', 'gốc ' . $three[1] ], $words( 'dem' ), 'Cùng một bản tách nền thì chỉ hiện một lần' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'plain', 'photos' => [ (string) $three[0], (string) $three[2] ] ] );
opl_smoke_is( [ 'cover ' . $three[0] . ' tách nền', 'gốc ' . $three[1] ], $words( 'tach' ), 'Mẫu tách nền cũng vậy, kể cả ảnh không có chữ' );
opl_smoke_is( [ 'cover ' . $three[0], 'trio ' . $three[0], 'photo ' . $three[1], 'gốc ' . $three[2] ], $words( 'dem' ), 'Mẫu dùng ảnh chụp thì vẫn đủ các tấm' );
$rows    = new DecorRows( 1, $plugin->settings() );
$row     = $rows->one( $solo_id );
$row     = [ 'max' => 9, 'others' => [] ] + $row;
$planned = $rows->plan( $row, 'tach', [ 'trio' => true, 'frames' => true, 'old' => true ] );
opl_smoke_is( 0, $planned['left'], 'Ảnh lặp lại không bị báo là hết chỗ' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'keep', 'photos' => array_map( 'strval', $three ) ] );
opl_smoke_post( 'decor_cuts', [ 'go' => 'words', 'photos' => array_map( 'strval', $three ) ] );
opl_smoke_is( [ 'cover ' . $three[0], 'trio ' . $three[0], 'photo ' . $three[1], 'gốc ' . $three[2] ], $words( 'dem' ), 'Chỉ có ảnh có chữ thì đành dùng như ảnh thường' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'plain', 'photos' => array_map( 'strval', $three ) ] );
opl_smoke_has( 'Đã bỏ dấu của 3 ảnh', opl_smoke_notice(), 'Bỏ dấu ảnh có chữ' );
opl_smoke_is( false, CutStore::worded( $three[0] ), 'Bỏ dấu rồi thì là ảnh thường' );

/* Dùng ảnh tách nền ở chỗ khác trên website, và đổi ý. */

opl_smoke_post( 'decor_cuts', [ 'go' => 'copy', 'photos' => [ (string) $ours[0] ] ] );
$known = (int) ( get_post_meta( $ours[0], '_opl_shopee_cut', true )['file'] ?? 0 );
opl_smoke_is( [ true, true ], [ wp_attachment_is_image( $known ), false !== strpos( opl_smoke_notice(), '#' . $known ) ], 'Chép được ảnh tách nền vào Thư viện' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'copy', 'photos' => [ (string) $ours[0] ] ] );
opl_smoke_is( $known, (int) get_post_meta( $ours[0], '_opl_shopee_cut', true )['file'], 'Chép lần hai thì dùng lại tệp cũ' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'copy', 'photos' => [ (string) $ours[2] ] ] );
opl_smoke_has( 'chưa có ảnh tách nền', opl_smoke_notice(), 'Ảnh giữ nguyên nền thì không có gì để chép' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'keep', 'photos' => [ (string) $ours[0] ] ] );
opl_smoke_is( null, ( new CutStore() )->of( $ours[0] ), 'Đánh dấu giữ nguyên nền thì không dùng ảnh tách nền nữa' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'undo', 'photos' => [ (string) $ours[0], (string) $ours[2] ] ] );
opl_smoke_is( [ true, false ], [ null !== ( new CutStore() )->of( $ours[0] ), CutStore::keeps( $ours[2] ) ], 'Bỏ dấu thì ảnh tách nền dùng lại được' );
opl_smoke_fill();
wp_delete_post( $solo_id, true );

/* Bộ 9 Ảnh: AI xem ảnh rồi mỗi ảnh nhận một việc. */

/** The number somebody can read in the picture of PhotoReader::test(): four digits, 8 times as large as imagestring() draws them. */
function opl_smoke_read_number( string $jpg ): string {
	$picture = imagecreatefromstring( $jpg );
	$out     = '';
	for ( $n = 0; $n < 4; $n++ ) {
		$best = [ PHP_INT_MAX, '' ];
		for ( $digit = 0; $digit < 10; $digit++ ) {
			$cell = imagecreatetruecolor( 9, 15 );
			imagestring( $cell, 5, 0, 0, (string) $digit, 0xFFFFFF );
			$wrong = 0;
			for ( $i = 0; $i < 135; $i++ ) {
				$ink    = ( imagecolorat( $picture, 8 * ( 6 + 9 * $n + $i % 9 ) + 4, 8 * ( 4 + intdiv( $i, 9 ) ) + 4 ) & 255 ) < 128;
				$wrong += $ink === ( 0 !== imagecolorat( $cell, $i % 9, intdiv( $i, 9 ) ) ) ? 0 : 1;
			}
			$best = min( $best, [ $wrong, (string) $digit ] );
		}
		$out .= $best[1];
	}
	return $out;
}

$world = (object) [ 'blind' => false, 'asked' => 0, 'calls' => [], 'fail' => '', 'tokens' => 0 ];
$other = static function ( $short, $args, $url ) use ( $world, $ruby ) {
	$host   = (string) wp_parse_url( $url, PHP_URL_HOST );
	$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
	$answer = static function ( $data, int $code = 200 ): array {
		return [ 'response' => [ 'code' => $code, 'message' => '' ], 'headers' => [], 'cookies' => [], 'filename' => null, 'body' => is_string( $data ) ? $data : (string) wp_json_encode( $data ) ];
	};
	if ( 'api.canva.com' === $host ) {
		$world->calls[] = $args['method'] . ' ' . substr( $path, 8 );
		if ( '/rest/v1/oauth/token' === $path ) {
			++$world->tokens;
			return $answer( [ 'access_token' => 'vao-' . $world->tokens, 'refresh_token' => 'lai-' . $world->tokens, 'expires_in' => 14400 ] );
		}
		if ( 'Bearer vao-' . $world->tokens !== $args['headers']['Authorization'] ) {
			return $answer( [ 'code' => 'invalid_access_token' ], 401 );
		}
		if ( isset( [ 'revoked_access_token' => 401, 'too_many_requests' => 429, 'quota_exceeded' => 429 ][ $world->fail ] ) ) {
			return $answer( [ 'code' => $world->fail ], 'revoked_access_token' === $world->fail ? 401 : 429 );
		}
		if ( '/rest/v1/asset-uploads' === $path ) {
			return $answer( [ 'job' => [ 'id' => 'tai', 'status' => "\xFF\xD8" === substr( $args['body'], 0, 2 ) ? 'success' : 'failed', 'asset' => [ 'id' => 'Mabc' ] ] ] );
		}
		return $answer( [ 'job' => '' !== $world->fail ? [ 'id' => 'tach', 'status' => 'failed', 'error' => [ 'code' => $world->fail ] ] : [ 'id' => 'tach', 'status' => 'success', 'result' => [ 'url' => 'https://tai.canva.test/kq.png' ] ] ] );
	}
	if ( 'tai.canva.test' === $host ) {
		return $answer( $ruby );
	}
	$ask  = '/v1/chat/completions' === substr( $path, -20 ) ? json_decode( (string) $args['body'], true ) : [];
	$said = $ask['messages'][1]['content'] ?? '';
	if ( ! is_array( $said ) ) {
		return $short;
	}
	++$world->asked;
	$sheets = array_values( array_filter( array_map( static function ( array $part ): string { return (string) base64_decode( substr( $part['image_url']['url'] ?? '', 23 ) ); }, $said ) ) );
	$words  = implode( ' ', array_column( $said, 'text' ) );
	if ( false !== strpos( $words, '4 chữ số' ) ) {
		$reply = $world->blind ? '1234567' : 'Số trong ảnh là ' . opl_smoke_read_number( $sheets[0] );
	} else {
		$ring  = false !== strpos( $words, 'Nhẫn Moissanite Trắng 7 Li' );
		$list  = [];
		$roles = [ [ 'item', [ 50, 42, 16 ], [ 32, 22, 70, 82 ] ], [ 'item', null ], [ 'worn', [ 48, 40, 9 ] ], [ 'set', null ], [ 'box', null ] ];
		foreach ( array_keys( $sheets ) as $i ) {
			$list[] = [ 'so' => $i + 1, 'loai' => $ring ? $roles[ $i ][0] : ( $i ? 'worn' : 'item' ), 'da' => $ring ? $roles[ $i ][1] : null, 'khung' => $ring ? $roles[ $i ][2] ?? null : null ];
		}
		$reply = "```json\n" . wp_json_encode( [ 'anh' => $list ] ) . "\n```";
	}
	return $answer( [ 'choices' => [ [ 'message' => [ 'content' => $reply ], 'finish_reason' => 'stop' ] ] ] );
};
add_filter( 'pre_http_request', $other, 5, 3 );
$ai_was = (bool) $plugin->settings()->get( 'ai_enabled' );
opl_smoke_has( 'Muốn AI nhận ảnh giúp thì bật AI', opl_smoke_page( $page, $cuts_page ), 'Chưa bật AI thì trang chỉ chỗ bật' );
opl_smoke_post( 'ai_settings', [ 'ai_enabled' => '1', 'ai_url' => 'https://9router.aivnd.com/v1', 'ai_key' => 'sk-smoke', 'ai_model' => 'cc/claude-opus-5-5', 'save' => '1' ] );

$facts = [];
foreach ( [ [ 'Chất liệu', [ 'Bạc S925 xi bạch kim' ], false ], [ 'Đá chủ', [ 'Moissanite Trắng' ], false ], [ 'Kích thước đá', [ '7 li' ], false ], [ 'Size', [ 'Size 12', 'Size 13', 'Size 14' ], true ] ] as $one ) {
	$attribute = new WC_Product_Attribute();
	$attribute->set_name( $one[0] );
	$attribute->set_options( $one[1] );
	$attribute->set_visible( true );
	$attribute->set_variation( $one[2] );
	$facts[] = $attribute;
}
$album = array_map( static function ( int $i ): int { return opl_smoke_picture( 'chin' . $i . '.png', 1800 ); }, range( 1, 5 ) );
$ring9 = new WC_Product_Variable();
$ring9->set_props( [ 'name' => 'Nhẫn Moissanite Trắng 7 Li – Bạc S925', 'sku' => 'DECO-CHIN', 'attributes' => $facts, 'image_id' => $album[0], 'gallery_image_ids' => array_slice( $album, 1 ) ] );
$ring9 = $ring9->save();
do_action( Scheduler::H_CATALOG );
opl_smoke_is( [ [ true, '' ], [ true, '' ] ], [ opl_smoke_upload_cut( $album[0] . '-a.png', $ruby ), opl_smoke_upload_cut( $album[1] . '-b.png', opl_smoke_cut_out( 20, 90, 60 ) ) ], 'Hai góc chụp của nhẫn đã tách nền' );
$chin  = [ 'style' => 'chin', 'to' => 'woo' ] + $pick;
$sheet = [ 'view' => 'decor', 'item' => (string) $ring9 ] + $chin;
$kinds = static function () use ( $plugin, $ring9 ): array {
	$rows = new DecorRows( 1, $plugin->settings() );
	return array_map( static function ( array $entry ): string { return ( $entry['deco']['kind'] ?? 'gốc' ) . ' ' . implode( ',', $entry['deco']['sources'] ?? [ $entry['id'] ] ); }, $rows->plan( $rows->one( $ring9 ), 'chin', [ 'trio' => true, 'frames' => true, 'old' => true ] )['woo'] );
};
$html = opl_smoke_page( $page, $sheet );
foreach ( [ 'Ảnh và dữ liệu có sẵn đủ cho 8 trên 9 tấm', 'Đeo thật: người thật đang đeo', 'Cận cảnh: máy đặt sát viên đá', 'part=need&s=' . $ring9, 'name="role[' . $album[2] . ']"', 'Ảnh 3</span><span class="opl-pic__role is-id">#' . $album[2] . '<' ] as $text ) {
	opl_smoke_has( $text, html_entity_decode( $html ), 'Chưa ai nói ảnh nào là gì: ' . $text );
}
opl_smoke_has( 'ảnh chưa được xem', opl_smoke_page( $page, $cuts_page ), 'Trang Ảnh tách nền mời AI xem ảnh' );
$world->blind = true;
$answer       = opl_smoke_ajax( 'decor_read', 'decor_read', [ 'product' => (string) $ring9, 'photos' => implode( ',', $album ) ] );
opl_smoke_is( [ false, true, true ], [ $answer['ok'], $answer['stop'], false !== strpos( $answer['message'], 'không xem được ảnh' ) ], 'Model không xem được ảnh thì bị phát hiện: ' . $answer['message'] );
$world->blind = false;
$answer       = opl_smoke_ajax( 'decor_read', 'decor_read', [ 'product' => (string) $ring9, 'photos' => implode( ',', $album ) ] );
opl_smoke_is( [ true, 5 ], [ $answer['ok'], $answer['done'] ?? 0 ], 'AI xem được ảnh và nhận đủ năm ảnh ' . ( $answer['message'] ?? '' ) );
[ $front, $side, $worn, $with, $box ] = $album;
$nine = [ "cover $front", "view $worn", "close $front", "angles $front,$side,$worn", "view $with", "spec $front", "size $front", "gift $front", "view $box", "care $front" ];
opl_smoke_is( $nine, $kinds(), 'Đủ chín ảnh, mỗi ảnh một việc, thêm ảnh chụp trong hộp' );
$html = html_entity_decode( opl_smoke_page( $page, $sheet ) );
opl_smoke_is( false, strpos( $html, 'Ảnh và dữ liệu có sẵn đủ cho' ), 'Đủ rồi thì không còn nhắc thiếu' );
foreach ( [ 'Đeo thật trên tay', 'Cận cảnh viên đá', 'Phối cùng bộ', 'Moissanite Trắng' ] as $text ) {
	opl_smoke_has( trim( (string) wp_json_encode( $text ), '"' ), $html, 'Chữ trên ảnh xem trước: ' . $text );
}
opl_smoke_has( 'Người thật đang đeo (AI nhận)', $html, 'Trang nói AI nhận ảnh là gì' );
opl_smoke_is( [ 0, [ 0.32, 0.22, 0.7, 0.82 ] ], [ count( array_filter( $album, [ PhotoRole::class, 'unread' ] ) ), PhotoRole::saved( $front )['box'] ?? [] ], 'AI nói cả món hàng nằm ở đâu, để cận cảnh không cắt mất' );
$rows = new DecorRows( 1, $plugin->settings() );
$line = array_column( array_column( $rows->plan( $rows->one( $ring9 ), 'chin', [ 'trio' => true, 'frames' => true, 'old' => true ] )['woo'], 'deco' ), 'for', 'kind' );
opl_smoke_is( [ 'moi', 'moi' ], [ $line['gift'] ?? '', $line['care'] ?? '' ], 'Ảnh gói quà và bảo hành của Moissanite có giấy và thẻ GRA' );

$plain = opl_smoke_gallery( $ring9 );
opl_smoke_post( 'decor_apply', $chin + [ 'go' => 'rows', 'rows' => [ (string) $ring9 ] ] );
$draft = opl_smoke_decorate( $plugin, $ring9 );
$made  = DecorStore::made( [], opl_smoke_gallery( $ring9 ) )[1];
opl_smoke_is( [ DraftRepository::DONE, [ 'cover', 'view', 'close', 'angles', 'view', 'spec', 'size', 'gift', 'view', 'care' ] ], [ $draft['state'], array_column( $made, 'kind' ) ], 'Website nhận bộ chín ảnh ' . $draft['error'] );
foreach ( opl_smoke_gallery( $ring9 ) as $i => $id ) {
	$file = (string) get_attached_file( $id );
	opl_smoke_is( [ 2000, 2000, true ], [ getimagesize( $file )[0] ?? 0, getimagesize( $file )[1] ?? 0, filesize( $file ) <= Picture::MAX_BYTES ], 'Ảnh ' . ( $i + 1 ) . ' nét 2000 px, dưới 2 MB' );
}
$rows = new DecorRows( 1, $plugin->settings() );
opl_smoke_is( [ 'chin', true ], [ $rows->one( $ring9 )['using']['woo'], $rows->plan( $rows->one( $ring9 ), 'chin', [ 'trio' => true, 'frames' => true, 'old' => true ] )['same']['woo'] ], 'Đổi xong thì biết đang dùng Bộ 9 Ảnh, không đổi lại lần nữa' );

$form = [ 'item' => (string) $ring9, 'on' => array_map( 'strval', $album ), 'pos' => array_combine( $album, [ '1', '2', '3', '4', '5' ] ), 'line' => '', 'name' => '', 'go' => 'save' ] + $chin;
opl_smoke_post( 'decor_item', $form + [ 'role' => [ $with => 'worn', $worn => 'other' ], 'close' => [ 'photo' => (string) $side, 'at' => [ '50', '40', '1.8' ] ] ] );
opl_smoke_is( [ "view $with", "close $side" ], array_slice( $kinds(), 1, 2 ), 'Người quản trị nói khác thì theo người quản trị' );
opl_smoke_ajax( 'decor_read', 'decor_read', [ 'product' => (string) $ring9, 'photos' => implode( ',', $album ) ] );
opl_smoke_is( "view $with", $kinds()[1], 'AI xem lại cũng không đổi điều người quản trị đã chọn' );
opl_smoke_post( 'decor_item', $form + [ 'role' => [ $with => '', $worn => '' ], 'close' => [ 'photo' => '-1' ] ] );
opl_smoke_is( 0, count( preg_grep( '~^close ~', $kinds() ) ), 'Chọn không làm ảnh cận cảnh thì không làm' );
opl_smoke_post( 'catalog_sync', [ 'id' => $draft['id'], 'go' => 'restore' ] );
$draft = opl_smoke_decorate( $plugin, $ring9 );
opl_smoke_is( [ DraftRepository::DONE, $plain ], [ $draft['state'], opl_smoke_gallery( $ring9 ) ], 'Khôi phục về ảnh cũ ' . $draft['error'] );

opl_smoke_post( 'decor_apply', [ 'to' => 'shopee' ] + $chin + [ 'go' => 'rows', 'rows' => [ '2004' ] ] );
$draft = opl_smoke_decorate( $plugin, 2004 );
$shown = opl_smoke_styles( $fake, 2004 );
opl_smoke_is( [ DraftRepository::DONE, 'chin cover', true, true ], [ $draft['state'], $shown[0], in_array( 'chin gift', $shown, true ), count( $shown ) <= 9 ], 'Shopee cũng nhận Bộ 9 Ảnh, không quá 9 tấm ' . $draft['error'] );

/* Theo dõi mẫu: chọn mẫu cho mỗi bên, plugin đếm và báo, chỉ ghi khi bấm nút. */

$watch = [ 'view' => 'decor', 'part' => 'watch' ];
$state = static function ( int $id, string $side ) use ( $plugin ): string {
	$rows = new DecorRows( 1, $plugin->settings() );
	return StyleWatch::board( $rows, $rows->every(), $rows->config->goals() )[ $id ][ $side ]['state'] ?? '';
};
opl_smoke_has( 'Bắt đầu theo dõi', opl_smoke_page( $page, $watch ), 'Chưa chọn mẫu thì mời chọn' );
opl_smoke_is( [ false, array_sum( StyleWatch::late() ) ], [ StyleWatch::on(), StyleWatch::open() ], 'Chưa chọn thì chỉ đếm bài đăng ảnh theo bản vẽ cũ' );
$fake->writes = [];
opl_smoke_post( 'decor_goals', [ 'goals' => [ 'shopee' => 'chin', 'woo' => 'chin', 'khac' => 'chin' ] ] );
opl_smoke_has( 'Đã lưu mẫu đang theo', opl_smoke_notice(), 'Chọn mẫu cho hai bên' );
opl_smoke_is( [ StyleWatch::OK, StyleWatch::NEW ], [ $state( 2004, 'shopee' ), $state( $ring9, 'woo' ) ], 'Biết bài nào đúng mẫu, sản phẩm nào chưa' );
$open = StyleWatch::open();
$html = opl_smoke_page( $page, $watch );
opl_smoke_is( true, $open > 0 && false !== strpos( $html, 'Trang trí (' . $open . ')' ), 'Tên tab ghi số sản phẩm còn thiếu: ' . $open );
foreach ( [ 'Xem trước rồi đổi', 'Khi có sản phẩm hoặc ảnh mới', 'AI xem xong mới biết còn ảnh nào phải tách', 'Chưa theo mẫu', 'Chưa có bài Shopee' ] as $text ) {
	opl_smoke_has( $text, $html, 'Trang theo dõi có: ' . $text );
}
foreach ( [ 'new', 'old', 'look', 'photos', 'ok' ] as $show ) {
	opl_smoke_has( 'Từng sản phẩm', opl_smoke_page( $page, $watch + [ 'show' => $show, 's' => 'deco-' ] ), 'Lọc theo tình trạng ' . $show );
}
opl_smoke_has( 'Mẫu trang trí', opl_smoke_page( $page, [ 'view' => 'standard' ] ), 'Kiểm tra cấu hình có dòng mẫu trang trí' );
opl_smoke_is( [], $fake->writes, 'Theo dõi không ghi gì lên Shopee' );
opl_smoke_post( 'decor_apply', $chin + [ 'go' => 'rows', 'rows' => [ (string) $ring9 ] ] );
$draft = opl_smoke_decorate( $plugin, $ring9 );
opl_smoke_is( [ DraftRepository::DONE, StyleWatch::OK, $open - 1 ], [ $draft['state'], $state( $ring9, 'woo' ), StyleWatch::open() ], 'Đổi xong thì số còn thiếu tự giảm ' . $draft['error'] );
as_unschedule_all_actions( Scheduler::H_PHOTOS );
$ring = wc_get_product( $ring9 );
$ring->set_gallery_image_ids( array_merge( $ring->get_gallery_image_ids(), [ opl_smoke_picture( 'chin-them.png', 1200 ) ] ) );
$ring->save();
opl_smoke_is( true, (int) $plugin->scheduler()->next_run( Scheduler::H_PHOTOS ) > time(), 'Đang theo dõi thì lưu sản phẩm là hẹn giờ so lại' );
do_action( Scheduler::H_CATALOG );
do_action( Scheduler::H_PHOTOS );
opl_smoke_is( [ StyleWatch::OLD, $open ], [ $state( $ring9, 'woo' ), StyleWatch::open() ], 'Thêm ảnh mới thì báo cần cập nhật' );
opl_smoke_post( 'decor_goals', [ 'goals' => [ 'shopee' => '', 'woo' => 'mau-la' ] ] );
opl_smoke_has( 'Đã dừng theo dõi', opl_smoke_notice(), 'Bỏ chọn thì dừng' );
opl_smoke_is( [ false, array_sum( StyleWatch::late() ) ], [ StyleWatch::on(), StyleWatch::open() ], 'Dừng rồi thì menu chỉ còn báo bài đăng ảnh cũ' );

/* Cập nhật mẫu: mẫu được vẽ lại thì tìm ra bài còn đăng bản cũ, cho xem trước, bấm mới thay và chỉ thay tấm đã đổi. */

$renew = [ 'view' => 'decor', 'part' => 'renew' ];
$board = static function () use ( $plugin ): array {
	$rows = new DecorRows( 1, $plugin->settings() );
	return Redrawn::board( $rows, $rows->every() );
};
$aged  = static function ( string $column, array $ids ): void {
	global $wpdb;
	foreach ( $ids as $id ) {
		$wpdb->update( Tables::name( 'decor' ), [ 'made_key' => md5( 'bản vẽ cũ ' . $id ), 'made_at' => 1000000000 ], [ $column => $id ] );
	}
};
$kinds_of = static function ( array $made, array $kinds ): array {
	return array_keys( array_filter( $made, static function ( array $one ) use ( $kinds ): bool { return in_array( $one['kind'], $kinds, true ); } ) );
};
foreach ( [ $album, array_diff( ( new DecorRows( 1, $plugin->settings() ) )->one( $ring9 )['photos'], $album ) ] as $photos ) {
	opl_smoke_ajax( 'decor_read', 'decor_read', [ 'product' => (string) $ring9, 'photos' => implode( ',', $photos ) ] );
}
$why = array_column( $board()[ $ring9 ]['woo']['pictures'] ?? [], 'why' );
opl_smoke_is( [ true, false ], [ (bool) $why, in_array( Redrawn::DESIGN, $why, true ) ], 'Thêm ảnh gốc thì có tấm phải thay, nhưng không nói là mẫu vẽ lại' );
opl_smoke_post( 'decor_renew', [ 'one' => (string) $ring9 ] );
$draft = opl_smoke_decorate( $plugin, $ring9 );
opl_smoke_is( [ DraftRepository::DONE, false ], [ $draft['state'], isset( $board()[ $ring9 ] ) ], 'Bấm Cập nhật một sản phẩm thì sản phẩm đó hết cũ ' . $draft['error'] );

$had    = opl_smoke_gallery( $ring9 );
$papers = array_values( array_intersect( $had, $kinds_of( DecorStore::made( [], $had )[1], [ 'gift', 'care' ] ) ) );
$aged( 'attachment_id', $papers );
$shown = opl_smoke_shows( $fake, 2004 );
$gifts = $kinds_of( DecorStore::made( $shown, [] )[0], [ 'gift' ] );
$aged( 'image_id', $gifts );
$fake->writes = [];
$about        = $board();
$news         = static function ( array $side ): array {
	return array_map( static function ( array $one ): string { return $one['after']['kind'] . ' ' . $one['before'] . ' ' . $one['why']; }, $side['pictures'] );
};
opl_smoke_is( [ [ 'gift ' . $papers[0] . ' design', 'care ' . $papers[1] . ' design' ], [ 'gift ' . $gifts[0] . ' design' ] ], [ $news( $about[ $ring9 ]['woo'] ), $news( $about[2004]['shopee'] ) ], 'Tìm đúng tấm còn theo bản vẽ cũ ở từng bên' );
opl_smoke_page( $page, $renew );
$late = array_sum( StyleWatch::late() );
$html = html_entity_decode( opl_smoke_page( $page, $renew ) );
opl_smoke_is( [ true, $late ], [ $late > 1, StyleWatch::open() ], 'Mở trang là đếm lại, menu báo cùng số đó: ' . $late );
foreach ( [ 'Cập nhật mẫu (' . $late . ')', 'Mẫu vừa đổi gì', 'phiếu kiểm định DOJILAB theo yêu cầu', 'Mẫu được vẽ lại', 'name="one" value="' . $ring9 . '"', 'name="one" value="2004"' ] as $text ) {
	opl_smoke_has( $text, $html, 'Trang Cập nhật mẫu có: ' . $text );
}
$html = opl_smoke_page( $page, [ 'view' => 'decor', 'part' => 'library' ] );
opl_smoke_has( 'đăng ảnh theo bản vẽ cũ của mẫu này', $html, 'Kho mẫu nói còn bao nhiêu bài dùng bản vẽ cũ' );
opl_smoke_is( true, preg_match( '~\d+ bài Shopee, [1-9]\d* sản phẩm website đang dùng~', $html ) > 0, 'Kho mẫu đếm cả sản phẩm website đang dùng mẫu' );
opl_smoke_has( 'Bản vẽ của mẫu', opl_smoke_page( $page, [ 'view' => 'standard' ] ), 'Kiểm tra cấu hình có dòng bản vẽ của mẫu' );
foreach ( [ 'shopee', 'woo', 'look' ] as $show ) {
	opl_smoke_has( 'Xem trước rồi cập nhật', opl_smoke_page( $page, $renew + [ 'show' => $show, 's' => 'deco-' ] ), 'Lọc bài cũ theo ' . $show );
}
opl_smoke_is( [ [], $had ], [ $fake->writes, opl_smoke_gallery( $ring9 ) ], 'Chỉ mở trang thì không ghi gì lên hai sàn' );
opl_smoke_post( 'decor_renew', [ 'go' => 'rows' ] );
opl_smoke_has( 'Chưa đánh dấu sản phẩm nào', opl_smoke_notice(), 'Không đánh dấu thì không làm gì' );
opl_smoke_post( 'decor_renew', [ 'go' => 'rows', 'rows' => [ '2004' ], 'to' => 'woo' ] );
opl_smoke_has( 'bên đã chọn không có ảnh cũ', opl_smoke_notice(), 'Chọn nhầm bên thì nói rõ' );

opl_smoke_post( 'decor_renew', [ 'go' => 'all', 's' => 'DECO-CHIN' ] );
$draft = opl_smoke_decorate( $plugin, $ring9 );
$now   = opl_smoke_gallery( $ring9 );
opl_smoke_is( [ DraftRepository::DONE, count( $had ), array_values( array_diff( $had, $papers ) ), [] ], [ $draft['state'], count( $now ), array_values( array_intersect( $now, $had ) ), array_values( array_intersect( $now, $papers ) ) ], 'Cập nhật cả loạt chỉ thay hai tấm đã vẽ lại, các tấm khác giữ nguyên ' . $draft['error'] );
opl_smoke_is( [ true, [] ], [ isset( $board()[2004] ), $fake->writes ], 'Bài không khớp ô tìm kiếm thì chưa đổi' );
opl_smoke_post( 'decor_renew', [ 'go' => 'rows', 'rows' => [ '2004' ], 'to' => 'shopee' ] );
$draft = opl_smoke_decorate( $plugin, 2004 );
$now   = opl_smoke_shows( $fake, 2004 );
opl_smoke_is( [ DraftRepository::DONE, count( $shown ), array_values( array_diff( $shown, $gifts ) ), false ], [ $draft['state'], count( $now ), array_values( array_intersect( $now, $shown ) ), isset( $board()[2004]['shopee'] ) ], 'Trên Shopee cũng chỉ thay đúng tấm gói quà ' . $draft['error'] );
opl_smoke_is( $late - 2, array_sum( StyleWatch::late() ), 'Cập nhật xong thì số trên menu tự giảm' );

/* Giấy kiểm định đi theo dòng hàng: ngọc trai và đá quý không bao giờ dùng ảnh có thẻ GRA. */

$rows = new DecorRows( 1, $plugin->settings() );
$line = array_column( array_column( $rows->plan( $rows->one( 2002 ), 'chin', $rows->usual( 'chin' ) )['shopee'], 'deco' ), 'for', 'kind' );
opl_smoke_is( [ 'ngoc', 'ngoc' ], [ $line['gift'] ?? '', $line['care'] ?? '' ], 'Ngọc trai dùng ảnh có phiếu DOJILAB theo yêu cầu' );
opl_smoke_post( 'decor_item', array_merge( $form, [ 'line' => 'da' ] ) );
opl_smoke_has( 'Xem lại cam kết', opl_smoke_page( $page, $sheet ), 'Chọn cam kết đá quý cho Moissanite thì báo sẽ sai giấy kiểm định' );
opl_smoke_post( 'decor_item', $form );
opl_smoke_is( false, strpos( opl_smoke_page( $page, $sheet ), 'Xem lại cam kết' ), 'Để tự chọn theo tên thì không báo' );

/* Bổ sung ảnh: tên tệp cho biết ảnh vào sản phẩm nào, trang bán không đổi. */

function opl_smoke_need( int $product, string $place, string $bytes, bool $sure = false ): array {
	$path = wp_tempnam( 'opl-smoke-need' );
	file_put_contents( $path, $bytes );
	$_FILES = [ 'file' => [ 'name' => 'anh.png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen( $bytes ) ] ];
	$answer = opl_smoke_ajax( 'decor_need', 'decor_need', [ 'product' => (string) $product, 'place' => $place, 'sure' => $sure ? '1' : '' ] );
	$_FILES = [];
	if ( file_exists( $path ) ) {
		unlink( $path );
	}
	return $answer;
}

$first = opl_smoke_picture( 'thieu1.png', 1600 );
$short = new WC_Product_Simple();
$short->set_props( [ 'name' => 'Nhẫn Bạc Thiếu Ảnh', 'sku' => 'DECO-THIEU', 'regular_price' => '500000', 'image_id' => $first ] );
$short = $short->save();
do_action( Scheduler::H_CATALOG );
$plain = opl_smoke_gallery( $short );
$needs = [ 'view' => 'decor', 'part' => 'need', 's' => 'DECO-THIEU' ];
$html  = opl_smoke_page( $page, $needs );
foreach ( [ 'DECO-THIEU_deo-that.jpg', 'DECO-THIEU_can-canh.jpg', 'DECO-THIEU_goc-2.jpg', 'Nên chụp thêm (', 'Tải danh sách ảnh cần chụp' ] as $text ) {
	opl_smoke_has( $text, $html, 'Trang Bổ sung ảnh có: ' . $text );
}
$answer = opl_smoke_ajax( 'decor_need_names', 'decor_need', [ 'names' => (string) wp_json_encode( [ 'DECO-THIEU_deo-that.jpg', 'W' . $ring9 . '_can-canh (1).png', 'IMG_2034.jpg' ] ) ] );
opl_smoke_is( [ [ $short, 'deo-that', '' ], [ $ring9, 'can-canh', '' ], [ 0, '' ] ], [ array_values( $answer['files'][0] ), array_values( $answer['files'][1] ), array_slice( array_values( $answer['files'][2] ), 0, 2 ) ], 'Đọc tên tệp ra đúng sản phẩm, tên lạ thì không đoán' );
$fake->writes = [];
$worn_photo   = opl_smoke_photo( 'thieu-deo.png', 1400, 1400, 'png' );
foreach ( [
	[ 'không phải ảnh', 'deo-that', 'chữ thường', false ],
	[ 'cạnh ngắn cần từ', 'deo-that', opl_smoke_photo( 'nho.png', 1400, 800, 'png' ), false ],
	[ 'Sản phẩm đã có ảnh này', 'goc-2', (string) file_get_contents( get_attached_file( $first ) ), true ],
	[ 'của sản phẩm khác: Nhẫn Moissanite Trắng 7 Li', 'goc-2', (string) file_get_contents( get_attached_file( $album[0] ) ), true ],
	[ 'Chưa chọn sản phẩm hoặc chỗ', 'cho-la', $worn_photo, false ],
] as [ $why, $place, $bytes, $sure ] ) {
	$answer = opl_smoke_need( $short, $place, $bytes, $sure );
	opl_smoke_is( [ false, true ], [ $answer['ok'], false !== strpos( $answer['message'], $why ) ], 'Không nhận: ' . $answer['message'] );
}
$answer = opl_smoke_need( $short, 'deo-that', $worn_photo );
opl_smoke_is( true, $answer['ok'], 'Nhận ảnh đeo thật ' . ( $answer['message'] ?? '' ) );
$new_worn = (int) ( $answer['photo'] ?? 0 );
$answer   = opl_smoke_need( $short, 'can-canh', opl_smoke_photo( 'thieu-can.png', 1400, 1400, 'png' ) );
$new_near = (int) ( $answer['photo'] ?? 0 );
$rows     = new DecorRows( 1, $plugin->settings() );
$row      = $rows->one( $short );
opl_smoke_is( [ 'DECO-THIEU_deo-that.png', [ $first, $new_worn, $new_near ], 'worn', $plain, [] ], [ basename( (string) get_attached_file( $new_worn ) ), $row['photos'], $rows->role( $new_worn ), opl_smoke_gallery( $short ), $fake->writes ], 'Ảnh mới có tên theo SKU, vào bộ ảnh, trang bán và Shopee chưa đổi ' . ( $answer['message'] ?? '' ) );
$list = array_map( static function ( array $spec ): string { return $spec['kind'] . ' ' . implode( ',', $spec['sources'] ); }, $rows->own( $row, 'chin', false ) );
opl_smoke_is( [ "cover $first", "view $new_worn", "close $new_near" ], array_slice( $list, 0, 3 ), 'Bộ 9 Ảnh dùng ngay ảnh mới đúng chỗ' );
$html = opl_smoke_page( $page, $needs );
opl_smoke_is( [ true, false ], [ false !== strpos( $html, 'Đã bổ sung:' ), strpos( $html, 'DECO-THIEU_deo-that.jpg' ) ], 'Có rồi thì không đòi nữa' );
opl_smoke_post( 'decor_apply', $chin + [ 'go' => 'rows', 'rows' => [ (string) $short ] ] );
$draft = opl_smoke_decorate( $plugin, $short );
$made  = DecorStore::made( [], opl_smoke_gallery( $short ) )[1];
opl_smoke_is( [ DraftRepository::DONE, true ], [ $draft['state'], count( $made ) > count( $list ) ], 'Bấm đổi ảnh thì website nhận bộ ảnh đã thêm góc nhìn: ' . implode( ' ', array_column( $made, 'kind' ) ) . ' ' . $draft['error'] );
$rows = new DecorRows( 1, $plugin->settings() );
opl_smoke_is( true, $rows->plan( $rows->one( $short ), 'chin', $rows->usual( 'chin' ) )['same']['woo'], 'Đổi xong thì không báo phải đổi lại' );
opl_smoke_post( 'decor_need_drop', [ 'product' => (string) $short, 'photo' => (string) $new_near ] );
opl_smoke_has( 'Tệp vẫn còn trong Thư viện', opl_smoke_notice(), 'Bỏ ra được ảnh đã bổ sung' );
opl_smoke_is( [ [ $new_worn ], true ], [ PhotoNeeds::added( $short ), wp_attachment_is_image( $new_near ) ], 'Bỏ ra khỏi bộ ảnh, không xóa tệp' );
$sheet_bytes = '';
$take        = static function ( string $file ) use ( &$sheet_bytes ) {
	$sheet_bytes = $file;
	throw new Opl_Smoke_Redirect( 'tệp Excel' );
};
add_action( 'opl_shopee_file', $take );
opl_smoke_post( 'decor_need_file', [] );
remove_action( 'opl_shopee_file', $take );
opl_smoke_is( 'PK', substr( $sheet_bytes, 0, 2 ), 'Tải được danh sách Excel' );

/* Canva Pro tách nền: chủ shop cho phép một lần, kết quả luôn chờ duyệt. */

opl_smoke_has( 'Anyone on Canva', opl_smoke_page( $page, $cuts_page ), 'Chưa nối Canva thì có hướng dẫn' );
opl_smoke_post( 'decor_canva', [ 'go' => 'save', 'client_id' => 'x', 'secret' => '' ] );
opl_smoke_has( 'Client ID không đúng', opl_smoke_notice(), 'Khóa sai thì nói ngay' );
$canva_key = 'cnvca-' . str_repeat( 'k', 30 );
$allow     = static function () use ( $canva_key ): array {
	$to = opl_smoke_post( 'decor_canva', [ 'go' => 'save', 'client_id' => 'OC-AZ1234567890', 'secret' => $canva_key ] );
	parse_str( (string) wp_parse_url( $to, PHP_URL_QUERY ), $ask );
	return [ 0 === strpos( $to, 'https://www.canva.com/api/oauth/authorize?' ), $ask ];
};
$come_back = static function ( string $state, string $code ): void {
	$request = new WP_REST_Request( 'GET', '/opalina-shopee/v1/canva' );
	$request->set_query_params( [ 'state' => $state, 'code' => $code ] );
	$answer = rest_do_request( $request );
	parse_str( (string) wp_parse_url( (string) ( $answer->get_headers()['Location'] ?? '' ), PHP_URL_QUERY ), $back );
	opl_smoke_is( [ 302, 'opl_shopee_decor_canva_back' ], [ $answer->get_status(), $back['action'] ?? '' ], 'Canva quay về thì được đưa tới trang quản trị' );
	$_GET = $back;
	opl_smoke_post( 'decor_canva_back', [] );
	$_GET = [];
};
[ $goes, $ask ] = $allow();
opl_smoke_is( [ true, 'asset:read asset:write', rest_url( 'opalina-shopee/v1/canva' ) ], [ $goes, $ask['scope'] ?? '', $ask['redirect_uri'] ?? '' ], 'Lưu khóa xong thì sang trang cho phép của Canva' );
$come_back( 'sai', 'ma' );
opl_smoke_has( 'Chưa nối được với Canva', opl_smoke_notice(), 'Phiên lạ thì không nối' );
$ask = $allow()[1];
$come_back( $ask['state'], 'ma-cho-phep' );
opl_smoke_has( 'Đã nối với Canva', opl_smoke_notice(), 'Cho phép xong thì nối' );
$come_back( $ask['state'], 'ma-cho-phep' );
opl_smoke_has( 'phiên nối không hợp lệ hoặc đã được dùng', opl_smoke_notice(), 'Mỗi phiên chỉ dùng một lần' );
$html = opl_smoke_page( $page, $cuts_page );
opl_smoke_has( '>Đã nối</', $html, 'Trang nói đã nối' );
opl_smoke_is( [ false, false ], [ strpos( $html, $canva_key ), strpos( (string) wp_json_encode( get_option( 'opl_shopee_canva' ) ), $canva_key ) ], 'Khóa không hiện lại và không nằm trần trong cơ sở dữ liệu' );

$answer = opl_smoke_ajax( 'decor_canva_cut', 'decor_canva_cut', [ 'photo' => (string) $with ] );
opl_smoke_is( [ 'ok' => true, 'more' => false ], $answer, 'Canva tách nền được một ảnh' );
opl_smoke_is( [ null, true ], [ ( new CutStore() )->of( $with ), isset( ( new CutStore() )->waiting( $with )['path'] ) ], 'Kết quả chờ duyệt, chưa được dùng' );
opl_smoke_has( 'Chờ duyệt (1)', opl_smoke_page( $page, $cuts_page ), 'Trang có nhóm Chờ duyệt' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'yes', 'photos' => [ (string) $with, (string) $box ] ] );
opl_smoke_has( 'Đã duyệt 1 ảnh', opl_smoke_notice(), 'Chỉ duyệt ảnh đang chờ' );
opl_smoke_is( true, null !== ( new CutStore() )->of( $with ), 'Duyệt rồi mới dùng' );
$world->fail = 'no_foreground_found';
$answer      = opl_smoke_ajax( 'decor_canva_cut', 'decor_canva_cut', [ 'photo' => (string) $box ] );
opl_smoke_is( [ false, false, 'Canva: không tìm thấy món hàng nào trong ảnh để tách.' ], [ $answer['ok'], $answer['stop'], $answer['message'] ], 'Ảnh khó thì bỏ qua, vẫn làm ảnh sau' );
$world->fail = 'revoked_access_token';
$answer      = opl_smoke_ajax( 'decor_canva_cut', 'decor_canva_cut', [ 'photo' => (string) $box ] );
opl_smoke_is( [ false, true ], [ $answer['ok'], $answer['stop'] ], 'Mất quyền thì dừng hẳn: ' . $answer['message'] );
$world->fail = '';

/* Ảnh mới tự được xử lý, chỉ khi đã bật. */

as_unschedule_all_actions( Scheduler::H_PHOTOS );
$fresh = [ opl_smoke_picture( 'moi1.png', 1200 ), opl_smoke_picture( 'moi2.png', 1200 ) ];
$new   = new WC_Product_Simple();
$new->set_props( [ 'name' => 'Lắc Tay Bạc Hoa Mới', 'sku' => 'DECO-MOI', 'regular_price' => '500000', 'image_id' => $fresh[0], 'gallery_image_ids' => [ $fresh[1] ] ] );
$new = $new->save();
do_action( Scheduler::H_CATALOG );
opl_smoke_is( null, $plugin->scheduler()->next_run( Scheduler::H_PHOTOS ), 'Chưa bật thì thêm sản phẩm không gọi AI hay Canva' );
opl_smoke_post( 'decor_canva', [ 'go' => 'auto', 'auto' => '1' ] );
$world->calls = [];
$world->fail  = 'too_many_requests';
for ( $turn = 0; $turn < 45 && ! PhotoJob::today()['busy'] && ! PhotoJob::today()['stop']; $turn++ ) {
	as_unschedule_all_actions( Scheduler::H_PHOTOS );
	do_action( Scheduler::H_PHOTOS );
}
$next = (int) $plugin->scheduler()->next_run( Scheduler::H_PHOTOS );
opl_smoke_is( [ 1, 0, true ], [ PhotoJob::today()['busy'], PhotoJob::today()['stop'], $next > time() + 60 ], 'Canva bận thì nghỉ vài phút rồi thử lại, không bỏ cả ngày' );
opl_smoke_has( 'Đang chờ vài phút rồi thử lại', opl_smoke_page( $page, $cuts_page ), 'Trang nói đang chờ' );
$world->fail = 'quota_exceeded';
do_action( Scheduler::H_PHOTOS );
opl_smoke_is( [ 1, true ], [ PhotoJob::today()['stop'], false !== strpos( PhotoJob::today()['why'], 'hết lượt AI' ) ], 'Hết lượt của tháng thì dừng tới mai' );
opl_smoke_has( 'Hôm nay đã dừng', opl_smoke_page( $page, $cuts_page ), 'Trang nói vì sao dừng' );
$world->fail  = '';
$world->calls = [];
do_action( Scheduler::H_PHOTOS );
opl_smoke_is( [], $world->calls, 'Đã dừng thì không gọi Canva nữa' );
opl_smoke_post( 'decor_canva', [ 'go' => 'auto', 'auto' => '1' ] );
opl_smoke_is( [ 0, '' ], [ PhotoJob::today()['stop'], PhotoJob::today()['why'] ], 'Bấm Lưu thì chạy lại ngay' );
for ( $turn = 0; $turn < 45 && ! ( new CutStore() )->waiting( $fresh[0] ); $turn++ ) {
	do_action( Scheduler::H_PHOTOS );
}
opl_smoke_is( [ true, 'worn', [], null ], [ isset( ( new CutStore() )->waiting( $fresh[0] )['path'] ), PhotoRole::saved( $fresh[1] )['role'] ?? '', ( new CutStore() )->waiting( $fresh[1] ), ( new CutStore() )->of( $fresh[0] ) ], 'Ảnh riêng món hàng được tách nền chờ duyệt, ảnh người đeo thì không' );
opl_smoke_is( [ true, true ], [ PhotoJob::today()['cuts'] > 0, PhotoJob::today()['asks'] <= PhotoJob::ASKS_A_DAY ], 'Đếm số ảnh đã tách, hỏi AI không quá mức mỗi ngày' );
opl_smoke_has( 'Không giới hạn số ảnh mỗi ngày', opl_smoke_page( $page, $cuts_page ), 'Trang nói không giới hạn số ảnh' );

/* Plugin lên bản mới: xem hết ảnh trước, kho ảnh đợi. */

update_option( PhotoJob::SEEN, '0.1', false );
as_unschedule_all_actions( Scheduler::H_PHOTOS );
$plugin->scheduler()->ensure_schedules();
opl_smoke_is( [ true, false ], [ (int) $plugin->scheduler()->next_run( Scheduler::H_PHOTOS ) > 0, $plugin->scheduler()->run( Scheduler::H_SETS, null, false ) ], 'Lên bản mới thì hẹn xem ảnh ngay, kho ảnh đợi xem xong' );
for ( $turn = 0; $turn < 60 && PhotoJob::waits(); $turn++ ) {
	do_action( Scheduler::H_PHOTOS );
}
opl_smoke_is( [ false, OPL_SHOPEE_VERSION ], [ PhotoJob::waits(), get_option( PhotoJob::SEEN ) ], 'Xem hết thì kho ảnh chạy tiếp' );
opl_smoke_post( 'decor_cuts', [ 'go' => 'no', 'photos' => [ (string) $fresh[0] ] ] );
$rows = new DecorRows( 1, $plugin->settings() );
opl_smoke_is( false, in_array( $fresh[0], PhotoJob::uncut( $rows, $rows->every() ), true ), 'Ảnh đã bị bỏ thì không tự gửi lại' );
opl_smoke_post( 'decor_canva', [ 'go' => 'auto', 'auto' => '0' ] );
$world->calls = [];
do_action( Scheduler::H_PHOTOS );
opl_smoke_is( [], $world->calls, 'Tắt rồi thì không gọi Canva' );
opl_smoke_post( 'decor_canva', [ 'go' => 'forget' ] );
opl_smoke_is( false, get_option( 'opl_shopee_canva' ), 'Ngắt kết nối thì xóa hết khóa' );
as_unschedule_all_actions( Scheduler::H_PHOTOS );
remove_filter( 'pre_http_request', $other, 5 );
$plugin->settings()->update( [ 'ai_enabled' => $ai_was ] );
wp_delete_post( $new, true );
wp_delete_post( $ring9, true );

/* Hai bài Shopee cùng bán một sản phẩm của website: ở website chỉ có một dòng và chỉ ghi một lần. */

$one = opl_smoke_pair( $fake, 2041, 'Nhẫn Bạc Hai Bài', 'Nhẫn bạc S925.', [ 'doi1.png', 'doi2.png', 'doi3.png' ], [ 'doi1.png', 'doi2.png' ] );

$fake->items[2042]                    = $fake->items[2041];
$fake->items[2042]['base']['item_id'] = 2042;
( new ProductSync( $plugin->context() ) )->process( [ 2041, 2042 ] );
do_action( Scheduler::H_CATALOG );
$two = [ 'style' => 'vong', 'trio' => '1', 'frames' => '1', 'show' => '', 's' => 'DECO-2041' ];
opl_smoke_has( '>Đổi cả 2 sản phẩm sang', opl_smoke_page( $page, [ 'view' => 'decor', 'to' => 'both' ] + $two ), 'Ghi vào Shopee thì mỗi bài một dòng' );
opl_smoke_has( '>Đổi cả 1 sản phẩm sang', opl_smoke_page( $page, [ 'view' => 'decor', 'to' => 'woo' ] + $two ), 'Chỉ website thì mỗi sản phẩm một dòng, dù có hai bài Shopee' );
$rows  = new DecorRows( 1, $plugin->settings() );
$board = array_intersect_key( StyleWatch::board( $rows, $rows->every(), [ 'shopee' => 'vong', 'woo' => 'vong' ] ), [ 2041 => 1, 2042 => 1 ] );
opl_smoke_is( [ 2, 1 ], [ count( array_column( $board, 'shopee' ) ), count( array_column( $board, 'woo' ) ) ], 'Theo dõi mẫu đếm sản phẩm website một lần' );
opl_smoke_post( 'decor_apply', [ 'to' => 'both', 'go' => 'all' ] + $two );
opl_smoke_decorate( $plugin, 2041 );
$ends = array_map(
	static function ( int $item ): array {
		$draft = ( new DraftRepository() )->find( 1, DraftRepository::DECOR, $item );
		return [ $draft['state'], $draft['error'], $draft['data']['done'] ?? [] ];
	},
	[ 2041, 2042 ]
);
opl_smoke_is( [ [ DraftRepository::DONE, '', [ 'shopee_images', 'woo_images' ] ], [ DraftRepository::DONE, '', [ 'shopee_images' ] ] ], $ends, 'Cả hai bài đổi xong, website chỉ ghi theo một bài' );
opl_smoke_is( [ 'vong cover', 'vong cover' ], [ opl_smoke_styles( $fake, 2041 )[0], opl_smoke_styles( $fake, 2042 )[0] ], 'Hai bài đều có ảnh đại diện mới' );
wp_delete_post( $one, true );

/* Bài Shopee chỉ bán mặt dây, website bán kèm dây: tấm độ dài dây chỉ có trên website. Bỏ dấu một ảnh thì hai bên thôi dùng. */

$pendant = opl_smoke_pair( $fake, 2051, 'Mặt Dây 3 Cánh Hoa Garnet 4 Li – Bạc S925', 'Mặt dây bạc S925 đính đá Garnet thiên nhiên.', [ 'mat1.png', 'mat2.png', 'mat3.png' ], [ 'mat1.png' ] );
$simple  = wc_get_product( $pendant );
$simple->set_sku( '' );
$simple->save();
$sizes = new WC_Product_Attribute();
$sizes->set_name( 'Phân loại' );
$sizes->set_options( [ 'Mặt dây', 'Combo (Mặt + Dây 42cm)', 'Combo (Mặt + Dây 45cm)' ] );
$sizes->set_variation( true );
$parent = new WC_Product_Variable( $pendant );
$parent->set_attributes( [ $sizes ] );
$parent->save();
$only = new WC_Product_Variation();
$only->set_props( [ 'parent_id' => $pendant, 'sku' => 'DECO-2051', 'regular_price' => '500000', 'attributes' => [ 'phan-loai' => 'Mặt dây' ] ] );
$only->save();
( new ProductSync( $plugin->context() ) )->process( [ 2051 ] );
do_action( Scheduler::H_CATALOG );
$both = static function ( string $style = 'chin' ) use ( $plugin ): array {
	$rows = new DecorRows( 1, $plugin->settings() );
	$row  = $rows->one( 2051 );
	$plan = $rows->plan( $row, $style, $rows->usual( $style ) );
	$out  = [ 'same' => $plan['same']['woo'] ];
	foreach ( [ 'shopee', 'woo' ] as $side ) {
		$specs        = array_column( $plan[ $side ], 'deco' );
		$out[ $side ] = [ array_column( $specs, 'kind' ), array_values( array_unique( array_merge( [], array_column( $plan[ $side ], 'id' ), ...array_column( $specs, 'sources' ) ) ) ) ];
	}
	return $out + [ 'all' => array_unique( array_column( $rows->set( $row, $style ), 'kind' ) ) ];
};
$pictures = opl_smoke_gallery( $pendant );
$now      = $both();
opl_smoke_is( [ false, true, true ], [ in_array( 'chain', $now['shopee'][0], true ), in_array( 'chain', $now['woo'][0], true ), in_array( 'chain', $now['all'], true ) ], 'Bài chỉ bán mặt dây không có tấm độ dài dây, website vẫn có' );
opl_smoke_is( [ [], [] ], [ array_diff( $pictures, $now['shopee'][1] ), array_diff( $pictures, $now['woo'][1] ) ], 'Chưa bỏ ảnh nào thì cả hai bên dùng đủ ảnh gốc' );
$form = [ 'item' => '2051', 'to' => 'both', 'line' => '', 'name' => '', 'go' => 'save' ] + $chin;
opl_smoke_post( 'decor_item', [ 'on' => array_map( 'strval', array_slice( $pictures, 0, 2 ) ) ] + $form );
$now = $both();
opl_smoke_is( [ false, false ], [ in_array( $pictures[2], $now['shopee'][1], true ), in_array( $pictures[2], $now['woo'][1], true ) ], 'Bỏ dấu một ảnh thì cả Shopee và website thôi dùng' );
opl_smoke_has( 'Không dùng</span><span class="opl-pic__role is-id">#' . $pictures[2] . '<', opl_smoke_page( $page, [ 'view' => 'decor', 'item' => '2051' ] + [ 'to' => 'both' ] + $chin ), 'Ảnh đã bỏ vẫn hiện ở trang Chỉnh ảnh để đánh dấu lại' );
opl_smoke_is( [ true, $pictures ], [ $both( Frames::PLAIN )['same'], opl_smoke_gallery( $pendant ) ], 'Mẫu ảnh gốc không đòi gỡ ảnh khỏi website' );
opl_smoke_post( 'decor_apply', [ 'to' => 'woo', 'go' => 'rows', 'rows' => [ '2051' ] ] + $chin );
$draft = opl_smoke_decorate( $plugin, 2051 );
$used  = array_merge( [], ...array_column( DecorStore::made( [], opl_smoke_gallery( $pendant ) )[1], 'sources' ) );
opl_smoke_is( [ DraftRepository::DONE, false, true ], [ $draft['state'], in_array( $pictures[2], $used, true ), $both()['same'] ], 'Đổi ảnh xong website không có ảnh đã bỏ, không báo phải đổi lại ' . $draft['error'] );
opl_smoke_is( $pictures, $both( Frames::PLAIN )['woo'][1], 'Quay về ảnh gốc thì đủ ảnh ban đầu, kể cả ảnh đã bỏ' );
opl_smoke_post( 'decor_item', [ 'on' => array_map( 'strval', $pictures ) ] + $form );
opl_smoke_is( true, in_array( $pictures[2], $both()['woo'][1], true ), 'Đánh dấu lại thì dùng lại được' );
wp_delete_post( $pendant, true );

/* Bài Shopee nghi ghép nhầm SKU: đổi ảnh riêng website xong thì vẫn phải xem riêng, nút đổi tất cả không đụng tới. */

$wrong = opl_smoke_pair( $fake, 2052, 'Nhẫn Bạc Nghi Ghép Nhầm', 'Nhẫn bạc S925.', [ 'sai1.png', 'sai2.png' ], [ 'khac1.png', 'khac2.png' ] );
( new ProductSync( $plugin->context() ) )->process( [ 2052 ] );
do_action( Scheduler::H_CATALOG );
$held = static function () use ( $plugin ): string {
	return DecorRows::why_not( ( new DecorRows( 1, $plugin->settings() ) )->one( 2052 ), 'shopee', false );
};
$two = [ 'style' => 'vong', 'trio' => '1', 'frames' => '1', 'show' => '', 's' => 'DECO-2052' ];
opl_smoke_has( 'có thể SKU ghép nhầm', $held(), 'Hai bên không chung ảnh nào thì phải xem riêng' );
opl_smoke_post( 'decor_apply', [ 'to' => 'woo', 'go' => 'rows', 'rows' => [ '2052' ] ] + $two );
$draft = opl_smoke_decorate( $plugin, 2052 );
opl_smoke_is( [ DraftRepository::DONE, true ], [ $draft['state'], '' !== $held() ], 'Website đổi xong, ảnh mới chưa xem thì vẫn chưa đổi bên Shopee được ' . $draft['error'] );
foreach ( [ [ 'view' => 'drafts' ], [], [ 'view' => 'decor', 'to' => 'shopee' ] + $two ] as $tab ) {
	opl_smoke_has( 'Shopee chưa đổi ảnh', opl_smoke_page( $page, $tab + [ 's' => 'DECO-2052' ] ), 'Chỉ ghi website thì không báo là đã xong ' . wp_json_encode( $tab ) );
}
do_action( Scheduler::H_CATALOG );
opl_smoke_has( 'có thể SKU ghép nhầm', $held(), 'Xem ảnh mới xong vẫn phải xem riêng' );
opl_smoke_is( false, strpos( opl_smoke_page( $page, [ 'view' => 'decor', 'to' => 'shopee' ] + $two ), '>Đổi cả 1 sản phẩm sang' ), 'Nút đổi tất cả ở phía Shopee không tính bài này' );
wp_delete_post( $wrong, true );

/* Một bài Shopee bán hai sản phẩm website, ảnh đang là khung 3:4: Bộ 9 Ảnh vẫn đổi được, các mẫu khác thì không. */

$white  = opl_smoke_pair( $fake, 2061, 'Bông Tai 3 Cánh Hoa Moissanite Trắng 4 Li', 'Bông tai bạc S925.', [ 'bong1.png', 'bong2.png' ], [ 'bong1.png', 'bong3.png' ] );
$garnet = opl_smoke_pair( $fake, 2062, 'Bông Tai 3 Cánh Hoa Garnet 4 Li', 'Bông tai bạc S925.', [ 'bong3.png', 'bong4.png' ], [ 'bong3.png' ] );
unset( $fake->items[2062], $fake->items[2061]['base']['stock_info_v2'] );
$fake->items[2061]['base']['has_model']            = true;
$fake->items[2061]['base']['item_name']            = 'Bông Tai 3 Cánh Hoa Bạc S925';
$fake->items[2061]['base']['image']['image_ratio'] = '3:4';
$fake->items[2061]['tiers']                        = [ [ 'name' => 'Đá', 'option_list' => [ [ 'option' => 'Moissanite' ], [ 'option' => 'Garnet' ] ] ] ];
$fake->items[2061]['models']                       = [
	71 => Opl_Smoke_Catalog::model( 71, 0, 'DECO-2061', 900000, 5 ),
	72 => Opl_Smoke_Catalog::model( 72, 1, 'DECO-2062', 800000, 5 ),
];
( new ProductSync( $plugin->context() ) )->process( [ 2061 ] );
do_action( Scheduler::H_CATALOG );
$row = ( new DecorRows( 1, $plugin->settings() ) )->one( 2061 );
opl_smoke_is( [ [ $white, $garnet ], DecorConfig::MIXED ], [ array_column( $row['members'], 'id' ), $row['line'] ], 'Hai sản phẩm để chọn, lời hứa nói rõ từng loại đá' );
opl_smoke_is( [ '', true ], [ DecorRows::why_not( $row, 'shopee', true ), '' !== DecorRows::why_not( $row, 'shopee', false ) ], 'Chỉ Bộ 9 Ảnh có tấm để khách chọn mẫu' );
$group = [ 'to' => 'shopee', 's' => 'DECO-2061' ] + $chin;
opl_smoke_has( 'Bán 2 sản phẩm website', opl_smoke_page( $page, [ 'view' => 'decor' ] + $group ), 'Bảng nói bài này bán hai sản phẩm' );
$here = [ opl_smoke_gallery( $white ), opl_smoke_gallery( $garnet ) ];
opl_smoke_post( 'decor_apply', $group + [ 'go' => 'rows', 'rows' => [ '2061' ] ] );
$draft = opl_smoke_decorate( $plugin, 2061 );
$looks = opl_smoke_styles( $fake, 2061 );
opl_smoke_is( [ DraftRepository::DONE, 'chin cover', 'chin mix' ], [ $draft['state'], $looks[0], $looks[1] ], 'Đổi xong, tấm thứ hai bày cả hai món ' . $draft['error'] );
$made = array_values( DecorStore::made( opl_smoke_shows( $fake, 2061 ), [] )[0] );
opl_smoke_is( [ $here[0][0], $here[1][0] ], $made[1]['sources'], 'Mỗi món một ảnh của chính nó' );
opl_smoke_is( '1:1', $fake->items[2061]['base']['image']['image_ratio'], 'Bài khung 3:4 chuyển sang ảnh vuông' );
opl_smoke_is( $here, [ opl_smoke_gallery( $white ), opl_smoke_gallery( $garnet ) ], 'Hai sản phẩm website giữ nguyên ảnh' );
opl_smoke_has( 'Shopee: ảnh', opl_smoke_page( $page, [ 'view' => 'drafts', 's' => 'DECO-2061' ] ), 'Tab Bản nháp ghi rõ đã ghi sàn nào' );
do_action( Scheduler::H_CATALOG );
$shown = opl_smoke_page( $page, [ 'view' => 'decor' ] + $group );
opl_smoke_has( 'Đã đúng mẫu này', $shown, 'Đổi xong thì không báo phải đổi lại' );
opl_smoke_has( 'Shopee: ảnh', $shown, 'Tab Trang trí ghi đúng sàn đã ghi' );
opl_smoke_is( [ false, false ], [ strpos( $shown, 'Shopee chưa đổi ảnh' ), strpos( opl_smoke_page( $page, [ 'view' => 'decor', 'item' => '2061' ] + $group ), 'Shopee chưa đổi ảnh' ) ], 'Shopee đã đổi thì bảng và trang Chỉnh ảnh không báo là chưa' );
opl_smoke_post( 'decor_apply', $group + [ 'go' => 'before', 'rows' => [ '2061' ] ] );
$draft = opl_smoke_decorate( $plugin, 2061 );
opl_smoke_is( [ DraftRepository::DONE, [ 's-bong1.png', 's-bong3.png' ], '3:4' ], [ $draft['state'], opl_smoke_shows( $fake, 2061 ), $fake->items[2061]['base']['image']['image_ratio'] ], 'Về được đúng ảnh và khung trước khi trang trí ' . $draft['error'] );
wp_delete_post( $white, true );
wp_delete_post( $garnet, true );

/* Bộ ảnh đã duyệt: tải lên kho R2, Bộ 9 Ảnh dùng đúng các tệp đó, một nút đổi cả hai sàn, mất ở đâu lấy lại được ở đó. */

/** Upload one finished picture at "Bộ ảnh đã duyệt", as the page script does. */
function opl_smoke_upload_ready( string $name, string $bytes ): array {
	$path = wp_tempnam( 'opl-smoke-duyet' );
	file_put_contents( $path, $bytes );
	$_FILES = [ 'file' => [ 'name' => $name, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen( $bytes ) ] ];
	$answer = opl_smoke_ajax( 'decor_ready', 'decor_ready', [] );
	$_FILES = [];
	unlink( $path );
	return [ $answer['ok'] ?? null, $answer['message'] ?? '' ];
}

/** Nine finished pictures of one product, number => JPG. */
function opl_smoke_ready_set( string $name ): array {
	$out = [];
	foreach ( range( 1, 9 ) as $slot ) {
		$out[ $slot ] = opl_smoke_photo( $name . $slot, 1200, 1200, 'jpeg' );
	}
	return $out;
}

/** Upload a whole set, true = everything was taken. */
function opl_smoke_upload_set( int $id, array $set ): bool {
	$ok = true;
	foreach ( $set as $slot => $bytes ) {
		$answer = opl_smoke_upload_ready( sprintf( '%d-%02d.jpg', $id, $slot ), $bytes );
		$ok     = $ok && [ true, '' ] === $answer;
	}
	return $ok;
}

/** MD5 of the files a product shows on the website, the cover first. */
function opl_smoke_prints( int $product_id ): array {
	return array_map( static function ( int $id ): string { return (string) md5_file( get_attached_file( $id ) ); }, opl_smoke_gallery( $product_id ) );
}

if ( ! ( new SetStore() )->ready() ) {
	opl_smoke_post( 'store_save', [ 'url' => $bucket, 'key_id' => str_repeat( 'A', 32 ), 'secret' => $secret ] );
}
ReadySet::forget();
$promise = '<p>Bông tai bạc S925.</p><li>Sản phẩm y hình, do Opalina tự chụp trên mẫu thật.</li>';
$says    = 'Bông tai bạc S925. Nội thành 1-2 ngày, các tỉnh 2-4 ngày. Ảnh do shop tự chụp trên mẫu thật, màu có thể chênh nhẹ tùy màn hình.';
$ear     = opl_smoke_pair( $fake, 2071, 'Bông Tai Nụ Citrine 4 Li – Bạc S925', $promise, [ 'nu1.png', 'nu2.png', 'nu3.png' ], [ 'nu1.png' ] );
$fake->items[2071]['base']['description'] = $says;
$alone = opl_smoke_pair( $fake, 2072, 'Bông Tai Nụ Topaz 4 Li – Bạc S925', $promise, [ 'to1.png', 'to2.png' ], [ 'to1.png' ] );
unset( $fake->items[2072] );
( new ProductSync( $plugin->context() ) )->process( [ 2071 ] );
do_action( Scheduler::H_CATALOG );
$old   = opl_smoke_gallery( $ear );
$olds  = opl_smoke_gallery( $alone );
$store = [ 'view' => 'decor', 'part' => 'ready' ];
$press = [ 'style' => 'chin', 'trio' => '1', 'frames' => '1', 'old' => '0', 'to' => 'both', 'ready' => '1' ];
opl_smoke_has( 'Chưa có bộ nào đủ 9 tấm', opl_smoke_page( $page, $store ), 'Chưa có bộ nào thì nói rõ' );
$set = opl_smoke_ready_set( 'duyet' );
foreach ( [
	'bong-tai-01.jpg'   => [ $set[1], 'Tên tệp phải là mã sản phẩm' ],
	'99999999-01.jpg'   => [ $set[1], 'Không có sản phẩm website hay bài Shopee nào mã 99999999' ],
	$ear . '-01.jpg'    => [ opl_smoke_photo( 'nho', 800, 800, 'jpeg' ), 'Cần ảnh vuông' ],
	$ear . '-02.jpg'    => [ opl_smoke_photo( 'png', 1200, 1200 ), 'không phải ảnh JPG' ],
] as $name => [ $bytes, $why ] ) {
	$answer = opl_smoke_upload_ready( (string) $name, $bytes );
	opl_smoke_is( [ false, true ], [ $answer[0], false !== strpos( $answer[1], $why ) ], 'Không nhận tệp sai: ' . $answer[1] );
}
opl_smoke_is( true, opl_smoke_upload_set( $ear, array_diff_key( $set, [ 9 => 1 ] ) ), 'Nhận tám tấm đầu' );
opl_smoke_has( 'thiếu tấm 09', opl_smoke_page( $page, $store ), 'Bộ chưa đủ thì chưa dùng, nói thiếu tấm nào' );
$rows = new DecorRows( 1, $plugin->settings() );
opl_smoke_is( [], array_filter( array_column( array_column( $rows->plan( $rows->one( 2071 ), 'chin', $rows->usual( 'chin' ) )['shopee'], 'deco' ), 'ready' ) ), 'Bộ chưa đủ thì Bộ 9 Ảnh vẫn ghép như thường' );
opl_smoke_is( true, opl_smoke_upload_set( $ear, [ 9 => $set[9] ] ), 'Nhận tấm thứ chín' );
$other = [ 8 => $set[8] ] + opl_smoke_ready_set( 'topaz' ); // Tấm gói quà giống hệt nhau ở nhiều sản phẩm.
ksort( $other );
opl_smoke_is( true, opl_smoke_upload_set( $alone, $other ), 'Nhận bộ của sản phẩm chỉ có trên website' );
$kept = preg_grep( '~^bo-anh-duyet/' . $ear . '-bong-tai-nu-citrine[a-z0-9-]*/0[1-9]-[a-f0-9]{8}\.jpg$~', array_keys( $fake->bucket ) );
opl_smoke_is( 9, count( $kept ), 'Chín tệp nằm trong thư mục riêng của sản phẩm' );
opl_smoke_is( [ $old, [ 's-nu1.png' ] ], [ opl_smoke_gallery( $ear ), opl_smoke_shows( $fake, 2071 ) ], 'Tải lên kho chưa đổi gì trên hai sàn' );
$html = opl_smoke_page( $page, $store );
foreach ( [ '>Đổi cả 2 sản phẩm trên hai sàn', 'Bộ ảnh đã duyệt', 'Sửa câu nói về ảnh', 'bo-anh-duyet/' . $ear . '-' ] as $text ) {
	opl_smoke_has( $text, $html, 'Trang Bộ ảnh đã duyệt có: ' . $text );
}
$fake->refuse = [ 'image' => 'product.error_item_in_promotion_lock' ];
opl_smoke_post( 'decor_apply', $press + [ 'go' => 'rows', 'rows' => [ '2071' ] ] );
$draft = opl_smoke_decorate( $plugin, 2071 );

$fake->refuse = [];
opl_smoke_is( [ DraftRepository::ERROR, $says, [ 's-nu1.png' ] ], [ $draft['state'], $fake->items[2071]['base']['description'], opl_smoke_shows( $fake, 2071 ) ], 'Shopee khóa ảnh vì khuyến mãi thì câu chữ cũng chờ ' . $draft['error'] );
opl_smoke_is( array_map( 'md5', array_values( $set ) ), opl_smoke_prints( $ear ), 'Website vẫn đổi xong, đúng từng tệp đã duyệt' );
opl_smoke_has( '>Đổi cả 2 sản phẩm trên hai sàn', opl_smoke_page( $page, $store ), 'Còn thiếu một sàn thì vẫn đếm là cần đổi' );
opl_smoke_post( 'decor_apply', $press + [ 'go' => 'all' ] );
$draft = opl_smoke_decorate( $plugin, 2071 );
$web   = ( new DraftRepository() )->find( 1, DraftRepository::DECOR, $alone );
opl_smoke_is( [ DraftRepository::DONE, DraftRepository::DONE ], [ $draft['state'], $web['state'] ], 'Một nút đổi cả bài Shopee và sản phẩm chỉ có trên website ' . $draft['error'] . $web['error'] );
$there = array_map( static function ( string $image ) use ( $fake ): string { return md5( $fake->files[ $image ] ); }, opl_smoke_shows( $fake, 2071 ) );
opl_smoke_is( array_map( 'md5', array_values( $set ) ), $there, 'Shopee nhận đúng từng tệp đã duyệt, đúng thứ tự' );
opl_smoke_is( array_map( 'md5', array_values( $other ) ), opl_smoke_prints( $alone ), 'Sản phẩm chỉ có trên website cũng vậy' );
opl_smoke_is( [ true, false, false ], [ false !== strpos( $fake->items[2071]['base']['description'], 'các tỉnh 2-4 ngày. Ảnh trong bài là ảnh minh họa, dựng theo mẫu thật.' ), strpos( $fake->items[2071]['base']['description'], 'tự chụp' ), strpos( wc_get_product( $ear )->get_description(), 'tự chụp' ) ], 'Câu nói về ảnh đổi theo, phần còn lại giữ nguyên' );
do_action( Scheduler::H_CATALOG );
$html = opl_smoke_page( $page, $store );
opl_smoke_has( '>Đổi cả 0 sản phẩm trên hai sàn', $html, 'Đổi xong thì không đòi đổi lại' );
opl_smoke_is( false, strpos( $html, 'Xem lại lời văn' ), 'Không còn câu nào nói sai về ảnh' );
$rows = new DecorRows( 1, $plugin->settings() );
opl_smoke_is( [], array_intersect_key( Redrawn::board( $rows, $rows->every() ), [ 2071 => 1, $alone => 1 ] ), 'Trang Cập nhật mẫu không báo là ảnh cũ' );
opl_smoke_is( [ $old, $olds ], [ opl_smoke_sorted( $rows->one( 2071 )['photos'] ), opl_smoke_sorted( $rows->every()[ $alone ]['photos'] ) ], 'Mỗi sản phẩm vẫn nhớ đúng ảnh gốc của mình, không lẫn của nhau' );
opl_smoke_has( 'Đã đúng mẫu này', opl_smoke_page( $page, [ 'view' => 'decor', 'item' => '2071', 'to' => 'both' ] + $press ), 'Trang Chỉnh ảnh mở được và nói đã đúng' );

/* Mất ảnh: website bị thay ảnh thì lấy lại từ kho; kho mất tệp thì lấy lại từ website; cả hai trục trặc thì không ghép ảnh khác thay vào. */

$product = wc_get_product( $ear );
$new9    = opl_smoke_gallery( $ear );
$product->set_image_id( $old[0] );
$product->set_gallery_image_ids( [] );
$product->save();
do_action( Scheduler::H_CATALOG );
opl_smoke_has( '>Đổi cả 1 sản phẩm trên hai sàn', opl_smoke_page( $page, $store ), 'Website bị thay ảnh thì hiện lại là cần đổi' );
opl_smoke_post( 'decor_apply', $press + [ 'go' => 'all' ] );
$draft = opl_smoke_decorate( $plugin, 2071 );
opl_smoke_is( [ DraftRepository::DONE, $new9 ], [ $draft['state'], opl_smoke_gallery( $ear ) ], 'Lấy lại đủ chín ảnh, không tạo tệp thừa ' . $draft['error'] );
$lost  = current( $kept );
$bytes = $fake->bucket[ $lost ];
unset( $fake->bucket[ $lost ] );
opl_smoke_post( 'store_do', [ 'go' => 'audit', 'store' => $kho ] );
opl_smoke_has( 'đã cất lại từ Thư viện website', opl_smoke_notice(), 'Kiểm kê thấy thiếu thì cất lại từ website' );
opl_smoke_is( true, $bytes === ( $fake->bucket[ $lost ] ?? '' ), 'Kho có lại đúng tệp cũ' );
$rows = new DecorRows( 1, $plugin->settings() );
$spec = ReadySet::specs( $rows->one( 2071 ), 'chin', 'shopee' )[0]; // Hai sàn đã có ảnh này nên kế hoạch không còn mục phải tạo.

$fake->bucket_error = 500;
opl_smoke_is( $set[1], DecorStore::picture( $spec ), 'Kho không trả lời thì dùng đúng tệp đó ở website' );
$fake->bucket_error = 0;
opl_smoke_is( true, opl_smoke_upload_set( $ear, [ 1 => opl_smoke_photo( 'bia-moi', 1200, 1200, 'jpeg' ) ] ), 'Tải ảnh bìa bản mới' );
opl_smoke_is( $bytes, $fake->bucket[ $lost ] ?? '', 'Bản cũ vẫn nằm trong kho' );
$why = '';
try {
	DecorStore::picture( $spec );
} catch ( SyncException $e ) {
	$why = $e->getMessage();
}
opl_smoke_has( 'vừa được thay sau khi xem trước', $why, 'Ảnh vừa thay thì không ghi bản chưa ai xem' );
opl_smoke_has( '>Đổi cả 1 sản phẩm trên hai sàn', opl_smoke_page( $page, $store ), 'Có bản mới thì sản phẩm đó cần đổi' );

/* Ảnh đã đăng bằng tay từ trước: tải lên kho xong thì plugin nhận ra, không đòi đổi lại. Biến thể dùng chung ảnh cũ thì theo ảnh bìa mới. */

$hand  = opl_smoke_ready_set( 'tay' );
$files = [];
foreach ( $hand as $slot => $bytes ) {
	$upload  = wp_upload_bits( 'tay-' . $slot . '.jpg', null, $bytes );
	$files[] = wp_insert_attachment( [ 'post_title' => 'tay ' . $slot, 'post_mime_type' => 'image/jpeg' ], $upload['file'] );
	wp_update_attachment_metadata( end( $files ), [ 'width' => 1200, 'height' => 1200, 'file' => _wp_relative_upload_path( $upload['file'] ) ] );
}
$product = wc_get_product( $alone );
$product->set_image_id( $files[0] );
$product->set_gallery_image_ids( array_slice( $files, 1 ) );
$product->save();
opl_smoke_is( true, opl_smoke_upload_set( $alone, $hand ), 'Tải bộ đã đăng bằng tay lên kho' );
do_action( Scheduler::H_CATALOG ); // Ảnh vừa đăng thì plugin xem ở nền trước đã.
$rows = new DecorRows( 1, $plugin->settings() );
$row  = $rows->every()[ $alone ];
$look = $rows->outlook( $row, [ 'style' => 'chin', 'wish' => $rows->usual( 'chin' ), 'to' => 'both' ] );
opl_smoke_is( [ 'done', [], '', 'chin' ], [ $look[2], array_keys( $look[1] ), $row['held'], $row['using']['woo'] ], 'Nhận ra ảnh đã đăng bằng tay' );
$colour = new WC_Product_Attribute();
$colour->set_name( 'Cỡ' );
$colour->set_options( [ '3 li', '4 li' ] );
$colour->set_variation( true );
$parent = new WC_Product_Variable( $alone );
$parent->set_sku( '' );
$parent->set_attributes( [ $colour ] );
$parent->set_image_id( $olds[0] );
$parent->set_gallery_image_ids( [] );
$parent->save();
$kids = [];
foreach ( [ '3 li', '4 li' ] as $size ) {
	$kid = new WC_Product_Variation();
	$kid->set_props( [ 'parent_id' => $alone, 'sku' => 'DECO-2072-' . $size[0], 'regular_price' => '500000', 'attributes' => [ 'co' => $size ], 'image_id' => $olds[1] ] );
	$kids[] = $kid->save();
}
do_action( Scheduler::H_CATALOG );
opl_smoke_post( 'decor_apply', $press + [ 'go' => 'rows', 'rows' => [ (string) $alone ] ] );
opl_smoke_decorate( $plugin, 2071 );
$web = ( new DraftRepository() )->find( 1, DraftRepository::DECOR, $alone );
opl_smoke_is( [ DraftRepository::DONE, $files, [ $files[0], $files[0] ] ], [ $web['state'], opl_smoke_gallery( $alone ), array_map( static function ( int $id ): int { return (int) wc_get_product( $id )->get_image_id( 'edit' ); }, $kids ) ], 'Biến thể đang dùng chung ảnh cũ thì theo ảnh bìa mới ' . $web['error'] );
wp_delete_post( $ear, true );
wp_delete_post( $alone, true );
$wpdb->delete( Tables::name( 'decor_sets' ), [ 'style' => ReadySet::STYLE ] );
ReadySet::forget();

/* Ảnh nhỏ của từng phân loại. */

require __DIR__ . '/options.php';

/* Chỉ nhận ảnh theo chuẩn. */

require __DIR__ . '/standard.php';

/* AI dựng bộ ảnh. */

require __DIR__ . '/make.php';

/* Cài đặt: khai báo mức của hai loại shop. */

$saved = $plugin->settings()->all();
opl_smoke_is( [ 'mall', 9, 5000, 9, 3000 ], [ $saved['shop_kind'], $saved['mall_images'], $saved['mall_description'], $saved['normal_images'], $saved['normal_description'] ], 'Mức tối đa khai báo sẵn' );

foreach ( [ 2001, 2002, 2003, 2004, 2041, 2042, 2051, 2052, 2061, 2071 ] as $id ) {
	unset( $fake->items[ $id ] );
}

/* Mọi ảnh từng gửi lên Shopee, kể cả khi tạo sản phẩm, đều đúng chuẩn. */

$wrong = array_filter(
	$fake->sent,
	static function ( array $image ): bool {
		return $image[0] !== $image[1] || $image[0] < Picture::MIN_SIDE || $image[0] > Picture::MAX_SIDE || $image[3] > Picture::MAX_BYTES || ! in_array( $image[2], [ 'image/jpeg', 'image/png' ], true );
	}
);
opl_smoke_is( [ true, [] ], [ count( $fake->sent ) >= 3, $wrong ], 'Mọi ảnh gửi lên Shopee đều vuông, 500–2000 px, dưới 2 MB, JPG hoặc PNG' );
