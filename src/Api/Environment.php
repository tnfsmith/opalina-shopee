<?php
/**
 * Shopee Open Platform environments (global region, non-China/Brazil).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Api;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Environment {

	const ENVS = [ 'sandbox', 'live' ];

	const API_HOSTS = [
		'sandbox' => 'https://openplatform.sandbox.test-stable.shopee.sg',
		'live'    => 'https://partner.shopeemobile.com',
	];

	const AUTH_HOSTS = [
		'sandbox' => 'https://open.sandbox.test-stable.shopee.com',
		'live'    => 'https://open.shopee.com',
	];

	const LABELS = [
		'sandbox' => 'Sandbox (kiểm thử)',
		'live'    => 'Live (shop thật)',
	];

	/**
	 * @param mixed $env Value to validate.
	 * @throws SyncException When the environment is unknown.
	 */
	public static function check( $env ): string {
		if ( ! is_string( $env ) || ! isset( self::API_HOSTS[ $env ] ) ) {
			throw new SyncException( 'Môi trường Shopee không hợp lệ.' );
		}
		return $env;
	}

	public static function api_host( string $env ): string {
		return self::API_HOSTS[ self::check( $env ) ];
	}

	public static function auth_host( string $env ): string {
		return self::AUTH_HOSTS[ self::check( $env ) ];
	}

	public static function label( string $env ): string {
		return self::LABELS[ $env ] ?? $env;
	}
}
