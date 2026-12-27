<?php
/**
 * "Cập nhật mẫu" part of the "Trang trí" tab: products that still show pictures made with an older drawing of the style
 * they wear, what each of those pictures would become, and the button that brings them up to date.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\Redrawn;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

final class DecorRenew {

	const FILTERS = [
		'shopee' => 'Cũ trên Shopee',
		'woo'    => 'Cũ trên website',
		'look'   => 'Phải xem riêng',
	];

	/** Bên nào được ghi khi bấm nút. */
	const TO = [
		'both'   => 'Shopee và website, bên nào còn cũ',
		'shopee' => 'Chỉ Shopee',
		'woo'    => 'Chỉ website',
	];

	/** Nói lại bấy nhiêu lần vẽ lại gần nhất. */
	const NEWS = 6;

	/** @var Plugin */
	private $plugin;

	/** @var DecorRows */
	private $decor;

	/** @var CatalogDecor Draws the pictures. */
	private $page;

	public function __construct( Plugin $plugin, DecorRows $decor, CatalogDecor $page ) {
		$this->plugin = $plugin;
		$this->decor  = $decor;
		$this->page   = $page;
	}

	/**
	 * The sides one press of the button changes.
	 *
	 * @param array<string,array<string,mixed>> $about A product in Redrawn::board().
	 * @param string                            $to    One of TO.
	 * @return array<string,array<string,mixed>>
	 */
	public static function ready( array $about, string $to ): array {
		return array_filter(
			$about,
			static function ( array $one, string $side ) use ( $to ): bool {
				return '' === $one['look'] && in_array( $to, [ $side, 'both' ], true );
			},
			ARRAY_FILTER_USE_BOTH
		);
	}

	/** @param mixed $to Raw. */
	public static function to( $to ): string {
		return is_string( $to ) && isset( self::TO[ $to ] ) ? $to : 'both';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows    DecorRows::every().
	 * @param array<int,array<string,mixed>> $state   Listing or product => its last change.
	 * @param int                            $shop_id Shop.
	 */
	public function render( array $rows, array $state, int $shop_id ): void {
		$busy  = array_map( 'intval', array_keys( array_column( $state, 'state', 'source_id' ), DraftRepository::WAIT, true ) );
		$board = Redrawn::board( $this->decor, $rows, $busy );
		if ( ! $busy ) {
			StyleWatch::note( StyleWatch::counts( StyleWatch::board( $this->decor, $rows, $this->decor->config->goals( $this->decor->frames ) ) ), Redrawn::counts( $board ) );
		}
		if ( $busy ) {
			echo '<div class="notice notice-info inline" data-opl-refresh="15"><p><strong>Đang đổi ảnh ở nền, còn ' . count( $busy ) . ' sản phẩm.</strong> Mỗi sản phẩm mất khoảng nửa phút. Trang tự tải lại; có thể đóng trang.</p></div>';
		}
		$this->intro( $rows, $board );
		$this->table( $rows, $board, $state, $shop_id );
	}

	/**
	 * @param array<int,array<string,mixed>>               $rows  Rows.
	 * @param array<int,array<string,array<string,mixed>>> $board Redrawn::board().
	 */
	private function intro( array $rows, array $board ): void {
		$using = [];
		$web   = DecorRows::alone( $rows );
		foreach ( StyleWatch::SIDES as $side => $label ) {
			$using[ $side ] = count( array_filter( array_column( array_column( 'shopee' === $side ? $rows : $web, 'using' ), $side ) ) );
		}
		echo '<div class="opl-card"><h2>Bài đang đăng ảnh theo bản vẽ cũ</h2><p>Khi một mẫu trong <a href="' . esc_url( CatalogDecor::url( [ 'part' => 'library' ] ) ) . '">Kho mẫu</a> được vẽ lại, ảnh đã đăng vẫn giữ như cũ. Trang này tìm các bài đó, cho xem trước, rồi thay những tấm đã đổi. Mẫu đang dùng và các tấm khác giữ nguyên. <strong>Chỉ ghi khi bấm nút</strong>, và khôi phục được ở Shopee Sync → Ghép 2 sàn → tab Bản nháp.</p><div class="opl-kpis">';
		foreach ( StyleWatch::SIDES as $side => $label ) {
			$old = count( array_column( $board, $side ) );
			Html::kpi( $label . ' cần cập nhật', Html::number( $old ), $using[ $side ] ? 'trên ' . $using[ $side ] . ' sản phẩm đang dùng ảnh trang trí' : 'chưa sản phẩm nào dùng ảnh trang trí' );
		}
		echo '</div>';
		$news = array_slice( Redrawn::news( $this->decor->frames ), 0, self::NEWS );
		echo $news ? '<h3>Mẫu vừa đổi gì</h3><ul class="opl-news">' : '';
		foreach ( $news as $one ) {
			echo '<li><strong>' . esc_html( $this->decor->frames->name( $one['style'] ) . ', ' . mb_strtolower( Frames::KINDS[ $one['kind'] ] ?? '' ) ) . '</strong> <small class="opl-muted">' . esc_html( (string) wp_date( 'd/m/Y', $one['at'] ) ) . '</small><br>' . esc_html( $one['note'] ) . '</li>';
		}
		echo $news ? '</ul>' : '';
		echo '</div>';
	}

	/**
	 * @param array<int,array<string,mixed>>               $rows    Rows.
	 * @param array<int,array<string,array<string,mixed>>> $board   Redrawn::board().
	 * @param array<int,array<string,mixed>>               $state   Listing or product => its last change.
	 * @param int                                          $shop_id Shop.
	 */
	private function table( array $rows, array $board, array $state, int $shop_id ): void {
		$found = [ '' => $board ];
		foreach ( array_keys( self::FILTERS ) as $key ) {
			$found[ $key ] = array_filter(
				$board,
				static function ( array $about ) use ( $key ): bool {
					return 'look' === $key ? (bool) array_filter( array_column( $about, 'look' ) ) : isset( $about[ $key ] );
				}
			);
		}
		$options = [];
		foreach ( [ '' => 'Tất cả' ] + self::FILTERS as $key => $label ) {
			$options[ $key ] = $label . ' (' . count( $found[ $key ] ) . ')';
		}
		$show   = CatalogPage::param( 'show' );
		$show   = isset( $options[ $show ] ) ? $show : '';
		$search = CatalogPage::param( 's' );
		$list   = CatalogDecor::filter( array_intersect_key( $rows, $found[ $show ] ), '', $search );
		$slice  = CatalogPage::slice( $list );
		$ready  = 0;
		$unseen = [];
		foreach ( $list as $id => $row ) {
			$unseen[ $id ] = $this->unseen( $row, $board[ $id ] );
			$ready        += self::ready( $board[ $id ], 'both' ) && ! $unseen[ $id ] ? 1 : 0;
		}
		echo '<div class="opl-card"><h2>Xem trước rồi cập nhật</h2>';
		if ( ! $board ) {
			echo '<div class="opl-empty"><h2>Không có bài nào cũ</h2><p>Mọi ảnh trang trí đang đăng đều đúng bản vẽ mới nhất. Khi Kho mẫu đổi, số bài cần cập nhật hiện ở tên tab Trang trí và ở menu.</p></div></div>';
			return;
		}
		CatalogPage::filter_bar( CatalogDecor::VIEW, 'show', $options, $show, $search, [ 'part' => 'renew' ] );
		Html::form_start( 'opl_shopee_decor_renew' );
		echo '<input type="hidden" name="show" value="' . esc_attr( $show ) . '"><input type="hidden" name="s" value="' . esc_attr( $search ) . '">';
		$blocked = '' !== Composer::problem() || '' !== $this->plugin->sync_blocker();
		echo '<div class="opl-actions opl-decor__go"><label>Ghi vào <select name="to">';
		foreach ( self::TO as $to => $label ) {
			echo '<option value="' . esc_attr( $to ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <button type="submit" class="button button-primary button-hero" name="go" value="all"' . disabled( $blocked || ! $ready, true, false ) . ' onclick="return confirm(\'Cập nhật ảnh của ' . (int) $ready . ' sản phẩm theo bản vẽ mới?\');">Cập nhật cả ' . (int) $ready . ' sản phẩm</button> <button type="submit" class="button" name="go" value="rows"' . disabled( $blocked, true, false ) . ' onclick="return confirm(\'Cập nhật ảnh của các dòng đã đánh dấu theo bản vẽ mới?\');">Chỉ cập nhật các dòng đã đánh dấu</button></div>';
		CatalogPage::top_pager( $slice );
		echo '<table class="widefat striped opl-catalog opl-decor opl-renew"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Đánh dấu mọi dòng đang hiện"></td><th>Sản phẩm</th><th>Ảnh đang đăng và ảnh mới</th><th>Cập nhật</th></tr></thead><tbody>';
		ProductLinks::prime( array_merge( [], ...array_map( [ self::class, 'product_ids' ], $slice['rows'] ) ) );
		$state = ( new DraftRepository() )->with_told( array_intersect_key( $state, $slice['rows'] ) );
		foreach ( $slice['rows'] as $id => $row ) {
			$this->row( (int) $id, $row, $board[ $id ], $state[ $id ] ?? null, $unseen[ $id ], $blocked, $shop_id );
		}
		echo $slice['rows'] ? '' : '<tr><td colspan="4">Không có sản phẩm nào khớp bộ lọc.</td></tr>';
		echo '</tbody></table><div class="tablenav">';
		CatalogPage::pager( $slice );
		echo '</div></form></div>';
	}

	/**
	 * Would a picture be missing because the AI has not looked at the photos yet?
	 *
	 * @param array<string,mixed>               $row   Row.
	 * @param array<string,array<string,mixed>> $about Its place in Redrawn::board().
	 */
	private function unseen( array $row, array $about ): bool {
		foreach ( $about as $one ) {
			if ( PhotoJob::holds( $this->decor->frames, $this->plugin->ai(), $row, $one['style'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @return int[]
	 */
	private static function product_ids( array $row ): array {
		return array_column( $row['products'], 'id' );
	}

	/**
	 * @param array<string,mixed>               $row   One of DecorRows::every().
	 * @param array<string,array<string,mixed>> $about Its place in Redrawn::board().
	 * @param array<string,mixed>|null          $draft Its last change.
	 */
	private function row( int $id, array $row, array $about, ?array $draft, bool $unseen, bool $blocked, int $shop_id ): void {
		$ready = self::ready( $about, 'both' );
		$first = current( $about );
		$args  = CatalogDecor::args( ( count( $about ) > 1 ? [ 'to' => 'both' ] : [] ) + $first['choice'] );
		echo '<tr><th class="check-column"><input type="checkbox" name="rows[]" value="' . (int) $id . '"' . disabled( ! $ready, true, false ) . ' aria-label="Đánh dấu sản phẩm này"></th><td class="opl-content__name"><a href="' . esc_url( CatalogDecor::item_url( $id, $args ) ) . '"><strong>' . esc_html( $row['products'][0]['name'] ) . '</strong></a>' . wp_kses_post( ProductLinks::both( $shop_id, (int) $row['item']['id'], self::product_ids( $row ), $row['item']['status'] ) ) . '</td><td class="opl-content__strips">';
		$urls = array_column( $row['shopee']['images'], 'url', 'image' );
		foreach ( $about as $side => $one ) {
			echo '<p class="opl-renew__side"><strong>' . esc_html( StyleWatch::SIDES[ $side ] ) . '</strong> · ' . esc_html( $this->decor->frames->name( $one['style'] ) ) . ' · ' . count( $one['pictures'] ) . ' ảnh</p><ul class="opl-pairs">';
			foreach ( $one['pictures'] as $picture ) {
				echo '<li><div>';
				if ( '' === $picture['before'] ) {
					echo '<span class="opl-pairs__none">chưa có</span>';
				} else {
					$this->page->picture( 'shopee' === $side ? [ 'url' => (string) ( $urls[ $picture['before'] ] ?? '' ) ] : [ 'id' => (int) $picture['before'] ] );
				}
				echo '<span aria-hidden="true">→</span>';
				if ( $picture['after'] ) {
					$this->page->picture( [ 'deco' => $picture['after'] ] );
				} else {
					echo '<span class="opl-pairs__none">bỏ</span>';
				}
				echo '</div><strong>' . esc_html( Frames::KINDS[ $picture['kind'] ] ?? '' ) . '</strong> <small class="opl-muted">' . esc_html( Redrawn::WHY[ $picture['why'] ] ) . '</small></li>';
			}
			echo '</ul>';
		}
		echo '</td><td class="opl-todo"><ul class="opl-issues">';
		foreach ( $about as $side => $one ) {
			if ( '' !== $one['look'] ) {
				echo '<li>' . wp_kses_post( Html::badge( StyleWatch::SIDES[ $side ] . ': phải xem riêng', 'warn' ) ) . ' <small class="opl-muted">' . esc_html( $one['look'] ) . '</small></li>';
			}
		}
		if ( $unseen ) {
			echo '<li>' . wp_kses_post( Html::badge( 'Chờ AI xem ảnh', 'warn' ) ) . ' <small class="opl-muted">cập nhật lúc này có thể thiếu tấm cận cảnh, nên nút cập nhật tất cả chưa tính sản phẩm này</small></li>';
		}
		echo '</ul>';
		if ( $ready ) {
			echo '<button type="submit" class="button button-primary" name="one" value="' . (int) $id . '"' . disabled( $blocked, true, false ) . ' onclick="return confirm(\'Cập nhật ảnh của sản phẩm này theo bản vẽ mới?\');">Cập nhật</button> ';
		}
		echo '<a class="button" href="' . esc_url( CatalogDecor::item_url( $id, $args ) ) . '">Xem cả bộ</a>';
		if ( $draft ) {
			echo '<p><a href="' . esc_url( CatalogPage::draft_url( (int) $draft['id'] ) ) . '">Lần đổi gần nhất</a> ' . wp_kses_post( CatalogPage::state( $draft ) ) . ( '' !== (string) $draft['error'] ? '<br><small class="opl-bad">' . esc_html( (string) $draft['error'] ) . '</small>' : '' ) . '</p>';
		}
		echo '</td></tr>';
	}
}
