<?php
/**
 * One draft of the "Ghép 2 sàn" page: check, edit, let the AI write, create.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Catalog\ShopeeCatalog;
use Opalina\ShopeeSync\Catalog\ShopeeDraft;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;
use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Catalog\WooDraft;
use Opalina\ShopeeSync\Catalog\WooStandard;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CatalogDraftForm {

	const MAX_FOUND = 40;

	/** @var Plugin */
	private $plugin;

	/** @var int */
	private $shop_id = 0;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * @param array<string,mixed> $index Which products belong together, see CatalogPage::pair().
	 */
	public function render( int $shop_id, int $id, array $index ): void {
		$this->shop_id = $shop_id;
		$draft         = ( new DraftRepository() )->get( $shop_id, $id );
		if ( ! $draft ) {
			echo '<div class="opl-empty"><h2>Không có bản nháp này</h2></div>';
			return;
		}
		$wait = DraftRepository::WAIT === $draft['state'];
		echo '<div class="opl-card"' . ( $wait ? ' data-opl-refresh="8"' : '' ) . '><h2>' . esc_html( (string) $draft['title'] ) . ' ' . wp_kses_post( CatalogPage::state( $draft ) ) . '</h2>';
		echo '<p class="opl-muted">' . esc_html( DraftRepository::label( $draft ) ) . ' · cập nhật ' . Html::date( $draft['updated_at'], 'd/m/Y H:i' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		[ $item, $products, $status ] = CatalogPage::pair( $draft, $index );
		echo '<p>' . wp_kses_post( ProductLinks::both( $shop_id, $item, $products, $status ) ) . '</p>';
		if ( ! empty( $draft['data']['ai_model'] ) ) {
			echo '<p><span class="opl-ai">' . esc_html( ( DraftRepository::AUDIT === $draft['direction'] ? 'AI đã rà soát' : 'Bài do AI viết' ) . ', model ' . $draft['data']['ai_model'] ) . '</span></p>';
		} elseif ( ! $wait && isset( $draft['data']['units'] ) && WooDraft::ADD_VARIATIONS !== ( $draft['data']['mode'] ?? '' ) ) {
			echo '<p class="opl-muted">Bài ghép theo mẫu cố định, chưa dùng AI.</p>';
		}
		if ( '' !== (string) $draft['error'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( (string) $draft['error'] ) . '</p></div>';
		}
		$spare = CatalogPage::spare( $draft, $index );
		if ( '' !== $spare ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $spare ) . '</p></div>';
		}
		$this->result( $draft );
		if ( ! $wait ) {
			if ( in_array( $draft['direction'], DraftRepository::WRITES, true ) ) {
				CatalogSyncForm::result( $draft );
			}
			echo '<h3>' . esc_html( DraftRepository::AUDIT === $draft['direction'] ? 'AI thấy các điểm lệch' : 'Cần kiểm tra' ) . '</h3>';
			CatalogPage::issues( $draft['issues'], 30 );
			echo '<div class="opl-actions">';
			if ( in_array( $draft['direction'], DraftRepository::WRITES, true ) ) {
				CatalogSyncForm::buttons( $draft );
			}
			CatalogPage::draft_buttons( $draft );
			echo '</div>';
		} else {
			echo '<p>Trang tự tải lại khi xong. Có thể đóng trang, việc vẫn chạy ở nền.</p>';
		}
		echo '</div>';
		if ( in_array( $draft['direction'], DraftRepository::WRITES, true ) ) {
			if ( ! $wait && isset( $draft['data']['pictures'] ) ) {
				( new CatalogSyncForm() )->render( $shop_id, $draft );
			}
			return;
		}
		if ( $wait || DraftRepository::DONE === $draft['state'] || ! isset( $draft['data']['units'] ) ) {
			return;
		}
		if ( DraftRepository::TO_WOO === $draft['direction'] ) {
			$this->woo( $draft );
		} elseif ( DraftRepository::TO_SHOPEE === $draft['direction'] ) {
			$this->shopee( $draft );
		}
	}

	/**
	 * Links to the product once it exists.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private function result( array $draft ): void {
		$target = (int) $draft['target_id'];
		if ( ! $target || in_array( $draft['direction'], [ DraftRepository::AUDIT, DraftRepository::SYNC, DraftRepository::DECOR ], true ) ) {
			return;
		}
		if ( DraftRepository::TO_WOO === $draft['direction'] ) {
			echo '<p>Sản phẩm Woo <a href="' . esc_url( (string) get_edit_post_link( $target ) ) . '"><strong>#' . (int) $target . '</strong></a>' . ( DraftRepository::DONE === $draft['state'] ? ' đã tạo ở trạng thái nháp. Mở ra đọc lại, rồi bấm Đăng trong WooCommerce.' : ' đang tạo dở. Sửa bên dưới rồi bấm tạo để làm tiếp, plugin không tạo thêm sản phẩm thứ hai.' ) . '</p>';
			return;
		}
		echo '<p>Sản phẩm Shopee <strong>' . (int) $target . '</strong>' . ( DraftRepository::DONE === $draft['state'] ? ( empty( $draft['data']['hidden'] ) ? ' đang hiện với người mua.' : ' đã tạo và đang ẩn. Kiểm tra trong Kênh Người Bán → Sản phẩm của tôi → Đã ẩn, rồi cho hiện.' ) : ' đã có trên Shopee (đang ẩn) nhưng chưa đủ phân loại. Chỉ sửa được phân loại ở đây; tên, ảnh và mô tả sửa trong Kênh Người Bán.' ) . '</p>';
		if ( DraftRepository::DONE === $draft['state'] && ! empty( $draft['data']['hidden'] ) && ! WooDraft::blocked( $draft['issues'] ) ) {
			Html::form_start( 'opl_shopee_catalog_draft' );
			echo '<input type="hidden" name="id" value="' . (int) $draft['id'] . '"><button type="submit" class="button button-primary" name="go" value="publish" onclick="return confirm(\'Cho người mua thấy sản phẩm này trên Shopee?\');">Cho hiện trên Shopee</button></form>';
		}
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	private function form_start( array $draft ): void {
		Html::form_start( 'opl_shopee_catalog_draft', 'opl-draft' );
		echo '<input type="hidden" name="id" value="' . (int) $draft['id'] . '">';
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	private function form_end( array $draft, string $create, string $confirm ): void {
		echo '<p class="opl-draft__go"><button type="submit" class="button" name="go" value="save">Lưu và kiểm tra lại</button> ';
		if ( WooDraft::ADD_VARIATIONS !== ( $draft['data']['mode'] ?? '' ) ) {
			$ready = $this->plugin->ai()->ready();
			echo '<button type="submit" class="button opl-ai" name="go" value="ai"' . disabled( $ready, false, false ) . ' onclick="return confirm(\'AI viết lại tên, mô tả, thẻ và SEO. Phần đang sửa tay sẽ bị thay. Tiếp tục?\');">Viết lại bằng AI</button> ';
		}
		echo '<button type="submit" class="button button-primary" name="go" value="create" onclick="return confirm(\'' . esc_js( $confirm ) . '\');">' . esc_html( $create ) . '</button></p></form>';
	}

	private static function open( string $title ): void {
		echo '<div class="opl-card"><h2>' . esc_html( $title ) . '</h2><table class="form-table"><tbody>';
	}

	private static function close(): void {
		echo '</tbody></table></div>';
	}

	/**
	 * @param int $max Counter shown under the field, 0 = none.
	 */
	private static function text( string $name, string $label, string $value, int $max = 0, string $hint = '' ): void {
		echo '<tr><th scope="row"><label for="opl-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="large-text" id="opl-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $max ? ' data-opl-count="' . (int) $max . '"' : '' ) . '>';
		echo '' !== $hint ? '<p class="description">' . esc_html( $hint ) . '</p>' : '';
		echo '</td></tr>';
	}

	private static function check( string $name, bool $on, string $label ): void {
		echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . '> ' . esc_html( $label ) . '</label></p>';
	}

	/* ---------- Shopee → Woo ---------- */

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	private function woo( array $draft ): void {
		$data = $draft['data'];
		$new  = WooDraft::NEW_PRODUCT === $data['mode'];
		$this->form_start( $draft );
		if ( $new ) {
			self::open( 'Bài sản phẩm' );
			self::text( 'name', 'Tên sản phẩm', $data['name'], 80, 'Kiểu của website: Loại + Đá/kiểu + kích thước – Bạc S925…' );
			if ( $data['tiers'] ) {
				self::text( 'sku', 'SKU chung', $data['sku'], 0, 'SKU của sản phẩm cha, khác với SKU của từng phân loại.' . ( ! empty( $data['ai_sku'] ) && $data['ai_sku'] !== $data['sku'] ? ' AI đề xuất: ' . $data['ai_sku'] : '' ) );
			}
			echo '<tr><th scope="row"><label for="opl-short">Mô tả ngắn</label></th><td><textarea class="large-text" rows="3" id="opl-short" name="short" data-opl-count="' . (int) WooDraft::SHORT_MAX . '">' . esc_textarea( $data['short'] ) . '</textarea></td></tr>';
			echo '<tr><th scope="row">Mô tả dài</th><td>';
			wp_editor(
				$data['description'],
				'opl_description',
				[
					'textarea_name' => 'description',
					'textarea_rows' => 22,
					'media_buttons' => false,
				]
			);
			echo '</td></tr>';
			self::close();
		}
		$this->woo_units( $data );
		if ( $new ) {
			$this->woo_standard( $data );
			$this->images( $data['images'], null );
		}
		echo '<div class="opl-card"><h2>Khi tạo</h2>';
		self::check( 'write_skus', ! empty( $data['write_skus'] ), 'Ghi SKU ở trên lên Shopee nếu Shopee đang khác hoặc trống (chỉ sửa SKU)' );
		self::check( 'link_stock', ! empty( $data['link_stock'] ), 'Chọn các SKU này vào đồng bộ tồn kho' );
		echo '<p class="opl-muted">Tồn Woo lấy đúng số đang có trên Shopee lúc tạo.' . ( $new ? ' Cuối bài, plugin tự thêm liên kết tới danh mục và hashtag như các bài khác của website.' : '' ) . '</p></div>';
		$this->form_end( $draft, $new ? 'Tạo sản phẩm Woo (nháp)' : 'Thêm các phân loại vào Woo', $new ? 'Tạo sản phẩm trên website ở trạng thái nháp?' : 'Thêm các phân loại này vào sản phẩm Woo? Phân loại mới hiện ngay trên website nếu sản phẩm đang đăng.' );
	}

	/**
	 * @param array<string,mixed> $data WooDraft data.
	 */
	private function woo_units( array $data ): void {
		echo '<div class="opl-card"><h2>' . ( $data['tiers'] ? 'Phân loại, giá và SKU' : 'Giá và SKU' ) . '</h2>';
		$this->options( $data['tiers'], 'options', 0 );
		if ( ! empty( $data['percent'] ) ) {
			echo '<p class="opl-muted">Giá Shopee đã trừ lại ' . esc_html( PriceRule::text( (float) $data['percent'] ) ) . ' % theo danh mục. Đổi danh mục rồi bấm Lưu thì giá chưa sửa tay được tính lại.</p>';
		}
		echo '<table class="widefat striped"><thead><tr><th>Phân loại</th><th>SKU</th><th class="num">Giá trên Shopee</th><th>Giá gốc (₫)</th><th>Giá khuyến mãi (₫)</th><th class="num">Tồn Shopee</th></tr></thead><tbody>';
		foreach ( $data['units'] as $unit ) {
			$name = 'units[' . (int) $unit['id'] . ']';
			echo '<tr><td>' . esc_html( $unit['options'] ? implode( ' / ', $unit['options'] ) : '—' ) . '</td>';
			echo '<td><input type="text" name="' . esc_attr( $name ) . '[sku]" value="' . esc_attr( $unit['sku'] ) . '">' . wp_kses_post( self::proposed( $unit['sku'], (string) ( $unit['ai_sku'] ?? '' ) ) ) . '</td>';
			echo '<td class="num">' . esc_html( self::on_shopee( $unit['on_shopee'] ?? [] ) ) . '</td>';
			echo '<td><input type="text" inputmode="numeric" class="small-text opl-price" name="' . esc_attr( $name ) . '[regular]" value="' . esc_attr( (string) $unit['regular'] ) . '"></td>';
			echo '<td><input type="text" inputmode="numeric" class="small-text opl-price" name="' . esc_attr( $name ) . '[sale]" value="' . esc_attr( (string) $unit['sale'] ) . '"></td>';
			echo '<td class="num">' . Html::number( $unit['stock'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table></div>';
	}

	/**
	 * @param array<int,int|null> $prices Price before discounts and price now, in whole units.
	 */
	private static function on_shopee( array $prices ): string {
		$prices = array_filter( $prices );
		return $prices ? implode( ' / ', array_map( 'number_format_i18n', $prices ) ) : '—';
	}

	/** Beside a SKU: where it comes from, when the AI had a say. */
	private static function proposed( string $sku, string $proposed ): string {
		if ( '' === $proposed ) {
			return '';
		}
		return '<br><small class="opl-ai">' . ( $proposed === $sku ? 'AI đề xuất' : 'AI đề xuất ' . esc_html( $proposed ) ) . '</small>';
	}

	/**
	 * Names of the variation options.
	 *
	 * @param array<int,array<string,mixed>> $tiers Tiers.
	 * @param string                         $key   options|labels.
	 */
	private function options( array $tiers, string $key, int $max ): void {
		foreach ( $tiers as $t => $tier ) {
			echo '<p><strong>' . esc_html( $tier['name'] ) . ':</strong> ';
			foreach ( $tier[ $key ] as $i => $option ) {
				echo '<input type="text" name="options[' . (int) $t . '][' . (int) $i . ']" value="' . esc_attr( $option ) . '"' . ( $max ? ' maxlength="' . (int) $max . '"' : '' ) . ' title="' . esc_attr( $tier['options'][ $i ] ) . '"> ';
			}
			echo '</p>';
		}
	}

	/**
	 * @param array<string,mixed> $data WooDraft data.
	 */
	private function woo_standard( array $data ): void {
		self::open( 'Theo chuẩn của website' );
		if ( $data['template'] ) {
			echo '<tr><th scope="row">Sản phẩm mẫu</th><td><a href="' . esc_url( (string) get_permalink( (int) $data['template'] ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( (int) $data['template'] ) ) . '</a></td></tr>';
		}
		echo '<tr><th scope="row">Danh mục</th><td>';
		foreach ( WooStandard::terms( 'product_cat' ) as $id => $term ) {
			echo '<label class="opl-choice"><input type="checkbox" name="categories[]" value="' . (int) $id . '"' . checked( in_array( $id, $data['categories'], true ), true, false ) . '> ' . esc_html( $term['name'] ) . '</label> ';
		}
		echo '</td></tr>';
		foreach ( $data['attributes'] as $taxonomy => $attribute ) {
			echo '<tr><th scope="row">' . esc_html( $attribute['label'] ) . '</th><td><select name="attributes[' . esc_attr( (string) $taxonomy ) . ']"><option value="0">Chưa rõ, bỏ trống</option>';
			foreach ( WooStandard::terms( (string) $taxonomy ) as $id => $term ) {
				echo '<option value="' . (int) $id . '"' . selected( (int) $attribute['term'], $id, false ) . '>' . esc_html( $term['name'] ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		self::text( 'tags', 'Thẻ', implode( ', ', $data['tags'] ), 0, 'Cách nhau bằng dấu phẩy.' );
		self::text( 'seo_title', 'Tiêu đề SEO', $data['seo']['title'], 60 );
		self::text( 'seo_description', 'Mô tả SEO', $data['seo']['description'], 160 );
		self::text( 'seo_keyword', 'Từ khóa chính', $data['seo']['keyword'] );
		self::close();
	}

	/**
	 * @param array<int,string|int> $images Addresses or attachment ids.
	 * @param int|null              $max    Limit of the platform.
	 */
	private function images( array $images, ?int $max ): void {
		echo '<div class="opl-card"><h2>Ảnh</h2><p class="opl-muted">Ảnh đầu là ảnh đại diện. Bỏ dấu ảnh không dùng' . ( $max ? ', tối đa ' . (int) $max . ' ảnh. ' . esc_html( CatalogSyncForm::STANDARD ) : '.' ) . '</p><input type="hidden" name="has_images" value="1"><div class="opl-images">';
		foreach ( $images as $i => $image ) {
			$url = is_int( $image ) ? (string) wp_get_attachment_image_url( $image, 'thumbnail' ) : $image;
			echo '<label><input type="checkbox" name="images[]" value="' . (int) $i . '" checked><img loading="lazy" alt="" src="' . esc_url( $url ) . '"></label>';
		}
		echo '</div></div>';
	}

	/* ---------- Woo → Shopee ---------- */

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	private function shopee( array $draft ): void {
		$data  = $draft['data'];
		$rules = $data['rules'];
		$this->category_search( $draft );
		$this->form_start( $draft );
		self::open( 'Bài đăng Shopee' );
		self::text( 'name', 'Tên sản phẩm', $data['name'], $rules['name'][1], 'Không ký hiệu đặc biệt, không "giảm giá", "bán chạy"; không từ nào lặp quá 3 lần.' );
		echo '<tr><th scope="row"><label for="opl-description">Mô tả</label></th><td><textarea class="large-text" rows="20" id="opl-description" name="description" data-opl-count="' . (int) $rules['description'][1] . '">' . esc_textarea( $data['description'] ) . '</textarea><p class="description">Chữ thường, không HTML, không liên kết, không số điện thoại.</p></td></tr>';
		$this->category( $data );
		$this->brand( $data );
		self::close();

		self::open( 'Thuộc tính của ngành hàng' );
		foreach ( $rules['attributes'] as $attribute ) {
			self::attribute( $attribute, $data['attributes'][ $attribute['id'] ] ?? null );
		}
		if ( ! $rules['attributes'] ) {
			echo '<tr><td>Ngành này không có thuộc tính.</td></tr>';
		}
		self::close();

		echo '<div class="opl-card"><h2>Phân loại và giá</h2>';
		$this->options( $data['tiers'], 'labels', (int) $rules['option'] );
		if ( isset( $data['percent'] ) ) {
			echo '<p class="opl-muted">Giá Shopee bằng giá website cộng ' . esc_html( PriceRule::text( (float) $data['percent'] ) ) . ' % theo danh mục' . ( $data['chain'] ? '; combo bằng mặt dây cộng ' . esc_html( Money::format( 100 * (int) $data['chain'] ) ) : '' ) . '. Mức này đặt ở Shopee Sync → Ghép 2 sàn → tab Tiêu chuẩn và kiểm tra.</p>';
		}
		echo '<table class="widefat striped"><thead><tr><th>Phân loại</th><th>SKU (theo Woo)</th><th class="num">Giá website</th><th>Giá Shopee (₫)</th><th class="num">Tồn sẽ đăng</th></tr></thead><tbody>';
		foreach ( $data['units'] as $unit ) {
			echo '<tr><td>' . esc_html( '' !== $unit['label'] ? $unit['label'] : '—' ) . '</td><td><code>' . esc_html( '' !== $unit['sku'] ? $unit['sku'] : 'chưa có' ) . '</code></td><td class="num">' . ( isset( $unit['woo_price'] ) ? esc_html( number_format_i18n( $unit['woo_price'] ) ) : '—' ) . '</td><td><input type="text" inputmode="numeric" class="small-text opl-price" name="units[' . (int) $unit['id'] . '][price]" value="' . esc_attr( (string) $unit['price'] ) . '"></td><td class="num">' . Html::number( $unit['stock'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table></div>';

		$this->parcel( $data );
		$this->images( array_map( 'intval', $data['images'] ), (int) $rules['images'][1] );
		echo '<div class="opl-card"><h2>Khi tạo</h2>';
		self::check( 'link_stock', ! empty( $data['link_stock'] ), 'Chọn các SKU này vào đồng bộ tồn kho' );
		echo '<p class="opl-muted">Sản phẩm được tạo ở trạng thái ẩn. Xem lại trong Kênh Người Bán rồi mới cho hiện.</p></div>';
		$this->form_end( $draft, 'Tạo sản phẩm Shopee (ẩn)', 'Tạo sản phẩm này trên Shopee ở trạng thái ẩn?' );
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	private function category_search( array $draft ): void {
		echo '<form method="get" class="opl-filter"><input type="hidden" name="page" value="' . esc_attr( CatalogPage::SLUG ) . '"><input type="hidden" name="view" value="draft"><input type="hidden" name="id" value="' . (int) $draft['id'] . '">';
		echo '<label>Tìm ngành hàng khác <input type="search" name="cat_q" value="' . esc_attr( self::search() ) . '" placeholder="vd. mặt dây, bông tai bạc"></label> ';
		submit_button( 'Tìm', 'secondary', '', false );
		echo ' <span class="opl-muted">Kết quả hiện trong ô Ngành hàng bên dưới. Lưu phần đang sửa trước khi tìm.</span></form>';
	}

	private static function search(): string {
		return isset( $_GET['cat_q'] ) ? sanitize_text_field( wp_unslash( $_GET['cat_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc.
	}

	/**
	 * The current category, those the shop already sells in, and search results.
	 *
	 * @param array<string,mixed> $data ShopeeDraft data.
	 */
	private function category( array $data ): void {
		$choices = [ (int) $data['category_id'] => $data['rules']['category'] ];
		$error   = '';
		try {
			$tree = ShopeeStandard::categories( $this->plugin->context()->api );
			foreach ( ( new ShopeeCatalog() )->bases( $this->shop_id ) as $base ) {
				$id = (int) ( $base['category_id'] ?? 0 );
				if ( isset( $tree[ $id ] ) ) {
					$choices[ $id ] = ShopeeStandard::path( $tree, $id )['name'];
				}
			}
			$words = array_filter( explode( ' ', Text::fold( self::search() ) ) );
			$found = 0;
			foreach ( $words ? $tree : [] as $id => $category ) {
				if ( ! $category['leaf'] || $found >= self::MAX_FOUND ) {
					continue;
				}
				$path = ShopeeStandard::path( $tree, $id )['name'];
				if ( ! array_diff( $words, explode( ' ', Text::fold( $path ) ) ) ) {
					$choices[ $id ] = $path;
					++$found;
				}
			}
			if ( $words && ! $found ) {
				$error = 'Không có ngành hàng nào khớp "' . self::search() . '".';
			}
		} catch ( SyncException $e ) {
			$error = 'Chưa tải được danh sách ngành hàng: ' . $e->getMessage();
		}
		echo '<tr><th scope="row"><label for="opl-category">Ngành hàng</label></th><td><select id="opl-category" name="category_id" class="opl-wide">';
		foreach ( $choices as $id => $name ) {
			echo '<option value="' . (int) $id . '"' . selected( (int) $data['category_id'], $id, false ) . '>' . esc_html( '' !== $name ? $name : 'Ngành ' . $id ) . '</option>';
		}
		echo '</select><p class="description">Đổi ngành rồi bấm Lưu: plugin tải lại thuộc tính và giới hạn của ngành mới.</p>';
		echo '' !== $error ? '<p class="opl-bad">' . esc_html( $error ) . '</p>' : '';
		echo '</td></tr>';
	}

	/**
	 * @param array<string,mixed> $data ShopeeDraft data.
	 */
	private function brand( array $data ): void {
		echo '<tr><th scope="row"><label for="opl-brand">Thương hiệu</label></th><td><select id="opl-brand" name="brand"><option value="0">' . esc_html( ShopeeDraft::NO_BRAND ) . '</option>';
		foreach ( $data['rules']['brands'] as $id => $name ) {
			if ( $id ) {
				echo '<option value="' . (int) $id . '"' . selected( (int) $data['brand']['id'], $id, false ) . '>' . esc_html( $name ) . '</option>';
			}
		}
		echo '</select><p class="description">Chỉ chọn được thương hiệu Shopee đã duyệt cho ngành này.</p></td></tr>';
	}

	/**
	 * @param array<string,mixed>      $attribute Attribute of the rules.
	 * @param array<string,mixed>|null $value     Its value.
	 */
	private static function attribute( array $attribute, ?array $value ): void {
		$name  = 'attributes[' . (int) $attribute['id'] . ']';
		$multi = in_array( $attribute['type'], [ ShopeeStandard::MULTI, ShopeeStandard::MULTI_COMBO ], true );
		$free  = in_array( $attribute['type'], ShopeeStandard::FREE, true );
		$from  = [
			'woo'     => 'theo website',
			'shopee'  => 'theo sản phẩm Shopee tương tự',
			'suggest' => 'Shopee gợi ý',
			'ai'      => 'AI chọn',
		][ $value['from'] ?? '' ] ?? '';
		echo '<tr><th scope="row">' . esc_html( $attribute['name'] ) . ( $attribute['required'] ? ' <span class="opl-bad">*</span>' : '' ) . '</th><td>';
		// Trường ẩn để phân biệt "bỏ chọn hết" với "biểu mẫu không có trường này".
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[sent]" value="1">';
		if ( $attribute['values'] ) {
			echo '<select name="' . esc_attr( $name ) . '[values][]"' . ( $multi ? ' multiple size="5"' : '' ) . '>' . ( $multi ? '' : '<option value="">Bỏ trống</option>' );
			foreach ( $attribute['values'] as $id => $label ) {
				echo '<option value="' . (int) $id . '"' . selected( in_array( $id, $value['values'] ?? [], true ), true, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select> ';
		}
		if ( $free ) {
			echo '<input type="text" name="' . esc_attr( $name ) . '[text]" value="' . esc_attr( $value['text'] ?? '' ) . '" placeholder="' . esc_attr( $attribute['values'] ? 'hoặc nhập giá trị khác' : '' ) . '"> ';
		}
		if ( $attribute['units'] ) {
			echo '<select name="' . esc_attr( $name ) . '[unit]">';
			foreach ( $attribute['units'] as $unit ) {
				echo '<option' . selected( $value['unit'] ?? '', $unit, false ) . '>' . esc_html( $unit ) . '</option>';
			}
			echo '</select> ';
		}
		echo '' !== $from ? '<span class="opl-muted">' . esc_html( $from ) . '</span>' : '';
		echo '</td></tr>';
	}

	/**
	 * @param array<string,mixed> $data ShopeeDraft data.
	 */
	private function parcel( array $data ): void {
		self::open( 'Gói hàng và vận chuyển' );
		echo '<tr><th scope="row">Cân nặng</th><td><input type="number" min="1" max="100000" class="small-text" name="weight" value="' . esc_attr( (string) (int) round( 1000 * (float) $data['weight'] ) ) . '"> gam</td></tr>';
		echo '<tr><th scope="row">Kích thước</th><td>';
		foreach ( [ 'length', 'width', 'height' ] as $i => $side ) {
			echo ( $i ? ' × ' : '' ) . '<input type="number" min="0" max="500" class="small-text" name="' . esc_attr( $side ) . '" value="' . esc_attr( (string) $data['size'][ $i ] ) . '">';
		}
		echo ' cm (dài × rộng × cao)</td></tr><tr><th scope="row">Đơn vị vận chuyển</th><td>';
		foreach ( $data['rules']['channels'] as $channel ) {
			echo '<label class="opl-choice"><input type="checkbox" name="channels[]" value="' . (int) $channel['id'] . '"' . checked( in_array( $channel['id'], $data['channels'], true ), true, false ) . '> ' . esc_html( $channel['name'] ) . '</label> ';
		}
		$days = $data['rules']['days'];
		echo '</td></tr><tr><th scope="row">Hàng đặt trước</th><td><input type="number" min="0" max="60" class="small-text" name="days" value="' . esc_attr( (string) $data['days'] ) . '"> ngày chuẩn bị hàng <span class="opl-muted">(0 = hàng có sẵn' . ( $days[1] ? '; ngành này cho ' . (int) $days[0] . '–' . (int) $days[1] . ' ngày' : '' ) . ')</span></td></tr>';
		self::close();
	}
}
