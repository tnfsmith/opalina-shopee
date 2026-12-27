<?php
/**
 * "Kho ảnh R2" part of the "Trang trí" tab: fill the private buckets of Cloudflare R2 with ready-made sets, look at what
 * is there. The buckets themselves are set up on the settings page. Pictures go from Cloudflare straight to the owner's browser, not through the website.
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
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class DecorSets {

	/** @var Plugin */
	private $plugin;

	/** @var DecorRows */
	private $decor;

	/** @var R2Stores */
	private $stores;

	/** @var SetStore */
	private $sets;

	public function __construct( Plugin $plugin, DecorRows $decor ) {
		$this->plugin = $plugin;
		$this->decor  = $decor;
		$this->stores = new R2Stores();
		$this->sets   = new SetStore();
	}

	/**
	 * @param array<int,array<string,mixed>> $rows  DecorRows::every().
	 * @param int                            $item  Listing or product whose set is shown, 0 = all of them.
	 * @param string                         $style Style of that set.
	 */
	public function render( array $rows, int $item, string $style ): void {
		if ( ! $this->sets->ready() ) {
			echo '<div class="opl-card"><h2>Nối với Cloudflare R2</h2><p>Plugin ghép sẵn mọi bộ ảnh rồi cất vào một kho riêng trên Cloudflare. Khi đổi mẫu cho Shopee hay website, plugin lấy ảnh có sẵn từ kho, nên máy chủ website không phải ghép lại và không phải chứa các mẫu chưa dùng.</p><p><a class="button button-primary" href="' . esc_url( StoresSettings::url() ) . '">Nối kho ở Shopee Sync → Cài đặt → Kho ảnh R2</a></p></div>';
			return;
		}
		if ( $item && isset( $rows[ $item ] ) && Frames::PLAIN !== $style ) {
			$this->one( $item, $rows[ $item ], $style );
			return;
		}
		$this->overview( $rows );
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
		$files  = [ 0, 0, 0 ]; // Đang dùng, ảnh bìa, tất cả.
		$bytes  = 0;
		$most   = 0;
		foreach ( $have as $items ) {
			$files[1] += count( $items[0] ?? [] );
			foreach ( $items as $slots ) {
				$files[2] += count( $slots );

				$sizes  = array_column( $slots, 'bytes' );
				$bytes += array_sum( $sizes );
				$most   = max( $most, 0, ...$sizes );
			}
		}
		foreach ( $wanted as $item => $sets ) {
			foreach ( $sets as $style => $set ) {
				$counts[ $item ][ $style ] = [ self::ready( $set, $have[ $style ][ $item ] ?? [] ), count( $set ) ];

				$files[0] += $counts[ $item ][ $style ][0];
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
				'Kho'        => $this->where( $have ) . ' <a href="' . esc_url( StoresSettings::url() ) . '">Thêm kho, đổi khóa, kiểm kê</a>',
				'Đã cất'     => '<strong>' . number_format_i18n( $total[0] ) . ' trên ' . number_format_i18n( $total[1] ) . ' ảnh</strong>' . ( $bytes ? ', ' . esc_html( (string) size_format( $bytes, 1 ) ) : '' ) . '. <span class="opl-muted">Cloudflare cho 10 GB miễn phí mỗi tháng, tính chung cả tài khoản.</span>',
				'Trong kho'  => $this->inside( $files ),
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
	}

	/**
	 * What the pictures in the buckets are: old ones stay, the plugin deletes no file.
	 *
	 * @param int[] $files In use, banners, all of them.
	 */
	private function inside( array $files ): string {
		$old = max( 0, $files[2] - $files[1] - $files[0] );
		$out = [ number_format_i18n( $files[0] ) . ' ảnh đang dùng' ];
		if ( $files[1] ) {
			$out[] = number_format_i18n( $files[1] ) . ' ảnh bìa và banner';
		}
		if ( $old ) {
			$out[] = number_format_i18n( $old ) . ' ảnh của cách ghép trước, không còn dùng';
		}
		return esc_html( implode( ', ', $out ) ) . '.' . ( $old ? ' <span class="opl-muted">Ảnh cũ vẫn nằm trong kho vì plugin không xóa tệp nào.</span>' : '' );
	}

	/**
	 * How many pictures each bucket holds.
	 *
	 * @param array<string,array<int,array<string,array<string,mixed>>>> $have SetStore::all().
	 */
	private function where( array $have ): string {
		$files = [];
		foreach ( $have as $items ) {
			foreach ( $items as $slots ) {
				$files = array_merge( $files, array_column( $slots, 'store' ) );
			}
		}
		$files = array_count_values( $files );
		$out   = [];
		foreach ( $this->stores->all() as $id => $store ) {
			$out[] = '<strong>' . esc_html( $store['name'] ) . '</strong> <span class="opl-muted">' . esc_html( number_format_i18n( $files[ $id ] ?? 0 ) ) . ' ảnh' . ( $store['ok'] ? '' : ', lần thử gần nhất không nối được' ) . '</span>';
		}
		return implode( ' · ', $out ) . '.';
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
			self::thumb( $this->sets->link( $file ), $what );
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
				self::thumb( $this->sets->link( $file ), $what );
			} else {
				echo '<span class="opl-deco-grid__none">chưa cất</span>';
				$file = null;
			}
			echo '<small>' . esc_html( $what . ( $file ? ' · ' . size_format( $file['bytes'], 1 ) : '' ) ) . '</small></li>';
		}
		echo '</ul></div>';
	}
}
