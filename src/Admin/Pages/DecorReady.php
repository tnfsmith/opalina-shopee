<?php
/**
 * "Bộ ảnh đã duyệt" part of the "Trang trí" tab: finished sets go up into the bucket here, and from the bucket to both
 * sides with one button, also when a side lost them and has to get them back.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\PhotoStandard;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

final class DecorReady {

	/** @var Plugin */
	private $plugin;

	/** @var DecorRows */
	private $decor;

	/** @var CatalogDecor Draws the pictures and says what changes. */
	private $page;

	public function __construct( Plugin $plugin, DecorRows $decor, CatalogDecor $page ) {
		$this->plugin = $plugin;
		$this->decor  = $decor;
		$this->page   = $page;
	}

	/**
	 * How the sets are used from this page: the set of nine, both sides, nothing kept that is not in the set.
	 *
	 * @return array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string}
	 */
	private function choice(): array {
		return CatalogDecor::choice(
			[
				'style' => $this->decor->frames->nine_style(),
				'to'    => 'both',
				'old'   => '0',
			],
			$this->decor->frames
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $rows  DecorRows::all().
	 * @param array<int,array<string,mixed>> $more  DecorRows::website().
	 * @param array<int,array<string,mixed>> $state Listing or product => its last change.
	 */
	public function render( array $rows, array $more, array $state ): void {
		if ( ! ( new SetStore() )->ready() ) {
			echo '<div class="opl-card"><h2>Nối với Cloudflare R2 trước</h2><p>Bộ ảnh đã duyệt được giữ trong kho riêng của shop trên Cloudflare R2. <a href="' . esc_url( StoresSettings::url() ) . '">Nối kho ở Shopee Sync → Cài đặt → Kho ảnh R2</a>.</p></div>';
			return;
		}
		$choice = $this->choice();
		$busy   = 0;
		$list   = [];
		foreach ( DecorRows::on( 'both', $rows, $more ) as $id => $row ) {
			if ( ! ReadySet::whole( $row ) ) {
				continue;
			}
			[ $row['plan'], $row['want'], $row['kind'] ] = $this->decor->outlook( $row, $choice );
			$row['busy']                                 = DraftRepository::WAIT === ( $state[ $id ]['state'] ?? '' );
			$busy                                       += $row['busy'] ? 1 : 0;
			$list[ $id ]                                 = $row;
		}
		if ( $busy ) {
			echo '<div class="notice notice-info inline" data-opl-refresh="15"><p><strong>Đang đổi ảnh ở nền, còn ' . (int) $busy . ' sản phẩm.</strong> Mỗi sản phẩm mất khoảng nửa phút. Trang tự tải lại; có thể đóng trang.</p></div>';
		}
		$this->intro();
		$this->sets( $rows + $more );
		$this->missing( $rows + $more );
		$this->table( $list, $choice, $state );
	}

	private function intro(): void {
		$sets  = ReadySet::all();
		$bytes = 0;
		foreach ( $sets as $files ) {
			$bytes += array_sum( array_column( $files, 'bytes' ) );
		}
		$most = min( CutStore::MAX_UPLOAD, wp_max_upload_size() );
		echo '<div class="opl-card"><h2>Bộ ảnh đã duyệt</h2><p>Ảnh hoàn chỉnh chủ shop đã duyệt. Có bộ ở đây thì mẫu <strong>' . esc_html( $this->decor->frames->name( $this->decor->frames->nine_style() ) ) . '</strong> dùng đúng các tệp này, không ghép lại. Bản gốc nằm trong kho R2. Tải bản mới lên thì bản cũ vẫn còn trong kho.</p>';
		echo '<p>Trong kho: <strong>' . count( $sets ) . ' bộ, ' . (int) array_sum( array_map( 'count', $sets ) ) . ' ảnh</strong>' . ( $bytes ? ', ' . esc_html( (string) size_format( $bytes, 1 ) ) : '' ) . '.</p>';
		echo '<div class="opl-cuts__upload" data-opl-ready="' . esc_attr( wp_create_nonce( 'opl_shopee_decor_ready' ) ) . '" data-opl-most="' . (int) $most . '"><h3>Tải bộ ảnh lên kho</h3>';
		echo '<p>Tên tệp là mã sản phẩm website, hoặc mã bài Shopee nếu bài bán nhiều sản phẩm, rồi số tấm: <code>1525-01.jpg</code> đến <code>1525-09.jpg</code>. Tấm <code>10</code> là bảng size, chỉ website dùng. ' . ( $this->decor->config->strict() ? 'Ảnh JPG đúng ' . (int) PhotoStandard::SIDE . ' × ' . (int) PhotoStandard::SIDE . ' px, tối đa 2 MB, logo Opalina đúng chỗ, nền trắng. Tấm nào sai thì không nhận' : 'Ảnh JPG vuông, cạnh từ ' . (int) ReadySet::MIN_SIDE . ' px, tối đa 2 MB' ) . '. Chọn được nhiều bộ một lần. <strong>Tải lên chỉ cất vào kho, chưa đổi gì trên hai sàn.</strong></p>';
		echo '<p><label>Chọn ảnh <input type="file" multiple accept="image/jpeg" data-opl-ready-pick></label></p><div class="opl-cuts__said" role="status"></div></div></div>';
	}

	/**
	 * Products nobody made a set for yet.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 */
	private function missing( array $rows ): void {
		$rows = array_diff_key( ReadySet::missing( $rows ), ReadySet::all() ); // Bộ đang thiếu tấm đã nằm ở bảng trên.
		if ( ! $rows || ! $this->decor->config->strict() ) {
			return;
		}
		echo '<div class="opl-card"><h2>Chưa có bộ ảnh (' . count( $rows ) . ')</h2><p>Ảnh các sản phẩm này giữ nguyên như đang có. Sản phẩm mới phải có bộ ảnh rồi mới công khai được từ bot Telegram và content.opalina.vn. <a href="' . esc_url( CatalogDecor::url( [ 'part' => 'make' ] ) ) . '">Để AI dựng bộ ảnh</a>.</p><ul class="opl-issues">';
		foreach ( $rows as $id => $row ) {
			$main = $row['products'][0];
			echo '<li><strong>#' . (int) $id . '</strong> ' . esc_html( $main['name'] . ( empty( $row['web'] ) ? ' (bài Shopee, website #' . $main['id'] . ')' : ( 'publish' === $main['status'] ? ' (website)' : ' (website, bản nháp)' ) ) ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Sets that cannot be used yet, and why.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 */
	private function sets( array $rows ): void {
		$lines = [];
		$known = [];
		foreach ( $rows as $id => $row ) {
			$known[ (int) $id ] = $row['item']['name'];
			foreach ( $row['products'] as $product ) {
				$known[ (int) $product['id'] ] = $product['name'];
			}
		}
		foreach ( ReadySet::all() as $id => $files ) {
			$lacks = ReadySet::lacks( $files );
			if ( '' !== $lacks ) {
				$lines[] = [ $id, $lacks ];
			} elseif ( ! isset( $known[ $id ] ) ) {
				$lines[] = [ $id, 'không còn sản phẩm hay bài Shopee nào dùng bộ này' ];
			}
		}
		foreach ( $rows as $id => $row ) {
			if ( empty( $row['web'] ) && $row['members'] && ! ReadySet::of( $row, 'shopee' ) && array_intersect( array_column( $row['members'], 'id' ), array_keys( ReadySet::all() ) ) ) {
				$lines[] = [ $id, 'bài Shopee bán ' . count( $row['members'] ) . ' sản phẩm, cần một bộ riêng mang mã bài này' ];
			}
		}
		if ( ! $lines ) {
			return;
		}
		echo '<div class="opl-card"><h2>Chưa đủ để dùng (' . count( $lines ) . ')</h2><ul class="opl-issues">';
		foreach ( $lines as [ $id, $why ] ) {
			echo '<li><strong>#' . (int) $id . '</strong> ' . esc_html( ( $known[ $id ] ?? '' ) . ': ' . $why ) . '.</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * @param array<int,array<string,mixed>>                                                     $rows   Rows with plan, want, kind and busy.
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 * @param array<int,array<string,mixed>>                                                     $state  Listing or product => its last change.
	 */
	private function table( array $rows, array $choice, array $state ): void {
		echo '<div class="opl-card"><h2>Đưa lên hai sàn</h2>';
		if ( ! $rows ) {
			echo '<div class="opl-empty"><h2>Chưa có bộ nào đủ ' . (int) ReadySet::NEED . ' tấm</h2><p>Tải ảnh lên ở khung trên.</p></div></div>';
			return;
		}
		$ready   = count( CatalogDecor::changeable( $rows ) );
		$slice   = CatalogPage::slice( $rows );
		$blocked = '' !== Composer::problem() || '' !== $this->plugin->sync_blocker();
		echo '<p>Mỗi dòng cho thấy ảnh đang đăng và ảnh sau khi đổi. Sàn nào mất ảnh hoặc bị thay ảnh khác thì dòng đó hiện lại là cần đổi; bấm nút để lấy ảnh từ kho R2 đưa về. <strong>Chỉ ghi khi bấm nút</strong>, và khôi phục được ở Shopee Sync → Ghép 2 sàn → tab Bản nháp.</p>';
		Html::form_start( 'opl_shopee_decor_apply' );
		CatalogDecor::hidden( CatalogDecor::args( $choice ) + [ 'ready' => '1' ] );
		echo '<div class="opl-actions opl-decor__go"><button type="submit" class="button button-primary button-hero" name="go" value="all"' . disabled( $blocked || ! $ready, true, false ) . ' onclick="return confirm(\'Đưa bộ ảnh đã duyệt của ' . (int) $ready . ' sản phẩm lên Shopee và website?\');">Đổi cả ' . (int) $ready . ' sản phẩm trên hai sàn</button> <button type="submit" class="button" name="go" value="rows"' . disabled( $blocked, true, false ) . ' onclick="return confirm(\'Đưa bộ ảnh đã duyệt của các dòng đã đánh dấu lên Shopee và website?\');">Chỉ đổi các dòng đã đánh dấu</button></div>';
		CatalogPage::top_pager( $slice );
		echo '<table class="widefat striped opl-catalog opl-decor"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Đánh dấu mọi dòng đang hiện"></td><th>Sản phẩm</th><th>Ảnh đang có và sau khi đổi</th><th>Tình trạng</th></tr></thead><tbody>';
		$ids = [];
		foreach ( $slice['rows'] as $row ) {
			$ids = array_merge( $ids, array_column( $row['products'], 'id' ) );
		}
		ProductLinks::prime( $ids );
		$state = ( new DraftRepository() )->with_told( array_intersect_key( $state, $slice['rows'] ) );
		foreach ( $slice['rows'] as $id => $row ) {
			$this->page->row( (int) $id, $row, $choice, $state[ (int) $id ] ?? null );
		}
		echo '</tbody></table><div class="tablenav">';
		CatalogPage::pager( $slice );
		echo '</div></form></div>';
	}
}
