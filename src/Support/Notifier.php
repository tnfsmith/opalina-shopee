<?php
/**
 * Persistent admin alerts plus throttled e-mail (at most once a day per type).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

defined( 'ABSPATH' ) || exit;

final class Notifier {

	const OPTION = 'opl_shopee_alerts';

	/** @var Settings */
	private $settings;

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	public function alert( string $type, string $message, bool $email = true ): void {
		$alerts          = $this->all();
		$is_new          = ! isset( $alerts[ $type ] ) || $alerts[ $type ]['message'] !== $message;
		$alerts[ $type ] = [
			'message' => $message,
			'time'    => time(),
		];
		update_option( self::OPTION, $alerts, false );

		$throttle = 'opl_shopee_mail_' . md5( $type );
		if ( $email && ( $is_new || ! get_transient( $throttle ) ) ) {
			set_transient( $throttle, 1, DAY_IN_SECONDS );
			wp_mail(
				$this->settings->notify_email(),
				'[Opalina Shopee Sync] ' . get_bloginfo( 'name' ),
				$message . "\n\n" . admin_url( 'admin.php?page=opl-shopee-settings' )
			);
		}
	}

	public function clear( string $type ): void {
		$alerts = $this->all();
		if ( isset( $alerts[ $type ] ) ) {
			unset( $alerts[ $type ] );
			update_option( self::OPTION, $alerts, false );
		}
	}

	/**
	 * @return array<string,array{message:string,time:int}>
	 */
	public function all(): array {
		$alerts = get_option( self::OPTION, [] );
		return is_array( $alerts ) ? $alerts : [];
	}
}
