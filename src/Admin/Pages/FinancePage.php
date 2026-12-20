<?php
/**
 * Income / fees report.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Admin\Tables\FinanceTable;
use Opalina\ShopeeSync\Mapper\EscrowMapper;

defined( 'ABSPATH' ) || exit;

final class FinancePage extends BasePage {

	const SLUG = 'opl-shopee-finance';

	/** Các khoản trong phần tổng hợp, xếp theo nhóm. */
	const SUMMARY_GROUPS = [
		'Giá bán và giảm giá' => [ 'buyer_total_amount', 'order_selling_price', 'seller_discount', 'voucher_from_seller', 'shopee_discount', 'voucher_from_shopee', 'coins' ],
		'Phí sàn và thuế'     => [ 'commission_fee', 'service_fee', 'seller_transaction_fee', 'campaign_fee', 'order_ams_commission_fee', 'withholding_tax', 'withholding_vat_tax', 'withholding_pit_tax' ],
		'Vận chuyển'          => [ 'buyer_paid_shipping_fee', 'final_shipping_fee', 'shopee_shipping_rebate', 'reverse_shipping_fee' ],
		'Shop nhận'           => [ 'seller_return_refund', 'escrow_amount', 'escrow_amount_after_adjustment' ],
	];

	/** Dòng quan trọng nhất, in đậm. */
	const SUMMARY_RESULT = 'escrow_amount';

	public function render(): void {
		$this->guard();
		Html::page_start( 'Shopee – Tài chính' );
		if ( $this->empty_state() ) {
			Html::page_end();
			return;
		}
		SyncBar::render( $this->plugin, 'finance' );
		$range  = Html::range();
		$q      = $this->queries();
		$totals = $q->finance_totals( $range['from_ts'], $range['to_ts'] );
		Html::date_filter( self::SLUG, $range );

		echo '<div class="opl-kpis">';
		Html::kpi( 'Đơn có số liệu thanh toán', Html::number( $totals['orders'] ?? 0 ) );
		Html::kpi( 'Người mua trả', Html::money( $totals['buyer_total_amount'] ?? 0 ) );
		Html::kpi( 'Tổng phí sàn', Html::money( $totals['fees'] ?? 0 ) );
		Html::kpi( 'Thực nhận', Html::money( $totals['escrow_amount'] ?? 0 ) );
		echo '</div>';

		$this->summary( $totals );

		$table = new FinanceTable( $q, $range, self::SLUG, 'income', 'incomes' );
		$table->prepare_items();
		echo '<form method="get">';
		$table->hidden_fields();
		$table->search_box( 'Tìm mã đơn', 'opl-finance-search' );
		$table->display();
		echo '</form>';
		$this->export_links( $range, [ 'finance' ] );
		Html::page_end();
	}

	/**
	 * @param array<string,mixed> $totals Queries::finance_totals().
	 */
	private function summary( array $totals ): void {
		echo '<details class="opl-card" open><summary><strong>Tổng hợp theo khoản</strong></summary><div class="opl-breakdown">';
		foreach ( self::SUMMARY_GROUPS as $title => $fields ) {
			$fields = array_filter(
				$fields,
				static function ( string $field ) use ( $totals ): bool {
					return ! empty( $totals[ $field ] );
				}
			);
			if ( ! $fields ) {
				continue;
			}
			echo '<table class="opl-breakdown__group"><caption>' . esc_html( $title ) . '</caption><tbody>';
			foreach ( $fields as $field ) {
				echo '<tr' . ( self::SUMMARY_RESULT === $field ? ' class="is-total"' : '' ) . '><th scope="row">' . esc_html( EscrowMapper::LABELS[ $field ] ) . '</th><td>' . Html::money( $totals[ $field ] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		}
		echo '</div><p class="opl-muted">Số liệu theo ngày đặt hàng, lấy từ báo cáo thanh toán (escrow) của Shopee. Đơn chưa hoàn tất có thể còn thay đổi.</p></details>';
	}
}
