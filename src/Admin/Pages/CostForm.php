<?php
/**
 * Tab "Giá vốn" of the page "Quảng cáo": one frame per group of products to type cost prices into, built from what the
 * website sells, then what every product costs and what is left of it.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Costs\AdsTax;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Costs\CostParts;
use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class CostForm {

	/** Nói rõ một ô là giá của cái gì. */
	const HINTS = [
		CostParts::RING     => 'Giá vốn một chiếc nhẫn hoàn chỉnh: bạc, đá, công, xi. Mọi size tính như nhau.',
		CostParts::EARRING  => 'Giá vốn một đôi. Bán một chiếc thì plugin tự tính một nửa.',
		CostParts::PENDANT  => 'Giá vốn riêng mặt dây, chưa có dây. Combo tự cộng thêm dây ở khung Dây chuyền trơn.',
		CostParts::NECKLACE => 'Giá vốn cả sợi, gồm ngọc hoặc đá.',
		CostParts::CHAIN    => 'Giá vốn một sợi. "Dây bán kèm mặt" dùng cho phân loại Dây và Combo của mặt dây.',
		CostParts::OTHER    => 'Sản phẩm plugin không nhận ra kiểu từ SKU hoặc tên.',
	];

	/** Kể nhiều nhất chừng này ô nên điền trước. */
	const MAX_NEEDED = 6;

	/** @var CostBook */
	private $book;

	/** @var ShopEconomics */
	private $economics;

	/** @var string One of AdsTax::MODES. */
	private $tax;

	public function __construct( CostBook $book, ShopEconomics $economics, string $tax = AdsTax::AUTO ) {
		$this->book      = $book;
		$this->economics = $economics;
		$this->tax       = AdsTax::mode( $tax );
	}

	public function render(): void {
		$needed = $this->economics->empty_cells();
		$frames = $this->book->frames( $needed );
		echo '<div class="opl-card"><h2>Nhập giá vốn theo nhóm</h2>';
		if ( ! $frames ) {
			echo '<p>Website chưa có sản phẩm nào đang bán.</p></div>';
			return;
		}
		echo '<p>Các khung dưới đây dựng từ sản phẩm đang bán trên website: mỗi dòng là một kiểu và cỡ, mỗi cột là một loại đá. Nhập <strong>số tiền</strong> (<code>250.000</code> hoặc <code>250k</code>) là chính xác nhất. Chưa biết thì nhập <strong>phần trăm</strong> giá bán (<code>40%</code>), hoặc để trống để lấy phần trăm chung của khung.</p>';
		$this->needed( $needed );
		Html::form_start( 'opl_shopee_costs' );
		foreach ( $frames as $group => $frame ) {
			$this->frame( $group, $frame );
		}
		$packing = $this->book->packing();
		echo '<h3>Đóng gói mỗi đơn</h3><p><label>Hộp, khăn lau, thẻ bảo hành, túi, băng keo: <input type="text" class="opl-cost" inputmode="decimal" name="packing" value="' . esc_attr( $packing ? number_format( $packing / 100, 0, ',', '.' ) : '' ) . '" placeholder="ví dụ 15.000"> ₫ mỗi đơn</label></p>';
		$this->tax();
		echo '<p>';
		submit_button( 'Lưu giá vốn', 'primary', '', false );
		echo '</p></form></div>';
		$this->shop();
		$this->review();
	}

	/** The VAT Shopee adds when ads credit is bought: whether it is a cost to this shop. */
	private function tax(): void {
		echo '<h3>Thuế trên tiền nạp quảng cáo</h3><p><label>Tính vào mức hòa vốn và lãi lỗ: <select name="ads_tax">';
		foreach ( AdsTax::MODES as $mode => $label ) {
			echo '<option value="' . esc_attr( (string) $mode ) . '"' . selected( $this->tax, (string) $mode, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$percent = $this->economics->ads_tax();
		if ( AdsTax::AUTO !== $this->tax ) {
			$now = $percent > 0 ? 'Đang tính ' . $percent . '%.' : 'Đang không tính.';
		} else {
			$now = $this->economics->is_withheld()
				? 'Đang tính ' . $percent . '%, vì Shopee có khấu trừ thuế trên đơn của shop: đó là cách sàn làm với hộ kinh doanh và cá nhân, những người không được khấu trừ thuế GTGT.'
				: 'Đang không tính, vì chưa thấy Shopee khấu trừ thuế trên đơn nào của shop, thường là doanh nghiệp tự kê khai và được khấu trừ. Shop không được khấu trừ thì chọn mức thuế ở ô trên.';
		}
		echo '</select></label></p><p><strong>' . esc_html( $now ) . '</strong></p><p class="description">Nạp 1.000.000 ₫ tiền quảng cáo thì Shopee thu 1.080.000 ₫: 8% thuế GTGT tới hết 31/12/2026, từ 01/01/2027 là 10% nếu Nhà nước không kéo dài mức giảm. Báo cáo quảng cáo và ROAS của Shopee chỉ ghi phần chưa thuế, nên không tính khoản này thì mức hòa vốn thấp hơn thật.</p>';
	}

	/**
	 * The empty cells that keep the profit of goods already sold from being worked out, the most money first.
	 *
	 * @param array<string,array{name:string,revenue:int,items:int}> $cells ShopEconomics::empty_cells().
	 */
	private function needed( array $cells ): void {
		if ( ! $cells ) {
			return;
		}
		echo '<div class="notice notice-warning inline"><p><strong>Nên điền trước</strong> các ô còn trống của hàng đã bán trên Shopee trong ' . (int) ShopEconomics::DAYS . ' ngày; chưa có thì plugin chưa tính được lãi lỗ của các món này:</p><ol>';
		foreach ( array_slice( $cells, 0, self::MAX_NEEDED, true ) as $key => $cell ) {
			echo '<li><strong>' . esc_html( $this->book->cell_name( (string) $key, $cell['name'] ) ) . '</strong>: ' . esc_html( number_format_i18n( $cell['items'] ) . ' sản phẩm cần, đã bán ' . Money::format( $cell['revenue'] ) ) . '</li>';
		}
		echo '</ol>' . ( count( $cells ) > self::MAX_NEEDED ? '<p class="opl-muted">Còn ' . (int) ( count( $cells ) - self::MAX_NEEDED ) . ' ô khác bán ít hơn.</p>' : '' ) . '</div>';
	}

	/**
	 * @param array{percent:string,rows:array<string,string>,stones:array<string,string>,cells:array<string,array<string,array{key:string,value:string,price:int,like:string}>>} $frame CostBook::frames().
	 */
	private function frame( string $group, array $frame ): void {
		$by_stone = in_array( $group, CostParts::BY_STONE, true );
		echo '<fieldset class="opl-costs"><legend>' . esc_html( CostParts::GROUPS[ $group ] ) . '</legend><p class="description">' . esc_html( self::HINTS[ $group ] ) . '</p>';
		echo '<p><label>Ô để trống thì tính <input type="text" class="opl-cost opl-cost--percent" inputmode="decimal" name="group[' . esc_attr( $group ) . ']" value="' . esc_attr( self::shown( $frame['percent'] ) ) . '" placeholder="…%"> giá đang bán trên website</label></p>';
		echo '<table class="widefat striped"><thead><tr><th>' . ( $by_stone ? 'Kiểu và cỡ' : 'Loại' ) . '</th>';
		foreach ( $by_stone ? $frame['stones'] : [ '' => 'Giá vốn' ] as $stone ) {
			echo '<th>' . esc_html( $stone ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $frame['rows'] as $row => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
			foreach ( $frame['stones'] as $stone => $name ) {
				$cell = $frame['cells'][ $row ][ $stone ] ?? null;
				echo '<td>';
				if ( $cell ) {
					echo '<input type="text" class="opl-cost" inputmode="decimal" name="cost[' . esc_attr( $cell['key'] ) . ']" value="' . esc_attr( self::shown( $cell['value'] ) ) . '" data-opl-cost="' . esc_attr( (string) Money::major( $cell['price'] ) ) . '" aria-label="' . esc_attr( 'Giá vốn ' . $label . ' ' . $name ) . '">';
					echo '<span class="opl-muted">' . ( $cell['price'] ? 'bán ' . Html::money( $cell['price'] ) : 'website không bán riêng' ) . ( '' !== $cell['like'] ? '<br>đang tính theo ' . esc_html( $cell['like'] ) : '' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></fieldset>';
	}

	/** "250000" → "250.000", "37.5%" → "37,5%". */
	private static function shown( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		return '%' === substr( $value, -1 ) ? str_replace( '.', ',', $value ) : number_format( (float) $value, 0, ',', '.' );
	}

	/** How the rest is worked out, from the shop's own orders. */
	private function shop(): void {
		$shop   = $this->economics->shop();
		$margin = $this->economics->margin();
		$even   = $this->economics->even( $margin );
		$tax    = $this->economics->ads_tax();
		echo '<div class="opl-card"><h2>Mỗi 100 ₫ bán được trên Shopee còn lại bao nhiêu</h2><p>Tính từ ' . esc_html( number_format_i18n( $shop['orders'] ) ) . ' đơn thật trong ' . (int) ShopEconomics::DAYS . ' ngày (bỏ ' . (int) ShopEconomics::SKIP_DAYS . ' ngày gần nhất vì chưa chốt tiền).</p>';
		Html::kv(
			[
				'Shopee thực trả sau phí, thuế, voucher' => esc_html( self::per_hundred( $shop['net'] ) ),
				'Trừ giá vốn'                            => esc_html( null === $shop['cost'] ? 'Chưa đủ giá vốn' : self::per_hundred( $shop['cost'] ) . ( $shop['known'] < 0.995 ? ' (biết giá vốn của ' . number_format_i18n( floor( $shop['known'] * 100 ) ) . '% doanh số)' : '' ) ),
				'Trừ đóng gói'                           => esc_html( self::per_hundred( $shop['packing'] ) ),
				'Nhân với phần tiền đơn không bị hủy'    => esc_html( null === $shop['kept'] ? '—' : number_format_i18n( $shop['kept'] * 100, 1 ) . '%' . ( null === $shop['kept_orders'] ? '' : ' (tính theo số đơn: ' . number_format_i18n( $shop['kept_orders'] * 100, 1 ) . '%)' ) ),
				'Còn lại trước quảng cáo'                => '<strong>' . esc_html( self::per_hundred( $margin ) ) . '</strong>',
				'Thuế trên tiền quảng cáo'               => esc_html( $tax > 0 ? $tax . '%: 100 ₫ quảng cáo tốn ' . ( 100 + $tax ) . ' ₫' : 'Không tính' ),
				'ROAS hòa vốn trung bình của shop'       => '<strong>' . esc_html( null === $even ? '—' : ( is_infinite( $even ) ? 'Không có, đang bán lỗ' : number_format_i18n( $even, 2 ) ) ) . '</strong>',
			]
		);
		$missing = $this->economics->missing();
		echo ( '' !== $missing ? '<p class="opl-muted">Chưa tính được hết: ' . esc_html( $missing ) . '.</p>' : '<p class="opl-muted">Đây là mức trung bình. Từng sản phẩm có con số riêng ở tab Chiến dịch và tab Sản phẩm trên trang này. ' . esc_html( AdsPage::HOW_EVEN ) . '</p>' ) . '</div>';
	}

	private static function per_hundred( ?float $share ): string {
		return null === $share ? '—' : number_format_i18n( $share * 100, 1 ) . ' ₫';
	}

	/** Every product of the website with the cost the plugin works out, so a wrong number is seen at once. */
	private function review(): void {
		$rows  = [];
		$empty = 0;
		foreach ( $this->book->units() as $unit ) {
			$cost = $this->book->cost( $unit['parts'] );
			$same = $unit['product'] . ':' . $unit['price'] . ':' . wp_json_encode( $unit['parts'] );
			if ( isset( $rows[ $same ] ) ) {
				$rows[ $same ]['options'][] = $unit['option'];
				continue;
			}
			$empty        += $cost ? 0 : 1;
			$rows[ $same ] = [
				'name'    => $unit['name'],
				'options' => [ $unit['option'] ],
				'price'   => $unit['price'],
				'cost'    => $cost,
				'parts'   => (bool) $unit['parts'],
			];
		}
		echo '<details class="opl-card"' . ( $this->book->is_filled() ? ' open' : '' ) . '><summary><strong>Kiểm tra lại từng sản phẩm</strong> ' . wp_kses_post( Html::badge( $empty ? $empty . ' dòng chưa có giá vốn' : 'Đủ giá vốn', $empty ? 'warn' : 'ok' ) ) . '</summary>';
		echo '<table class="widefat striped opl-ads"><thead><tr><th>Sản phẩm trên website</th><th class="num">Giá bán</th><th class="num">Giá vốn</th><th class="num">Vốn / giá bán</th><th>Cách tính</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$share = $row['cost'] && $row['price'] > 0 ? $row['cost']['cost'] * 100 / $row['price'] : null;
			$why   = $row['cost'] ? $row['cost']['how'] : ( $row['parts'] ? 'Ô giá vốn và phần trăm của nhóm đều đang trống' : 'Không nhận ra kiểu, loại đá hoặc cỡ từ SKU và tên' );
			echo '<tr><td><strong>' . esc_html( $row['name'] ) . '</strong>' . ( '' !== $row['options'][0] ? '<br><span class="opl-muted">' . esc_html( self::options( $row['options'] ) ) . '</span>' : '' ) . '</td><td class="num">' . Html::money( $row['price'] ) . '</td><td class="num">' . Html::money( $row['cost']['cost'] ?? null ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td class="num' . ( null !== $share && $share >= 100 ? ' opl-bad' : '' ) . '">' . ( null === $share ? '—' : esc_html( number_format_i18n( $share, 1 ) ) . '%' ) . '</td><td>' . esc_html( $why ) . '</td></tr>';
		}
		echo '</tbody></table></details>';
	}

	/**
	 * @param string[] $options Options with the same price and cost.
	 */
	private static function options( array $options ): string {
		$count = count( $options );
		return $count > 3 ? $options[0] . ' … ' . $options[ $count - 1 ] . ' (' . $count . ' phân loại)' : implode( ', ', $options );
	}
}
