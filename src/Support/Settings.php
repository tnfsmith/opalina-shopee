<?php
/**
 * Non-secret plugin settings (secrets live in Auth\CredentialStore).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

use Opalina\ShopeeSync\Accounting\CloseWebhook;
use Opalina\ShopeeSync\Api\Environment;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const OPTION = 'opl_shopee_settings';

	const DEFAULTS = [
		'active_env'               => 'live',
		'sync_paused'              => false,
		'orders_interval'          => 15,
		'products_interval'        => 60,
		'returns_interval'         => 60,
		'escrow_interval'          => 60,
		'notify_email'             => '',
		'buyer_retention_months'   => 0,
		'log_retention_days'       => 30,
		'delete_data_on_uninstall' => false,
		'bot_include_buyer'        => false,
		'close_webhook_url'        => '',
		'close_webhook_on_close'   => false,
		'stock_sync'               => false,
		'stock_buffer'             => 0,
	];

	/** Chu kỳ cho phép (phút). */
	const INTERVALS = [ 5, 10, 15, 30, 60, 120, 360, 720, 1440 ];

	/** @var array<string,mixed>|null */
	private $cache = null;

	/**
	 * @return array<string,mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$saved       = get_option( self::OPTION, [] );
			$saved       = is_array( $saved ) ? array_intersect_key( $saved, self::DEFAULTS ) : [];
			$this->cache = $this->sanitize( array_merge( self::DEFAULTS, $saved ) );
		}
		return $this->cache;
	}

	/**
	 * @return mixed
	 */
	public function get( string $key ) {
		$all = $this->all();
		return $all[ $key ] ?? null;
	}

	/**
	 * @param array<string,mixed> $values Partial settings.
	 * @return array<string,mixed>
	 */
	public function update( array $values ): array {
		$clean = $this->sanitize( array_merge( $this->all(), array_intersect_key( $values, self::DEFAULTS ) ) );
		update_option( self::OPTION, $clean, true );
		$this->cache = $clean;
		return $clean;
	}

	/**
	 * @param array<string,mixed> $v Raw values.
	 * @return array<string,mixed>
	 */
	public function sanitize( array $v ): array {
		$out                = self::DEFAULTS;
		$out['active_env']  = in_array( $v['active_env'] ?? '', Environment::ENVS, true ) ? $v['active_env'] : 'live';
		$out['sync_paused'] = ! empty( $v['sync_paused'] );
		foreach ( [ 'orders_interval', 'products_interval', 'returns_interval', 'escrow_interval' ] as $key ) {
			$minutes     = (int) ( $v[ $key ] ?? self::DEFAULTS[ $key ] );
			$out[ $key ] = in_array( $minutes, self::INTERVALS, true ) ? $minutes : self::DEFAULTS[ $key ];
		}
		$email                           = sanitize_email( (string) ( $v['notify_email'] ?? '' ) );
		$out['notify_email']             = is_email( $email ) ? $email : '';
		$out['buyer_retention_months']   = max( 0, min( 120, (int) ( $v['buyer_retention_months'] ?? 0 ) ) );
		$out['log_retention_days']       = max( 1, min( 365, (int) ( $v['log_retention_days'] ?? 30 ) ) );
		$out['delete_data_on_uninstall'] = ! empty( $v['delete_data_on_uninstall'] );
		$out['bot_include_buyer']        = ! empty( $v['bot_include_buyer'] );
		$out['close_webhook_url']        = CloseWebhook::sanitize_url( $v['close_webhook_url'] ?? '' );
		$out['close_webhook_on_close']   = ! empty( $v['close_webhook_on_close'] );
		$out['stock_sync']               = ! empty( $v['stock_sync'] );
		$out['stock_buffer']             = max( 0, min( 999, (int) ( $v['stock_buffer'] ?? 0 ) ) );
		return $out;
	}

	public function active_env(): string {
		return (string) $this->get( 'active_env' );
	}

	public function notify_email(): string {
		$email = (string) $this->get( 'notify_email' );
		return '' !== $email ? $email : (string) get_option( 'admin_email' );
	}
}
