<?php
/**
 * Buttons of the pages "Ghép 2 sàn" and "Cấu hình AI" (all nonce + capability checked).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\AiPage;
use Opalina\ShopeeSync\Admin\Pages\CatalogPage;
use Opalina\ShopeeSync\Admin\Pages\CatalogVariations;
use Opalina\ShopeeSync\Ads\AdsMarket;
use Opalina\ShopeeSync\Ads\AdsResearch;
use Opalina\ShopeeSync\Ai\AiCheck;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\AiPrompts;
use Opalina\ShopeeSync\Ai\TavilyKeys;
use Opalina\ShopeeSync\Ai\TavilyResearch;
use Opalina\ShopeeSync\Ai\WebTools;
use Opalina\ShopeeSync\Catalog\CatalogJob;
use Opalina\ShopeeSync\Catalog\Drafter;
use Opalina\ShopeeSync\Catalog\DraftInput;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\ListingCheck;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Catalog\ShopeeCatalog;
use Opalina\ShopeeSync\Catalog\SkuMerge;
use Opalina\ShopeeSync\Catalog\VariationChoice;
use Opalina\ShopeeSync\Catalog\VariationPlan;
use Opalina\ShopeeSync\Catalog\VariationWriter;
use Opalina\ShopeeSync\Catalog\WooCatalog;
use Opalina\ShopeeSync\Catalog\WooDraft;
use Opalina\ShopeeSync\Catalog\WooStandard;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class CatalogActions extends FormHandler {

	/** Số sản phẩm nhận trong một lần bấm. */
	const MAX_ROWS = 50;

	public function register(): void {
		foreach ( [ 'catalog_queue', 'catalog_draft', 'catalog_link', 'catalog_sku', 'catalog_variations', 'catalog_check', 'catalog_settings', 'ai_settings', 'ai_prompt' ] as $action ) {
			add_action( 'admin_post_opl_shopee_' . $action, [ $this, $action ] );
		}
		add_action( 'wp_ajax_opl_shopee_ai_test', [ $this, 'ai_test' ] );
	}

	/**
	 * @return array<string,mixed> Unslashed form fields; each one is cleaned where it is used.
	 */
	private static function post(): array {
		return (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce trước.
	}

	private function shop_id(): int {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			$this->back( 'error', 'Chưa kết nối shop.', 'catalog' );
		}
		return (int) $shop['shop_id'];
	}

	private static function user(): string {
		return 'Người dùng #' . get_current_user_id();
	}

	/** The list the button was pressed on, with its filter and page; that list from the start when pressed elsewhere. */
	private static function list_url( string $view ): string {
		$from = SyncBar::back( 'catalog', (string) wp_get_referer() );
		parse_str( (string) wp_parse_url( $from, PHP_URL_QUERY ), $args );
		return $view === ( $args['view'] ?? '' ) ? $from : Html::url( CatalogPage::SLUG, [ 'view' => $view ] );
	}

	/** Put products into the queue: to Woo, to Shopee, to be compared by the AI, or to get the same pictures and texts. */
	public function catalog_queue(): void {
		$this->guard( 'opl_shopee_catalog_queue' );
		$post = self::post();
		$list = [];
		if ( isset( $post['one'] ) ) {
			$list[] = explode( ':', sanitize_text_field( (string) $post['one'] ) );
		} else {
			$op = sanitize_key( (string) ( $post['op'] ?? '' ) );
			foreach ( array_slice( (array) ( $post['rows'] ?? [] ), 0, self::MAX_ROWS ) as $row ) {
				$list[] = array_merge( [ $op ], explode( ':', sanitize_text_field( (string) $row ) ) );
			}
		}
		if ( ! $list ) {
			$this->back_to( 'error', 'Chưa đánh dấu sản phẩm nào.', SyncBar::back( 'catalog', (string) wp_get_referer() ) );
		}
		$shop_id = $this->shop_id();
		$rows    = [];
		foreach ( Matcher::rows( ( new ShopeeCatalog() )->items( $shop_id ), ( new WooCatalog() )->products(), PriceRule::load( $this->plugin->settings() ) ) as $row ) {
			$rows[ $row['item'] ? 'item:' . $row['item']['id'] : 'product:' . $row['product']['id'] ] = $row;
		}
		$ai     = ! empty( $post['ai'] ) && $this->plugin->ai()->ready();
		$queued = 0;
		$skip   = [];
		try {
			foreach ( $list as $ask ) {
				$row = $rows[ ( $ask[1] ?? '' ) . ':' . ( $ask[2] ?? '' ) ] ?? null;
				$why = $row ? $this->queue( $shop_id, (string) $ask[0], $row, $ai, absint( $ask[3] ?? 0 ) ) : 'không còn trong danh sách';
				if ( '' === $why ) {
					++$queued;
				} else {
					$skip[ $why ] = ( $skip[ $why ] ?? 0 ) + 1;
				}
			}
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), SyncBar::back( 'catalog', (string) wp_get_referer() ) );
		}
		$message = '';
		foreach ( $skip as $why => $times ) {
			$message .= ' Bỏ qua ' . $times . ': ' . $why . '.';
		}
		if ( ! $queued ) {
			$this->back_to( 'error', trim( $message ), SyncBar::back( 'catalog', (string) wp_get_referer() ) );
		}
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		$draft = 1 === count( $list ) && 'sync' === $list[0][0] ? ( new DraftRepository() )->find( $shop_id, DraftRepository::SYNC, (int) $list[0][2] ) : null;
		if ( $draft ) {
			$this->back_to( 'success', 'Đang đọc hai bên, thường mất dưới một phút.', CatalogPage::draft_url( (int) $draft['id'] ) );
		}
		$this->back_to( 'success', 'Đã xếp ' . $queued . ' sản phẩm. Bản nháp hiện ở đây trong ít phút.' . $message, Html::url( CatalogPage::SLUG, [ 'view' => 'drafts' ] ) );
	}

	/**
	 * @param array<string,mixed> $row  Matcher row.
	 * @param int                 $into Woo product that gets the new variations, 0 = the main one.
	 * @return string Why it was not queued ('' = queued).
	 * @throws SyncException On database errors.
	 */
	private function queue( int $shop_id, string $op, array $row, bool $ai, int $into = 0 ): string {
		$item    = $row['item'];
		$product = $row['product'];
		$target  = 0;
		$data    = [ 'ai' => $ai ];
		switch ( $op ) {
			case 'to_woo':
				if ( Matcher::SHOPEE !== $row['group'] ) {
					return 'đã có trên Woo';
				}
				$direction = DraftRepository::TO_WOO;
				break;
			case 'add':
				$into = $into ? $into : (int) ( $product['id'] ?? 0 );
				$new  = array_keys( array_column( $row['addable'], 'product', 'id' ), $into, true );
				if ( ! $new ) {
					return 'không có phân loại nào đủ SKU riêng để thêm vào Woo, hãy sửa SKU trước';
				}
				$direction = DraftRepository::TO_WOO;
				$target    = $into;
				$data      = [
					'mode'       => WooDraft::ADD_VARIATIONS,
					'product_id' => $into,
					'models'     => $new,
				];
				break;
			case 'to_shopee':
				if ( Matcher::WOO !== $row['group'] ) {
					return 'đã có trên Shopee';
				}
				$direction = DraftRepository::TO_SHOPEE;
				break;
			case 'audit':
				if ( ! $item || ! $product ) {
					return 'chưa ghép đủ hai sàn nên chưa rà soát được';
				}
				if ( ! $this->plugin->ai()->ready() ) {
					return 'chưa cấu hình AI';
				}
				$direction = DraftRepository::AUDIT;
				$target    = $product['id'];
				break;
			case 'sync':
				if ( ! $item || ! $product ) {
					return 'chưa có ở cả hai sàn nên chưa đồng bộ ảnh, bài được';
				}
				$old = ( new DraftRepository() )->find( $shop_id, DraftRepository::SYNC, $item['id'] );
				if ( $old && in_array( $old['state'], [ DraftRepository::DRAFT, DraftRepository::WAIT ], true ) ) {
					return 'đã có bản đang chờ, xem tab Bản nháp';
				}
				$direction = DraftRepository::SYNC;
				$target    = $product['id'];
				$data      = [ 'products' => $row['products'] ];
				break;
			default:
				return 'thao tác không hợp lệ';
		}
		$source = DraftRepository::TO_SHOPEE === $direction ? $product : $item;
		$id     = ( new DraftRepository() )->queue( $shop_id, $direction, $source['id'], $source['name'], $data, get_current_user_id(), $target );
		return $id ? '' : 'đang được xử lý dở, xem tab Bản nháp';
	}

	/** Buttons of one draft. */
	public function catalog_draft(): void {
		$this->guard( 'opl_shopee_catalog_draft' );
		$post    = self::post();
		$go      = sanitize_key( (string) ( $post['go'] ?? '' ) );
		$shop_id = $this->shop_id();
		$drafts  = new DraftRepository();
		$draft   = $drafts->get( $shop_id, absint( $post['id'] ?? 0 ) );
		$list    = self::list_url( 'drafts' );
		if ( ! $draft ) {
			$this->back_to( 'error', 'Không có bản nháp này.', $list );
		}
		$page = CatalogPage::draft_url( (int) $draft['id'] );
		if ( DraftRepository::WAIT === $draft['state'] ) {
			$this->back_to( 'error', 'Bản nháp đang được xử lý ở nền, hãy chờ xong.', $page );
		}
		try {
			if ( 'delete' === $go ) {
				$drafts->delete( $shop_id, (int) $draft['id'] );
				$this->plugin->logger()->info( 'catalog', self::user() . ' xóa bản nháp "' . $draft['title'] . '".' );
				$this->back_to( 'success', 'Đã xóa bản nháp.', $list );
			}
			if ( 'retry' === $go && DraftRepository::ERROR === $draft['state'] ) {
				CatalogJob::retry( $drafts, $draft );
				$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
				$this->back_to( 'success', 'Đã xếp thử lại.', $page );
			}
			if ( 'publish' === $go ) {
				$this->publish( $drafts, $draft );
				$this->back_to( 'success', 'Sản phẩm đã hiện trên Shopee. Shopee có thể duyệt thêm vài phút.', $page );
			}
			if ( in_array( $go, [ 'save', 'ai', 'create' ], true ) ) {
				$this->back_to( 'success', $this->edit( $drafts, $draft, $post, $go ), $page );
			}
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $page );
		}
		$this->back_to( 'error', 'Thao tác không hợp lệ.', $page );
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 * @throws SyncException When Shopee refused.
	 */
	private function publish( DraftRepository $drafts, array $draft ): void {
		if ( DraftRepository::TO_SHOPEE !== $draft['direction'] || DraftRepository::DONE !== $draft['state'] || WooDraft::blocked( $draft['issues'] ) ) {
			throw new SyncException( 'Sản phẩm này chưa sẵn sàng để hiện.' );
		}
		$this->plugin->context()->api->publish_item( (int) $draft['target_id'] );
		$draft['data']['hidden'] = false;
		$drafts->save( (int) $draft['id'], [], $draft['data'] );
		$this->plugin->logger()->warning( 'catalog', self::user() . ' cho hiện sản phẩm Shopee ' . $draft['target_id'] . '.' );
	}

	/**
	 * Save the form of a draft, then maybe hand it on.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $post  Form.
	 * @param string              $go    save|ai|create.
	 * @return string What happened.
	 * @throws SyncException When it cannot be saved, or is not ready to be created.
	 */
	private function edit( DraftRepository $drafts, array $draft, array $post, string $go ): string {
		$to_woo = DraftRepository::TO_WOO === $draft['direction'];
		if ( DraftRepository::AUDIT === $draft['direction'] || DraftRepository::DONE === $draft['state'] || ! isset( $draft['data']['units'] ) ) {
			throw new SyncException( 'Bản nháp này không sửa được nữa.' );
		}
		$drafter = new Drafter( $this->plugin->context(), $this->plugin->settings() );
		$data    = $to_woo ? DraftInput::woo( $draft['data'], $post ) : DraftInput::shopee( $draft['data'], $post );
		if ( $to_woo ) {
			$data = WooDraft::reprice( $data, PriceRule::load( $this->plugin->settings() ) );
		} else {
			$category = absint( $post['category_id'] ?? 0 );
			if ( $category && $category !== (int) $data['category_id'] ) {
				$data = $drafter->change_category( $data, $category );
			}
		}
		$issues         = $drafter->issues( $draft, $data );
		$draft['data']  = $data;
		$draft['title'] = '' !== $data['name'] ? $data['name'] : $draft['title'];
		$drafts->save(
			(int) $draft['id'],
			[
				'state' => DraftRepository::DRAFT,
				'error' => '',
				'title' => $draft['title'],
			],
			$data,
			$issues
		);
		if ( 'ai' === $go ) {
			if ( ! $this->plugin->ai()->ready() ) {
				throw new SyncException( 'Chưa cấu hình AI. Vào Shopee Sync → Cấu hình AI.' );
			}
			CatalogJob::start( $drafts, $draft, DraftRepository::WRITE );
			$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
			return 'Đã lưu. AI đang viết lại ở nền, thường mất 1–3 phút.';
		}
		if ( 'create' !== $go ) {
			return WooDraft::blocked( $issues ) ? 'Đã lưu. Còn mục phải sửa trước khi tạo.' : 'Đã lưu. Bản nháp đủ điều kiện để tạo.';
		}
		if ( WooDraft::blocked( $issues ) ) {
			throw new SyncException( 'Đã lưu nhưng chưa tạo: còn mục "Phải sửa" ở trên.' );
		}
		CatalogJob::start( $drafts, $draft, DraftRepository::CREATE );
		$this->plugin->logger()->warning( 'catalog', self::user() . ' duyệt tạo sản phẩm ' . DraftRepository::DIRECTIONS[ $draft['direction'] ] . ': "' . $draft['title'] . '".' );
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		return 'Đang tạo sản phẩm ở nền, thường mất 1–2 phút.';
	}

	/** One Shopee item whose units exist on Woo, in one product or several: make the SKUs the same. */
	public function catalog_link(): void {
		$this->guard( 'opl_shopee_catalog_link' );
		$post    = self::post();
		$shop_id = $this->shop_id();
		$item    = ( new ShopeeCatalog() )->items( $shop_id )[ absint( $post['item'] ?? 0 ) ] ?? null;
		$woo     = ( new WooCatalog() )->products();
		$product = $woo[ absint( $post['product'] ?? 0 ) ] ?? null;
		if ( ! $item || ! $product ) {
			$this->back( 'error', 'Một trong hai sản phẩm không còn.', 'catalog' );
		}
		$url = CatalogPage::link_url( $item['id'], $product['id'] );
		try {
			$units   = array_column( array_merge( ...array_values( array_column( $woo, 'units' ) ) ), null, 'id' );
			$pairs   = self::pairs( $item, $units, (array) ( $post['pairs'] ?? [] ) );
			$plan    = self::sku_plan( $item, $units, $pairs, 'shopee' === ( $post['keep'] ?? '' ) );
			$merge   = new SkuMerge( $this->plugin->context() );
			$since   = time();
			$to_woo  = $merge->to_woo( $plan['woo'] );
			$to_shop = $plan['shopee'] ? $merge->to_shopee( $item['id'], $plan['shopee'] ) : 0;
			$managed = ! empty( $post['manage_stock'] ) ? $merge->manage_stock( $item['id'], $pairs ) : 0;
			$linked  = ! empty( $post['link_stock'] ) ? $merge->link_stock( $item['id'], array_keys( $pairs ), $since ) : 0;
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $url );
		}
		$owners = [];
		foreach ( $woo as $id => $owner ) {
			if ( array_intersect( array_column( $owner['units'], 'id' ), $pairs ) ) {
				$owners[] = '#' . $id;
				update_post_meta( $id, WooCatalog::LINK_META, (string) $item['id'] );
			}
		}
		$message = 'Đã ghép ' . count( $pairs ) . ' phân loại Shopee với ' . count( $owners ) . ' sản phẩm Woo: sửa ' . $to_shop . ' SKU trên Shopee, ' . $to_woo . ' SKU trên Woo, bật quản lý tồn cho ' . $managed . ', chọn thêm ' . $linked . ' SKU vào đồng bộ tồn kho.';
		$this->plugin->logger()->warning( 'catalog', self::user() . ' ghép Shopee ' . $item['id'] . ' với Woo ' . implode( ', ', $owners ) . '. ' . $message );
		if ( $linked && $this->plugin->settings()->get( 'stock_sync' ) ) {
			$this->plugin->scheduler()->run_soon( Scheduler::H_STOCK );
		}
		$this->back_to( 'success', $message, $url );
	}

	/** SKUs typed by hand for one Shopee listing. */
	public function catalog_sku(): void {
		$this->guard( 'opl_shopee_catalog_sku' );
		$post = self::post();
		$item = ( new ShopeeCatalog() )->items( $this->shop_id() )[ absint( $post['item'] ?? 0 ) ] ?? null;
		if ( ! $item ) {
			$this->back( 'error', 'Bài Shopee này không còn.', 'catalog' );
		}
		$url  = CatalogPage::link_url( $item['id'], absint( $post['product'] ?? 0 ) );
		$text = static function ( $value ): string {
			return is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
		};
		$skus = [];
		foreach ( (array) ( $post['skus'] ?? [] ) as $model_id => $sku ) {
			$skus[ absint( $model_id ) ] = $text( $sku );
		}
		try {
			$changed = ( new SkuMerge( $this->plugin->context() ) )->typed( $item['id'], $text( $post['own'] ?? '' ), $skus );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $url );
		}
		if ( $changed ) {
			$this->plugin->logger()->warning( 'catalog', self::user() . ' sửa tay ' . $changed . ' SKU của bài Shopee ' . $item['id'] . '.' );
		}
		$this->back_to( 'success', $changed ? 'Đã ghi ' . $changed . ' SKU lên Shopee. Giá, tồn, tên và ảnh không đổi.' : 'SKU trên Shopee đã đúng như vậy, không phải ghi gì.', $url );
	}

	/** Options of one listing to take away or to add: keep the choice and show the plan, or write the plan that was shown. */
	public function catalog_variations(): void {
		$this->guard( CatalogVariations::ACTION );
		$post = self::post();
		$item = absint( $post['item'] ?? 0 );
		$url  = CatalogVariations::url( $item );
		$go   = is_string( $post['go'] ?? null ) ? $post['go'] : '';
		$this->shop_id();
		if ( 'clear' === $go ) {
			VariationChoice::clear( $item );
			$this->back_to( 'success', 'Đã bỏ lựa chọn. Chưa ghi gì lên Shopee.', $url );
		}
		try {
			$ctx  = $this->plugin->context();
			$page = VariationChoice::page( $ctx, $this->plugin->settings(), $item );
			if ( 'write' === $go ) {
				$this->write_variations( $ctx, $page, is_string( $post['stamp'] ?? null ) ? $post['stamp'] : '' );
			}
			$choice = VariationChoice::read( $post, $page );
			$marked = VariationChoice::mark( $choice, $page );
			VariationChoice::save( $item, $choice );
			$new  = VariationChoice::wanted( $choice, $page );
			$said = $marked ? 'Đã lưu ' . $marked . ' lựa chọn "Không bán trên Shopee". ' : '';
			if ( ! $choice['gone'] && ! $new ) {
				VariationChoice::clear( $item );
				$this->back_to( $marked ? 'success' : 'warning', $said . 'Chưa chọn gì để thêm hoặc gỡ trên Shopee.', $url );
			}
			VariationPlan::after( $page['live'], $choice['gone'], $new );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $url );
		}
		$this->back_to( 'success', $said . 'Xem lại bảng dưới đây rồi bấm "Ghi lên Shopee". Hiện chưa ghi gì.', $url );
	}

	/**
	 * @param array<string,mixed> $page  VariationChoice::page().
	 * @param string              $stamp Of the plan the owner saw.
	 * @return never
	 * @throws SyncException When it was not written, or only a part.
	 */
	private function write_variations( Context $ctx, array $page, string $stamp ): void {
		$item   = (int) $page['live']['item'];
		$choice = VariationChoice::get( $item );
		if ( ! $choice || '' === $stamp || $stamp !== $choice['stamp'] ) {
			throw new SyncException( 'Chưa ghi gì: lựa chọn đã quá lâu hoặc đã đổi. Chọn lại rồi xem trước.' );
		}
		$blocker = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			throw new SyncException( 'Chưa ghi gì: ' . $blocker );
		}
		$writer = new VariationWriter( $ctx, (int) $this->plugin->settings()->get( 'stock_buffer' ) );
		$done   = $writer->apply( $item, $stamp, $choice['gone'], VariationChoice::wanted( $choice, $page ), $choice['link'] );
		VariationChoice::clear( $item );
		$message = 'Đã ghi lên Shopee: gỡ ' . $done['removed'] . ', thêm ' . $done['added'] . ' phân loại' . ( $done['emptied'] ? ', bỏ ' . $done['emptied'] . ' lựa chọn trống' : '' ) . '.';
		$this->plugin->logger()->warning( 'catalog', self::user() . ' thêm, bớt phân loại bài Shopee ' . $item . '. ' . $message );
		if ( $done['added'] && $choice['link'] && $this->plugin->settings()->get( 'stock_sync' ) ) {
			$this->plugin->scheduler()->run_soon( Scheduler::H_STOCK );
		}
		$this->back_to( $done['wrong'] ? 'warning' : 'success', $message . ( $done['wrong'] ? ' Nhưng cần xem lại: ' . implode( '; ', $done['wrong'] ) . '.' : ' Đã đọc lại và đối chiếu: các phân loại được giữ không đổi giá, SKU, tên.' ), CatalogVariations::url( $item ) );
	}

	/**
	 * @param array<string,mixed>            $item  Shopee item.
	 * @param array<int,array<string,mixed>> $units Every Woo unit, by id.
	 * @param array<int|string,mixed>        $asked model_id => Woo unit id, from the form.
	 * @return array<int,int> Only models of this item and units that exist. Several models may be the same unit.
	 * @throws SyncException When nothing is chosen.
	 */
	private static function pairs( array $item, array $units, array $asked ): array {
		$models = array_column( $item['units'], 'id' );
		$pairs  = [];
		foreach ( $asked as $model_id => $woo_id ) {
			if ( in_array( (int) $model_id, $models, true ) && isset( $units[ absint( $woo_id ) ] ) ) {
				$pairs[ (int) $model_id ] = absint( $woo_id );
			}
		}
		if ( ! $pairs ) {
			throw new SyncException( 'Chưa chọn phân loại nào để ghép.' );
		}
		return $pairs;
	}

	/**
	 * Which SKUs to write where.
	 *
	 * @param array<string,mixed>            $item        Shopee item.
	 * @param array<int,array<string,mixed>> $units       Every Woo unit, by id.
	 * @param array<int,int>                 $pairs       pairs().
	 * @param bool                           $keep_shopee The SKUs of Shopee are the right ones.
	 * @return array{shopee:array<int,string>,woo:array<int,string>}
	 * @throws SyncException When a pair has no SKU on either side, or one Woo unit would need two SKUs.
	 */
	private static function sku_plan( array $item, array $units, array $pairs, bool $keep_shopee ): array {
		$shopee = array_column( $item['units'], 'own_sku', 'id' );
		$final  = [];
		$out    = [
			'shopee' => [],
			'woo'    => [],
		];
		foreach ( $pairs as $model_id => $woo_id ) {
			$theirs = $shopee[ $model_id ];
			$ours   = $units[ $woo_id ]['sku'];
			$right  = $keep_shopee ? ( '' !== $theirs ? $theirs : $ours ) : ( '' !== $ours ? $ours : $theirs );
			if ( '' === $right ) {
				throw new SyncException( 'Có phân loại chưa có SKU ở cả hai sàn. Đặt SKU trong Woo trước rồi ghép lại.' );
			}
			if ( ( $final[ $woo_id ] ?? $right ) !== $right ) {
				throw new SyncException( 'Nhiều phân loại Shopee có SKU khác nhau đang ghép với cùng một phân loại Woo. Hãy đặt SKU cho phân loại Woo đó, rồi chọn "SKU của Woo" là đúng.' );
			}
			$final[ $woo_id ] = $right;
			if ( $theirs !== $right ) {
				$out['shopee'][ $model_id ] = $right;
			}
			if ( $ours !== $right ) {
				$out['woo'][ $woo_id ] = $right;
			}
		}
		return $out;
	}

	/** Ask Shopee what it thinks of every listing. */
	public function catalog_check(): void {
		$this->guard( 'opl_shopee_catalog_check' );
		$url     = self::list_url( 'quality' );
		$shop_id = $this->shop_id();
		$blocker = $this->plugin->sync_blocker();
		try {
			if ( '' !== $blocker ) {
				throw new SyncException( $blocker );
			}
			$rows = ListingCheck::ask( $this->plugin->context()->api, array_keys( ( new ShopeeCatalog() )->items( $shop_id ) ) );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', 'Chưa lấy được kết quả chấm bài. ' . $e->getMessage(), $url );
		}
		ListingCheck::save( $shop_id, $rows );
		$this->back_to( 'success', 'Đã lấy kết quả chấm ' . count( $rows ) . ' sản phẩm từ Shopee.', $url );
	}

	public function catalog_settings(): void {
		$this->guard( 'opl_shopee_catalog_settings' );
		$post   = self::post();
		$url    = Html::url( CatalogPage::SLUG, [ 'view' => 'standard' ] );
		$values = [
			'shopee_price'         => sanitize_key( (string) ( $post['shopee_price'] ?? '' ) ),
			'shopee_price_percent' => $this->percent( $post['shopee_price_percent'] ?? '', 'chung', $url ) ?? 0.0,
			'catalog_pictures'     => sanitize_key( (string) ( $post['catalog_pictures'] ?? '' ) ),
		];
		if ( isset( $post['percents'] ) ) {
			$values['shopee_price_categories'] = [];
			foreach ( WooStandard::terms( 'product_cat' ) as $id => $term ) {
				$percent = $this->percent( $post['percents'][ $id ] ?? '', 'của danh mục ' . $term['name'], $url );
				if ( null !== $percent ) {
					$values['shopee_price_categories'][ $id ] = $percent;
				}
			}
		}
		foreach ( [ 'shopee_chain_price', 'woo_chain_price' ] as $key ) {
			if ( isset( $post[ $key ] ) && is_scalar( $post[ $key ] ) ) {
				$values[ $key ] = (int) preg_replace( '/\D+/', '', (string) $post[ $key ] );
			}
		}
		foreach ( [ 'catalog_template', 'shopee_weight', 'shopee_length', 'shopee_width', 'shopee_height' ] as $key ) {
			$values[ $key ] = absint( $post[ $key ] ?? 0 );
		}
		$settings = $this->plugin->settings();
		$was      = [ $settings->get( 'shopee_price' ), self::rates( $settings ) ];
		$settings->update( $values );
		$now = self::rates( $settings );
		if ( $was[0] !== $settings->get( 'shopee_price' ) && $was[1] === $now && array_filter( $now ) ) {
			$this->back_to( 'warning', 'Đã lưu, nhưng cần xem lại mức cộng: vừa đổi loại giá trên web mà các mức cộng vẫn như cũ. Mức cũ đặt cho loại giá kia, để nguyên thì giá đưa lên Shopee sẽ lệch. So với cột "Shopee đang hơn web" rồi sửa.', $url );
		}
		$this->back_to( 'success', 'Đã lưu tiêu chuẩn. Áp dụng cho các bản nháp soạn từ bây giờ.', $url );
	}

	/**
	 * @return array<int,float> Every rate that is added to a price now, 0 = the general one.
	 */
	private static function rates( Settings $settings ): array {
		return [ 0 => (float) $settings->get( 'shopee_price_percent' ) ] + array_map( 'floatval', (array) $settings->get( 'shopee_price_categories' ) );
	}

	/**
	 * @param mixed $typed Field.
	 * @return float|null null = left empty.
	 */
	private function percent( $typed, string $what, string $url ): ?float {
		$text = is_scalar( $typed ) ? trim( (string) $typed ) : '';
		if ( '' !== $text && ! PriceRule::is_percent( $text ) ) {
			$this->back_to( 'error', 'Chưa lưu: mức cộng ' . $what . ' phải là số từ 0 đến ' . PriceRule::MAX_PERCENT . '.', $url );
		}
		return PriceRule::clean( $text );
	}

	/** Save the owner's instructions for the AI, or go back to the plugin's own. */
	public function ai_prompt(): void {
		$this->guard( 'opl_shopee_ai_prompt' );
		$post  = self::post();
		$key   = sanitize_key( (string) ( $post['key'] ?? '' ) );
		$title = AiPrompts::info()[ $key ]['title'] ?? '';
		$url   = Html::url( AiPage::SLUG, [ 'prompt' => $key ] ) . '#opl-prompt-' . $key;
		if ( '' === $title ) {
			$this->back( 'error', 'Không có lời dặn này.', 'ai' );
		}
		if ( 'reset' === ( $post['go'] ?? '' ) ) {
			AiPrompts::reset( $key );
			$this->plugin->logger()->info( 'ai', self::user() . ' đưa lời dặn "' . $title . '" về mặc định.' );
			$this->back_to( 'success', 'Lời dặn "' . $title . '" đã về bản gốc của plugin.', $url );
		}
		try {
			AiPrompts::save( $key, (string) ( $post['text'] ?? '' ) ); // Không lọc thẻ: lời dặn có thể nhắc tới <h3>. Khi in ra luôn được escape.
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $url );
		}
		$this->plugin->logger()->info( 'ai', self::user() . ' đã sửa lời dặn "' . $title . '".' );
		$this->back_to( 'success', 'Đã lưu lời dặn "' . $title . '". Áp dụng từ lần hỏi AI tiếp theo.', $url );
	}

	/** Connection to the AI gateway. The key is never written to the log or shown again. */
	public function ai_settings(): void {
		$this->guard( 'opl_shopee_ai_settings' );
		$post   = self::post();
		$config = $this->plugin->ai();
		$added  = 0;
		try {
			if ( isset( $post['forget'] ) ) {
				$config->save_key( '' );
				$this->plugin->settings()->update( [ 'ai_enabled' => false ] );
				$this->plugin->logger()->warning( 'ai', self::user() . ' đã xóa khóa AI.' );
				$this->back( 'success', 'Đã xóa khóa AI và tắt AI.', 'ai' );
			}
			if ( isset( $post['forget_tavily'] ) ) {
				$config->save_tavily_keys( [] );
				$this->plugin->settings()->update( [ 'ai_research' => '' ] );
				$this->plugin->logger()->warning( 'ai', self::user() . ' đã xóa mọi khóa Tavily.' );
				$this->back( 'success', 'Đã xóa mọi khóa Tavily và tắt nghiên cứu nâng cao.', 'ai' );
			}
			$drop = is_scalar( $post['forget_tavily_key'] ?? null ) ? sanitize_key( (string) $post['forget_tavily_key'] ) : '';
			if ( '' !== $drop && ! AiConfig::tavily_in_config() ) {
				$tail = $config->forget_tavily_key( $drop );
				if ( '' === $tail ) {
					$this->back( 'error', 'Không có khóa Tavily này.', 'ai' );
				}
				$this->plugin->logger()->warning( 'ai', self::user() . ' đã xóa khóa Tavily ' . $tail . '.' );
				$this->back( 'success', 'Đã xóa khóa Tavily ' . $tail . '.' . ( $config->tavily_keys() ? '' : ' Không còn khóa nào: nghiên cứu nâng cao sẽ dừng tới khi nhập khóa mới.' ), 'ai' );
			}
			$typed   = self::typed_ai( $post );
			$problem = AiConfig::problem( $typed['url'], $typed['lan'] );
			if ( '' !== $problem ) {
				throw new SyncException( $problem );
			}
			if ( wp_parse_url( $config->url(), PHP_URL_HOST ) !== wp_parse_url( AiConfig::sanitize_url( $typed['url'], $typed['lan'] ), PHP_URL_HOST ) ) {
				$config->save_key( '' ); // Khóa của máy chủ cũ không được gửi sang máy chủ mới. Xóa trước khi đổi địa chỉ.
				WebTools::forget();
			}
			$tavily = is_scalar( $post['tavily_key'] ?? null ) ? trim( (string) $post['tavily_key'] ) : ''; // Không làm sạch: chỉ đi trong tiêu đề Authorization tới Tavily.
			if ( '' !== $tavily && ! AiConfig::tavily_in_config() ) {
				$added = $config->add_tavily_keys( $tavily );
				AdsResearch::forget_error( $this->plugin );
				if ( $added > 0 ) {
					$this->plugin->logger()->info( 'ai', self::user() . ' đã thêm ' . $added . ' khóa Tavily (đang có ' . count( $config->tavily_keys() ) . ' khóa).' );
				}
			}
			$this->plugin->settings()->update(
				[
					'ai_enabled'        => ! empty( $post['ai_enabled'] ),
					'ai_lan'            => $typed['lan'],
					'ai_url'            => $typed['url'],
					'ai_model'          => $typed['model'],
					'ai_image_model'    => $post['ai_image_model'] ?? '',
					'ai_context'        => $typed['context'],
					'ai_reasoning'      => $typed['reasoning'],
					'ai_search'         => AdsMarket::provider( $post['ai_search'] ?? '' ),
					'ai_research'       => TavilyResearch::level( $post['ai_research'] ?? '' ),
					'ai_research_times' => AdsResearch::times( $post['ai_research_times'] ?? 1 ),
					'ai_tavily_rotate'  => TavilyKeys::mode( $post['ai_tavily_rotate'] ?? '' ),
				]
			);
			if ( '' !== $typed['key'] ) {
				$config->save_key( $typed['key'] );
			}
			$this->plugin->logger()->info( 'ai', self::user() . ' đã lưu cấu hình AI (' . $config->url() . ').' );
			if ( isset( $post['test'] ) ) {
				$result = [];
				foreach ( AiCheck::run( $config, array_merge( $typed, [ 'key' => '' ] ) ) as $row ) {
					$result[] = $row['label'] . ': ' . $row['text'];
				}
				foreach ( $this->web_check() as $row ) {
					$result[] = $row;
				}
				$this->back( 'success', 'Đã lưu. ' . implode( ' ', $result ), 'ai' );
			}
		} catch ( SyncException $e ) {
			$this->back( 'error', $e->getMessage(), 'ai' );
		}
		$this->back( 'success', 'Đã lưu cấu hình AI.' . ( $added > 0 ? ' Đã thêm ' . $added . ' khóa Tavily, đang có ' . count( $config->tavily_keys() ) . ' khóa.' : '' ), 'ai' );
	}

	/**
	 * What "Lưu và kiểm tra" says about the web: the tools 9Router has, one real search with the tool chosen (one credit
	 * at most), and the Tavily key with its credits. Research itself is not tried: it costs several credits.
	 *
	 * @return string[]
	 */
	private function web_check(): array {
		$config = $this->plugin->ai();
		$out    = [];
		try {
			$client = $config->client();
		} catch ( SyncException $e ) {
			return [ 'Công cụ web: ' . $e->getMessage() ];
		}
		$tools    = WebTools::detect( $client, $config->url(), time() );
		$provider = AdsMarket::provider( $this->plugin->settings()->get( 'ai_search' ) );
		if ( '' !== $tools['error'] ) {
			$out[] = 'Công cụ web: không dò được (' . $tools['error'] . ').';
		} else {
			$out[] = 'Công cụ tìm kiếm của 9Router: ' . ( $tools['search'] ? implode( ', ', $tools['search'] ) : 'chưa có, thêm ở 9Router → Media Providers → Web Fetch & Search' ) . '.';
		}
		if ( '' !== $provider ) {
			try {
				$found = AdsMarket::read( $client->search( AdsMarket::request( $provider, 'xu hướng trang sức bạc', '', 1 ), 30 ) );
				$out[] = 'Thử tìm qua ' . $provider . ': được' . ( $found['sources'] ? ' ("' . $found['sources'][0]['title'] . '").' : ', nhưng không có kết quả.' );
			} catch ( SyncException $e ) {
				$out[] = 'Thử tìm qua ' . $provider . ': lỗi, ' . $e->getMessage();
			}
		}
		$keys = $config->tavily_ids();
		if ( '' !== $config->research() && ! $keys ) {
			$out[] = 'Tavily: chưa có khóa, nhập ở ô Khóa Tavily.';
		}
		if ( $keys ) {
			foreach ( $keys as $id => $tail ) {
				$name = 'Tavily' . ( count( $keys ) > 1 ? ' khóa ' . $tail : '' ) . ': ';
				try {
					$usage = $config->tavily( $id )->usage();
					TavilyKeys::note( $id, $usage, time() );
					$out[] = $name . 'dùng được' . ( $usage['limit'] > 0 ? ', đã dùng ' . Money::number( $usage['used'] ) . '/' . Money::number( $usage['limit'] ) . ' credit' : '' ) . '.';
				} catch ( SyncException $e ) {
					TavilyKeys::fail( $id, $e->getMessage(), time() );
					$out[] = $name . $e->getMessage();
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $post Settings form.
	 * @return array{url:string,lan:bool,key:string,model:string,context:int,reasoning:string}
	 */
	private static function typed_ai( array $post ): array {
		$text = static function ( string $key ) use ( $post ): string {
			return is_scalar( $post[ $key ] ?? null ) ? trim( (string) $post[ $key ] ) : '';
		};
		return [
			'url'       => $text( 'ai_url' ),
			'lan'       => ! empty( $post['ai_lan'] ),
			'key'       => $text( 'ai_key' ), // Không làm sạch: khóa chỉ được gửi trong tiêu đề Authorization.
			'model'     => $text( 'ai_model' ),
			'context'   => absint( $text( 'ai_context' ) ),
			'reasoning' => sanitize_key( $text( 'ai_reasoning' ) ),
		];
	}

	/** "Test model" next to the model field: tries the values on the page without saving them. */
	public function ai_test(): void {
		$this->guard( 'opl_shopee_ai_settings' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 2 * AiCheck::TIMEOUT + 60 );
		}
		try {
			$rows = AiCheck::run( $this->plugin->ai(), self::typed_ai( self::post() ) );
			$ok   = true;
		} catch ( SyncException $e ) {
			$rows = [ AiCheck::row( 'Chưa được', $e->getMessage(), AiCheck::BAD ) ];
			$ok   = false;
		}
		wp_send_json(
			[
				'ok'     => $ok,
				'rows'   => $rows,
				'models' => array_map( 'strval', array_keys( AiConfig::models() ) ),
			]
		);
	}
}
