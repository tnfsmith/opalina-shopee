<?php
/**
 * Buttons of the "Trang trí" tab. Nothing is written while the owner waits: changes are queued one product at a time,
 * and only after a press of a button on what was shown.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\CatalogDecor;
use Opalina\ShopeeSync\Admin\Pages\DecorCovers;
use Opalina\ShopeeSync\Admin\Pages\DecorOptions;
use Opalina\ShopeeSync\Admin\Pages\DecorRenew;
use Opalina\ShopeeSync\Ai\PhotoReader;
use Opalina\ShopeeSync\Canva\CanvaConfig;
use Opalina\ShopeeSync\Canva\CanvaCutter;
use Opalina\ShopeeSync\Canva\CanvaReturn;
use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\CoverPack;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\DecorStore;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\OptionPhotos;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\PhotoStandard;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\ReadyWords;
use Opalina\ShopeeSync\Catalog\Decor\Redrawn;
use Opalina\ShopeeSync\Catalog\Decor\SetJob;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\OptionRows;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\Download;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\PhotoException;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\ProductSync;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class DecorActions extends FormHandler {

	/** Một lần gọi đợi Canva lâu nhất chừng này giây, rồi trang gọi tiếp. */
	const CANVA_WAIT = 20;

	public function register(): void {
		foreach ( [ 'apply', 'renew', 'goals', 'item', 'lines', 'frame', 'banner', 'picture', 'sets', 'cuts', 'canva', 'canva_back', 'options' ] as $action ) {
			add_action( 'admin_post_opl_shopee_decor_' . $action, [ $this, $action ] );
		}
		foreach ( [ 'cut', 'ready', 'option', 'read', 'canva_cut' ] as $action ) {
			add_action( 'wp_ajax_opl_shopee_decor_' . $action, [ $this, $action ] );
		}
	}

	/**
	 * @return array<string,mixed> Unslashed request.
	 */
	private function request( string $action ): array {
		$this->guard( 'opl_shopee_decor_' . $action );
		return (array) wp_unslash( 'picture' === $action ? $_GET : $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- guard() kiểm tra nonce trước.
	}

	/**
	 * @param array<string,mixed> $from Request.
	 */
	private static function text( array $from, string $key ): string {
		return is_scalar( $from[ $key ] ?? null ) ? sanitize_text_field( (string) $from[ $key ] ) : '';
	}

	/** The tool behind the tab, for the connected shop. */
	private function decor(): DecorRows {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			$this->back_to( 'error', 'Chưa kết nối shop.', CatalogDecor::url() );
		}
		return new DecorRows( (int) $shop['shop_id'], $this->plugin->settings() );
	}

	/** Change many products, or bring them back to the pictures from before the first change. */
	public function apply(): void {
		$post   = $this->request( 'apply' );
		$go     = self::text( $post, 'go' );
		$decor  = $this->decor();
		$choice = CatalogDecor::choice( $post, $decor->frames );
		$ready  = '1' === self::text( $post, 'ready' );
		$back   = CatalogDecor::url(
			$ready ? [ 'part' => 'ready' ] : CatalogDecor::args( $choice ) + array_filter(
				[
					'show' => self::text( $post, 'show' ),
					's'    => self::text( $post, 's' ),
				]
			)
		);
		$ticked = array_map( 'absint', (array) ( $post['rows'] ?? [] ) );
		$rows   = $decor->rows( $choice['to'] );
		$rows   = $ready ? array_filter( $rows, [ ReadySet::class, 'whole' ] ) : $rows; // Trang Bộ ảnh đã duyệt không bao giờ đổi sang ảnh plugin ghép.
		if ( 'all' === $go ) {
			foreach ( $rows as &$row ) {
				$row['kind']   = $decor->outlook( $row, $choice )[2];
				$row['unseen'] = PhotoJob::holds( $decor->frames, $this->plugin->ai(), $row, $choice['style'] );
			}
			unset( $row );
			$rows = CatalogDecor::changeable( CatalogDecor::filter( $rows, self::text( $post, 'show' ), self::text( $post, 's' ) ) );
		} else {
			$rows = array_intersect_key( $rows, array_flip( $ticked ) );
			if ( ! $rows ) {
				$this->back_to( 'error', 'Chưa đánh dấu sản phẩm nào.', $back );
			}
		}
		$this->able( $back, 'before' !== $go );
		$done = 0;
		$skip = [];
		$told = 0;
		$web  = DecorRows::alone( $rows );
		foreach ( $rows as $id => $row ) {
			$here = CatalogDecor::fit( $choice, $row );
			if ( 'both' === $here['to'] && 1 === count( $row['products'] ) && ! isset( $web[ $id ] ) ) {
				$here['to'] = 'shopee'; // Hai bài Shopee cùng một sản phẩm website: website chỉ ghi một lần, theo bài kia.
			}
			try {
				$why = 'before' === $go ? $this->before( (int) $id, $row ) : $this->change( $decor, (int) $id, $row, $here, false );
			} catch ( SyncException $e ) {
				$why = $e->getMessage();
			}
			if ( '' === $why ) {
				++$done;
				$told += 'before' === $go && ( ReadyWords::told( $row['shopee']['text'] ?? '' ) || ReadyWords::told( $row['products'][0]['description'] ) ) ? 1 : 0;
			} else {
				$skip[ $why ] = ( $skip[ $why ] ?? 0 ) + 1;
			}
		}
		$said = $told ? ' ' . $told . ' sản phẩm có câu "ảnh minh họa, dựng theo mẫu thật" trong bài: nút này chỉ trả ảnh. Muốn trả cả câu cũ thì bấm Khôi phục ở Shopee Sync → Ghép 2 sàn → tab Bản nháp.' : '';
		foreach ( $skip as $why => $times ) {
			$said .= ' Bỏ qua ' . $times . ': ' . rtrim( $why, '.' ) . '.';
		}
		if ( ! $done ) {
			$this->back_to( 'error', '' !== $said ? trim( $said ) : 'Không có sản phẩm nào cần đổi.', $back );
		}
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		$what = 'before' === $go ? 'đưa ảnh về như trước khi trang trí' : 'đổi ảnh sang ' . $decor->frames->name( $choice['style'] ) . ' (' . CatalogDecor::TO[ $choice['to'] ] . ')';
		$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' duyệt ' . $what . ' cho ' . $done . ' sản phẩm.' );
		$this->back_to( 'success', 'Đang ' . $what . ' cho ' . $done . ' sản phẩm ở nền.' . $said, $back );
	}

	/** Bring pictures made with an older drawing up to date: the style of each product and how it is used stay as they are. */
	public function renew(): void {
		$post  = $this->request( 'renew' );
		$decor = $this->decor();
		$to    = DecorRenew::to( $post['to'] ?? '' );
		$one   = absint( $post['one'] ?? 0 );
		$all   = ! $one && 'all' === self::text( $post, 'go' );
		$show  = self::text( $post, 'show' );
		$back  = CatalogDecor::url( [ 'part' => 'renew' ] + array_filter( [ 'show' => $show, 's' => self::text( $post, 's' ) ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- một dòng dễ đọc hơn.
		$every = $decor->every();
		$rows  = $all ? CatalogDecor::filter( $every, '', self::text( $post, 's' ) ) : array_intersect_key( $every, array_flip( $one ? [ $one ] : array_map( 'absint', (array) ( $post['rows'] ?? [] ) ) ) );
		if ( ! $rows ) {
			$this->back_to( 'error', 'Chưa đánh dấu sản phẩm nào.', $back );
		}
		$this->able( $back, true );
		$done = 0;
		$skip = [];
		foreach ( Redrawn::board( $decor, $every ) as $id => $about ) {
			if ( ! isset( $rows[ $id ] ) || ( $all && isset( DecorRenew::FILTERS[ $show ] ) && 'look' !== $show && ! isset( $about[ $show ] ) ) ) {
				continue;
			}
			$why = $this->bring( $decor->frames, (int) $id, $rows[ $id ], DecorRenew::ready( $about, $to ), $all );
			if ( '' === $why ) {
				++$done;
			} else {
				$skip[ $why ] = ( $skip[ $why ] ?? 0 ) + 1;
			}
		}
		$said = '';
		foreach ( $skip as $why => $times ) {
			$said .= ' Bỏ qua ' . $times . ': ' . $why . '.';
		}
		if ( ! $done ) {
			$this->back_to( 'error', '' !== $said ? trim( $said ) : 'Không còn ảnh nào phải cập nhật.', $back );
		}
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' duyệt cập nhật ảnh theo bản vẽ mới của mẫu cho ' . $done . ' sản phẩm (' . DecorRenew::TO[ $to ] . ').' );
		$this->back_to( 'success', 'Đang cập nhật ảnh cho ' . $done . ' sản phẩm ở nền.' . $said, $back );
	}

	/**
	 * @param array<string,mixed>               $row   DecorRows row.
	 * @param array<string,array<string,mixed>> $sides DecorRenew::ready().
	 * @param bool                              $all   Together with all others, without a look at this one.
	 * @return string Why it was left out, '' = queued.
	 */
	private function bring( Frames $frames, int $id, array $row, array $sides, bool $all ): string {
		if ( ! $sides ) {
			return 'phải xem riêng, hoặc bên đã chọn không có ảnh cũ';
		}
		$want = [];
		foreach ( $sides as $one ) {
			if ( $all && PhotoJob::holds( $frames, $this->plugin->ai(), $row, $one['style'] ) ) {
				return 'chờ AI xem ảnh';
			}
			$want += $one['want'];
		}
		$choice = current( $sides )['choice'];
		return $this->queue( $id, $row, $want, [ 'decor' => CatalogDecor::args( ( count( $sides ) > 1 ? [ 'to' => 'both' ] : [] ) + $choice ) ] );
	}

	/** The style each side should have from now on. Nothing is written: the page then shows what does not have it. */
	public function goals(): void {
		$post   = $this->request( 'goals' );
		$back   = CatalogDecor::url( [ 'part' => 'watch' ] );
		$decor  = $this->decor();
		$styles = $decor->frames->styles();
		$goals  = [];
		foreach ( array_keys( StyleWatch::SIDES ) as $side ) {
			$style          = is_array( $post['goals'] ?? null ) ? self::text( $post['goals'], $side ) : '';
			$goals[ $side ] = isset( $styles[ $style ] ) ? $style : '';
		}
		$decor->config->save_goals( $goals );
		$strict = '1' === self::text( $post, 'strict' );
		if ( $strict !== $decor->config->strict() ) {
			$decor->config->save_strict( $strict );
			$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ( $strict ? ' bật' : ' tắt' ) . ' "Chỉ nhận ảnh theo chuẩn".' );
		}
		if ( ! array_filter( $goals ) ) {
			$this->back_to( 'success', 'Đã dừng theo dõi mẫu.', $back );
		}
		StyleWatch::run( $decor, $this->plugin->logger() );
		$this->back_to( 'success', 'Đã lưu mẫu đang theo. Chưa ghi gì lên hai sàn.', $back );
	}

	/** Stop here when nothing can be written now. */
	private function able( string $back, bool $draws ): void {
		$problem = $this->plugin->sync_blocker();
		$problem = '' === $problem && $draws ? Composer::problem() : $problem;
		if ( '' !== $problem ) {
			$this->back_to( 'error', $problem, $back );
		}
	}

	/**
	 * Queue one product.
	 *
	 * @param array<string,mixed>                                             $row    DecorRows row.
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice Style and how it is used.
	 * @param bool                                                            $alone  The owner looked at this very product.
	 * @return string Why it was left out, '' = queued.
	 */
	private function change( DecorRows $decor, int $item_id, array $row, array $choice, bool $alone ): string {
		$nine = $decor->frames->nine( $choice['style'] );
		$why  = DecorRows::why_not( $row, $choice['to'], $nine );
		if ( '' !== $why && ( ! $alone || '' !== DecorRows::below( $row, $choice['to'], $nine ) || ! $row['photos'] || ( 'woo' !== $choice['to'] && DecorRows::tall( $row ) && ! $nine ) ) ) {
			return $why;
		}
		[ , $want ] = $decor->outlook( $row, $choice );
		if ( ! $want ) {
			return DecorRows::shopee_only( $row, $choice['to'] ) ? CatalogDecor::ONLY_SHOPEE : 'đã đúng mẫu này';
		}
		return $this->queue( $item_id, $row, $want, [ 'decor' => CatalogDecor::args( $choice ) ] );
	}

	/**
	 * @param array<string,mixed> $row DecorRows row.
	 * @return string Why it was left out, '' = queued.
	 */
	private function before( int $item_id, array $row ): string {
		$draft = ( new DraftRepository() )->find( (int) $this->plugin->connected_shop()['shop_id'], DraftRepository::DECOR, $item_id );
		$want  = [];
		foreach ( array_intersect_key( (array) ( $draft['data']['before'] ?? [] ), ContentSync::PARTS ) as $part => $list ) {
			$now = 'woo_images' === $part ? $row['products'][0]['images'] : array_column( $row['shopee']['images'], 'image' );
			if ( array_column( $list, 'woo_images' === $part ? 'id' : 'image' ) !== $now ) {
				$want[ $part ] = $list;
			}
		}
		$more = [
			'back'  => true,
			'ratio' => (string) ( $draft['data']['before']['ratio'] ?? $row['shopee']['ratio'] ),
		];
		return $want ? $this->queue( $item_id, $row, $want, $more ) : 'chưa từng trang trí hoặc đang như trước khi trang trí';
	}

	/**
	 * @param array<string,mixed> $row  DecorRows row.
	 * @param array<string,mixed> $want Part => pictures.
	 * @param array<string,mixed> $more Kept with the draft.
	 */
	private function queue( int $item_id, array $row, array $want, array $more ): string {
		$main = $row['products'][0];
		$data = $more + [
			'products' => array_column( $row['products'], 'id' ),
			'ratio'    => Picture::SQUARE, // Ảnh có khung luôn là ảnh vuông.
			'now'      => ContentSync::prints( $row['shopee'], $main ),
			'want'     => $want,
			'by'       => get_current_user_id(),
		];
		$shop = (int) $this->plugin->connected_shop()['shop_id'];
		return ( new DraftRepository() )->queue( $shop, DraftRepository::DECOR, $item_id, $main['name'], $data, get_current_user_id(), $main['id'] ) ? '' : 'đang được đổi ở nền';
	}

	/** Save what was chosen for one product, maybe change it at once. */
	public function item(): void {
		$post   = $this->request( 'item' );
		$item   = absint( $post['item'] ?? 0 );
		$decor  = $this->decor();
		$choice = CatalogDecor::choice( $post, $decor->frames );
		$back   = CatalogDecor::item_url( $item, CatalogDecor::args( $choice ) );
		$row    = $decor->one( $item );
		if ( ! $row || ! $row['photos'] ) {
			$this->back_to( 'error', 'Sản phẩm này không còn, hoặc chưa có ảnh dùng được.', CatalogDecor::url() );
		}
		$choice = CatalogDecor::fit( $choice, $row );
		$on     = array_map( 'absint', (array) ( $post['on'] ?? [] ) );
		$place  = (array) ( $post['pos'] ?? [] );
		usort(
			$on,
			static function ( int $a, int $b ) use ( $place ): int {
				return (int) ( $place[ $a ] ?? 99 ) <=> (int) ( $place[ $b ] ?? 99 );
			}
		);
		if ( ! array_intersect( $on, $row['photos'] ) ) {
			$this->back_to( 'error', 'Chọn ít nhất một ảnh.', $back );
		}
		$this->refill();
		foreach ( array_filter( (array) ( $post['role'] ?? [] ), 'is_string' ) as $photo => $role ) {
			if ( in_array( (int) $photo, $row['photos'], true ) ) {
				PhotoRole::set( (int) $photo, sanitize_key( $role ) );
			}
		}
		DecorConfig::save_product( $row['products'][0]['id'], $on, $post['focus'] ?? [], self::text( $post, 'line' ), self::text( $post, 'name' ), $row['photos'], $post['close'] ?? null, count( $row['products'] ) < 2 );
		if ( 'apply' !== self::text( $post, 'go' ) ) {
			$this->back_to( 'success', 'Đã lưu. Chưa ghi gì lên hai sàn.', $back );
		}
		$this->able( $back, true );
		$why = $this->change( $decor, $item, (array) $decor->one( $item ), $choice, true );
		if ( '' !== $why ) {
			$this->back_to( 'error', 'Đã lưu nhưng chưa đổi ảnh: ' . $why . '.', $back );
		}
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' duyệt đổi ảnh sang ' . $decor->frames->name( $choice['style'] ) . ' cho ' . ( empty( $row['web'] ) ? 'Shopee ' . $item . ' ⇄ ' : '' ) . 'Woo #' . $row['products'][0]['id'] . '.' );
		$this->back_to( 'success', 'Đã lưu, đang đổi ảnh ở nền. Thường mất khoảng nửa phút.', $back );
	}

	/** The promises written on the pictures. */
	public function lines(): void {
		$post = $this->request( 'lines' );
		( new DecorConfig() )->save_lines( $post['lines'] ?? [] );
		$this->refill();
		$this->back_to( 'success', 'Đã lưu lời cam kết. Ảnh đang đăng chỉ đổi khi bấm đổi ảnh lại.', CatalogDecor::url( [ 'part' => 'library' ] ) );
	}

	/** Add or remove a frame of the owner. */
	public function frame(): void {
		$post   = $this->request( 'frame' );
		$back   = CatalogDecor::url( [ 'part' => 'library' ] );
		$config = new DecorConfig();
		if ( 'delete' === self::text( $post, 'go' ) ) {
			$there = $config->remove_own( sanitize_key( self::text( $post, 'frame' ) ) );
			$this->back_to( $there ? 'success' : 'error', $there ? 'Đã bỏ khung khỏi kho. Tệp vẫn còn trong Thư viện.' : 'Không có khung này.', $back );
		}
		$file = isset( $_FILES['file']['tmp_name'], $_FILES['file']['error'] ) && UPLOAD_ERR_OK === (int) $_FILES['file']['error'] ? (string) $_FILES['file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification.Missing -- request() kiểm tra nonce, media_handle_upload() kiểm tra tệp.
		if ( '' === $file || ! is_readable( $file ) || '' === self::text( $post, 'name' ) ) {
			$this->back_to( 'error', 'Cần tên khung và một tệp PNG.', $back );
		}
		try {
			wp_raise_memory_limit( 'image' );
			$slot = Composer::window( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $back );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_handle_upload( 'file', 0, [ 'post_title' => 'Khung trang trí: ' . self::text( $post, 'name' ) ], [ 'test_form' => false ] );
		if ( is_wp_error( $id ) ) {
			$this->back_to( 'error', 'Không lưu được tệp: ' . $id->get_error_message(), $back );
		}
		$config->add_own( self::text( $post, 'name' ), self::text( $post, 'when' ), $id, $slot );
		$this->back_to( 'success', 'Đã thêm khung vào kho.', $back );
	}

	/** Words of the banners, and the banners as files to upload by hand. */
	public function banner(): void {
		$post   = $this->request( 'banner' );
		$decor  = $this->decor();
		$style  = sanitize_key( self::text( $post, 'style' ) );
		$go     = self::text( $post, 'go' );
		$photo  = absint( $post['photo'] ?? 0 );
		$words  = array_map( 'sanitize_text_field', array_map( 'strval', array_filter( (array) ( $post['words'] ?? [] ), 'is_scalar' ) ) );
		$styles = $decor->frames->styles();
		$cover  = sanitize_key( self::text( $post, 'cover' ) );
		if ( '' !== $cover ) {
			$this->ready_cover( $decor->config, $cover, $go, (array) ( $post['words'] ?? [] ) );
		}
		$back = CatalogDecor::url(
			[
				'part'  => 'cover',
				'style' => $style,
				'item'  => absint( $post['item'] ?? 0 ),
				'photo' => $photo,
			]
		);
		if ( ! isset( $styles[ $style ]['kinds'][ Frames::SHOP ] ) || ! wp_attachment_is_image( $photo ) ) {
			$this->back_to( 'error', 'Chọn mẫu và ảnh trước.', $back );
		}
		if ( ! in_array( $go, [ Frames::SHOP, Frames::WIDE ], true ) ) {
			$decor->config->save_banner( $style, $words );
			$this->back_to( 'success', 'Đã lưu lời của mẫu ' . $styles[ $style ]['name'] . '.', $back );
		}
		try {
			$spec  = $decor->spec( $style, $go, [ $photo ], [ $photo => DecorPlan::focus( $post['focus'] ?? [] ) ], DecorPlan::NO_LINE, '', array_values( $words ) );
			$bytes = DecorStore::compose( $spec );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', 'Chưa làm được ảnh: ' . $e->getMessage(), $back );
		}
		$sets = new SetStore();
		if ( $sets->ready() ) {
			try {
				$sets->put( $spec, $bytes, 0, '' );
			} catch ( SyncException $e ) {
				$this->plugin->logger()->warning( 'catalog', 'Đã tải ảnh bìa nhưng chưa cất được vào kho R2: ' . $e->getMessage() );
			}
		}
		Download::send( $bytes, 'opalina-' . $style . '-' . ( Frames::SHOP === $go ? 'bia-shop' : 'banner' ) . '.jpg', 'image/jpeg', 'attachment' );
	}

	/**
	 * A finished cover with the words of the owner, or every picture of the set in one file.
	 *
	 * @param string             $go  save, zip, or a place and which picture of the set: wide.2.
	 * @param array<mixed,mixed> $raw Form: picture of the set => words in the order of DecorPlan::BANNER.
	 * @return never
	 */
	private function ready_cover( DecorConfig $config, string $id, string $go, array $raw ): void {
		$cover = Frames::covers()[ $id ] ?? null;
		if ( ! $cover ) {
			$this->back_to( 'error', 'Chọn bộ ảnh bìa trước.', CatalogDecor::url( [ 'part' => 'cover' ] ) );
		}
		$shots = Frames::shots( $cover );
		$words = [];
		foreach ( array_intersect_key( $raw, $shots ) as $i => $lines ) {
			$words[ $i ] = array_values( array_map( 'sanitize_text_field', array_map( 'strval', array_filter( (array) $lines, 'is_scalar' ) ) ) );
		}
		[ $where, $n ] = explode( '.', $go . '.1' );
		$place         = DecorCovers::PLACES[ $where ] ?? null;
		$n             = isset( $shots[ (int) $n ] ) ? (int) $n : 1;
		if ( ! $place && 'zip' !== $go ) {
			foreach ( $words as $i => $lines ) {
				$config->save_banner( Frames::cover_key( $id, (int) $i ), $lines );
			}
			$this->back_to( 'success', 'Đã lưu lời của bộ ' . $cover['name'] . '.', DecorCovers::url( $id ) );
		}
		foreach ( $shots as $i => $shot ) {
			$words[ $i ] = isset( $words[ $i ] ) ? DecorConfig::labels( $words[ $i ], $shot['banner'] ) : $config->banner( Frames::cover_key( $id, $i ), $shot );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 180 ); // Cả bộ là mười tám tệp.
		}
		wp_raise_memory_limit( 'image' );
		try {
			$bytes = $place
				? DecorStore::cover( $shots[ $n ]['kinds'][ $place['kind'] ], $words[ $n ], $place['w'], $place['most'] )
				: CoverPack::build( $cover, $words, DecorCovers::PLACES );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', 'Chưa làm được ảnh: ' . $e->getMessage(), DecorCovers::url( $id ) );
		}
		if ( $place ) {
			Download::send( $bytes, CoverPack::file_name( $cover['name'], $n, $place ), 'image/jpeg', 'attachment' );
		}
		Download::send( $bytes, CoverPack::zip_name( $cover['name'] ), 'application/zip', 'attachment' );
	}

	/** One picture of a plan as it will really be sent. */
	public function picture(): void {
		$get    = $this->request( 'picture' );
		$decor  = $this->decor();
		$choice = CatalogDecor::choice( $get, $decor->frames );
		$row    = $decor->one( absint( $get['item'] ?? 0 ) );
		$plan   = $row && $row['photos'] ? $decor->plan( $row, $choice['style'], $choice['wish'] ) : [];
		$spec   = $plan[ 'woo' === ( $get['side'] ?? '' ) ? 'woo' : 'shopee' ][ absint( $get['at'] ?? 0 ) ]['deco'] ?? null;
		try {
			$bytes = $spec ? DecorStore::picture( $spec ) : '';
		} catch ( SyncException $e ) {
			wp_die( esc_html( 'Chưa làm được ảnh: ' . $e->getMessage() ), 'Opalina Shopee Sync', [ 'response' => 500 ] );
		}
		if ( '' === $bytes ) {
			wp_die( 'Không còn ảnh này trong bản xem trước. Tải lại trang rồi thử lại.', 'Opalina Shopee Sync', [ 'response' => 404 ] );
		}
		Download::send( $bytes, 'opalina-' . $choice['style'] . '.jpg', 'image/jpeg', 'inline' );
	}

	/** What was just changed makes other pictures: the bucket gets them a little later. */
	private function refill(): void {
		if ( SetJob::restart() ) {
			$this->plugin->scheduler()->enqueue( Scheduler::H_SETS, 5 * MINUTE_IN_SECONDS );
		}
	}

	/** Which styles wait ready-made in the bucket. */
	public function sets(): void {
		$post   = $this->request( 'sets' );
		$back   = CatalogDecor::url( [ 'part' => 'sets' ] );
		$styles = array_filter( (array) ( $post['styles'] ?? [] ), 'is_string' );
		if ( 'stop' === self::text( $post, 'go' ) ) {
			SetJob::restart( [] );
			$this->back_to( 'success', 'Đã dừng cất ảnh. Ảnh đã có trong kho vẫn dùng được.', $back );
		}
		$styles = array_values( array_intersect( array_keys( $this->decor()->frames->styles() ), $styles ) );
		if ( ! ( new SetStore() )->ready() || ! $styles ) {
			$this->back_to( 'error', $styles ? 'Chưa nối với Cloudflare R2.' : 'Chọn ít nhất một mẫu.', $back );
		}
		$this->able( $back, true );
		SetJob::restart( $styles );
		$this->plugin->scheduler()->run_soon( Scheduler::H_SETS );
		$this->back_to( 'success', 'Đang ghép và cất ảnh ở nền, mỗi lượt vài ảnh. Có thể đóng trang.', $back );
	}

	/**
	 * The file the page script sent.
	 *
	 * @return array{0:string,1:string} Its name and what is in it.
	 * @throws SyncException When it did not arrive.
	 */
	private static function sent(): array {
		$file  = is_array( $_FILES['file'] ?? null ) ? $_FILES['file'] : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- ajax_guard() kiểm tra nonce trước; nơi cất kiểm tra tên và nội dung tệp.
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		$path  = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
		if ( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) || (int) @filesize( $path ) > CutStore::MAX_UPLOAD ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- không có tệp thì coi như 0.
			throw new SyncException( 'Tệp nặng hơn mức máy chủ nhận (' . Money::bytes( (int) min( CutStore::MAX_UPLOAD, wp_max_upload_size() ) ) . ').' );
		}
		if ( UPLOAD_ERR_OK !== $error || '' === $path || ! is_readable( $path ) ) {
			throw new SyncException( 'Máy chủ không nhận được tệp. Thử lại.' );
		}
		return [ is_string( $file['name'] ?? null ) ? $file['name'] : '', (string) file_get_contents( $path ) ]; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	}

	/** One picture of a set the owner approved, from the page script. */
	public function ready(): void {
		$this->ajax_guard( 'opl_shopee_decor_ready' );
		$known = false;
		try {
			[ $name, $bytes ] = self::sent();
			[ $id, $slot ]    = ReadySet::parse( $name );
			$shop             = (int) ( $this->plugin->connected_shop()['shop_id'] ?? 0 );
			$title            = ReadySet::title( $shop, $id );
			ReadySet::check( $bytes );
			if ( ( new DecorConfig() )->strict() ) {
				PhotoStandard::check( $bytes, $slot );
			}
			$known = true;
			ReadySet::put( $id, $slot, $bytes, $title );
		} catch ( SyncException $e ) {
			$this->refuse( $e, $known ); // Tệp sai thì bỏ qua tệp đó; kho hỏng thì tệp sau cũng hỏng.
		}
		$this->plugin->logger()->info( 'catalog', 'Người dùng #' . get_current_user_id() . ' cất ảnh đã duyệt #' . $id . ' tấm ' . ReadySet::number( $slot ) . ' vào kho R2.' );
		wp_send_json( [ 'ok' => true ] );
	}

	/** One picture of a variation, or the list that says which variation gets which, from the page script. */
	public function option(): void {
		$this->ajax_guard( 'opl_shopee_decor_option' );
		$known = false;
		try {
			[ $name, $bytes ] = self::sent();
			if ( preg_match( '/\.json$/i', $name ) ) {
				[ $items, $products ] = OptionPhotos::assign( $bytes );
				$said                 = 'thay bảng gán ảnh phân loại: ' . $items . ' bài Shopee, ' . $products . ' sản phẩm website';
			} else {
				OptionPhotos::parse( $name );
				ReadySet::check( $bytes );
				$known = true;
				$said  = 'cất ảnh phân loại ' . OptionPhotos::put( $name, $bytes ) . ' vào kho R2';
			}
		} catch ( SyncException $e ) {
			$this->refuse( $e, $known );
		}
		$this->plugin->logger()->info( 'catalog', 'Người dùng #' . get_current_user_id() . ' ' . $said . '.' );
		wp_send_json( [ 'ok' => true ] );
	}

	/** Change the pictures of variations, bring the old ones back, or read what Shopee shows now. */
	public function options(): void {
		$post = $this->request( 'options' );
		$go   = self::text( $post, 'go' );
		$back = CatalogDecor::url( [ 'part' => 'options' ] );
		$shop = (int) ( $this->plugin->connected_shop()['shop_id'] ?? 0 );
		$this->able( $back, false );
		if ( 'read' === $go ) {
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( 180 ); // Mỗi bài một lần hỏi Shopee.
			}
			try {
				$n = ( new ProductSync( $this->plugin->context() ) )->process( array_keys( OptionPhotos::assigned()['shopee'] ) );
			} catch ( SyncException $e ) {
				$this->back_to( 'error', 'Chưa đọc lại được: ' . $e->getMessage(), $back );
			}
			delete_transient( DecorOptions::PROMOS );
			$this->back_to( 'success', 'Đã đọc lại ảnh phân loại của ' . $n . ' bài Shopee.', $back );
		}
		$list = new OptionRows( $shop );
		$rows = $list->all();
		$undo = 0 === strpos( $go, 'back' );
		if ( 'back:' === substr( $go, 0, 5 ) ) {
			$rows = array_intersect_key( $rows, [ substr( $go, 5 ) => 1 ] );
		} elseif ( 'all' !== $go ) {
			$rows = array_intersect_key( $rows, array_flip( array_filter( (array) ( $post['rows'] ?? [] ), 'is_string' ) ) );
		}
		$n = 0;
		foreach ( $rows as $row ) {
			$n += $list->queue( $row, $undo, get_current_user_id() ) ? 1 : 0;
		}
		if ( ! $n ) {
			$this->back_to( 'error', $rows ? 'Các dòng này không có gì để ' . ( $undo ? 'khôi phục' : 'đổi' ) . '.' : 'Chưa đánh dấu dòng nào.', $back );
		}
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		$what = $undo ? 'khôi phục ảnh phân loại cũ của ' : 'đổi ảnh phân loại của ';
		$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' ' . $what . $n . ' bài Shopee và sản phẩm website.' );
		$this->back_to( 'success', 'Đang ' . $what . $n . ' dòng ở nền. Có thể đóng trang.', $back );
	}

	/** One cut-out from the page script. */
	public function cut(): void {
		$this->ajax_guard( 'opl_shopee_decor_cut' );
		$photo = absint( $_POST['photo'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_guard() kiểm tra nonce.
		try {
			[ $name, $bytes ] = self::sent();
			$photos           = $photo ? [ $photo ] : CutStore::photos( $name );
			( new CutStore() )->put( $photos, $bytes );
		} catch ( SyncException $e ) {
			wp_send_json(
				[
					'ok'      => false,
					'message' => $e->getMessage(),
				]
			);
		}
		$this->refill();
		$this->plugin->logger()->info( 'catalog', 'Đã cất ảnh tách nền của ảnh #' . implode( ', #', $photos ) . ' vào kho R2.' );
		wp_send_json( [ 'ok' => true ] );
	}

	/**
	 * Answer the page script.
	 *
	 * @param bool $stop The next one would fail for the same reason.
	 * @return never
	 */
	private function refuse( SyncException $e, bool $stop ): void {
		wp_send_json(
			[
				'ok'      => false,
				'stop'    => $stop,
				'message' => $e->getMessage(),
			]
		);
	}

	/** The AI looks at some photos of one product. */
	public function read(): void {
		$this->ajax_guard( 'opl_shopee_decor_read' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- ajax_guard() kiểm tra nonce.
		$product = absint( $_POST['product'] ?? 0 );
		$photos  = array_values( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['photos'] ?? '' ) ) ) ), 'wp_attachment_is_image' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$tested = false;
		try {
			if ( ! PhotoReader::ready( $this->plugin->ai() ) ) {
				throw new SyncException( 'Chưa bật AI. Vào Shopee Sync → Cấu hình AI.' );
			}
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( 2 * PhotoReader::SECONDS + 30 );
			}
			$reader = PhotoReader::of( $this->plugin->ai() );
			$reader->test();
			$tested = true;
			$told   = $photos ? $reader->read( $photos, (string) get_the_title( $product ) ) : [];
		} catch ( SyncException $e ) {
			$this->refuse( $e, ! $tested );
		}
		$this->refill();
		wp_send_json(
			[
				'ok'   => true,
				'done' => count( $told ),
			]
		);
	}

	/** Go on with having one photo cut out by Canva. */
	public function canva_cut(): void {
		$this->ajax_guard( 'opl_shopee_decor_canva_cut' );
		$photo = absint( $_POST['photo'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_guard() kiểm tra nonce.
		try {
			if ( ! wp_attachment_is_image( $photo ) ) {
				throw new PhotoException( 'Thư viện không có ảnh này.' );
			}
			$done = ( new CanvaCutter( new CanvaConfig(), $this->plugin->lock(), new CutStore() ) )->step( $photo, time() + self::CANVA_WAIT );
		} catch ( SyncException $e ) {
			$this->refuse( $e, ! $e instanceof PhotoException );
		}
		if ( $done ) {
			$this->plugin->logger()->info( 'catalog', 'Canva đã tách nền ảnh #' . $photo . ', chờ duyệt.' );
		}
		wp_send_json(
			[
				'ok'   => true,
				'more' => ! $done,
			]
		);
	}

	/** The connection to the owner's Canva: save the app and go to Canva, turn the automatic work on or off, forget it. */
	public function canva(): void {
		$post   = $this->request( 'canva' );
		$go     = self::text( $post, 'go' );
		$back   = CatalogDecor::url( [ 'part' => 'cuts' ] ) . '#opl-canva';
		$config = new CanvaConfig();
		if ( 'forget' === $go ) {
			CanvaConfig::forget();
			$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' ngắt kết nối Canva.' );
			$this->back_to( 'success', 'Đã xóa khóa và token Canva khỏi website. Ảnh đã tách nền vẫn còn.', $back );
		}
		if ( 'auto' === $go ) {
			$on = '1' === self::text( $post, 'auto' );
			$config->set_auto( $on );
			if ( $on ) {
				PhotoJob::again();
				$this->plugin->scheduler()->run_soon( Scheduler::H_PHOTOS );
			}
			$this->back_to( 'success', $on ? 'Đã bật. Ảnh mới sẽ được AI nhận và Canva tách nền ở nền, rồi nằm ở nhóm Chờ duyệt.' : 'Đã tắt. Ảnh mới chỉ được xử lý khi bấm nút.', $back );
		}
		try {
			if ( 'save' === $go ) {
				$config->save_app( self::text( $post, 'client_id' ), trim( is_string( $post['secret'] ?? null ) ? $post['secret'] : '' ) );
			}
			if ( ! $config->has_app() ) {
				throw new SyncException( 'Chưa có Client ID và Client secret của ứng dụng Canva.' );
			}
			$url = CanvaReturn::start( $config );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $back );
		}
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) {
				$hosts[] = (string) wp_parse_url( CanvaConfig::AUTHORIZE, PHP_URL_HOST );
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}

	/** Back from Canva with a code. */
	public function canva_back(): void {
		if ( ! Caps::can_manage() ) {
			wp_die( 'Bạn không có quyền thực hiện thao tác này.', 'Opalina Shopee Sync', [ 'response' => 403 ] );
		}
		$get  = (array) wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- bảo vệ bằng state một lần gắn với phiên đăng nhập.
		$back = CatalogDecor::url( [ 'part' => 'cuts' ] ) . '#opl-canva';
		try {
			CanvaReturn::finish( new CanvaConfig(), self::text( $get, 'state' ), is_string( $get['code'] ?? null ) ? $get['code'] : '' );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', 'Chưa nối được với Canva: ' . $e->getMessage(), $back );
		}
		PhotoJob::again();
		$this->plugin->logger()->info( 'catalog', 'Người dùng #' . get_current_user_id() . ' đã nối với Canva.' );
		$this->back_to( 'success', 'Đã nối với Canva. Đánh dấu ảnh ở nhóm "Chưa có ảnh tách nền" rồi bấm "Tách nền bằng Canva".', $back );
	}

	/** Photos that stay as they are, and cut-outs as files of the media library. */
	public function cuts(): void {
		$post   = $this->request( 'cuts' );
		$go     = self::text( $post, 'go' );
		$back   = CatalogDecor::url( [ 'part' => 'cuts' ] );
		$photos = array_values( array_filter( array_map( 'absint', array_filter( (array) ( $post['photos'] ?? [] ), 'is_scalar' ) ), 'wp_attachment_is_image' ) );
		if ( ! $photos ) {
			$this->back_to( 'error', 'Chưa đánh dấu ảnh nào.', $back );
		}
		if ( in_array( $go, [ 'words', 'plain' ], true ) ) {
			CutStore::word( $photos, 'words' === $go );
			$this->refill();
			$this->back_to( 'success', 'words' === $go ? count( $photos ) . ' ảnh có chữ sẽ không bị lồng khung.' : 'Đã bỏ dấu của ' . count( $photos ) . ' ảnh.', $back );
		}
		$cuts = new CutStore();
		if ( in_array( $go, [ 'yes', 'no' ], true ) ) {
			$done = $cuts->decide( $photos, 'yes' === $go );
			if ( 'yes' === $go ) {
				$this->refill();
			}
			$this->back_to( $done ? 'success' : 'error', ! $done ? 'Các ảnh này không còn chờ duyệt.' : ( 'yes' === $go ? 'Đã duyệt ' . $done . ' ảnh tách nền.' : 'Đã bỏ ' . $done . ' ảnh. Plugin không tự gửi lại các ảnh đó cho Canva.' ), $back );
		}
		if ( 'copy' !== $go ) {
			CutStore::keep( $photos, 'keep' === $go );
			$this->refill();
			$this->back_to( 'success', 'keep' === $go ? count( $photos ) . ' ảnh được giữ nguyên nền.' : 'Đã bỏ dấu của ' . count( $photos ) . ' ảnh.', $back );
		}
		$done = [];
		try {
			foreach ( array_slice( $photos, 0, CutStore::COPY_AT_ONCE ) as $photo ) {
				$done[] = '#' . $cuts->copy( $photo );
			}
		} catch ( SyncException $e ) {
			$this->back_to( 'error', ( $done ? 'Đã chép ' . count( $done ) . ' ảnh (' . implode( ', ', $done ) . '), rồi bị dừng: ' : 'Chưa chép được ảnh nào: ' ) . $e->getMessage(), $back );
		}
		$left = count( $photos ) - count( $done );
		$this->back_to( 'success', 'Đã có trong Thư viện: ' . implode( ', ', $done ) . '.' . ( $left ? ' Còn ' . $left . ' ảnh, mỗi lần chép tối đa ' . CutStore::COPY_AT_ONCE . ' ảnh.' : '' ), $back );
	}
}
