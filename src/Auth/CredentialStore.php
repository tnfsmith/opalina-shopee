<?php
/**
 * Encrypted per-environment credentials: partner id/key and shop tokens.
 *
 * Partner ID/Key may also be defined in wp-config.php:
 *   define( 'OPL_SHOPEE_LIVE_PARTNER_ID', 123456 );
 *   define( 'OPL_SHOPEE_LIVE_PARTNER_KEY', '...' );
 * (SANDBOX instead of LIVE for the sandbox environment.)
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Auth;

use Opalina\ShopeeSync\Api\Environment;
use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CredentialStore {

	const PREFIX = 'opl_shopee_credentials_';

	const FIELDS = [
		'partner_id'         => 0,
		'partner_key'        => '',
		'push_key'           => '',
		'shop_id'            => 0,
		'access_token'       => '',
		'refresh_token'      => '',
		'expires_at'         => 0,
		'refresh_expires_at' => 0,
		'connected_at'       => 0,
		'auth_error'         => '',
		'auth_error_at'      => 0,
	];

	/** @var Vault */
	private $vault;

	public function __construct( ?Vault $vault = null ) {
		$this->vault = $vault ?? new Vault();
	}

	/**
	 * @param bool $fresh Bypass the object cache (used inside locks).
	 * @return array<string,mixed>
	 */
	public function get( string $env, bool $fresh = false ): array {
		$key = self::PREFIX . Environment::check( $env );
		if ( $fresh ) {
			wp_cache_delete( $key, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$raw  = get_option( $key, '' );
		$data = [];
		if ( is_string( $raw ) && '' !== $raw ) {
			try {
				$data = $this->vault->unseal( $raw );
			} catch ( SyncException $e ) {
				$data = [ 'auth_error' => $e->getMessage() ];
			}
		}
		$data = array_merge( self::FIELDS, array_intersect_key( $data, self::FIELDS ) );
		foreach ( [ 'partner_id', 'shop_id', 'expires_at', 'refresh_expires_at', 'connected_at', 'auth_error_at' ] as $int_field ) {
			$data[ $int_field ] = (int) $data[ $int_field ];
		}
		foreach ( [ 'partner_key', 'push_key', 'access_token', 'refresh_token', 'auth_error' ] as $str_field ) {
			$data[ $str_field ] = (string) $data[ $str_field ];
		}
		$constant_id  = self::constant( $env, 'PARTNER_ID' );
		$constant_key = self::constant( $env, 'PARTNER_KEY' );
		if ( null !== $constant_id ) {
			$data['partner_id'] = (int) $constant_id;
		}
		if ( null !== $constant_key ) {
			$data['partner_key'] = (string) $constant_key;
		}
		$constant_push = self::constant( $env, 'PUSH_KEY' );
		if ( null !== $constant_push ) {
			$data['push_key'] = (string) $constant_push;
		}
		return $data;
	}

	/**
	 * @param array<string,mixed> $data Full credential set.
	 * @throws SyncException When the value could not be persisted.
	 */
	public function save( string $env, array $data ): void {
		$key  = self::PREFIX . Environment::check( $env );
		$data = array_intersect_key( array_merge( self::FIELDS, $data ), self::FIELDS );
		if ( null !== self::constant( $env, 'PARTNER_KEY' ) ) {
			$data['partner_key'] = ''; // Khóa nằm trong wp-config.php, không lưu vào DB.
		}
		if ( null !== self::constant( $env, 'PUSH_KEY' ) ) {
			$data['push_key'] = '';
		}
		$sealed = $this->vault->seal( $data );
		update_option( $key, $sealed, false );
		wp_cache_delete( $key, 'options' );
		if ( get_option( $key ) !== $sealed ) {
			throw new SyncException( 'Không lưu được thông tin kết nối vào CSDL.' );
		}
	}

	/**
	 * @param array<string,mixed> $creds Credentials.
	 */
	public static function has_partner( array $creds ): bool {
		return (int) $creds['partner_id'] > 0 && '' !== (string) $creds['partner_key'];
	}

	/**
	 * @param array<string,mixed> $creds Credentials.
	 */
	public static function is_connected( array $creds ): bool {
		return self::has_partner( $creds )
			&& (int) $creds['shop_id'] > 0
			&& '' !== (string) $creds['access_token']
			&& '' !== (string) $creds['refresh_token'];
	}

	/** Keep partner credentials, drop the shop tokens. */
	public function disconnect( string $env ): void {
		$creds = $this->get( $env, true );
		$this->save(
			$env,
			[
				'partner_id'  => $creds['partner_id'],
				'partner_key' => $creds['partner_key'],
				'push_key'    => $creds['push_key'],
			]
		);
	}

	public function forget( string $env ): void {
		delete_option( self::PREFIX . Environment::check( $env ) );
	}

	/**
	 * @return mixed|null
	 */
	public static function constant( string $env, string $name ) {
		$constant = 'OPL_SHOPEE_' . strtoupper( $env ) . '_' . $name;
		return defined( $constant ) && '' !== (string) constant( $constant ) ? constant( $constant ) : null;
	}
}
