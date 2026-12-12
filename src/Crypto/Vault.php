<?php
/**
 * Authenticated encryption (AES-256-GCM) for credentials at rest.
 *
 * The key is derived from the WordPress auth salts, or from the constant
 * OPL_SHOPEE_ENCRYPTION_KEY when defined in wp-config.php (recommended if the
 * salts may be rotated). Vault::legacy() reads the data stored by the old
 * "Opalina Shopee Reports" snippet, which used the same scheme.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Crypto;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Vault {

	const CIPHER = 'aes-256-gcm';

	/** @var string */
	private $context;

	/** @var string */
	private $aad;

	/** @var bool */
	private $allow_constant;

	public function __construct( string $context = 'opalina-shopee-sync-v1', string $aad = 'opl-ss-v1', bool $allow_constant = true ) {
		$this->context        = $context;
		$this->aad            = $aad;
		$this->allow_constant = $allow_constant;
	}

	public static function legacy(): self {
		return new self( 'opalina-shopee-reports-v1', 'opl-sr-v1', false );
	}

	/**
	 * @param array<string,mixed> $value Data to encrypt.
	 * @throws SyncException When OpenSSL is unavailable or encryption fails.
	 */
	public function seal( array $value ): string {
		self::require_openssl();
		$iv     = random_bytes( 12 );
		$tag    = '';
		$plain  = (string) wp_json_encode( $value );
		$cipher = openssl_encrypt( $plain, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, $iv, $tag, $this->aad );
		if ( false === $cipher ) {
			throw new SyncException( 'Không mã hóa được dữ liệu cấu hình.' );
		}
		return base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext storage.
	}

	/**
	 * @return array<string,mixed>
	 * @throws SyncException When the data cannot be decrypted.
	 */
	public function unseal( string $sealed ): array {
		self::require_openssl();
		$raw = base64_decode( $sealed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary ciphertext storage.
		if ( false === $raw || strlen( $raw ) < 29 ) {
			throw new SyncException( 'Dữ liệu cấu hình đã mã hóa không hợp lệ.' );
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), self::CIPHER, $this->key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), $this->aad );
		if ( false === $plain ) {
			throw new SyncException( 'Không giải mã được cấu hình. Nếu WordPress đã đổi salt, hãy nhập lại Partner Key và kết nối lại shop.' );
		}
		$data = json_decode( $plain, true );
		if ( ! is_array( $data ) ) {
			throw new SyncException( 'Dữ liệu cấu hình sau giải mã không hợp lệ.' );
		}
		return $data;
	}

	private function key(): string {
		if ( $this->allow_constant && defined( 'OPL_SHOPEE_ENCRYPTION_KEY' ) && '' !== (string) OPL_SHOPEE_ENCRYPTION_KEY ) {
			return hash( 'sha256', OPL_SHOPEE_ENCRYPTION_KEY . '|' . $this->context, true );
		}
		return hash( 'sha256', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ) . $this->context, true );
	}

	private static function require_openssl(): void {
		if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			throw new SyncException( 'Máy chủ cần PHP OpenSSL (AES-256-GCM) để mã hóa khóa Shopee.' );
		}
	}
}
