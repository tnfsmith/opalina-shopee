<?php
/**
 * "Quảng cáo → Đơn hủy": why orders get cancelled, accounts that look like they order only to cancel, and a letter to
 * Shopee about them. Read from the orders on this website; none of it goes to the AI.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsCalendar;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Db\ShopRepository;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\FraudReport;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsCancelsView {

	/** @var int */
	private $shop_id;

	public function __construct( Plugin $plugin ) {
		$this->shop_id = $plugin->report_shop_id();
	}

	public function render(): void {
		echo '<p class="description">Đơn bị hủy mà khách đến từ quảng cáo vẫn được Shopee tính vào doanh số và ROAS quảng cáo. Bảng dưới đây giúp biết vì sao khách hủy, tài khoản nào đặt để phá, và có sẵn thư báo Shopee.</p>';
		$this->cancellations();
	}

	/** Why orders get cancelled: with many cancellations, fixing that is worth more than any ad. */
	private function cancellations(): void {
		$now  = time();
		$rows = ( new Queries( $this->shop_id ) )->cancellations( $now - 90 * DAY_IN_SECONDS, $now );
		if ( ! $rows ) {
			echo '<div class="opl-card"><h2>Đơn bị hủy trong 90 ngày</h2><p>Không có đơn nào bị hủy.</p></div>';
			$this->fraud();
			return;
		}
		$who = [
			'buyer'   => 'Người mua',
			'seller'  => 'Shop',
			'system'  => 'Hệ thống Shopee',
			'unknown' => 'Không rõ',
		];
		echo '<div class="opl-card"><h2>Đơn bị hủy trong 90 ngày</h2><p>Đơn bị hủy mà khách đến từ quảng cáo thì Shopee vẫn tính vào doanh số quảng cáo. Biết vì sao khách hủy giúp giảm hủy, đáng tiền hơn tăng quảng cáo.</p><table class="widefat striped"><thead><tr><th>Ai hủy</th><th>Lý do</th><th class="num">Số đơn</th><th class="num">Giá trị</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$by = '' !== (string) $row['by'] ? (string) $row['by'] : 'unknown';
			echo '<tr><td>' . esc_html( $who[ $by ] ?? $by ) . '</td><td>' . esc_html( '' !== (string) $row['reason'] ? (string) $row['reason'] : 'không ghi' ) . '</td><td class="num">' . esc_html( Money::number( (int) $row['orders'] ) ) . '</td><td class="num">' . esc_html( Money::format( (int) $row['revenue'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->fraud();
	}

	/**
	 * Accounts that look like they order only to cancel, with a ready letter to Shopee. Read from the orders on this
	 * website; none of it goes to the AI.
	 */
	private function fraud(): void {
		$now     = time();
		$from    = $now - ( ShopEconomics::DAYS + ShopEconomics::SKIP_DAYS ) * DAY_IN_SECONDS; // Từ cùng ngày đầu với tab Tổng quan, nên mọi tài khoản ở đó đều có ở đây.
		$queries = new Queries( $this->shop_id );
		$typical = $queries->kept_order_value( $from, $now );
		$found   = FraudReport::find( $queries->cancel_only( $from, $now ), $typical, AdsCalendar::sales( Time::format( $from, 'Y-m-d' ), Time::format( $now, 'Y-m-d' ) ) );
		if ( ! $found['accounts'] ) {
			return;
		}
		$names  = Caps::can_view_buyer();
		$labels = FraudReport::labels( $found['accounts'], $names );
		$sum    = FraudReport::totals( $found );
		echo '<div class="opl-card opl-card--danger"><h2>Nghi ngờ đặt đơn để phá, từ ' . esc_html( Time::format( $from, 'd/m/Y' ) ) . ' đến hôm nay</h2>';
		echo '<p>Plugin xét các tài khoản chỉ đặt rồi hủy, chưa nhận đơn nào của shop (không tính đơn shop tự hủy), và tìm bốn dấu hiệu: hủy từ ' . (int) Queries::REPEAT_CANCELS . ' đơn trở lên; nhiều tài khoản đặt dồn trong vài phút; tên tài khoản gần giống nhau, chỉ khác số; đơn COD giá trị từ ' . esc_html( Money::number( FraudReport::BIG ) ) . ' lần đơn thật trung bình' . ( $typical > 0 ? ' (' . esc_html( Money::format( $typical ) ) . ')' : '' ) . '. Mức <strong>Cao</strong> và <strong>Vừa</strong> được đưa vào thư gửi Shopee; mức <strong>Thấp</strong> có thể chỉ là khách đổi ý nên chỉ ghi ở đây. Plugin không tính các tài khoản hủy từ ' . (int) Queries::REPEAT_CANCELS . ' đơn vào tỷ lệ hủy và ROAS hòa vốn. Bảng tính cả ' . (int) ShopEconomics::SKIP_DAYS . ' ngày gần nhất nên có thể nhiều đơn hơn số ở tab Tổng quan.</p>';
		echo '<table class="widefat striped opl-fraud"><thead><tr><th>Tài khoản</th><th>Mức nghi ngờ</th><th class="num">Số đơn</th><th class="num">Giá trị</th><th class="num">COD</th><th>Từ ngày</th><th>Đến ngày</th><th>Dấu hiệu</th><th>Mã đơn</th></tr></thead><tbody>';
		foreach ( $found['accounts'] as $id => $row ) {
			[ $level, $tone ] = FraudReport::LEVELS[ $row['level'] ];
			echo '<tr><td>' . esc_html( $labels[ $id ] ) . '</td><td>' . wp_kses_post( Html::badge( $level, $tone ) ) . '</td><td class="num">' . esc_html( Money::number( $row['orders'] ) ) . '</td><td class="num">' . esc_html( Money::format( $row['revenue'] ) ) . '</td><td class="num">' . esc_html( Money::number( $row['cod'] ) ) . '</td><td>' . esc_html( Time::format( $row['first'], 'd/m/Y' ) ) . '</td><td>' . esc_html( Time::format( $row['last'], 'd/m/Y' ) ) . '</td><td>' . esc_html( implode( '; ', $row['signals'] ) ) . '</td><td class="opl-muted opl-fraud__codes">' . esc_html( implode( ', ', $row['order_sns'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $found['bursts'] ) {
			echo '<h3>Đặt dồn trong vài phút</h3><ul class="ul-disc">';
			foreach ( $found['bursts'] as $burst ) {
				$who = array_map(
					static function ( int $id ) use ( $labels ): string {
						return $labels[ $id ] ?? 'tài khoản khác';
					},
					$burst['accounts']
				);
				echo '<li>' . esc_html( Time::format( $burst['from'], 'd/m/Y H:i' ) . '–' . Time::format( $burst['to'], 'H:i' ) . ( '' !== $burst['sale'] ? ' (' . $burst['sale'] . ')' : '' ) . ': ' . $burst['orders'] . ' đơn, ' . Money::format( $burst['revenue'] ) . ', của ' . implode( ', ', array_unique( $who ) ) ) . '</li>';
			}
			echo '</ul>';
		}
		if ( $sum['accounts'] > 0 ) {
			$shop   = ( new ShopRepository() )->get( $this->shop_id ) ?? [ 'shop_id' => $this->shop_id ];
			$letter = FraudReport::letter( $found, $shop, $from, $now, $names, $typical );
			echo '<h3>Thư soạn sẵn gửi Shopee</h3><p>Chép thư này, gửi trong Kênh Người Bán ở mục hỗ trợ người bán (chat với Shopee hoặc gửi yêu cầu hỗ trợ). Shopee cần mã đơn để tra; tên tài khoản chỉ hiện với người được xem thông tin người mua. Đọc lại trước khi gửi.</p>';
			echo '<textarea class="large-text code opl-fraud__letter" rows="16" readonly id="opl-fraud-letter">' . esc_textarea( $letter ) . '</textarea>';
			echo '<p><button type="button" class="button button-primary" data-opl-copy="opl-fraud-letter">Chép thư</button> <span class="opl-muted" data-opl-copied hidden>Đã chép.</span></p>';
		}
		echo '</div>';
	}
}
