<?php
/**
 * "Ghép 2 sàn": what is on Shopee, what is on WooCommerce, what is missing where, and the drafts that fill the gaps.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Health;
use Opalina\ShopeeSync\Catalog\Kinds;
use Opalina\ShopeeSync\Catalog\ListingCheck;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\PriceCheck;
use Opalina\ShopeeSync\Catalog\PriceRates;
use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Catalog\ShopeeCatalog;
use Opalina\ShopeeSync\Catalog\SkuGuide;
use Opalina\ShopeeSync\Catalog\SkuMerge;
use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Catalog\WooCatalog;
use Opalina\ShopeeSync\Catalog\WooStandard;
use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Db\ProductRepository;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Stock\StockList;
use Opalina\ShopeeSync\Stock\StockRepository;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class CatalogPage extends BasePage {

	const SLUG = 'opl-shopee-catalog';

	/** Trang ghép SKU: số sản phẩm Woo khác được đưa vào danh sách chọn, tên giống nhất trước. */
	const MAX_OTHERS = 40;

	const VIEWS = [
		''         => 'So sánh 2 sàn',
		'content'  => 'Ảnh và bài đăng',
		'decor'    => 'Trang trí',
		'drafts'   => 'Bản nháp',
		'quality'  => 'Shopee chấm bài',
		'standard' => 'Tiêu chuẩn và kiểm tra',
	];

	const DRAFT_STATES = [
		DraftRepository::DRAFT => 'Chờ duyệt',
		DraftRepository::WAIT  => 'Đang chạy',
		DraftRepository::ERROR => 'Lỗi',
		DraftRepository::DONE  => 'Đã xong',
	];

	const TONES = [
		Matcher::BAD  => 'bad',
		Matcher::WARN => 'warn',
		Matcher::INFO => 'muted',
	];

	/** @var int */
	private $shop_id = 0;

	/** @var array<int,array<string,mixed>> ShopeeCatalog::items(), read by rows(). */
	private $items = [];

	/** @var array<int,array<string,mixed>> WooCatalog::products(), read by rows(). */
	private $products = [];

	public function render(): void {
		$this->guard( Caps::MANAGE );
		Html::page_start( 'Shopee – Ghép 2 sàn', 'Shopee ⇄ WooCommerce' );
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			echo '<div class="opl-empty"><h2>Chưa kết nối shop</h2><p>Vào <a href="' . esc_url( Html::url( SettingsPage::SLUG ) ) . '">Cài đặt</a> để kết nối shop Shopee trước.</p></div>';
			Html::page_end();
			return;
		}
		$this->shop_id = (int) $shop['shop_id'];
		$blocker       = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			echo '<div class="notice notice-warning inline"><p><strong>Chưa soạn hay tạo được sản phẩm:</strong> ' . esc_html( $blocker ) . '</p></div>';
		}
		$drafts = ( new DraftRepository() )->all( $this->shop_id );
		$view   = self::param( 'view' );
		$this->tabs( $view, $drafts );
		switch ( $view ) {
			case 'content':
				( new CatalogContent( $this->plugin ) )->render( $this->shop_id, $drafts );
				break;
			case 'decor':
				( new CatalogDecor( $this->plugin ) )->render( $this->shop_id, $drafts );
				break;
			case 'drafts':
				$this->drafts( $drafts );
				break;
			case 'draft':
				( new CatalogDraftForm( $this->plugin ) )->render( $this->shop_id, (int) self::param( 'id' ), $this->index() );
				break;
			case 'link':
				$this->link();
				break;
			case CatalogVariations::VIEW:
				( new CatalogVariations( $this->plugin ) )->render( $this->shop_id, (int) self::param( 'item' ) );
				break;
			case 'quality':
				$this->quality();
				break;
			case 'standard':
				$rows = $this->rows();
				$this->health( $rows );
				$this->standard( $rows );
				$this->prices( $rows );
				break;
			default:
				SyncBar::render( $this->plugin, 'catalog' );
				$this->compare( $drafts );
		}
		Html::page_end();
	}

	public static function param( string $name ): string {
		return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc.
	}

	/**
	 * @param array<int,array<string,mixed>> $drafts DraftRepository::all().
	 */
	private function tabs( string $view, array $drafts ): void {
		$waiting = count(
			array_filter(
				$drafts,
				static function ( array $draft ): bool {
					return in_array( $draft['state'], [ DraftRepository::DRAFT, DraftRepository::ERROR ], true );
				}
			)
		);
		$current = 'draft' === $view ? 'drafts' : ( isset( self::VIEWS[ $view ] ) ? $view : '' );
		echo '<nav class="nav-tab-wrapper opl-tabs">';
		foreach ( self::VIEWS as $slug => $label ) {
			$count  = 'drafts' === $slug ? $waiting : ( CatalogDecor::VIEW === $slug ? StyleWatch::open() : 0 );
			$label .= $count ? ' (' . $count . ')' : '';
			echo '<a class="nav-tab' . ( $slug === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( Html::url( self::SLUG, '' === $slug ? [] : [ 'view' => $slug ] ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * @return array<int,array<string,mixed>> Matcher::rows() of the shop.
	 */
	private function rows(): array {
		$this->items    = ( new ShopeeCatalog() )->items( $this->shop_id );
		$this->products = ( new WooCatalog() )->products();
		return Matcher::rows( $this->items, $this->products, PriceRule::load( $this->plugin->settings() ) );
	}

	/**
	 * Which products of the two platforms belong together.
	 *
	 * @param array<int,array<string,mixed>>|null $rows rows(), null = read them.
	 * @return array{sold:array<int,int[]>,listed:array<int,int>,status:array<int,string>,lacks:array<int,bool>} sold: item_id => Woo products, the
	 *         main one first; listed: Woo product => item_id; status: item_id => status on Shopee; lacks: item_id => the
	 *         website does not have every unit of it.
	 */
	private function index( ?array $rows = null ): array {
		$out = [
			'sold'   => [],
			'listed' => [],
			'status' => [],
			'lacks'  => [],
		];
		foreach ( $rows ?? $this->rows() as $row ) {
			if ( ! $row['item'] ) {
				continue;
			}
			$id                   = $row['item']['id'];
			$out['sold'][ $id ]   = $row['products'];
			$out['status'][ $id ] = $row['item']['status'];
			$out['lacks'][ $id ]  = (bool) $row['missing_woo'];
			$out['listed']       += array_fill_keys( $row['products'], $id );
		}
		return $out;
	}

	/**
	 * The product a draft is about on both platforms, also when the draft itself does not know the other side yet.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $index index().
	 * @return array{0:int,1:int[],2:string} item_id (0 = none), Woo products (the main one first), status on Shopee.
	 */
	public static function pair( array $draft, array $index ): array {
		[ $item, $main ] = DraftRepository::sides( $draft );
		$item            = $item ? $item : ( $index['listed'][ $main ] ?? 0 );
		$products        = array_merge( $main ? [ $main ] : [], DraftRepository::web_only( $draft ) ? [] : ( $index['sold'][ $item ] ?? [] ) );
		return [ $item, array_values( array_unique( $products ) ), $index['status'][ $item ] ?? '' ];
	}

	/**
	 * A draft written before the SKUs of the two sides were linked: creating the product now would make a second one.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $index index().
	 * @return string What to tell, '' = the draft is still of use.
	 */
	public static function spare( array $draft, array $index ): string {
		$id = (int) $draft['source_id'];
		if ( (int) $draft['target_id'] || ! in_array( $draft['state'], [ DraftRepository::DRAFT, DraftRepository::ERROR ], true ) ) {
			return '';
		}
		if ( DraftRepository::TO_WOO === $draft['direction'] && ! empty( $index['sold'][ $id ] ) && ! $index['lacks'][ $id ] ) {
			return 'Không cần bản nháp này nữa: mọi phân loại của bài Shopee đã có trên website ở #' . implode( ', #', $index['sold'][ $id ] ) . '. Bấm tạo sẽ thành sản phẩm trùng, hãy xóa bản nháp.';
		}
		if ( DraftRepository::TO_SHOPEE === $draft['direction'] && ! empty( $index['listed'][ $id ] ) ) {
			return 'Sản phẩm này đã bán ở bài Shopee ' . $index['listed'][ $id ] . '. Bấm tạo sẽ thành bài thứ hai; không định vậy thì hãy xóa bản nháp.';
		}
		return '';
	}

	/* ---------- Phần chung của các danh sách ---------- */

	/**
	 * Address of a tab or of one of its filters. The number of rows chosen in this tab stays.
	 *
	 * @param array<string,string> $args Query args.
	 */
	public static function list_url( array $args ): string {
		$size = Html::per_page();
		return Html::url( self::SLUG, Html::PER_PAGE_DEFAULT === $size ? $args : $args + [ 'per' => $size ] );
	}

	/**
	 * The rows of the page being looked at. Every list opens with Html::PER_PAGE_DEFAULT rows; another number is kept in
	 * the address only, while filtering and turning pages.
	 *
	 * @param array<int|string,array<string,mixed>> $rows All rows that passed the filter.
	 * @return array{rows:array<int|string,array<string,mixed>>,total:int,size:int,page:int,pages:int}
	 */
	public static function slice( array $rows ): array {
		$size  = Html::per_page();
		$pages = max( 1, (int) ceil( count( $rows ) / $size ) );
		$page  = min( max( 1, (int) self::param( 'paged' ) ), $pages );
		return [
			'rows'  => array_slice( $rows, ( $page - 1 ) * $size, $size, true ),
			'total' => count( $rows ),
			'size'  => $size,
			'page'  => $page,
			'pages' => $pages,
		];
	}

	/**
	 * The row above every list: one choice, a search box, rows per page.
	 *
	 * @param string                   $view    Tab.
	 * @param string                   $name    Name of the choice.
	 * @param array<int|string,string> $options Value => label; '' = everything.
	 * @param string                   $current Value chosen now.
	 * @param array<string,string>     $keep    Other choices of this tab that stay.
	 */
	public static function filter_bar( string $view, string $name, array $options, string $current, string $search, array $keep = [] ): void {
		$tab = ( '' !== $view ? [ 'view' => $view ] : [] ) + $keep;
		echo '<form method="get" class="opl-filter"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		foreach ( $tab as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		echo '<select name="' . esc_attr( $name ) . '" data-opl-submit="1" aria-label="Lọc danh sách">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Tên, SKU, ID Shopee, ID website" class="opl-search" aria-label="Tìm sản phẩm"> ';
		Html::per_page_select( Html::per_page(), 'sản phẩm' );
		submit_button( 'Lọc', 'secondary', '', false );
		echo '' !== $current . $search ? ' <a href="' . esc_url( self::list_url( $tab ) ) . '">Bỏ lọc</a>' : '';
		echo '</form>';
	}

	/**
	 * @param array{rows:array<int|string,array<string,mixed>>,total:int,size:int,page:int,pages:int} $list slice().
	 */
	public static function pager( array $list ): void {
		if ( ! $list['total'] ) {
			return;
		}
		$first = ( $list['page'] - 1 ) * $list['size'] + 1;
		echo '<div class="tablenav-pages"><span class="displaying-num">' . esc_html( number_format_i18n( $first ) . '–' . number_format_i18n( $first + count( $list['rows'] ) - 1 ) . ' trong ' . number_format_i18n( $list['total'] ) . ' sản phẩm' ) . '</span> ';
		if ( $list['pages'] > 1 ) {
			$links = paginate_links(
				[
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $list['page'],
					'total'     => $list['pages'],
					'prev_text' => '« Trước',
					'next_text' => 'Sau »',
				]
			);
			echo wp_kses_post( (string) $links );
		}
		echo '</div>';
	}

	/**
	 * @param array{rows:array<int|string,array<string,mixed>>,total:int,size:int,page:int,pages:int} $list slice().
	 */
	public static function top_pager( array $list ): void {
		echo '<div class="tablenav top">';
		self::pager( $list );
		echo '</div>';
	}

	/* ---------- So sánh ---------- */

	/**
	 * @param array<int,array<string,mixed>> $drafts DraftRepository::all().
	 */
	private function compare( array $drafts ): void {
		$all    = $this->rows();
		$counts = Matcher::counts( $all );
		$group  = self::param( 'group' );
		$group  = isset( Matcher::GROUPS[ $group ] ) || 'issues' === $group ? $group : '';
		$search = self::param( 's' );
		$list   = self::slice( $this->filter( $all, $group, $search ) );
		$hints  = [
			Matcher::SHOPEE  => 'Kéo về để soạn bài trên website',
			Matcher::WOO     => 'Đưa lên để soạn bài trên Shopee',
			Matcher::PARTIAL => 'Thiếu phân loại hoặc SKU lệch',
			Matcher::LINKED  => 'Mọi SKU có ở cả hai sàn',
		];
		echo '<div class="opl-kpis">';
		foreach ( Matcher::GROUPS as $slug => $label ) {
			Html::kpi( $label, '<a href="' . esc_url( self::list_url( [ 'group' => $slug ] ) ) . '">' . Html::number( $counts[ $slug ] ) . '</a>', $hints[ $slug ] );
		}
		echo '</div><div class="opl-card"><h2>Sản phẩm của hai sàn</h2>';
		echo '<p>Hai sản phẩm được coi là một khi <strong>SKU giống nhau</strong>. Bấm "Kéo về Woo" hoặc "Đưa lên Shopee" chỉ tạo <strong>bản nháp</strong> để xem và sửa; duyệt xong mới tạo sản phẩm thật.</p>';

		$options = [ '' => 'Tất cả (' . count( $all ) . ')' ];
		foreach ( Matcher::GROUPS as $slug => $label ) {
			$options[ $slug ] = $label . ' (' . $counts[ $slug ] . ')';
		}
		$options['issues'] = 'Cần sửa (' . count( $this->filter( $all, 'issues', '' ) ) . ')';
		self::filter_bar( '', 'group', $options, $group, $search );

		$state = [];
		$index = $drafts ? $this->index( $all ) : [];
		foreach ( $drafts as $draft ) {
			$state[ $draft['direction'] . ':' . $draft['source_id'] ] = $draft + [ 'spare' => self::spare( $draft, $index ) ];
		}
		$shown = [];
		foreach ( $list['rows'] as $row ) {
			foreach ( DraftRepository::WRITES as $direction ) {
				$shown[ $direction . ':' . ( $row['item']['id'] ?? 0 ) ] = true;
			}
			$shown[ DraftRepository::DECOR . ':' . ( $row['product']['id'] ?? 0 ) ] = true;
		}
		$state = ( new DraftRepository() )->with_told( array_intersect_key( $state, $shown ) ) + $state;
		$ai    = $this->plugin->ai()->ready();
		Html::form_start( 'opl_shopee_catalog_queue' );
		self::ai_bar( $ai );
		self::top_pager( $list );
		echo '<table class="widefat striped opl-catalog"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Đánh dấu mọi dòng đang hiện"></td><th>Trên Shopee</th><th>Trên Woo</th><th>Khác biệt</th><th>Việc cần làm</th></tr></thead><tbody>';
		ProductLinks::prime( array_merge( [], ...array_column( $list['rows'], 'products' ) ) );
		foreach ( $list['rows'] as $row ) {
			$this->row( $row, $state, $ai );
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="5">' . ( $all ? 'Không có sản phẩm nào khớp bộ lọc.' : 'Không có sản phẩm nào. Nếu shop vừa kết nối, hãy bấm "Cập nhật ngay" ở đầu trang.' ) . '</td></tr>';
		}
		echo '</tbody></table><div class="tablenav"><div class="alignleft actions">';
		self::button( 'op', 'to_woo', 'Kéo các dòng đã chọn về Woo' );
		self::button( 'op', 'to_shopee', 'Đưa các dòng đã chọn lên Shopee' );
		if ( $ai ) {
			self::button( 'op', 'audit', 'Nhờ AI rà soát các dòng đã chọn', 'button opl-ai' );
		}
		echo '</div>';
		self::pager( $list );
		echo '</div></form></div>';
	}

	/** Says whether the buttons below use the AI, and lets the owner switch it off. */
	private static function ai_bar( bool $ready ): void {
		echo '<div class="opl-ai-bar">';
		if ( $ready ) {
			echo '<label class="opl-ai"><input type="checkbox" name="ai" value="1" checked> <strong>Nhờ AI viết bài</strong> khi bấm "Kéo về Woo" hoặc "Đưa lên Shopee"</label>';
			echo '<p class="description">Đánh dấu: plugin đọc dữ liệu thật, rồi AI viết lại tên, mô tả, thẻ, SEO và đề xuất SKU theo cách đặt của website. Bỏ dấu: bài ghép theo mẫu cố định, không gọi AI. Giá, tồn kho, ảnh luôn lấy từ dữ liệu thật. <a href="' . esc_url( Html::url( AiPage::SLUG ) ) . '#opl-prompts">Xem và sửa lời dặn cho AI</a></p>';
		} else {
			echo '<span class="opl-ai">AI chưa bật: bài được ghép theo mẫu cố định.</span> <a href="' . esc_url( Html::url( AiPage::SLUG ) ) . '">Cấu hình AI</a>';
		}
		echo '</div>';
	}

	public static function button( string $name, string $value, string $label, string $class = 'button' ): void {
		echo '<button type="submit" class="' . esc_attr( $class ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</button> ';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows  Matcher::rows().
	 * @param string                         $group A group, "issues" or ''.
	 * @return array<int,array<string,mixed>>
	 */
	private function filter( array $rows, string $group, string $search ): array {
		return array_values(
			array_filter(
				$rows,
				function ( array $row ) use ( $group, $search ): bool {
					if ( 'issues' === $group ? ! array_intersect( [ Matcher::BAD, Matcher::WARN ], array_column( $row['issues'], 'level' ) ) : '' !== $group && $group !== $row['group'] ) {
						return false;
					}
					return Text::finds( $search, self::words( [ $row['item'] ] ) . self::words( array_map( [ $this, 'product' ], $row['products'] ) ) );
				}
			)
		);
	}

	/**
	 * @return array<string,mixed>|null A Woo product read by rows().
	 */
	private function product( int $id ): ?array {
		return $this->products[ $id ] ?? null;
	}

	/**
	 * What a search looks through: ids, names, SKUs.
	 *
	 * @param array<int,array<string,mixed>|null> $list Shopee items or Woo products.
	 */
	private static function words( array $list ): string {
		$text = '';
		foreach ( array_filter( $list ) as $one ) {
			$text .= ' ' . $one['id'] . ' ' . $one['name'] . ' ' . $one['sku'] . ' ' . implode( ' ', array_column( $one['units'], 'sku' ) );
		}
		return $text;
	}

	/**
	 * @param array<string,mixed>               $row    Matcher row.
	 * @param array<string,array<string,mixed>> $drafts "direction:source" => draft.
	 */
	private function row( array $row, array $drafts, bool $ai ): void {
		$item    = $row['item'];
		$product = $row['product'];
		$key     = $item ? 'item:' . $item['id'] : 'product:' . $product['id'];
		$partial = Matcher::PARTIAL === $row['group']; // Cả sản phẩm đều thiếu thì không cần tô đỏ từng SKU.
		echo '<tr><th class="check-column"><input type="checkbox" name="rows[]" value="' . esc_attr( $key ) . '"></th><td>';
		if ( $item ) {
			echo wp_kses_post( Html::thumb( $item['image'] ) ) . '<strong>' . esc_html( $item['name'] ) . '</strong>' . wp_kses_post( ProductLinks::shopee( $this->shop_id, $item['id'], $item['status'] ) );
			self::units( $item['units'], $partial ? $row['missing_woo'] : [], 'Woo chưa có SKU này' );
		} elseif ( $row['guess'] ) {
			echo '<span class="opl-muted">Chưa có. Có thể là:</span><br>' . esc_html( $row['guess']['name'] ) . wp_kses_post( ProductLinks::shopee( $this->shop_id, $row['guess']['id'] ) );
		} else {
			echo '<span class="opl-muted">Chưa có</span>';
		}
		echo '</td><td>';
		if ( $product ) {
			echo '<strong>' . esc_html( $product['name'] ) . '</strong>' . wp_kses_post( ProductLinks::woo( $product['id'] ) . ProductLinks::more( array_slice( $row['products'], 1 ) ) );
			self::units( $product['units'], $partial ? $row['missing_shopee'] : [], 'Shopee chưa có SKU này' );
		} elseif ( $row['guess'] ) {
			echo '<span class="opl-muted">Chưa có. Có thể là:</span><br>' . esc_html( $row['guess']['name'] ) . wp_kses_post( ProductLinks::woo( $row['guess']['id'] ) );
		} else {
			echo '<span class="opl-muted">Chưa có</span>';
		}
		echo '</td><td>';
		self::issues( $row['issues'] );
		echo '</td><td class="opl-todo">';
		$this->todo( $row, $drafts, $ai );
		echo '</td></tr>';
	}

	/**
	 * @param array<int,array<string,mixed>> $units   Units of one side.
	 * @param array<int,array<string,mixed>> $missing Those the other side does not have.
	 */
	private static function units( array $units, array $missing, string $hint ): void {
		$gone = array_column( $missing, 'id' );
		echo '<ul class="opl-units">';
		foreach ( array_slice( $units, 0, 12 ) as $unit ) {
			$facts = array_filter(
				[
					$unit['name'],
					null === $unit['price'] ? '' : Money::format( $unit['price'] ),
					null === $unit['stock'] ? 'không quản lý tồn' : 'tồn ' . $unit['stock'],
				]
			);
			$own   = $unit['own_sku'] ?? $unit['sku'];
			if ( '' === $own && '' !== $unit['sku'] && 1 === count( $units ) ) {
				$own     = $unit['sku'];
				$facts[] = 'SKU của sản phẩm';
			}
			echo '<li' . ( in_array( $unit['id'], $gone, true ) ? ' class="opl-bad" title="' . esc_attr( $hint ) . '"' : ( '' === $own ? ' class="opl-bad"' : '' ) ) . '><code>' . esc_html( '' !== $own ? $own : 'chưa có SKU' ) . '</code> <small>' . esc_html( implode( ' · ', $facts ) ) . '</small></li>';
		}
		if ( count( $units ) > 12 ) {
			echo '<li><small>và ' . (int) ( count( $units ) - 12 ) . ' phân loại khác</small></li>';
		}
		echo '</ul>';
	}

	/**
	 * @param array<int,array<string,mixed>> $issues Issues.
	 */
	public static function issues( array $issues, int $open = 3 ): void {
		if ( ! $issues ) {
			echo '<span class="opl-muted">Không có</span>';
			return;
		}
		$order = array_flip( array_keys( self::TONES ) );
		usort(
			$issues,
			static function ( array $a, array $b ) use ( $order ): int {
				return ( $order[ $a['level'] ] ?? 9 ) <=> ( $order[ $b['level'] ] ?? 9 );
			}
		);
		$labels = [
			Matcher::BAD  => 'Phải sửa',
			Matcher::WARN => 'Kiểm tra',
			Matcher::INFO => 'Lưu ý',
		];
		foreach ( [ array_slice( $issues, 0, $open ), array_slice( $issues, $open ) ] as $i => $part ) {
			if ( ! $part ) {
				continue;
			}
			echo $i ? '<details><summary>' . count( $part ) . ' mục nữa</summary>' : '';
			echo '<ul class="opl-issues">';
			foreach ( $part as $issue ) {
				echo '<li>' . wp_kses_post( Html::badge( $labels[ $issue['level'] ] ?? '', self::TONES[ $issue['level'] ] ?? '' ) ) . ' ' . esc_html( (string) $issue['text'] ) . '</li>';
			}
			echo '</ul>' . ( $i ? '</details>' : '' );
		}
	}

	/**
	 * @param array<string,mixed>               $row    Matcher row.
	 * @param array<string,array<string,mixed>> $drafts "direction:source" => draft.
	 */
	private function todo( array $row, array $drafts, bool $ai ): void {
		$item    = $row['item'];
		$product = $row['product'];
		$guess   = $row['guess']['id'] ?? 0;
		$found   = [];
		if ( $item ) {
			$found[] = $drafts[ DraftRepository::TO_WOO . ':' . $item['id'] ] ?? null;
			$found[] = $drafts[ DraftRepository::AUDIT . ':' . $item['id'] ] ?? null;
			$found[] = $drafts[ DraftRepository::SYNC . ':' . $item['id'] ] ?? null;
			$found[] = $drafts[ DraftRepository::DECOR . ':' . $item['id'] ] ?? null;
		}
		if ( $product ) {
			$found[] = $drafts[ DraftRepository::TO_SHOPEE . ':' . $product['id'] ] ?? null;
			$found[] = $drafts[ DraftRepository::DECOR . ':' . $product['id'] ] ?? null;
		}
		$open = false;
		foreach ( array_filter( $found ) as $draft ) {
			$open = $open || ( '' === $draft['spare'] && ! in_array( $draft['direction'], [ DraftRepository::AUDIT, DraftRepository::SYNC, DraftRepository::DECOR ], true ) && DraftRepository::DONE !== $draft['state'] );
			echo '<p><a href="' . esc_url( self::draft_url( (int) $draft['id'] ) ) . '">' . esc_html( DraftRepository::label( $draft ) ) . '</a> ' . wp_kses_post( self::state( $draft ) ) . ( '' !== $draft['spare'] ? '<br><small>' . esc_html( $draft['spare'] ) . '</small>' : '' ) . '</p>';
		}
		if ( $open ) {
			return;
		}
		switch ( $row['group'] ) {
			case Matcher::SHOPEE:
				self::offer( 'to_woo:item:' . $item['id'], 'Kéo về Woo', $item['id'], $guess, $guess );
				return;
			case Matcher::WOO:
				self::offer( 'to_shopee:product:' . $product['id'], 'Đưa lên Shopee', $guess, $product['id'], $guess );
				return;
			case Matcher::PARTIAL:
				self::link_to( $item['id'], $product['id'], 'Xem và sửa SKU' );
				foreach ( $this->extendable( $row ) as $id => $count ) {
					self::button( 'one', 'add:item:' . $item['id'] . ':' . $id, 'Thêm ' . $count . ' phân loại vào website #' . $id );
				}
				if ( $ai ) {
					self::button( 'one', 'audit:item:' . $item['id'], 'AI rà soát', 'button opl-ai' );
				}
				self::variations( $item );
				$this->missing( $row );
				self::missing_shopee( $row );
				return;
		}
		self::link_to( $item['id'], $product['id'], 'Xem SKU' );
		self::variations( $item );
		if ( ! isset( $drafts[ DraftRepository::SYNC . ':' . $item['id'] ] ) ) {
			self::button( 'one', 'sync:item:' . $item['id'], 'So ảnh và bài' );
		}
		if ( $ai ) {
			self::button( 'one', 'audit:item:' . $item['id'], 'AI rà soát', 'button opl-ai' );
		}
	}

	/**
	 * @param array<string,mixed> $row Matcher row.
	 * @return array<int,int> Woo product with variations => how many units of the listing it still lacks.
	 */
	private function extendable( array $row ): array {
		return array_filter(
			array_count_values( array_column( $row['addable'], 'product' ) ),
			function ( int $id ): bool {
				return ! empty( $this->product( $id )['variable'] );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * @param array<string,mixed> $item Shopee item.
	 */
	private static function variations( array $item ): void {
		if ( $item['units'][0]['id'] ) {
			echo '<a class="button" href="' . esc_url( CatalogVariations::url( $item['id'] ) ) . '">Thêm, bớt phân loại</a> ';
		}
	}

	/**
	 * What the website sells and the listing does not. Those of the main product are red in its own column, the others
	 * are only named here.
	 *
	 * @param array<string,mixed> $row Matcher row.
	 */
	private static function missing_shopee( array $row ): void {
		if ( ! $row['missing_shopee'] ) {
			return;
		}
		$others = [];
		foreach ( $row['missing_shopee'] as $unit ) {
			if ( $unit['owner'] !== $row['product']['id'] ) {
				$others[] = ( '' !== $unit['sku'] ? $unit['sku'] : $unit['name'] ) . ' (#' . $unit['owner'] . ')';
			}
		}
		$count = count( $row['missing_shopee'] ) - count( $others );
		$parts = array_filter( [ $count ? $count . ' phân loại Woo (màu đỏ)' : '', $others ? implode( ', ', $others ) : '' ] );
		echo '<p class="description">' . esc_html( implode( ' và ', $parts ) . ' chưa có trên Shopee. Nếu chỉ khác SKU thì bấm "Xem và sửa SKU". ' . ( $row['item']['units'][0]['id'] ? 'Nếu thiếu thật thì bấm "Thêm, bớt phân loại" để thêm lên Shopee, hoặc đánh dấu không bán trên Shopee.' : 'Nếu thiếu thật thì tạo nhóm phân loại trong Kênh Người Bán với đúng SKU đó.' ) ) . '</p>';
	}

	/**
	 * What to do about the units no button adds: each reason needs another cure.
	 *
	 * @param array<string,mixed> $row Matcher row.
	 */
	private function missing( array $row ): void {
		$ready = array_column( $row['addable'], 'product', 'id' );
		$lines = [];
		foreach ( $row['missing_woo'] as $unit ) {
			$home = $ready[ $unit['id'] ] ?? 0;
			$sku  = '' !== $unit['own_sku'] ? $unit['own_sku'] : $unit['name'];
			if ( ! $home ) {
				$lines[ '' === $unit['own_sku'] ? 'đang trống SKU. Bấm "Xem và sửa SKU" để chỉ rõ đó là hàng nào trên website' : 'chưa rõ thuộc sản phẩm website nào. Nếu website đã có thì bấm "Xem và sửa SKU"; nếu chưa bán thì tạo sản phẩm đó với đúng SKU này' ][] = $sku;
			} elseif ( empty( $this->product( $home )['variable'] ) ) {
				$lines[ 'là phân loại của #' . $home . ', mà sản phẩm này trên website chưa có biến thể. Đổi nó sang loại có biến thể rồi thêm đúng SKU này' ][] = $sku;
			}
		}
		foreach ( $lines as $why => $skus ) {
			echo '<p class="description">' . esc_html( implode( ', ', $skus ) . ' ' . $why . '.' ) . '</p>';
		}
	}

	/**
	 * Create the product, or link it to one that exists. When the other side has something that looks the same, linking
	 * comes first: creating would make a duplicate.
	 */
	private static function offer( string $create, string $label, int $item_id, int $product_id, int $guess ): void {
		if ( $guess ) {
			self::link_to( $item_id, $product_id, 'Ghép với sản phẩm có sẵn', 'button button-primary' );
			self::button( 'one', $create, $label );
			return;
		}
		self::button( 'one', $create, $label, 'button button-primary' );
		self::link_to( $item_id, $product_id, 'Ghép với sản phẩm có sẵn' );
	}

	/** The page with the SKUs of a listing. 0 = none chosen yet. */
	public static function link_url( int $item_id, int $product_id ): string {
		return Html::url(
			self::SLUG,
			array_filter(
				[
					'view'    => 'link',
					'item'    => $item_id,
					'product' => $product_id,
				]
			)
		);
	}

	public static function link_to( int $item_id, int $product_id, string $label, string $class = 'button' ): void {
		echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( self::link_url( $item_id, $product_id ) ) . '">' . esc_html( $label ) . '</a> ';
	}

	public static function content_url(): string {
		return Html::url( self::SLUG, [ 'view' => 'content' ] );
	}

	public static function draft_url( int $id ): string {
		return Html::url(
			self::SLUG,
			[
				'view' => 'draft',
				'id'   => $id,
			]
		);
	}

	/**
	 * @param array<string,mixed> $draft Draft with its data, or a row of DraftRepository::with_told(). Without either nothing
	 *                                    is said about what was written where.
	 */
	public static function state( array $draft ): string {
		[ $label, $tone ] = DraftRepository::STATES[ $draft['state'] ] ?? [ (string) $draft['state'], '' ];
		$more             = '';
		if ( DraftRepository::WAIT === $draft['state'] ) {
			$label = [
				DraftRepository::PREPARE => 'Đang đọc dữ liệu',
				DraftRepository::WRITE   => DraftRepository::AUDIT === $draft['direction'] ? 'AI đang rà soát' : 'AI đang viết bài',
				DraftRepository::CREATE  => [
					DraftRepository::SYNC  => 'Đang ghi lên hai sàn',
					DraftRepository::DECOR => 'Đang đổi ảnh',
				][ $draft['direction'] ] ?? 'Đang tạo sản phẩm',
			][ $draft['task'] ] ?? $label;
		} elseif ( in_array( $draft['direction'], DraftRepository::WRITES, true ) && DraftRepository::DONE === $draft['state'] && ( isset( $draft['told'] ) || isset( $draft['data'] ) ) ) {
			$told  = $draft['told'] ?? ContentSync::told( (array) ( $draft['data'] ?? [] ) );
			$label = $told['undone'] ? 'Đã khôi phục' : 'Đã ghi';
			$tone  = $told['undone'] ? 'info' : 'ok';
			$more  = ContentSync::sides_of( $told['wrote'] );
			if ( $draft['issues'] ) {
				$label .= ', cần xem lại';
				$tone   = 'warn';
			} elseif ( DraftRepository::DECOR === $draft['direction'] && ! DraftRepository::web_only( $draft ) && ! $told['shopee'] ) {
				$label = 'Shopee chưa đổi ảnh';
				$tone  = 'warn';
				$more  = 'Mới ghi ' . ( '' !== $more ? $more : 'website' );
			}
		} elseif ( DraftRepository::AUDIT === $draft['direction'] && DraftRepository::DONE === $draft['state'] ) {
			$bad   = count( $draft['issues'] );
			$label = $bad ? $bad . ' điểm lệch' : 'Không lệch';
			$tone  = $bad ? 'warn' : 'ok';
		}
		return Html::badge( $label, $tone ) . ( '' !== $more ? ' <small class="opl-muted">' . esc_html( $more ) . '</small>' : '' );
	}

	/* ---------- Bản nháp ---------- */

	/**
	 * @param array<int,array<string,mixed>> $all DraftRepository::all().
	 */
	private function drafts( array $all ): void {
		$index   = $this->index();
		$counts  = array_count_values( array_column( $all, 'state' ) );
		$options = [ '' => 'Tất cả (' . count( $all ) . ')' ];
		foreach ( self::DRAFT_STATES as $key => $label ) {
			$options[ $key ] = $label . ' (' . ( $counts[ $key ] ?? 0 ) . ')';
		}
		$state  = self::param( 'state' );
		$state  = isset( self::DRAFT_STATES[ $state ] ) ? $state : '';
		$search = self::param( 's' );
		$rows   = [];
		foreach ( $all as $draft ) {
			$draft['pair']  = self::pair( $draft, $index );
			$draft['spare'] = self::spare( $draft, $index );
			$sides          = [ $this->items[ $draft['pair'][0] ] ?? null ];
			foreach ( $draft['pair'][1] as $id ) {
				$sides[] = $this->product( $id );
			}
			$text = $draft['title'] . ' ' . $draft['source_id'] . ' ' . $draft['target_id'] . self::words( $sides );
			if ( ( '' === $state || $state === $draft['state'] ) && Text::finds( $search, $text ) ) {
				$rows[] = $draft;
			}
		}
		$list         = self::slice( $rows );
		$list['rows'] = ( new DraftRepository() )->with_told( $list['rows'] );
		$busy         = isset( $counts[ DraftRepository::WAIT ] );
		echo '<div class="opl-card"' . ( $busy ? ' data-opl-refresh="10"' : '' ) . '><h2>Bản nháp và kết quả</h2>';
		echo '<p class="opl-muted">Bấm tên sản phẩm hoặc nút Mở để xem, duyệt hoặc khôi phục. Mỗi bản soạn mất khoảng nửa phút, có AI thì vài phút. Các bản chạy lần lượt ở nền; có thể đóng trang này.</p>';
		self::filter_bar( 'drafts', 'state', $options, $state, $search );
		self::top_pager( $list );
		echo '<table class="widefat striped opl-catalog"><thead><tr><th>Sản phẩm</th><th>Hướng</th><th>Trạng thái</th><th>Phải sửa</th><th>Cập nhật</th><th>Việc cần làm</th></tr></thead><tbody>';
		ProductLinks::prime( array_merge( [], ...array_column( array_column( $list['rows'], 'pair' ), 1 ) ) );
		foreach ( $list['rows'] as $draft ) {
			$this->draft_row( $draft );
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="6">' . ( $all ? 'Không có bản nào khớp bộ lọc.' : 'Chưa có bản nháp nào. Chọn sản phẩm ở tab So sánh 2 sàn.' ) . '</td></tr>';
		}
		echo '</tbody></table><div class="tablenav">';
		self::pager( $list );
		echo '</div></div>';
	}

	/**
	 * @param array<string,mixed> $draft Draft with pair().
	 */
	private function draft_row( array $draft ): void {
		[ $item, $products, $status ] = $draft['pair'];
		$bad                          = count( array_keys( array_column( $draft['issues'], 'level' ), Matcher::BAD, true ) );
		$open                         = self::draft_url( (int) $draft['id'] );
		echo '<tr><td>' . wp_kses_post( Html::thumb( $this->items[ $item ]['image'] ?? '' ) ) . '<a href="' . esc_url( $open ) . '"><strong>' . esc_html( (string) $draft['title'] ) . '</strong></a>';
		echo wp_kses_post( ProductLinks::both( $this->shop_id, $item, $products, $status ) );
		if ( '' !== (string) $draft['error'] ) {
			echo '<small class="opl-bad">' . esc_html( (string) $draft['error'] ) . '</small>';
		}
		if ( '' !== $draft['spare'] ) {
			echo '<p class="description">' . esc_html( $draft['spare'] ) . '</p>';
		}
		echo '</td><td>' . esc_html( DraftRepository::label( $draft ) ) . '</td><td>' . wp_kses_post( self::state( $draft ) ) . '</td><td>' . ( $bad ? '<span class="opl-bad">' . (int) $bad . '</span>' : '—' ) . '</td><td>' . Html::date( $draft['updated_at'], 'd/m H:i' ) . '</td><td class="opl-todo">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<a class="button button-small' . ( DraftRepository::DRAFT === $draft['state'] ? ' button-primary' : '' ) . '" href="' . esc_url( $open ) . '">Mở</a> ';
		self::draft_buttons( $draft );
		echo '</td></tr>';
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function draft_buttons( array $draft ): void {
		if ( DraftRepository::ERROR === $draft['state'] ) {
			Html::form_start( 'opl_shopee_catalog_draft', 'opl-inline' );
			echo '<input type="hidden" name="id" value="' . (int) $draft['id'] . '">';
			self::button( 'go', 'retry', 'Thử lại', 'button button-small' );
			echo '</form>';
		}
		if ( DraftRepository::WAIT === $draft['state'] ) {
			return;
		}
		Html::form_start( 'opl_shopee_catalog_draft', 'opl-inline' );
		echo '<input type="hidden" name="id" value="' . (int) $draft['id'] . '">';
		$keep = in_array( $draft['direction'], DraftRepository::WRITES, true );
		$name = DraftRepository::DECOR === $draft['direction'] ? 'bản trang trí' : 'bản so sánh';
		$warn = $keep ? 'Xóa ' . $name . ' này? Ảnh và bài đã ghi vẫn giữ nguyên, nhưng không khôi phục được nữa.' : 'Xóa bản nháp này? Sản phẩm đã tạo trên Woo hoặc Shopee vẫn còn.';
		echo '<button type="submit" class="button button-small" name="go" value="delete" onclick="return confirm(\'' . esc_js( $warn ) . '\');">' . esc_html( $keep ? 'Xóa ' . $name : 'Xóa bản nháp' ) . '</button></form>';
	}

	/* ---------- Ghép SKU ---------- */

	private function link(): void {
		$items    = ( new ShopeeCatalog() )->items( $this->shop_id );
		$products = ( new WooCatalog() )->products();
		$item     = $items[ (int) self::param( 'item' ) ] ?? null;
		$product  = $products[ (int) self::param( 'product' ) ] ?? null;

		echo '<div class="opl-card"><h2>Ghép SKU của một sản phẩm Shopee với Woo</h2>';
		echo '<p>Dùng khi hàng đã có ở cả hai sàn nhưng SKU khác nhau, trùng hoặc còn trống. Với mỗi phân loại Shopee, chọn đúng món hàng đó trên Woo:</p><ul class="ul-disc">';
		echo '<li>Một sản phẩm Shopee được ghép với <strong>nhiều sản phẩm Woo</strong>, ví dụ một bài Shopee bán cả Garnet, Amethyst, Citrine.</li>';
		echo '<li>Nhiều phân loại Shopee được chọn <strong>cùng một</strong> phân loại Woo, ví dụ mặt dây 42cm và 45cm đều là một mặt dây. Khi đó chúng dùng chung SKU và mỗi phân loại đều hiện đủ tồn Woo.</li>';
		echo '<li>Phân loại nào chưa rõ thì để "Bỏ qua", làm sau cũng được.</li></ul>';
		echo '<form method="get" class="opl-filter"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="view" value="link">';
		self::chooser( 'item', 'Shopee', $items, $item['id'] ?? 0 );
		self::chooser( 'product', 'Woo', $products, $product['id'] ?? 0 );
		submit_button( 'Xem', 'secondary', '', false );
		echo '</form>';
		if ( ! $item || ! $product ) {
			echo '<p class="opl-muted">Chọn đủ hai sản phẩm rồi bấm Xem.</p></div>';
			if ( $item ) {
				$this->typed( $item, 0, $products );
			}
			return;
		}
		echo '<p>' . wp_kses_post( ProductLinks::both( $this->shop_id, $item['id'], [ $product['id'] ], $item['status'] ) ) . '</p>';
		if ( Text::sizes_differ( $item['name'], $product['name'] ) ) {
			echo '<div class="notice notice-error inline"><p>Kích thước trong hai tên khác nhau. Kiểm tra kỹ trước khi ghép, đây có thể là hai sản phẩm khác nhau.</p></div>';
		}
		$groups = self::unit_groups( $item, $product, $products );
		$pairs  = self::suggest( $item, $product, $groups );
		$chosen = [];
		foreach ( ( new StockRepository() )->catalog( $this->shop_id ) as $row ) {
			if ( (int) $row['item_id'] === $item['id'] && null !== $row['sync_id'] ) {
				$chosen[] = (int) $row['model_id'];
			}
		}
		Html::form_start( 'opl_shopee_catalog_link' );
		echo '<input type="hidden" name="item" value="' . (int) $item['id'] . '"><input type="hidden" name="product" value="' . (int) $product['id'] . '">';
		echo '<table class="widefat striped"><thead><tr><th>Phân loại Shopee</th><th>SKU Shopee</th><th>Là phân loại Woo nào</th><th class="num">Tồn Shopee</th></tr></thead><tbody>';
		foreach ( $item['units'] as $unit ) {
			echo '<tr><td>' . esc_html( '' !== $unit['name'] ? $unit['name'] : 'Không có phân loại' ) . ( in_array( $unit['id'], $chosen, true ) ? ' ' . wp_kses_post( Html::badge( 'Đang đồng bộ tồn', 'ok' ) ) : '' ) . '</td><td><code>' . esc_html( '' !== $unit['own_sku'] ? $unit['own_sku'] : 'trống' ) . '</code></td><td><select class="opl-wide" name="pairs[' . (int) $unit['id'] . ']"><option value="0">Bỏ qua</option>';
			foreach ( $groups as $group ) {
				echo '<optgroup label="' . esc_attr( Text::clip( $group['name'], 80 ) . ' – #' . $group['id'] ) . '">';
				foreach ( $group['units'] as $other ) {
					$label = ( '' !== $other['name'] ? $other['name'] : 'Sản phẩm' ) . ' – ' . ( '' !== $other['sku'] ? $other['sku'] : 'chưa có SKU' ) . ' – ' . ( null === $other['stock'] ? 'không quản lý tồn' : 'tồn ' . $other['stock'] );
					echo '<option value="' . (int) $other['id'] . '"' . selected( $pairs[ $unit['id'] ] ?? 0, $other['id'], false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</optgroup>';
			}
			echo '</select></td><td class="num">' . Html::number( $unit['stock'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table><div class="opl-actions"><p><strong>SKU nào là đúng?</strong> Bên kia sẽ được sửa theo.</p>';
		echo '<p><label><input type="radio" name="keep" value="woo" checked> SKU của Woo (ghi lên Shopee; phân loại Woo chưa có SKU thì lấy của Shopee)</label><br>';
		echo '<label><input type="radio" name="keep" value="shopee"> SKU của Shopee (ghi vào Woo; phân loại Shopee chưa có SKU thì lấy của Woo)</label></p>';
		echo '<p><label><input type="checkbox" name="manage_stock" value="1" checked> Phân loại Woo chưa quản lý tồn thì bật lên, lấy số đang có trên Shopee</label><br>';
		echo '<label><input type="checkbox" name="link_stock" value="1" checked> Chọn các SKU này vào đồng bộ tồn kho</label></p>';
		submit_button( 'Ghép các phân loại đã chọn', 'primary', '', false, [ 'onclick' => "return confirm('Sửa SKU cho khớp theo lựa chọn này? Giá, tên và mô tả không đổi.');" ] );
		echo '<p class="description">Đổi SKU trên Shopee thì báo cáo kế toán dùng SKU mới cho các đơn đặt từ lúc đó. Đơn cũ giữ SKU cũ.</p></div></form></div>';
		$this->typed( $item, $product['id'], $products );
	}

	/**
	 * The SKUs of a listing, to be typed: for the listing itself, and for variations the website does not sell.
	 *
	 * @param array<string,mixed>            $item     Shopee item.
	 * @param int                            $product  Woo product chosen on this page, 0 = none.
	 * @param array<int,array<string,mixed>> $products WooCatalog::products().
	 */
	private function typed( array $item, int $product, array $products ): void {
		$guide = new SkuGuide( $products );
		$known = array_map( [ WooStock::class, 'key' ], array_merge( [], ...array_map( [ self::class, 'unit_skus' ], array_values( $products ) ) ) );
		$times = array_count_values( array_map( [ WooStock::class, 'key' ], array_column( $item['units'], 'own_sku' ) ) );
		echo '<div class="opl-card"><h2>Gõ SKU trên Shopee</h2><p>Dùng cho phân loại mà website không bán, và cho SKU sản phẩm (mã chung của cả bài). Phân loại website có bán thì ghép ở bảng trên, SKU tự theo Woo. Chỉ những ô đã sửa mới được ghi; ô trống thì giữ nguyên.</p>';
		Html::form_start( 'opl_shopee_catalog_sku' );
		echo '<input type="hidden" name="item" value="' . (int) $item['id'] . '"><input type="hidden" name="product" value="' . (int) $product . '">';
		echo '<table class="widefat striped"><thead><tr><th>Tên trên Shopee</th><th>SKU</th><th>Ghi chú</th></tr></thead><tbody>';
		if ( $item['units'][0]['id'] ) {
			self::typed_row( 'SKU sản phẩm', 'own', $item['sku'], '' === $item['sku'] ? [ 'chưa có' ] : self::odd_sku( $guide, $item['sku'] ) );
		}
		foreach ( $item['units'] as $unit ) {
			$key   = WooStock::key( $unit['own_sku'] );
			$notes = '' === $unit['own_sku'] ? [ 'chưa có' ] : self::odd_sku( $guide, $unit['own_sku'] );
			if ( '' !== $unit['own_sku'] && ! in_array( $key, $known, true ) ) {
				$notes[] = 'website không có SKU này';
			}
			if ( '' !== $unit['own_sku'] && $times[ $key ] > 1 ) {
				$notes[] = 'dùng chung cho ' . $times[ $key ] . ' phân loại';
			}
			self::typed_row( '' !== $unit['name'] ? $unit['name'] : 'Không có phân loại', 'skus[' . $unit['id'] . ']', $unit['own_sku'], $notes );
		}
		echo '</tbody></table><div class="opl-actions">';
		submit_button( 'Ghi SKU đã sửa lên Shopee', 'secondary', '', false, [ 'onclick' => "return confirm('Ghi các SKU đã sửa lên Shopee? Giá, tồn, tên và ảnh không đổi.');" ] );
		echo '</div></form></div>';
	}

	/**
	 * @param array<string,mixed> $product Woo product.
	 * @return string[]
	 */
	private static function unit_skus( array $product ): array {
		return array_column( $product['units'], 'sku' );
	}

	/**
	 * @return string[] A note when the SKU is not written the way the website writes them.
	 */
	private static function odd_sku( SkuGuide $guide, string $sku ): array {
		return $guide->fits( $sku ) ? [] : [ 'khác kiểu SKU của website' ];
	}

	/**
	 * @param string[] $notes Notes.
	 */
	private static function typed_row( string $label, string $name, string $sku, array $notes ): void {
		echo '<tr><td>' . esc_html( $label ) . '</td><td><input type="text" class="regular-text code" name="' . esc_attr( $name ) . '" value="' . esc_attr( $sku ) . '" maxlength="' . (int) SkuMerge::MAX_SKU . '" aria-label="' . esc_attr( 'SKU của ' . $label ) . '"></td><td class="opl-muted">' . esc_html( implode( ', ', $notes ) ) . '</td></tr>';
	}

	/**
	 * Woo products to choose units from: the one picked above, then those whose names look most like the item.
	 *
	 * @param array<string,mixed>            $item     Shopee item.
	 * @param array<string,mixed>            $product  Woo product picked above.
	 * @param array<int,array<string,mixed>> $products WooCatalog::products().
	 * @return array<int,array<string,mixed>> Products.
	 */
	private static function unit_groups( array $item, array $product, array $products ): array {
		$name   = $item['name'] . ' ' . implode( ' ', array_column( $item['units'], 'name' ) );
		$scores = [];
		foreach ( $products as $id => $other ) {
			if ( $id !== $product['id'] ) {
				$scores[ $id ] = Text::score( $name, $other['name'] );
			}
		}
		arsort( $scores );
		$out = [ $product ];
		foreach ( array_slice( array_keys( $scores ), 0, self::MAX_OTHERS ) as $id ) {
			$out[] = $products[ $id ];
		}
		return $out;
	}

	/**
	 * Chosen at first: units of any product that already have the same SKU, then units of the product picked above whose
	 * names fit.
	 *
	 * @param array<string,mixed>            $item    Shopee item.
	 * @param array<string,mixed>            $product Woo product picked above.
	 * @param array<int,array<string,mixed>> $groups  unit_groups().
	 * @return array<int,int> model_id => Woo unit id, 0 = not sure.
	 */
	private static function suggest( array $item, array $product, array $groups ): array {
		$by_sku = [];
		foreach ( $groups as $group ) {
			foreach ( $group['units'] as $unit ) {
				$by_sku[ WooStock::key( $unit['sku'] ) ][] = $unit['id'];
			}
		}
		$pairs = [];
		$left  = [];
		foreach ( $item['units'] as $unit ) {
			$same = '' !== $unit['own_sku'] ? $by_sku[ WooStock::key( $unit['own_sku'] ) ] ?? [] : [];
			if ( 1 === count( $same ) ) {
				$pairs[ $unit['id'] ] = $same[0];
			} elseif ( ! Kinds::apart( $unit['name'], $product['name'] . ' , ' . implode( ' , ', array_column( $product['units'], 'name' ) ) ) ) {
				$left[] = $unit; // "Trắng 4 li" không phải là một phân loại của sản phẩm xanh lá, dù cỡ giống nhau.
			}
		}
		$free = array_filter(
			$product['units'],
			static function ( array $unit ) use ( $pairs ): bool {
				return ! in_array( $unit['id'], $pairs, true );
			}
		);
		return $pairs + Matcher::pair_units( $left, array_values( $free ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $list Items or products.
	 */
	private static function chooser( string $name, string $label, array $list, int $current ): void {
		echo '<label>' . esc_html( $label ) . ' <select name="' . esc_attr( $name ) . '" class="opl-wide"><option value="">Chọn sản phẩm</option>';
		foreach ( $list as $id => $row ) {
			echo '<option value="' . (int) $id . '"' . selected( $current, $id, false ) . '>' . esc_html( Text::clip( $row['name'], 80 ) . ( '' !== $row['sku'] ? ' – ' . $row['sku'] : '' ) . ' – ' . ( 'product' === $name ? '#' : '' ) . $id ) . '</option>';
		}
		echo '</select></label> ';
	}

	/* ---------- Tiêu chuẩn ---------- */

	/** Shopee's own opinion of the listings. */
	private function quality(): void {
		$index = $this->index();
		$last  = ListingCheck::last( $this->shop_id );
		$rows  = array_intersect_key( $last['rows'], $this->items );
		uasort(
			$rows,
			static function ( array $a, array $b ): int {
				return ListingCheck::rank( $a ) <=> ListingCheck::rank( $b );
			}
		);
		$counts = array_count_values( array_column( $rows, 'level' ) ) + array_fill_keys( array_keys( ListingCheck::LEVELS ), 0 );
		$bad    = count( array_filter( $rows, [ self::class, 'punished' ] ) );
		if ( $rows ) {
			echo '<div class="opl-kpis">';
			foreach ( [
				[ '3', 'Xuất sắc', $counts[3], 'Không còn gì phải bổ sung' ],
				[ '2', 'Đạt', $counts[2], 'Còn việc nên làm thêm' ],
				[ '1', 'Cần cải thiện', $counts[1], 'Nên sửa trước khi chạy quảng cáo' ],
				[ 'bad', 'Vi phạm, bị hạ hiển thị', $bad, 'Phải sửa ngay' ],
			] as $tile ) {
				$url = self::list_url(
					[
						'view'  => 'quality',
						'level' => $tile[0],
					]
				);
				Html::kpi( $tile[1], '<a href="' . esc_url( $url ) . '">' . Html::number( $tile[2] ) . '</a>', $tile[3] );
			}
			echo '</div>';
		}
		echo '<div class="opl-card"><h2>Shopee chấm chất lượng bài đăng</h2><p>Kết quả do chính Shopee chấm. Bấm <strong>Sửa trên Shopee</strong> để mở đúng sản phẩm trong Kênh Người Bán, sửa và lưu ở đó, đợi vài phút rồi bấm chấm lại để biết bài đã đạt chưa.</p><div class="opl-check">';
		Html::form_start( 'opl_shopee_catalog_check', 'opl-inline' );
		submit_button( $rows ? 'Chấm lại ngay' : 'Lấy kết quả chấm từ Shopee', $rows ? 'secondary' : 'primary', '', false );
		echo '</form> <span class="opl-muted">' . ( $last['at'] ? 'Lần gần nhất: ' . Html::date( $last['at'] ) : '' ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $rows ) {
			$this->quality_list( $rows, $counts, $bad, $index );
		}
		echo '</div>';
	}

	/**
	 * Shopee punishes the listing or hides it from buyers.
	 *
	 * @param array<string,mixed> $row ListingCheck row.
	 */
	private static function punished( array $row ): bool {
		return $row['problems'] || $row['deboost'];
	}

	/**
	 * @param array<int,array<string,mixed>> $rows   item_id => ListingCheck row, the worst first.
	 * @param array<int,int>                 $counts Level => count.
	 * @param array<string,mixed>            $index  index().
	 */
	private function quality_list( array $rows, array $counts, int $bad, array $index ): void {
		$options = [
			''    => 'Tất cả (' . count( $rows ) . ')',
			'bad' => 'Vi phạm, bị hạ hiển thị (' . $bad . ')',
		];
		foreach ( ListingCheck::LEVELS as $level => $label ) {
			$options[ $level ] = $label[0] . ' (' . $counts[ $level ] . ')';
		}
		$level  = self::param( 'level' );
		$level  = isset( $options[ $level ] ) ? $level : '';
		$search = self::param( 's' );
		$list   = self::slice(
			array_filter(
				$rows,
				function ( array $row, int $id ) use ( $level, $search, $index ): bool {
					$fits = '' === $level || ( 'bad' === $level ? self::punished( $row ) : (int) $level === $row['level'] );
					return $fits && Text::finds( $search, self::words( [ $this->items[ $id ] ] ) . self::words( array_map( [ $this, 'product' ], $index['sold'][ $id ] ) ) );
				},
				ARRAY_FILTER_USE_BOTH
			)
		);
		self::filter_bar( 'quality', 'level', $options, $level, $search );
		self::top_pager( $list );
		echo '<table class="widefat striped opl-catalog"><thead><tr><th>Sản phẩm</th><th>Shopee chấm</th><th>Việc nên làm</th><th>Sửa ở đâu</th></tr></thead><tbody>';
		ProductLinks::prime( array_merge( [], ...array_values( array_intersect_key( $index['sold'], $list['rows'] ) ) ) );
		foreach ( $list['rows'] as $id => $row ) {
			$this->quality_row( $this->items[ $id ], $row, $index['sold'][ $id ] );
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="4">Không có sản phẩm nào khớp bộ lọc.</td></tr>';
		}
		echo '</tbody></table><div class="tablenav">';
		self::pager( $list );
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $item     Shopee item.
	 * @param array<string,mixed> $row      ListingCheck row.
	 * @param int[]               $products Its Woo products.
	 */
	private function quality_row( array $item, array $row, array $products ): void {
		$level = ListingCheck::LEVELS[ $row['level'] ];
		echo '<tr><td>' . wp_kses_post( Html::thumb( $item['image'] ) ) . '<strong>' . esc_html( $item['name'] ) . '</strong>' . wp_kses_post( ProductLinks::both( $this->shop_id, $item['id'], $products, $item['status'] ) ) . '</td><td>' . wp_kses_post( Html::badge( $level[0], $level[1] ) ) . ( $row['deboost'] ? ' ' . wp_kses_post( Html::badge( 'Bị hạ hiển thị', 'bad' ) ) : '' ) . '</td><td><ul class="opl-issues">';
		foreach ( $row['problems'] as $problem ) {
			echo '<li class="opl-bad"><strong>' . esc_html( $problem['type'] ) . '</strong>: ' . esc_html( trim( $problem['reason'] . '. ' . $problem['advice'], '. ' ) ) . ( $problem['until'] ? ' (hạn sửa ' . Html::date( $problem['until'], 'd/m/Y' ) . ')' : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		foreach ( $row['tasks'] as $task ) {
			echo '<li>' . esc_html( ListingCheck::TASKS[ $task ] ?? 'Việc số ' . $task . ' (xem trong Kênh Người Bán)' ) . '</li>';
		}
		if ( ! $row['problems'] && ! $row['tasks'] ) {
			echo '<li class="opl-muted">Không có</li>';
		}
		$todo = $row['problems'] || $row['tasks'];
		echo '</ul></td><td class="opl-todo"><a class="button' . ( $todo ? ' button-primary' : '' ) . '" href="' . esc_url( ProductLinks::seller_url( $item['id'] ) ) . '" target="_blank" rel="noopener noreferrer" title="Mở sản phẩm này trong Kênh Người Bán để sửa">Sửa trên Shopee ↗</a></td></tr>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows rows().
	 */
	private function health( array $rows ): void {
		$settings = $this->plugin->settings();
		$shop     = $this->plugin->connected_shop();
		$full     = $shop ? $this->plugin->state()->get( $shop['env'], $shop['shop_id'], 'products_full' ) : [];
		$stats    = ( new StockRepository() )->stats( $this->shop_id );
		$checks   = Health::check(
			$rows,
			[
				'blocker'      => $this->plugin->sync_blocker(),
				'manage_stock' => 'yes' === get_option( 'woocommerce_manage_stock' ),
				'currency'     => get_woocommerce_currency(),
				'synced_at'    => (int) ( $full['last_full_at'] ?? 0 ),
				'stock_sync'   => (bool) $settings->get( 'stock_sync' ),
				'chosen'       => (int) $stats['enabled'],
				'ruled'        => count( StockList::filter( ( new StockList() )->rows( $this->shop_id, 0 ), 'rule' ) ),
				'template'     => (int) $settings->get( 'catalog_template' ),
				'ai_ready'     => $this->plugin->ai()->ready(),
				'content'      => ContentCompare::totals( ( new ContentCompare( $this->shop_id ) )->states() ),
				'style'        => StyleWatch::on() ? StyleWatch::todo( StyleWatch::saved()['counts'] ) : null,
				'late'         => StyleWatch::late(),
			],
			time()
		);
		$links    = [
			'settings' => [ Html::url( SettingsPage::SLUG ), 'Mở Cài đặt' ],
			'wc'       => [ admin_url( 'admin.php?page=wc-settings&tab=products&section=inventory' ), 'Mở cài đặt WooCommerce' ],
			'products' => [ Html::url( self::SLUG ), 'Cập nhật danh sách' ],
			'stock'    => [ Html::url( StockPage::SLUG ), 'Mở Tồn kho' ],
			'ai'       => [ Html::url( AiPage::SLUG ), 'Mở Cấu hình AI' ],
			'standard' => [ '#opl-standard', 'Chọn bên dưới' ],
			'prices'   => [
				self::list_url(
					[
						'view'  => 'standard',
						'price' => PriceCheck::LOW,
					]
				) . '#opl-prices',
				'Xem bảng giá',
			],
			'issues'   => [ Html::url( self::SLUG, [ 'group' => 'issues' ] ), 'Xem các dòng cần sửa' ],
			'content'  => [ self::content_url(), 'Mở Ảnh và bài đăng' ],
			'watch'    => [ CatalogDecor::url( [ 'part' => 'watch' ] ), 'Mở Theo dõi mẫu' ],
			'renew'    => [ CatalogDecor::url( [ 'part' => 'renew' ] ), 'Mở Cập nhật mẫu' ],
		];
		echo '<div class="opl-card"><h2>Kiểm tra cấu hình hai sàn</h2><table class="widefat striped"><tbody>';
		foreach ( $checks as $check ) {
			$badge = [
				Health::OK   => [ 'Đạt', 'ok' ],
				Health::WARN => [ 'Nên xem', 'warn' ],
				Health::BAD  => [ 'Phải sửa', 'bad' ],
			][ $check['level'] ];
			$link  = isset( Matcher::GROUPS[ $check['fix'] ] ) ? [ Html::url( self::SLUG, [ 'group' => $check['fix'] ] ), 'Xem danh sách' ] : ( $links[ $check['fix'] ] ?? null );
			echo '<tr><td>' . wp_kses_post( Html::badge( $badge[0], $badge[1] ) ) . '</td><th scope="row">' . esc_html( $check['label'] ) . '</th><td>' . esc_html( $check['text'] ) . '</td><td>' . ( $link ? '<a href="' . esc_url( $link[0] ) . '">' . esc_html( $link[1] ) . '</a>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows rows().
	 */
	private function standard( array $rows ): void {
		$settings = $this->plugin->settings();
		$products = array_filter(
			( new WooCatalog() )->products(),
			static function ( array $product ): bool {
				return 'publish' === $product['status'];
			}
		);
		echo '<div class="opl-card" id="opl-standard"><h2>Tiêu chuẩn khi soạn sản phẩm</h2>';
		Html::form_start( 'opl_shopee_catalog_settings' );
		echo '<table class="form-table"><tbody><tr><th scope="row"><label for="opl-template">Sản phẩm mẫu trên website</label></th><td><select id="opl-template" name="catalog_template" class="opl-wide"><option value="0">Tự chọn sản phẩm giống nhất</option>';
		foreach ( $products as $id => $product ) {
			echo '<option value="' . (int) $id . '"' . selected( (int) $settings->get( 'catalog_template' ), $id, false ) . '>' . esc_html( $product['name'] . ' – #' . $id ) . '</option>';
		}
		echo '</select><p class="description">Sản phẩm kéo về từ Shopee lấy theo mẫu này: danh mục, thuộc tính, thương hiệu, thẻ, đoạn Cam kết và Hướng dẫn bảo quản, cách viết SEO.</p></td></tr>';
		echo '<tr><th scope="row"><label for="opl-pictures">Bộ ảnh chuẩn</label></th><td><select id="opl-pictures" name="catalog_pictures">';
		foreach ( ContentSync::LEADS as $lead => $label ) {
			echo '<option value="' . esc_attr( $lead ) . '"' . selected( $settings->get( 'catalog_pictures' ), $lead, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">Dùng khi bấm So và đồng bộ ở tab Ảnh và bài đăng: plugin chọn sẵn ảnh của bên này và đánh dấu ghi sang bên kia, vẫn phải duyệt từng sản phẩm. Google Mua sắm không nhận ảnh có khung, logo hoặc chữ chèn, nên website chạy Google Mua sắm thì giữ ảnh gốc.</p></td></tr>';
		$this->price_rule( $rows );
		echo '<tr><th scope="row">Gói hàng mặc định</th><td><input type="number" min="1" max="50000" class="small-text" name="shopee_weight" value="' . esc_attr( (string) $settings->get( 'shopee_weight' ) ) . '"> gam, ';
		foreach ( [ 'shopee_length', 'shopee_width', 'shopee_height' ] as $i => $key ) {
			echo ( $i ? ' × ' : '' ) . '<input type="number" min="1" max="200" class="small-text" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $settings->get( $key ) ) . '">';
		}
		echo ' cm (dài × rộng × cao)<p class="description">Dùng khi sản phẩm Woo và sản phẩm Shopee tương tự đều chưa có số này.</p></td></tr></tbody></table>';
		submit_button( 'Lưu tiêu chuẩn' );
		echo '</form></div>';
	}

	/**
	 * The part of the form about prices: a general percent, one for each category, and the chain inside a combo.
	 *
	 * @param array<int,array<string,mixed>> $rows rows().
	 */
	private function price_rule( array $rows ): void {
		$settings = $this->plugin->settings();
		$rule     = PriceRule::load( $settings );
		$general  = PriceRule::text( (float) $settings->get( 'shopee_price_percent' ) );
		$rates    = (array) $settings->get( 'shopee_price_categories' );
		$terms    = WooStandard::terms( 'product_cat' );
		$to       = time() - ShopEconomics::SKIP_DAYS * DAY_IN_SECONDS;
		$facts    = PriceRates::facts( $rows, $this->products, $rule, ( new Queries( $this->shop_id ) )->received_by_item( $to - ShopEconomics::DAYS * DAY_IN_SECONDS, $to ) );
		$web      = PriceRule::REGULAR === $rule->base() ? 'giá gốc trên web' : 'giá đang bán trên web';
		echo '<tr><th scope="row">Giá đưa lên Shopee</th><td><select name="shopee_price" aria-label="Lấy giá nào trên website"><option value="sale"' . selected( $settings->get( 'shopee_price' ), PriceRule::SALE, false ) . '>Giá đang bán trên web</option><option value="regular"' . selected( $settings->get( 'shopee_price' ), PriceRule::REGULAR, false ) . '>Giá gốc trên web</option></select> cộng thêm <input type="text" inputmode="decimal" class="small-text" name="shopee_price_percent" value="' . esc_attr( $general ) . '" aria-label="Mức cộng chung"> %';
		echo '<p class="description">Mức chung, dùng cho sản phẩm không thuộc danh mục nào có mức riêng bên dưới. Kết quả làm tròn lên nghìn đồng.</p><p class="description"><strong>Giá gốc</strong> ổn định hơn: website tăng hay bớt giảm giá thì giá đưa lên Shopee không đổi theo. Đổi loại giá thì phải đặt lại các mức cộng, vì mức cũ tính trên loại giá kia.</p></td></tr>';

		echo '<tr><th scope="row">Mức cộng theo danh mục</th><td><table class="widefat striped opl-rates"><thead><tr><th>Danh mục trên website</th><th class="num">Sản phẩm</th><th>Cộng thêm (%)</th><th>Đang áp dụng</th><th>Shopee đang hơn web</th><th>Shopee giữ lại</th></tr></thead><tbody>';
		foreach ( self::tree( $terms ) as [ $id, $depth ] ) {
			$from = $rule->source( $id );
			$now  = PriceRule::text( $rule->percent( [ $id ] ) ) . ' %';
			$why  = $id === $from ? 'mức riêng' : ( $from ? 'theo ' . $terms[ $from ]['name'] : 'theo mức chung' );
			echo '<tr><td>' . esc_html( str_repeat( '— ', $depth ) . $terms[ $id ]['name'] ) . '</td><td class="num">' . (int) $terms[ $id ]['count'] . '</td><td><input type="text" inputmode="decimal" class="small-text" name="percents[' . (int) $id . ']" value="' . esc_attr( isset( $rates[ $id ] ) ? PriceRule::text( (float) $rates[ $id ] ) : '' ) . '" aria-label="' . esc_attr( 'Mức cộng của ' . $terms[ $id ]['name'] ) . '"></td><td>' . esc_html( $now ) . ' <small class="opl-muted">' . esc_html( $why ) . '</small></td>';
			self::fact_cells( $facts[ $id ] ?? [] );
			echo '</tr>';
		}
		echo '<tr><td><strong>Cả shop</strong></td><td class="num"></td><td></td><td></td>';
		self::fact_cells( $facts[0] ?? [] );
		echo '</tr></tbody></table><p class="description">Để trống: theo danh mục cha, không có thì theo mức chung. Sản phẩm thuộc cả danh mục cha lẫn danh mục con thì theo danh mục con; thuộc nhiều danh mục ngang nhau thì lấy mức cao nhất.</p>';
		echo '<p class="description"><strong>Shopee đang hơn web</strong>: các món đang bán ở hai sàn chênh bao nhiêu so với ' . esc_html( $web ) . ', lấy mức ở giữa, không tính giá dây trong combo. Đặt mức cộng bằng số này thì món mới cùng mặt bằng giá với món cũ.</p>';
		echo '<p class="description"><strong>Shopee giữ lại</strong>: phần giá bán shop không nhận về (phí sàn, thuế, mã giảm giá của shop), theo đơn đã hoàn thành trong ' . (int) ShopEconomics::DAYS . ' ngày, trừ ' . (int) ShopEconomics::SKIP_DAYS . ' ngày gần nhất. Cộng đúng mức ghi bên cạnh thì tiền thu về bằng ' . esc_html( $web ) . '.</p></td></tr>';

		echo '<tr><th scope="row">Giá dây trong combo</th><td>Trên Shopee <input type="text" inputmode="numeric" class="small-text opl-price" name="shopee_chain_price" value="' . esc_attr( (string) $settings->get( 'shopee_chain_price' ) ) . '" aria-label="Giá dây trong combo trên Shopee"> ₫, trên website <input type="text" inputmode="numeric" class="small-text opl-price" name="woo_chain_price" value="' . esc_attr( (string) $settings->get( 'woo_chain_price' ) ) . '" aria-label="Giá dây trong combo trên website"> ₫';
		echo '<p class="description">Combo mới trên Shopee bằng giá mặt dây trên Shopee cộng số này. Nhận ra combo theo SKU: <code>-C42</code>, <code>-C</code> đi với mặt dây <code>-M</code>. Để 0 thì combo tính theo phần trăm như món khác.</p></td></tr>';

		echo '<tr><th scope="row">Giá lấy từ Shopee về</th><td>Trừ lại đúng mức đã cộng của danh mục đó, nên một món đưa lên rồi kéo về vẫn đúng giá cũ. Combo đang bán bằng mặt dây cộng giá dây thì đổi sang giá dây của website.<p class="description">Các mức trên chỉ dùng cho sản phẩm và phân loại mới. Giá của món đang bán ở hai sàn không bao giờ bị plugin sửa.</p></td></tr>';
	}

	/**
	 * Two cells of the table of rates that help to choose one.
	 *
	 * @param array<string,mixed> $fact PriceRates::facts() of one category, [] = nothing known.
	 */
	private static function fact_cells( array $fact ): void {
		echo '<td>' . ( isset( $fact['gap'] ) ? esc_html( PriceRule::text( $fact['gap'] ) . ' %' ) . ' <small class="opl-muted">' . (int) $fact['units'] . ' phân loại</small>' : '<span class="opl-muted">chưa có món để so</span>' ) . '</td><td>';
		if ( isset( $fact['kept'] ) ) {
			echo esc_html( PriceRule::text( 100 * $fact['kept'] ) . ' %, bù đủ cần cộng ' . PriceRule::text( $fact['cover'] ) . ' %' ) . ' <small class="opl-muted">' . (int) $fact['sold'] . ' lượt bán</small>';
		} else {
			echo '<span class="opl-muted">' . esc_html( empty( $fact['sold'] ) ? 'chưa có đơn' : 'mới ' . (int) $fact['sold'] . ' lượt bán, chưa đủ để tính' ) . '</span>';
		}
		echo '</td>';
	}

	/**
	 * Categories in the order of their tree.
	 *
	 * @param array<int,array{name:string,count:int,parent:int}> $terms WooStandard::terms().
	 * @return array<int,array{0:int,1:int}> Term id and depth.
	 */
	private static function tree( array $terms, int $parent = 0, int $depth = 0 ): array {
		$out = [];
		foreach ( $terms as $id => $term ) {
			$above = isset( $terms[ $term['parent'] ] ) ? $term['parent'] : 0;
			if ( $above === $parent && $depth < 10 ) {
				$out = array_merge( $out, [ [ $id, $depth ] ], self::tree( $terms, $id, $depth + 1 ) );
			}
		}
		return $out;
	}

	/**
	 * What is on sale on both platforms, next to the price the rule asks for. Only to look at.
	 *
	 * @param array<int,array<string,mixed>> $rows rows().
	 */
	private function prices( array $rows ): void {
		$all     = PriceCheck::table( $rows );
		$counts  = array_count_values( array_column( $all, 'state' ) );
		$state   = self::param( 'price' );
		$state   = isset( PriceCheck::STATES[ $state ] ) ? $state : '';
		$search  = self::param( 's' );
		$options = [ '' => 'Tất cả (' . count( $all ) . ')' ];
		foreach ( PriceCheck::STATES as $key => $label ) {
			$options[ $key ] = $label . ' (' . ( $counts[ $key ] ?? 0 ) . ')';
		}
		$list    = self::slice(
			array_values(
				array_filter(
					$all,
					function ( array $price ) use ( $state, $search ): bool {
						return ( '' === $state || $state === $price['state'] ) && Text::finds( $search, $price['sku'] . ' ' . $price['name'] . self::words( [ $price['item'], $this->product( $price['product'] ) ] ) );
					}
				)
			)
		);
		$regular = PriceRule::REGULAR === $this->plugin->settings()->get( 'shopee_price' );
		echo '<div class="opl-card" id="opl-prices"><h2>Giá đang bán so với tiêu chuẩn</h2><p>' . ( $regular ? 'Giá theo tiêu chuẩn tính từ giá gốc trên website và mức cộng của danh mục, rồi so với giá gốc trên Shopee. Phần giảm của chương trình khuyến mãi không tính vào chênh lệch, chỉ ghi ở dòng nhỏ.' : 'Giá theo tiêu chuẩn tính từ giá đang bán trên website và mức cộng của danh mục, rồi so với giá khách đang trả trên Shopee.' ) . ' Lệch tới 1.000 đ là do làm tròn, coi như đúng. Bảng này chỉ để xem: plugin không sửa giá món đang bán. Muốn đổi thì sửa trong Kênh Người Bán.</p>';
		self::filter_bar( 'standard', 'price', $options, $state, $search );
		echo '<table class="widefat striped opl-catalog"><thead><tr><th>Phân loại trên Shopee</th><th class="num">' . ( $regular ? 'Giá gốc website' : 'Website đang bán' ) . '</th><th class="num">Cộng thêm</th><th class="num">Theo tiêu chuẩn</th><th class="num">' . ( $regular ? 'Giá gốc Shopee' : 'Shopee đang bán' ) . '</th><th class="num">Chênh lệch</th><th></th></tr></thead><tbody>';
		foreach ( $list['rows'] as $price ) {
			$tone = PriceCheck::LOW === $price['state'] ? ' opl-bad' : '';
			echo '<tr><td>' . esc_html( Text::clip( $price['item']['name'], 70 ) ) . '<br><code>' . esc_html( $price['sku'] ) . '</code> <small>' . esc_html( $price['name'] ) . '</small></td><td class="num">' . esc_html( Money::format( 100 * $price['web'] ) ) . '</td><td class="num">' . esc_html( PriceRule::text( $price['percent'] ) ) . ' %</td><td class="num">' . esc_html( Money::format( 100 * $price['want'] ) ) . '</td><td class="num">' . esc_html( Money::format( 100 * $price['have'] ) ) . ( $price['list'] !== $price['now'] ? '<br><small class="opl-muted">' . esc_html( $regular ? 'đang bán ' . Money::format( 100 * $price['now'] ) : 'giá gốc ' . Money::format( 100 * $price['list'] ) ) . '</small>' : '' ) . '</td>';
			echo '<td class="num' . esc_attr( $tone ) . '">' . ( PriceCheck::OK === $price['state'] ? '—' : esc_html( ( $price['diff'] > 0 ? '+' : '' ) . Money::format( 100 * $price['diff'] ) ) ) . '</td><td><a href="' . esc_url( ProductLinks::seller_url( $price['item']['id'] ) ) . '" target="_blank" rel="noopener noreferrer">Sửa trên Shopee ↗</a></td></tr>';
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="7">' . ( $all ? 'Không có phân loại nào khớp bộ lọc.' : 'Chưa có phân loại nào bán ở cả hai sàn.' ) . '</td></tr>';
		}
		echo '</tbody></table><div class="tablenav">';
		self::pager( $list );
		echo '</div></div>';
	}
}
