<?php
/**
 * Shared by the smoke tests: assertions, pressing buttons, rendering pages, turning PHP warnings of the plugin into
 * failures.
 *
 * @package OpalinaShopeeSync
 */

if ( 'opl-smoke' !== DB_NAME ) {
	WP_CLI::error( 'Chỉ chạy trên CSDL thử tên "opl-smoke".' );
}

/** Thay cho exit sau wp_safe_redirect(). */
final class Opl_Smoke_Redirect extends Exception {

	/** @var string Trang sẽ mở. */
	public $url = '';
}

/** A wrong result does not stop the test, so one run shows every wrong thing; opl_smoke_done() fails at the end. */
function opl_smoke_is( $expected, $actual, string $what ): void {
	if ( $expected === $actual ) {
		WP_CLI::log( 'ok  ' . $what );
		return;
	}
	$GLOBALS['opl_smoke_wrong'][] = $what;
	WP_CLI::warning( 'SAI ' . $what . ': cần ' . var_export( $expected, true ) . ', được ' . var_export( $actual, true ) );
	if ( count( $GLOBALS['opl_smoke_wrong'] ) >= 25 ) {
		WP_CLI::error( 'Quá nhiều chỗ sai, dừng bài thử.' );
	}
}

/** The page says this. */
function opl_smoke_has( string $needle, string $html, string $what ): void {
	opl_smoke_is( true, false !== strpos( $html, $needle ), $what );
}

/** The last line of every smoke test. */
function opl_smoke_done( string $message ): void {
	$wrong = (array) ( $GLOBALS['opl_smoke_wrong'] ?? [] );
	if ( $wrong ) {
		WP_CLI::error( count( $wrong ) . ' chỗ sai: ' . implode( '; ', $wrong ) );
	}
	WP_CLI::success( $message );
}

/** Press a button of the admin page, maybe while looking at the address $from; returns where it leads. */
function opl_smoke_post( string $action, array $post, string $from = '' ): string {
	$to                           = '';
	$_POST                        = $post;
	$_REQUEST['_wpnonce']         = wp_create_nonce( 'opl_shopee_' . $action );
	$_REQUEST['_wp_http_referer'] = $from;
	try {
		do_action( 'admin_post_opl_shopee_' . $action );
		WP_CLI::error( 'Nút ' . $action . ' không chuyển trang.' );
	} catch ( Opl_Smoke_Redirect $e ) {
		$to = $e->url;
		WP_CLI::log( '    ' . $action . ' → ' . $e->getMessage() );
	}
	$_POST = [];
	unset( $_REQUEST['_wp_http_referer'] );
	return $to;
}

/** The message the last button left for the next page. */
function opl_smoke_notice(): string {
	$notices = get_transient( 'opl_shopee_notice_' . get_current_user_id() );
	return is_array( $notices ) && $notices ? (string) end( $notices )['message'] : '';
}

/** Press a button that answers with JSON (admin-ajax.php). */
function opl_smoke_ajax( string $action, string $nonce, array $post ): array {
	$_POST                = $post;
	$_REQUEST['_wpnonce'] = wp_create_nonce( 'opl_shopee_' . $nonce );
	$die                  = static function () {
		return static function () {
			throw new Opl_Smoke_Redirect( 'json' );
		};
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $die );
	ob_start();
	try {
		do_action( 'wp_ajax_opl_shopee_' . $action );
	} catch ( Opl_Smoke_Redirect $e ) {
		unset( $e );
	}
	$json = (string) ob_get_clean();
	remove_filter( 'wp_doing_ajax', '__return_true' );
	remove_filter( 'wp_die_ajax_handler', $die );
	$_POST = [];
	return (array) json_decode( $json, true );
}

function opl_smoke_page( $page, array $get = [] ): string {
	$_GET = $get;
	ob_start();
	$page->render();
	$_GET = [];
	$html = (string) ob_get_clean();
	opl_smoke_keep( $page, $get, $html );
	opl_smoke_balanced( $html, get_class( $page ) . ' ' . wp_json_encode( $get ) );
	return $html;
}

/**
 * Every block the page opens it closes, in order. A wrong closing tag ends WordPress's own wrappers early and puts
 * the admin footer in the middle of the page.
 */
function opl_smoke_balanced( string $html, string $what ): void {
	$html  = (string) preg_replace( '#<(script|style|textarea)\b.*?</\1>#is', '', $html );
	$stack = [];
	preg_match_all( '#<(/?)(div|details|summary|table|thead|tbody|tr|td|th|ul|ol|li|section|form|p|h2|h3|span|a)\b[^>]*>#i', $html, $tags, PREG_SET_ORDER );
	foreach ( $tags as $tag ) {
		$name = strtolower( $tag[2] );
		if ( '' === $tag[1] ) {
			$stack[] = $name;
			continue;
		}
		$open = array_pop( $stack );
		if ( $open !== $name ) {
			WP_CLI::error( 'Thẻ HTML lệch ở ' . $what . ': mở <' . $open . '> nhưng đóng </' . $name . '>.' );
		}
	}
	if ( $stack ) {
		WP_CLI::error( 'Thẻ HTML chưa đóng ở ' . $what . ': <' . implode( '> <', array_slice( $stack, -5 ) ) . '>.' );
	}
}

