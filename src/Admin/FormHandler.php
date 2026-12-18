<?php
/**
 * Base of the admin-post.php handlers: permission and nonce check, and the way back to the page.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

abstract class FormHandler {

	/** @var Plugin */
	protected $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	protected function guard( string $action ): void {
		if ( ! Caps::can_manage() ) {
			wp_die( 'Bạn không có quyền thực hiện thao tác này.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		check_admin_referer( $action );
	}

	/** The same check for a call from the page script: the answer is JSON, never a page. */
	protected function ajax_guard( string $action ): void {
		if ( ! Caps::can_manage() ) {
			wp_send_json(
				[
					'ok'      => false,
					'message' => 'Bạn không có quyền thực hiện thao tác này.',
				],
				403
			);
		}
		if ( false === check_ajax_referer( $action, '_wpnonce', false ) ) {
			wp_send_json(
				[
					'ok'      => false,
					'message' => 'Phiên làm việc đã hết hạn. Tải lại trang rồi thử lại.',
				],
				403
			);
		}
	}

	/**
	 * @return never
	 */
	protected function back_to( string $type, string $message, string $url ): void {
		Notice::add( $type, $message );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * @return never
	 */
	protected function back( string $type, string $message, string $page ): void {
		$this->back_to( $type, $message, Html::url( Admin::SLUG . '-' . $page ) );
	}
}
