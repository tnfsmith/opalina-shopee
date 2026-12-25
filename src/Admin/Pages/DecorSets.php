<?php
/**
 * "Kho ảnh R2" part of the "Trang trí" tab: connect a private bucket of Cloudflare R2, fill it with ready-made sets,
 * look at what is there. Pictures go from Cloudflare straight to the owner's browser, not through the website.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\SetJob;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Storage\R2Config;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class DecorSets {

	/** @var Plugin */
	private $plugin;

	/** @var DecorRows */
	private $decor;

	/** @var R2Config */
	private $config;

	/** @var SetStore */
	private $sets;

	public function __construct( Plugin $plugin, DecorRows $decor ) {
		$this->plugin = $plugin;
		$this->decor  = $decor;
		$this->config = new R2Config();
		$this->sets   = new SetStore();
	}

	/**
	 * @param array<int,array<string,mixed>> $rows  DecorRows::every().
	 * @param int                            $item  Listing or product whose set is shown, 0 = all of them.
	 * @param string                         $style Style of that set.
	 */
	public function render( array $rows, int $item, string $style ): void {
		if ( ! $this->sets->ready() ) {
			echo '<div class="opl-card"><h2>Nối với Cloudflare R2</h2><p>Plugin ghép sẵn mọi bộ ảnh rồi cất vào một kho riêng trên Cloudflare. Khi đổi mẫu cho Shopee hay website, plugin lấy ảnh có sẵn từ kho, nên máy chủ opalina.vn không phải ghép lại và không phải chứa các mẫu chưa dùng.</p>';
			$this->form();
			echo '</div>';
			return;
		}
		if ( $item && isset( $rows[ $item ] ) && Frames::PLAIN !== $style ) {
			$this->one( $item, $rows[ $item ], $style );
			return;
		}
		$this->overview( $rows );
	}

	/** Address and keys of the bucket. */
	private function form(): void {
		$known = '' !== $this->config->url();
		if ( $known && ! $this->config->checked_at() ) {
			echo '<div class="notice notice-error inline"><p>Đã lưu khóa nhưng lần thử gần nhất chưa nối được kho <strong>' . esc_html( $this->config->bucket() ) . '</strong>.</p></div>';
		}
		if ( ! $known ) {
			echo '<ol><li>Mở <a href="https://dash.cloudflare.com/?to=/:account/r2/overview" target="_blank" rel="noopener noreferrer">Cloudflare → R2 Object Storage ↗</a>, bấm <strong>Create bucket</strong>, đặt tên ví dụ <code>opalina-trang-tri</code>. Không bật truy cập công khai.</li>';
			echo '<li>Trong kho vừa tạo, mở <strong>Settings</strong>, chép dòng <strong>S3 API</strong>.</li>';
			echo '<li>Ở trang R2 bấm <strong>Manage API Tokens → Create Account API token</strong>: quyền <strong>Object Read &amp; Write</strong>, chỉ chọn đúng kho này, đừng dùng lại khóa mở được mọi kho. Chép <strong>Access Key ID</strong> và <strong>Secret Access Key</strong>, dán thẳng vào đây.</li></ol>';
		}
		Html::form_start( 'opl_shopee_decor_bucket' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="opl-r2-url">Địa chỉ kho (S3 API)</label></th><td><input type="url" class="large-text code" id="opl-r2-url" name="url" value="' . esc_attr( $this->config->url() ) . '" placeholder="https://….r2.cloudflarestorage.com/opalina-trang-tri" autocomplete="off" required></td></tr>';
		$tail = $this->config->tail();
		foreach ( [
			'key_id' => [ 'Access Key ID', '' !== $tail ? '•••• ' . $tail . ' (đã lưu, để trống nếu không đổi)' : '' ],
			'secret' => [ 'Secret Access Key', '' !== $tail ? '•••••••• (đã lưu, để trống nếu không đổi)' : '' ],
		] as $name => [ $label, $hint ] ) {
			echo '<tr><th scope="row"><label for="opl-r2-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="password" class="large-text code" id="opl-r2-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="" placeholder="' . esc_attr( $hint ) . '" autocomplete="new-password"></td></tr>';
		}
		echo '</tbody></table><p class="description">Khóa được mã hóa trước khi lưu và không hiện lại. Plugin chỉ ghi và đọc ảnh trong kho này, không xóa gì.</p>';
		echo '<p class="opl-actions"><button type="submit" class="button button-primary" name="go" value="save">Lưu và thử nối</button> ';
		if ( $known ) {
			echo '<button type="submit" class="button" name="go" value="check">Thử nối lại</button> <button type="submit" class="button" name="go" value="forget" formnovalidate onclick="return confirm(\'Xóa khóa khỏi website? Ảnh trong kho vẫn còn trên Cloudflare.\');">Xóa khóa</button>';
		}
		echo '</p></form>';
	}

	/**
	 * How many pictures of a set are in the bucket, as they would be drawn today.
	 *
	 * @param array<string,array<string,mixed>> $set  DecorRows::set().
	 * @param array<string,array<string,mixed>> $have SetStore::all() of this style and listing.
	 */
	private static function ready( array $set, array $have ): int {
		$ready = 0;
		foreach ( $set as $slot => $spec ) {
			$ready += ( $have[ $slot ]['key'] ?? '' ) === $spec['key'] ? 1 : 0;
		}
		return $ready;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 */
	private function overview( array $rows ): void {
		$state  = SetJob::state();
		$have   = SetStore::all();
		$styles = $this->decor->frames->styles();
		$chosen = $state['styles'];
		$shown  = array_keys( array_intersect_key( $styles, array_flip( $chosen ) + $have ) );
		$wanted = SetJob::wanted( $this->decor, $rows, $shown );
		$counts = [];
		$total  = [ 0, 0 ];
		$bytes  = 0;
		$most   = 0;
		foreach ( $have as $items ) {
			foreach ( $items as $slots ) {
				$sizes  = array_column( $slots, 'bytes' );
				$bytes += array_sum( $sizes );
				$most   = max( $most, 0, ...$sizes );
			}
		}
		foreach ( $wanted as $item => $sets ) {
			foreach ( $sets as $style => $set ) {
				$counts[ $item ][ $style ] = [ self::ready( $set, $have[ $style ][ $item ] ?? [] ), count( $set ) ];
				if ( in_array( $style, $chosen, true ) ) {
					$total[0] += $counts[ $item ][ $style ][0];
					$total[1] += $counts[ $item ][ $style ][1];
				}
			}
		}
		$busy   = SetJob::waits();
		$status = $this->plugin->scheduler()->status( Scheduler::H_SETS );
		$error  = 'error' === ( $status['status'] ?? '' ) ? (string) $status['message'] : '';

		echo '<div class="opl-card"' . ( $busy ? ' data-opl-refresh="30"' : '' ) . '><h2>Bộ ảnh ghép sẵn</h2><p>Bộ ảnh nằm trong kho riêng trên Cloudflare. Mỗi sản phẩm, mỗi mẫu đều có đủ ảnh đại diện, ảnh ghép ba góc và khung mỏng cho từng ảnh. Khi đổi mẫu ở <a href="' . esc_url( CatalogDecor::url() ) . '">Đổi ảnh sản phẩm</a>, plugin lấy ảnh từ kho đưa lên Shopee hoặc website. Kho trục trặc thì plugin tự ghép tại chỗ, việc đổi ảnh vẫn chạy.</p>';
		if ( '' !== $error ) {
			echo '<div class="notice notice-error inline"><p>Lần cất gần nhất bị dừng: ' . esc_html( $error ) . '</p></div>';
		}
		$now = $busy ? Html::badge( 'Đang cất ở nền', 'info' ) : ( $chosen ? Html::badge( 'Đủ', 'ok' ) . ' xong lúc ' . Html::date( $state['at'] ) . '. Mỗi ngày tự thêm sản phẩm mới và ảnh vừa đổi.' : Html::badge( 'Chưa chạy', 'muted' ) );
		Html::kv(
			[
				'Kho'        => '<strong>' . esc_html( $this->config->bucket() ) . '</strong> <span class="opl-muted">nối được lúc ' . Html::date( $this->config->checked_at() ) . '</span>',
				'Đã cất'     => '<strong>' . number_format_i18n( $total[0] ) . ' trên ' . number_format_i18n( $total[1] ) . ' ảnh</strong>' . ( $bytes ? ', ' . esc_html( (string) size_format( $bytes, 1 ) ) : '' ) . '. <span class="opl-muted">Cloudflare cho 10 GB miễn phí mỗi tháng, tính chung cả tài khoản.</span>',
				'Nặng nhất'  => $most ? '<strong>' . esc_html( (string) size_format( $most, 1 ) ) . '</strong> một ảnh. <span class="opl-muted">Plugin giữ mọi ảnh dưới 2 MB.</span>' : '—',
				'Tình trạng' => $now,
			]
		);
		Html::form_start( 'opl_shopee_decor_sets', 'opl-decor__sets' );
		echo '<p><strong>Mẫu muốn có sẵn:</strong> ';
		foreach ( $styles as $id => $style ) {
			echo '<label><input type="checkbox" name="styles[]" value="' . esc_attr( $id ) . '"' . checked( ! $chosen || in_array( $id, $chosen, true ), true, false ) . '> ' . esc_html( $style['name'] ) . '</label> ';
		}
		echo '</p><p class="opl-actions"><button type="submit" class="button button-primary" name="go" value="start">' . ( $chosen ? 'Kiểm tra và cất phần còn thiếu' : 'Ghép và cất vào kho' ) . '</button> ';
		echo $chosen ? '<button type="submit" class="button" name="go" value="stop">Dừng, không cất thêm</button>' : '';
		echo '</p></form>';
		if ( $state['failed'] ) {
			echo '<details><summary>' . count( $state['failed'] ) . ' ảnh chưa ghép được</summary><ul class="opl-issues">';
			foreach ( $state['failed'] as $why ) {
				echo '<li>' . esc_html( $why ) . '</li>';
			}
			echo '</ul></details>';
		}
		echo '</div>';

		if ( $shown ) {
			$this->table( $rows, $shown, $counts );
		}
		$this->banners( $have );
		echo '<details class="opl-card"><summary><strong>Kết nối Cloudflare R2</strong></summary>';
		$this->form();
		echo '</details>';
	}

	/**
	 * @param array<int,array<string,mixed>>                 $rows   DecorRows::every().
	 * @param string[]                                       $styles Styles.
	 * @param array<int,array<string,array{0:int,1:int}>> $counts Listing or product => style => ready and needed.
	 */
	private function table( array $rows, array $styles, array $counts ): void {
		echo '<div class="opl-card"><h2>Từng sản phẩm</h2><table class="widefat striped opl-sets"><thead><tr><th>Sản phẩm</th>';
		foreach ( $styles as $style ) {
			echo '<th>' . esc_html( $this->decor->frames->name( $style ) ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$left = 0;
		foreach ( $rows as $item => $row ) {
			if ( ! isset( $counts[ $item ] ) ) {
				++$left;
				continue;
			}
			$more = count( $row['products'] ) - 1;
			echo '<tr><td><strong>' . esc_html( $row['products'][0]['name'] ) . '</strong>' . ( $more || ! empty( $row['web'] ) ? '<br><small class="opl-muted">' . esc_html( $more ? 'bài Shopee bán chung ' . ( $more + 1 ) . ' sản phẩm website' : 'dùng riêng cho website' ) . '</small>' : '' ) . '</td>';
			foreach ( $styles as $style ) {
				[ $ready, $need ] = $counts[ $item ][ $style ] ?? [ 0, 0 ];
				$url              = CatalogDecor::url(
					[
						'part'  => 'sets',
						'item'  => (int) $item,
						'style' => $style,
					]
				);
				echo '<td data-label="' . esc_attr( $this->decor->frames->name( $style ) ) . '">' . ( $need ? '<a href="' . esc_url( $url ) . '">' . wp_kses_post( Html::badge( $ready . '/' . $need . ' ảnh', $ready === $need ? 'ok' : ( $ready ? 'warn' : 'muted' ) ) ) . '</a>' : '—' ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		if ( $left ) {
			echo '<p>' . (int) $left . ' sản phẩm chưa có bộ ảnh vì trên website chưa có ảnh nào đủ lớn.</p>';
		}
		echo '</div>';
	}

	/**
	 * @param string $url Link to a file in the bucket.
	 */
	private static function thumb( string $url, string $what ): void {
		echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $what ) . '" loading="lazy" referrerpolicy="no-referrer"></a>';
	}

	/**
	 * Every banner that was downloaded once.
	 *
	 * @param array<string,array<int,array<string,array<string,mixed>>>> $have SetStore::all().
	 */
	private function banners( array $have ): void {
		$list = [];
		foreach ( $have as $style => $items ) {
			foreach ( $items[0] ?? [] as $slot => $file ) {
				$list[] = [ $this->decor->frames->name( (string) $style ) . ', ' . mb_strtolower( Frames::KINDS[ strtok( (string) $slot, '-' ) ] ?? '' ), $file ];
			}
		}
		echo '<div class="opl-card"><h2>Ảnh bìa và banner</h2>';
		if ( ! $list ) {
			echo '<p>Ảnh bìa và banner tải về ở <a href="' . esc_url( CatalogDecor::url( [ 'part' => 'cover' ] ) ) . '">Ảnh bìa gian hàng</a> cũng được cất vào đây.</p></div>';
			return;
		}
		echo '<ul class="opl-deco-grid opl-deco-grid--wide">';
		foreach ( $list as [ $what, $file ] ) {
			echo '<li>';
			self::thumb( $this->sets->link( $file['path'] ), $what );
			echo '<small>' . esc_html( $what ) . ' · ' . wp_kses_post( Html::date( $file['at'] ) ) . '</small></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * One set.
	 *
	 * @param array<string,mixed> $row DecorRows row.
	 */
	private function one( int $item, array $row, string $style ): void {
		$set  = $row['photos'] ? $this->decor->set( $row, $style ) : [];
		$have = SetStore::all()[ $style ][ $item ] ?? [];
		echo '<p><a href="' . esc_url( CatalogDecor::url( [ 'part' => 'sets' ] ) ) . '">← Kho ảnh R2</a></p><div class="opl-card"><h2>' . esc_html( $row['products'][0]['name'] ) . '</h2>';
		echo '<p>Mẫu <strong>' . esc_html( $this->decor->frames->name( $style ) ) . '</strong>, có sẵn ' . (int) self::ready( $set, $have ) . ' trên ' . count( $set ) . ' ảnh. Bấm vào ảnh để mở cỡ thật. Liên kết tự hết hạn sau một giờ.</p>';
		echo '<p class="opl-actions"><a class="button button-primary" href="' . esc_url( CatalogDecor::item_url( $item, [ 'style' => $style ] ) ) . '">Dùng bộ này cho Shopee, website</a></p><ul class="opl-deco-grid">';
		foreach ( $set as $slot => $spec ) {
			$what = Frames::KINDS[ $spec['kind'] ];
			echo '<li>';
			$file = $have[ $slot ] ?? null;
			if ( $file && $file['key'] === $spec['key'] ) {
				self::thumb( $this->sets->link( $file['path'] ), $what );
			} else {
				echo '<span class="opl-deco-grid__none">chưa cất</span>';
				$file = null;
			}
			echo '<small>' . esc_html( $what . ( $file ? ' · ' . size_format( $file['bytes'], 1 ) : '' ) ) . '</small></li>';
		}
		echo '</ul></div>';
	}
}
