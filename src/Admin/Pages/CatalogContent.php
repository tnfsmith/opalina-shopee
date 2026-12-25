<?php
/**
 * Tab "Ảnh và bài đăng" of the page "Ghép 2 sàn": which linked products do not show customers the same pictures, texts
 * and video on both platforms.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class CatalogContent {

	const FILTERS = [
		'todo'   => 'Cần xem',
		'images' => 'Ảnh khác nhau',
		'odd'    => 'Có thể ghép nhầm',
		'wide'   => 'Chưa ghép đủ phân loại',
		'text'   => 'Mô tả khác nhau',
		'poor'   => 'Ảnh Shopee chưa đủ nét',
		'video'  => 'Video chỉ có một bên',
		'ok'     => 'Đã thống nhất',
	];

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * @param array<int,array<string,mixed>> $drafts DraftRepository::all().
	 */
	public function render( int $shop_id, array $drafts ): void {
		$compare = new ContentCompare( $shop_id );
		$all     = $compare->states();
		$counts  = ContentCompare::totals( $all );
		$pending = $compare->pending();
		if ( array_sum( $pending ) && '' === $this->plugin->sync_blocker() ) {
			$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		}
		if ( ! Picture::available() ) {
			echo '<div class="notice notice-error inline"><p>Máy chủ chưa bật phần mở rộng <strong>GD</strong> của PHP nên không so và không chỉnh được ảnh. Nhờ nơi cho thuê máy chủ bật GD.</p></div>';
		} elseif ( array_sum( $pending ) ) {
			echo '<div class="notice notice-info inline" data-opl-refresh="20"><p>' . ( $pending['pictures'] ? 'Đang xem ' . (int) $pending['pictures'] . ' ảnh mới ở nền' : 'Đang so ảnh của ' . (int) $pending['products'] . ' sản phẩm ở nền' ) . ' để biết ảnh nào giống nhau. Trang tự tải lại; có thể đóng trang.</p></div>';
		}
		echo '<div class="opl-kpis">';
		self::tile( 'ok', 'Đã thống nhất', $counts, 'Trên ' . $counts['total'] . ' sản phẩm có ở cả hai sàn' );
		self::tile( 'images', 'Ảnh khác nhau', $counts, 'Thiếu ảnh ở một bên, khác thứ tự hoặc khác khung' );
		if ( $counts['odd'] ) {
			self::tile( 'odd', 'Có thể ghép nhầm', $counts, 'Hai bên không chung ảnh nào: xem lại SKU' );
		}
		if ( $counts['wide'] ) {
			self::tile( 'wide', 'Chưa ghép đủ phân loại', $counts, 'Bài Shopee bán nhiều loại hơn sản phẩm website' );
		}
		self::tile( 'text', 'Mô tả khác nhau', $counts, 'Nội dung giống dưới ' . (int) ( 100 * ContentSync::ALIKE ) . '%' );
		self::tile( 'poor', 'Ảnh Shopee chưa đủ nét', $counts, 'Có ảnh dưới ' . Picture::GOOD_SIDE . ' px' );
		self::tile( 'video', 'Video chỉ có một bên', $counts, 'Có trên Shopee hoặc website, chưa có bên kia' );
		echo '</div>';

		$filter = CatalogPage::param( 'show' );
		$filter = isset( self::FILTERS[ $filter ] ) ? $filter : '';
		$search = CatalogPage::param( 's' );
		$list   = CatalogPage::slice( self::filter( $all, $filter, $search ) );

		echo '<div class="opl-card"><h2>Ảnh, mô tả và video của sản phẩm có ở cả hai sàn</h2>';
		echo '<p>Bấm <strong>So và đồng bộ</strong> để chọn một bộ ảnh, một thứ tự và một nội dung dùng chung. Chưa có gì được ghi cho tới khi duyệt. Giá, tồn kho, SKU và ảnh của từng phân loại không bao giờ bị sửa ở đây.</p>';
		$options = [ '' => 'Tất cả (' . $counts['total'] . ')' ];
		foreach ( self::FILTERS as $key => $label ) {
			$options[ $key ] = $label . ' (' . ( $counts[ $key ] ?? $counts['total'] - $counts['ok'] ) . ')';
		}
		CatalogPage::filter_bar( 'content', 'show', $options, $filter, $search );

		$state = [];
		foreach ( $drafts as $draft ) {
			if ( DraftRepository::SYNC === $draft['direction'] ) {
				$state[ (int) $draft['source_id'] ] = $draft;
			}
		}
		$state = ( new DraftRepository() )->with_undone( array_intersect_key( $state, $list['rows'] ) );
		Html::form_start( 'opl_shopee_catalog_queue' );
		CatalogPage::top_pager( $list );
		echo '<table class="widefat striped opl-catalog"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Đánh dấu mọi dòng đang hiện"></td><th>Sản phẩm</th><th>Ảnh theo thứ tự đang hiện</th><th>So hai bên</th><th>Việc cần làm</th></tr></thead><tbody>';
		foreach ( $list['rows'] as $id => $row ) {
			self::row( $shop_id, (int) $id, $row, $state[ (int) $id ] ?? null );
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="5">' . ( $all ? 'Không có sản phẩm nào khớp bộ lọc.' : 'Chưa có sản phẩm nào có ở cả hai sàn. Ghép SKU ở tab So sánh 2 sàn trước.' ) . '</td></tr>';
		}
		echo '</tbody></table><p class="opl-muted opl-strip__legend"><span class="opl-strip__only"></span> Viền cam: ảnh này chưa có ở bên kia. <span class="opl-strip__frame"></span> Viền xanh nét đứt: hai bên cùng một ảnh nhưng khác khung hoặc cách cắt.</p><div class="tablenav"><div class="alignleft actions">';
		CatalogPage::button( 'op', 'sync', 'So các dòng đã chọn' );
		echo '</div>';
		CatalogPage::pager( $list );
		echo '</div></form></div>';
	}

	/**
	 * @param array<string,int> $counts ContentCompare::totals().
	 */
	private static function tile( string $filter, string $label, array $counts, string $hint ): void {
		$url = CatalogPage::list_url(
			[
				'view' => 'content',
				'show' => $filter,
			]
		);
		Html::kpi( $label, '<a href="' . esc_url( $url ) . '">' . Html::number( $counts[ $filter ] ) . '</a>', $hint );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows ContentCompare::states().
	 * @return array<int,array<string,mixed>> What needs work comes first.
	 */
	private static function filter( array $rows, string $filter, string $search ): array {
		$rows = array_filter(
			$rows,
			static function ( array $row ) use ( $filter, $search ): bool {
				if ( '' !== $filter && ! ContentCompare::is( $row['state'], $filter ) ) {
					return false;
				}
				$text = $row['item']['id'] . ' ' . $row['item']['name'] . ' ' . implode( ' ', array_column( $row['item']['units'], 'sku' ) );
				foreach ( $row['products'] as $product ) {
					$text .= ' ' . $product['id'] . ' ' . $product['name'] . ' ' . $product['sku'];
				}
				return Text::finds( $search, $text );
			}
		);
		$rank = array_flip( [ ContentSync::ODD, ContentSync::DIFFER, ContentSync::ORDER, ContentSync::FRAME, ContentSync::WIDE, ContentSync::WAIT, ContentSync::SAME ] );
		uasort(
			$rows,
			static function ( array $a, array $b ) use ( $rank ): int {
				return [ $a['state']['ok'], $rank[ $a['state']['images'] ], $a['item']['name'] ] <=> [ $b['state']['ok'], $rank[ $b['state']['images'] ], $b['item']['name'] ];
			}
		);
		return $rows;
	}

	/**
	 * @param array<string,mixed>      $row   ContentCompare row with state.
	 * @param array<string,mixed>|null $draft Its comparison.
	 */
	private static function row( int $shop_id, int $item_id, array $row, ?array $draft ): void {
		$ids  = array_column( $row['products'], 'id' );
		$main = $row['products'][0];
		echo '<tr><th class="check-column"><input type="checkbox" name="rows[]" value="item:' . (int) $item_id . '"></th><td class="opl-content__name"><strong>' . esc_html( $row['item']['name'] ) . '</strong>' . wp_kses_post( ProductLinks::shopee( $shop_id, $item_id, $row['item']['status'] ) );
		echo '<strong>' . esc_html( $main['name'] ) . '</strong>' . wp_kses_post( ProductLinks::woo( $main['id'] ) . ProductLinks::more( array_slice( $ids, 1 ) ) ) . '</td><td class="opl-content__strips">';
		self::strips( $row['shopee'], $row['products'], $row['pairs'], $row['framed'] );
		echo '</td><td>';
		self::verdict( $row['state'] );
		echo '</td><td class="opl-todo">';
		if ( $draft ) {
			echo '<p><a href="' . esc_url( CatalogPage::draft_url( (int) $draft['id'] ) ) . '">Bản so sánh</a> ' . wp_kses_post( CatalogPage::state( $draft ) ) . '</p>';
		}
		$sku = in_array( $row['state']['images'], [ ContentSync::ODD, ContentSync::WIDE ], true ); // Phải ghép đúng món trước, đồng bộ sau.
		if ( $sku ) {
			CatalogPage::link_to( $item_id, $main['id'], 'Xem và sửa SKU', 'button button-primary' );
		}
		if ( ! $draft || in_array( $draft['state'], [ DraftRepository::DONE, DraftRepository::ERROR ], true ) ) {
			CatalogPage::button( 'one', 'sync:item:' . $item_id, $draft ? 'So lại' : 'So và đồng bộ', $row['state']['ok'] || $draft || $sku ? 'button' : 'button button-primary' );
		}
		echo '</td></tr>';
	}

	/**
	 * Pictures of both sides under each other, in the order customers see them.
	 *
	 * @param array<string,mixed>            $shopee   ContentSync::shopee().
	 * @param array<int,array<string,mixed>> $products WooCatalog::content().
	 * @param array<string,int>              $pairs    ContentSync::pairs().
	 * @param string[]                       $framed   ContentSync::framed().
	 */
	private static function strips( array $shopee, array $products, array $pairs, array $framed ): void {
		echo '<div class="opl-strip"><span class="opl-strip__side">Shopee</span><ol>';
		foreach ( $shopee['images'] as $image ) {
			self::cell( self::shopee_thumb( $image['url'] ), $image['url'], isset( $pairs[ $image['image'] ] ) || in_array( $image['image'], $shopee['extras'], true ) ? '' : 'Website chưa có ảnh này', in_array( $image['image'], $framed, true ) );
		}
		echo $shopee['images'] ? '' : '<li class="opl-strip__none">chưa có ảnh</li>';
		echo '</ol></div><div class="opl-strip"><span class="opl-strip__side">Website</span><ol>';
		$images = array_values( array_unique( array_merge( [], ...array_column( $products, 'images' ) ) ) );
		$extras = array_merge( [], ...array_column( $products, 'extras' ) ); // Ảnh ghép thêm của bộ trang trí: có trên trang, nhưng bên kia không cần có tấm giống hệt.
		$frames = array_intersect_key( $pairs, array_flip( $framed ) );
		foreach ( array_slice( $images, 0, 12 ) as $id ) {
			self::cell( (string) wp_get_attachment_image_url( $id, 'thumbnail' ), (string) wp_get_attachment_image_url( $id, 'full' ), in_array( $id, $pairs, true ) || in_array( $id, $extras, true ) ? '' : 'Shopee chưa có ảnh này', in_array( $id, $frames, true ) );
		}
		if ( count( $images ) > 12 ) {
			echo '<li class="opl-strip__none">+' . (int) ( count( $images ) - 12 ) . '</li>';
		}
		echo $images ? '' : '<li class="opl-strip__none">chưa có ảnh</li>';
		echo '</ol></div>';
	}

	/**
	 * @param string $only  Why the picture is marked as missing on the other side, '' = it is there.
	 * @param bool   $frame The other side has it in another frame.
	 */
	private static function cell( string $small, string $full, string $only, bool $frame ): void {
		$why = $frame ? 'Bên kia cũng có ảnh này nhưng khác khung hoặc cách cắt' : $only;
		echo '<li' . ( '' !== $why ? ' class="' . ( $frame ? 'opl-strip__frame' : 'opl-strip__only' ) . '" title="' . esc_attr( $why ) . '"' : '' ) . '>';
		self::picture( $small, $full );
		echo '</li>';
	}

	/** Shopee keeps a small copy of every picture beside it. */
	public static function shopee_thumb( string $url ): string {
		return preg_match( '~/file/[^./?]+$~', $url ) && '_tn' !== substr( $url, -3 ) ? $url . '_tn' : $url;
	}

	/** A small picture that falls back to the full one. */
	public static function picture( string $small, string $full ): void {
		echo '<img loading="lazy" alt="" referrerpolicy="no-referrer" src="' . esc_url( $small ) . '"' . ( $small !== $full && '' !== $full ? ' data-opl-full="' . esc_url( $full ) . '" onerror="this.onerror=null;this.src=this.getAttribute(\'data-opl-full\')"' : '' ) . '>';
	}

	/**
	 * @param array<string,mixed> $state ContentSync::state().
	 */
	public static function verdict( array $state ): void {
		$framed = ! empty( $state['framed'] ) ? $state['framed'] . ' ảnh trùng nhưng khác khung' : '';
		$apart  = implode( ', ', array_filter( [ $state['only_shopee'] ? $state['only_shopee'] . ' ảnh chỉ có trên Shopee' : '', $state['only_woo'] ? $state['only_woo'] . ' ảnh chỉ có trên website' : '', $framed, ! empty( $state['unread'] ) ? $state['unread'] . ' ảnh không đọc được nên chưa so' : '' ] ) );
		$lines  = [
			[
				ContentSync::SAME   => in_array( 'images', $state['agreed'], true ) ? [ 'Ảnh đã duyệt', 'ok', '' !== $apart ? $apart : 'khác thứ tự' ] : [ 'Ảnh giống nhau', 'ok', '' ],
				ContentSync::FRAME  => [ 'Cùng ảnh, khác khung', 'warn', $framed ],
				ContentSync::ODD    => [ 'Có thể ghép nhầm', 'bad', 'hai bên không chung ảnh nào, xem lại SKU trước khi đồng bộ' ],
				ContentSync::WIDE   => [ 'Chưa ghép đủ phân loại', 'warn', 'Shopee bán cả ' . implode( ', ', $state['wide'] ?? [] ) ],
				ContentSync::ORDER  => [ 'Khác thứ tự ảnh', 'warn', $framed ],
				ContentSync::DIFFER => [ 'Ảnh khác nhau', 'warn', $apart ],
				ContentSync::WAIT   => [ 'Đang chờ so ảnh', 'info', '' ],
			][ $state['images'] ],
			[
				ContentSync::SAME   => in_array( 'text', $state['agreed'], true ) ? [ 'Mô tả đã duyệt', 'ok', 'giống ' . $state['alike'] . '%' ] : [ 'Mô tả giống nhau', 'ok', '' ],
				ContentSync::DIFFER => [ 'Mô tả khác nhau', 'warn', 'giống ' . $state['alike'] . '%' ],
				ContentSync::BUNDLE => [ 'Không so mô tả', 'muted', empty( $state['wide'] ) ? 'một bài Shopee bán nhiều sản phẩm website' : 'bài Shopee bán nhiều loại hơn' ],
			][ $state['text'] ],
		];
		if ( $state['tiny'] + $state['small'] ) {
			$lines[] = [ 'Ảnh Shopee chưa đủ nét', 'warn', ( $state['tiny'] + $state['small'] ) . ' ảnh dưới ' . Picture::GOOD_SIDE . ' px' ];
		}
		if ( ContentSync::SAME === $state['video'] ) {
			$lines[] = [ 'Có video ở cả hai', 'ok', '' ];
		} elseif ( '' !== $state['video'] ) {
			$lines[] = [ 'Video chỉ có một bên', $state['ok'] ? 'muted' : 'warn', 'shopee' === $state['video'] ? 'có trên Shopee' : 'có trên website' ];
		}
		echo '<ul class="opl-issues">';
		foreach ( $lines as $line ) {
			echo '<li>' . wp_kses_post( Html::badge( $line[0], $line[1] ) ) . ( '' !== $line[2] ? ' <small class="opl-muted">' . esc_html( $line[2] ) . '</small>' : '' ) . '</li>';
		}
		echo '</ul>';
	}
}
