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
final class Opl_Smoke_Redirect extends Exception {}

function opl_smoke_is( $expected, $actual, string $what ): void {
	if ( $expected !== $actual ) {
		WP_CLI::error( $what . ': cần ' . var_export( $expected, true ) . ', được ' . var_export( $actual, true ) );
	}
	WP_CLI::log( 'ok  ' . $what );
}

/** Press a button of the admin page. */
function opl_smoke_post( string $action, array $post ): void {
	$_POST                = $post;
	$_REQUEST['_wpnonce'] = wp_create_nonce( 'opl_shopee_' . $action );
	try {
		do_action( 'admin_post_opl_shopee_' . $action );
		WP_CLI::error( 'Nút ' . $action . ' không chuyển trang.' );
	} catch ( Opl_Smoke_Redirect $e ) {
		WP_CLI::log( '    ' . $action . ' → ' . $e->getMessage() );
	}
	$_POST = [];
}

function opl_smoke_page( $page, array $get = [] ): string {
	$_GET = $get;
	ob_start();
	$page->render();
	$_GET = [];
	return (string) ob_get_clean();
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
		throw new Opl_Smoke_Redirect( is_array( $notices ) ? end( $notices )['message'] : $url );
	},
	1 // Trước bộ lọc của WP-CLI, vốn in cả backtrace.
);
