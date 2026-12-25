<?php
/**
 * Buttons of the page that makes pictures, texts and video of one product the same on both platforms.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\CatalogPage;
use Opalina\ShopeeSync\Catalog\CatalogJob;
use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\WooDraft;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class ContentActions extends FormHandler {

	public function register(): void {
		add_action( 'admin_post_opl_shopee_catalog_sync', [ $this, 'catalog_sync' ] );
	}

	/** Buttons of one comparison: save, order, write, agree, compare again, put back. */
	public function catalog_sync(): void {
		$this->guard( 'opl_shopee_catalog_sync' );
		$post   = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce trước.
		$go     = is_scalar( $post['go'] ?? null ) ? sanitize_key( (string) $post['go'] ) : '';
		$shop   = $this->plugin->connected_shop();
		$drafts = new DraftRepository();
		$draft  = $shop ? $drafts->get( (int) $shop['shop_id'], absint( $post['id'] ?? 0 ) ) : null;
		if ( ! $draft || ! in_array( $draft['direction'], DraftRepository::WRITES, true ) ) {
			$this->back_to( 'error', 'Không có bản so sánh này.', CatalogPage::content_url() );
		}
		$page = CatalogPage::draft_url( (int) $draft['id'] );
		if ( DraftRepository::WAIT === $draft['state'] ) {
			$this->back_to( 'error', 'Đang được xử lý ở nền, hãy chờ xong.', $page );
		}
		try {
			if ( DraftRepository::DECOR === $draft['direction'] && 'restore' !== $go ) {
				throw new SyncException( 'Đổi ảnh trang trí ở Shopee Sync → Ghép 2 sàn → tab Trang trí.' );
			}
			switch ( $go ) {
				case 'again':
					$message = $this->again( $drafts, $draft, absint( $post['main'] ?? 0 ) );
					break;
				case 'restore':
					$message = $this->restore( $drafts, $draft );
					break;
				case 'save':
				case 'lead_woo':
				case 'lead_shopee':
				case 'lead_both':
				case 'agree':
				case 'create':
					$message = $this->edit( $drafts, $draft, $post, $go );
					break;
				default:
					throw new SyncException( 'Thao tác không hợp lệ.' );
			}
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $page );
		}
		$this->back_to( 'success', $message, $page );
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	private function log( array $draft, string $what ): void {
		$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' ' . $what . ( DraftRepository::web_only( $draft ) ? '' : ' Shopee ' . $draft['source_id'] . ' ⇄' ) . ' Woo #' . $draft['target_id'] . '.' );
	}

	/**
	 * Read both sides again.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param int                 $main  The linked Woo product to compare with, 0 = the same as before.
	 * @throws SyncException When it is busy.
	 */
	private function again( DraftRepository $drafts, array $draft, int $main ): string {
		$products = array_map( 'intval', (array) ( $draft['data']['products'] ?? [ $draft['target_id'] ] ) );
		$main     = in_array( $main, $products, true ) ? $main : (int) $draft['target_id'];
		$id       = $drafts->queue( (int) $draft['shop_id'], DraftRepository::SYNC, (int) $draft['source_id'], (string) $draft['title'], [ 'products' => $products ], get_current_user_id(), $main );
		if ( ! $id ) {
			throw new SyncException( 'Đang được xử lý ở nền, hãy chờ xong.' );
		}
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		return 'Đang đọc lại hai bên, thường mất dưới một phút.';
	}

	/**
	 * Put back what the last write replaced.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @throws SyncException When there is nothing to put back.
	 */
	private function restore( DraftRepository $drafts, array $draft ): string {
		$last = ContentSync::last_write( $draft['data'] );
		$want = $last['want'] ?? [];
		if ( ! $want ) {
			throw new SyncException( 'Lần ghi gần nhất không có phần nào khôi phục được.' );
		}
		$data          = $draft['data'];
		$data['want']  = $want;
		$data['undo']  = true;
		$data['ratio'] = $last['ratio'];
		$this->start( $drafts, $draft, $data );
		$this->log( $draft, ( $last['undone'] ? 'hoàn tác lần khôi phục' : 'khôi phục' ) . ' ảnh, bài (' . self::labels( $want ) . ') của' );
		return ( $last['undone'] ? 'Đang hoàn tác lần khôi phục ở nền: ' : 'Đang khôi phục ở nền: ' ) . self::labels( $want ) . '.';
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $data  Data with want.
	 */
	private function start( DraftRepository $drafts, array $draft, array $data ): void {
		unset( $data['progress'], $data['done'], $data['agreed'], $data['back'] );
		$data['by']    = get_current_user_id();
		$draft['data'] = $data;
		CatalogJob::start( $drafts, $draft, DraftRepository::CREATE );
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
	}

	/**
	 * @param array<string,mixed> $want Part => value.
	 */
	private static function labels( array $want ): string {
		return implode( ', ', array_intersect_key( ContentSync::PARTS, $want ) );
	}

	/**
	 * Save the form, then maybe write.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $post  Form.
	 * @param string              $go    save|lead_woo|lead_shopee|lead_both|agree|create.
	 * @return string What happened.
	 * @throws SyncException When it cannot be saved or written.
	 */
	private function edit( DraftRepository $drafts, array $draft, array $post, string $go ): string {
		if ( DraftRepository::DONE === $draft['state'] || ! isset( $draft['data']['pictures'] ) ) {
			throw new SyncException( 'Bản này đã xong. Bấm "So lại từ đầu" để làm tiếp.' );
		}
		if ( ! empty( $draft['data']['progress']['done'] ) ) {
			throw new SyncException( 'Đã ghi được một phần. Bấm "Thử lại" để ghi nốt, hoặc "So lại từ đầu".' );
		}
		$data = ContentSync::input( $draft['data'], $post );
		$lead = 0 === strpos( $go, 'lead_' ) ? substr( $go, 5 ) : '';
		if ( '' !== $lead ) {
			$data = ContentSync::lead( $data, $lead );
		}
		$issues  = ContentSync::check( $data );
		$blocked = WooDraft::blocked( $issues );
		$drafts->save(
			(int) $draft['id'],
			[
				'state' => DraftRepository::DRAFT,
				'error' => '',
			],
			$data,
			$issues
		);
		if ( '' !== $lead ) {
			$sides = array_filter( [ $data['to_shopee'] ? 'lên Shopee' : '', $data['to_woo'] ? 'vào website' : '' ] );
			return 'Đang chọn: ' . lcfirst( ContentSync::LEADS[ $lead ] ) . '. ' . ( $sides ? 'Khi bấm Đồng bộ, bộ ảnh được ghi ' . implode( ' và ', $sides ) . '. ' : 'Chưa đánh dấu ghi vào bên nào, vì bài Shopee này bán nhiều hơn sản phẩm website. ' ) . 'Chưa ghi gì lên hai sàn.';
		}
		switch ( $go ) {
			case 'agree':
				ContentCompare::agree( (int) $draft['target_id'], (int) $draft['source_id'], array_diff_key( $data['now'], array_flip( [ 'shopee_name', 'woo_name' ] ) ) );
				$data['agreed'] = true;
				$drafts->save( (int) $draft['id'], [ 'state' => DraftRepository::DONE ], $data, [] );
				$this->log( $draft, 'coi là đã thống nhất, không ghi gì:' );
				return 'Đã ghi nhận hai bên thống nhất. Khi một bên sửa ảnh hoặc bài, sản phẩm sẽ hiện lại trong danh sách cần xem.';
			case 'create':
				$want = ContentSync::wants( $data );
				if ( $blocked ) {
					throw new SyncException( 'Đã lưu nhưng chưa ghi: còn mục "Phải sửa" ở trên.' );
				}
				if ( ! $want ) {
					throw new SyncException( 'Không có gì để ghi: các phần đang chọn đã giống nhau ở hai bên. Nếu thấy ổn rồi, bấm "Hai bên đã đúng".' );
				}
				$data['want'] = $want;
				unset( $data['undo'] );
				$this->start( $drafts, $draft, $data );
				$this->log( $draft, 'duyệt đồng bộ ' . self::labels( $want ) . ':' );
				return 'Đang ghi ở nền: ' . self::labels( $want ) . '. Thường mất 1–2 phút, có video thì lâu hơn.';
		}
		return $blocked ? 'Đã lưu. Còn mục phải sửa trước khi đồng bộ.' : 'Đã lưu. Chưa ghi gì lên hai sàn.';
	}
}
