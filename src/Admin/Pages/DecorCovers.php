<?php
/**
 * Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh bìa gian hàng: the ready-made covers for each time of the year, with
 * several products in one scene. The owner changes the words and downloads them; Shopee has no API for this part.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class DecorCovers {

	/** Loại => tên, cỡ, dùng ở đâu. */
	const SIZES = [
		Frames::WIDE => [ 'Banner ngang', '1920×960', 'Cho banner trong Trang trí shop và trang chủ website.' ],
		Frames::TALL => [ 'Banner dọc', '1200×1500', 'Cho ảnh khổ dọc trong Trang trí shop trên điện thoại, Facebook, Zalo.' ],
		Frames::SHOP => [ 'Ảnh bìa shop', '1200×518', 'Shopee đặt tên và logo shop đè lên bên trái, nên ảnh này không có chữ.' ],
	];

	const WORDS = [
		'h1'  => 'Dòng một',
		'h2'  => 'Dòng hai',
		'sub' => 'Dòng nhỏ',
	];

	/** @var DecorConfig */
	private $config;

	public function __construct( DecorConfig $config ) {
		$this->config = $config;
	}

	public static function url( string $cover ): string {
		return CatalogDecor::url(
			[
				'part'  => 'cover',
				'cover' => $cover,
			]
		);
	}

	/** The cover that goes with this month, the one for the whole year when no occasion is near. */
	public static function season( int $month ): string {
		foreach ( Frames::covers() as $id => $cover ) {
			if ( in_array( $month, $cover['months'], true ) ) {
				return (string) $id;
			}
		}
		return (string) array_key_first( Frames::covers() );
	}

	/**
	 * @param array<string,string> $pages Address in the Seller Centre => what is there.
	 */
	public function render( string $asked, array $pages ): void {
		$covers = Frames::covers();
		$now    = self::season( (int) Time::format( time(), 'n' ) );
		$id     = isset( $covers[ $asked ] ) ? $asked : $now;
		$cover  = $covers[ $id ];
		$words  = $this->config->banner( Frames::COVERS . $id, $cover );
		echo '<div class="opl-card"><h2>1. Chọn bộ ảnh theo dịp</h2><p>Mỗi bộ bày nhiều món thật của Opalina trong một cảnh dựng riêng, có ba cỡ cùng kiểu.</p><ul class="opl-styles opl-covers">';
		foreach ( $covers as $one => $about ) {
			echo '<li><a class="opl-style' . ( $one === $id ? ' is-on" aria-current="true' : '' ) . '" href="' . esc_url( self::url( (string) $one ) ) . '">';
			echo '<img src="' . esc_url( OPL_SHOPEE_URL . 'assets/frames/' . $about['kinds'][ Frames::WIDE ]['file'] . '-s.webp?ver=' . OPL_SHOPEE_VERSION ) . '" alt="" loading="lazy"><strong>' . esc_html( $about['name'] ) . '</strong><small>' . esc_html( $about['when'] ) . '</small>';
			echo $one === $now ? wp_kses_post( Html::badge( 'Hợp lúc này', 'ok' ) ) : '';
			echo '</a></li>';
		}
		echo '</ul></div>';

		Html::form_start( 'opl_shopee_decor_banner' );
		echo '<input type="hidden" name="cover" value="' . esc_attr( $id ) . '"><div class="opl-card"><h2>2. Sửa lời, tải về: ' . esc_html( $cover['name'] ) . '</h2><p>' . esc_html( $cover['about'] ) . '</p><div class="opl-banner opl-banner--words">';
		foreach ( array_keys( self::WORDS ) as $i => $key ) {
			echo '<label>' . esc_html( self::WORDS[ $key ] ) . ' <input type="text" name="words[]" data-opl-word="' . esc_attr( $key ) . '" maxlength="' . (int) DecorConfig::MAX_BANNER . '" value="' . esc_attr( $words[ $i ] ?? '' ) . '"></label>';
		}
		echo '</div><p><button type="submit" class="button" name="go" value="save">Lưu lời của bộ này</button> <span class="description">Xóa trống cả ba ô rồi lưu để lấy lại lời có sẵn.</span></p><div class="opl-covers__sizes">';
		foreach ( self::SIZES as $kind => [ $label, $size, $hint ] ) {
			$frame = $cover['kinds'][ $kind ];
			$data  = [
				's' => Frames::COVERS . $id,
				'k' => $kind,
				'p' => [],
				't' => (object) array_combine( array_keys( self::WORDS ), array_pad( array_slice( $words, 0, 3 ), 3, '' ) ),
				'i' => [],
			];
			echo '<div class="opl-banner__one is-' . esc_attr( $kind ) . '"><h3>' . esc_html( $label . ' ' . $size ) . '</h3><p class="description">' . esc_html( $hint ) . '</p>';
			echo '<span class="opl-deco" role="img" aria-label="' . esc_attr( $label . ' ' . $cover['name'] ) . '" style="aspect-ratio:' . (int) $frame['w'] . '/' . (int) $frame['h'] . '" data-opl-deco="' . esc_attr( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) ) . '"></span>';
			echo '<p><button type="submit" class="button button-primary" name="go" value="' . esc_attr( $kind ) . '"' . disabled( '' !== Composer::problem(), true, false ) . '>Tải ' . esc_html( mb_strtolower( $label ) ) . '</button></p></div>';
		}
		echo '</div></div></form>';

		$links = [];
		foreach ( $pages as $url => $label ) {
			$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . ' ↗</a>';
		}
		echo '<div class="opl-card"><h2>3. Đưa lên Shopee</h2><p>Shopee chưa cho plugin ghi phần này, nên đưa lên bằng tay: ' . wp_kses_post( implode( ', ', $links ) ) . '.</p><ol class="opl-list"><li>Banner: thêm mục banner, tải ảnh ngang lên. Các ảnh trong cùng một banner quay vòng phải cùng cỡ.</li><li>Ảnh bìa shop: bấm sửa ảnh bìa ở đầu trang, chọn ảnh 1200×518.</li><li>Bấm lưu rồi đăng trên trang của Shopee.</li></ol></div>';
	}
}
