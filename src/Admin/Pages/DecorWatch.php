<?php
/**
 * "Theo dõi mẫu" part of the "Trang trí" tab: the style each side should have, which products do not have it yet, and
 * what runs by itself when a new product or photo arrives.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Ai\PhotoReader;
use Opalina\ShopeeSync\Canva\CanvaConfig;
use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\Redrawn;
use Opalina\ShopeeSync\Catalog\Decor\SetJob;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class DecorWatch {

	/** Lọc theo ảnh còn phải xử lý, ngoài StyleWatch::STATES. */
	const PHOTOS = 'photos';

	/** @var Plugin */
	private $plugin;

	/** @var DecorRows */
	private $decor;

	public function __construct( Plugin $plugin, DecorRows $decor ) {
		$this->plugin = $plugin;
		$this->decor  = $decor;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows    DecorRows::every().
	 * @param int[]                          $busy    Rows that are being changed now.
	 * @param string                         $usual   Style most products have, proposed when none was chosen.
	 * @param int                            $shop_id Shop.
	 */
	public function render( array $rows, array $busy, string $usual, int $shop_id ): void {
		$goals  = $this->decor->config->goals( $this->decor->frames );
		$chosen = array_filter( $goals );
		$board  = StyleWatch::board( $this->decor, $rows, $goals, $busy );
		$counts = StyleWatch::counts( $board );
		if ( $chosen && ! $busy ) {
			StyleWatch::note( $counts, Redrawn::counts( Redrawn::board( $this->decor, $rows ) ) );
		}
		$this->goals( $goals, $usual );
		if ( $chosen ) {
			$this->summary( $counts, $goals );
			$this->table( $rows, $board, $goals, $shop_id );
		}
		$this->flow( $rows );
	}

	/**
	 * @param array{shopee:string,woo:string} $goals DecorConfig::goals().
	 */
	private function goals( array $goals, string $usual ): void {
		$chosen = (bool) array_filter( $goals );
		echo '<div class="opl-card"><h2>Mẫu đang theo</h2><p>Chọn mẫu mà mỗi bên phải theo. Mỗi ngày, và sau mỗi lần lưu sản phẩm, plugin so từng sản phẩm với mẫu này rồi báo sản phẩm nào còn thiếu. Bài đã theo mẫu mà mẫu được vẽ lại thì xem ở <a href="' . esc_url( CatalogDecor::url( [ 'part' => 'renew' ] ) ) . '">Cập nhật mẫu</a>, không cần chọn gì ở đây. <strong>Plugin chỉ báo và chuẩn bị ảnh sẵn. Ảnh đang đăng chỉ đổi khi bấm nút.</strong></p>';
		Html::form_start( 'opl_shopee_decor_goals', 'opl-filter' );
		foreach ( StyleWatch::SIDES as $side => $label ) {
			echo '<label>' . esc_html( $label ) . ' <select name="goals[' . esc_attr( $side ) . ']"><option value="">Không theo dõi</option>';
			foreach ( $this->decor->frames->styles() as $id => $style ) {
				echo '<option value="' . esc_attr( $id ) . '"' . selected( $chosen ? $goals[ $side ] : $usual, $id, false ) . '>' . esc_html( $style['name'] ) . '</option>';
			}
			echo '</select></label> ';
		}
		echo '<label title="Ảnh phải qua bước kiểm cỡ, logo, nền trắng và được chủ shop duyệt"><input type="checkbox" name="strict" value="1"' . checked( $this->decor->config->strict(), true, false ) . '> <strong>Chỉ nhận ảnh theo chuẩn</strong></label> ';
		echo '<button type="submit" class="button' . ( $chosen ? '' : ' button-primary' ) . '">' . ( $chosen ? 'Lưu' : 'Bắt đầu theo dõi' ) . '</button></form><p class="description"><strong>Chỉ nhận ảnh theo chuẩn</strong>: hai sàn chỉ dùng Bộ 9 Ảnh đã duyệt. Bot Telegram và content.opalina.vn không thay được ảnh đã duyệt, và không công khai được sản phẩm mới khi chưa có bộ ảnh. Tắt thì plugin lại tự ghép ảnh như trước 0.49.0.</p></div>';
	}

	/**
	 * @param array<string,array<string,int>> $counts StyleWatch::counts().
	 * @param array<string,string>            $goals  Side => style.
	 */
	private function summary( array $counts, array $goals ): void {
		$todo = StyleWatch::todo( $counts );
		echo '<div class="opl-card"><h2>Tình hình</h2><table class="widefat striped opl-sets"><thead><tr><th>Bên</th><th>Mẫu</th>';
		foreach ( StyleWatch::STATES as $state => [ $label, , $hint ] ) {
			echo StyleWatch::BUSY === $state ? '' : '<th title="' . esc_attr( $hint ) . '">' . esc_html( $label ) . '</th>';
		}
		echo '<th>Việc cần làm</th></tr></thead><tbody>';
		foreach ( $counts as $side => $states ) {
			echo '<tr><td data-label="Bên"><strong>' . esc_html( StyleWatch::SIDES[ $side ] ) . '</strong></td><td data-label="Mẫu">' . esc_html( $this->decor->frames->name( $goals[ $side ] ) ) . '</td>';
			foreach ( StyleWatch::STATES as $state => [ $label ] ) {
				echo StyleWatch::BUSY === $state ? '' : '<td data-label="' . esc_attr( $label ) . '">' . (int) $states[ $state ] . '</td>';
			}
			echo '<td data-label="Việc cần làm">';
			if ( $states[ StyleWatch::BUSY ] ) {
				echo wp_kses_post( Html::badge( 'Đang đổi ' . $states[ StyleWatch::BUSY ] . ' sản phẩm ở nền', 'info' ) ) . ' ';
			}
			if ( $todo[ $side ] ) {
				echo '<a class="button button-primary" href="' . esc_url( $this->preview( (string) $side, $goals[ $side ], 'todo' ) ) . '">Xem trước rồi đổi ' . (int) $todo[ $side ] . ' sản phẩm</a> ';
			} elseif ( ! $states[ StyleWatch::BUSY ] && ! $states[ StyleWatch::LOOK ] ) {
				echo wp_kses_post( Html::badge( 'Không có việc nào', 'ok' ) );
			}
			if ( $states[ StyleWatch::LOOK ] ) {
				echo '<a class="button" href="' . esc_url( $this->preview( (string) $side, $goals[ $side ], 'skip' ) ) . '">Xem riêng ' . (int) $states[ StyleWatch::LOOK ] . ' sản phẩm</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p class="description">Nút mở trang Đổi ảnh sản phẩm, cho thấy từng sản phẩm trước và sau khi đổi. Bấm thêm một lần ở đó là đổi hết.</p></div>';
	}

	/** The list where these products are changed. */
	private function preview( string $side, string $style, string $show ): string {
		return CatalogDecor::url(
			[
				'style' => $style,
				'to'    => $side,
				'show'  => $show,
			]
		);
	}

	/**
	 * @param array<int,array<string,mixed>>                          $rows  DecorRows::every().
	 * @param array<int,array<string,array{state:string,why:string}>> $board StyleWatch::board().
	 * @param array{shopee:string,woo:string}                       $goals DecorConfig::goals().
	 */
	private function table( array $rows, array $board, array $goals, int $shop_id ): void {
		$options = [
			''               => 'Tất cả',
			StyleWatch::NEW  => 'Chưa theo mẫu',
			StyleWatch::OLD  => 'Cần cập nhật',
			StyleWatch::LOOK => 'Phải xem riêng',
			self::PHOTOS     => 'Có ảnh chưa xử lý xong',
			StyleWatch::OK   => 'Đúng mẫu',
		];
		$found   = [];
		foreach ( array_keys( $options ) as $key ) {
			$found[ $key ]    = array_filter(
				$rows,
				function ( array $row, int $id ) use ( $board, $key ): bool {
					return '' === $key || ( self::PHOTOS === $key ? (bool) $this->photos( $row ) : in_array( $key, array_column( $board[ $id ], 'state' ), true ) );
				},
				ARRAY_FILTER_USE_BOTH
			);
			$options[ $key ] .= ' (' . count( $found[ $key ] ) . ')';
		}
		$show   = CatalogPage::param( 'show' );
		$show   = isset( $options[ $show ] ) ? $show : '';
		$search = CatalogPage::param( 's' );
		$list   = CatalogPage::slice( CatalogDecor::filter( $found[ $show ], '', $search ) );
		echo '<div class="opl-card"><h2>Từng sản phẩm</h2>';
		CatalogPage::filter_bar( CatalogDecor::VIEW, 'show', $options, $show, $search, [ 'part' => 'watch' ] );
		CatalogPage::top_pager( $list );
		echo '<table class="widefat striped opl-catalog opl-watch"><thead><tr><th>Sản phẩm</th><th>Ảnh gốc</th>';
		foreach ( array_filter( $goals ) as $side => $style ) {
			echo '<th>' . esc_html( StyleWatch::SIDES[ $side ] ) . '</th>';
		}
		echo '<th>Chỉnh</th></tr></thead><tbody>';
		ProductLinks::prime( array_merge( [], ...array_map( [ self::class, 'product_ids' ], $list['rows'] ) ) );
		foreach ( $list['rows'] as $id => $row ) {
			$this->row( (int) $id, $row, $board[ $id ], array_filter( $goals ), $shop_id );
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="5">Không có sản phẩm nào khớp bộ lọc.</td></tr>';
		}
		echo '</tbody></table><div class="tablenav">';
		CatalogPage::pager( $list );
		echo '</div></div>';
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @return int[]
	 */
	private static function product_ids( array $row ): array {
		return array_column( $row['products'], 'id' );
	}

	/**
	 * @param array<string,mixed>                          $row   One of DecorRows::every().
	 * @param array<string,array{state:string,why:string}> $about Its place in StyleWatch::board().
	 * @param array<string,string>                         $goals Side => style.
	 */
	private function row( int $id, array $row, array $about, array $goals, int $shop_id ): void {
		echo '<tr><td><strong>' . esc_html( $row['products'][0]['name'] ) . '</strong>' . wp_kses_post( ProductLinks::both( $shop_id, (int) $row['item']['id'], self::product_ids( $row ), $row['item']['status'] ) ) . '</td><td data-label="Ảnh gốc">' . count( $row['photos'] ) . ' ảnh<ul class="opl-issues">';
		$left = $this->photos( $row );
		foreach ( $left ? $left : [ [ 'Đã xử lý xong', 'ok' ] ] as [ $text, $tone ] ) {
			echo '<li>' . wp_kses_post( Html::badge( $row['photos'] ? $text : 'Chưa có ảnh', $row['photos'] ? $tone : 'bad' ) ) . '</li>';
		}
		echo '</ul></td>';
		$edit = '';
		foreach ( $goals as $side => $style ) {
			$one = $about[ $side ] ?? null;
			echo '<td data-label="' . esc_attr( StyleWatch::SIDES[ $side ] ) . '">';
			if ( $one ) {
				[ $label, $tone ] = StyleWatch::STATES[ $one['state'] ];
				echo wp_kses_post( Html::badge( $label, $tone ) ) . ( '' !== $one['why'] ? '<br><small class="opl-muted">' . esc_html( $one['why'] ) . '</small>' : '' );
				if ( StyleWatch::NEW === $one['state'] && '' !== $row['using'][ $side ] ) {
					echo '<br><small class="opl-muted">đang dùng ' . esc_html( $this->decor->frames->name( $row['using'][ $side ] ) ) . '</small>';
				}
				$edit = '' === $edit || StyleWatch::OK !== $one['state'] ? CatalogDecor::item_url(
					$id,
					[
						'style' => $style,
						'to'    => (string) $side,
					]
				) : $edit;
			} else {
				echo '<small class="opl-muted">' . ( 'shopee' === $side ? ( $row['item']['id'] ? 'Bán chung một bài Shopee với sản phẩm khác' : 'Chưa có bài Shopee' ) : 'Xem ở dòng riêng của từng sản phẩm' ) . '</small>';
			}
			echo '</td>';
		}
		echo '<td class="opl-todo">' . ( '' !== $edit ? '<a class="button" href="' . esc_url( $edit ) . '">Chỉnh ảnh</a>' : '' ) . '</td></tr>';
	}

	/**
	 * What is left to do with the photos of one product.
	 *
	 * @param array<string,mixed> $row One of DecorRows::every().
	 * @return array<int,array{0:string,1:string}> Words and tone, [] = nothing.
	 */
	private function photos( array $row ): array {
		$out = [];
		foreach ( [
			[ count( array_filter( $row['photos'], [ $this, 'waits' ] ) ), ' ảnh tách nền chờ duyệt', 'warn' ],
			[ count( array_merge( [], ...array_values( PhotoJob::unread( [ $row ] ) ) ) ), ' ảnh AI chưa xem', 'info' ],
			[ count( PhotoJob::uncut( $this->decor, [ $row ] ) ), ' ảnh chưa tách nền', 'info' ],
		] as [ $count, $text, $tone ] ) {
			if ( $count ) {
				$out[] = [ $count . $text, $tone ];
			}
		}
		return $out;
	}

	private function waits( int $photo ): bool {
		return isset( $this->decor->cuts->waiting( $photo )['path'] );
	}

	/**
	 * What happens to a new product, step by step, when only pictures are taken that meet the standard.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 */
	private function standard( array $rows ): void {
		$lack  = count( ReadySet::missing( $rows ) );
		$hand  = [ 'Người làm', 'info' ];
		$self  = [ 'Tự kiểm', 'ok' ];
		$press = [ 'Cần bấm nút', 'info' ];
		$ready = '<a href="' . esc_url( CatalogDecor::url( [ 'part' => 'ready' ] ) ) . '">Bộ ảnh đã duyệt</a>';
		self::steps(
			'Khi có sản phẩm mới',
			[
				[ 'Gửi ảnh chụp thật và thông tin món hàng', $hand, 'Gửi qua bot Telegram hoặc content.opalina.vn như mọi khi. Website lưu thành <strong>bản nháp</strong>, khách chưa thấy.' ],
				[ 'Dựng đủ chín tấm theo mẫu chuẩn', $hand, 'AI chỉ làm phần ảnh món hàng. Logo, chữ, thước đo, tấm gói quà và bảo hành dùng mẫu có sẵn, nên đổi AI khác thì bố cục vẫn vậy.' ],
				[ 'Chủ shop xem và duyệt bằng mắt', $hand, 'Bóng, độ sáng của bạc, số chấu, màu đá: máy không chấm thay được.' ],
				[ 'Tải lên kho, plugin kiểm từng tấm', $self, 'Ở ' . $ready . '. Tấm sai cỡ, sai logo hoặc không phải nền trắng thì không nhận, và nói rõ tấm nào.' ],
				[ 'Đưa bộ ảnh lên website', $press, $lack ? '<strong>' . $lack . ' sản phẩm chưa có bộ ảnh</strong>, xem ở ' . $ready . '.' : 'Mọi sản phẩm đều đã có bộ ảnh.' ],
				[ 'Công khai sản phẩm', $self, 'Bấm Đăng lại ở bot, hoặc Đăng trong WordPress. Đăng từ bot hay content.opalina.vn mà chưa có bộ ảnh thì website giữ ở bản nháp.' ],
				[ 'Tạo bài Shopee từ sản phẩm đó', $press, 'Ảnh lấy đúng từ website. Chưa có bộ ảnh thì bản nháp báo lỗi, chưa gửi được.' ],
			]
		);
	}

	/**
	 * @param array<int,array{0:string,1:array{0:string,1:string},2:string}> $steps Name, badge, and how it stands.
	 */
	private static function steps( string $title, array $steps ): void {
		echo '<div class="opl-card"><h2>' . esc_html( $title ) . '</h2><table class="widefat striped opl-sets"><thead><tr><th>Bước</th><th>Cách chạy</th><th>Hiện giờ</th></tr></thead><tbody>';
		foreach ( $steps as $i => [ $name, $badge, $now ] ) {
			echo '<tr><td data-label="Bước">' . (int) ( $i + 1 ) . '. ' . esc_html( $name ) . '</td><td data-label="Cách chạy">' . wp_kses_post( Html::badge( $badge[0], $badge[1] ) ) . '</td><td data-label="Hiện giờ">' . wp_kses_post( $now ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * What happens to a new product or photo, step by step, and which steps are turned on.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 */
	public function flow( array $rows ): void {
		if ( $this->decor->config->strict() ) {
			$this->standard( $rows );
			return;
		}
		$canva   = new CanvaConfig();
		$sets    = SetJob::state();
		$ai      = PhotoReader::ready( $this->plugin->ai() );
		$auto    = $canva->auto();
		$on      = StyleWatch::on();
		$photos  = array_unique( array_merge( [], ...array_column( $rows, 'photos' ) ) );
		$waiting = count( array_filter( $photos, [ $this, 'waits' ] ) );
		$unread  = count( array_merge( [], ...array_values( PhotoJob::unread( $rows ) ) ) );
		$uncut   = count( PhotoJob::uncut( $this->decor, $rows ) );
		$last    = (int) ( $this->plugin->scheduler()->status( Scheduler::H_PHOTOS )['last_run'] ?? 0 );
		$styles  = count( array_intersect( $sets['styles'], array_keys( $this->decor->frames->styles() ) ) );
		$self    = [ 'Tự chạy', 'ok' ];
		$off     = [ 'Đang tắt', 'muted' ];
		$cuts    = '<a href="' . esc_url( CatalogDecor::url( [ 'part' => 'cuts' ] ) ) . '">Ảnh tách nền</a>';
		$steps   = [
			[ 'Thấy ảnh mới', $auto || $on ? $self : $off, 'Khoảng 10 phút sau khi lưu sản phẩm trên website, và quét lại mỗi ngày.' . ( $last ? ' Lần gần nhất ' . Html::date( $last ) . '.' : '' ) ],
			[ 'AI xem ảnh là gì, món hàng nằm ở đâu', $auto && $ai ? $self : $off, $unread ? '<strong>Còn ' . $unread . ' ảnh chưa xem.</strong>' . ( $auto && $ai ? '' : ' Bật "Tự xử lý ảnh mới" hoặc bấm nút ở ' . $cuts . '.' ) : 'Đã xem hết ảnh.' ],
			[ 'Canva tách nền ảnh chụp riêng món hàng', $auto && $canva->connected() ? $self : $off, $uncut ? '<strong>Còn ' . $uncut . ' ảnh chưa tách.</strong>' . ( $auto && $canva->connected() ? '' : ' Bật "Tự xử lý ảnh mới" hoặc bấm nút ở ' . $cuts . '.' ) : ( $unread ? 'AI xem xong mới biết còn ảnh nào phải tách.' : 'Không còn ảnh nào phải tách.' ) ],
			[ 'Duyệt ảnh đã tách nền', $waiting ? [ 'Chờ duyệt', 'warn' ] : [ 'Cần bấm nút', 'info' ], $waiting ? '<strong>' . $waiting . ' ảnh đang chờ</strong> ở ' . $cuts . '.' : 'Không có ảnh nào chờ.' ],
			[ 'Ghép sẵn theo từng mẫu, cất vào kho R2', $sets['styles'] && ( new SetStore() )->ready() ? $self : $off, $sets['styles'] ? 'Đang giữ sẵn ' . $styles . ' trên ' . count( $this->decor->frames->styles() ) . ' mẫu trong Kho mẫu. ' . ( $sets['done'] ? 'Đủ, xong lúc ' . Html::date( $sets['at'] ) . '.' : 'Đang cất thêm ở nền.' ) : 'Chọn mẫu muốn có sẵn ở <a href="' . esc_url( CatalogDecor::url( [ 'part' => 'sets' ] ) ) . '">Kho ảnh R2</a>.' ],
			[ 'So từng sản phẩm với mẫu đang theo', $on ? $self : $off, $on ? 'Số sản phẩm còn thiếu hiện ở tên tab Trang trí và ở menu.' : 'Chọn mẫu ở <a href="' . esc_url( CatalogDecor::url( [ 'part' => 'watch' ] ) ) . '">Theo dõi mẫu</a>.' ],
			[ 'Đổi ảnh đang đăng trên Shopee và website', [ 'Cần bấm nút', 'info' ], 'Xem trước, rồi bấm một lần cho mọi sản phẩm còn thiếu.' ],
		];
		self::steps( 'Khi có sản phẩm hoặc ảnh mới', $steps );
	}
}
