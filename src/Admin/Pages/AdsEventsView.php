<?php
/**
 * "Quảng cáo → Sự kiện": promotions the products are in, whether ads were needed meanwhile, and the days ahead that
 * matter for jewellery.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsCalendar;
use Opalina\ShopeeSync\Ads\AdsEvidence;
use Opalina\ShopeeSync\Ads\AdsExtras;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

final class AdsEventsView {

	/** Đủ chừng này ngày trong chương trình thì mới so được. */
	const MIN_DAYS = 3;

	/** Số ảnh hiện ở mỗi khuyến mãi. */
	const PICTURES = 8;

	const NOTES = [
		'promos'   => 'khuyến mãi của từng sản phẩm',
		'flash'    => 'Flash Sale của shop',
		'vouchers' => 'mã giảm giá',
		'tags'     => 'sản phẩm Shopee gợi ý',
		'hint'     => 'gợi ý ROAS và ngân sách',
	];

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function render(): void {
		$dossier = AdsAdvisor::dossier( $this->plugin )->build();
		$shop    = $this->plugin->connected_shop();
		$extras  = $shop ? $this->plugin->state()->get( $shop['env'], $shop['shop_id'], AdsExtras::STATE ) : [];
		echo '<p class="opl-muted">' . ( empty( $extras['done_at'] ) ? 'Khuyến mãi được lấy mỗi ngày một lần, sau lần đồng bộ quảng cáo đầu tiên của ngày.' : 'Khuyến mãi lấy lúc ' . Html::date( $extras['done_at'] ) . '.' ) . ' Shopee chỉ cho biết khuyến mãi đang chạy và sắp tới, plugin ghi lại để so về sau.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::date trả HTML đã escape.
		$notes = array_intersect_key( self::NOTES, is_array( $extras['notes'] ?? null ) ? $extras['notes'] : [] );
		if ( $notes && Caps::can_manage() ) {
			echo '<div class="notice notice-warning inline"><p>Shopee chưa cho đọc ' . esc_html( implode( ', ', $notes ) ) . ': ' . esc_html( implode( ' ', array_unique( array_map( 'strval', $extras['notes'] ) ) ) ) . '</p></div>';
		}
		$this->promotions( $dossier['events']['promotions'] );
		if ( Caps::can_manage() ) {
			$this->effect( $dossier );
		}
		echo '<div class="opl-grid">';
		$this->gift_days( $dossier );
		$this->sale_days( $dossier );
		echo '</div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Promotions of the dossier.
	 */
	private function promotions( array $rows ): void {
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return [ true === $b['by_shopee'], $a['from'] ] <=> [ true === $a['by_shopee'], $b['from'] ];
			}
		);
		$ids   = array_merge( [], ...array_column( $rows, 'items' ) );
		$goods = ( new AdsRepository() )->products( $this->plugin->report_shop_id(), array_values( array_unique( $ids ) ) );
		echo '<div class="opl-card"><h2>Khuyến mãi đang chạy và sắp tới</h2>';
		if ( ! $rows ) {
			echo '<p>Không có khuyến mãi nào.</p></div>';
			return;
		}
		echo '<table class="widefat striped opl-ads"><thead><tr><th>Khuyến mãi</th><th>Của ai</th><th>Thời gian</th><th>Sản phẩm</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td><strong>' . esc_html( $row['name'] ) . '</strong> ' . wp_kses_post( Html::badge( 'running' === $row['state'] ? 'Đang chạy' : 'Sắp tới', 'running' === $row['state'] ? 'ok' : 'info' ) ) . '</td><td>' . wp_kses_post( 'unknown' === $row['by_shopee'] ? Html::badge( 'Chưa rõ', 'muted' ) : Html::badge( $row['by_shopee'] ? 'Shopee' : 'Shop', $row['by_shopee'] ? 'warn' : 'muted' ) ) . '</td><td>' . esc_html( self::stamp( $row['from'] ) . ' – ' . self::stamp( $row['to'] ) ) . '</td><td>';
			foreach ( array_slice( $row['items'], 0, self::PICTURES ) as $id ) {
				echo '<span title="' . esc_attr( (string) ( $goods[ $id ]['item_name'] ?? $id ) ) . '">' . Html::thumb( $goods[ $id ]['image_url'] ?? '' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::thumb trả HTML đã escape.
			}
			echo esc_html( $row['item_count'] ? $row['item_count'] . ' sản phẩm' : 'Cả shop hoặc theo điều kiện của mã' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/** "2026-12-16 09:00" → "16/12 09:00". */
	private static function stamp( string $at ): string {
		return substr( $at, 8, 2 ) . '/' . substr( $at, 5, 2 ) . '/' . substr( $at, 0, 4 ) . ' ' . substr( $at, 11 );
	}

	/**
	 * Is advertising worth it while Shopee already brings buyers?
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 */
	private function effect( array $dossier ): void {
		echo '<div class="opl-card"><h2>Trong chương trình của Shopee có cần chạy quảng cáo không?</h2>';
		if ( ! $dossier['events']['effect'] ) {
			echo '<p>Chưa có sản phẩm nào vào chương trình của Shopee từ khi plugin bắt đầu ghi nhận. Khi có, bảng này so đơn và ROAS của những ngày trong chương trình với những ngày khác.</p></div>';
			return;
		}
		echo '<p>So những ngày sản phẩm nằm trong chương trình của Shopee với những ngày còn lại trong 60 ngày qua.</p><table class="widefat striped opl-ads"><thead><tr><th>Sản phẩm</th><th class="num">Ngày trong chương trình</th><th class="num">Đơn tự nhiên mỗi ngày</th><th class="num">ROAS quảng cáo</th><th>Nhận xét</th></tr></thead><tbody>';
		foreach ( $dossier['events']['effect'] as $id => $row ) {
			[ $text, $tone ] = self::judge( $row, $dossier['products'][ $id ]['break_even_roas'] ?? null );
			echo '<tr><td><strong>' . esc_html( $row['name'] ) . '</strong></td><td class="num">' . (int) $row['inside']['days'] . '</td><td class="num"><strong>' . esc_html( AdsEvidence::show( $row['inside']['orders_without_ads_per_day'] ) ) . '</strong><br><span class="opl-muted">ngày khác ' . esc_html( AdsEvidence::show( $row['outside']['orders_without_ads_per_day'] ) ) . '</span></td><td class="num"><strong>' . esc_html( AdsEvidence::show( $row['inside']['roas'] ?? null ) ) . '</strong><br><span class="opl-muted">ngày khác ' . esc_html( AdsEvidence::show( $row['outside']['roas'] ?? null ) ) . '</span></td><td>' . wp_kses_post( Html::badge( $text[0], $tone ) ) . ' ' . esc_html( $text[1] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * @param array<string,mixed> $row  One product of the effect.
	 * @param float|int|null      $even Break-even ROAS, null = unknown.
	 * @return array{0:array{0:string,1:string},1:string} Label and text, tone.
	 */
	public static function judge( array $row, $even ): array {
		$in  = $row['inside'];
		$out = $row['outside'];
		if ( $in['days'] < self::MIN_DAYS ) {
			return [ [ 'Chưa đủ ngày', 'Cần ít nhất ' . self::MIN_DAYS . ' ngày trong chương trình.' ], 'muted' ];
		}
		if ( empty( $in['spent'] ) ) {
			return [ [ 'Không chạy quảng cáo', 'Trong chương trình món này không tốn tiền quảng cáo.' ], 'muted' ];
		}
		$busier = $in['orders_without_ads_per_day'] > $out['orders_without_ads_per_day'];
		$roas   = (float) ( $in['roas'] ?? 0 );
		if ( null === $even ) {
			return [ [ 'Chưa rõ', 'Chưa biết giá vốn nên chưa biết ROAS này có lãi không.' ], 'muted' ];
		}
		if ( $roas >= $even ) {
			return [ [ 'Nên giữ quảng cáo', 'ROAS trong chương trình vẫn trên hòa vốn ' . AdsEvidence::show( (float) $even ) . '.' ], 'ok' ];
		}
		return $busier
			? [ [ 'Nên nghỉ quảng cáo', 'Đơn tự nhiên tăng mà ROAS dưới hòa vốn ' . AdsEvidence::show( (float) $even ) . '. Tạm dừng tới hết chương trình.' ], 'bad' ]
			: [ [ 'Quảng cáo đang lỗ', 'ROAS dưới hòa vốn ' . AdsEvidence::show( (float) $even ) . ', và chương trình cũng không kéo thêm đơn.' ], 'bad' ];
	}

	/**
	 * @param array<string,mixed> $dossier Dossier.
	 */
	private function gift_days( array $dossier ): void {
		echo '<div class="opl-card"><h2>Dịp tặng quà sắp tới</h2><table class="widefat striped"><thead><tr><th>Dịp</th><th>Ngày</th><th>Hợp với</th><th>Mở chiến dịch trước</th></tr></thead><tbody>';
		foreach ( $dossier['events']['gift_days'] as $row ) {
			$start = AdsMetrics::shift( $row['day'], -AdsCalendar::LEAD_DAYS );
			echo '<tr><td><strong>' . esc_html( $row['name'] ) . '</strong></td><td>' . esc_html( self::short( $row['day'] ) ) . '</td><td>' . esc_html( $row['fits'] ) . '</td><td>' . ( $start <= $dossier['date'] ? '<span class="opl-muted">Đã quá sát, chỉ dùng chiến dịch đang chạy</span>' : esc_html( self::short( $start ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * @param array<string,mixed> $dossier Dossier.
	 */
	private function sale_days( array $dossier ): void {
		echo '<div class="opl-card"><h2>Ngày sale của sàn</h2>';
		if ( $dossier['sale_days'] ) {
			echo '<table class="widefat striped"><thead><tr><th>Loại ngày</th><th class="num">Số ngày</th><th class="num">Tiêu mỗi ngày</th><th class="num">ROAS</th><th class="num">Đơn cả shop mỗi ngày</th></tr></thead><tbody>';
			foreach ( $dossier['sale_days'] as $name => $row ) {
				echo '<tr><td><strong>' . esc_html( $name ) . '</strong></td><td class="num">' . (int) $row['days'] . '</td><td class="num">' . esc_html( AdsEvidence::show( $row['spent_per_day'], '₫' ) ) . '</td><td class="num">' . esc_html( AdsEvidence::show( $row['roas'] ?? null ) ) . '</td><td class="num">' . esc_html( AdsEvidence::show( $row['shop_orders_per_day'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		$days = [];
		foreach ( $dossier['events']['sale_days'] as $row ) {
			$days[] = self::short( $row['day'] ) . ' (' . $row['name'] . ')';
		}
		echo '<p>Sắp tới: ' . esc_html( implode( ', ', $days ) ) . '.</p><p class="opl-muted">Lịch chung của sàn, chưa chắc shop đã đăng ký. Chương trình shop đã tham gia nằm ở bảng trên cùng.</p></div>';
	}

	/** "2026-12-16" → "16/12/2026". */
	private static function short( string $day ): string {
		return str_replace( '-', '/', AdsMetrics::api_day( $day ) );
	}
}
