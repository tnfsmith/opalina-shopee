<?php
/**
 * Page "Ghép 2 sàn → Thêm, bớt phân loại": which options one listing on Shopee has, what the website sells and the
 * listing does not. Nothing is written before the plan was shown and the button under it pressed.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Catalog\VariationChoice;
use Opalina\ShopeeSync\Catalog\VariationPlan;
use Opalina\ShopeeSync\Catalog\VariationWriter;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CatalogVariations {

	const VIEW   = 'variations';
	const ACTION = 'opl_shopee_catalog_variations';

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public static function url( int $item_id ): string {
		return Html::url(
			CatalogPage::SLUG,
			[
				'view' => self::VIEW,
				'item' => $item_id,
			]
		);
	}

	public function render( int $shop_id, int $item_id ): void {
		echo '<p><a href="' . esc_url( Html::url( CatalogPage::SLUG ) ) . '">← So sánh 2 sàn</a></p>';
		if ( $item_id < 1 ) {
			echo '<div class="opl-card"><p>Chọn bài ở tab So sánh 2 sàn, rồi bấm "Thêm, bớt phân loại" ở dòng của bài đó.</p></div>';
			return;
		}
		try {
			$page = VariationChoice::page( $this->plugin->context(), $this->plugin->settings(), $item_id );
		} catch ( SyncException $e ) {
			echo '<div class="notice notice-error inline"><p>Chưa đọc được bài này từ Shopee: ' . esc_html( $e->getMessage() ) . '</p></div>';
			return;
		}
		$live   = $page['live'];
		$choice = VariationChoice::get( $item_id );
		echo '<div class="opl-card"><h2>Thêm, bớt phân loại trên Shopee</h2><p><strong>' . esc_html( $live['name'] ) . '</strong>' . wp_kses_post( ProductLinks::both( $shop_id, $item_id, array_keys( $page['products'] ), $live['status'] ) ) . '</p><ul class="ul-disc">';
		echo '<li>Phân loại được giữ thì giá, tồn, SKU, ảnh và số đã bán không đổi.</li>';
		echo '<li>Phân loại đã gỡ thì <strong>không lấy lại được</strong>. Muốn bán lại phải thêm mới.</li>';
		echo '<li>Phân loại mới lấy tồn của website. Nó chưa nằm trong chương trình giảm giá đang chạy: vào Kênh Người Bán → Kênh Marketing để thêm, nếu cần.</li></ul></div>';
		if ( ! $live['tiers'] ) {
			echo '<div class="notice notice-info inline"><p>Bài này chưa có nhóm phân loại nào. Hãy mở bài trong <a href="' . esc_url( ProductLinks::seller_url( $item_id ) ) . '" target="_blank" rel="noopener">Kênh Người Bán</a>, tạo nhóm phân loại với đúng SKU của website, rồi quay lại đây.</p></div>';
			return;
		}
		if ( $choice && $choice['stamp'] !== $live['stamp'] ) {
			VariationChoice::clear( $item_id );
			$choice = null;
			echo '<div class="notice notice-info inline"><p>Phân loại trên Shopee đã khác lúc chọn lần trước, nên hãy chọn lại bên dưới.</p></div>';
		}
		self::promotions( ( new VariationWriter( $this->plugin->context() ) )->promotions( $item_id, time() ), $item_id );
		if ( $choice ) {
			$this->plan( $shop_id, $page, $choice );
		}
		$this->form( $page, $choice );
	}

	/**
	 * Shopee refuses some changes while a promotion runs or is about to.
	 *
	 * @param array<int,array{name:string,from:int,to:int,runs:bool}>|null $promos VariationWriter::promotions().
	 */
	private static function promotions( ?array $promos, int $item_id ): void {
		if ( null === $promos ) {
			echo '<div class="notice notice-info inline"><p>Shopee chưa trả lời bài này có đang trong chương trình khuyến mãi không. Vẫn làm được: bị từ chối thì trang này sẽ báo lý do.</p></div>';
			return;
		}
		if ( ! $promos ) {
			return;
		}
		echo '<div class="notice notice-warning inline"><p>Bài này có trong chương trình khuyến mãi:</p><ul class="ul-disc">';
		foreach ( $promos as $promo ) {
			$to = $promo['to'] ? 'tới ' . Html::date( $promo['to'] ) : 'chưa rõ ngày hết';
			echo '<li><strong>' . esc_html( $promo['name'] ) . '</strong>: ' . esc_html( $promo['runs'] ? 'đang chạy, ' . $to . '. Shopee thường không nhận phân loại mới và không cho gỡ phân loại trong lúc này.' : 'sắp chạy, từ ' . Html::date( $promo['from'] ) . ' ' . $to . '. Vẫn thêm được phân loại, nhưng Shopee thường không cho gỡ.' ) . '</li>';
		}
		echo '</ul><p>Muốn làm ngay thì đưa bài ra khỏi chương trình trước, trong <a href="' . esc_url( ProductLinks::seller_url( $item_id ) ) . '" target="_blank" rel="noopener">Kênh Người Bán</a> → Kênh Marketing. Không thì chờ hết chương trình.</p></div>';
	}

	/**
	 * What will happen, with the button that does it.
	 *
	 * @param array<string,mixed> $page   VariationChoice::page().
	 * @param array<string,mixed> $choice VariationChoice::read().
	 */
	private function plan( int $shop_id, array $page, array $choice ): void {
		$live = $page['live'];
		$new  = VariationChoice::wanted( $choice, $page );
		if ( ! $choice['gone'] && ! $new ) {
			return;
		}
		echo '<div class="opl-card"><h2>Xem trước: sẽ ghi lên Shopee</h2>';
		try {
			$plan = VariationPlan::after( $live, $choice['gone'], $new );
		} catch ( SyncException $e ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $e->getMessage() ) . '</p></div></div>';
			return;
		}
		$open  = VariationWriter::open_orders( $shop_id, $live['item'], $plan['drop'] );
		$promo = 0;
		echo '<table class="widefat striped"><thead><tr><th>Việc</th><th>Phân loại</th><th>SKU</th><th class="num">Giá trên Shopee</th><th class="num">Tồn</th><th>Ghi chú</th></tr></thead><tbody>';
		foreach ( $plan['drop'] as $id ) {
			$model  = $live['models'][ $id ];
			$promo += $model['promo'] ? 1 : 0;
			$notes  = array_filter(
				[
					$model['promo'] ? 'đang trong chương trình khuyến mãi' : '',
					isset( $open[ $id ] ) ? $open[ $id ] . ' đơn chưa giao' : '',
				]
			);
			self::plan_row( Html::badge( 'Gỡ', 'bad' ), $model['name'], $model['sku'], $model['price'], $model['stock'], implode( '; ', $notes ) );
		}
		$hollow = VariationPlan::hollow( $live, $choice['gone'] );
		foreach ( $hollow as $name ) {
			self::plan_row( Html::badge( 'Gỡ', 'bad' ), $name, '', null, null, 'lựa chọn trống, không có phân loại nào bên trong' );
		}
		foreach ( $plan['add'] as $unit ) {
			self::plan_row( Html::badge( 'Thêm', 'ok' ), $unit['name'], $unit['sku'], $unit['price'], max( 0, $unit['stock'] - (int) $this->plugin->settings()->get( 'stock_buffer' ) ), 'tồn lấy lại từ website lúc ghi' );
		}
		echo '</tbody></table><p>Giữ nguyên <strong>' . count( $plan['keep'] ) . '</strong> phân loại, kể cả giá.</p>';
		if ( $promo ) {
			echo '<div class="notice notice-warning inline"><p>' . (int) $promo . ' phân loại sắp gỡ đang trong chương trình khuyến mãi, Shopee có thể không cho gỡ. Nếu bị từ chối: vào Kênh Người Bán → Kênh Marketing, gỡ các phân loại đó khỏi chương trình rồi bấm lại.</p></div>';
		}
		if ( $open ) {
			echo '<div class="notice notice-warning inline"><p>Còn đơn chưa giao của phân loại sắp gỡ. Đơn đã đặt vẫn phải giao như thường.</p></div>';
		}
		$what = array_filter( [ $plan['drop'] ? 'Gỡ ' . count( $plan['drop'] ) . ' phân loại (không lấy lại được)' : '', $hollow ? 'Gỡ ' . count( $hollow ) . ' lựa chọn trống' : '', $plan['add'] ? 'Thêm ' . count( $plan['add'] ) . ' phân loại' : '' ] );
		Html::form_start( self::ACTION );
		echo '<input type="hidden" name="item" value="' . (int) $live['item'] . '"><input type="hidden" name="stamp" value="' . esc_attr( $live['stamp'] ) . '"><div class="opl-actions">';
		echo '<button type="submit" class="button button-primary" name="go" value="write" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( implode( '. ', $what ) . ' trên Shopee?' ) . ');' ) . '">Ghi lên Shopee</button> ';
		echo '<button type="submit" class="button" name="go" value="clear">Bỏ lựa chọn này</button></div></form></div>';
	}

	private static function plan_row( string $badge, string $name, string $sku, ?int $price, ?int $stock, string $note ): void {
		echo '<tr><td>' . wp_kses_post( $badge ) . '</td><td>' . esc_html( $name ) . '</td><td><code>' . esc_html( '' !== $sku ? $sku : 'trống' ) . '</code></td><td class="num">' . Html::number( $price ) . '</td><td class="num">' . Html::number( $stock ) . '</td><td>' . esc_html( $note ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::number() is escaped.
	}

	/**
	 * @param array<string,mixed>      $page   VariationChoice::page().
	 * @param array<string,mixed>|null $choice VariationChoice::read().
	 */
	private function form( array $page, ?array $choice ): void {
		$live = $page['live'];
		Html::form_start( self::ACTION );
		echo '<input type="hidden" name="item" value="' . (int) $live['item'] . '"><div class="opl-card"><h2>Đang có trên Shopee</h2><p>Đánh dấu lựa chọn cần gỡ. Gỡ một lựa chọn là gỡ mọi phân loại nằm trong đó.</p>';
		foreach ( $live['tiers'] as $t => $tier ) {
			echo '<table class="widefat striped"><thead><tr><th class="check-column"></th><th>' . esc_html( '' !== $tier['name'] ? $tier['name'] : 'Phân loại' ) . '</th><th>SKU bên trong</th><th class="num">Giá trên Shopee</th><th>Ghi chú</th></tr></thead><tbody>';
			foreach ( $tier['options'] as $o => $option ) {
				self::option_row( $t . ':' . $o, $option['name'], VariationPlan::inside( $live, $t, $o ), $page['known'], in_array( $t . ':' . $o, $choice['gone'] ?? [], true ) );
			}
			echo '</tbody></table>';
		}
		echo '</div>';
		if ( $page['offers'] ) {
			$this->offers( $page, $choice );
		}
		echo '<div class="opl-actions"><button type="submit" class="button button-primary" name="go" value="preview">Lưu và xem trước</button> <span class="opl-muted">Chưa ghi gì lên Shopee.</span></div></form>';
	}

	/**
	 * @param array<int,array<string,mixed>> $models Models of this option.
	 * @param array<string,bool>             $known  SKU keys the website sells.
	 */
	private static function option_row( string $value, string $name, array $models, array $known, bool $gone ): void {
		$prices = array_filter( array_column( $models, 'price' ) );
		$skus   = [];
		$lost   = 0;
		foreach ( $models as $model ) {
			$ok     = isset( $known[ WooStock::key( $model['sku'] ) ] );
			$lost  += $ok ? 0 : 1;
			$skus[] = '<code' . ( $ok ? '' : ' class="opl-bad"' ) . '>' . esc_html( '' !== $model['sku'] ? $model['sku'] : 'trống' ) . '</code>';
		}
		$range = $prices ? number_format_i18n( min( $prices ) ) . ( min( $prices ) === max( $prices ) ? '' : ' – ' . number_format_i18n( max( $prices ) ) ) : '—';
		echo '<tr><th class="check-column"><input type="checkbox" name="gone[]" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr( 'Gỡ ' . $name ) . '"' . checked( $gone, true, false ) . '></th><td>' . esc_html( $name ) . '</td><td>' . wp_kses_post( implode( ' ', array_unique( $skus ) ) ) . '</td><td class="num">' . esc_html( $range ) . '</td><td>' . esc_html( ! $models ? 'chưa có phân loại nào' : ( $lost ? 'website không bán ' . $lost . ' SKU màu đỏ' : '' ) ) . '</td></tr>';
	}

	/**
	 * What the website sells and this listing does not.
	 *
	 * @param array<string,mixed>      $page   VariationChoice::page().
	 * @param array<string,mixed>|null $choice VariationChoice::read().
	 */
	private function offers( array $page, ?array $choice ): void {
		$single = 1 === count( $page['live']['tiers'] );
		$chain  = PriceRule::load( $this->plugin->settings() )->chain();
		echo '<div class="opl-card"><h2>Website có, bài này chưa có</h2>';
		echo '<p>' . ( $single ? 'Chọn "Thêm lên Shopee" rồi xem lại tên và giá. Tên dài nhất ' . (int) VariationPlan::MAX_NAME . ' ký tự.' : 'Bài này có hai nhóm phân loại nên phải thêm trong <a href="' . esc_url( ProductLinks::seller_url( $page['live']['item'] ) ) . '" target="_blank" rel="noopener">Kênh Người Bán</a>, với đúng SKU dưới đây.' ) . ' Chọn "Không bán trên Shopee" thì trang So sánh 2 sàn không báo thiếu nữa.</p>';
		echo '<table class="widefat striped"><thead><tr><th>Trên website</th><th>SKU</th><th class="num">Giá website</th><th>Việc</th><th>Tên trên Shopee</th><th>Giá trên Shopee, đồng</th></tr></thead><tbody>';
		foreach ( $page['offers'] as $offer ) {
			$now   = $choice['units'][ $offer['id'] ] ?? [
				'do'    => $offer['skip'] ? VariationChoice::SKIP : VariationChoice::LATER,
				'name'  => $offer['name'],
				'price' => $offer['price'],
			];
			$field = 'units[' . (int) $offer['id'] . ']';
			$from  = $offer['list'] === $offer['web'] ? 'giá website' : 'giá gốc trên website (' . number_format_i18n( $offer['list'] ) . ', chưa giảm)';
			$note  = $offer['combo'] ? 'giá mặt dây trên Shopee + ' . number_format_i18n( $chain ) : ( $offer['percent'] > 0 ? $from . ' + ' . PriceRule::text( $offer['percent'] ) . ' %' : 'bằng ' . $from );
			echo '<tr><td>' . esc_html( '' !== $offer['option'] ? $offer['option'] : $page['products'][ $offer['owner'] ]['name'] ) . ' <small class="opl-muted">#' . (int) $offer['owner'] . '</small></td><td><code>' . esc_html( '' !== $offer['sku'] ? $offer['sku'] : 'chưa có SKU' ) . '</code></td><td class="num">' . Html::number( $offer['web'] ) . '</td><td><select name="' . esc_attr( $field ) . '[do]">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::number() is escaped.
			foreach ( VariationChoice::LABELS as $value => $label ) {
				if ( VariationChoice::ADD !== $value || $single ) {
					echo '<option value="' . esc_attr( $value ) . '"' . selected( $now['do'], $value, false ) . '>' . esc_html( $label ) . '</option>';
				}
			}
			echo '</select></td><td>';
			if ( $single ) {
				echo '<input type="text" name="' . esc_attr( $field ) . '[name]" value="' . esc_attr( $now['name'] ) . '" maxlength="' . (int) VariationPlan::MAX_NAME . '"></td><td><input type="number" min="1000" step="1" name="' . esc_attr( $field ) . '[price]" value="' . esc_attr( (string) $now['price'] ) . '"><br><small class="opl-muted">' . esc_html( $note ) . '</small>';
			} else {
				echo esc_html( $offer['name'] ) . '</td><td>' . Html::number( $offer['price'] ) . '<br><small class="opl-muted">' . esc_html( $note ) . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::number() is escaped.
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $single ) {
			echo '<p><label><input type="checkbox" name="link" value="1"' . checked( $choice['link'] ?? true, true, false ) . '> Chọn các SKU mới vào đồng bộ tồn kho</label></p>';
		}
		echo '</div>';
	}
}
