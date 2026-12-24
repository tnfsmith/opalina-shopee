<?php
/**
 * One product on both platforms: choose the pictures, their order, the texts and the video both sides get, then write.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\ShopeeVideo;
use Opalina\ShopeeSync\Catalog\Text;

defined( 'ABSPATH' ) || exit;

final class CatalogSyncForm {

	/** Nói với người dùng plugin tự làm gì với ảnh trước khi gửi, xem Picture. */
	const STANDARD = 'Trước khi gửi, plugin tự chỉnh ảnh theo chuẩn: khung vuông (ảnh dài được thêm nền, không bị cắt), cạnh tối đa 2000 px, dưới 2 MB, JPG hoặc PNG.';

	/**
	 * What has been written.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function result( array $draft ): void {
		$data = $draft['data'];
		$last = ContentSync::last_write( $data );
		if ( DraftRepository::DONE === $draft['state'] ) {
			$parts = self::labels( (array) ( $data['done'] ?? [] ) );
			$text  = 'Đã ghi: ' . $parts . '.';
			$more  = '';
			if ( ! empty( $data['agreed'] ) ) {
				$text = 'Đã ghi nhận hai bên thống nhất, không ghi gì lên hai sàn.';
			} elseif ( ContentSync::undone( $data ) ) {
				$text = 'Đã khôi phục: ' . $parts . '.';
				$more = ' Sản phẩm đang như trước ' . self::sync_time( $last ) . '. Xong rồi, không cần bấm gì thêm.';
			} elseif ( ! empty( $data['undo'] ) ) {
				$text = 'Đã hoàn tác lần khôi phục: ' . $parts . '.';
				$more = ' Sản phẩm lại như sau ' . self::sync_time( $last ) . '.';
			}
			echo '<div class="notice notice-success inline"><p><strong>' . esc_html( $text ) . '</strong>' . esc_html( $more ) . '</p></div>';
		}
		if ( $last ) {
			$gone = array_diff( $last['done'], array_keys( $last['want'] ) );
			echo '<p class="opl-muted">Lần ghi gần nhất: ' . Html::date( $last['at'] ) . ', ' . esc_html( self::labels( $last['done'] ) ) . '.' . ( $gone ? ' Không khôi phục được: ' . esc_html( self::labels( $gone ) ) . '.' : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * @param array<string,mixed> $last ContentSync::last_write().
	 */
	private static function sync_time( array $last ): string {
		return 'lần đồng bộ' . ( empty( $last['synced'] ) ? '' : ' lúc ' . wp_date( 'd/m/Y H:i', (int) $last['synced'] ) );
	}

	/**
	 * What the button that puts back would bring back, shown before it is pressed.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $last  ContentSync::last_write() with want.
	 */
	private static function preview( array $draft, array $last, string $button ): void {
		echo '<details class="opl-back"' . ( DraftRepository::DONE === $draft['state'] ? ' open' : '' ) . '><summary>Bấm <strong>' . esc_html( $button ) . '</strong> thì đưa trở lại:</summary>';
		foreach ( array_intersect_key( ContentSync::PARTS, $last['want'] ) as $part => $label ) {
			$value = $last['want'][ $part ];
			echo '<div class="opl-strip"><span class="opl-strip__side">' . esc_html( $label ) . '</span>';
			if ( in_array( $part, [ 'shopee_images', 'woo_images' ], true ) ) {
				self::strip( (array) $value );
			} else {
				echo '<span>' . esc_html( self::said( $part, $value ) ) . '</span>';
			}
			echo '</div>';
		}
		echo '</details>';
	}

	/**
	 * @param array<int,array<string,mixed>> $list Pictures: id (file on the website) or image and url (on Shopee).
	 */
	private static function strip( array $list ): void {
		echo '<ol>';
		foreach ( $list as $entry ) {
			$file  = (int) ( $entry['id'] ?? 0 );
			$full  = $file ? (string) wp_get_attachment_image_url( $file, 'full' ) : (string) ( $entry['url'] ?? '' );
			$small = $file ? (string) wp_get_attachment_image_url( $file, 'thumbnail' ) : CatalogContent::shopee_thumb( $full );
			if ( '' !== $full ) {
				echo '<li>';
				CatalogContent::picture( $small, $full );
				echo '</li>';
			}
		}
		echo '<li class="opl-strip__none">' . count( $list ) . ' ảnh</li></ol>';
	}

	/**
	 * @param mixed $value What ContentSync::last_write() keeps of this part.
	 */
	private static function said( string $part, $value ): string {
		switch ( $part ) {
			case 'shopee_video':
				return 'không có video';
			case 'woo_video':
				return ShopeeVideo::playing( (array) ( $value['shown'] ?? [] ) ) ? 'có video' : 'không có video';
			case 'shopee_text':
				$value = $value['text'] ?? '';
		}
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
		return '' === $text ? 'để trống' : '"' . Text::clip( $text, 160 ) . '"';
	}

	/**
	 * @param string[] $parts Keys of ContentSync::PARTS.
	 */
	private static function labels( array $parts ): string {
		return implode( ', ', array_intersect_key( ContentSync::PARTS, array_flip( $parts ) ) );
	}

	/**
	 * Buttons that need no form: compare again, put back.
	 *
	 * @param array<string,mixed> $draft Draft that is not being worked on.
	 */
	public static function buttons( array $draft ): void {
		$last     = ContentSync::last_write( $draft['data'] );
		$products = (array) ( $draft['data']['products'] ?? [] );
		if ( ! empty( $last['want'] ) ) {
			$parts  = self::labels( array_keys( $last['want'] ) );
			$button = $last['undone'] ? 'Hoàn tác lần khôi phục' : 'Khôi phục như trước lần ghi này';
			$ask    = $last['undone'] ? 'Bỏ kết quả vừa khôi phục và đưa ' . $parts . ' trở lại như sau ' . self::sync_time( $last ) . '?' : 'Đưa ' . $parts . ' về như trước ' . self::sync_time( $last ) . '? Phần sửa sau lúc đó sẽ mất.';
			self::preview( $draft, $last, $button );
			self::start( $draft, 'opl-inline' );
			echo '<button type="submit" class="button button-small" name="go" value="restore" onclick="return confirm(\'' . esc_js( $ask ) . '\');">' . esc_html( $button ) . '</button></form>';
		}
		if ( DraftRepository::DECOR === $draft['direction'] ) {
			echo '<a class="button button-small" href="' . esc_url( CatalogDecor::item_url( (int) $draft['source_id'] ) ) . '">Mở trong tab Trang trí</a> ';
			return;
		}
		self::start( $draft, 'opl-inline' );
		if ( count( $products ) > 1 ) {
			echo '<label>So với <select name="main">';
			foreach ( $products as $id ) {
				echo '<option value="' . (int) $id . '"' . selected( (int) $draft['target_id'], (int) $id, false ) . '>' . esc_html( get_the_title( (int) $id ) ) . '</option>';
			}
			echo '</select></label> ';
		}
		echo '<button type="submit" class="button button-small" name="go" value="again"' . ( DraftRepository::DRAFT === $draft['state'] ? ' onclick="return confirm(\'Đọc lại hai bên? Phần đang chọn và sửa ở đây sẽ mất.\');"' : '' ) . '>So lại từ đầu</button></form>';
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function start( array $draft, string $style ): void {
		Html::form_start( 'opl_shopee_catalog_sync', $style );
		echo '<input type="hidden" name="id" value="' . (int) $draft['id'] . '">';
	}

	/**
	 * @param array<string,mixed> $draft Draft with ContentSync data.
	 */
	public function render( int $shop_id, array $draft ): void {
		$data = $draft['data'];
		if ( DraftRepository::DONE === $draft['state'] || ! empty( $data['progress']['done'] ) || ! empty( $data['undo'] ) ) {
			return;
		}
		self::start( $draft, 'opl-draft' );
		// Nhấn Enter trong một ô thì trình duyệt bấm nút đầu tiên của biểu mẫu: phải là Lưu, không phải nút xếp lại ảnh.
		echo '<button type="submit" class="screen-reader-text" name="go" value="save" tabindex="-1" aria-hidden="true">Lưu</button>';
		$this->pictures( $data );
		$this->texts( $data );
		$this->names( $data );
		$this->video( $data );
		$this->approve( $data );
		echo '</form>';
	}

	private static function check( string $name, bool $on, string $label, bool $can = true ): void {
		echo '<label class="opl-choice"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $on && $can, true, false ) . disabled( $can, false, false ) . '> <strong>' . esc_html( $label ) . '</strong></label> ';
	}

	/* ---------- Ảnh ---------- */

	/**
	 * @param array<string,mixed> $data Draft data.
	 */
	private function pictures( array $data ): void {
		$max    = (int) $data['limits']['images'][1];
		$bundle = count( $data['products'] ) > 1;
		$resend = array_column( ContentSync::for_shopee( $data ), 'id' );
		echo '<div class="opl-card"><h2>Bộ ảnh dùng chung</h2><p>Chọn lấy ảnh của bên nào, rồi bỏ dấu hoặc đổi thứ tự bằng mũi tên nếu cần. Bên nào được đánh dấu ghi ở cuối khung này thì nhận đúng các ảnh có dấu, theo thứ tự này.</p><p>';
		foreach ( [
			'shopee' => 'Dùng bộ ảnh Shopee',
			'woo'    => 'Dùng bộ ảnh website',
			'both'   => 'Gộp cả hai, bỏ ảnh trùng',
		] as $lead => $label ) {
			$used = $lead === $data['lead'];
			echo '<button type="submit" class="button' . ( $used ? ' button-primary' : '' ) . '" name="go" value="lead_' . esc_attr( $lead ) . '"' . ( $used ? ' aria-pressed="true"' : '' ) . '>' . esc_html( $label ) . '</button> ';
		}
		echo '</p>';
		if ( ! empty( $data['state']['framed'] ) ) {
			echo '<p class="description">Có ' . (int) $data['state']['framed'] . ' ảnh giống nhau nhưng một bên đóng khung hoặc cắt khác. Dùng bộ ảnh bên nào thì bên kia nhận đúng bản của bên đó; gộp cả hai thì mỗi bên giữ bản của mình.</p>';
		}
		echo '<input type="hidden" name="has_pictures" value="1"><ol class="opl-pics" data-opl-pics="' . (int) $max . '">';
		$used = 0;
		foreach ( $data['pictures'] as $i => $picture ) {
			$used += $picture['on'] ? 1 : 0;
			self::card( (int) $i, $picture, $picture['on'] ? $used : 0, $max, $data, in_array( $picture['id'], $resend, true ) );
		}
		echo '</ol>';
		if ( ! $data['pictures'] ) {
			echo '<p class="opl-bad">Cả hai bên đều chưa có ảnh.</p>';
		}
		echo '<p>';
		self::check( 'to_shopee', $data['to_shopee'], 'Ghi bộ ảnh này lên Shopee (tối đa ' . $max . ' ảnh)' );
		self::check( 'to_woo', $data['to_woo'], 'Ghi bộ ảnh này vào website' );
		echo '</p><p class="description">' . esc_html( Picture::SQUARE === $data['ratio'] ? self::STANDARD : str_replace( 'khung vuông', 'khung 3:4', self::STANDARD ) );
		echo ' Ảnh tải từ Shopee về được lưu vào Thư viện một lần, lần sau dùng lại.' . ( $bundle ? ' Bài Shopee này bán ' . count( $data['products'] ) . ' sản phẩm: ghi vào website thì chỉ "' . esc_html( $data['current']['woo']['name'] ) . '" nhận bộ ảnh.' : '' ) . '</p></div>';
	}

	/**
	 * @param array<string,mixed> $picture One of the pictures.
	 * @param int                 $number  Its place among those used, 0 = not used.
	 * @param array<string,mixed> $data    Draft data.
	 */
	private static function card( int $i, array $picture, int $number, int $max, array $data, bool $resend ): void {
		$frame = ! empty( $picture['frame'] );
		$file  = $picture['id'] && ! ( $frame && 'shopee' === $data['lead'] ); // Hiện đúng bản sẽ dùng.
		$small = $file ? (string) wp_get_attachment_image_url( $picture['id'], 'medium' ) : CatalogContent::shopee_thumb( $picture['url'] );
		$full  = $file ? (string) wp_get_attachment_image_url( $picture['id'], 'full' ) : $picture['url'];
		$where = ! empty( $picture['extra'] ) ? [ 'Ảnh trang trí, chỉ trên Shopee', 'info' ] : ( $picture['id'] ? ( '' !== $picture['image'] ? [ 'Có ở cả hai', 'ok' ] : [ 'Chỉ có trên website', 'warn' ] ) : [ 'Chỉ có trên Shopee', 'warn' ] );
		$sizes = array_filter(
			[
				$picture['w'] ? 'web ' . $picture['w'] . '×' . $picture['h'] : '',
				$picture['sw'] ? 'Shopee ' . $picture['sw'] . '×' . $picture['sh'] : '',
			]
		);
		$grade = Picture::grade( max( $picture['w'], $picture['sw'] ), max( $picture['h'], $picture['sh'] ), $data['ratio'] );
		echo '<li class="opl-pic' . ( $picture['on'] ? '' : ' is-off' ) . '"' . ( empty( $picture['extra'] ) ? '' : ' data-opl-extra="1"' ) . '><div class="opl-pic__image">';
		echo '<a href="' . esc_url( $full ) . '" target="_blank" rel="noopener noreferrer" title="Mở ảnh lớn">';
		CatalogContent::picture( $small, $full );
		echo '</a><span class="opl-pic__role">' . esc_html( self::role( $number, $max, ! empty( $picture['extra'] ) ) ) . '</span></div>';
		echo '<div class="opl-pic__move"><button type="button" class="button button-small" data-opl-move="-1" aria-label="Đưa ảnh lên trước">←</button><input type="number" min="1" max="99" name="pos[' . (int) $i . ']" value="' . (int) ( $i + 1 ) . '" aria-label="Thứ tự của ảnh"><button type="button" class="button button-small" data-opl-move="1" aria-label="Đưa ảnh ra sau">→</button></div>';
		echo '<label><input type="checkbox" name="on[]" value="' . (int) $i . '"' . checked( $picture['on'], true, false ) . '> Dùng ảnh này</label>';
		echo '<div>' . wp_kses_post( Html::badge( $where[0], $where[1] ) );
		if ( '' !== $grade ) {
			echo ' ' . wp_kses_post( Html::badge( Picture::TINY === $grade ? 'Quá nhỏ' : 'Chưa đủ nét', Picture::TINY === $grade ? 'bad' : 'warn' ) );
		}
		echo '</div><small class="opl-muted">' . esc_html( implode( ' · ', $sizes ) );
		echo $picture['twin'] ? '<br>Trùng một ảnh phía trước' : '';
		if ( $frame ) {
			echo '<br>Hai bên khác khung: ' . esc_html(
				[
					'shopee' => 'dùng bản Shopee',
					'woo'    => 'dùng bản website',
				][ $data['lead'] ] ?? 'mỗi bên giữ bản của mình'
			) . ' (<a href="' . esc_url( $file ? $picture['url'] : (string) wp_get_attachment_image_url( $picture['id'], 'full' ) ) . '" target="_blank" rel="noopener noreferrer">xem bản kia</a>)';
		} elseif ( $resend && '' !== $picture['image'] ) {
			echo '<br>Gửi lại bản nét hơn từ website';
		}
		echo '</small></li>';
	}

	/** The same words are in assets/admin.js. */
	private static function role( int $number, int $max, bool $extra ): string {
		if ( $number < 1 ) {
			return 'Không dùng';
		}
		return 1 === $number ? 'Ảnh bìa' : ( $number > $max ? ( $extra ? 'Không đủ chỗ' : 'Chỉ lên website' ) : 'Ảnh ' . $number );
	}

	/* ---------- Mô tả, tên ---------- */

	/**
	 * @param array<string,mixed> $data Draft data.
	 */
	private function texts( array $data ): void {
		$shopee = $data['current']['shopee'];
		$woo    = $data['current']['woo'];
		$state  = $data['state'];
		echo '<div class="opl-card"><h2>Mô tả</h2><p>';
		if ( ! empty( $state['wide'] ) ) {
			echo 'Bài Shopee này bán cả ' . esc_html( implode( ', ', $state['wide'] ) ) . ' nên hai mô tả không so được. ';
		} elseif ( ContentSync::BUNDLE === $state['text'] ) {
			echo 'Bài Shopee này bán ' . count( $data['products'] ) . ' sản phẩm của website nên hai mô tả không thể giống nhau hoàn toàn. ';
		} else {
			echo 'Nội dung hai bên đang giống <strong>' . (int) $state['alike'] . '%</strong>. ';
		}
		echo 'Hai bên cùng nội dung nhưng khác cách trình bày: website có tiêu đề, danh sách, liên kết; Shopee chỉ có chữ thường. Chọn bên có bài đúng, bên kia nhận nội dung đó.</p><div class="opl-grid">';

		echo '<div><h3>Đưa bài của website lên Shopee</h3><p>';
		self::check( 'use_text_shopee', $data['texts']['shopee']['on'], 'Ghi mô tả này lên Shopee' );
		echo '</p><textarea class="large-text" rows="18" name="text_shopee" aria-label="Mô tả sẽ ghi lên Shopee" data-opl-count="' . (int) $data['limits']['description'][1] . '">' . esc_textarea( $data['texts']['shopee']['value'] ) . '</textarea>';
		echo '<p class="description">Soạn từ bài đang có trên website. Shopee không nhận liên kết và số điện thoại.</p>';
		echo '<details><summary>Mô tả đang có trên Shopee (' . (int) mb_strlen( $shopee['text'] ) . ' ký tự)</summary><div class="opl-now">' . nl2br( esc_html( '' !== $shopee['text'] ? $shopee['text'] : 'Đang trống.' ) ) . '</div></details></div>';

		echo '<div><h3>Đưa bài của Shopee vào website</h3><p>';
		self::check( 'use_text_woo', $data['texts']['woo']['on'], 'Ghi mô tả này vào website' );
		echo '</p>';
		wp_editor(
			$data['texts']['woo']['value'],
			'opl_text_woo',
			[
				'textarea_name' => 'text_woo',
				'textarea_rows' => 16,
				'media_buttons' => false,
			]
		);
		echo '<p class="description">Soạn từ bài đang có trên Shopee, thêm thông số, cam kết và hướng dẫn bảo quản như các bài khác của website. Bài cũ của website bị thay, có thể ảnh hưởng thứ hạng Google.</p>';
		echo '<details><summary>Mô tả đang có trên website</summary><div class="opl-now">' . wp_kses_post( wpautop( '' !== $woo['description'] ? $woo['description'] : 'Đang trống.' ) ) . '</div></details></div></div></div>';
	}

	/**
	 * @param array<string,mixed> $data Draft data.
	 */
	private function names( array $data ): void {
		echo '<div class="opl-card"><h2>Tên</h2><p>Hai tên không cần giống nhau. Tên nào không sửa thì giữ nguyên.</p><table class="form-table"><tbody>';
		foreach ( [
			'shopee' => [ 'Tên trên Shopee', $data['current']['shopee']['name'], $data['limits']['name'][1] ],
			'woo'    => [ 'Tên trên website', $data['current']['woo']['name'], 80 ],
		] as $side => $row ) {
			echo '<tr><th scope="row"><label for="opl-name-' . esc_attr( $side ) . '">' . esc_html( $row[0] ) . '</label></th><td><input type="text" class="large-text" id="opl-name-' . esc_attr( $side ) . '" name="name_' . esc_attr( $side ) . '" value="' . esc_attr( $data['names'][ $side ] ) . '" data-opl-count="' . (int) $row[2] . '">';
			echo $data['names'][ $side ] !== $row[1] ? '<p class="description">Đang là: ' . esc_html( $row[1] ) . '</p>' : '';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/* ---------- Video ---------- */

	/**
	 * @param array<string,mixed> $data Draft data.
	 */
	private function video( array $data ): void {
		$shopee  = $data['current']['shopee']['video'];
		$choices = $data['video']['choices'];
		echo '<div class="opl-card"><h2>Video</h2><input type="hidden" name="has_video" value="1"><p>Shopee nhận một video cho mỗi sản phẩm: tệp MP4, dài ' . (int) ShopeeVideo::SECONDS[0] . '–' . (int) ShopeeVideo::SECONDS[1] . ' giây, nặng tối đa 30 MB, cạnh dài tối đa ' . (int) ShopeeVideo::MAX_SIDE . ' px.</p><div class="opl-grid"><div><h3>Đưa lên Shopee</h3>';
		if ( $choices ) {
			echo '<p><select name="video" class="opl-wide" aria-label="Video trong thư viện"><option value="0">Chọn video trong thư viện</option>';
			foreach ( $choices as $video ) {
				$facts = array_filter( [ $video['seconds'] ? $video['seconds'] . ' giây' : '', round( $video['bytes'] / 1048576, 1 ) . ' MB', $video['w'] ? $video['w'] . '×' . $video['h'] : '' ] );
				echo '<option value="' . (int) $video['id'] . '"' . selected( $data['video']['id'], $video['id'], false ) . '>' . esc_html( $video['name'] . ' (' . implode( ', ', $facts ) . ')' . ( $video['problems'] ? ' – chưa đạt: ' . implode( '; ', $video['problems'] ) : '' ) ) . '</option>';
			}
			echo '</select></p>';
		} else {
			echo '<p class="opl-muted">Thư viện chưa có video MP4 nào. Tải video lên ở Thư viện → Tải tệp mới rồi bấm So lại từ đầu.</p>';
		}
		self::check( 'video_to_shopee', $data['video']['to_shopee'], $shopee ? 'Thay video đang có trên Shopee' : 'Gửi video này lên Shopee', (bool) $choices );
		echo '</div><div><h3>Đưa vào website</h3>';
		if ( $shopee ) {
			echo '<p>' . ( '' !== $shopee['cover'] ? '<img class="opl-thumb" alt="" referrerpolicy="no-referrer" src="' . esc_url( $shopee['cover'] ) . '">' : '' ) . '<a href="' . esc_url( $shopee['url'] ) . '" target="_blank" rel="noopener noreferrer">Video đang có trên Shopee ↗</a>' . ( $shopee['seconds'] ? ', ' . (int) $shopee['seconds'] . ' giây' : '' ) . '</p>';
		} else {
			echo '<p class="opl-muted">Sản phẩm này chưa có video trên Shopee.</p>';
		}
		self::check( 'video_to_woo', $data['video']['to_woo'], 'Tải video này về website', (bool) $shopee );
		echo '<p class="description">' . ( ShopeeVideo::theme_shows_videos() ? 'Video hiện ở ảnh cuối của bộ ảnh sản phẩm, ảnh bìa giữ nguyên.' : 'Giao diện website không phải WoodMart: video chỉ được lưu vào Thư viện, chưa tự hiện ở trang sản phẩm.' ) . '</p></div></div></div>';
	}

	/* ---------- Duyệt ---------- */

	/**
	 * @param array<string,mixed> $data Draft data.
	 */
	private function approve( array $data ): void {
		$wants = ContentSync::wants( $data );
		echo '<div class="opl-card"><h2>Sẽ ghi những gì</h2>';
		if ( $wants ) {
			echo '<ul class="ul-disc">';
			foreach ( $wants as $part => $value ) {
				$new = is_array( $value ) && in_array( $part, [ 'shopee_images', 'woo_images' ], true ) ? count( array_filter( array_column( $value, 'shopee_images' === $part ? 'id' : 'url' ) ) ) : 0;
				echo '<li>' . esc_html( ContentSync::PARTS[ $part ] . ( in_array( $part, [ 'shopee_images', 'woo_images' ], true ) ? ': ' . count( $value ) . ' ảnh' . ( $new ? ', trong đó ' . $new . ' ảnh mới' : ', chỉ đổi thứ tự hoặc bớt ảnh' ) : '' ) ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>Chưa có phần nào được chọn để ghi.</p>';
		}
		echo '<p class="opl-muted">Danh sách này theo lần lưu gần nhất; phần vừa sửa ở trên được tính khi bấm Lưu hoặc Đồng bộ. Trước khi ghi, plugin giữ lại ảnh và bài cũ để khôi phục.</p></div>';
		echo '<p class="opl-draft__go"><button type="submit" class="button" name="go" value="save">Lưu và kiểm tra lại</button> <button type="submit" class="button" name="go" value="agree" onclick="return confirm(\'Coi hai bên đã thống nhất và không ghi gì? Khi một bên thay đổi, sản phẩm sẽ hiện lại trong danh sách cần xem.\');">Hai bên đã đúng, không ghi gì</button> ';
		echo '<button type="submit" class="button button-primary" name="go" value="create" onclick="return confirm(\'Ghi các phần đang chọn lên sản phẩm đang bán? Giá, tồn kho và SKU không đổi. Khôi phục lại được sau khi ghi.\');">Đồng bộ các phần đã chọn</button></p>';
	}
}
