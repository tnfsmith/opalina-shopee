<?php
/**
 * "Ảnh phân loại" part of the "Trang trí" tab: the picture a buyer sees when choosing a variation, for both sides. The
 * finished files and the list that says which variation gets which go up here; one button changes what was shown.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorStore;
use Opalina\ShopeeSync\Catalog\Decor\OptionPhotos;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\OptionRows;
use Opalina\ShopeeSync\Catalog\VariationWriter;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class DecorOptions {

	/** Khuyến mãi của các bài, hỏi Shopee một lần mỗi 10 phút. */
	const PROMOS = 'opl_shopee_option_promos';

	/** @var Plugin */
	private $plugin;

	/** @var int */
	private $shop_id;

	/** @var array<string,string> MD5 => address of the picture. */
	private $links = [];

	public function __construct( Plugin $plugin, int $shop_id ) {
		$this->plugin  = $plugin;
		$this->shop_id = $shop_id;
	}

	public function render(): void {
		if ( ! ( new SetStore() )->ready() ) {
			echo '<div class="opl-card"><h2>Nối với Cloudflare R2 trước</h2><p>Ảnh phân loại được giữ trong kho riêng của shop trên Cloudflare R2. <a href="' . esc_url( StoresSettings::url() ) . '">Nối kho ở Shopee Sync → Cài đặt → Kho ảnh R2</a>.</p></div>';
			return;
		}
		$rows = ( new OptionRows( $this->shop_id ) )->all();
		$busy = count( array_filter( array_column( $rows, 'busy' ) ) );
		if ( $busy ) {
			echo '<div class="notice notice-info inline" data-opl-refresh="15"><p><strong>Đang đổi ảnh ở nền, còn ' . (int) $busy . ' dòng.</strong> Mỗi dòng mất chừng nửa phút tới một phút. Trang tự tải lại; có thể đóng trang.</p></div>';
		}
		$this->intro();
		$this->table( $rows );
	}

	private function intro(): void {
		$files = OptionPhotos::all();
		$most  = min( CutStore::MAX_UPLOAD, wp_max_upload_size() );
		$bytes = (int) array_sum( array_column( $files, 'bytes' ) );
		echo '<div class="opl-card"><h2>Ảnh phân loại</h2><p>Ảnh nhỏ khách thấy khi chọn phân loại, ví dụ "Mặt dây" hay "Combo 42cm". Bản gốc nằm trong kho R2. Tải bản mới lên thì bản cũ vẫn còn trong kho.</p>';
		echo '<p>Trong kho: <strong>' . count( $files ) . ' ảnh</strong>' . ( $bytes ? ', ' . esc_html( (string) size_format( $bytes, 1 ) ) : '' ) . '.</p>';
		echo '<div class="opl-cuts__upload" data-opl-kind="option" data-opl-ready="' . esc_attr( wp_create_nonce( 'opl_shopee_decor_option' ) ) . '" data-opl-most="' . (int) $most . '"><h3>Tải ảnh và bảng gán lên kho</h3>';
		echo '<p>Chọn cùng lúc các ảnh JPG và tệp <code>phan-cong.json</code> nói phân loại nào dùng ảnh nào. Ảnh vuông, cạnh từ ' . (int) ReadySet::MIN_SIDE . ' px, tối đa 2 MB, tên như trong bảng gán: <code>mat-1530.jpg</code>. <strong>Tải lên chỉ cất vào kho, chưa đổi gì trên hai sàn.</strong></p>';
		echo '<p><label>Chọn tệp <input type="file" multiple accept="image/jpeg,application/json,.json" data-opl-ready-pick></label></p><div class="opl-cuts__said" role="status"></div></div></div>';
	}

	/**
	 * @param array<string,array<string,mixed>> $rows OptionRows::all().
	 */
	private function table( array $rows ): void {
		echo '<div class="opl-card"><h2>Đưa lên hai sàn</h2>';
		if ( ! $rows ) {
			echo '<div class="opl-empty"><h2>Chưa có bảng gán</h2><p>Tải ảnh và tệp phan-cong.json lên ở khung trên.</p></div></div>';
			return;
		}
		$ready   = count( array_filter( array_column( $rows, 'todo' ) ) );
		$slice   = CatalogPage::slice( $rows );
		$blocked = '' !== $this->plugin->sync_blocker();
		$promos  = $blocked ? [] : $this->promos( $rows );
		echo '<p>Mỗi ô là một phân loại: ảnh đang đăng ở trên, ảnh sau khi đổi ở dưới. Chỉ ảnh được đổi. Tên phân loại, giá, tồn và SKU giữ nguyên. <strong>Chỉ ghi khi bấm nút</strong>, và mỗi dòng có nút khôi phục ảnh cũ.</p>';
		Html::form_start( 'opl_shopee_decor_options' );
		echo '<div class="opl-actions opl-decor__go"><button type="submit" class="button button-primary button-hero" name="go" value="all"' . disabled( $blocked || ! $ready, true, false ) . ' onclick="return confirm(\'Đổi ảnh phân loại của ' . (int) $ready . ' bài Shopee và sản phẩm website?\');">Đổi cả ' . (int) $ready . ' dòng trên hai sàn</button> ';
		echo '<button type="submit" class="button" name="go" value="rows"' . disabled( $blocked, true, false ) . ' onclick="return confirm(\'Đổi ảnh phân loại của các dòng đã đánh dấu?\');">Chỉ đổi các dòng đã đánh dấu</button> ';
		echo '<button type="submit" class="button" name="go" value="back"' . disabled( $blocked, true, false ) . ' onclick="return confirm(\'Đưa ảnh phân loại cũ về cho các dòng đã đánh dấu?\');">Khôi phục các dòng đã đánh dấu</button> ';
		echo '<button type="submit" class="button" name="go" value="read"' . disabled( $blocked, true, false ) . '>Đọc lại từ Shopee</button></div>';
		CatalogPage::top_pager( $slice );
		echo '<table class="widefat striped opl-catalog opl-decor"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Đánh dấu mọi dòng đang hiện"></td><th>Bài hoặc sản phẩm</th><th>Ảnh từng phân loại, trước và sau</th><th>Tình trạng</th></tr></thead><tbody>';
		foreach ( $slice['rows'] as $key => $row ) {
			$this->row( (string) $key, $row, $promos[ $row['id'] ] ?? [], $blocked );
		}
		echo '</tbody></table><div class="tablenav">';
		CatalogPage::pager( $slice );
		echo '</div></form></div>';
	}

	/**
	 * @param array<string,mixed>                                          $row    One of OptionRows::all().
	 * @param array<int,array{name:string,from:int,to:int,runs:bool}> $promos Promotions of the listing.
	 */
	private function row( string $key, array $row, array $promos, bool $blocked ): void {
		$woo = 'woo' === $row['side'];
		echo '<tr><th class="check-column"><input type="checkbox" name="rows[]" value="' . esc_attr( $key ) . '"' . disabled( $row['busy'], true, false ) . ' aria-label="Đánh dấu dòng này"></th><td class="opl-content__name"><strong>' . esc_html( '' !== $row['name'] ? $row['name'] : '#' . $row['id'] ) . '</strong>';
		echo wp_kses_post( $woo ? ProductLinks::woo( $row['id'] ) : ProductLinks::shopee( $this->shop_id, $row['id'], $row['status'] ) ) . '</td><td class="opl-content__strips"><ul class="opl-options">';
		foreach ( $row['options'] as $option ) {
			echo '<li' . ( $option['done'] ? ' class="is-done"' : '' ) . '>';
			$this->now( $row['side'], $option['now'] );
			echo '<span class="opl-options__to" aria-hidden="true">↓</span>';
			if ( $option['done'] ) {
				echo '<span class="opl-options__same">đã đổi</span>';
			} elseif ( $option['want'] ) {
				CatalogContent::picture( $this->link( $option['want'] ), '' );
			} else {
				echo '<span class="opl-options__same">giữ nguyên</span>';
			}
			echo '<small>' . esc_html( $option['label'] ) . '</small></li>';
		}
		echo '</ul></td><td class="opl-todo">';
		$this->verdict( $row, $promos );
		if ( $row['back'] ) {
			echo '<button type="submit" class="button" name="go" value="back:' . esc_attr( $key ) . '"' . disabled( $blocked, true, false ) . ' onclick="return confirm(\'Đưa ảnh phân loại cũ về cho dòng này?\');">Khôi phục ảnh cũ</button>';
		}
		echo '</td></tr>';
	}

	/**
	 * @param array<string,mixed>                                          $row    One of OptionRows::all().
	 * @param array<int,array{name:string,from:int,to:int,runs:bool}> $promos Promotions of the listing.
	 */
	private function verdict( array $row, array $promos ): void {
		$draft = $row['draft'];
		$lines = [];
		if ( $row['busy'] ) {
			$lines[] = [ 'Đang đổi', 'info', (string) $draft['error'] ];
		} elseif ( '' !== $row['why'] ) {
			$lines[] = [ 'Chưa đổi được', 'warn', $row['why'] ];
		} elseif ( $row['todo'] ) {
			$lines[] = [ 'Cần đổi ' . $row['todo'] . ' ảnh', 'warn', '' ];
		} else {
			$lines[] = [ 'Đã đúng ảnh', 'ok', '' ];
		}
		if ( DraftRepository::ERROR === ( $draft['state'] ?? '' ) ) {
			$lines[] = [ 'Lần trước bị lỗi', 'bad', (string) $draft['error'] ];
		} elseif ( DraftRepository::DONE === ( $draft['state'] ?? '' ) ) {
			$lines[] = [ empty( $draft['data']['undone'] ) ? 'Đã ghi' : 'Đã khôi phục', 'info', Html::date( (int) $draft['updated_at'] ) ];
		}
		foreach ( $row['busy'] ? [] : (array) ( $draft['issues'] ?? [] ) as $issue ) {
			$lines[] = [ 'Xem lại', 'warn', (string) $issue['text'] ];
		}
		foreach ( $row['notes'] as $note ) {
			$lines[] = [ 'Ghi chú', 'muted', $note ];
		}
		foreach ( $row['todo'] ? $promos : [] as $promo ) {
			if ( $promo['runs'] ) {
				$lines[] = [ 'Đang khuyến mãi', 'warn', $promo['name'] . ( $promo['to'] ? ', tới ' . Html::date( $promo['to'] ) : '' ) . '. Shopee có thể chưa cho đổi; nếu bị từ chối thì chưa có gì đổi, hết chương trình bấm lại' ];
			}
		}
		echo '<ul class="opl-issues">';
		foreach ( $lines as [ $label, $tone, $more ] ) {
			echo '<li>' . wp_kses_post( Html::badge( $label, $tone ) ) . ( '' !== $more ? ' <small class="opl-muted">' . esc_html( $more ) . '</small>' : '' ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * The picture a variation shows now.
	 *
	 * @param int|string $image Attachment, or id of a picture on Shopee.
	 */
	private function now( string $side, $image ): void {
		$url = 'woo' === $side ? (string) wp_get_attachment_image_url( (int) $image, 'medium' ) : ( '' !== $image ? 'https://cf.shopee.vn/file/' . $image : '' );
		if ( '' === $url ) {
			echo '<span class="opl-options__same">' . ( 'woo' === $side ? 'theo ảnh bìa' : 'chưa có ảnh' ) . '</span>';
			return;
		}
		CatalogContent::picture( 'woo' === $side ? $url : CatalogContent::shopee_thumb( $url ), $url );
	}

	/**
	 * Where to see a finished picture: a small copy on the website, or the file in the bucket.
	 *
	 * @param array<string,mixed> $file OptionPhotos::find().
	 */
	private function link( array $file ): string {
		if ( ! isset( $this->links[ $file['hash'] ] ) ) {
			$there                        = isset( $file['ready'] ) ? DecorStore::attachment( $file['key'] ) : OptionPhotos::attachment( $file['hash'] );
			$this->links[ $file['hash'] ] = $there ? (string) wp_get_attachment_image_url( $there, 'medium' ) : ( new SetStore() )->link( $file );
		}
		return $this->links[ $file['hash'] ];
	}

	/**
	 * Promotions of the listings that still have to change. Nothing is said when Shopee does not answer.
	 *
	 * @param array<string,array<string,mixed>> $rows OptionRows::all().
	 * @return array<int,array<int,array{name:string,from:int,to:int,runs:bool}>> Listing => VariationWriter::soon().
	 */
	private function promos( array $rows ): array {
		$ids = [];
		foreach ( $rows as $row ) {
			if ( 'shopee' === $row['side'] && $row['todo'] ) {
				$ids[] = $row['id'];
			}
		}
		$saved = get_transient( self::PROMOS );
		$saved = is_array( $saved ) ? $saved : [];
		if ( array_diff( $ids, array_keys( $saved ) ) ) {
			try {
				$api   = $this->plugin->context()->api;
				$saved = array_fill_keys( $ids, [] );
				foreach ( array_chunk( $ids, 50 ) as $part ) {
					$saved = $api->item_promotions( $part ) + $saved;
				}
			} catch ( SyncException $e ) {
				$saved = array_fill_keys( $ids, [] );
			}
			set_transient( self::PROMOS, $saved, 600 );
		}
		return array_map(
			static function ( array $list ): array {
				return VariationWriter::soon( $list, time() );
			},
			$saved
		);
	}
}
