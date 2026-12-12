<?php
/**
 * Overview: KPIs, daily chart, statuses, best sellers, sync health.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Db\ShopRepository;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class DashboardPage extends BasePage {

	public function render(): void {
		$this->guard();
		$shop = $this->plugin->report_shop_id() ? ( new ShopRepository() )->get( $this->plugin->report_shop_id() ) : null;
		Html::page_start( 'Shopee – Tổng quan', $shop ? (string) $shop['shop_name'] . ' (#' . $shop['shop_id'] . ')' : '' );
		if ( $this->empty_state() ) {
			Html::page_end();
			return;
		}
		$this->health();
		$range = Html::range();
		Html::date_filter( 'opl-shopee', $range );
		$q = $this->queries();
		$s = $q->summary( $range['from_ts'], $range['to_ts'] );

		echo '<div class="opl-kpis">';
		Html::kpi( 'Doanh số (GMV)', Html::money( $s['gross'] ), $s['orders_valid'] . ' đơn hợp lệ' );
		Html::kpi( 'Thực nhận (escrow)', Html::money( $s['escrow'] ), $s['escrow_missing'] ? $s['escrow_missing'] . ' đơn chưa có số liệu thanh toán' : 'Đã đủ số liệu thanh toán' );
		Html::kpi( 'Phí sàn', Html::money( $s['fees'] ), $s['gross'] ? round( $s['fees'] * 100 / max( 1, $s['gross'] ), 1 ) . '% doanh số' : '' );
		Html::kpi( 'Giá trị TB / đơn', Html::money( $s['aov'] ), $s['buyers'] . ' người mua' );
		Html::kpi( 'Sản phẩm đã bán', Html::number( $s['units'] ), '' );
		Html::kpi( 'Đơn hủy', Html::number( $s['orders_cancelled'] ), $s['orders_all'] ? round( $s['orders_cancelled'] * 100 / max( 1, $s['orders_all'] ), 1 ) . '% tổng đơn' : '' );
		Html::kpi( 'Trả hàng / hoàn tiền', Html::number( $s['returns'] ), Money::format( $s['refund'] ) );
		Html::kpi( 'Đang xử lý', Html::number( $s['orders_to_ship'] + $s['orders_shipping'] ), $s['orders_to_ship'] . ' chờ lấy hàng · ' . $s['orders_shipping'] . ' đang giao' );
		echo '</div>';

		$daily = $q->daily( $range['from_ts'], $range['to_ts'] );
		$chart = array_map(
			static function ( $d ) {
				return [
					'label'  => $d['date'],
					'orders' => $d['orders'],
					'value'  => Money::major( $d['gross'] ),
				];
			},
			$daily
		);
		echo '<div class="opl-card"><h2>Doanh số theo ngày</h2><div class="opl-chart" data-chart="' . esc_attr( (string) wp_json_encode( $chart ) ) . '" data-unit="₫"></div></div>';

		echo '<div class="opl-grid">';
		echo '<div class="opl-card"><h2>Theo trạng thái</h2><table class="widefat striped"><thead><tr><th>Trạng thái</th><th class="num">Số đơn</th><th class="num">Giá trị</th></tr></thead><tbody>';
		foreach ( $q->status_breakdown( $range['from_ts'], $range['to_ts'] ) as $row ) {
			$url = Html::url(
				'opl-shopee-orders',
				[
					'from'   => $range['from'],
					'to'     => $range['to'],
					'status' => $row['status'],
				]
			);
			echo '<tr><td><a href="' . esc_url( $url ) . '">' . Html::status( $row['status'] ) . '</a></td><td class="num">' . Html::number( $row['orders'] ) . '</td><td class="num">' . Html::money( $row['amount'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* trả HTML đã escape.
		}
		echo '</tbody></table></div>';

		echo '<div class="opl-card"><h2>Bán chạy</h2><table class="widefat striped"><thead><tr><th>Sản phẩm</th><th>SKU</th><th class="num">SL</th><th class="num">Doanh số</th></tr></thead><tbody>';
		$top = $q->top_products( $range['from_ts'], $range['to_ts'], 10 );
		if ( ! $top ) {
			echo '<tr><td colspan="4">Chưa có dữ liệu.</td></tr>';
		}
		foreach ( $top as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['item_name'] ) . ( '' !== (string) $row['model_name'] ? '<br><span class="opl-muted">' . esc_html( (string) $row['model_name'] ) . '</span>' : '' ) . '</td><td>' . Html::text( $row['sku'] ) . '</td><td class="num">' . Html::number( $row['units'] ) . '</td><td class="num">' . Html::money( $row['revenue'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* trả HTML đã escape.
		}
		echo '</tbody></table></div>';
		echo '</div>';

		$this->export_links( $range, [ 'orders', 'order_items', 'finance' ] );
		echo '<p class="opl-muted">Doanh số tính theo ngày đặt hàng, không gồm đơn chờ thanh toán và đơn đã hủy. Phí sàn = phí cố định + phí dịch vụ + phí thanh toán + phí chiến dịch + hoa hồng tiếp thị liên kết + thuế khấu trừ.</p>';
		Html::page_end();
	}

	private function health(): void {
		$blocker = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $blocker ) . ( Caps::can_manage() ? ' <a href="' . esc_url( Html::url( 'opl-shopee-settings' ) ) . '">Mở cài đặt</a>' : '' ) . '</p></div>';
			return;
		}
		$status = $this->plugin->scheduler()->status( Scheduler::H_ORDERS );
		if ( ! empty( $status['last_ok'] ) ) {
			echo '<p class="opl-muted">Đơn hàng cập nhật lần cuối: ' . Html::date( $status['last_ok'] ) . '. Dữ liệu từ Shopee có thể trễ vài phút.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		$backfill = $this->plugin->connected_shop() ? $this->plugin->state()->get( $this->plugin->settings()->active_env(), $this->plugin->report_shop_id(), 'orders_backfill' ) : [];
		if ( $backfill && empty( $backfill['done'] ) ) {
			echo '<div class="notice notice-info inline"><p>Đang tải lịch sử đơn hàng (đã tới ' . Html::date( $backfill['window_to'] ?? 0, 'd/m/Y' ) . ', ' . (int) ( $backfill['found'] ?? 0 ) . ' đơn). Báo cáo các kỳ cũ sẽ đầy đủ khi quá trình này xong.</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
