<?php
/**
 * Stock sync WooCommerce -> Shopee: switch, comparison, choice of SKUs, history.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Stock\StockLevel;
use Opalina\ShopeeSync\Stock\StockList;
use Opalina\ShopeeSync\Stock\StockRepository;
use Opalina\ShopeeSync\Stock\StockRule;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class StockPage extends BasePage {

	const SLUG = 'opl-shopee-stock';

	const LOG_LABELS = [
		StockRepository::LOG_PUSH    => [ 'Ghi lên Shopee', 'info' ],
		StockRepository::LOG_ORDER   => [ 'Đơn Shopee trừ tồn Woo', 'ok' ],
		StockRepository::LOG_RESTORE => [ 'Đơn hủy hoặc giảm, cộng lại Woo', 'ok' ],
		StockRepository::LOG_LEVEL   => [ 'San bằng, ghi lên website', 'info' ],
		StockRepository::LOG_SKIP    => [ 'Bỏ qua', 'warn' ],
		StockRepository::LOG_FAIL    => [ 'Lỗi', 'bad' ],
	];

	public function render(): void {
		$this->guard( Caps::MANAGE );
		Html::page_start( 'Shopee – Tồn kho', 'WooCommerce → Shopee' );
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			echo '<div class="opl-empty"><h2>Chưa kết nối shop</h2><p>Vào <a href="' . esc_url( Html::url( SettingsPage::SLUG ) ) . '">Cài đặt</a> để kết nối shop Shopee trước.</p></div>';
			Html::page_end();
			return;
		}
		$shop_id = (int) $shop['shop_id'];
		$on      = (bool) $this->plugin->settings()->get( 'stock_sync' );
		$buffer  = (int) $this->plugin->settings()->get( 'stock_buffer' );
		$rows    = ( new StockList() )->rows( $shop_id, $buffer );
		$blocker = $this->plugin->sync_blocker();
		if ( $on && '' !== $blocker ) {
			echo '<div class="notice notice-warning inline"><p><strong>Tồn kho chưa được đồng bộ:</strong> ' . esc_html( $blocker ) . '</p></div>';
		}
		SyncBar::render( $this->plugin, 'stock' );
		$this->level_card( StockLevel::groups( $rows, $buffer ), $buffer, '' !== $blocker );
		$this->switch_card( $shop_id, $on, $buffer, $rows );
		$this->list_card( $on, $rows );
		$this->log_card( $shop_id );
		Html::page_end();
	}

	/**
	 * @param array<int,array<string,mixed>> $rows StockList::rows().
	 */
	private function switch_card( int $shop_id, bool $on, int $buffer, array $rows ): void {
		$stats   = ( new StockRepository() )->stats( $shop_id );
		$status  = $this->plugin->scheduler()->status( Scheduler::H_STOCK );
		$changes = count( StockList::filter( StockList::filter( $rows, 'on' ), 'diff' ) );

		echo '<div class="opl-card' . ( $on ? ' opl-card--active' : '' ) . '"><h2>Đồng bộ tồn kho ' . Html::badge( $on ? 'Đang bật' : 'Đang tắt', $on ? 'ok' : 'muted' ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p>Khi bật, <strong>tồn kho WooCommerce là số chuẩn</strong> cho các SKU đã chọn ở bảng bên dưới:</p><ul class="ul-disc">';
		echo '<li>Đơn Shopee mới trừ tồn Woo một lần. Đơn hủy trước khi giao cho đơn vị vận chuyển thì cộng lại. Giao thất bại và trả hàng <strong>không tự cộng</strong>: nhận và kiểm hàng xong thì sửa tồn trong Woo.</li>';
		echo '<li>Tồn Woo đổi (đơn web, sửa tay, nhập file) thì plugin ghi số mới lên Shopee trong vài phút. Số sửa ở Seller Center sẽ bị ghi đè.</li>';
		echo '<li>Phần đồng bộ này chỉ ghi <strong>số lượng tồn</strong>, không sửa giá, đơn hàng hay giao hàng trên Shopee.</li>';
		echo '<li>SKU đặc thù được phép lệch: đánh dấu ở bảng bên dưới rồi chọn <strong>Quy tắc tồn riêng</strong>.</li></ul>';

		$last = empty( $status['last_run'] ) ? 'chưa chạy' : Html::date( $status['last_run'], 'd/m/Y H:i:s' );
		if ( 'error' === ( $status['status'] ?? '' ) ) {
			$last .= ' <span class="opl-bad">' . esc_html( (string) $status['message'] ) . '</span>';
		}
		Html::kv(
			[
				'SKU đang chọn'           => Html::number( $stats['enabled'] ) . ( $stats['waiting'] && $on ? ' <span class="opl-muted">(' . (int) $stats['waiting'] . ' đang chờ kiểm tra hoặc ghi)</span>' : '' ),
				'SKU lỗi nhiều lần'       => $stats['failing'] ? '<span class="opl-bad">' . Html::number( $stats['failing'] ) . '</span>' : '0',
				'Lần ghi Shopee gần nhất' => $stats['last_push'] ? Html::date( $stats['last_push'] ) : 'chưa ghi lần nào',
				'Lượt chạy nền gần nhất'  => $last,
			]
		);

		Html::form_start( 'opl_shopee_stock_settings', 'opl-actions' );
		echo '<p><label>Giữ lại <input type="number" min="0" max="999" class="small-text" name="stock_buffer" value="' . esc_attr( (string) $buffer ) . '"> sản phẩm mỗi SKU, không đưa lên Shopee</label> <span class="opl-muted">(Woo còn 10, giữ lại 2 thì Shopee hiện 8; nên để 1–2 để khỏi bán trùng sản phẩm cuối)</span></p>';
		if ( $on ) {
			submit_button( 'Lưu số giữ lại', 'secondary', 'save', false );
			echo ' ';
			submit_button( 'Tắt đồng bộ tồn kho', 'delete', 'turn_off', false, [ 'onclick' => "return confirm('Tắt đồng bộ tồn kho? Đơn Shopee sẽ không trừ tồn Woo nữa, Shopee giữ số hiện tại.');" ] );
		} else {
			echo '<p><label><input type="checkbox" name="confirm" value="1"> Tồn Woo của các SKU đã chọn là số đúng: đã trừ các đơn Shopee đang chờ giao, và không có phần mềm nào khác đang trừ tồn Woo cho đơn Shopee.</label></p>';
			submit_button( 'Lưu số giữ lại', 'secondary', 'save', false );
			echo ' ';
			submit_button( 'Bật đồng bộ (' . $stats['enabled'] . ' SKU)', 'primary', 'turn_on', false );
			echo '<p class="description">' . esc_html( $stats['enabled'] ? 'Bật xong, plugin sửa ' . $changes . ' SKU đang lệch trên Shopee theo cột "Shopee sẽ thành". Đơn đặt trước lúc bật không được trừ.' : 'Hãy chọn SKU ở bảng dưới trước. Nên bật thử với 1–2 SKU.' ) . '</p>';
		}
		echo '</form></div>';
	}

	/**
	 * One number for both platforms, once. The continuous sync below is another matter and may stay off.
	 *
	 * @param array<string,array<string,mixed>> $groups StockLevel::groups().
	 */
	private function level_card( array $groups, int $buffer, bool $blocked ): void {
		$state = StockLevel::state();
		$busy  = count( $state['left'] );
		echo '<div class="opl-card" id="san-bang"' . ( $busy ? ' data-opl-refresh="8"' : '' ) . '><h2>San bằng tồn hai sàn</h2>';
		echo '<p>Mỗi SKU được ghi <strong>cùng một số</strong> lên website và mọi bài Shopee có SKU đó. Số gợi ý là số lớn hơn của hai sàn, sửa được. Chỉ ghi một lần khi bấm nút, không cần bật đồng bộ ở thẻ bên dưới.</p>';
		if ( $busy ) {
			echo '<p>' . wp_kses_post( Html::badge( 'Đang ghi', 'info' ) ) . ' Còn ' . (int) $busy . ' SKU, chạy ở nền. Trang tự tải lại.</p></div>';
			return;
		}
		if ( $state['done_at'] ) {
			echo '<p class="opl-muted">Lần gần nhất: ' . Html::date( $state['done_at'] ) . ', đã ghi ' . (int) $state['woo'] . ' SKU trên website và ' . (int) $state['shopee'] . ' phân loại trên Shopee.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $state['skipped'] ) {
				echo '<details><summary>Bỏ qua ' . count( $state['skipped'] ) . ' chỗ</summary><ul class="ul-disc"><li>' . implode( '</li><li>', array_map( 'esc_html', $state['skipped'] ) ) . '</li></ul></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
		if ( ! $groups ) {
			echo '<p>' . wp_kses_post( Html::badge( 'Mọi SKU khớp đang bằng nhau', 'ok' ) ) . '</p></div>';
			return;
		}
		if ( 'yes' !== get_option( 'woocommerce_manage_stock' ) ) {
			echo '<p class="opl-bad">WooCommerce đang tắt quản lý kho. Bật ở WooCommerce → Cài đặt → Sản phẩm → Kho hàng trước.</p></div>';
			return;
		}
		Html::form_start( 'opl_shopee_stock_level' );
		echo '<details' . ( count( $groups ) > 30 ? '' : ' open' ) . '><summary>' . count( $groups ) . ' SKU đang lệch, bấm để xem và sửa số</summary><table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Đánh dấu mọi dòng"></td><th>SKU</th><th>Sản phẩm</th><th class="num">Website</th><th class="num">Shopee</th><th class="num">Sẽ ghi</th></tr></thead><tbody>';
		foreach ( $groups as $id => $group ) {
			echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="rows[]" value="' . esc_attr( $id ) . '" aria-label="' . esc_attr( 'Đánh dấu ' . $group['sku'] ) . '"></th><td><code>' . esc_html( $group['sku'] ) . '</code></td>';
			echo '<td>' . esc_html( $group['name'] ) . ( '' !== $group['model'] ? '<br><small class="opl-muted">' . esc_html( $group['model'] ) . '</small>' : '' ) . '</td>';
			echo '<td class="num">' . ( null === $group['woo'] ? '<span class="opl-muted">chưa quản lý</span>' : (int) $group['woo'] ) . '</td>';
			echo '<td class="num">' . esc_html( implode( ' và ', array_unique( $group['shopee'] ) ) ) . ( count( $group['shopee'] ) > 1 ? '<br><small class="opl-muted">' . count( $group['shopee'] ) . ' bài</small>' : '' ) . '</td>';
			echo '<td class="num"><input type="number" class="small-text" min="0" max="99999" name="want[' . esc_attr( $id ) . ']" value="' . (int) $group['want'] . '" aria-label="' . esc_attr( 'Số tồn mới của ' . $group['sku'] ) . '"><input type="hidden" name="seen[' . esc_attr( $id ) . ']" value="' . esc_attr( StockLevel::seen( $group ) ) . '"></td></tr>';
		}
		echo '</tbody></table></details><p class="opl-actions">';
		$off = disabled( $blocked, true, false );
		echo '<button type="submit" class="button button-primary" name="go" value="all"' . $off . ' onclick="return confirm(\'' . esc_js( 'Ghi tồn mới của ' . count( $groups ) . ' SKU lên website và Shopee?' ) . '\');">Ghi cả ' . count( $groups ) . ' SKU lên hai sàn</button> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- disabled() là chữ cố định.
		echo '<button type="submit" class="button" name="go" value="rows"' . $off . '>Chỉ ghi các SKU đã đánh dấu</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- như trên.
		echo '<p class="description">' . ( $buffer ? 'Shopee hiện ít hơn ' . (int) $buffer . ' so với số này vì đang đặt "Giữ lại" ở thẻ bên dưới. ' : '' ) . 'Số nào vừa thay đổi vì có người mua thì plugin giữ nguyên và ghi lại lý do. SKU có quy tắc tồn riêng không nằm trong bảng này.</p></form></div>';
	}

	private static function pager( int $page, int $pages, int $total ): void {
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			[
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'current'   => $page,
				'total'     => $pages,
				'prev_text' => '« Trước',
				'next_text' => 'Sau »',
			]
		);
		echo '<div class="tablenav-pages"><span class="displaying-num">' . esc_html( number_format_i18n( $total ) ) . ' SKU</span> ' . wp_kses_post( (string) $links ) . '</div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $all StockList::rows().
	 */
	private function list_card( bool $on, array $all ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- bộ lọc chỉ đọc.
		$filter = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$filter = isset( StockList::FILTERS[ $filter ] ) ? $filter : '';
		$rows   = StockList::filter( $all, $filter, $search );
		$total  = count( $rows );
		$size   = Html::per_page( 'stock' );
		$pages  = max( 1, (int) ceil( $total / $size ) );
		$page   = min( $page, $pages );
		$off    = count( StockList::filter( $all, 'off' ) );

		echo '<div class="opl-card"><h2>So sánh tồn Woo và Shopee</h2>';
		echo '<form method="get" class="opl-filter"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><select name="show"><option value="">Tất cả (' . count( $all ) . ')</option>';
		foreach ( StockList::FILTERS as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $filter, $value, false ) . '>' . esc_html( $label . ' (' . count( StockList::filter( $all, $value ) ) . ')' ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Tên, SKU, ID"> ';
		Html::per_page_select( $size, 'SKU' );
		submit_button( 'Lọc', 'secondary', '', false );
		echo '</form>';

		Html::form_start( 'opl_shopee_stock_select' );
		if ( $pages > 1 ) {
			echo '<div class="tablenav top">';
			self::pager( $page, $pages, $total );
			echo '</div>';
		}
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Đánh dấu mọi dòng đang hiện"></td><th>Sản phẩm Shopee</th><th>SKU</th><th class="num">Tồn Woo</th><th class="num">Tồn Shopee</th><th class="num">Shopee sẽ thành</th><th>Trạng thái</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, ( $page - 1 ) * $size, $size ) as $row ) {
			$this->row( $row, $on );
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="7">Không có SKU nào. Nếu shop vừa kết nối, hãy chạy "Sản phẩm (quét toàn bộ)" ở trang Đồng bộ.</td></tr>';
		}
		echo '</tbody></table><div class="tablenav"><div class="alignleft actions">';
		$now = $on ? ' Đồng bộ đang bật nên tồn Shopee của các SKU này sẽ đổi theo Woo ngay.' : '';
		self::button( 'add', 'Chọn đồng bộ các SKU đã đánh dấu', $on ? 'Chọn các SKU đã đánh dấu?' . $now : '' );
		self::button( 'remove', 'Bỏ chọn các SKU đã đánh dấu', 'Bỏ các SKU đã đánh dấu khỏi đồng bộ? Shopee giữ số hiện tại. Đơn Shopee của các SKU này không trừ hay cộng lại tồn Woo nữa.' );
		if ( $off ) {
			self::button( 'add_all', 'Chọn tất cả ' . $off . ' SKU khớp', 'Chọn tất cả ' . $off . ' SKU khớp chưa chọn?' . $now );
		}
		if ( $on ) {
			self::button( 'push_all', 'Kiểm tra và ghi lại tất cả', '' );
		}
		echo '</div>';
		self::pager( $page, $pages, $total );
		echo '</div><div class="opl-actions"><strong>Quy tắc tồn riêng</strong> cho các SKU đã đánh dấu: <select name="rule_mode">';
		foreach ( StockRule::LABELS as $mode => $label ) {
			echo '<option value="' . esc_attr( $mode ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label>N = <input type="number" min="0" max="' . (int) StockRule::MAX_VALUE . '" class="small-text" name="rule_value" value="0"></label> ';
		echo '<label>Lý do <input type="text" name="rule_note" maxlength="200" placeholder="vd. hàng đặt làm, giữ cho cửa hàng"></label> ';
		self::button( 'rule', 'Áp dụng quy tắc', '' );
		echo '<p class="description">Ví dụ: Woo còn 10. "Giữ lại riêng 3" → Shopee 7. "Hiện nhiều hơn 5" → 15. "Chỉ hiện 50%" → 5. "Luôn hiện đúng 20" → 20 (hàng đặt làm). "Cho lệch" → plugin không sửa tồn Shopee và không báo lệch, đơn Shopee vẫn trừ tồn Woo nếu SKU đang chọn đồng bộ. Quy tắc riêng thay cho số giữ lại chung.</p></div></form>';
		echo '<p class="opl-muted">Khớp theo SKU (SKU phân loại trên Shopee, nếu trống thì dùng SKU sản phẩm). Tồn Shopee là số của lần đồng bộ sản phẩm gần nhất; trước khi ghi, plugin luôn đọc lại số thật. Một SKU nằm ở nhiều sản phẩm Shopee thì mỗi chỗ đều hiện đủ tồn Woo.</p></div>';
	}

	/**
	 * @param array<string,mixed> $row StockList row.
	 */
	private function row( array $row, bool $on ): void {
		echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="models[]" value="' . esc_attr( (string) $row['key'] ) . '" aria-label="' . esc_attr( 'Đánh dấu ' . $row['sku'] ) . '"></th>';
		echo '<td><strong>' . esc_html( (string) $row['item_name'] ) . '</strong>' . ( '' !== (string) $row['model_name'] ? '<br><span class="opl-muted">' . esc_html( (string) $row['model_name'] ) . '</span>' : '' ) . '</td>';
		echo '<td>' . Html::text( $row['sku'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $row['woo_id'] ) {
			$parent = wp_get_post_parent_id( (int) $row['woo_id'] );
			echo '<br><a href="' . esc_url( (string) get_edit_post_link( $parent ? $parent : (int) $row['woo_id'] ) ) . '">Woo #' . esc_html( (string) $row['woo_id'] ) . '</a>';
		}
		if ( StockRule::SHARED !== $row['rule']['mode'] ) {
			echo '<br><span title="' . esc_attr( (string) $row['rule_note'] ) . '">' . wp_kses_post( Html::badge( StockRule::describe( $row['rule'] ), 'info' ) ) . '</span>';
			if ( '' !== (string) $row['rule_note'] ) {
				echo '<br><small class="opl-muted">' . esc_html( (string) $row['rule_note'] ) . '</small>';
			}
		}
		echo '</td><td class="num">' . Html::number( $row['woo_qty'] ) . '</td><td class="num">' . Html::number( $row['shopee'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td class="num">' . ( $row['differs'] ? '<strong>' . Html::number( $row['target'] ) . '</strong>' : Html::number( $row['target'] ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . wp_kses_post( self::state( $row, $on ) ) . '</td></tr>';
	}

	/**
	 * @param array<string,mixed> $row StockList row.
	 * @return string Escaped HTML.
	 */
	private static function state( array $row, bool $on ): string {
		$html = $row['on'] ? Html::badge( 'Đang chọn', $on ? 'ok' : 'info' ) : Html::badge( 'Chưa chọn', 'muted' );
		if ( $row['differs'] ) {
			$html .= ' ' . Html::badge( 'Lệch ' . ( (int) $row['target'] - (int) $row['shopee'] ), 'warn' );
		}
		if ( '' !== $row['problem'] ) {
			$html .= '<br><span class="opl-bad">' . esc_html( (string) $row['problem'] ) . '</span>';
		} elseif ( $row['on'] && (int) $row['attempts'] > 0 ) {
			$html .= '<br><span class="opl-bad">Lỗi ' . (int) $row['attempts'] . ' lần: ' . esc_html( (string) $row['last_error'] ) . '</span><br><small class="opl-muted">Thử lại sau ' . Html::date( $row['next_at'], 'd/m H:i' ) . '</small>';
		} elseif ( $row['on'] && '' !== (string) $row['note'] ) {
			$html .= '<br><span class="opl-muted">' . esc_html( (string) $row['note'] ) . '</span>';
		}
		if ( $row['on'] && (int) $row['pushed_at'] > 0 ) {
			$html .= '<br><small class="opl-muted">Đã ghi ' . (int) $row['pushed_stock'] . ' lúc ' . Html::date( $row['pushed_at'], 'd/m H:i' ) . '</small>';
		}
		return $html;
	}

	private function log_card( int $shop_id ): void {
		$search = isset( $_GET['log'] ) ? sanitize_text_field( wp_unslash( $_GET['log'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="opl-card"><h2>Lịch sử tồn kho</h2><form method="get" class="opl-filter"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="search" name="log" value="' . esc_attr( $search ) . '" placeholder="SKU hoặc mã đơn (nhập đủ)"> ';
		submit_button( 'Tìm', 'secondary', '', false );
		echo '</form><table class="widefat striped"><thead><tr><th>Thời gian</th><th>Việc</th><th>SKU</th><th>Đơn Shopee</th><th class="num">Trước</th><th class="num">Sau</th><th>Ghi chú</th></tr></thead><tbody>';
		$rows = ( new StockRepository() )->recent_log( $shop_id, 100, $search );
		foreach ( $rows as $row ) {
			[ $label, $tone ] = self::LOG_LABELS[ $row['kind'] ] ?? [ (string) $row['kind'], '' ];
			$order            = (string) $row['order_sn'];
			echo '<tr><td>' . Html::date( $row['created_at'], 'd/m/Y H:i:s' ) . '</td><td>' . Html::badge( $label, $tone ) . '</td><td>' . Html::text( $row['sku'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td>' . ( '' === $order ? '' : '<a href="' . esc_url( Html::url( 'opl-shopee-orders', [ 'order_sn' => $order ] ) ) . '">' . esc_html( $order ) . '</a>' ) . '</td>';
			echo '<td class="num">' . Html::number( $row['old_qty'] ) . '</td><td class="num">' . Html::number( $row['new_qty'] ) . '</td><td>' . esc_html( (string) $row['note'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="7">Chưa có thay đổi nào.</td></tr>';
		}
		echo '</tbody></table><p class="opl-muted">100 dòng mới nhất, giữ ' . (int) StockRepository::KEEP_LOG_DAYS . ' ngày. Dòng "Ghi lên Shopee" là tồn Shopee, các dòng khác là tồn trên website.</p></div>';
	}

	private static function button( string $op, string $label, string $confirm ): void {
		echo '<button type="submit" name="op" class="button" value="' . esc_attr( $op ) . '"';
		if ( '' !== $confirm ) {
			echo ' onclick="' . esc_attr( 'return confirm(' . wp_json_encode( $confirm ) . ');' ) . '"';
		}
		echo '>' . esc_html( $label ) . '</button> ';
	}
}
