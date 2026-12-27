<?php
/**
 * "Quảng cáo → Từng tháng": ads next to the whole shop over two years, and files from Kênh Marketing for the time before
 * the API's 6 months.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsEvidence;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class AdsMonthsView {

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function render(): void {
		$rows = AdsAdvisor::dossier( $this->plugin )->months();
		$full = Caps::can_manage();
		echo '<div class="opl-card"><h2>Quảng cáo và cả shop, từng tháng</h2><p>Đơn và doanh số cả shop có đủ lịch sử Shopee cho lấy, tối đa 24 tháng. Số quảng cáo qua API chỉ lùi được 6 tháng, trước đó lấy từ tệp nhập ở dưới.</p>';
		echo '<table class="widefat striped opl-ads"><thead><tr><th>Tháng</th><th class="num">Tiền quảng cáo</th><th class="num">Doanh số quảng cáo</th><th class="num">ROAS</th>' . ( $full ? '<th class="num">Lãi sau quảng cáo</th>' : '' ) . '<th class="num">Đơn từ quảng cáo</th><th class="num">Đơn cả shop</th><th class="num">Doanh số cả shop</th><th class="num">Quảng cáo chiếm</th></tr></thead><tbody>';
		foreach ( $rows as $month => $row ) {
			echo '<tr><td><strong>' . esc_html( substr( $month, 5 ) . '/' . substr( $month, 0, 4 ) ) . '</strong>' . ( empty( $row['from_file'] ) ? '' : ' <span class="opl-muted">từ tệp</span>' ) . ( empty( $row['ads_only_from'] ) ? '' : ' <span class="opl-muted">quảng cáo từ ngày ' . esc_html( substr( $row['ads_only_from'], 8 ) ) . '</span>' ) . '</td>';
			foreach ( [ [ 'spent', '₫' ], [ 'sales', '₫' ], [ 'roas', '' ], [ 'profit', '₫' ], [ 'orders', '' ], [ 'shop_orders', '' ], [ 'shop_revenue', '₫' ], [ 'ads_percent_of_revenue', '%' ] ] as [ $key, $unit ] ) {
				if ( 'profit' !== $key || $full ) {
					echo '<td class="num' . ( 'profit' === $key && ( $row[ $key ] ?? 0 ) < 0 ? ' opl-bad' : '' ) . '">' . esc_html( 'roas' === $key && isset( $row[ $key ] ) ? Money::number( $row[ $key ], 2 ) : AdsEvidence::show( $row[ $key ] ?? null, $unit ) ) . '</td>';
				}
			}
			echo '</tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="9">Chưa có số liệu.</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( $full ) {
			$this->import();
		}
	}

	private function import(): void {
		$repo  = new AdsRepository();
		$shop  = $this->plugin->report_shop_id();
		$known = $repo->coverage( $shop )['from'];
		echo '<div class="opl-card"><h2>Nhập số liệu cũ hơn 6 tháng</h2><ol><li>Mở Kênh Marketing → Dịch vụ Hiển thị Shopee → phần danh sách dịch vụ hiển thị.</li><li>Chọn khoảng thời gian đúng <strong>một tháng</strong>' . ( '' !== $known ? ', kết thúc trước ngày <strong>' . esc_html( self::day( $known ) ) . '</strong>' : '' ) . '.</li><li>Bấm <strong>Tải dữ liệu</strong>, rồi chọn tệp CSV vừa tải ở đây. Mỗi tháng một tệp, chọn được nhiều tệp cùng lúc.</li></ol><p class="opl-muted">Lùi được bao xa là do Kênh Marketing cho chọn ngày tới đâu. Tệp chỉ có tổng của cả tháng, nên dùng để xem mùa vụ, không xem được từng ngày.</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="opl_shopee_ads_import">';
		wp_nonce_field( 'opl_shopee_ads_import' );
		echo '<p><input type="file" name="reports[]" accept=".csv,text/csv" multiple required> <button type="submit" class="button">Nhập báo cáo</button></p></form>';
		$files = $repo->periods( $shop );
		if ( $files ) {
			echo '<table class="widefat striped"><thead><tr><th>Kỳ</th><th class="num">Chiến dịch</th><th class="num">Đã tiêu</th><th class="num">Doanh số</th><th>Nhập lúc</th><th></th></tr></thead><tbody>';
			foreach ( $files as $row ) {
				echo '<tr><td>' . esc_html( self::day( (string) $row['day_from'] ) . ' – ' . self::day( (string) $row['day_to'] ) ) . '</td><td class="num">' . (int) $row['campaigns'] . '</td><td class="num">' . esc_html( Money::format( (int) $row['expense'] ) ) . '</td><td class="num">' . esc_html( Money::format( (int) $row['gmv'] ) ) . '</td><td>' . Html::date( $row['imported_at'] ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::date trả HTML đã escape.
				Html::form_start( 'opl_shopee_ads_import', 'opl-inline' );
				echo '<button type="submit" class="button-link-delete" name="forget" value="' . esc_attr( $row['day_from'] . '|' . $row['day_to'] ) . '">Xóa kỳ này</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	private static function day( string $day ): string {
		return str_replace( '-', '/', AdsMetrics::api_day( $day ) );
	}
}
