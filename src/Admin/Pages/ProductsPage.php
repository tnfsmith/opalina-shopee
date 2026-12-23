<?php
/**
 * Products and SKU matching with WooCommerce.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Admin\Tables\ProductsTable;
use Opalina\ShopeeSync\Caps;

defined( 'ABSPATH' ) || exit;

final class ProductsPage extends BasePage {

	const SLUG = 'opl-shopee-products';

	public function render(): void {
		$this->guard();
		Html::page_start( 'Shopee – Sản phẩm' );
		if ( $this->empty_state() ) {
			Html::page_end();
			return;
		}
		SyncBar::render( $this->plugin, 'products' );
		$q      = $this->queries();
		$counts = $q->product_status_counts();
		$labels = [];
		foreach ( $counts as $status => $n ) {
			$labels[] = ( ProductsTable::ITEM_STATUSES[ $status ] ?? $status ) . ': ' . number_format_i18n( $n );
		}
		if ( $labels ) {
			echo '<p class="opl-muted">' . esc_html( implode( ' · ', $labels ) ) . '</p>';
		}
		$range = Html::range();
		Html::date_filter( self::SLUG, $range );
		$this->price_list_form( $range );
		$table = new ProductsTable( $q, $range, self::SLUG, 'product', 'products' );
		$table->prepare_items();
		echo '<form method="get">';
		$table->hidden_fields();
		$table->search_box( 'Tìm tên / SKU / ID', 'opl-product-search' );
		$table->display();
		echo '</form>';
		echo '<p class="opl-muted">* Số lượng bán trong khoảng ngày đã chọn. Khớp sản phẩm Woo theo SKU (SKU phân loại trên Shopee, nếu trống thì dùng SKU sản phẩm). Trang này chỉ đọc. Đưa tồn kho Woo lên Shopee: trang Tồn kho. Tạo sản phẩm còn thiếu ở một trong hai sàn: trang Ghép 2 sàn.' . ( Caps::can_manage() ? ' Làm cho ảnh, mô tả và video hai bên giống nhau: <a href="' . esc_url( CatalogPage::content_url() ) . '">Ghép 2 sàn → tab Ảnh và bài đăng</a>.' : '' ) . '</p>';
		$this->export_links( $range, [ 'products' ] );
		Html::page_end();
	}
}
