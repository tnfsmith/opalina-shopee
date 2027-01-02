<?php
/**
 * Smoke test of "AI dựng bộ ảnh": a model is tried on an approved product first, then it draws the set of a new product in
 * the background, a wrong picture is drawn again, and only the owner's approval puts the set into the store. The website and
 * Shopee do not change. Part of decor.php ($fake, $plugin, $page), after standard.php ($approved), with its bucket connected.
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Admin\Pages\AiPage;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\ImageCheck;
use Opalina\ShopeeSync\Ai\PhotoReader;
use Opalina\ShopeeSync\Catalog\Decor\Build;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\MakeAuto;
use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Sync\ProductSync;
use Opalina\ShopeeSync\Sync\Scheduler;

/** The gateway: draws the frame it was sent once more, or what the test wants it to get wrong. */
final class Opl_Smoke_Painter {

	/** @var array<int,array{prompt:string,images:string[],model:string}> */
	public $asked = [];

	/** @var string[] Answers of the next calls: '' = draw properly, 'trong' = an empty page, 'nhat' = a pale stone, 'ban' = busy. */
	public $next = [];

	/** @var resource|null The picture before its stone was made pale. */
	private $good = null;

	/** @var string[] Questions about pictures. */
	public $looked = [];

	/** @var string[] What is wrong with the next pictures, in the eyes of the AI: '' = nothing. */
	public $wrong = [];

	/** @var array<string,mixed> What the AI takes the piece for: wrong prongs, and no word about the setting. */
	public $parts = [ 'prong' => 'hat', 'count' => 4, 'at' => 'cheo', 'head' => null, 'cut' => 'tron', 'side' => 'khong', 'back' => 'buom', 'metal' => 'trang' ];

	/** What the AI says about photos and pictures. */
	private function say( string $body ): string {
		$this->looked[] = $body;
		if ( false !== strpos( $body, 'Trong ảnh có một số' ) ) {
			return '';
		}
		if ( false !== strpos( $body, '\"loai\"' ) ) {
			return '{"anh":[{"so":1,"loai":"item","da":null,"khung":null},{"so":2,"loai":"item","da":null,"khung":null},{"so":3,"loai":"worn","da":null,"khung":null}]}';
		}
		if ( false !== strpos( $body, '\"facts\"' ) ) {
			return '{"facts":["Exactly four prongs on each stone."],"said":["Bốn chấu mỗi viên."],"parts":' . wp_json_encode( $this->parts ) . ',"detail":{"n":2,"box":[30,30,60,60]},"photos":[{"n":1,"box":[10,10,90,90]},{"n":2,"box":[20,20,80,80]}],"pictures":{"1":{"n":1},"3":null,"5":{"n":2},"6":{"n":1},"7":{"n":2,"box":[20,20,50,80]}}}';
		}
		if ( false !== strpos( $body, '\"faults\"' ) ) {
			$wrong = (string) array_shift( $this->wrong );
			return '' === $wrong ? '{"faults":[]}' : (string) wp_json_encode( [ 'faults' => [ [ 'kind' => 0 === strpos( $wrong, 'Quay' ) ? 'turned' : 'count', 'said' => $wrong, 'fix' => 'Exactly four prongs.' ] ] ] );
		}
		return '{"khac":["Ảnh dựng thiếu một chấu"],"da":[55,42,82,69]}';
	}

