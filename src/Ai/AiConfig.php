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

	/** Máy chủ trên chính máy này: được dùng http vì khóa không đi ra mạng. */
	const LOOPBACK = [ 'localhost', '127.0.0.1', '[::1]' ];

	/** @var Settings */
	private $settings;

	/** @var Vault */
	private $vault;

	public function __construct( Settings $settings, ?Vault $vault = null ) {
		$this->settings = $settings;
		$this->vault    = $vault ?? new Vault( 'opalina-shopee-ai-v1', 'opl-ai-v1' );
	}

	/**
	 * Base address ending in /v1, whatever form it was typed in. An address the key may not be sent to becomes the
	 * default one.
	 *
	 * @param mixed $url Address.
	 */
	public static function sanitize_url( $url ): string {
		$url    = trim( is_scalar( $url ) ? (string) $url : '' );
		$url    = (string) preg_replace( '#/(?:chat/completions|models)?/*$#i', '', $url );
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$valid  = '' !== $host && strlen( $url ) <= 300 && ! preg_match( '/[\s"\'<>?#@]/', $url );
		if ( ! $valid || ! ( 'https' === $scheme || ( 'http' === $scheme && in_array( $host, self::LOOPBACK, true ) ) ) ) {
			return self::DEFAULT_URL;
		}
		return '' === trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) ? $url . '/v1' : $url;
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

	/** Can the AI buttons be used? */
	public function ready(): bool {
		return $this->enabled() && '' !== $this->model() && '' !== $this->key();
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
		if ( '' === $key ) {
			throw new SyncException( 'Chưa có khóa AI. Vào Shopee Sync → Cấu hình AI để nhập.' );
		}
		return new AiClient( $this->url(), $key, $this->model() );
	}
}
