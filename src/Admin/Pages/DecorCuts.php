<?php
/**
 * "Ảnh tách nền" part of the "Trang trí" tab: which photos of the products have a cut-out in the bucket, which stay as
 * they are, which still need one, and the place to upload them.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;

defined( 'ABSPATH' ) || exit;

final class DecorCuts {

	const NONE  = 'none';
	const CUT   = 'cut';
	const KEEP  = 'keep';
	const WHITE = 'white';
	const WORDS = 'words';

	/** Tên nhóm, lời giải thích, các nút. */
	const GROUPS = [
		self::NONE  => [
			'Chưa có ảnh tách nền',
			'Tải ảnh gốc về, tách nền (ví dụ bằng Canva Pro) rồi tải lên. Ảnh người mẫu đeo trang sức thì đánh dấu giữ nguyên nền. Ảnh đã có chữ, giá hoặc khung thì đánh dấu ảnh có chữ.',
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

	/** @var DecorRows */
	private $decor;

	public function __construct( DecorRows $decor ) {
		$this->decor = $decor;
	}

	/**
	 * What there is of one photo.
	 */
	private function state( int $photo ): string {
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
			echo '<div class="opl-card"><h2>Ảnh tách nền</h2><p>Ảnh tách nền được cất trong kho riêng trên Cloudflare R2. Nối kho ở <a href="' . esc_url( CatalogDecor::url( [ 'part' => 'sets' ] ) ) . '">Kho ảnh R2</a> trước.</p></div>';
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
		echo '<div class="opl-card"><h2>Ảnh tách nền</h2><p>Mẫu <strong>Nền Trắng Tách Nền</strong> đặt món hàng đã tách nền lên trang trắng trơn. Ảnh gốc trong Thư viện không bao giờ bị sửa; ảnh tách nền nằm riêng trong kho R2.</p>';
		$facts = [];
		foreach ( self::GROUPS as $group => [ $label ] ) {
			$facts[ $label ] = '<strong>' . count( $groups[ $group ] ) . '</strong> trên ' . count( $names ) . ' ảnh sản phẩm';
		}
		Html::kv( $facts );
		$this->upload();
		echo '</div>';
		foreach ( self::GROUPS as $group => [ $label, $hint, $buttons ] ) {
			if ( $groups[ $group ] ) {
				$this->group( $group, $label, $hint, $buttons, $groups[ $group ] );
			}
		}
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
		echo '<details class="opl-card opl-cuts" id="opl-cuts-' . esc_attr( $group ) . '"' . ( in_array( $group, [ self::NONE, self::CUT ], true ) ? ' open' : '' ) . '><summary><strong>' . esc_html( $label ) . ' (' . count( $photos ) . ')</strong></summary><p>' . esc_html( $hint ) . '</p>';
		Html::form_start( 'opl_shopee_decor_cuts' );
		echo '<ul class="opl-deco-grid opl-cuts__grid">';
		foreach ( $photos as $photo => $products ) {
			$cut  = self::CUT === $group ? $this->decor->cuts->of( $photo ) : null;
			$full = $cut ? $this->decor->cuts->link( $photo, false ) : (string) wp_get_attachment_image_url( $photo, 'full' );
			echo '<li><a href="' . esc_url( $full ) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url( $cut ? $this->decor->cuts->link( $photo, true ) : (string) wp_get_attachment_image_url( $photo, 'medium' ) ) . '" alt="" loading="lazy" referrerpolicy="no-referrer"></a>';
			echo '<label><input type="checkbox" name="photos[]" value="' . (int) $photo . '"> #' . (int) $photo . ( $cut ? ' · ' . esc_html( (string) size_format( $cut['bytes'], 1 ) ) : '' ) . ( self::WORDS === $group && $this->decor->cuts->of( $photo ) ? ' · có bản tách nền' : '' ) . '</label><small>' . esc_html( $products ) . '</small>';
			if ( self::NONE === $group ) {
				echo '<label class="button button-small opl-cuts__one">Tải ảnh tách nền lên<input type="file" class="screen-reader-text" accept="image/jpeg,image/png,image/webp" data-opl-cut="' . (int) $photo . '"></label>';
			}
			echo '</li>';
		}
		echo '</ul><p class="opl-actions"><label><input type="checkbox" data-opl-all="1"> Đánh dấu hết</label> ';
		foreach ( $buttons as $value => $text ) {
			echo '<button type="submit" class="button" name="go" value="' . esc_attr( $value ) . '">' . esc_html( $text ) . '</button> ';
		}
		echo '</p></form></details>';
	}
}
