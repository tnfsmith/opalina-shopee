<?php
/**
 * Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh bìa gian hàng: the ready-made covers for each time of the year, in the
 * sizes the shop decoration page of Shopee takes, three pictures for each place. The owner changes the words and downloads
 * them one by one or all in one file; Shopee has no API for this part.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class DecorCovers {

	/** Loại => tên, dùng thế nào. */
	const KINDS = [
		Frames::WIDE   => [ 'Banner ngang', 'Thấy trọn trên cả máy tính và điện thoại. Dùng được cho trang chủ website.' ],
		Frames::SQUARE => [ 'Banner vuông', 'To gấp đôi banner ngang khi khách xem bằng điện thoại.' ],
		Frames::SHOP   => [ 'Ảnh bìa', 'Không có chữ và logo, vì Shopee đặt tên shop, ô tìm kiếm và nút bấm đè lên. Món hàng nằm đúng khoảng trống còn lại, nền luôn đậm để chữ trắng của Shopee dễ đọc. Hai hình dưới cho thấy khách sẽ nhìn thấy gì.' ],
		Frames::CARD   => [ 'Banner tab Sản phẩm', 'Đứng xen giữa các sản phẩm, ở vị trí thứ 6 và thứ 11.' ],
	];

	/** Banner ở tab Sản phẩm không được nặng hơn mức này. */
	const CARD_BYTES = 300000;

	/** Tệp tải về, đúng cỡ của từng chỗ trong Trang trí shop: loại, rộng, cao, nặng nhất, chỗ dùng. */
	const PLACES = [
		'wide'       => [
			'kind' => Frames::WIDE,
			'w'    => 2000,
			'h'    => 1000,
			'most' => Picture::MAX_BYTES,
			'for'  => 'Banner quay vòng, tỷ lệ 2:1',
		],
		'wide-1200'  => [
			'kind' => Frames::WIDE,
			'w'    => 1200,
			'h'    => 600,
			'most' => Picture::MAX_BYTES,
			'for'  => 'Banner 1 hình ảnh, Banner tổng hợp',
		],
		'square'     => [
			'kind' => Frames::SQUARE,
			'w'    => 2000,
			'h'    => 2000,
			'most' => Picture::MAX_BYTES,
			'for'  => 'Banner quay vòng, tỷ lệ 1:1',
		],
		'square-600' => [
			'kind' => Frames::SQUARE,
			'w'    => 600,
			'h'    => 600,
			'most' => Picture::MAX_BYTES,
			'for'  => 'Banner nhiều hình ảnh',
		],
		'shop'       => [
			'kind' => Frames::SHOP,
			'w'    => 1200,
			'h'    => 518,
			'most' => Picture::MAX_BYTES,
			'for'  => 'Ảnh bìa, máy tính và điện thoại',
		],
		'card'       => [
			'kind' => Frames::CARD,
			'w'    => 720,
			'h'    => 1108,
			'most' => self::CARD_BYTES,
			'for'  => 'Tab Sản phẩm',
		],
	];

	/** Shopee đòi gì ở từng chỗ, đọc trong trang Trang trí shop: chỗ, cỡ ảnh, nặng nhất, số ảnh, tệp hợp với chỗ đó. */
	const RULES = [
		[ 'Ảnh bìa', '1200×518', '2 MB', '1 ảnh, máy tính và điện thoại dùng cùng cỡ', 'Ảnh bìa' ],
		[ 'Banner quay vòng', 'Tỷ lệ 2:1, 16:9, 1:1 hoặc tùy chỉnh. Mỗi cạnh tối đa 2000', '2 MB', '1 đến 6 ảnh cùng tỷ lệ, mỗi ảnh gắn một đường dẫn', 'Banner ngang 2000×1000 hoặc Banner vuông 2000×2000' ],
		[ 'Banner 1 hình ảnh', 'Ngang 1200, cao 100 đến 4800', '2 MB', '1 ảnh, 1 đường dẫn', 'Banner ngang 1200×600' ],
		[ 'Banner tổng hợp', 'Ngang 1200, cao 100 đến 4800', '2 MB', '1 ảnh, tới 10 đường dẫn', 'Banner ngang 1200×600' ],
		[ 'Banner nhiều hình ảnh', 'Nên dùng 600×600', '2 MB', '2 đến 4 ảnh cao bằng nhau', 'Banner vuông 600×600' ],
		[ 'Tab Sản phẩm', '720×1108', '300 KB', '2 ảnh', 'Banner tab Sản phẩm' ],
	];

	/** Tên từng ô lời, theo thứ tự của DecorPlan::BANNER. Các ô sau đó là nhãn của từng món. */
	const WORDS = [ 'Dòng một', 'Dòng hai', 'Dòng nhỏ', 'Dòng ở góc trên' ];

	/** Hai nhóm trên trang: có phải kiểu phẳng không => tên, một câu nói rõ. */
	const GROUPS = [
		1 => [ 'Kiểu phẳng, tinh giản', 'Một màu nền, chữ lớn, món hàng đã tách nền xếp thoáng, mỗi món một nhãn. Dùng được quanh năm.' ],
		0 => [ 'Cảnh dựng theo dịp', 'Món hàng bày trong một cảnh có lụa, đá, hoa, hợp với từng mùa.' ],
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

	/** Which set the page shows: the one asked for, or the one that goes with this month. */
	public static function opened( string $asked ): string {
		return isset( Frames::covers()[ $asked ] ) ? $asked : self::season( (int) Time::format( time(), 'n' ) );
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
		$id     = self::opened( $asked );
		$cover  = $covers[ $id ];
		$shots  = Frames::shots( $cover );
		$words  = [];
		foreach ( $shots as $n => $shot ) {
			$words[ $n ] = $this->config->banner( Frames::cover_key( $id, $n ), $shot );
		}
		echo '<div class="opl-card"><h2>1. Chọn bộ ảnh</h2><p>' . count( $covers ) . ' bộ. Mỗi bộ có ba ảnh khác nhau cho từng chỗ: banner ngang, banner vuông, ảnh bìa và banner tab Sản phẩm. Ảnh bày món thật của Opalina, đúng cỡ Trang trí shop của Shopee.</p>';
		foreach ( self::GROUPS as $flat => [ $group, $hint ] ) {
			echo '<h3>' . esc_html( $group ) . '</h3><p class="description">' . esc_html( $hint ) . '</p>';
			$this->choices( $covers, $flat, $id, $now );
		}
		echo '</div>';

		Html::form_start( 'opl_shopee_decor_banner' );
		$off = disabled( '' !== Composer::problem(), true, false );
		echo '<button type="submit" name="go" value="save" hidden></button>'; // Bấm Enter trong ô lời là lưu, không phải tải tệp.
		echo '<input type="hidden" name="cover" value="' . esc_attr( $id ) . '"><div class="opl-card" id="opl-cover"><h2>2. Xem và tải về: ' . esc_html( $cover['name'] ) . '</h2><p>' . esc_html( $cover['about'] ) . '</p>';
		echo '<p class="opl-covers__all"><button type="submit" class="button button-primary" name="go" value="zip"' . $off . '>Tải cả bộ (.zip)</button> <span class="description">' . count( $shots ) * count( self::PLACES ) . ' tệp JPG xếp sẵn theo từng chỗ, đủ mọi cỡ. Bấm xong chờ một lúc để máy chủ ghép.</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $off là thuộc tính disabled, phần còn lại là số.
		foreach ( self::KINDS as $kind => [ $label, $hint ] ) {
			echo '<h3>' . esc_html( $label ) . '</h3><p class="description">' . esc_html( $hint ) . '</p><div class="opl-shots is-' . esc_attr( $kind ) . '">';
			foreach ( $shots as $n => $shot ) {
				$picture = self::picture( Frames::cover_key( $id, $n ), $kind, $label . ' ' . $cover['name'] . ', ảnh ' . $n, $shot['kinds'][ $kind ], $words[ $n ] );
				echo '<div class="opl-shots__one"><strong>Ảnh ' . (int) $n . '</strong>';
				if ( Frames::SHOP === $kind ) {
					self::as_seen( $picture );
				} else {
					echo $picture; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã mã hóa trong picture().
				}
				echo '<ul class="opl-covers__get">';
				foreach ( self::PLACES as $go => $place ) {
					if ( $kind === $place['kind'] ) {
						echo '<li><button type="submit" class="button" name="go" value="' . esc_attr( $go . '.' . $n ) . '"' . $off . '>Tải ' . (int) $place['w'] . '×' . (int) $place['h'] . '</button> <span>' . esc_html( $place['for'] ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $off là thuộc tính disabled.
					}
				}
				echo '</ul></div>';
			}
			echo '</div>';
		}
		echo '</div><div class="opl-card"><h2>3. Sửa lời trên ảnh</h2><p>Lời đã có sẵn, sửa hay không đều được. Gõ tới đâu, ảnh đổi tới đó; tải về lúc này là có lời mới.</p>';
		foreach ( $shots as $n => $shot ) {
			$key = Frames::cover_key( $id, $n );
			echo '<details class="opl-words" data-opl-words="' . esc_attr( $key ) . '"' . ( 1 === $n ? ' open' : '' ) . '><summary>Ảnh ' . (int) $n . ': ' . esc_html( trim( $words[ $n ][0] . ' ' . $words[ $n ][1] ) ) . '</summary><div class="opl-words__in">';
			echo self::picture( $key, Frames::WIDE, 'Lời đang sửa của ảnh ' . $n, $shot['kinds'][ Frames::WIDE ], $words[ $n ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã mã hóa trong picture().
			echo '<div class="opl-banner opl-banner--words">';
			foreach ( $shot['banner'] as $i => $ready ) {
				self::field( $n, (int) $i, $ready, $words[ $n ][ $i ] ?? '' );
			}
			echo '</div></div></details>';
		}
		echo '<p><button type="submit" class="button button-primary" name="go" value="save">Lưu lời của bộ này</button> <span class="description">Muốn lấy lại lời có sẵn của một ảnh thì xóa trống ba ô đầu của ảnh đó rồi lưu.</span></p></div></form>';
		$this->how_to( $pages );
	}

	/**
	 * The covers of one group to choose from, each with the words it has now.
	 *
	 * @param array<string,array<string,mixed>> $covers Frames::covers().
	 * @param int                               $flat   1 = without a scene.
	 * @param string                            $id     The one that is open.
	 * @param string                            $now    The one that goes with this month.
	 */
	private function choices( array $covers, int $flat, string $id, string $now ): void {
		echo '<ul class="opl-styles opl-covers">';
		foreach ( $covers as $one => $about ) {
			if ( ( $about['flat'] ?? 0 ) !== $flat ) {
				continue;
			}
			echo '<li><a class="opl-style' . ( $one === $id ? ' is-on" aria-current="true' : '' ) . '" href="' . esc_url( self::url( (string) $one ) . '#opl-cover' ) . '">';
			echo self::picture( Frames::cover_key( (string) $one, 1 ), Frames::WIDE, 'Mẫu ' . $about['name'], $about['kinds'][ Frames::WIDE ], $this->config->banner( Frames::COVERS . $one, $about ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã mã hóa trong picture().
			echo '<strong>' . esc_html( $about['name'] ) . '</strong><small>' . esc_html( $about['when'] ) . '</small>';
			echo $one === $now ? wp_kses_post( Html::badge( 'Hợp lúc này', 'ok' ) ) : '';
			echo '</a></li>';
		}
		echo '</ul>';
	}

	/** One text of the cover; a place this cover does not have is only passed on, so that the others keep their number. */
	private static function field( int $shot, int $i, string $ready, string $text ): void {
		$line = $i < DecorConfig::TITLES;
		$name = 'words[' . $shot . '][]';
		if ( $line && $i > 2 && '' === $ready ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="">';
			return;
		}
		echo '<label>' . esc_html( $line ? self::WORDS[ $i ] : 'Nhãn món ' . ( $i - DecorConfig::TITLES + 1 ) ) . ' <input type="text" name="' . esc_attr( $name ) . '" data-opl-word="' . esc_attr( DecorPlan::BANNER[ $i ] ) . '" maxlength="' . (int) DecorConfig::MAX_BANNER . '" value="' . esc_attr( $text ) . '"' . ( $line ? '' : ' placeholder="' . esc_attr( $ready ) . '"' ) . '></label>';
	}

	/**
	 * One of the pictures, drawn by the browser with the words as they are typed.
	 *
	 * @param string              $key   Frames::cover_key().
	 * @param array<string,mixed> $frame Frames::covers() kind.
	 * @param string[]            $words Words.
	 */
	private static function picture( string $key, string $kind, string $name, array $frame, array $words ): string {
		$data = [
			's' => $key,
			'k' => $kind,
			'p' => [],
			't' => (object) DecorPlan::words( $frame, [], '', $words )[0],
			'i' => [],
		];
		return '<span class="opl-deco" role="img" aria-label="' . esc_attr( $name ) . '" style="aspect-ratio:' . (int) $frame['w'] . '/' . (int) $frame['h'] . '" data-opl-deco="' . esc_attr( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) ) . '"></span>';
	}

	/**
	 * The cover under what Shopee puts on top of it.
	 *
	 * @param string $picture picture().
	 */
	private static function as_seen( string $picture ): void {
		$name = get_bloginfo( 'name' );
		$name = mb_strlen( $name ) > 14 ? 'Tên shop' : $name;
		echo '<div class="opl-seen">';
		foreach ( [
			'phone' => 'Trên điện thoại',
			'pc'    => 'Trên máy tính',
		] as $on => $label ) {
			echo '<figure><div class="opl-seen__one is-' . esc_attr( $on ) . '">';
			echo $picture; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã mã hóa trong picture().
			echo '<div aria-hidden="true">' . ( 'phone' === $on ? '<i class="is-search">Tìm trong shop</i>' : '' ) . '<i class="is-face"></i><b>' . esc_html( $name ) . '</b><i class="is-follow">+ Theo dõi</i><i class="is-chat">Chat</i></div></div><figcaption>' . esc_html( $label ) . '</figcaption></figure>';
		}
		echo '</div>';
	}

	/**
	 * What Shopee asks for, and the steps there.
	 *
	 * @param array<string,string> $pages Address in the Seller Centre => what is there.
	 */
	private function how_to( array $pages ): void {
		$links = [];
		foreach ( $pages as $url => $label ) {
			$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . ' ↗</a>';
		}
		echo '<div class="opl-card"><h2>4. Đưa lên Shopee</h2><p>Shopee chưa cho plugin ghi phần này, nên đưa lên bằng tay: ' . wp_kses_post( implode( ', ', $links ) ) . '.</p><ol class="opl-list">';
		foreach ( [
			'Thẻ Trang chủ có hai bản riêng: Phiên bản di động và Phiên bản máy tính. Sửa cả hai thì khách nào cũng thấy ảnh mới.',
			'Ảnh bìa: bấm vào ảnh ở đầu bản đang sửa, tải tệp 1200×518 lên. Mỗi lúc chỉ hiện một ảnh; ba ảnh của một bộ để thay phiên.',
			'Banner quay vòng: chọn tỷ lệ trước, 2:1 cho banner ngang hoặc 1:1 cho banner vuông, rồi mới tải ảnh. Một khối chứa tới sáu ảnh: đưa đủ ba ảnh của một bộ, hoặc ghép hai bộ. Gắn cho mỗi ảnh một đường dẫn tới danh mục hoặc sản phẩm.',
			'Mỗi loại banner đặt được tới mười khối trên một trang. Muốn trang dài mà không lặp ảnh thì mỗi khối dùng một bộ.',
			'Tab Sản phẩm: mở thẻ Sản phẩm trong Trang trí shop, tải hai ảnh 720×1108, chọn hai trong ba ảnh của một bộ.',
			'Bấm Lưu mới chỉ là bản nháp. Xem trước xong thì bấm Áp dụng, lúc đó khách mới thấy.',
		] as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><h3>Shopee nhận ảnh thế nào</h3><table class="widefat striped opl-sets"><thead><tr><th>Chỗ</th><th>Cỡ ảnh (px)</th><th>Nặng nhất</th><th>Số ảnh</th><th>Dùng tệp</th></tr></thead><tbody>';
		foreach ( self::RULES as [ $place, $size, $most, $count, $file ] ) {
			echo '<tr><td><strong>' . esc_html( $place ) . '</strong></td><td data-label="Cỡ ảnh">' . esc_html( $size ) . '</td><td data-label="Nặng nhất">' . esc_html( $most ) . '</td><td data-label="Số ảnh">' . esc_html( $count ) . '</td><td data-label="Dùng tệp">' . esc_html( $file ) . '</td></tr>';
		}
		echo '</tbody></table><p class="description">Xem trong trang Trang trí shop ngày 26/12/2026. Mọi chỗ đều nhận JPG và PNG; tệp tải từ đây là JPG.</p></div>';
	}
}