/** Keep the page as a file, to look at it in a browser (CI uploads them as "trang-quan-tri"). */
function opl_smoke_keep( $page, array $get, string $html ): void {
	static $number = 0;
	$folder = (string) getenv( 'OPL_SMOKE_PAGES' );
	if ( '' === $folder ) {
		return;
	}
	$name = sprintf( '%s-%03d-%s.html', basename( $_SERVER['argv'][2] ?? 'trang', '.php' ), ++$number, sanitize_title( substr( strrchr( get_class( $page ), '\\' ), 1 ) . '-' . implode( '-', array_map( 'strval', $get ) ) ) );
	$head = '<style>:root{--wp-admin-theme-color:#3858e9}</style>'; // Trang thật có biến này trong một tệp riêng của WordPress.
	foreach ( [ 'wp-includes/css/dashicons.css', 'wp-includes/css/buttons.css', 'wp-admin/css/common.css', 'wp-admin/css/forms.css', 'wp-admin/css/list-tables.css', 'wp-admin/css/edit.css', 'plugin/admin.css', 'plugin/decor.css' ] as $css ) {
		$head .= '<link rel="stylesheet" href="' . $css . '">';
	}
	// Ảnh của website và của Shopee giả được chép vào hai thư mục bên cạnh, xem opl_smoke_keep_pictures().
	$html = str_replace( [ content_url( 'uploads/' ), 'https://cf.shopee.vn/file/', OPL_SHOPEE_URL . 'assets/' ], [ 'uploads/', 'shopee/', 'plugin/' ], $html );
	$html = (string) preg_replace( '~https://c{32}\.r2\.cloudflarestorage\.com/kho-thu/([^?"]+)\?(?:(?!&quot;)[^"])*~', 'kho/$1', $html );
	file_put_contents( $folder . '/' . $name, '<!DOCTYPE html><html><head><meta charset="utf-8">' . $head . '</head><body class="wp-admin wp-core-ui"><div id="wpbody-content" style="padding:10px 20px">' . $html . '</div><script src="plugin/admin.js"></script><script src="plugin/decor.js"></script></body></html>' );
}

/**
 * The pictures the kept pages show.
 *
 * @param array<string,string> $files  Files of the fake picture server, id => bytes.
 * @param array<string,string> $bucket Files of the fake bucket, path => bytes.
 */
function opl_smoke_keep_pictures( array $files, array $bucket ): void {
	$folder = (string) getenv( 'OPL_SMOKE_PAGES' );
	if ( '' === $folder ) {
		return;
	}
	wp_mkdir_p( $folder . '/shopee' );
	foreach ( $files as $id => $bytes ) {
		file_put_contents( $folder . '/shopee/' . $id, $bytes );
	}
	foreach ( $bucket as $path => $bytes ) {
		wp_mkdir_p( dirname( $folder . '/kho/' . $path ) );
		file_put_contents( $folder . '/kho/' . $path, $bytes );
	}
	exec( 'cp -r ' . escapeshellarg( wp_upload_dir()['basedir'] ) . ' ' . escapeshellarg( $folder . '/uploads' ) );
}

/** Nothing may be left in the plugin's log, and no query may have failed. */
function opl_smoke_no_errors(): void {
	global $wpdb, $EZSQL_ERROR;
	$prefix = $wpdb->prefix . 'opl_shopee_';
	opl_smoke_is( null, $wpdb->get_var( "SELECT CONCAT(channel, ': ', message) FROM {$prefix}log WHERE level = 'error' LIMIT 1" ), 'Nhật ký không có lỗi' );
	$errors = array_filter(
		(array) $EZSQL_ERROR,
		static function ( $error ) {
			return 0 !== strpos( $error['query'], 'DESCRIBE ' ); // dbDelta hỏi cấu trúc bảng trước khi tạo.
		}
	);
	opl_smoke_is( [], array_column( $errors, 'error_str' ), 'Không có lỗi SQL' );
}

set_error_handler(
	static function ( $level, $message, $file, $line ) {
		if ( false !== strpos( $file, 'opalina-shopee-sync' ) ) {
			throw new ErrorException( $message, 0, $level, $file, $line );
		}
		return false;
	}
);
add_filter(
	'wp_redirect',
	static function ( $url ) {
		$notices = get_transient( 'opl_shopee_notice_' . get_current_user_id() );
		$stop    = new Opl_Smoke_Redirect( is_array( $notices ) ? end( $notices )['message'] : $url );

		$stop->url = (string) $url;
		throw $stop;
	},
	1 // Trước bộ lọc của WP-CLI, vốn in cả backtrace.
);
add_filter( 'opl_shopee_ads_gap', '__return_zero' ); // Không chờ giữa hai lần hỏi API quảng cáo giả.