	public function answer( $pre, array $args, string $url ) {
		if ( '9router.aivnd.com' !== wp_parse_url( $url, PHP_URL_HOST ) ) {
			return $pre;
		}
		$code = 200;
		if ( false === strpos( $url, '/images/generations' ) ) {
			$body = wp_json_encode( [ 'choices' => [ [ 'message' => [ 'content' => $this->say( (string) $args['body'] ) ], 'finish_reason' => 'stop' ] ] ] );
		} else {
			$ask           = (array) json_decode( (string) $args['body'], true );
			$this->asked[] = $ask;
			$how           = (string) array_shift( $this->next );
			$canvas        = imagecreatefromstring( (string) base64_decode( substr( (string) ( false !== strpos( $ask['prompt'], 'CORRECT ONLY THIS' ) ? $ask['images'][0] : end( $ask['images'] ) ), 23 ) ) );
			if ( 'trong' === $how ) {
				imagefill( $canvas, 0, 0, 0xFFFFFF );
				imagefilledrectangle( $canvas, 0, 0, imagesx( $canvas ), imagesy( $canvas ), 0xFFFFFF );
			}
			if ( $this->good && false !== strpos( $ask['prompt'], 'stone is too pale' ) ) {
				$canvas = $this->good;
			}
			if ( 'nhat' === $how ) {
				$this->good = imagecreatefromstring( (string) base64_decode( substr( (string) end( $ask['images'] ), 23 ) ) );

				$grey = imagecreatefromstring( (string) base64_decode( substr( (string) end( $ask['images'] ), 23 ) ) );
				imagefilter( $grey, IMG_FILTER_GRAYSCALE );
				imagecopymerge( $canvas, $grey, 0, 0, 0, 0, imagesx( $canvas ), imagesy( $canvas ), 35 );
			}
			ob_start();
			imagepng( $canvas );
			$body = wp_json_encode( [ 'data' => [ [ 'b64_json' => base64_encode( (string) ob_get_clean() ) ] ] ] );
			if ( 'ban' === $how ) {
				$code = 503;
				$body = '{"error":{"message":"busy"}}';
			}
		}
		return [ 'headers' => [], 'body' => $body, 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	}
}

/** Let the background job work until nothing is left to draw; returns how often it ran. */
function opl_smoke_paint( int $most = 40 ): int {
	$times = 0;
	while ( MakeStore::next() && $times < $most ) {
		do_action( Scheduler::H_MAKE );
		++$times;
	}
	return $times;
}

/** One finished picture of the set, as the page sends it. */
function opl_smoke_make_tile( int $product, int $slot, string $bytes ): array {
	$path = wp_tempnam( 'opl-smoke-dung' );
	file_put_contents( $path, $bytes );
	$_FILES = [ 'file' => [ 'name' => 'tam.jpg', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen( $bytes ) ] ];
	$answer = opl_smoke_ajax( 'make_tile', 'make', [ 'product' => (string) $product, 'slot' => (string) $slot ] );
	$_FILES = [];
	unlink( $path );
	return [ $answer['ok'] ?? null, $answer['message'] ?? '' ];
}

$painter = new Opl_Smoke_Painter();
add_filter( 'pre_http_request', [ $painter, 'answer' ], 4, 3 );
$ai_on = (bool) $plugin->settings()->get( 'ai_enabled' );
opl_smoke_post( 'ai_settings', [ 'ai_enabled' => '1', 'ai_url' => 'https://9router.aivnd.com/v1', 'ai_key' => 'sk-smoke', 'ai_model' => 'cc/claude-opus-5-5', 'save' => '1' ] );
update_option( PhotoReader::EYES, $plugin->ai()->client( 'low' )->mark(), false ); // Model này đã qua bài thử xem ảnh.
( new DecorConfig() )->save_strict( true );

$shots = [ opl_smoke_picture( 'dung1.png', 1200 ), opl_smoke_picture( 'dung2.png', 1200 ), opl_smoke_picture( 'dung3.png', 1200 ) ];
$made  = [];
foreach ( [ 'Bông Tai Nụ Citrine 4 Li', 'Bông Tai Nụ Garnet 4 Li', 'Bông Tai Nụ Citrine 5 Li' ] as $i => $name ) {
	$one = new WC_Product_Simple();
	$one->set_props( [ 'name' => $name . ' – Bạc S925', 'sku' => 'DUNG-' . $i, 'regular_price' => '500000', 'status' => 2 === $i ? 'draft' : 'publish', 'image_id' => $shots[0], 'gallery_image_ids' => array_slice( $shots, 1 ) ] );
	$made[] = $one->save();
}
[ $old, $like, $new ] = $made;

/* Món đã duyệt đang có bài riêng trên Shopee, như mọi món bán thật: trang vẫn phải tìm theo mã website. */

$fake->files['s-dung1.png'] = opl_smoke_photo( 'dung1.png', 700 );
$fake->items[2091]          = [
	'base'   => [ 'item_id' => 2091, 'item_name' => 'Bông Tai Nụ Citrine 4 Li – Bạc S925', 'item_sku' => 'DUNG-0', 'item_status' => 'NORMAL', 'has_model' => false, 'category_id' => 101, 'description' => 'Bông tai bạc S925.', 'image' => Opl_Smoke_Catalog::images( [ 's-dung1.png' ] ), 'stock_info_v2' => Opl_Smoke_Catalog::stock( 5 ) ],
	'tiers'  => [],
	'models' => [],
];
( new ProductSync( $plugin->context() ) )->process( [ 2091 ] );
do_action( Scheduler::H_CATALOG );
opl_smoke_is( [ true, true ], [ opl_smoke_upload_set( $old, $approved ), opl_smoke_upload_set( $like, $approved ) ], 'Hai sản phẩm đã có bộ ảnh duyệt' );
$paired = ( new DecorRows( 1, $plugin->settings() ) )->every();
opl_smoke_is( [ [ $old ], false ], [ array_column( $paired[2091]['products'] ?? [], 'id' ), isset( $paired[ $old ] ) ], 'Món thử đi cùng bài Shopee của nó' );
$main = [ 'view' => 'decor', 'part' => 'make' ];
$ask  = [ 'like' => (string) $like, 'code' => 'CIT', 'stone' => '', 'build' => '4 chấu, chốt cánh bướm', 'photos' => [ (string) $shots[0], (string) $shots[1] ] ];

/* Test model vẽ ảnh ở trang Cấu hình AI: chạy nền, chỉ tốn một lượt. */

$conf = [ 'part' => 'image', 'ai_url' => 'https://9router.aivnd.com/v1', 'ai_model' => 'cc/claude-opus-5-5', 'ai_image_model' => AiConfig::IMAGE_MODEL, 'ai_image_quality' => 'max' ];
$json = opl_smoke_ajax( 'ai_test', 'ai_settings', [ 'ai_url' => 'https://khac.test/v1' ] + $conf );
opl_smoke_has( 'Bấm Lưu trước', $json['rows'][0]['text'], 'Kết nối chưa lưu thì không test vẽ ảnh ở nền' );
opl_smoke_ajax( 'ai_test', 'ai_settings', $conf );
$json = opl_smoke_ajax( 'ai_test', 'ai_settings', $conf );
opl_smoke_is( [ true, [] ], [ $json['pending'], $painter->asked ], 'Trang không phải chờ ảnh' );
do_action( Scheduler::H_MAKE );
$json = opl_smoke_ajax( 'ai_test', 'ai_settings', [ 'look' => '1' ] + $conf );
opl_smoke_is( [ true, false, 1, AiConfig::IMAGE_MODEL, 'max' ], [ $json['ok'], $json['pending'], count( $painter->asked ), $painter->asked[0]['model'], $painter->asked[0]['quality'] ], 'Vẽ thử đúng model, đúng chất lượng đang chọn, một lần ' . wp_json_encode( $json['rows'], JSON_UNESCAPED_UNICODE ) );
opl_smoke_is( [ true, 'high' ], [ strlen( $json['picture'] ) > 1000, $plugin->ai()->image_quality() ], 'Có ảnh để xem, cài đặt chưa đổi' );
opl_smoke_has( 'opl-ai-result__picture', opl_smoke_page( new AiPage( $plugin ) ), 'Mở lại trang vẫn thấy ảnh vừa thử' );
$painter->asked = [];
$painter->next  = [ 'ban' ];
opl_smoke_ajax( 'ai_test', 'ai_settings', $conf );
do_action( Scheduler::H_MAKE );
$json = opl_smoke_ajax( 'ai_test', 'ai_settings', [ 'look' => '1' ] + $conf );
opl_smoke_is( [ false, false, 1 ], [ $json['ok'], $json['pending'], count( $painter->asked ) ], 'Cổng bận thì báo lỗi, không tự vẽ lại' );
$painter->asked = [];

/* Model phải vẽ thử món đã duyệt trước. */

$html = opl_smoke_page( $page, $main );
opl_smoke_has( 'Chưa vẽ thử', $html, 'Model mới thì báo chưa vẽ thử' );
opl_smoke_has( 'Vẽ thử Bông Tai Nụ Citrine 4 Li', $html, 'Món đang bán trên Shopee có nút vẽ thử' );
opl_smoke_has( 'Bông Tai Nụ Citrine 5 Li', $html, 'Có tên sản phẩm chưa có bộ ảnh, kể cả bản nháp' );
opl_smoke_post( 'make_start', [ 'product' => (string) $new ] + $ask );
opl_smoke_has( 'Làm thử trước', opl_smoke_notice(), 'Chưa vẽ thử thì chưa dựng cho sản phẩm mới' );
opl_smoke_post( 'make_start', [ 'product' => (string) $old ] + $ask );
opl_smoke_has( 'AI không vẽ đè lên', opl_smoke_notice(), 'Không vẽ đè lên bộ đã duyệt' );
PhotoRole::set( $shots[2], PhotoRole::WORN );
opl_smoke_post( 'make_start', [ 'product' => (string) $old, 'trial' => '1', 'photos' => [ (string) $shots[2] ] ] + $ask );
opl_smoke_has( 'có người đeo', opl_smoke_notice(), 'Ảnh có người đeo không được gửi đi vẽ' );
opl_smoke_is( [ 0, [] ], [ MakeStore::next(), $painter->asked ], 'Bị từ chối thì chưa gọi AI' );
$html = opl_smoke_page( $page, $main + [ 'item' => (string) $old, 'try' => '1' ] );
opl_smoke_has( 'Cho AI vẽ thử', $html, 'Trang vẽ thử mở được' );
opl_smoke_has( 'Có người đeo, không gửi', $html, 'Trang ghi rõ ảnh nào không gửi' );
opl_smoke_post( 'make_start', [ 'product' => (string) $old, 'trial' => '1' ] + $ask );
opl_smoke_has( 'AI đang vẽ', opl_smoke_page( $page, $main + [ 'item' => (string) $old ] ), 'Trang nói AI đang vẽ' );
opl_smoke_paint();
opl_smoke_is( [ MakeStore::ASK, 0, [], 1 ], [ MakeStore::of( $old )['state'], MakeStore::next(), $painter->asked, MakeStore::waiting() ], 'Đọc ảnh xong thì dừng chờ người kiểm cấu tạo, chưa vẽ' );
$html = opl_smoke_page( $page, $main + [ 'item' => (string) $old ] );
opl_smoke_has( 'Đúng cấu tạo, cho AI vẽ', $html, 'Trang hỏi lại cấu tạo' );
opl_smoke_has( '<option value="hat" selected', str_replace( " selected='selected'", ' selected', $html ), 'Điền sẵn điều AI đọc được' );
opl_smoke_has( 'class="opl-make__open"><span>Ổ đá phía dưới', $html, 'Chỗ AI không chắc thì để trống, có đánh dấu' );
$leaf = [ 'prong' => 'la', 'count' => '4', 'at' => 'cheo', 'head' => 'chum', 'cut' => 'tron', 'side' => 'khong', 'back' => 'buom', 'metal' => 'trang' ];
opl_smoke_post( 'make_build', [ 'product' => (string) $old, 'parts' => [ 'head' => '' ] + $leaf, 'build' => '' ] );
opl_smoke_has( 'Còn thiếu: Ổ đá phía dưới', opl_smoke_notice(), 'Còn ô trống thì chưa vẽ' );
opl_smoke_is( MakeStore::ASK, MakeStore::of( $old )['state'], 'Vẫn chờ' );
opl_smoke_post( 'make_build', [ 'product' => (string) $old, 'parts' => $leaf, 'build' => '4 chấu tròn nhỏ' ] );
opl_smoke_has( 'Sửa một trong hai', opl_smoke_notice(), 'Ghi thêm nói ngược với kiểu đã chọn thì chưa vẽ' );
opl_smoke_post( 'make_build', [ 'product' => (string) $old, 'parts' => $leaf, 'build' => '4 chấu, chốt cánh bướm' ] );
do_action( Scheduler::H_MAKE );
opl_smoke_is( [ true, [], 'la' ], [ false !== strpos( end( $painter->looked ), 'FLAT LEAF PRONGS. Each prong' ) && false !== strpos( end( $painter->looked ), 'DECLARED BY THE SHOP' ), $painter->asked, get_post_meta( $old, Build::META, true )['parts']['prong'] ], 'AI đọc nhầm kiểu chấu thì đọc lại theo khai báo rồi mới vẽ' );
opl_smoke_paint();
$job = MakeStore::of( $old );
opl_smoke_is( [ MakeStore::LOOK, [ 1, 5, 7, 3, 6 ], '' ], [ $job['state'], array_keys( $job['made'] ), $job['why'] ], 'Vẽ đủ năm tấm, chờ xem' );
opl_smoke_is( [ 5, [ AiConfig::IMAGE_MODEL ] ], [ count( $painter->asked ), array_values( array_unique( array_column( $painter->asked, 'model' ) ) ) ], 'Mỗi tấm hỏi AI một lần, đúng model' );
opl_smoke_is( [ [ 'high' ], [ 'opaque' ], false ], [ array_values( array_unique( array_column( $painter->asked, 'quality' ) ) ), array_values( array_unique( array_column( $painter->asked, 'background' ) ) ), isset( $painter->asked[0]['size'] ) ], 'Gửi đúng chất lượng, không gửi cỡ ảnh' );
$words = implode( "\n", array_column( $painter->asked, 'prompt' ) );
opl_smoke_is( [ true, true, false, false ], array_map( static function ( array $one ): bool { return false !== strpos( $one['prompt'], 'RETOUCH THIS PHOTOGRAPH' ); }, [ $painter->asked[0], $painter->asked[2], $painter->asked[3], $painter->asked[4] ] ), 'Góc có ảnh chụp thì chỉnh trên ảnh đó, góc chưa chụp mới vẽ' );
opl_smoke_has( 'Exactly four prongs on each stone.', $painter->asked[4]['prompt'], 'Tấm nào cũng được dặn cấu tạo thật' );
opl_smoke_is( [ $shots[0], 0 ], [ $job['made'][1]['base'], $job['made'][3]['base'] ], 'Ghi lại tấm nào dựng từ ảnh nào' );
opl_smoke_is( [ 5, 0, 5 ], [ substr_count( $words, '- FLAT LEAF PRONGS' ), substr_count( $words, 'round silver dot' ), substr_count( $words, 'is an ENLARGED PART' ) ], 'Tấm nào cũng được dặn đúng kiểu chấu, kèm ảnh cắt sát chấu' );
opl_smoke_has( '4 chấu, chốt cánh bướm', $words, 'AI được dặn số chấu đếm trên hàng thật' );
opl_smoke_is( [ false, false ], [ strpos( $words, 'DUNG-0' ), stripos( $words, 'opalina' ) ], 'Không gửi SKU hay tên shop' );
$html = opl_smoke_page( $page, $main + [ 'item' => (string) $old ] );
opl_smoke_has( 'Bốn chấu mỗi viên.', $html, 'Trang ghi điều AI đọc được trên ảnh chụp' );
opl_smoke_has( 'Chỉnh từ ảnh chụp #' . $shots[0], $html, 'Trang ghi tấm này chỉnh từ ảnh nào' );
opl_smoke_has( 'Ảnh dựng thiếu một chấu', $html, 'Trang ghi điều AI thấy khác' );
opl_smoke_has( 'Đạt, cho model này dựng sản phẩm mới', $html, 'Có nút cho phép model' );
opl_smoke_is( false, opl_smoke_make_tile( $old, 1, $approved[1] )[0], 'Bộ vẽ thử không cất đè được lên bộ đã duyệt' );
$plugin->settings()->update( [ 'ai_image_quality' => 'max' ] );
opl_smoke_post( 'make_redo', [ 'product' => (string) $old, 'slot' => '5', 'word' => '' ] );
opl_smoke_paint();
opl_smoke_is( [ 'max', 'max', [ 1, 3, 6, 7 ] ], [ end( $painter->asked )['quality'], MakeStore::of( $old )['made'][5]['quality'], MakeStore::mixed( MakeStore::of( $old ) ) ], 'Vẽ lại thì theo cài đặt đang dùng' );
opl_smoke_has( 'Tấm 01, 03, 06, 07 do model hoặc chất lượng khác vẽ', opl_smoke_page( $page, $main + [ 'item' => (string) $old ] ), 'Trang nói rõ tấm nào do cài đặt cũ vẽ' );
opl_smoke_post( 'make_trust', [ 'product' => (string) $old ] );
opl_smoke_is( false, MakeStore::trusts( AiConfig::IMAGE_MODEL, 'max' ), 'Bộ vẽ lẫn hai chất lượng thì chưa cho phép model' );
$plugin->settings()->update( [ 'ai_image_quality' => 'high' ] );
opl_smoke_post( 'make_redo', [ 'product' => (string) $old, 'slot' => '5', 'word' => '' ] );
opl_smoke_paint();
opl_smoke_post( 'make_trust', [ 'product' => (string) $old ] );
opl_smoke_is( false, MakeStore::trusts( AiConfig::IMAGE_MODEL, 'max' ), 'Cho phép chất lượng này thì chưa cho phép chất lượng khác' );
opl_smoke_is( [ true, null, $approved[1] ], [ MakeStore::trusts( AiConfig::IMAGE_MODEL, 'high' ), MakeStore::of( $old ), ReadySet::picture( $old, 1 ) ], 'Cho phép model, bộ đã duyệt còn nguyên' );

/* Dựng cho sản phẩm mới. */

opl_smoke_has( 'Cho AI vẽ', opl_smoke_page( $page, $main + [ 'item' => (string) $new ] ), 'Trang dựng bộ ảnh mở được' );
$painter->asked = [];
$painter->next  = [ 'ban', 'trong' ];
$painter->parts = [ 'prong' => 'la', 'head' => 'chum' ] + $painter->parts;
opl_smoke_post( 'make_start', [ 'product' => (string) $new, 'like' => (string) $old ] + $ask );
do_action( Scheduler::H_MAKE );
opl_smoke_is( [ 'Bốn chấu mỗi viên.', [], MakeStore::ASK ], [ MakeStore::of( $new )['piece']['said'][0], $painter->asked, MakeStore::of( $new )['state'] ], 'Đọc ảnh chụp xong thì hỏi cấu tạo' );
opl_smoke_post( 'make_build', [ 'product' => (string) $new, 'parts' => $leaf, 'build' => $ask['build'] ] );
opl_smoke_is( true, isset( MakeStore::of( $new )['piece'] ), 'AI đọc đúng thì không đọc lại' );
do_action( Scheduler::H_MAKE );
opl_smoke_is( [ MakeStore::DRAW, 1 ], [ MakeStore::of( $new )['state'], MakeStore::of( $new )['busy'] ], 'Cổng AI bận thì chờ, không dừng' );
do_action( Scheduler::H_MAKE );
opl_smoke_has( 'đang vẽ lại', MakeStore::of( $new )['why'], 'Tấm sai bị máy phát hiện' );
opl_smoke_paint();
$job = MakeStore::of( $new );
opl_smoke_is( [ MakeStore::LOOK, 7, true ], [ $job['state'], count( $painter->asked ), false !== strpos( $painter->asked[2]['prompt'], 'this was wrong before' ) ], 'Vẽ lại có nói rõ lỗi, rồi đủ năm tấm' );
$first = $job['made'][5]['file'];
opl_smoke_post( 'make_redo', [ 'product' => (string) $new, 'slot' => '5', 'word' => 'chấu to quá' ] );
opl_smoke_paint();
$job = MakeStore::of( $new );
opl_smoke_is( [ MakeStore::LOOK, true, false ], [ $job['state'], false !== strpos( end( $painter->asked )['prompt'], 'chấu to quá' ), file_exists( wp_upload_dir()['basedir'] . '/' . MakeStore::FOLDER . '/' . $first ) ], 'Vẽ lại một tấm theo lời dặn, bỏ tệp cũ' );
$painter->wrong = [ 'Viên trái có năm chấu', '' ];
$count          = count( $painter->asked );
opl_smoke_post( 'make_redo', [ 'product' => (string) $new, 'slot' => '3', 'word' => '', 'base' => (string) $shots[1] ] );
opl_smoke_paint();
$job = MakeStore::of( $new );
opl_smoke_is( [ 2, $shots[1], true, [] ], [ count( $painter->asked ) - $count, $job['made'][3]['base'], false !== strpos( end( $painter->asked )['prompt'], 'CORRECT ONLY THIS: Exactly four prongs.' ), $job['made'][3]['warn'] ], 'Khác hàng thật thì sửa đúng chỗ đó trên tấm vừa vẽ; chọn được ảnh để chỉnh' );
$painter->next = [ 'nhat' ];
$count         = count( $painter->asked );
opl_smoke_post( 'make_redo', [ 'product' => (string) $new, 'slot' => '3', 'word' => '', 'base' => (string) $shots[1] ] );
opl_smoke_paint();
$job  = MakeStore::of( $new );
$last = end( $painter->asked );
opl_smoke_is( [ 2, true, false, [] ], [ count( $painter->asked ) - $count, false !== strpos( $last['prompt'], 'CORRECT ONLY THIS: The main stone is too pale' ), $job['made'][3]['pale'], $job['made'][3]['warn'] ], 'Đá nhạt hơn màu chuẩn thì tự tô lại viên đá' );
$count          = count( $painter->asked ) - 2;
$painter->wrong = [ 'Quay ngược', '' ];
opl_smoke_post( 'make_redo', [ 'product' => (string) $new, 'slot' => '3', 'word' => '', 'base' => (string) $shots[1] ] );
opl_smoke_paint();
$said = end( $painter->asked )['prompt'];
opl_smoke_is( [ 4, false, true ], [ count( $painter->asked ) - $count, false !== strpos( $said, 'CORRECT ONLY THIS' ), false !== strpos( $said, 'this was wrong before: Exactly four prongs.' ) ], 'Quay sai hướng thì chỉnh lại từ ảnh chụp, có nói rõ lỗi' );
$count          = count( $painter->asked ) - 2;
$painter->wrong = array_fill( 0, MakePlan::TRIES, 'Viên trái có năm chấu' );
opl_smoke_post( 'make_redo', [ 'product' => (string) $new, 'slot' => '3', 'word' => '', 'base' => 'new' ] );
opl_smoke_paint();
$job = MakeStore::of( $new );
opl_smoke_is( [ MakeStore::LOOK, 2 + MakePlan::TRIES, 0, [ 'Viên trái có năm chấu' ], 5 ], [ $job['state'], count( $painter->asked ) - $count, $job['made'][3]['base'], $job['made'][3]['warn'], count( glob( wp_upload_dir()['basedir'] . '/' . MakeStore::FOLDER . '/*.png' ) ) ], 'Vẽ hết số lần vẫn sai thì giữ tấm khá nhất, ghi lỗi cho người xem, không để lại tệp thừa' );
opl_smoke_post( 'make_redo', [ 'product' => (string) $new, 'slot' => '3', 'word' => '', 'base' => 'edit' ] );
opl_smoke_has( 'Ghi chỗ cần sửa', opl_smoke_notice(), 'Sửa một chỗ thì phải nói chỗ nào' );
$count = count( $painter->asked );
opl_smoke_post( 'make_redo', [ 'product' => (string) $new, 'slot' => '3', 'word' => 'bỏ chấu thứ năm', 'base' => 'edit' ] );
opl_smoke_paint();
$job = MakeStore::of( $new );
opl_smoke_is( [ 1, true, [], 5 ], [ count( $painter->asked ) - $count, false !== strpos( end( $painter->asked )['prompt'], 'CORRECT ONLY THIS: bỏ chấu thứ năm' ), $job['made'][3]['warn'], count( glob( wp_upload_dir()['basedir'] . '/' . MakeStore::FOLDER . '/*.png' ) ) ], 'Người xem bảo sửa chỗ nào thì chỉ sửa chỗ đó, thay tấm cũ' );
$painter->next = array_fill( 0, MakePlan::TRIES, 'trong' );
opl_smoke_post( 'make_redo', [ 'product' => (string) $new, 'slot' => '3', 'word' => 'chấu nhỏ lại', 'base' => 'edit' ] );
opl_smoke_paint();
$job = MakeStore::of( $new );
opl_smoke_is( [ MakeStore::LOOK, [] ], [ $job['state'], $painter->next ], 'Sửa một chỗ mà lần nào cũng hỏng thì giữ tấm cũ' );
opl_smoke_has( 'đây vẫn là tấm cũ', implode( ' ', $job['made'][3]['warn'] ), 'Tấm cũ được ghi rõ là chưa sửa' );
$html = opl_smoke_page( $page, $main + [ 'item' => (string) $new ] );
opl_smoke_has( 'data-opl-approve', $html, 'Có nút Duyệt' );
preg_match( '~id="opl-make-data">(.*?)</script>~s', $html, $found );
$data = (array) json_decode( $found[1] ?? '', true );
opl_smoke_is( [ 'earring', 3, [ 1, 3, 5, 6, 7 ], $shots[2] ], [ $data['type'] ?? '', $data['ruled'] ?? 0, array_keys( $data['made'] ?? [] ), $data['photos'][0]['id'] ?? 0 ], 'Trang có đủ dữ liệu để đặt logo, chữ và thước' );

/* Duyệt. */

$shown = opl_smoke_gallery( $new );
$no    = opl_smoke_ajax( 'make_done', 'make', [ 'product' => (string) $new ] );
opl_smoke_is( [ false, true ], [ $no['ok'] ?? null, MakeStore::of( $new ) !== null ], 'Thiếu tấm thì chưa xong: ' . ( $no['message'] ?? '' ) );
opl_smoke_is( false, opl_smoke_make_tile( $new, 3, $approved[1] )[0], 'Tấm sai chuẩn không được nhận' );
foreach ( range( 1, 7 ) as $slot ) {
	opl_smoke_is( [ true, '' ], opl_smoke_make_tile( $new, $slot, $approved[ $slot ] ), 'Nhận tấm ' . $slot );
}
$yes = opl_smoke_ajax( 'make_done', 'make', [ 'product' => (string) $new ] );
opl_smoke_is( [ true, '', null ], [ $yes['ok'] ?? null, ReadySet::lacks( ReadySet::all()[ $new ] ?? [] ), MakeStore::of( $new ) ], 'Đủ bộ thì cất xong ' . ( $yes['message'] ?? '' ) );
opl_smoke_is( [ $approved[8], $approved[9] ], [ ReadySet::picture( $new, 8 ), ReadySet::picture( $new, 9 ) ], 'Gói quà và bảo hành lấy nguyên từ bộ đã duyệt' );
opl_smoke_is( [ $shown, 'draft' ], [ opl_smoke_gallery( $new ), get_post_status( $new ) ], 'Website chưa đổi gì' );
opl_smoke_is( [], glob( wp_upload_dir()['basedir'] . '/' . MakeStore::FOLDER . '/*.png' ), 'Không để lại tệp tạm' );
opl_smoke_post( 'decor_apply', [ 'style' => 'chin', 'trio' => '1', 'frames' => '1', 'old' => '0', 'to' => 'woo', 'go' => 'rows', 'rows' => [ (string) $new ] ] );
$web = opl_smoke_decorate( $plugin, $new );
opl_smoke_is( array_map( 'md5', array_values( $approved ) ), opl_smoke_prints( $new ), 'Nút đổi ảnh có sẵn đưa bộ mới lên website ' . $web['error'] );

/* Bỏ giữa chừng. */

ReadySet::forget();
$wpdb->delete( Tables::name( 'decor_sets' ), [ 'style' => ReadySet::STYLE, 'item_id' => $new ] );
ReadySet::forget();
opl_smoke_post( 'make_start', [ 'product' => (string) $new, 'like' => (string) $old ] + $ask );
do_action( Scheduler::H_MAKE );
do_action( Scheduler::H_MAKE );
opl_smoke_is( 1, count( MakeStore::of( $new )['test'] ), 'Có một tấm đang chờ so với ảnh chụp' );
opl_smoke_post( 'make_drop', [ 'product' => (string) $new ] );
opl_smoke_is( 'la', get_post_meta( $new, Build::META, true )['parts']['prong'], 'Dựng lại món đã khai báo thì không hỏi lại cấu tạo' );
opl_smoke_is( [ null, 0, [] ], [ MakeStore::of( $new ), MakeStore::next(), glob( wp_upload_dir()['basedir'] . '/' . MakeStore::FOLDER . '/*.png' ) ], 'Bỏ thì không để lại gì' );

/* Máy chủ ngắt giữa chừng mãi thì dừng, không vẽ tốn lượt. */

$count = count( $painter->asked );
opl_smoke_post( 'make_start', [ 'product' => (string) $new, 'like' => (string) $old ] + $ask );
MakeStore::change( $new, MakeStore::of( $new )['stamp'], static function ( array $now ): array { return [ 'dead' => 3 ] + $now; } );
do_action( Scheduler::H_MAKE );
opl_smoke_is( [ MakeStore::STUCK, 0, 0, $count ], [ MakeStore::of( $new )['state'], MakeStore::of( $new )['dead'], MakeStore::next(), count( $painter->asked ) ], 'Ngắt ba lần liền thì dừng' );
opl_smoke_has( 'ngắt giữa chừng', MakeStore::of( $new )['why'], 'Nói rõ vì sao dừng' );

/* Ảnh tự chọn mà chưa ai xem: có người đeo thì bỏ ra trước khi gửi đi vẽ. */

delete_post_meta( $shots[2], PhotoRole::META );
opl_smoke_post( 'make_start', [ 'product' => (string) $new, 'like' => (string) $old, 'photos' => array_map( 'strval', $shots ) ] + $ask );
foreach ( [ $shots[0], $shots[1] ] as $photo ) {
	delete_post_meta( $photo, PhotoRole::META );
}
do_action( Scheduler::H_MAKE );
do_action( Scheduler::H_MAKE );
opl_smoke_is( [ [ $shots[0], $shots[1] ], PhotoRole::WORN ], [ MakeStore::of( $new )['photos'], PhotoRole::saved( $shots[2] )['role'] ], 'Ảnh có người đeo bị bỏ ra' );

/* Sản phẩm vào thùng rác, rồi xóa hẳn. */

opl_smoke_is( $new, MakeStore::next(), 'Đang chờ vẽ' );
MakeStore::change( $new, MakeStore::of( $new )['stamp'], static function ( array $now ) use ( $new ): array { return [ 'made' => [ 3 => [ 'file' => MakeStore::put( $new, 3, 'thử' ), 'at' => 1 ] ] ] + $now; } );
wp_trash_post( $new );
opl_smoke_is( [ 0, 0 ], [ MakeStore::next(), MakeStore::waiting() ], 'Ở thùng rác thì không vẽ, không báo chờ' );
opl_smoke_has( 'đang ở thùng rác', opl_smoke_page( $page, $main ), 'Danh sách có nút Bỏ cho món ở thùng rác' );
wp_delete_post( $new, true );
opl_smoke_is( [ null, [] ], [ MakeStore::of( $new ), glob( wp_upload_dir()['basedir'] . '/' . MakeStore::FOLDER . '/*.png' ) ], 'Xóa hẳn sản phẩm thì ảnh đang chờ cũng mất' );

/* Bộ mẫu từng dòng. */

$html = opl_smoke_page( $page, $main );
opl_smoke_has( 'Bộ mẫu từng dòng', $html, 'Trang có bảng bộ mẫu từng dòng' );
opl_smoke_has( 'Shop chưa bán món nào', $html, 'Dòng chưa có bộ mẫu được ghi rõ' );

/* Bot Telegram lưu nháp: plugin tự đọc ảnh, rồi chờ người kiểm cấu tạo. */

$count = count( $painter->asked );
$bot   = static function ( string $name, array $more = [] ) use ( $shots, &$made ): int {
	$request = new WP_REST_Request( 'POST', '/wc/v3/products' );
	$request->set_body_params( $more + [ 'name' => $name, 'type' => 'simple', 'status' => 'draft', 'images' => [ [ 'id' => $shots[0] ], [ 'id' => $shots[1] ], [ 'id' => $shots[2] ] ], 'meta_data' => [ [ 'key' => MakeAuto::BOT, 'value' => 'D1' ] ] ] );
	$id     = (int) ( rest_do_request( $request )->get_data()['id'] ?? 0 );
	$made[] = $id;
	return $id;
};
opl_smoke_is( null, MakeStore::of( $bot( 'Bông Tai Nụ Peridot 4 Li', [ 'meta_data' => [] ] ) ), 'Sản phẩm không phải của bot thì không tự nhận' );
$raw = $bot( 'Bông Tai Nụ Peridot 4 Li' );
opl_smoke_is( [ MakeStore::DRAW, 'PER', false ], [ MakeStore::of( $raw )['state'] ?? '', MakeStore::of( $raw )['code'] ?? '', MakeStore::of( $raw )['same'] ?? null ], 'Bot lưu nháp thì plugin tự nhận' );
opl_smoke_paint();
$job = MakeStore::of( $raw );
opl_smoke_is( [ MakeStore::ASK, $count, [ $shots[0], $shots[1] ] ], [ $job['state'], count( $painter->asked ), $job['photos'] ], 'Chỉ đọc ảnh, chưa vẽ, không lấy ảnh có người đeo ' . $job['why'] );
$html = opl_smoke_page( $page, $main + [ 'item' => (string) $raw ] );
opl_smoke_has( 'chỉ khác loại đá', $html, 'Có món cùng dáng thì cho chọn chỉ đổi màu đá' );
opl_smoke_has( 'Kiểm cấu tạo', opl_smoke_page( $page, $main ), 'Danh sách có nút Kiểm cấu tạo' );
opl_smoke_post( 'make_drop', [ 'product' => (string) $raw ] );
$again = new WP_REST_Request( 'PUT', '/wc/v3/products/' . $raw );
$again->set_body_params( [ 'description' => 'Bông tai.' ] );
rest_do_request( $again );
opl_smoke_is( null, MakeStore::of( $raw ), 'Người dùng đã bỏ thì không tự nhận lại' );

remove_filter( 'pre_http_request', [ $painter, 'answer' ], 4 );
$plugin->settings()->update( [ 'ai_enabled' => $ai_on ] );
( new DecorConfig() )->save_strict( false );
delete_option( MakeStore::MODELS );
delete_option( PhotoReader::EYES );
ImageCheck::forget();
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
unset( $fake->items[2091] );
$wpdb->delete( Tables::name( 'decor_sets' ), [ 'style' => ReadySet::STYLE ] );
ReadySet::forget();
