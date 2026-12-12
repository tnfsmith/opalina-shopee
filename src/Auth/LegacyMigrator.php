<?php
/**
 * One-time import of the credentials saved by the old "Opalina Shopee Reports"
 * snippet (options opl_sr_sandbox / opl_sr_live), so the shop does not need to
 * be re-authorized. The old options are left untouched.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Auth;

use Opalina\ShopeeSync\Api\Environment;
use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class LegacyMigrator {

	const DONE_OPTION = 'opl_shopee_legacy_migrated';

	/**
	 * @return string[] Environments imported.
	 */
	public static function run( bool $force = false ): array {
		if ( ! $force && get_option( self::DONE_OPTION ) ) {
			return [];
		}
		$store    = new CredentialStore();
		$legacy   = Vault::legacy();
		$imported = [];
		foreach ( Environment::ENVS as $env ) {
			$raw = get_option( 'opl_sr_' . $env, '' );
			if ( ! is_string( $raw ) || '' === $raw ) {
				continue;
			}
			$current = $store->get( $env, true );
			if ( CredentialStore::has_partner( $current ) ) {
				continue; // Đã cấu hình trong plugin: không ghi đè.
			}
			try {
				$old = $legacy->unseal( $raw );
			} catch ( SyncException $e ) {
				continue;
			}
			$data = [
				'partner_id'  => (int) ( $old['partner_id'] ?? 0 ),
				'partner_key' => is_string( $old['partner_key'] ?? null ) ? $old['partner_key'] : '',
			];
			if ( $data['partner_id'] < 1 || '' === $data['partner_key'] ) {
				continue;
			}
			if ( ! empty( $old['access_token'] ) && ! empty( $old['refresh_token'] ) && (int) ( $old['shop_id'] ?? 0 ) > 0 ) {
				$data += [
					'shop_id'            => (int) $old['shop_id'],
					'access_token'       => (string) $old['access_token'],
					'refresh_token'      => (string) $old['refresh_token'],
					'expires_at'         => (int) ( $old['expires_at'] ?? 0 ),
					'refresh_expires_at' => time() + 7 * DAY_IN_SECONDS,
					'connected_at'       => time(),
				];
			}
			try {
				$store->save( $env, $data );
				$imported[] = $env;
			} catch ( SyncException $e ) {
				continue;
			}
		}
		update_option( self::DONE_OPTION, time(), false );
		if ( $imported ) {
			$settings = new Settings();
			if ( ! in_array( $settings->active_env(), $imported, true ) ) {
				$settings->update( [ 'active_env' => $imported[0] ] );
			}
			$shop = Plugin::instance()->connected_shop();
			if ( $shop && ! get_option( Plugin::REPORT_SHOP_OPTION ) ) {
				update_option( Plugin::REPORT_SHOP_OPTION, $shop['shop_id'], false );
			}
		}
		return $imported;
	}
}
