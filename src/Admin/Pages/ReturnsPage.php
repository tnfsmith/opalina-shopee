<?php
/**
 * Returns / refunds.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Admin\Tables\ReturnsTable;
use Opalina\ShopeeSync\Caps;

defined( 'ABSPATH' ) || exit;

final class ReturnsPage extends BasePage {

	const SLUG = 'opl-shopee-returns';

	public function render(): void {
		$this->guard();
		Html::page_start( 'Shopee – Trả hàng / hoàn tiền' );
		if ( $this->empty_state() ) {
			Html::page_end();
			return;
		}
		SyncBar::render( $this->plugin, 'returns' );
		$range = Html::range();
		Html::date_filter( self::SLUG, $range );
		$table = new ReturnsTable( $this->queries(), $range, self::SLUG, 'return', 'returns' );
		$table->prepare_items();
		echo '<form method="get">';
		$table->hidden_fields();
		$table->search_box( Caps::can_view_buyer() ? 'Tìm mã yêu cầu / mã đơn / người mua' : 'Tìm mã yêu cầu / mã đơn', 'opl-return-search' );
		$table->display();
		echo '</form>';
		$this->export_links( $range, [ 'returns' ] );
		Html::page_end();
	}
}
