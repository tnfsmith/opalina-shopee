<?php
/**
 * "Ảnh tách nền" part of the "Trang trí" tab: which photos of the products have a cut-out in the bucket, which stay as
 * they are, which still need one, and the place to upload them.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ai\PhotoReader;
use Opalina\ShopeeSync\Canva\CanvaConfig;
use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

final class DecorCuts {

	const WAIT  = 'wait';
	const NONE  = 'none';
	const CUT   = 'cut';
	const KEEP  = 'keep';
	const WHITE = 'white';
	const WORDS = 'words';

	/** Tên nhóm, lời giải thích, các nút. */
	const GROUPS = [
		self::WAIT  => [
			'Chờ duyệt',
			'Canva vừa tách nền các ảnh này. Bên trái là ảnh gốc, bên phải là bản đã tách. Bấm vào ảnh để mở cỡ thật, xem có mất chấu, đứt dây hay sót nền không. Chưa duyệt thì chưa mẫu nào dùng tới.',
			[
				'yes' => 'Duyệt, dùng các ảnh đã đánh dấu',
				'no'  => 'Không dùng',
			],
		],
		self::NONE  => [
			'Chưa có ảnh tách nền',
			'Đánh dấu ảnh rồi bấm Tách nền bằng Canva, hoặc tự tách nền rồi tải lên. Ảnh người mẫu đeo trang sức thì đánh dấu giữ nguyên nền. Ảnh đã có chữ, giá hoặc khung thì đánh dấu ảnh có chữ.',
			[
				'keep'  => 'Giữ nguyên nền',
				'words' => 'Ảnh có chữ hoặc khung sẵn',
			],
		],
		self::CUT   => [
			'Đã tách nền',
			'Bấm vào ảnh để mở cỡ thật. Chép vào Thư viện thì dùng được ở mọi nơi trên website, ảnh không có khung hay chữ.',
			[
				'copy'  => 'Chép vào Thư viện',
				'keep'  => 'Không dùng, giữ nguyên nền',
				'words' => 'Ảnh có chữ hoặc khung sẵn',
			],
		],
		self::KEEP  => [
			'Giữ nguyên nền',
			'Mẫu Nền Trắng Tách Nền dùng thẳng ảnh gốc của các ảnh này.',
			[
				'undo'  => 'Bỏ dấu giữ nguyên nền',
				'words' => 'Ảnh có chữ hoặc khung sẵn',
			],
		],
		self::WHITE => [
			'Nền đã trắng sẵn',
			'Ảnh gốc đã chụp hoặc làm trên nền trắng, không cần tách.',
			[
				'keep'  => 'Giữ nguyên nền',
				'words' => 'Ảnh có chữ hoặc khung sẵn',
			],
		],
		self::WORDS => [ 'Ảnh có chữ hoặc khung sẵn', 'Các ảnh này đã là một tấm thiết kế, lồng thêm khung thì rối. Ảnh nào có bản tách nền thì mọi mẫu dùng bản đó. Ảnh còn lại để nguyên, đứng cuối, không làm ảnh đại diện.', [ 'plain' => 'Bỏ dấu ảnh có chữ' ] ],
	];

	/** Mỗi nhóm nghĩa là gì, và có việc gì phải làm không. */
	const MEANING = [
		self::WAIT  => [ 'Canva đã tách nền xong, chưa ai xem lại.', 'Xem hai ảnh cạnh nhau rồi bấm duyệt.' ],
		self::NONE  => [ 'Chưa có bản nền trắng. Các mẫu tạm dùng ảnh gốc, còn thấy cảnh chụp phía sau.', 'Tự chạy nếu bật "Tự xử lý ảnh mới". Nếu không thì bấm Tách nền bằng Canva.' ],
		self::CUT   => [ 'Có bản nền trắng trong kho R2, các mẫu nền trắng dùng bản này.', '' ],
		self::KEEP  => [ 'Ảnh người thật đang đeo, chụp trong hộp: giữ cảnh thật thì đẹp hơn.', '' ],
		self::WHITE => [ 'Ảnh gốc vốn đã chụp trên nền trắng.', '' ],
		self::WORDS => [ 'Ảnh đã là một tấm thiết kế có chữ, giá hoặc khung. Đứng cuối bộ ảnh, không lồng thêm khung.', '' ],
	];

	/** @var Plugin */
	private $plugin;

	/** @var DecorRows */
	private $decor;

	/** @var CanvaConfig */
	private $canva;

	public function __construct( Plugin $plugin, DecorRows $decor ) {
		$this->plugin = $plugin;
		$this->decor  = $decor;
		$this->canva  = new CanvaConfig();
	}

	/**
	 * What there is of one photo.
	 */
	private function state( int $photo ): string {
		if ( isset( $this->decor->cuts->waiting( $photo )['path'] ) ) {
			return self::WAIT;
		}
		if ( CutStore::worded( $photo ) ) {
			return self::WORDS;
		}
		if ( $this->decor->cuts->of( $photo ) ) {
			return self::CUT;
		}
		return CutStore::keeps( $photo ) ? self::KEEP : ( $this->decor->white( $photo ) ? self::WHITE : self::NONE );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 */
	public function render( array $rows ): void {
		if ( ! $this->decor->cuts->ready() ) {
			echo '<div class="opl-card"><h2>Ảnh tách nền</h2><p>Ảnh tách nền được cất trong kho riêng trên Cloudflare R2. Nối kho ở <a href="' . esc_url( StoresSettings::url() ) . '">Shopee Sync → Cài đặt → Kho ảnh R2</a> trước.</p></div>';
			return;
		}
		$groups = array_fill_keys( array_keys( self::GROUPS ), [] );
		$names  = [];
		foreach ( $rows as $row ) {
			foreach ( $row['photos'] as $photo ) {
				$names[ $photo ][ $row['products'][0]['id'] ] = $row['products'][0]['name'];
			}
		}
		foreach ( $names as $photo => $products ) {
			$groups[ $this->state( $photo ) ][ $photo ] = implode( ', ', $products );
		}
		$left = count( $groups[ self::WAIT ] ) + count( $groups[ self::NONE ] );
		echo '<div class="opl-card"><h2>Ảnh tách nền</h2><p>Bảng này cho biết ảnh nào của sản phẩm trên website đã có bản nền trắng, để ghép vào mẫu <strong>Nền Trắng Tách Nền</strong> và <strong>Bộ 9 Ảnh</strong>. Ảnh gốc trong Thư viện không bao giờ bị sửa; ảnh tách nền nằm riêng trong kho R2.</p>';
		$unseen = PhotoReader::ready( $this->plugin->ai() ) ? count( array_merge( [], ...array_values( PhotoJob::unread( $rows ) ) ) ) : 0;
		if ( $left ) {
			$said = Html::badge( 'Còn ' . $left . ' ảnh phải xử lý', 'warn' ) . ' trên ' . count( $names ) . ' ảnh sản phẩm.';
		} elseif ( $unseen ) {
			$said = Html::badge( 'Còn ' . $unseen . ' ảnh chờ AI xem', 'info' ) . ' Phần nền trắng của cả ' . count( $names ) . ' ảnh sản phẩm đã xong. AI còn phải cho biết món hàng nằm ở đâu trong ảnh, để cắt tấm cận cảnh cho đúng. ' . ( PhotoJob::wanted() ? 'Plugin đang tự làm việc này ở nền.' : 'Bấm nút ở mục AI xem ảnh bên dưới.' );
		} else {
			$said = Html::badge( 'Đủ', 'ok' ) . ' Cả ' . count( $names ) . ' ảnh sản phẩm đã xử lý xong, không phải làm gì.';
		}
		echo '<p>' . wp_kses_post( $said ) . '</p>';
		echo '<table class="widefat striped opl-sets"><thead><tr><th>Nhóm</th><th>Số ảnh</th><th>Nghĩa là</th><th>Việc cần làm</th></tr></thead><tbody>';
		foreach ( self::GROUPS as $group => [ $label ] ) {
			$count = count( $groups[ $group ] );
			$todo  = $count ? self::MEANING[ $group ][1] : '';
			echo '<tr><td data-label="Nhóm">' . ( $count ? '<a href="#opl-cuts-' . esc_attr( $group ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label ) ) . '</td><td data-label="Số ảnh"><strong>' . (int) $count . '</strong></td><td data-label="Nghĩa là">' . esc_html( self::MEANING[ $group ][0] ) . '</td><td data-label="Việc cần làm">' . ( '' !== $todo ? esc_html( $todo ) : '<span class="opl-muted">Không có</span>' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$this->upload();
		echo '</div>';
		( new DecorWatch( $this->plugin, $this->decor ) )->flow( $rows );
		$this->canva_card();
		echo '<div class="opl-card"><h2>AI xem ảnh</h2><p>AI cho biết mỗi ảnh là món hàng, người thật đang đeo, phối bộ hay chụp trong hộp, và viên đá nằm ở đâu. Mẫu <strong>Bộ 9 Ảnh</strong> xếp ảnh theo đó, và chỉ ảnh "' . esc_html( PhotoRole::LABELS[ PhotoRole::ITEM ] ) . '" mới được tự gửi đi tách nền. Chỉ ảnh sản phẩm và tên sản phẩm được gửi cho AI.</p>';
		$this->reader( $rows );
		echo '</div>';
		foreach ( self::GROUPS as $group => [ $label, $hint, $buttons ] ) {
			if ( $groups[ $group ] ) {
				$this->group( $group, $label, $hint, $buttons, $groups[ $group ] );
			}
		}
	}

	/**
	 * Button that lets the AI look at the photos of these products.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows rows.
	 */
	public function reader( array $rows ): void {
		$new = [];
		$all = [];
		foreach ( $rows as $row ) {
			$photos = array_values( array_filter( $row['photos'], [ self::class, 'plain' ] ) );
			foreach ( array_chunk( $photos, PhotoReader::AT_ONCE ) as $some ) {
				$job = [
					'product' => $row['products'][0]['id'],
					'name'    => $row['products'][0]['name'],
					'photos'  => $some,
				];

				$all[] = $job;
				if ( array_filter( $some, [ self::class, 'unread' ] ) ) {
					$new[] = $job;
				}
			}
		}
		$left = count( array_filter( array_unique( array_merge( [], ...array_column( $all, 'photos' ) ) ), [ self::class, 'unread' ] ) );
		if ( ! PhotoReader::ready( $this->plugin->ai() ) ) {
			echo '<p class="opl-muted">Muốn AI nhận ảnh giúp thì bật AI ở <a href="' . esc_url( Html::url( AiPage::SLUG ) ) . '">Shopee Sync → Cấu hình AI</a>, dùng model xem được ảnh.</p>';
			return;
		}
		echo '<div class="opl-work" data-opl-read="' . esc_attr( wp_create_nonce( 'opl_shopee_decor_read' ) ) . '"><p>' . ( $left ? '<strong>' . (int) $left . ' ảnh chưa được xem.</strong> ' : 'AI đã xem hết ảnh. ' );
		foreach ( [
			[ $new, 'Nhờ AI xem ảnh chưa nhận', 'button button-primary' ],
			[ $all, 'Nhờ AI xem lại tất cả', 'button' ],
		] as [ $jobs, $label, $class ] ) {
			if ( $jobs ) {
				echo '<button type="button" class="' . esc_attr( $class ) . '" data-opl-jobs="' . esc_attr( (string) wp_json_encode( $jobs, JSON_UNESCAPED_UNICODE ) ) . '">' . esc_html( $label ) . '</button> ';
			}
		}
		echo '</p><div class="opl-cuts__said" role="status"></div></div>';
	}

	/** A finished design needs nobody to look at it. */
	private static function plain( int $photo ): bool {
		return ! CutStore::worded( $photo );
	}

	private static function unread( int $photo ): bool {
		return PhotoRole::unread( $photo );
	}

	/** The connection to Canva: how to make the app, its keys, and whether new photos go there by themselves. */
	private function canva_card(): void {
		$on      = $this->canva->connected();
		$problem = $this->canva->problem();
		echo '<details class="opl-card opl-cuts" id="opl-canva"' . ( $on ? '' : ' open' ) . '><summary><strong>Nối với Canva Pro</strong> ' . wp_kses_post( $on ? Html::badge( 'Đã nối', 'ok' ) : Html::badge( '' !== $problem ? 'Mất kết nối' : 'Chưa nối', '' !== $problem ? 'bad' : 'muted' ) ) . '</summary>';
		if ( '' !== $problem ) {
			echo '<p class="opl-bad">' . esc_html( $problem ) . '</p>';
		}
		echo '<p>Plugin gửi ảnh sản phẩm lên mục Tải lên của tài khoản Canva, nhờ Canva tách nền, rồi lấy kết quả về kho R2. Mỗi ảnh dùng một lượt AI của gói Canva Pro. Ảnh đã gửi vẫn nằm trong mục Tải lên của Canva. Plugin không xem và không sửa được thiết kế nào.</p>';
		echo '<p><strong>Khi nào cần Canva:</strong> khi dùng các mẫu trang trí cũ có nền trắng, và khi làm ảnh bìa gian hàng. <strong>Bộ 9 Ảnh không cần Canva:</strong> AI ở trang AI dựng bộ ảnh tự làm nền trắng, bóng và màu đá. Chỉ làm Bộ 9 Ảnh thì bỏ dấu "Tự xử lý ảnh mới" để đỡ tốn lượt.</p>';
		if ( $on ) {
			$today = PhotoJob::today();
			Html::form_start( 'opl_shopee_decor_canva' );
			echo '<p><label><input type="checkbox" name="auto" value="1"' . checked( $this->canva->auto(), true, false ) . '> <strong>Tự xử lý ảnh mới:</strong> thêm sản phẩm trên website xong thì AI xem ảnh, Canva tách nền ảnh chụp riêng món hàng, kết quả nằm ở nhóm Chờ duyệt.</label> <button type="submit" class="button" name="go" value="auto">Lưu</button></p>';
			echo '<p class="opl-muted">Không giới hạn số ảnh mỗi ngày, chỉ dừng khi Canva báo hết lượt AI của tháng. Hôm nay đã tự tách ' . (int) $today['cuts'] . ' ảnh. Không ảnh nào tự lên Shopee hay website.</p>';
			if ( '' !== $today['why'] ) {
				echo '<p class="opl-bad">' . esc_html( ( $today['stop'] ? 'Hôm nay đã dừng, mai tự chạy tiếp. ' : 'Đang chờ vài phút rồi thử lại. ' ) . $today['why'] ) . '</p>';
			}
			echo '<p>Nối từ ' . esc_html( Html::date( $this->canva->connected_at() ) ) . '. <button type="submit" class="button" name="go" value="forget" onclick="return confirm(\'Ngắt kết nối Canva? Ảnh đã tách nền vẫn còn.\');">Ngắt kết nối</button></p></form></details>';
			return;
		}
		echo '<div class="opl-steps"><strong>Làm một lần, khoảng 5 phút</strong><ol><li>Mở <a href="https://www.canva.com/developers/apps" target="_blank" rel="noopener noreferrer">trang ứng dụng của Canva ↗</a> bằng tài khoản Canva Pro, bấm <strong>Create an app</strong>. Canva có thể đòi bật xác minh hai bước trước.</li>';
		echo '<li>Đặt tên bất kỳ. Ở <strong>Who can use your app?</strong> chọn <strong>Anyone on Canva</strong> (hai loại kia cần gói Enterprise, hoặc trả tiền riêng cho từng lần gọi). Cứ để ứng dụng ở dạng nháp, không cần gửi duyệt.</li>';
		echo '<li>Vào <strong>Outside Canva</strong>, bấm <strong>Start integrating</strong>. Ở <strong>Configuration</strong>, mục <strong>Scopes</strong>, bật Read và Write của dòng <code>asset</code>. Các quyền khác để trống.</li>';
		echo '<li>Ở <strong>Outside Canva → Redirect URLs</strong>, dán địa chỉ này vào ô URL 1: <br><input type="text" class="large-text code" readonly value="' . esc_attr( CanvaConfig::redirect_url() ) . '" onfocus="this.select();" aria-label="Địa chỉ dán vào Canva"></li>';
		echo '<li>Quay lại <strong>Configuration</strong>, mục <strong>Credentials</strong>: chép Client ID, bấm <strong>Generate secret</strong>, rồi dán cả hai vào đây.</li></ol></div>';
		Html::form_start( 'opl_shopee_decor_canva' );
		echo '<p><label>Client ID <input type="text" name="client_id" class="regular-text code" autocomplete="off" value="' . esc_attr( $this->canva->client_id() ) . '"></label> <label>Client secret <input type="password" name="secret" class="regular-text code" autocomplete="new-password" placeholder="' . esc_attr( $this->canva->has_app() ? 'Đã lưu. Để trống nếu không đổi.' : '' ) . '"></label></p>';
		echo '<p><button type="submit" class="button button-primary" name="go" value="save">Lưu và nối với Canva</button>' . ( $this->canva->has_app() ? ' <button type="submit" class="button" name="go" value="forget">Xóa khóa</button>' : '' ) . '</p><p class="description">Khóa được mã hóa trong cơ sở dữ liệu và không hiện lại. Bấm nút xong thì Canva hỏi có cho phép không, chọn Allow.</p></form></details>';
	}

	private function upload(): void {
		$most = min( CutStore::MAX_UPLOAD, wp_max_upload_size() );
		echo '<div class="opl-cuts__upload" data-opl-cuts="' . esc_attr( wp_create_nonce( 'opl_shopee_decor_cut' ) ) . '" data-opl-most="' . (int) $most . '"><h3>Tải ảnh đã tách nền lên</h3>';
		echo '<p>Tên tệp bắt đầu bằng mã ảnh trong Thư viện, ví dụ <code>1554-mat-day.jpg</code>. Một ảnh từng được tải lên nhiều lần thì nối các mã bằng dấu cộng: <code>1510+2095-nhan.jpg</code>. Nhận JPG nền trắng trơn, hoặc PNG, WebP nền trong, tối đa ' . esc_html( (string) size_format( $most ) ) . ' mỗi tệp. Chọn xong là tải lên ngay.</p>';
		echo '<p><label>Chọn một hoặc nhiều ảnh <input type="file" multiple accept="image/jpeg,image/png,image/webp" data-opl-cut="0"></label></p><div class="opl-cuts__said" role="status"></div></div>';
	}

	/**
	 * @param array<string,string> $buttons Value => label.
	 * @param array<int,string>    $photos  Photo => products that show it.
	 */
	private function group( string $group, string $label, string $hint, array $buttons, array $photos ): void {
		echo '<details class="opl-card opl-cuts" id="opl-cuts-' . esc_attr( $group ) . '"' . ( in_array( $group, [ self::WAIT, self::NONE, self::CUT ], true ) ? ' open' : '' ) . '><summary><strong>' . esc_html( $label ) . ' (' . count( $photos ) . ')</strong></summary><p>' . esc_html( $hint ) . '</p>';
		Html::form_start( 'opl_shopee_decor_cuts' );
		echo '<ul class="opl-deco-grid opl-cuts__grid">';
		foreach ( $photos as $photo => $products ) {
			if ( self::WAIT === $group ) {
				$this->compare( $photo, $products );
				continue;
			}
			$cut  = self::CUT === $group ? $this->decor->cuts->of( $photo ) : null;
			$full = $cut ? $this->decor->cuts->link( $photo, false ) : (string) wp_get_attachment_image_url( $photo, 'full' );
			echo '<li><a href="' . esc_url( $full ) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url( $cut ? $this->decor->cuts->link( $photo, true ) : (string) wp_get_attachment_image_url( $photo, 'medium' ) ) . '" alt="" loading="lazy" referrerpolicy="no-referrer"></a>';
			echo '<label><input type="checkbox" name="photos[]" value="' . (int) $photo . '"> #' . (int) $photo . ( $cut ? ' · ' . esc_html( (string) size_format( $cut['bytes'], 1 ) ) : '' ) . ( self::WORDS === $group && $this->decor->cuts->of( $photo ) ? ' · có bản tách nền' : '' ) . '</label><small>' . esc_html( $products ) . '</small>';
			if ( self::NONE === $group ) {
				$known = PhotoRole::saved( $photo );
				echo $known ? '<small>' . esc_html( ( PhotoRole::AI === $known['by'] ? 'AI nhận: ' : 'Đã chọn: ' ) . PhotoRole::LABELS[ $known['role'] ] ) . '</small>' : '';
				echo '<label class="button button-small opl-cuts__one">Tải ảnh tách nền lên<input type="file" class="screen-reader-text" accept="image/jpeg,image/png,image/webp" data-opl-cut="' . (int) $photo . '"></label>';
			}
			echo '</li>';
		}
		echo '</ul><p class="opl-actions"><label><input type="checkbox" data-opl-all="1"> Đánh dấu hết</label> ';
		if ( self::NONE === $group && $this->canva->connected() ) {
			echo '<button type="button" class="button button-primary" data-opl-canva="' . esc_attr( wp_create_nonce( 'opl_shopee_decor_canva_cut' ) ) . '">Tách nền bằng Canva</button> ';
		}
		foreach ( $buttons as $value => $text ) {
			echo '<button type="submit" class="button" name="go" value="' . esc_attr( $value ) . '">' . esc_html( $text ) . '</button> ';
		}
		echo '</p><div class="opl-cuts__said" role="status"></div></form></details>';
	}

	/** The photo and what Canva made of it, side by side. */
	private function compare( int $photo, string $products ): void {
		echo '<li class="opl-cuts__both"><a href="' . esc_url( (string) wp_get_attachment_image_url( $photo, 'full' ) ) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url( (string) wp_get_attachment_image_url( $photo, 'medium_large' ) ) . '" alt="Ảnh gốc" loading="lazy"></a>';
		echo '<a href="' . esc_url( $this->decor->cuts->waiting_link( $photo, false ) ) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url( $this->decor->cuts->waiting_link( $photo, true ) ) . '" alt="Đã tách nền" loading="lazy" referrerpolicy="no-referrer"></a>';
		echo '<label><input type="checkbox" name="photos[]" value="' . (int) $photo . '"> #' . (int) $photo . '</label><small>' . esc_html( $products ) . '</small></li>';
	}
}
