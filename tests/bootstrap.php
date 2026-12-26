<?php
/**
 * Unit-test bootstrap: minimal WordPress function stubs (no database).
 *
 * @package OpalinaShopeeSync
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'OPL_SHOPEE_VERSION', 'test' );

require dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( $scheme = 'auth' ) {
		return 'test-salt-' . $scheme;
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}
if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() {
		return new DateTimeZone( 'Asia/Ho_Chi_Minh' );
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $timestamp = null, $timezone = null ) {
		$date = new DateTimeImmutable( '@' . ( $timestamp ?? time() ) );
		return $date->setTimezone( $timezone ?? wp_timezone() )->format( $format );
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $number, $decimals = 0 ) {
		return number_format( (float) $number, $decimals, ',', '.' );
	}
}
if ( ! function_exists( 'wp_check_invalid_utf8' ) ) {
	function wp_check_invalid_utf8( $text, $strip = false ) {
		return mb_check_encoding( (string) $text, 'UTF-8' ) ? (string) $text : '';
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default_value = false ) {
		return $GLOBALS['opl_test_options'][ $name ] ?? $default_value;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['opl_test_options'][ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		unset( $GLOBALS['opl_test_options'][ $name ] );
		return true;
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( (int) $value );
	}
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( (string) $text ) ) );
	}
	function sanitize_textarea_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
	function wp_kses_post( $text ) {
		return (string) $text;
	}
	function update_post_meta( $post_id, $key, $value ) {
		$GLOBALS['opl_test_meta'][ $post_id ][ $key ] = $value;
		return true;
	}
	function delete_post_meta( $post_id, $key ) {
		unset( $GLOBALS['opl_test_meta'][ $post_id ][ $key ] );
		return true;
	}
	function add_post_meta( $post_id, $key, $value ) {
		$GLOBALS['opl_test_meta'][ $post_id ][ $key . '[]' ][] = $value;
		return true;
	}
	function get_post_meta( $post_id, $key, $single = false ) {
		$meta = $GLOBALS['opl_test_meta'][ $post_id ] ?? [];
		return $single ? ( $meta[ $key ] ?? '' ) : ( $meta[ $key . '[]' ] ?? ( isset( $meta[ $key ] ) ? [ $meta[ $key ] ] : [] ) );
	}
	function get_posts( $args = [] ) {
		return [];
	}
}
if ( ! function_exists( 'wp_slash' ) ) {
	/** update_post_meta() của test không gỡ dấu gạch, nên ở đây cũng không thêm. */
	function wp_slash( $value ) {
		return $value;
	}
	function wp_basename( $path ) {
		return basename( $path );
	}
	function wp_rand( $min = 0, $max = 0 ) {
		return random_int( $min, $max );
	}
	function wp_generate_uuid4() {
		return '00000000-0000-4000-8000-000000000000';
	}
	function rest_url( $path = '' ) {
		return 'https://example.com/wp-json/' . $path;
	}
	function wp_safe_remote_get( $url, $args = [] ) {
		return wp_remote_get( $url, $args );
	}
}
if ( ! function_exists( 'wc_get_product' ) ) {
	function wc_get_product( $id = 0 ) {
		return false;
	}
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! function_exists( 'do_action' ) ) {
	/**
	 * Ghi lại hook được phát để test kiểm tra.
	 *
	 * @param mixed ...$args Tham số của hook.
	 */
	function do_action( $hook_name, ...$args ) {
		$GLOBALS['opl_test_actions'][] = [ $hook_name, $args ];
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- stub của test.
	}
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) {
		return true;
	}
}
if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ) {
		return trim( (string) $email );
	}
}
if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return filter_var( $email, FILTER_VALIDATE_EMAIL );
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return false;
	}
}
if ( ! function_exists( 'get_attached_file' ) ) {
	/** Files of the media library: $GLOBALS['opl_test_files'][ id ] = [ used, first ]. */
	function get_attached_file( $id ) {
		return $GLOBALS['opl_test_files'][ $id ][0] ?? false;
	}
	function wp_get_original_image_path( $id ) {
		return $GLOBALS['opl_test_files'][ $id ][1] ?? get_attached_file( $id );
	}
	function wp_raise_memory_limit( $context = 'admin' ) {
		return false;
	}
}
if ( ! function_exists( 'wp_remote_post' ) ) {
	/** Ghi lại yêu cầu HTTP thay vì gửi. */
	function wp_remote_post( $url, $args = [] ) {
		$GLOBALS['opl_test_http'][] = [ $url, $args ];
		return [ 'response' => [ 'code' => 200 ] ];
	}
}
if ( ! function_exists( 'wp_remote_request' ) ) {
	/** Trả lời soạn sẵn: $GLOBALS['opl_test_request'] là hàm nhận URL và yêu cầu, trả về [ mã HTTP, nội dung ]. */
	function wp_remote_request( $url, $args = [] ) {
		$answer = $GLOBALS['opl_test_request']( $url, $args );
		return [
			'response' => [ 'code' => $answer[0] ],
			'body'     => $answer[1],
		];
	}
}
if ( ! function_exists( 'remove_accents' ) ) {
	function remove_accents( $text ) {
		return strtr( $text, [ 'Ẫ' => 'A', 'ẫ' => 'a', 'ặ' => 'a', 'â' => 'a', 'ấ' => 'a', 'ọ' => 'o', 'Đ' => 'D', 'đ' => 'd', 'ạ' => 'a' ] );
	}
	function sanitize_title( $text ) {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $text ) ), '-' );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return $response['response']['code'];
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $name ) {
		return $GLOBALS['opl_test_options'][ '_transient_' . $name ] ?? false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $name, $value, $expiration = 0 ) {
		$GLOBALS['opl_test_options'][ '_transient_' . $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'get_site_transient' ) ) {
	function get_site_transient( $name ) {
		return get_transient( 'site_' . $name );
	}
	function set_site_transient( $name, $value, $expiration = 0 ) {
		return set_transient( 'site_' . $name, $value, $expiration );
	}
}
if ( ! function_exists( 'wp_remote_get' ) ) {
	/** Trả lời soạn sẵn: $GLOBALS['opl_test_get'] = [ mã HTTP, nội dung ], hoặc hàm nhận URL và trả về như vậy. */
	function wp_remote_get( $url, $args = [] ) {
		$GLOBALS['opl_test_http'][] = [ $url, $args ];
		$answer                     = $GLOBALS['opl_test_get'];
		$answer                     = $answer instanceof Closure ? $answer( $url ) : $answer;
		return [
			'response' => [ 'code' => $answer[0] ],
			'body'     => $answer[1],
		];
	}
	function wp_remote_retrieve_body( $response ) {
		return $response['body'];
	}
}
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $message ) {
		$GLOBALS['opl_test_mail'][] = $message;
		return true;
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $show = '' ) {
		return 'Test';
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.com/wp-admin/' . $path;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/** Không chờ giữa hai lần hỏi API quảng cáo khi chạy thử. */
	function apply_filters( $hook_name, $value, ...$args ) {
		return 'opl_shopee_ads_gap' === $hook_name ? 0 : $value;
	}
}
