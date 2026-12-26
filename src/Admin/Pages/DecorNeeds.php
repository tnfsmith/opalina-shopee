<?php
/**
 * "Bổ sung ảnh" part of the "Trang trí" tab: which photos every product still needs for a whole set, what to call the
 * files, and one place to upload them all. The name of a file says where it goes.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\NineSet;
use Opalina\ShopeeSync\Catalog\Decor\PhotoNeeds;

defined( 'ABSPATH' ) || exit;

final class DecorNeeds {

	const SHOOT = 'shoot';
	const SHORT = 'short';
	const FACTS = 'facts';
	const ADDED = 'added';

	/** @var DecorRows */
	private $decor;

	public function __construct( DecorRows $decor ) {
		$this->decor = $decor;
	}

	/** The style with a job for every picture. */
	public static function style( Frames $frames ): string {
		foreach ( array_keys( $frames->styles() ) as $id ) {
			if ( $frames->nine( (string) $id ) ) {
				return (string) $id;
			}
		}
		return Frames::PLAIN;
	}

	/**
	 * Every product of the website once, the ones that need the most first.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @return array<int,array<string,mixed>> With need = PhotoNeeds::of().
	 */
	public static function rows( DecorRows $decor, array $rows ): array {
		$style = self::style( $decor->frames );
		$out   = DecorRows::alone( $rows );
		foreach ( $out as $id => $row ) {
			$out[ $id ]['need'] = PhotoNeeds::of( $decor, $row, $style );
		}
		uasort(
			$out,
			static function ( array $a, array $b ): int {
				return [ $a['need']['full'], $a['need']['have'], $a['products'][0]['name'] ] <=> [ $b['need']['full'], $b['need']['have'], $b['products'][0]['name'] ];
			}
		);
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 */
	public function render( array $rows, int $shop_id ): void {
		$rows  = self::rows( $this->decor, $rows );
		$codes = PhotoNeeds::all_codes();
		$whole = 0;
		$more  = 0;
		foreach ( $rows as $row ) {
			$whole += $row['need']['have'] >= NineSet::WHOLE ? 1 : 0;
			$more  += $row['need']['have'] < NineSet::WHOLE && $row['need']['full'] >= NineSet::WHOLE ? 1 : 0;
		}
		echo '<div class="opl-card"><h2>Bổ sung ảnh cho Bộ 9 Ảnh</h2><p>Mỗi sản phẩm cần khoảng năm ảnh thật: nền trắng, đeo thật, cận cảnh và hai góc khác. Thiếu ảnh nào, bảng dưới ghi sẵn tên tệp cho ảnh đó. Đặt đúng tên rồi tải lên một lượt, plugin tự đưa từng ảnh về đúng sản phẩm.</p><div class="opl-kpis">';
		Html::kpi( 'Đủ 9 ảnh từ ảnh thật', Html::number( $whole ) );
		Html::kpi( 'Đủ 9 nhờ thêm góc nhìn', Html::number( $more ), 'Phóng gần, xem riêng từng góc của chính ảnh đang có' );
		Html::kpi( 'Chưa đủ', Html::number( count( $rows ) - $whole - $more ), 'Nên chụp thêm trước' );
		echo '</div></div>';
		$this->upload( $rows );
		$this->table( $rows, $codes, $shop_id );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows rows().
	 */
	private function upload( array $rows ): void {
		$most = min( PhotoNeeds::MAX_UPLOAD, wp_max_upload_size() );
		echo '<div class="opl-card"><h2>Tải nhiều ảnh một lượt</h2><ol><li>Tải danh sách về, giao cho người chụp ảnh. Mỗi dòng là một ảnh cần chụp và tên tệp của ảnh đó.';
		Html::form_start( 'opl_shopee_decor_need_file' );
		echo '<p><button type="submit" class="button">Tải danh sách ảnh cần chụp (Excel)</button></p></form></li>';
		echo '<li>Đặt tên từng ảnh như trong danh sách: <code>SKU_chỗ.jpg</code>, ví dụ <code>OPL-RG-GAR-7_deo-that.jpg</code>. Sản phẩm chưa có SKU thì dùng mã website: <code>W1524_deo-that.jpg</code>. Có hai ảnh cho một chỗ thì thêm số: <code>…_deo-that-2.jpg</code>.</li>';
		echo '<li>Chọn hết ảnh ở ô dưới. Plugin đọc tên, cho xem ảnh nào vào sản phẩm nào, rồi mới tải lên khi bấm nút.</li></ol>';
		echo '<details><summary>Chụp thế nào cho từng chỗ</summary><table class="widefat striped opl-sets"><thead><tr><th>Trong tên tệp</th><th>Chỗ trong bộ ảnh</th><th>Chụp thế nào</th></tr></thead><tbody>';
		foreach ( PhotoNeeds::PLACES as $place => [ $label, $how ] ) {
			echo '<tr><td data-label="Trong tên tệp"><code>' . esc_html( $place ) . '</code></td><td data-label="Chỗ trong bộ ảnh"><strong>' . esc_html( $label ) . '</strong>' . ( in_array( $place, PhotoNeeds::EXTRA, true ) ? ' <small class="opl-muted">có thì tốt</small>' : '' ) . '</td><td data-label="Chụp thế nào">' . esc_html( $how ) . '</td></tr>';
		}
		echo '</tbody></table></details>';
		echo '<div class="opl-cuts__upload" data-opl-need="' . esc_attr( wp_create_nonce( 'opl_shopee_decor_need' ) ) . '" data-opl-most="' . (int) $most . '">';
		echo '<p><label>Chọn một hoặc nhiều ảnh <input type="file" multiple accept="image/jpeg,image/png,image/webp" data-opl-need-pick="1"></label></p>';
		echo '<p class="opl-muted">Nhận JPG, PNG, WebP, cạnh ngắn từ ' . (int) PhotoNeeds::LEAST . ' px, tối đa ' . esc_html( (string) size_format( $most ) ) . ' mỗi tệp. Ảnh iPhone đuôi HEIC thì đổi sang JPG trước. Ảnh trùng, hoặc giống hệt ảnh của sản phẩm khác, sẽ bị từ chối và nói rõ lý do.</p>';
		echo '<div data-opl-need-list hidden><table class="widefat striped opl-sets"><thead><tr><th>Ảnh</th><th>Tên tệp</th><th>Sản phẩm</th><th>Dùng làm</th><th>Tình trạng</th><th></th></tr></thead><tbody></tbody></table><p><button type="button" class="button button-primary" data-opl-need-go="1"></button></p></div>';
		echo '<div class="opl-cuts__said" role="status"></div>';
		echo '<template><tr><td data-label="Ảnh"><img class="opl-thumb" alt=""></td><td data-label="Tên tệp" class="opl-need__name"></td><td data-label="Sản phẩm"><select data-opl-need-product aria-label="Sản phẩm"><option value="0">Chọn sản phẩm…</option>';
		$names = [];
		foreach ( $rows as $row ) {
			$one                 = $row['products'][0];
			$names[ $one['id'] ] = $one['name'] . ' · ' . ( '' !== $one['sku'] ? $one['sku'] : 'W' . $one['id'] );
		}
		natcasesort( $names );
		foreach ( $names as $id => $name ) {
			echo '<option value="' . (int) $id . '">' . esc_html( $name ) . '</option>';
		}
		echo '</select></td><td data-label="Dùng làm"><select data-opl-need-place aria-label="Dùng làm"><option value="">Chọn chỗ…</option>';
		foreach ( PhotoNeeds::PLACES as $place => [ $label ] ) {
			echo '<option value="' . esc_attr( $place ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></td><td data-label="Tình trạng" class="opl-need__why"></td><td><button type="button" class="button-link" data-opl-need-out="1">Bỏ</button></td></tr></template></div></div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows  rows().
	 * @param array<string,int>              $codes PhotoNeeds::codes().
	 */
	private function table( array $rows, array $codes, int $shop_id ): void {
		$options = [
			''          => 'Tất cả',
			self::SHOOT => 'Nên chụp thêm',
			self::SHORT => 'Chưa đủ 9 dù đã thêm góc nhìn',
			self::FACTS => 'Thiếu thông số, size hoặc độ dài dây',
			self::ADDED => 'Đã có ảnh bổ sung',
		];
		$found   = [];
		foreach ( array_keys( $options ) as $key ) {
			$found[ $key ]    = array_filter(
				$rows,
				static function ( array $row ) use ( $key ): bool {
					return self::fits( $row, $key );
				}
			);
			$options[ $key ] .= ' (' . count( $found[ $key ] ) . ')';
		}
		$show   = CatalogPage::param( 'show' );
		$show   = isset( $options[ $show ] ) ? $show : '';
		$search = CatalogPage::param( 's' );
		$list   = CatalogPage::slice( CatalogDecor::filter( $found[ $show ], '', $search ) );
		echo '<div class="opl-card"><h2>Từng sản phẩm</h2><p class="opl-muted">Ảnh bổ sung nằm riêng, chưa hiện trên trang bán. Trang bán chỉ đổi khi bấm đổi ảnh ở <a href="' . esc_url( CatalogDecor::url( [ 'style' => self::style( $this->decor->frames ) ] ) ) . '">Đổi ảnh sản phẩm</a>.</p>';
		CatalogPage::filter_bar( CatalogDecor::VIEW, 'show', $options, $show, $search, [ 'part' => 'need' ] );
		CatalogPage::top_pager( $list );
		echo '<table class="widefat striped opl-catalog opl-need"><thead><tr><th>Sản phẩm</th><th>Bộ ảnh</th><th>Cần bổ sung</th></tr></thead><tbody>';
		ProductLinks::prime( array_column( array_column( array_column( $list['rows'], 'products' ), 0 ), 'id' ) );
		foreach ( $list['rows'] as $id => $row ) {
			$this->row( (int) $id, $row, $codes, $shop_id );
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="3">Không có sản phẩm nào khớp bộ lọc.</td></tr>';
		}
		echo '</tbody></table><div class="tablenav">';
		CatalogPage::pager( $list );
		echo '</div></div>';
	}

	/**
	 * @param array<string,mixed> $row One of rows().
	 */
	private static function fits( array $row, string $show ): bool {
		switch ( $show ) {
			case self::SHOOT:
				return (bool) array_diff( $row['need']['places'], PhotoNeeds::EXTRA );
			case self::SHORT:
				return $row['need']['full'] < NineSet::WHOLE;
			case self::FACTS:
				return (bool) $row['need']['facts'];
			case self::ADDED:
				return (bool) PhotoNeeds::added( $row['products'][0]['id'] );
			default:
				return true;
		}
	}

	/**
	 * @param array<string,mixed> $row   One of rows().
	 * @param array<string,int>   $codes PhotoNeeds::codes().
	 */
	private function row( int $id, array $row, array $codes, int $shop_id ): void {
		$product = $row['products'][0];
		$need    = $row['need'];
		$whole   = NineSet::WHOLE;
		echo '<tr id="opl-need-' . (int) $product['id'] . '"><td>' . wp_kses_post( Html::thumb( $row['photos'] ? wp_get_attachment_image_url( $row['photos'][0], 'thumbnail' ) : '' ) ) . '<strong>' . esc_html( $product['name'] ) . '</strong><br><small>SKU ' . esc_html( '' !== $product['sku'] ? $product['sku'] : 'chưa có' ) . '</small>' . wp_kses_post( ProductLinks::both( $shop_id, (int) $row['item']['id'], [ $product['id'] ], $row['item']['status'] ) ) . '</td>';
		echo '<td data-label="Bộ ảnh">' . wp_kses_post( Html::badge( $need['have'] . '/' . $whole . ' từ ảnh thật', $need['have'] >= $whole ? 'ok' : 'warn' ) );
		if ( $need['full'] > $need['have'] ) {
			echo '<br>' . wp_kses_post( Html::badge( $need['full'] . '/' . $whole . ' khi thêm góc nhìn', $need['full'] >= $whole ? 'ok' : 'warn' ) );
		}
		echo '<p><a class="button button-small" href="' . esc_url( CatalogDecor::item_url( $id, [ 'style' => self::style( $this->decor->frames ) ] ) ) . '">Xem bộ ảnh</a></p></td><td data-label="Cần bổ sung"><ul class="opl-need__list">';
		foreach ( $need['places'] as $place ) {
			$field = 'opl-ten-' . $product['id'] . '-' . $place;
			echo '<li data-opl-need-one="' . (int) $product['id'] . '" data-opl-place="' . esc_attr( $place ) . '"><strong>' . esc_html( PhotoNeeds::PLACES[ $place ][0] ) . '</strong>' . ( in_array( $place, PhotoNeeds::EXTRA, true ) ? ' <small class="opl-muted">có thì tốt</small>' : '' ) . '<br><small>' . esc_html( PhotoNeeds::PLACES[ $place ][1] ) . '</small>';
			echo '<div class="opl-need__file"><input type="text" class="code" id="' . esc_attr( $field ) . '" readonly value="' . esc_attr( PhotoNeeds::file( $product['id'], $product['sku'], $place, $codes ) ) . '" onfocus="this.select();" aria-label="Tên tệp"> <button type="button" class="button button-small" data-opl-copy="' . esc_attr( $field ) . '">Chép tên</button> <label class="button button-small opl-cuts__one">Tải ảnh này lên<input type="file" class="screen-reader-text" accept="image/jpeg,image/png,image/webp"></label> <span class="opl-muted" data-opl-copied hidden>Đã chép.</span></div><div class="opl-cuts__said" role="status"></div></li>';
		}
		foreach ( $need['facts'] as $line ) {
			echo '<li>' . esc_html( $line ) . ' <a href="' . esc_url( (string) get_edit_post_link( $product['id'], 'raw' ) ) . '">Sửa trên website</a></li>';
		}
		echo $need['places'] || $need['facts'] ? '' : '<li>' . wp_kses_post( Html::badge( 'Không thiếu gì', 'ok' ) ) . '</li>';
		echo '</ul>';
		$this->added( $product['id'] );
		echo '</td></tr>';
	}

	/** Photos that were added before, and the way to take one out again. */
	private function added( int $product ): void {
		$photos = PhotoNeeds::added( $product );
		if ( ! $photos ) {
			return;
		}
		Html::form_start( 'opl_shopee_decor_need_drop', 'opl-need__added' );
		echo '<input type="hidden" name="product" value="' . (int) $product . '"><strong>Đã bổ sung:</strong> ';
		foreach ( $photos as $photo ) {
			echo '<span>' . wp_kses_post( Html::thumb( wp_get_attachment_image_url( $photo, 'thumbnail' ) ) ) . '#' . (int) $photo . '<br><button type="submit" class="button-link" name="photo" value="' . (int) $photo . '">Bỏ ra</button></span> ';
		}
		echo '</form>';
	}
}
