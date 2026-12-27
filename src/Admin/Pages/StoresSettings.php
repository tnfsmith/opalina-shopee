<?php
/**
 * "Kho ảnh R2" tab of the settings: the private buckets of Cloudflare R2, how new files are spread over them, whether
 * everything is still there, and moving a bucket to another one.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Catalog\Decor\Originals;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Storage\R2Stores;

defined( 'ABSPATH' ) || exit;

final class StoresSettings {

	/** @var R2Stores */
	private $stores;

	/** @var array<string,array<string,array{files:int,bytes:int}>> StoreFiles::counts(). */
	private $counts;

	public function __construct() {
		$this->stores = new R2Stores();
		$this->counts = $this->stores->all() ? StoreFiles::counts() : [];
	}

	public static function url( string $anchor = '' ): string {
		return SettingsPage::tab_url( SettingsPage::R2 ) . ( '' !== $anchor ? '#' . $anchor : '' );
	}

	public function render(): void {
		$all    = $this->stores->all();
		$moving = StoreFiles::moving();
		echo '<div class="opl-card"' . ( $moving ? ' data-opl-refresh="20"' : '' ) . '><h2>Kho ảnh trên Cloudflare R2</h2><p>Ảnh ghép sẵn, ảnh tách nền và bản gốc nằm trong các kho riêng tư này, không nằm trên máy chủ website. Mỗi tệp được ghi nhớ đang ở kho nào, nên thêm kho hay đổi cách chia thì ảnh cũ vẫn mở được. Plugin không có lệnh xóa tệp nào trong kho. Xem từng ảnh ở <a href="' . esc_url( CatalogDecor::url( [ 'part' => 'sets' ] ) ) . '">Ghép 2 sàn → Trang trí → Kho ảnh R2</a>.</p>';
		if ( ! $all ) {
			echo '<p>' . wp_kses_post( Html::badge( 'Chưa có kho nào', 'warn' ) ) . ' Chưa nối thì plugin vẫn ghép ảnh tại chỗ như thường.</p></div>';
			$this->add( true );
			return;
		}
		if ( $moving ) {
			$left = 0;
			foreach ( $this->counts[ $moving['from'] ] ?? [] as $count ) {
				$left += $count['files'];
			}
			echo '<div class="notice notice-info inline"><p><strong>Đang chuyển ảnh từ ' . esc_html( $this->stores->name( $moving['from'] ) ) . ' sang ' . esc_html( $this->stores->name( $moving['to'] ) ) . '</strong>, còn ' . esc_html( number_format_i18n( max( 0, $left - count( $moving['failed'] ) ) ) ) . ' tệp. Chạy ở nền, có thể đóng trang.</p></div>';
		}
		$this->table( $all );
		echo '</div>';
		$this->rules( $all );
		foreach ( $all as $id => $store ) {
			$this->one( $id, $store, $all );
		}
		$this->add( false );
	}

	/**
	 * @param array<string,array<string,mixed>> $all R2Stores::all().
	 */
	private function table( array $all ): void {
		$next = '';
		try {
			$next = $this->stores->pick( StoreFiles::bytes() );
		} catch ( \Opalina\ShopeeSync\Support\SyncException $e ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
		}
		echo '<table class="widefat striped opl-sets opl-stores"><thead><tr><th>Kho</th><th>Tình trạng</th><th>Đang chứa</th><th>Đã dùng</th><th>Kiểm kê gần nhất</th></tr></thead><tbody>';
		foreach ( $all as $id => $store ) {
			$what  = [];
			$bytes = 0;
			foreach ( StoreFiles::LABELS as $kind => $label ) {
				$count = $this->counts[ $id ][ $kind ] ?? null;
				if ( $count ) {
					$what[] = number_format_i18n( $count['files'] ) . ' ' . $label;
					$bytes += $count['bytes'];
				}
			}
			$audit = $store['audit'];
			$bytes = max( $bytes, (int) ( $audit['bytes'] ?? 0 ) );
			$part  = min( 100, $bytes / ( $store['full'] * R2Stores::GB ) * 100 );
			echo '<tr><td data-label="Kho"><a href="#opl-kho-' . esc_attr( $id ) . '"><strong>' . esc_html( $store['name'] ) . '</strong></a>' . ( $store['name'] !== $store['bucket'] ? '<br><small class="opl-muted">' . esc_html( $store['bucket'] ) . '</small>' : '' ) . '</td>';
			echo '<td data-label="Tình trạng">' . wp_kses_post( self::state( $store, $id === $next ) ) . '</td>';
			echo '<td data-label="Đang chứa">' . esc_html( $what ? implode( ', ', $what ) : 'chưa có gì' ) . '</td>';
			echo '<td data-label="Đã dùng"><span class="opl-meter" title="' . esc_attr( round( $part, 1 ) . '%' ) . '"><span style="width:' . esc_attr( (string) round( $part, 1 ) ) . '%"></span></span><small>' . esc_html( (string) size_format( $bytes, 1 ) . ' trên ' . $store['full'] . ' GB' ) . '</small></td>';
			echo '<td data-label="Kiểm kê gần nhất">' . ( $audit ? wp_kses_post( Html::date( $audit['at'] ) ) . '<br><small>' . esc_html( StoreFiles::said( $audit ) ) . '</small>' : '<span class="opl-muted">chưa lần nào</span>' ) . '</td></tr>';
		}
		echo '</tbody></table><p class="opl-muted">Cloudflare cho mỗi tài khoản 10 GB miễn phí mỗi tháng. Kho đạt mức đầy đã đặt thì plugin tự ghi sang kho kế tiếp. Mỗi tuần plugin tự kiểm kê một lần. Số ảnh ghép sẵn gồm cả ảnh của cách ghép trước, vì plugin không xóa tệp nào; bao nhiêu ảnh đang dùng xem ở Ghép 2 sàn → Trang trí → Kho ảnh R2.</p>';
	}

	/**
	 * @param array<string,mixed> $store One of R2Stores::all().
	 * @param bool                $next  The next new file goes here.
	 */
	private static function state( array $store, bool $next ): string {
		if ( ! $store['ok'] ) {
			return Html::badge( $store['since'] ? 'Lần thử gần nhất không nối được' : 'Chưa nối được', 'bad' );
		}
		return ( $next ? Html::badge( 'Đang nhận ảnh mới', 'ok' ) : Html::badge( $store['off'] ? 'Tạm dừng nhận ảnh mới' : 'Sẵn sàng', $store['off'] ? 'warn' : 'info' ) ) . ( '' !== $store['from'] ? '<br><small>nhận từ ' . esc_html( (string) wp_date( 'd/m/Y', (int) strtotime( $store['from'] . ' 12:00' ) ) ) . '</small>' : '' );
	}

	/**
	 * How new files are spread.
	 *
	 * @param array<string,array<string,mixed>> $all R2Stores::all().
	 */
	private function rules( array $all ): void {
		$one = 1 === count( $all );
		echo '<div class="opl-card" id="opl-chia"><h2>Cách cất ảnh mới</h2>' . ( $one ? '<p class="opl-muted">Đang có một kho nên ba cách dưới đây như nhau. Thêm kho thứ hai thì lựa chọn này mới có tác dụng.</p>' : '' );
		Html::form_start( 'opl_shopee_store_rule' );
		echo '<fieldset class="opl-choices"><legend class="screen-reader-text">Cách chia</legend>';
		foreach ( R2Stores::MODES as $mode => [ $label, $what ] ) {
			echo '<label><input type="radio" name="mode" value="' . esc_attr( $mode ) . '"' . checked( $this->stores->mode(), $mode, false ) . '> <strong>' . esc_html( $label ) . '</strong> <span>' . esc_html( $what ) . '</span></label>';
		}
		echo '</fieldset><table class="widefat striped opl-sets"><thead><tr><th>Kho, theo thứ tự dùng</th><th>Nhận ảnh mới</th><th>Mức đầy</th><th>Nhận từ ngày (cách "' . esc_html( R2Stores::MODES[ R2Stores::TIME ][0] ) . '")</th></tr></thead><tbody>';
		$i = 0;
		foreach ( $all as $id => $store ) {
			$name = 'stores[' . $id . ']';
			echo '<tr><td data-label="Kho">' . (int) ( ++$i ) . '. ' . esc_html( $store['name'] ) . ( 1 === $i ? ' ' . wp_kses_post( Html::badge( 'Kho chính', 'info' ) ) : '' ) . '</td>';
			echo '<td data-label="Nhận ảnh mới"><label><input type="checkbox" name="' . esc_attr( $name ) . '[on]" value="1"' . checked( ! $store['off'], true, false ) . '> Có nhận</label></td>';
			echo '<td data-label="Mức đầy"><input type="number" class="small-text" min="1" max="100000" name="' . esc_attr( $name ) . '[full]" value="' . (int) $store['full'] . '" aria-label="Mức đầy của ' . esc_attr( $store['name'] ) . '"> GB</td>';
			echo '<td data-label="Nhận từ ngày"><input type="date" name="' . esc_attr( $name ) . '[from]" value="' . esc_attr( $store['from'] ) . '" aria-label="Ngày bắt đầu của ' . esc_attr( $store['name'] ) . '"></td></tr>';
		}
		echo '</tbody></table>';
		$state = Originals::state();
		echo '<p><label><input type="checkbox" name="originals" value="1"' . checked( $this->stores->originals(), true, false ) . '> <strong>Cất thêm bản gốc</strong> ảnh và video của mọi sản phẩm website vào kho, để lỡ mất Thư viện thì vẫn còn. Mỗi sản phẩm một thư mục trong <code>' . esc_html( Originals::FOLDER ) . '/</code>.</label></p>';
		if ( $this->stores->originals() ) {
			echo '<p class="opl-muted">' . ( $state['done'] ? 'Đã cất ' . esc_html( number_format_i18n( $state['kept'] ) ) . ' trên ' . esc_html( number_format_i18n( $state['files'] ) ) . ' tệp gốc, xem lại lúc ' . wp_kses_post( Html::date( $state['at'] ) ) . '. Ảnh và video mới được thêm mỗi ngày.' : 'Đang cất bản gốc ở nền.' ) . '</p>';
			if ( $state['failed'] ) {
				echo '<ul class="opl-issues">';
				foreach ( $state['failed'] as $file => $why ) {
					echo '<li>Tệp #' . (int) $file . ': ' . esc_html( $why ) . '</li>';
				}
				echo '</ul>';
			}
		}
		submit_button( 'Lưu cách cất' );
		echo '</form></div>';
	}

	/**
	 * @param array<string,mixed>               $store One of R2Stores::all().
	 * @param array<string,array<string,mixed>> $all   All of them.
	 */
	private function one( string $id, array $store, array $all ): void {
		$files = 0;
		foreach ( $this->counts[ $id ] ?? [] as $count ) {
			$files += $count['files'];
		}
		$cuts  = $this->counts[ $id ][ StoreFiles::CUT ]['files'] ?? 0;
		$first = array_key_first( $all ) === $id;
		echo '<details class="opl-card" id="opl-kho-' . esc_attr( $id ) . '"' . ( $store['ok'] ? '' : ' open' ) . '><summary><strong>' . esc_html( $store['name'] ) . '</strong> ' . wp_kses_post( Html::badge( $store['ok'] ? 'Nối được' : 'Chưa nối được', $store['ok'] ? 'ok' : 'bad' ) ) . '</summary>';
		if ( ! $store['ok'] && $store['at'] ) {
			echo '<div class="notice notice-error inline"><p>Đã lưu khóa nhưng lần thử gần nhất chưa nối được kho <strong>' . esc_html( $store['bucket'] ) . '</strong>.' . ( $store['since'] ? ' Ảnh cũ trong kho vẫn được thử đọc, ảnh mới tạm ghi sang kho khác.' : '' ) . '</p></div>';
		}
		$this->form( $id, $store );

		Html::form_start( 'opl_shopee_store_do', 'opl-actions' );
		echo '<input type="hidden" name="store" value="' . esc_attr( $id ) . '"><button type="submit" class="button" name="go" value="check">Thử nối lại</button> ';
		if ( $store['since'] ) {
			echo '<button type="submit" class="button" name="go" value="audit">Kiểm kê</button> ';
		}
		if ( ! $first ) {
			echo '<button type="submit" class="button" name="go" value="lead">Đặt làm kho chính</button>';
		}
		echo '</form>';

		$others = array_filter(
			array_diff_key( $all, [ $id => 1 ] ),
			static function ( array $other ): bool {
				return $other['ok'];
			}
		);
		if ( $files && $others && $store['since'] ) {
			Html::form_start( 'opl_shopee_store_do', 'opl-actions' );
			echo '<input type="hidden" name="store" value="' . esc_attr( $id ) . '"><label>Chép hết ' . esc_html( number_format_i18n( $files ) ) . ' tệp sang <select name="to">';
			foreach ( $others as $to => $other ) {
				echo '<option value="' . esc_attr( $to ) . '">' . esc_html( $other['name'] ) . '</option>';
			}
			echo '</select></label> <button type="submit" class="button" name="go" value="move" onclick="return confirm(\'Chép mọi tệp sang kho đã chọn rồi dùng ở đó? Kho này thôi nhận ảnh mới. Tệp cũ vẫn nằm nguyên ở đây.\');">Chuyển sang kho đó</button></form>';
		}

		Html::form_start( 'opl_shopee_store_do', 'opl-actions' );
		echo '<input type="hidden" name="store" value="' . esc_attr( $id ) . '">';
		if ( $files ) {
			echo '<label><input type="checkbox" name="sure" value="1" required> Tôi hiểu: bỏ kho này thì website không mở được ' . esc_html( number_format_i18n( $files ) ) . ' tệp trong đó nữa' . ( $cuts ? ', gồm ' . esc_html( number_format_i18n( $cuts ) ) . ' ảnh tách nền phải làm lại' : '' ) . '.</label> ';
		}
		echo '<button type="submit" class="button" name="go" value="forget" onclick="return confirm(\'Bỏ kho này và xóa khóa khỏi website? Tệp trong kho vẫn còn trên Cloudflare.\');">Bỏ kho khỏi website</button></form></details>';
	}

	/** One more bucket. */
	private function add( bool $first ): void {
		echo '<details class="opl-card" id="opl-kho-moi"' . ( $first ? ' open' : '' ) . '><summary><strong>' . ( $first ? 'Nối kho đầu tiên' : 'Thêm kho khác' ) . '</strong></summary><p>' . ( $first ? '' : 'Có thể là kho khác cùng tài khoản, hoặc kho của một tài khoản Cloudflare khác. Mỗi tài khoản có 10 GB miễn phí riêng.' ) . '</p>';
		echo '<ol><li>Mở <a href="https://dash.cloudflare.com/?to=/:account/r2/overview" target="_blank" rel="noopener noreferrer">Cloudflare → R2 Object Storage ↗</a> bằng tài khoản muốn dùng, bấm <strong>Create bucket</strong>, đặt tên ví dụ <code>opalina-trang-tri-2027</code>. Không bật truy cập công khai.</li>';
		echo '<li>Trong kho vừa tạo, mở <strong>Settings</strong>, chép dòng <strong>S3 API</strong>.</li>';
		echo '<li>Ở trang R2 bấm <strong>Manage API Tokens → Create Account API token</strong>: quyền <strong>Object Read &amp; Write</strong>, chỉ chọn đúng kho này, đừng dùng lại khóa mở được mọi kho. Chép <strong>Access Key ID</strong> và <strong>Secret Access Key</strong>, dán thẳng vào đây.</li></ol>';
		$this->form( '', [] );
		echo '</details>';
	}

	/**
	 * Name, address and keys of a bucket.
	 *
	 * @param array<string,mixed> $store One of R2Stores::all(), [] = a new one.
	 */
	private function form( string $id, array $store ): void {
		$at   = 'opl-r2-' . ( '' !== $id ? $id : 'new' );
		$tail = (string) ( $store['tail'] ?? '' );
		Html::form_start( 'opl_shopee_store_save' );
		echo '<input type="hidden" name="store" value="' . esc_attr( $id ) . '"><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="' . esc_attr( $at ) . '-name">Tên gọi</label></th><td><input type="text" class="regular-text" id="' . esc_attr( $at ) . '-name" name="name" maxlength="60" value="' . esc_attr( isset( $store['name'] ) && $store['name'] !== $store['bucket'] ? $store['name'] : '' ) . '" placeholder="' . esc_attr( $store['bucket'] ?? 'Ví dụ: Kho năm 2027' ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="' . esc_attr( $at ) . '-url">Địa chỉ kho (S3 API)</label></th><td><input type="text" class="large-text code" id="' . esc_attr( $at ) . '-url" name="url" value="' . esc_attr( $store['url'] ?? '' ) . '" placeholder="https://….r2.cloudflarestorage.com/ten-kho" autocomplete="off" required' . ( empty( $store['since'] ) ? '' : ' readonly' ) . '>' . ( empty( $store['since'] ) ? '' : '<p class="description">Kho này đã có ảnh nên địa chỉ được giữ cố định. Muốn dùng kho khác thì thêm kho mới ở cuối trang.</p>' ) . '</td></tr>';
		foreach ( [
			'key_id' => [ 'Access Key ID', '' !== $tail ? '•••• ' . $tail . ' (đã lưu, để trống nếu không đổi)' : '' ],
			'secret' => [ 'Secret Access Key', '' !== $tail ? '•••••••• (đã lưu, để trống nếu không đổi)' : '' ],
		] as $name => [ $label, $hint ] ) {
			echo '<tr><th scope="row"><label for="' . esc_attr( $at . '-' . $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="password" class="large-text code" id="' . esc_attr( $at . '-' . $name ) . '" name="' . esc_attr( $name ) . '" value="" placeholder="' . esc_attr( $hint ) . '" autocomplete="new-password"></td></tr>';
		}
		echo '</tbody></table><p class="description">Khóa được mã hóa trước khi lưu và không hiện lại. Plugin chỉ ghi, đọc và đếm tệp trong kho, không xóa gì.</p>';
		echo '<p class="opl-actions"><button type="submit" class="button button-primary">Lưu và thử nối</button></p></form>';
	}
}
