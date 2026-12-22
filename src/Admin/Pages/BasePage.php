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
	 * The price list button: basic by default, everything about the products when the box is ticked.
	 *
	 * @param array{from:string,to:string} $range Days of the units sold in the full list.
	 */
	protected function price_list_form( array $range ): void {
		Html::form_start( 'opl_shopee_price_list', 'opl-pricelist' );
		echo '<input type="hidden" name="from" value="' . esc_attr( $range['from'] ) . '"><input type="hidden" name="to" value="' . esc_attr( $range['to'] ) . '">';
		submit_button( 'Xuất bảng giá', 'primary', '', false, [ 'title' => 'Tải file Excel bảng giá mọi sản phẩm đang có trên Shopee' ] );
		echo ' <label><input type="checkbox" name="full" value="1"> Nâng cao: kèm mọi thông tin sản phẩm trên Shopee</label>';
		echo '<span class="opl-pricelist__note opl-muted">File Excel, gồm mọi sản phẩm đang có trên Shopee, không theo bộ lọc của bảng. Cơ bản: SKU, tên, phân loại, giá gốc, giá đang bán, % giảm, tồn kho. Nâng cao thêm: ngành hàng, thương hiệu, mô tả, thuộc tính, ảnh, video, cân nặng, kích thước, vận chuyển, đánh giá, lượt xem, và số đã bán trong khoảng ngày đang chọn.</span></form>';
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
