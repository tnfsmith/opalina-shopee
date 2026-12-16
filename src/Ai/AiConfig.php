<?php
/**
 * Connection to the shop's own AI gateway (9Router, Hermes or anything that speaks the OpenAI API). The key is
 * encrypted in the database, or comes from wp-config.php:
 *   define( 'OPL_SHOPEE_AI_KEY', '...' );
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class AiConfig {

	const DEFAULT_URL = 'https://9router.aivnd.com/v1';

	const KEY_OPTION = 'opl_shopee_ai_key';

	/** Máy chủ trên chính máy này: luôn được dùng http vì khóa không đi ra mạng. */
	const LOOPBACK = [ 'localhost', '127.0.0.1', '[::1]' ];

	/** Dải IP nội bộ (RFC 1918 và loopback). Không có 169.254.x: đó là nơi các máy chủ đám mây để lộ khóa của chúng. */
	const LAN_IP = '/^(?:10\.|127\.|192\.168\.|172\.(?:1[6-9]|2\d|3[01])\.)/';

	/** Tên máy chỉ có trong mạng nội bộ: "dell-t7910", "may-chu.local". */
	const LAN_NAME = '/^[a-z][a-z0-9-]*(?:(?:\.[a-z0-9-]+)*\.(?:local|lan|internal|home\.arpa))?$/';

	/** @var Settings */
	private $settings;

	/** @var Vault */
	private $vault;

	public function __construct( Settings $settings, ?Vault $vault = null ) {
		$this->settings = $settings;
		$this->vault    = $vault ?? new Vault( 'opalina-shopee-ai-v1', 'opl-ai-v1' );
	}

	/**
	 * Is this machine inside the local network? Only addresses written as private IPs or local names count, so a key
	 * can never travel over the Internet unencrypted.
	 */
	public static function is_lan( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( in_array( $host, self::LOOPBACK, true ) ) {
			return true;
		}
		$ip = trim( $host, '[]' );
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return 1 === preg_match( self::LAN_IP, $ip );
		}
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return 1 === preg_match( '/^f[cd]/', $ip );
		}
		return 1 === preg_match( self::LAN_NAME, $host );
	}

	/**
	 * Base address ending in /v1, whatever form it was typed in.
	 *
	 * @param mixed $url Address.
	 * @param bool  $lan The owner allows plain http inside the local network.
	 * @return string '' when the key may not be sent there.
	 */
	public static function normalize( $url, bool $lan ): string {
		$url    = trim( is_scalar( $url ) ? (string) $url : '' );
		$url    = (string) preg_replace( '#/(?:chat/completions|models)?/*$#i', '', $url );
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || strlen( $url ) > 300 || preg_match( '/[\s"\'<>?#@]/', $url ) ) {
			return '';
		}
		if ( 'https' !== $scheme && ! ( 'http' === $scheme && ( in_array( $host, self::LOOPBACK, true ) || ( $lan && self::is_lan( $url ) ) ) ) ) {
			return '';
		}
		return '' === trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) ? $url . '/v1' : $url;
	}

	/**
	 * Address for the settings: one that is not usable becomes the default one.
	 *
	 * @param mixed $url Address.
	 */
	public static function sanitize_url( $url, bool $lan = false ): string {
		$clean = self::normalize( $url, $lan );
		return '' !== $clean ? $clean : self::DEFAULT_URL;
	}

	/** Why a typed address cannot be saved ('' when it can). */
	public static function problem( string $url, bool $lan ): string {
		if ( '' === trim( $url ) || '' !== self::normalize( $url, $lan ) ) {
			return '';
		}
		if ( '' !== self::normalize( $url, true ) ) {
			return 'Chưa lưu: đây là địa chỉ http trong mạng LAN. Đánh dấu ô "Cho phép gọi trong mạng LAN", nhập lại rồi lưu.';
		}
		if ( 'http' === strtolower( (string) wp_parse_url( trim( $url ), PHP_URL_SCHEME ) ) ) {
			return 'Chưa lưu: địa chỉ ngoài Internet phải dùng https://, vì http:// làm lộ khóa API. http:// chỉ dùng cho địa chỉ trong mạng LAN.';
		}
		return 'Chưa lưu: địa chỉ AI không hợp lệ. Ví dụ đúng: https://ten-mien/v1 hoặc http://192.168.1.201:20128/v1.';
	}

	public function enabled(): bool {
		return (bool) $this->settings->get( 'ai_enabled' );
	}

	public function url(): string {
		return (string) $this->settings->get( 'ai_url' );
	}

	public function model(): string {
		return (string) $this->settings->get( 'ai_model' );
	}

	public function lan_allowed(): bool {
		return (bool) $this->settings->get( 'ai_lan' );
	}

	/** The owner allows the local network, and the gateway is there. */
	public function in_lan(): bool {
		return $this->lan_allowed() && self::is_lan( $this->url() );
	}

	/** Can the AI buttons be used? A gateway in the local network may work without a key. */
	public function ready(): bool {
		return $this->enabled() && '' !== $this->model() && ( '' !== $this->key() || $this->in_lan() );
	}

	public static function key_in_config(): bool {
		return defined( 'OPL_SHOPEE_AI_KEY' ) && '' !== trim( (string) constant( 'OPL_SHOPEE_AI_KEY' ) );
	}

	/** '' when there is none, or when it can no longer be decrypted. */
	public function key(): string {
		if ( self::key_in_config() ) {
			return trim( (string) constant( 'OPL_SHOPEE_AI_KEY' ) );
		}
		$sealed = get_option( self::KEY_OPTION, '' );
		if ( ! is_string( $sealed ) || '' === $sealed ) {
			return '';
		}
		try {
			return (string) ( $this->vault->unseal( $sealed )['key'] ?? '' );
		} catch ( SyncException $e ) {
			return '';
		}
	}

	/**
	 * @param string $key New key, '' = forget it.
	 * @throws SyncException When the key is not usable.
	 */
	public function save_key( string $key ): void {
		$key = trim( $key );
		if ( '' === $key ) {
			delete_option( self::KEY_OPTION );
			return;
		}
		if ( strlen( $key ) > 500 || ! preg_match( '/^[\x21-\x7E]+$/', $key ) ) {
			throw new SyncException( 'Khóa AI không hợp lệ (chỉ gồm ký tự in được, không có khoảng trắng).' );
		}
		update_option( self::KEY_OPTION, $this->vault->seal( [ 'key' => $key ] ), false );
	}

	/**
	 * @throws SyncException When the connection is not set up.
	 */
	public function client(): AiClient {
		$key = $this->key();
		if ( '' === $key && ! $this->in_lan() ) {
			throw new SyncException( 'Chưa có khóa AI. Vào Shopee Sync → Cấu hình AI để nhập.' );
		}
		return new AiClient( $this->url(), $key, $this->model(), null, $this->in_lan() );
	}
}
