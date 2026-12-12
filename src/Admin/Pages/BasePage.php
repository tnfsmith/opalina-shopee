<?php
/**
 * Shared page helpers.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

abstract class BasePage {

	/** @var Plugin */
	protected $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	abstract public function render(): void;

	protected function queries(): Queries {
		return new Queries( $this->plugin->report_shop_id() );
	}

	protected function guard( string $cap = Caps::VIEW_REPORTS ): void {
		if ( ! current_user_can( $cap ) ) {
			wp_die( 'Bạn không có quyền xem trang này.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
	}

	/** Shown when no shop has ever been synced. */
	protected function empty_state(): bool {
		if ( $this->plugin->report_shop_id() > 0 ) {
			return false;
		}
		echo '<div class="opl-empty"><h2>Chưa có dữ liệu Shopee</h2><p>';
		if ( Caps::can_manage() ) {
			echo 'Vào <a href="' . esc_url( Html::url( 'opl-shopee-settings' ) ) . '">Cài đặt</a> để nhập Partner ID/Key và kết nối shop.';
		} else {
			echo 'Quản trị viên cần kết nối shop Shopee trước.';
		}
		echo '</p></div>';
		return true;
	}

	/**
	 * @param array{from:string,to:string} $range Range.
	 * @param string[]                     $types Export types.
	 */
	protected function export_links( array $range, array $types ): void {
		$labels = [
			'orders'      => 'Đơn hàng',
			'order_items' => 'Sản phẩm trong đơn',
			'finance'     => 'Tài chính',
			'products'    => 'Sản phẩm',
			'returns'     => 'Trả hàng',
		];
		echo '<p class="opl-export">Xuất CSV: ';
		foreach ( $types as $type ) {
			echo '<a class="button button-small" href="' . esc_url( \Opalina\ShopeeSync\Admin\Actions::export_url( $type, $range['from'], $range['to'] ) ) . '">' . esc_html( $labels[ $type ] ) . '</a> ';
			if ( Caps::can_view_buyer() && in_array( $type, [ 'orders', 'returns' ], true ) ) {
				echo '<a class="button button-small" href="' . esc_url( \Opalina\ShopeeSync\Admin\Actions::export_url( $type, $range['from'], $range['to'], true ) ) . '">' . esc_html( $labels[ $type ] ) . ' + người mua</a> ';
			}
		}
		echo '</p>';
	}
}
