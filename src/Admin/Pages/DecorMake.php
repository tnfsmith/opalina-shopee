<?php
/**
 * "AI dựng bộ ảnh" part of the "Trang trí" tab: new products get their set of nine from the AI the shop is connected to.
 * The page script puts logo, words and ruler on the pictures, the same way the approved sets were made.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\MakeActions;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\SetMaker;
use Opalina\ShopeeSync\Catalog\Decor\Build;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\WooCatalog;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

final class DecorMake {

	/** Món nên làm thử trước: mỗi loại một món chủ shop đã duyệt kỹ. */
	const TRIALS = [ 1530, 1521, 1544 ];

	/** Đến lượt người dùng thì nút nói rõ việc phải làm. */
	const TURN = [
		MakeStore::ASK  => 'Kiểm cấu tạo',
		MakeStore::LOOK => 'Xem và duyệt',
	];

	/** Phông trong các bộ ảnh đã duyệt. */
	const FONTS = [
		[ 'Lora', 'Lora-Regular.ttf', '400', 'normal' ],
		[ 'Lora', 'Lora-Bold.ttf', '700', 'normal' ],
		[ 'Lora', 'Lora-Italic.ttf', '400 700', 'italic' ],
		[ 'Jakarta', 'PlusJakartaSans.ttf', '200 800', 'normal' ],
	];

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @param int                            $item Product, 0 = the list.
	 */
	public function render( array $rows, int $item ): void {
		$rows    = DecorRows::by_product( $rows );
		$problem = MakeActions::problem( $this->plugin );
		if ( '' !== $problem ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $problem ) . '</p></div>';
		}
		if ( $item && isset( $rows[ $item ] ) ) {
			echo '<p><a href="' . esc_url( MakeActions::url() ) . '">← Danh sách</a></p>';
			$job = MakeStore::of( $item );
			if ( $job ) {
				$this->job( $item, $rows[ $item ], $job );
			} else {
				$this->form( $item, $rows[ $item ], '1' === CatalogPage::param( 'try' ) );
			}
			return;
		}
		$this->intro( $rows );
		$this->jobs( $rows );
		$this->todo( $rows );
		$this->lines();
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Product => its row.
	 */
	private function intro( array $rows ): void {
		$model   = $this->plugin->ai()->image_model();
		$quality = $this->plugin->ai()->image_quality();
		$trusted = MakeStore::trusts( $model, $quality );
		echo '<div class="opl-card"><h2>AI dựng Bộ 9 Ảnh cho sản phẩm mới</h2><p>AI chỉ vẽ món hàng, theo ảnh chụp thật và theo khuôn của một bộ đã duyệt. Logo, tên, thước đo, gói quà và bảo hành do plugin đặt vào, giống hệt các bộ đang dùng.</p>';
		echo '<ol><li>Chọn sản phẩm, ảnh chụp và bộ làm khuôn. Sản phẩm bot Telegram lưu nháp thì plugin tự nhận, không phải chọn.</li><li>AI đọc ảnh chụp rồi điền sẵn cấu tạo: kiểu chấu, số chấu, ổ đá, chốt, móc. <strong>Kiểm từng dòng với hàng thật rồi xác nhận.</strong> Chưa xác nhận thì AI chưa vẽ.</li><li>Góc nào có ảnh chụp rõ thì AI chỉnh ngay trên ảnh đó, giữ nguyên từng nét. Góc chưa chụp thì mới vẽ thêm.</li><li>Plugin đo nền trắng, màu đá, chỗ đứng của món. AI khác so từng tấm với ảnh chụp. Tấm sai thì tự vẽ lại, nhiều nhất ' . (int) MakePlan::TRIES . ' lần.</li><li>Xem đủ 9 tấm cạnh bộ mẫu, sửa chữ, bấm Duyệt.</li><li>Đưa lên hai sàn ở <strong>Shopee Sync → Ghép 2 sàn → tab Trang trí → Bộ ảnh đã duyệt</strong>. Món chưa có trên Shopee thì sang <strong>Shopee Sync → Ghép 2 sàn → tab Bản nháp</strong>.</li></ol>';
		echo '<p class="opl-muted">Chỉ gửi ảnh sản phẩm cho AI, không gửi ảnh có người đeo, SKU, giá hay đơn hàng. Chưa bấm Duyệt thì không có gì thay đổi. Cách làm này không dùng Canva.</p></div>';
		echo '<div class="opl-card"><h2>Model vẽ ảnh</h2><p><code>' . esc_html( $model ) . '</code>, chất lượng ' . esc_html( AiConfig::QUALITIES[ $quality ] ) . ' ' . ( $trusted ? Html::badge( 'Đã vẽ thử đạt', 'ok' ) : Html::badge( 'Chưa vẽ thử', 'warn' ) ) . ' Đổi ở Shopee Sync → Cấu hình AI.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() tự mã hóa.
		$models = MakeStore::models();
		$first  = array_intersect( self::TRIALS, array_keys( $models ), array_keys( $rows ) );
		$tries  = $first ? $first : array_slice( array_keys( array_intersect_key( $models, $rows ) ), 0, 3 );
		if ( count( $models ) < 2 ) {
			echo '<p>Cần ít nhất hai bộ ảnh đã duyệt để làm khuôn.</p></div>';
			return;
		}
		echo '<p>' . ( $trusted ? 'Muốn thử lại:' : '<strong>Việc đầu tiên:</strong> cho model vẽ lại một món đã duyệt rồi so hai bộ. Đạt thì mới dùng cho sản phẩm mới. Bộ đang đăng không bị đụng tới.' ) . '</p><p>';
		foreach ( $tries as $id ) {
			echo '<a class="button" href="' . esc_url( MakeActions::url( (int) $id, true ) ) . '">Vẽ thử ' . esc_html( $models[ $id ]['name'] ) . '</a> ';
		}
		echo '</p></div>';
	}

	/**
	 * Which approved sets each line of the shop is made after, and the lines that have none yet.
	 */
	private function lines(): void {
		$models = MakeStore::models();
		echo '<div class="opl-card"><h2>Bộ mẫu từng dòng</h2><p>Sản phẩm mới lấy góc chụp, cỡ món và bố cục theo bộ mẫu của dòng mình. Có bộ cùng dáng hơn thì plugin chọn bộ đó trước. Lúc bắt đầu vẫn đổi được.</p><table class="widefat striped opl-sets"><thead><tr><th>Dòng hàng</th><th>Bộ mẫu</th><th>Đã duyệt</th><th>Tấm 08, 09</th></tr></thead><tbody>';
		foreach ( MakePlan::TYPES as $type => [ , $label ] ) {
			foreach ( MakePlan::GROUPS as $group => $of ) {
				$own   = array_filter(
					$models,
					static function ( array $model ) use ( $type, $group ): bool {
						return $model['type'] === $type && MakePlan::group( $model['code'] ) === $group;
					}
				);
				$best  = array_values( array_intersect( MakePlan::LINES[ $type ][ $group ] ?? [], array_keys( $own ) ) );
				$best  = $best ? $best : array_slice( array_keys( $own ), 0, 1 );
				$names = array_map(
					static function ( int $id ) use ( $models ): string {
						return esc_html( $models[ $id ]['name'] ) . ' <small class="opl-muted">#' . (int) $id . '</small>';
					},
					$best
				);
				echo '<tr><td data-label="Dòng hàng"><strong>' . esc_html( $label ) . '</strong> ' . esc_html( $of ) . '</td><td data-label="Bộ mẫu">' . ( $names ? implode( '<br>', $names ) : '<span class="opl-muted">Shop chưa bán món nào. Tạm theo khuôn ' . esc_html( mb_strtolower( $label ) ) . ' gần nhất</span>' ) . '</td><td data-label="Đã duyệt">' . count( $own ) . '</td><td data-label="Tấm 08, 09">' . esc_html( self::papers( $models, $type, $group ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã mã hóa ở trên.
			}
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Are the gift box and warranty pictures there for every stone of a line?
	 *
	 * @param array<int,array<string,string>> $models MakeStore::models().
	 */
	private static function papers( array $models, string $type, string $group ): string {
		$out = [];
		foreach ( [
			'da'    => [
				'MSW' => 'GRA',
				'GAR' => 'DOJILAB',
			],
			'ngoc'  => [ 'PRL' => 'DOJILAB' ],
			'khong' => [ MakePlan::PLAIN => 'thẻ bảo hành' ],
		][ $group ] as $code => $paper ) {
			$out[] = ( MakeStore::shared( $models, $type, $code, '' ) ? 'Đủ ' : 'Thiếu ' ) . $paper;
		}
		return implode( ', ', $out );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Product => its row.
	 */
	private function jobs( array $rows ): void {
		$jobs = MakeStore::all();
		if ( ! $jobs ) {
			return;
		}
		if ( MakeStore::next() ) {
			echo '<div class="notice notice-info inline" data-opl-refresh="30"><p>AI đang vẽ ở nền, mỗi tấm vài phút. Trang tự tải lại; có thể đóng trang.</p></div>';
		}
		echo '<div class="opl-card"><h2>Đang dựng (' . count( $jobs ) . ')</h2><table class="widefat striped opl-sets"><thead><tr><th>Sản phẩm</th><th>Đã vẽ</th><th>Tình trạng</th><th></th></tr></thead><tbody>';
		foreach ( $jobs as $id => $job ) {
			echo '<tr><td data-label="Sản phẩm"><strong>' . esc_html( (string) get_the_title( $id ) ) . '</strong>' . ( $job['trial'] ? ' <small class="opl-muted">vẽ thử</small>' : '' ) . '</td><td data-label="Đã vẽ">' . count( $job['made'] ) . ' / ' . count( MakePlan::DRAWN ) . '</td><td data-label="Tình trạng">' . esc_html( MakeStore::STATES[ $job['state'] ] . ( '' !== $job['why'] ? '. ' . $job['why'] : '' ) ) . '</td><td>';
			if ( ! isset( $rows[ $id ] ) ) {
				echo '<p class="opl-muted">Sản phẩm đang ở thùng rác hoặc đã ẩn.</p>';
				$this->button( 'drop', $id, 'Bỏ bộ ảnh này', 'Bỏ các ảnh AI đã vẽ của sản phẩm này?' );
				echo '</td></tr>';
				continue;
			}
			echo '<a class="button' . ( isset( self::TURN[ $job['state'] ] ) ? ' button-primary' : '' ) . '" href="' . esc_url( MakeActions::url( $id ) ) . '">' . esc_html( self::TURN[ $job['state'] ] ?? 'Mở' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Product => its row.
	 */
	private function todo( array $rows ): void {
		$ready = MakeStore::trusts( $this->plugin->ai()->image_model(), $this->plugin->ai()->image_quality() );
		$rows  = array_diff_key( $rows, MakeStore::all() );
		$rows  = array_filter(
			$rows,
			static function ( array $row ): bool {
				return '' !== ReadySet::lacks( ReadySet::all()[ $row['products'][0]['id'] ] ?? [] );
			}
		);
		echo '<div class="opl-card"><h2>Chưa có bộ ảnh (' . count( $rows ) . ')</h2>';
		if ( ! $rows ) {
			echo '<div class="opl-empty"><h2>Mọi sản phẩm đã có Bộ 9 Ảnh</h2><p>Sản phẩm mới trên website sẽ hiện ở đây, kể cả bản nháp.</p></div></div>';
			return;
		}
		echo '<table class="widefat striped opl-sets"><thead><tr><th>Ảnh</th><th>Sản phẩm</th><th>Ảnh chụp</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $id => $row ) {
			$one = $row['products'][0];
			echo '<tr><td data-label="Ảnh">' . Html::thumb( (string) wp_get_attachment_image_url( $row['photos'][0] ?? 0, 'thumbnail' ) ) . '</td><td data-label="Sản phẩm"><strong>' . esc_html( $one['name'] ) . '</strong><br><small>' . ProductLinks::woo( $id ) . '</small></td><td data-label="Ảnh chụp">' . count( $row['photos'] ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- thumb() và woo() tự mã hóa.
			echo $ready ? '<a class="button button-primary" href="' . esc_url( MakeActions::url( $id ) ) . '">Dựng bộ ảnh</a>' : '<span class="opl-muted">Chờ vẽ thử model</span>';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * @param array<string,mixed> $row Its row.
	 */
	private function form( int $id, array $row, bool $trial ): void {
		$name   = $row['products'][0]['name'];
		$code   = MakePlan::stone( $name );
		$models = array_diff_key( MakeStore::models(), [ $id => 1 ] );
		$near   = MakeStore::near( $models, $name );
		$twins  = array_flip( $near['twins'] );
		$first  = $trial ? array_merge( array_diff( $near['peers'], $near['twins'] ), $near['peers'] ) : array_merge( $near['twins'], $near['peers'] );
		$like   = (int) ( $first[0] ?? 0 );
		$same   = ! $trial && isset( $twins[ $like ] );
		echo '<div class="opl-card"><h2>' . esc_html( ( $trial ? 'Vẽ thử: ' : 'Dựng bộ ảnh: ' ) . $name ) . '</h2>';
		if ( $trial ) {
			echo '<p>AI vẽ lại món này từ ảnh chụp, như một sản phẩm mới, để so với bộ đã duyệt. Bộ đang dùng giữ nguyên.</p>';
		}
		Html::form_start( 'opl_shopee_make_start' );
		echo '<input type="hidden" name="product" value="' . (int) $id . '"><input type="hidden" name="trial" value="' . ( $trial ? 1 : 0 ) . '"><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="opl-make-like">Làm theo khuôn của</label></th><td><select id="opl-make-like" name="like" required><option value="">Chọn bộ đã duyệt…</option>';
		foreach ( MakePlan::TYPES as $one => [ , $label ] ) {
			$group = array_filter(
				$models,
				static function ( array $model ) use ( $one ): bool {
					return $model['type'] === $one;
				}
			);
			echo $group ? '<optgroup label="' . esc_attr( $label ) . '">' : '';
			foreach ( $group as $key => $model ) {
				echo '<option value="' . (int) $key . '"' . selected( $key, $like, false ) . '>' . esc_html( $model['name'] . ( isset( $twins[ $key ] ) ? ' (cùng dáng)' : '' ) ) . '</option>';
			}
			echo $group ? '</optgroup>' : '';
		}
		echo '</select><p class="description">Góc chụp, cỡ món hàng và bố cục lấy theo bộ này. Chọn bộ cùng loại.' . ( $like && MakePlan::group( $models[ $like ]['code'] ) !== MakePlan::group( $code ) ? ' <strong>Dòng này chưa có bộ mẫu riêng</strong>, đang tạm theo khuôn gần nhất. Xem kỹ từng tấm trước khi duyệt.' : '' ) . '</p></td></tr>';
		echo '<tr><th scope="row">Cùng dáng</th><td><label><input type="checkbox" name="same" value="1"' . checked( $same, true, false ) . '> Y hệt bộ trên, chỉ khác loại đá</label><p class="description">Chỉ đánh dấu khi hai món cùng khuôn đúc, cùng cỡ. AI khi đó chỉ đổi màu đá, mọi nét khác giữ nguyên.</p></td></tr>';
		echo '<tr><th scope="row"><label for="opl-make-code">Đá chủ</label></th><td><select id="opl-make-code" name="code">';
		foreach ( MakePlan::STONES as $key => $stone ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $key, $code, false ) . '>' . esc_html( $stone['name'] ) . '</option>';
		}
		echo '<option value="' . esc_attr( MakePlan::OTHER ) . '"' . selected( MakePlan::OTHER, $code, false ) . '>Loại khác</option><option value="' . esc_attr( MakePlan::PLAIN ) . '"' . selected( MakePlan::PLAIN, $code, false ) . '>Không có đá</option></select> <input type="text" class="regular-text" name="stone" maxlength="150" placeholder="Loại khác thì tả màu: hồng nhạt, trong suốt"><p class="description">Màu đá theo ảnh chuẩn của shop, không theo ảnh chụp.</p></td></tr>';
		echo '<tr><th scope="row"><label for="opl-make-build">Ghi thêm về món</label></th><td><input type="text" class="large-text" id="opl-make-build" name="build" maxlength="300" placeholder="Ví dụ: 12 viên đá nhỏ mỗi bên đai"><p class="description">Không bắt buộc. AI đọc ảnh xong, trang sẽ hỏi lại từng bộ phận: kiểu chấu, số chấu, ổ đá… rồi mới vẽ.</p></td></tr>';
		echo '<tr><th scope="row">Ảnh chụp gửi AI</th><td><div class="opl-make__photos">';
		$good = array_slice( SetMaker::usable( $row['photos'] ), 0, MakePlan::PHOTOS );
		foreach ( $row['photos'] as $photo ) {
			$role = PhotoRole::saved( $photo )['role'] ?? '';
			$worn = PhotoRole::WORN === $role;
			echo '<label><img src="' . esc_url( (string) wp_get_attachment_image_url( $photo, 'medium' ) ) . '" alt="Ảnh #' . (int) $photo . '" loading="lazy"><input type="checkbox" name="photos[]" value="' . (int) $photo . '"' . checked( in_array( $photo, $good, true ), true, false ) . disabled( $worn, true, false ) . '> ' . esc_html( $worn ? 'Có người đeo, không gửi' : ( PhotoRole::LABELS[ $role ] ?? 'Chưa xem' ) ) . '</label>';
		}
		echo '</div><p class="description">Chọn tối đa ' . (int) MakePlan::PHOTOS . ' ảnh rõ nét, chỉ có món hàng, khác góc nhau: nghiêng, mặt bên thấy ổ đá, chính diện, cận cảnh. <strong>Càng đủ góc thì ảnh càng đúng hàng thật</strong>, vì AI chỉnh ngay trên ảnh chụp. Không chọn thì AI tự xem và chọn. Tuyệt đối không chọn ảnh thấy người.</p></td></tr></tbody></table>';
		echo '<p><button type="submit" class="button button-primary button-hero"' . disabled( '' !== MakeActions::problem( $this->plugin ), true, false ) . '>' . ( $trial ? 'Cho AI vẽ thử' : 'Cho AI vẽ' ) . '</button> <span class="opl-muted">5 tấm, khoảng 10 đến 30 phút tùy chất lượng ảnh, chạy ở nền.</span></p></form></div>';
	}

	/* ---------- Xem và duyệt ---------- */

	/**
	 * @param array<string,mixed> $row Its row.
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function job( int $id, array $row, array $job ): void {
		$name = $row['products'][0]['name'];
		$look = MakeStore::LOOK === $job['state'];
		if ( MakeStore::ASK === $job['state'] ) {
			$this->ask( $id, $name, $job );
			return;
		}
		if ( MakeStore::DRAW === $job['state'] ) {
			echo '<div class="notice notice-info inline" data-opl-refresh="30"><p><strong>AI đang vẽ, xong ' . count( $job['made'] ) . ' trên ' . count( MakePlan::DRAWN ) . ' tấm.</strong> ' . esc_html( $job['why'] ) . ' Trang tự tải lại; có thể đóng trang.</p></div>';
		} elseif ( MakeStore::STUCK === $job['state'] ) {
			echo '<div class="notice notice-error inline"><p><strong>Đang dừng.</strong> ' . esc_html( $job['why'] ) . '</p>';
			$this->button( 'redo', $id, 'Làm tiếp' );
			echo '</div>';
		}
		echo '<div class="opl-card" data-opl-make><h2>' . esc_html( ( $job['trial'] ? 'Vẽ thử: ' : '' ) . $name ) . '</h2><p class="opl-muted">Khuôn: ' . esc_html( DecorPlan::short_name( (string) get_the_title( $job['like'] ) ) ) . '. Model: ' . self::maker( $job ) . '.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- maker() tự mã hóa.
		if ( ! empty( $job['piece']['said'] ) ) {
			echo '<details open><summary>AI đọc được trên ảnh chụp</summary><ul class="opl-issues">';
			foreach ( $job['piece']['said'] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul></details>';
		}
		if ( ! $job['same'] && MakeStore::DRAW !== $job['state'] ) {
			echo '<details><summary>Cấu tạo đã khai báo' . ( empty( $job['parts'] ) ? ': chưa có' : ': ' . esc_html( implode( ', ', Build::said( $job['parts'] ) ) ) ) . '. Sửa rồi vẽ lại cả bộ</summary>';
			$this->build( $id, $name, $job );
			echo '</details>';
		}
		$this->words( $id, $name, $job );
		echo '<div class="opl-make__said" role="status"></div><div class="opl-make__tiles">';
		foreach ( $job['trial'] ? [ 1, 3, 4, 5, 6, 7 ] : range( 1, ReadySet::NEED ) as $slot ) { // Vẽ thử thì tấm 02, 08, 09 không có gì mới để so.
			$this->tile( $id, $slot, $job );
		}
		echo '</div>';
		if ( $look ) {
			$this->end( $id, $job );
		}
		$this->button( 'drop', $id, 'Bỏ bộ ảnh này', 'Bỏ các ảnh AI đã vẽ của sản phẩm này?' );
		echo '</div>';
		$this->data( $id, $row, $job );
	}

	/**
	 * Before anything is drawn: the photos next to what the AI read from them.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function ask( int $id, string $name, array $job ): void {
		echo '<div class="opl-card"><h2>' . esc_html( 'Kiểm cấu tạo: ' . $name ) . '</h2><p><strong>Cầm món thật, so từng dòng rồi mới cho vẽ.</strong> AI vẽ đúng theo bảng này. Ô nào AI đọc không chắc thì để trống.</p>';
		$this->build( $id, $name, $job );
		if ( ! empty( $job['piece']['said'] ) ) {
			echo '<details><summary>AI tả món này bằng lời</summary><ul class="opl-issues">';
			foreach ( $job['piece']['said'] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul></details>';
		}
		$this->button( 'drop', $id, 'Bỏ bộ ảnh này', 'Bỏ, không dựng bộ ảnh cho sản phẩm này?' );
		echo '</div>';
	}

	/**
	 * The construction, part by part. What the owner declared before comes first, then the product from the same mould, then what
	 * the AI read.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function build( int $id, string $name, array $job ): void {
		$fields = Build::fields( $job['type'], $job['code'] );
		$read   = $job['piece']['parts'] ?? [];
		$twins  = MakeStore::near( array_diff_key( MakeStore::models(), [ $id => 1 ] ), $name )['twins'];
		$parts  = $job['parts'] ?? [];
		foreach ( $twins as $twin ) {
			$parts += Build::saved( $twin, $job['type'], $job['code'] )['parts'];
		}
		$parts = Build::clean( $parts + $read, $fields );
		$url   = static function ( string $what, int $number ) use ( $id, $job ): string {
			return add_query_arg(
				[
					'action'   => 'opl_shopee_make_file',
					'what'     => $what,
					'product'  => $id,
					'number'   => $number,
					'v'        => substr( md5( $job['stamp'] . wp_json_encode( $job['piece']['detail'] ?? '' ) ), 0, 8 ),
					'_wpnonce' => wp_create_nonce( MakeActions::NONCE ),
				],
				admin_url( 'admin-ajax.php' )
			);
		};
		echo '<div class="opl-make__build"><div class="opl-make__shots">';
		if ( ! empty( $job['piece']['detail'] ) ) {
			echo '<a class="opl-make__close" href="' . esc_url( $url( 'detail', 0 ) ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $url( 'detail', 0 ) ) . '" alt="Chỗ thấy chấu rõ nhất" loading="lazy"><small>Chỗ thấy chấu rõ nhất. Bấm để phóng to.</small></a>';
		}
		foreach ( $job['photos'] as $photo ) {
			echo '<a href="' . esc_url( $url( 'photo', $photo ) ) . '" target="_blank" rel="noopener"><img src="' . esc_url( (string) wp_get_attachment_image_url( $photo, 'medium' ) ) . '" alt="Ảnh chụp #' . (int) $photo . '" loading="lazy"></a>';
		}
		echo '</div>';
		Html::form_start( 'opl_shopee_make_build' );
		echo '<input type="hidden" name="product" value="' . (int) $id . '">';
		if ( ! $job['trial'] && in_array( $job['like'], $twins, true ) && MakeStore::ASK === $job['state'] ) {
			echo '<p><label><input type="checkbox" name="same" value="1"> Cùng khuôn đúc, cùng cỡ với <strong>' . esc_html( DecorPlan::short_name( (string) get_the_title( $job['like'] ) ) ) . '</strong>, chỉ khác loại đá. AI chỉ đổi màu đá, không cần điền bảng dưới.</label></p>';
		}
		foreach ( $fields as $field ) {
			$now = $parts[ $field ] ?? '';
			echo '<label' . ( '' === $now ? ' class="opl-make__open"' : '' ) . '><span>' . esc_html( Build::label( $field ) ) . '</span>';
			if ( 'count' === $field ) {
				echo '<input type="number" min="1" max="' . (int) Build::MOST_PRONGS . '" name="parts[count]" value="' . esc_attr( (string) $now ) . '"></label>';
				continue;
			}
			echo '<select name="parts[' . esc_attr( $field ) . ']"><option value="">Chọn…</option>';
			foreach ( Build::PARTS[ $field ][1] + [ Build::OTHER => [ 'Khác, tả ở ô Ghi thêm' ] ] as $key => $kind ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $key, $now, false ) . '>' . esc_html( $kind[0] ) . '</option>';
			}
			echo '</select></label>';
		}
		echo '<label><span>Ghi thêm</span><input type="text" name="build" maxlength="300" value="' . esc_attr( $job['build'] ) . '" placeholder="Ví dụ: 12 viên đá nhỏ mỗi bên đai"></label>';
		$redo = MakeStore::ASK !== $job['state'];
		echo '<p class="description">Viên đá không có chấu thì để trống số chấu và chỗ đặt chấu.</p><p><button type="submit" class="button button-primary"' . ( $redo ? ' onclick="return confirm(\'Bỏ các tấm AI đã vẽ và vẽ lại cả bộ theo cấu tạo này?\');"' : '' ) . '>' . ( $redo ? 'Lưu cấu tạo, vẽ lại cả bộ' : 'Đúng cấu tạo, cho AI vẽ' ) . '</button></p></form></div>';
	}

	/**
	 * Words on the cover and in the table.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function words( int $id, string $name, array $job ): void {
		[ $facts, $options ] = WooCatalog::facts( $id );
		echo '<div class="opl-make__words"><label>Tên trên ảnh bìa <input type="text" maxlength="90" data-opl-word="name" value="' . esc_attr( DecorPlan::short_name( $name ) ) . '"></label>';
		echo '<label>Cỡ đá ghi trên thước <input type="text" maxlength="12" data-opl-word="size" value="' . esc_attr( MakePlan::size( $name ) ) . '"></label>';
		foreach ( MakePlan::rows( $job['type'], $job['code'], $name, $facts, $options, $job['build'], $job['parts'] ?? [] ) as $i => [ $label, $value ] ) {
			echo '<label><input type="text" class="opl-make__label" maxlength="20" aria-label="Tên dòng ' . ( (int) $i + 1 ) . '" data-opl-word="k' . (int) $i . '" value="' . esc_attr( $label ) . '"> <input type="text" maxlength="40" aria-label="Nội dung dòng ' . ( (int) $i + 1 ) . '" data-opl-word="v' . (int) $i . '" value="' . esc_attr( $value ) . '"></label>';
		}
		echo '<p class="description">Chỉ ghi điều có thật. Muốn xuống dòng ở tên thì thêm dấu <code>|</code>. Ô còn trống phải điền trước khi duyệt.</p></div>';
	}

	/**
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function tile( int $id, int $slot, array $job ): void {
		$drawn = in_array( $slot, MakePlan::DRAWN, true );
		$made  = $job['made'][ $slot ] ?? null;
		$from  = 4 === $slot ? MakePlan::ruled( $job['type'], $job['code'] ) : $slot;
		echo '<figure data-opl-tile="' . (int) $slot . '"><figcaption><strong>' . esc_html( ReadySet::number( $slot ) . ' · ' . ReadySet::SLOTS[ $slot ][1] ) . '</strong></figcaption>';
		if ( in_array( $from, MakePlan::DRAWN, true ) && ! isset( $job['made'][ $from ] ) ) {
			echo '<div class="opl-make__wait">Chưa vẽ</div>';
		} else {
			echo '<canvas width="900" height="900" role="img" aria-label="' . esc_attr( ReadySet::SLOTS[ $slot ][1] ) . '"></canvas>';
		}
		echo '<details><summary>So với ' . ( $job['trial'] ? 'bộ đã duyệt' : 'bộ làm khuôn' ) . '</summary><img data-opl-like="' . (int) $slot . '" alt="Tấm mẫu"></details>';
		if ( 2 === $slot ) {
			echo '<div class="opl-make__pick" data-opl-worn></div><label>Phóng <input type="range" min="1" max="4" step="0.02" value="1" data-opl-zoom></label><p class="description">Chọn ảnh người thật đang đeo đúng món này, rồi kéo ảnh cho vừa.</p>';
		}
		if ( 4 === $slot && MakePlan::PLAIN !== $job['code'] ) {
			echo '<label>Mép trái đá <input type="range" min="0" max="2000" step="2" data-opl-edge="0"></label><label>Mép phải đá <input type="range" min="0" max="2000" step="2" data-opl-edge="1"></label><p class="description">Hai đầu thước phải chạm đúng mép viên đá, không tính chấu.</p>';
		}
		foreach ( $made['warn'] ?? [] as $line ) {
			echo '<p class="opl-make__warn">' . esc_html( $line ) . '</p>';
		}
		if ( $drawn && isset( $made['model'] ) ) {
			echo '<p class="opl-muted"><small>' . ( isset( $made['base'] ) ? ( $made['base'] ? 'Chỉnh từ ảnh chụp #' . (int) $made['base'] : 'Góc mới, chưa có ảnh chụp' ) . '. ' : '' ) . self::maker( $made ) . ( empty( $made['side'] ) ? '' : ', ' . (int) $made['side'] . ' px' ) . '</small></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- maker() tự mã hóa.
		}
		if ( $drawn && $made && MakeStore::DRAW !== $job['state'] ) {
			echo '<details><summary>Vẽ lại tấm này</summary>';
			Html::form_start( 'opl_shopee_make_redo' );
			echo '<input type="hidden" name="product" value="' . (int) $id . '"><input type="hidden" name="slot" value="' . (int) $slot . '"><input type="text" name="word" maxlength="300" placeholder="Sai chỗ nào? Ví dụ: chấu to quá" aria-label="Sai chỗ nào"> ';
			if ( ! $job['same'] ) {
				$base = (int) ( $job['piece']['base'][ $slot ][0] ?? 0 );
				echo '<select name="base" aria-label="Cách vẽ lại"><option value="edit">Sửa đúng chỗ ghi ở trên, giữ nguyên phần khác</option>';
				foreach ( $job['photos'] as $photo ) {
					echo '<option value="' . (int) $photo . '"' . selected( $photo, $base, false ) . '>Làm lại từ ảnh chụp #' . (int) $photo . '</option>';
				}
				echo '<option value="new"' . selected( 0, $base, false ) . '>Vẽ góc mới theo khuôn</option></select> ';
			}
			echo '<button type="submit" class="button">Vẽ lại</button></form></details>';
		}
		echo '</figure>';
	}

	/**
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function end( int $id, array $job ): void {
		$said = $job['notes']['said'] ?? [];
		echo '<div class="opl-make__end">';
		if ( $said ) {
			echo '<p><strong>AI so với ảnh chụp, nhờ xem kỹ:</strong></p><ul class="opl-issues">';
			foreach ( $said as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . ( empty( $job['notes']['done'] ) ? 'AI chưa so được ảnh dựng với ảnh chụp. Hãy tự so kỹ.' : 'AI so với ảnh chụp: không thấy chỗ khác. Vẫn cần người xem lại.' ) . '</p>';
		}
		$mixed = $job['trial'] ? MakeStore::mixed( $job ) : [];
		if ( $mixed ) {
			echo '<p class="opl-make__warn">' . esc_html( 'Tấm ' . implode( ', ', array_map( [ ReadySet::class, 'number' ], $mixed ) ) . ' do model hoặc chất lượng khác vẽ. Vẽ lại các tấm đó rồi mới cho phép model được.' ) . '</p>';
		} elseif ( $job['trial'] ) {
			$this->button( 'trust', $id, 'Đạt, cho model này dựng sản phẩm mới', 'Đã so đủ 5 tấm với bộ đã duyệt?' );
		} else {
			echo '<p><label><input type="checkbox" data-opl-sure> Đã xem từng tấm: đúng kiểu chấu, số chấu, số đá, dáng món; đúng màu đá; thước chạm mép đá; chữ đủ dấu</label></p><p><button type="button" class="button button-primary button-hero" data-opl-approve disabled>Duyệt, cất vào kho</button> <span class="opl-muted">Chưa đổi gì trên hai sàn.</span></p>';
		}
		echo '</div>';
	}

	/**
	 * Who drew it.
	 *
	 * @param array<string,mixed> $from A job, or one of its pictures.
	 * @return string HTML.
	 */
	private static function maker( array $from ): string {
		$quality = (string) ( $from['quality'] ?? '' );
		return '<code>' . esc_html( (string) $from['model'] ) . '</code>' . ( '' !== $quality ? ', chất lượng ' . esc_html( AiConfig::QUALITIES[ $quality ] ?? $quality ) : '' );
	}

	private function button( string $action, int $id, string $label, string $ask = '' ): void {
		Html::form_start( 'opl_shopee_make_' . $action );
		echo '<input type="hidden" name="product" value="' . (int) $id . '"><p><button type="submit" class="button' . ( 'drop' === $action ? '' : ' button-primary' ) . '"' . ( '' !== $ask ? ' onclick="return confirm(\'' . esc_js( $ask ) . '\');"' : '' ) . '>' . esc_html( $label ) . '</button></p></form>';
	}

	/**
	 * What the page script works with.
	 *
	 * @param array<string,mixed> $row Its row.
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function data( int $id, array $row, array $job ): void {
		$made = [];
		foreach ( $job['made'] as $slot => $one ) {
			$made[ $slot ] = [
				'box'   => $one['box'],
				'stone' => $one['stone'],
				'at'    => $one['at'],
			];
		}
		ksort( $made );
		$worn = [];
		foreach ( $row['photos'] as $photo ) {
			$worn[] = [
				'id'   => $photo,
				'url'  => (string) wp_get_attachment_image_url( $photo, 'medium' ),
				'worn' => PhotoRole::WORN === ( PhotoRole::saved( $photo )['role'] ?? '' ),
			];
		}
		usort(
			$worn,
			static function ( array $a, array $b ): int {
				return $b['worn'] <=> $a['worn'];
			}
		);
		$fonts = [];
		foreach ( self::FONTS as [ $family, $file, $weight, $style ] ) {
			$fonts[] = [ $family, OPL_SHOPEE_URL . 'assets/fonts/' . $file . '?ver=' . OPL_SHOPEE_VERSION, $weight, $style ];
		}
		$data = [
			'product' => $id,
			'stamp'   => md5( $job['stamp'] ),
			'type'    => $job['type'],
			'plain'   => MakePlan::PLAIN === $job['code'],
			'trial'   => $job['trial'],
			'made'    => (object) $made,
			'stone'   => $job['notes']['stone'] ?? null,
			'photos'  => $worn,
			'fonts'   => $fonts,
			'frame'   => OPL_SHOPEE_URL . 'assets/frames/chin/cover.webp?ver=' . OPL_SHOPEE_VERSION,
			'ruled'   => MakePlan::ruled( $job['type'], $job['code'] ),
			'most'    => 1990000,
			'url'     => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( MakeActions::NONCE ),
		];
		echo '<script type="application/json" id="opl-make-data">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON với < và & đã mã hóa.
	}
}
