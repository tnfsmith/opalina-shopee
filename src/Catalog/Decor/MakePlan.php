<?php
/**
 * A set of nine for a new product, drawn by the AI the shop is connected to: what is drawn, in which order, after which
 * approved set, and with which words. Everything that can be written down once is written here, so that another model gets
 * the same order. The AI makes the piece only; logo, words, ruler, gift box and warranty never come from it.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class MakePlan {

	/** Tấm AI vẽ, theo thứ tự: tấm nhìn gần xong trước để các góc sau theo đúng món đó. */
	const DRAWN = [ 3, 1, 5, 6, 7 ];

	/** Tấm lấy nguyên từ một bộ đã duyệt cùng loại. */
	const SHARED = [ 8, 9 ];

	/** Một tấm được vẽ tự động nhiều nhất chừng này lần. */
	const TRIES = 4;

	/** AI đọc nhiều nhất chừng này ảnh chụp, mỗi tấm gửi đi vẽ nhiều nhất chừng này ảnh. */
	const PHOTOS = 5;
	const SENT   = 3;

	const RING     = 'ring';
	const EARRING  = 'earring';
	const PENDANT  = 'pendant';
	const CHAIN    = 'chain';
	const BRACELET = 'bracelet';

	/** Loại món theo tên. Mặt dây đứng trước dây chuyền. */
	const TYPES = [
		self::EARRING  => [ 'bông tai|khuyên tai|hoa tai', 'Bông tai', 'a pair of ear studs or earrings' ],
		self::BRACELET => [ 'lắc tay|vòng tay|lắc chân', 'Lắc tay', 'a bracelet' ],
		self::PENDANT  => [ 'mặt dây', 'Mặt dây', 'a pendant' ],
		self::CHAIN    => [ 'dây chuyền|vòng cổ|choker', 'Dây chuyền', 'a necklace' ],
		self::RING     => [ 'nhẫn', 'Nhẫn', 'a ring' ],
	];

	/** Đá nhạt hơn màu chuẩn: câu cho người xem, câu cho AI. */
	const PALE = [
		'Viên đá nhạt hơn màu chuẩn.',
		'The main stone is too pale or has whitish, grey or brownish patches. Make its colour deep, full and even through the whole stone; keep its facets, outline and prongs. The right colour: ',
	];

	/**
	 * Đá chủ: tên trong bảng thông số, từ nhận ra trong tên sản phẩm, lời tả màu cho AI, góc màu, độ sáng và độ đậm ít nhất (null =
	 * không đo được bằng màu), ảnh mẫu (sản phẩm đã duyệt, khung viên đá ở tấm 03). Số đo giữ giống docs/trang-tri/chuan-9-anh.json.
	 */
	const STONES = [
		'MSG' => [
			'name'   => 'Moissanite xanh lá',
			'find'   => 'moissanite\s+xanh',
			'is'     => 'green moissanite',
			'colour' => 'deep, rich emerald to bluish teal green, dark green depths, bright green and cyan flashes, a few tiny golden sparks. Never yellow-green, olive, pale or milky',
			'hue'    => 142,
			'light'  => [ 30, 85 ],
			'deep'   => 0.65,
			'sample' => [ 1538, 748, 1064, 1248, 1560 ],
		],
		'MSW' => [
			'name'   => 'Moissanite trắng',
			'find'   => 'moissanite',
			'is'     => 'colourless white moissanite',
			'colour' => 'completely colourless and water-clear, bright white flashes beside clear light-grey and darker grey facets, so that the stone stands out from the silver. Never yellowish, blue or milky',
			'hue'    => null,
			'light'  => null,
			'sample' => [ 1536, 748, 1064, 1248, 1560 ],
		],
		'AME' => [
			'name'   => 'Amethyst',
			'find'   => 'amethyst|thạch anh tím',
			'is'     => 'natural purple amethyst',
			'colour' => 'deep, cool violet to royal purple, dark violet depths, lighter lavender flashes. Never pink, magenta, brownish or grey',
			'hue'    => 278,
			'light'  => [ 25, 90 ],
			'deep'   => 0.55,
			'sample' => [ 1534, 748, 1064, 1248, 1560 ],
		],
		'GAR' => [
			'name'   => 'Garnet',
			'find'   => 'garnet|ngọc hồng lựu',
			'is'     => 'natural red garnet',
			'colour' => 'deep, rich garnet red, dark wine-red depths, bright orange-red flashes. Never pale, flat orange, brownish or black',
			'hue'    => 5,
			'light'  => [ 15, 60 ],
			'deep'   => 0.8,
			'sample' => [ 1530, 748, 1064, 1248, 1560 ],
		],
		'CIT' => [
			'name'   => 'Citrine',
			'find'   => 'citrine|thạch anh vàng',
			'is'     => 'natural golden citrine',
			'colour' => 'warm, saturated golden amber yellow, deep honey-orange depths, bright yellow flashes. Never pale lemon, brown or greenish',
			'hue'    => 38,
			'light'  => [ 105, 170 ],
			'deep'   => 0.8,
			'sample' => [ 1532, 748, 1064, 1248, 1560 ],
		],
		'PER' => [
			'name'   => 'Peridot',
			'find'   => 'peridot',
			'is'     => 'natural green peridot',
			'colour' => 'fresh, lively yellow-green, darker olive-green depths, bright lime flashes. Never emerald, bluish, brown or pale',
			'hue'    => 71,
			'light'  => [ 110, 165 ],
			'deep'   => 0.44,
			'sample' => [ 3671, 325, 762, 758, 1187 ],
		],
		'TPZ' => [
			'name'   => 'Topaz',
			'find'   => 'topaz',
			'is'     => 'natural blue topaz',
			'colour' => 'bright, clear Swiss blue, light sky-blue and aqua flashes beside deeper blue facets. Never green, turquoise, navy, pale or grey',
			'hue'    => 197,
			'light'  => [ 85, 150 ],
			'deep'   => 0.7,
			'sample' => [ 3665, 688, 1080, 1312, 1600 ],
		],
		'PRG' => [
			'name'   => 'Ngọc trai vàng',
			'find'   => 'ngọc trai[^–—|(]*vàng',
			'is'     => 'golden pearl',
			'colour' => 'natural soft golden pearl with a deep satin lustre, a soft bright highlight and gentle creamy edges. Never orange, metallic or flat',
			'hue'    => null,
			'light'  => null,
			'sample' => [ 3223, 612, 675, 1456, 1521 ],
		],
		'PRL' => [
			'name'   => 'Ngọc trai',
			'find'   => 'ngọc trai',
			'is'     => 'white cultured pearl',
			'colour' => 'white with a delicate rose overtone and creamy edges, deep satin lustre, one soft bright highlight. Never chalky, grey or plastic',
			'hue'    => null,
			'light'  => null,
			'sample' => [ 1539, 604, 792, 1404, 1608 ],
		],
	];

	/** Không có đá hay ngọc. */
	const PLAIN = 'KHONG';

	/** Loại đá khác: người dùng tự tả màu. */
	const OTHER = 'KHAC';

	/** Nhóm của một dòng hàng. Ngọc, đá và món không đá cần khuôn khác nhau. */
	const GROUPS = [
		'da'    => 'đá quý và Moissanite',
		'ngoc'  => 'ngọc trai',
		'khong' => 'không đá',
	];

	/**
	 * Bộ mẫu từng dòng: sản phẩm có bộ chủ shop đã duyệt, bộ chuẩn nhất đứng đầu. Dòng không ghi ở đây là shop chưa bán món nào,
	 * nên chưa có ảnh chụp thật để làm bộ mẫu: tạm theo khuôn gần nhất cùng loại món.
	 */
	const LINES = [
		self::RING     => [ 'da' => [ 1521, 1524 ] ],
		self::EARRING  => [ 'da' => [ 1544, 1527 ] ],
		self::PENDANT  => [
			'da'   => [ 1530, 1555, 3653 ],
			'ngoc' => [ 3223, 3248 ],
		],
		self::CHAIN    => [
			'ngoc'  => [ 1539, 2859 ],
			'khong' => [ 2740 ],
		],
		self::BRACELET => [ 'ngoc' => [ 3180, 3233 ] ],
	];

	/** Tấm 09 có GRA gọi tên loại món. Loại chưa có bộ Moissanite nào thì dùng tấm dựng sẵn này, cùng cách đặt với các bộ đã duyệt. */
	const GRA = [
		self::CHAIN    => '09-gra-day-chuyen.jpg',
		self::BRACELET => '09-gra-lac-tay.jpg',
	];

	/** Đá làm ra chứ không khai thác: không hứa phiếu kiểm định đá thiên nhiên. */
	const MADE = '/nhân tạo|tổng hợp|phòng thí nghiệm|\blab\b|\bcz\b|cubic/u';

	/** Góc chụp từng tấm, theo bộ mẫu từng loại. Ảnh mẫu gửi kèm nói rõ hơn lời. */
	const ANGLES = [
		self::RING     => [
			1 => 'standing upright, seen straight from the front, the whole ring in view',
			3 => 'from the front and a little from above, the stone facing the camera, the whole band in view',
			5 => 'turned to the side at an angle, the whole ring in view',
			6 => 'seen from behind and the side, so that the back of the setting is seen',
			7 => 'very close, low camera, so that the setting, the prongs and the depth of the stone are seen; the band runs out of sight and melts into white',
		],
		self::EARRING  => [
			1 => 'the pair, each one turned a little, the posts visible behind',
			3 => 'the pair side by side, straight from the front, so that the posts are completely hidden behind the stones and only the clutches show a little',
			5 => 'the pair side by side, seen from above, so that the posts and the backs are seen',
			6 => 'the pair, one from the front and one from the side, so that post and back are seen',
			7 => 'ONE single piece, very close, at an angle from above, so that the setting is seen',
		],
		self::PENDANT  => [
			1 => 'turned a little to the side, upright, the whole piece with its bail in view',
			3 => 'straight from the front, upright, the whole piece with its bail in view',
			5 => 'low camera, the piece lying, seen from the side at an angle',
			6 => 'turned far to the side, so that the thickness and the setting are seen',
			7 => 'from the front and a little from below, so that the relief of the setting is seen',
		],
		self::CHAIN    => [
			1 => 'hanging, the main part at the bottom in the middle, both chains going up and melting into white before they reach the top',
			3 => 'very close on the main part, straight from the front, the chain leaving at the sides',
			5 => 'close, at an angle, the chain running from the lower left to the right',
			6 => 'very close on the links of the chain beside the main part',
			7 => 'the necklace laid in a soft round curve, the ends melting into white',
		],
		self::BRACELET => [
			1 => 'the whole bracelet laid in a round ring, the clasp at the top',
			3 => 'close on the main parts, straight from the front, the chain leaving at the sides',
			5 => 'close, at an angle, two of the main parts',
			6 => 'close on the clasp and the extension chain',
			7 => 'the whole bracelet laid open in soft waves',
		],
	];

	/** Ảnh cắt sát chấu: thiếu nó thì AI chỉ thấy vài điểm ảnh bạc và vẽ thành chấm tròn. */
	const CLOSE = ' is an ENLARGED PART of a photograph of the same piece: it shows the true shape of the prongs and of the setting. Follow it for that shape only, not for the angle, the size or the background.';

	/** Dòng của bảng thông số. */
	const ROWS = [
		self::RING     => [ 'Đá chủ', 'Cỡ nhẫn', 'Chất liệu', 'Giác cắt' ],
		self::EARRING  => [ 'Đá chủ', 'Kiểu chốt', 'Chất liệu', 'Giác cắt' ],
		self::PENDANT  => [ 'Đá chủ', 'Chất liệu', 'Giác cắt', 'Đá viền' ],
		self::CHAIN    => [ 'Đá chủ', 'Chất liệu', 'Kiểu dáng', 'Độ dài dây' ],
		self::BRACELET => [ 'Đá chủ', 'Chất liệu', 'Kiểu dáng', 'Độ dài' ],
	];

	/** Ngọc không có giác cắt. Dòng theo các bộ ngọc trai đã duyệt (T80, T81, T82). */
	const PEARL_ROWS = [
		self::RING     => [ 'Đá chủ', 'Cỡ nhẫn', 'Chất liệu', 'Nguồn gốc' ],
		self::EARRING  => [ 'Đá chủ', 'Kiểu chốt', 'Chất liệu', 'Nguồn gốc' ],
		self::PENDANT  => [ 'Đá chủ', 'Chất liệu', 'Kiểu dáng', 'Nguồn gốc' ],
		self::CHAIN    => [ 'Đá chủ', 'Chất liệu', 'Kiểu dáng', 'Nguồn gốc' ],
		self::BRACELET => [ 'Đá chủ', 'Chất liệu', 'Kiểu dáng', 'Nguồn gốc' ],
	];

	/** Món không có đá chủ. */
	const PLAIN_ROWS = [
		self::RING     => [ 'Kiểu dáng', 'Cỡ nhẫn', 'Chất liệu', 'Kiểu đai' ],
		self::EARRING  => [ 'Kiểu dáng', 'Kiểu chốt', 'Chất liệu', 'Đá viền' ],
		self::PENDANT  => [ 'Kiểu dáng', 'Chất liệu', 'Móc treo', 'Đá viền' ],
		self::CHAIN    => [ 'Kiểu dây', 'Chất liệu', 'Kiểu dáng', 'Độ dài dây' ],
		self::BRACELET => [ 'Kiểu dây', 'Chất liệu', 'Kiểu dáng', 'Độ dài' ],
	];

	/** Dòng nào điền được từ khai báo cấu tạo. */
	const DECLARED = [
		'Giác cắt'  => 'cut',
		'Kiểu chốt' => 'back',
		'Kiểu dây'  => 'link',
		'Kiểu đai'  => 'band',
		'Đá viền'   => 'side',
	];

	/** One of TYPES, '' = something else. */
	public static function type( string $name ): string {
		$name = mb_strtolower( $name );
		foreach ( self::TYPES as $type => [ $words ] ) {
			if ( preg_match( '/' . $words . '/u', $name ) ) {
				return $type;
			}
		}
		return '';
	}

	/** One of STONES, OTHER or PLAIN: the stone the name mentions first. */
	public static function stone( string $name ): string {
		$name = mb_strtolower( $name );
		$code = DecorPlan::has_stone( $name ) ? self::OTHER : self::PLAIN;
		$at   = PHP_INT_MAX;
		foreach ( self::STONES as $one => $stone ) {
			if ( preg_match( '/' . $stone['find'] . '/u', $name, $found, PREG_OFFSET_CAPTURE ) && $found[0][1] < $at ) {
				$at   = $found[0][1];
				$code = $one;
			}
		}
		return $code;
	}

	/** The stone as it is written in the table: natural, or from the sea, only when the name of the product says so. */
	public static function called( string $code, string $name ): string {
		$stone = self::STONES[ $code ]['name'] ?? '';
		$name  = mb_strtolower( $name );
		if ( 'PRL' === $code ) {
			return $stone . ( false !== strpos( $name, 'ngọc trai biển' ) ? ' biển' : '' );
		}
		return $stone . ( '' !== $stone && 'dojilab' === self::paper( $code ) && 'PRG' !== $code && false !== strpos( $name, 'thiên nhiên' ) ? ' thiên nhiên' : '' );
	}

	/**
	 * Which gift box and warranty picture goes with it: with GRA, with DOJILAB on request, or without a certificate. A stone that
	 * is not one of ours gets the DOJILAB picture only when the name of the product says which natural stone it is.
	 */
	public static function paper( string $code, string $name = '' ): string {
		if ( in_array( $code, [ 'MSG', 'MSW' ], true ) ) {
			return 'gra';
		}
		$name = mb_strtolower( DecorPlan::short_name( $name ) );
		if ( self::PLAIN === $code || preg_match( self::MADE, $name ) || ( self::OTHER === $code && ! DecorPlan::has_stone( $name ) ) ) {
			return '';
		}
		return 'dojilab';
	}

	/** One of GROUPS. */
	public static function group( string $code ): string {
		return in_array( $code, [ 'PRL', 'PRG' ], true ) ? 'ngoc' : ( self::PLAIN === $code ? 'khong' : 'da' );
	}

	/** How much two forms have in common, without the size: 0 to 100. */
	public static function alike( string $one, string $other ): int {
		$words = static function ( string $form ): array {
			return array_unique( array_filter( explode( ' ', (string) preg_replace( '/\d+(?: \d+)? (?:li|ly|mm)\b/u', '', $form ) ) ) );
		};
		$one   = $words( $one );
		$other = $words( $other );
		$all   = count( array_unique( array_merge( $one, $other ) ) );
		return $all ? (int) round( 100 * count( array_intersect( $one, $other ) ) / $all ) : 0;
	}

	/** The name without stone and decoration: two products with the same form differ in the stone only. */
	public static function form( string $name ): string {
		$name = mb_strtolower( DecorPlan::short_name( $name ) );
		$name = (string) preg_replace( '/xanh lá/u', 'xanh', $name ); // Trước khi bỏ tên đá, kẻo còn sót chữ "lá".
		foreach ( self::STONES as $stone ) {
			$name = (string) preg_replace( '/' . $stone['find'] . '/u', ' ', $name );
		}
		$name = (string) preg_replace( '/xanh|trắng|thiên nhiên|tự nhiên|biển/u', ' ', $name );
		return trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name ) );
	}

	/** "7 mm" from "7 Li" or "7mm", '' = the name does not say it. */
	public static function size( string $name ): string {
		return preg_match( '/(\d{1,2}(?:[.,]\d)?)\s*(?:li|ly|mm)\b/iu', $name, $found ) ? str_replace( '.', ',', $found[1] ) . ' mm' : '';
	}

	/**
	 * The table of the specification, as far as the product says it itself. What is not known stays empty: the owner fills it in.
	 *
	 * @param array<int,array{name:string,values:string[]}> $facts   WooCatalog::facts().
	 * @param string[]                                      $options What a customer can choose.
	 * @param string                                        $build   What the shop wrote about the real piece.
	 * @param array<string,int|string>                      $parts   What it declared, Build::clean().
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function rows( string $type, string $code, string $name, array $facts, array $options, string $build = '', array $parts = [] ): array {
		$known = [];
		foreach ( $facts as $fact ) {
			$known[ mb_strtolower( $fact['name'] ) ] = implode( ', ', $fact['values'] );
		}
		$sizes = [];
		foreach ( $options as $option ) {
			if ( preg_match( '/^\s*(?:size\s*)?(\d{1,2})\s*$/iu', $option, $found ) ) {
				$sizes[] = (int) $found[1];
			}
		}
		$table = [
			'da'    => self::ROWS,
			'ngoc'  => self::PEARL_ROWS,
			'khong' => self::PLAIN_ROWS,
		][ self::group( $code ) ];
		$out   = [];
		foreach ( $table[ $type ] ?? $table[ self::PENDANT ] as $label ) {
			$value = '';
			if ( 'Đá chủ' === $label ) {
				$value = self::called( $code, $name );
				$label = 'ngoc' === self::group( $code ) ? 'Ngọc chủ' : $label;
			} elseif ( 'Cỡ nhẫn' === $label && count( $sizes ) > 1 ) {
				$value = 'Size ' . min( $sizes ) . ' đến ' . max( $sizes );
			} elseif ( 'Kiểu chốt' === $label && preg_match( '/chốt\s+([^,.;]{2,30})/iu', $build, $found ) ) {
				$value = mb_strtoupper( mb_substr( trim( $found[1] ), 0, 1 ) ) . mb_substr( trim( $found[1] ), 1 );
			}
			if ( 'Nguồn gốc' === $label && false !== strpos( mb_strtolower( $name ), 'ngọc trai biển' ) ) {
				$value = 'Nuôi cấy nước mặn';
			}
			foreach ( '' === $value ? $known : [] as $fact => $said ) {
				if ( false !== strpos( $fact, mb_strtolower( $label ) ) || ( 'Giác cắt' === $label && preg_match( '/giác|kiểu cắt/u', $fact ) ) || ( 'Đá viền' === $label && preg_match( '/đá (?:tấm|phụ)/u', $fact ) ) ) {
					$value = preg_match( '/round/i', $said ) ? 'Tròn' : $said;
				}
			}
			if ( '' === $value && isset( self::DECLARED[ $label ] ) ) {
				$value = 'khong' === ( $parts[ self::DECLARED[ $label ] ] ?? '' ) ? 'Không có' : Build::kind( $parts, self::DECLARED[ $label ] );
			}
			$out[] = [ $label, trim( (string) preg_replace( '/\s*[(\[][^)\]]*[)\]]/u', '', $value ) ) ];
		}
		return $out;
	}

	/**
	 * The drawn picture that tile 04 is cut from, as in the approved sets: a bracelet shows one pearl up close in 05, a plain
	 * chain or bracelet all of it in 07.
	 */
	public static function ruled( string $type, string $code ): int {
		if ( self::PLAIN === $code && in_array( $type, [ self::CHAIN, self::BRACELET ], true ) ) {
			return 7;
		}
		return self::BRACELET === $type ? 5 : 3;
	}

	/**
	 * The words that go with the pictures, in the order they are sent: photos of the piece, its approved close picture when
	 * there is one, the picture that shows how to take it, the stone.
	 *
	 * The approved sets were made by retouching the photographs, so that is what the AI is told whenever there is a photograph
	 * for the picture (base). Only a side that nobody photographed is drawn new.
	 *
	 * @param array{type:string,same:bool,code:string,stone:string,build:string,facts?:string[],parts?:array<string,int|string>} $job  stone = the colour in the owner's words, for OTHER; facts = PieceReader::learn(); parts = Build::clean().
	 * @param array{photos:int,made:bool,frame:bool,colour:bool,base?:bool,detail?:bool}         $sent What is sent; base = the first photo is the one to retouch; detail = an enlarged part after the photos.
	 * @param string                                                             $again What was wrong the last time, or what the owner wants.
	 */
	public static function words( array $job, int $slot, array $sent, string $again = '' ): string {
		$thing  = self::TYPES[ $job['type'] ][2] ?? 'a piece of jewellery';
		$pearl  = in_array( $job['code'], [ 'PRL', 'PRG' ], true );
		$stone  = self::STONES[ $job['code'] ] ?? null;
		$colour = $stone ? $stone['colour'] : trim( $job['stone'], ' .' );
		$tail   = 'Square 1:1. No text, no logo, no watermark, no sparkles.';
		$parts  = $job['parts'] ?? [];
		$small  = 'khong' === ( $parts['side'] ?? '' ) ? '' : ' Small side stones colourless, each one separate and round.';
		$metal  = [
			'hong' => 'rose plated silver, the same soft pink on every part',
			'vang' => 'yellow gold plated silver, the same soft yellow on every part',
		][ $parts['metal'] ?? '' ] ?? ( empty( $parts['metal'] ) && ( $pearl || self::PLAIN === $job['code'] ) ? 'silver is neutral white, rose silver stays rose' : 'neutral white sterling silver, no yellow tint' );
		$extra  = '' !== $again ? "\nIMPORTANT, this was wrong before: " . $again : '';
		if ( $job['same'] ) {
			$lines = [
				'The first picture is a finished, approved catalogue picture of a piece of silver jewellery.' . ( $sent['colour'] ? ' The second picture shows a ' . ( $stone['is'] ?? 'stone' ) . ' in exactly the right colour; use it only for the colour and brilliance of the stone, not for its shape.' : '' ),
				'Edit the first picture. Change ONLY the material of the main stone or stones, the large ones: they become ' . ( $stone ? $stone['is'] : 'a stone of this colour: ' . $colour ) . '. Same outline, same size, same position. Colour: ' . $colour . '. Crisp natural facets, clean and transparent, the look of a photographed real gem, not a flat recolouring.',
				'Where the silver carries a reflection of the old stone colour, it becomes neutral silver. Small side stones stay colourless.',
				'Everything else stays exactly as it is: camera, framing, position and size of the piece, every prong, every small stone, the bright neutral polished silver, the soft shadow, the pure white #ffffff background. Do not move, rotate, crop or zoom. Do not add or remove anything. ' . $tail,
			];
			return implode( "\n", $lines ) . $extra;
		}
		$base  = ! empty( $sent['base'] );
		$lines = [];
		if ( $base ) {
			$lines[] = 'Picture 1 is a photograph of ONE real piece of silver jewellery, ' . $thing . '. RETOUCH THIS PHOTOGRAPH into a finished catalogue picture.' . ( $sent['photos'] > 1 ? ' The next ' . ( $sent['photos'] > 2 ? ( $sent['photos'] - 1 ) . ' pictures are photographs' : 'picture is a photograph' ) . ' of the same piece from other sides: only to understand how it is built.' : '' );
		} else {
			$lines[] = 'The first ' . ( $sent['photos'] > 1 ? $sent['photos'] . ' pictures are photographs' : 'picture is a photograph' ) . ' of ONE real piece of silver jewellery, ' . $thing . '.';
		}
		$next = $sent['photos'] + 1;
		if ( ! empty( $sent['detail'] ) ) {
			$lines[] = 'Picture ' . $next . self::CLOSE;
			++$next;
		}
		if ( $sent['made'] ) {
			$lines[] = 'Picture ' . $next . ' is a finished catalogue picture of the SAME piece from another side: follow it for silver, stone and light' . ( $base ? '' : ', and for construction' ) . '.';
			++$next;
		}
		$lines[] = 'Picture ' . $next . ' is an approved catalogue picture of ANOTHER piece of the same shop.';
		$frame   = $next;
		if ( $sent['colour'] ) {
			++$next;
			$lines[] = 'Picture ' . $next . ' shows a ' . ( $stone['is'] ?? 'stone' ) . ' in exactly the right colour.';
		}
		if ( $base ) {
			$lines[] = 'Use picture ' . $frame . ' ONLY for the bright clean light, the finish of the silver, the softness of the shadow and how large a piece stands in the frame. Take nothing of its design and nothing of its camera angle. Its prongs and its setting may be of another kind: never copy them.';
			$lines[] = 'GEOMETRY IS SACRED: keep the piece exactly as it is in picture 1: same camera angle, same tilt and position of every part, same outline, same proportions, every prong, bar, stone, link, post, clutch, bail and band where it is. Do not straighten, turn, mirror, simplify, embellish or redesign anything. Of two pieces each one keeps its own direction; never make them parallel or copies of each other. Only clean and polish it. Where a part is blurred, too dark or hidden in picture 1, such as the end of a post in a cushion, complete it the way the other photographs show it.' . ( 7 === $slot ? ' This is a close look: show the ONE piece or part in the middle of picture 1, large, and leave out what is cut off beside it.' . ( self::EARRING === $job['type'] ? ' Exactly ONE earring in the picture, never the pair, although the other photographs show two.' : '' ) : '' );
		} else {
			$lines[] = 'No photograph shows this side, so make a new catalogue picture of the piece in the photographs, taken the way picture ' . $frame . ' was taken: same camera angle (' . ( self::ANGLES[ $job['type'] ][ $slot ] ?? 'as in that picture' ) . '), same size in the frame, same light, same bright silver, same kind of soft shadow. Take nothing of the design of picture ' . $frame . '; its prongs and its setting may be of another kind: never copy them.';
			$lines[] = 'GEOMETRY IS SACRED: it is the same object as in the photographs, only turned. Keep its shape and proportions, the number of stones, the number and position of its prongs, and every link, ring and bail. Do not add, remove or redesign any part. Parts that no photograph shows are plain and simple, as the visible construction demands.';
		}
		if ( ! empty( $job['facts'] ) ) {
			$lines[] = "EXACT CONSTRUCTION of the real piece:\n- " . implode( "\n- ", $job['facts'] );
		}
		$told = self::declared( $job );
		if ( '' !== $told ) {
			$lines[] = $told;
		}
		// Vẽ thử #1544 ngày 2027-01-01: ổ hở hình chữ V bị vẽ thành vành bạc kín.
		if ( '' === Build::kind( $parts, 'head' ) ) {
			$lines[] = 'THE SETTING UNDER THE STONE: an open basket, prongs rising from one point with gaps between them, stays open and the side of the stone shows through the gaps. A closed rim or cup stays closed. Never turn one into the other.';
		}
		// Chủ shop dặn ngày 2027-01-02: mỗi món một kiểu chấu (lá dẹp, thanh tròn…), không được vẽ món nào cũng thành chấm tròn.
		$lines[] = 'PRONGS: same number, same places and the same KIND as on the real piece. Look at ' . ( empty( $sent['detail'] ) ? 'the sharpest photograph' : 'the enlarged picture' ) . ' and keep their shape: a flat strip stays a flat strip with a flat face and two edges, a round bar stays a round bar, a bead stays a bead. Never turn one kind into another, commoner one. They are clean, polished and close to the stone, and measured against the stone no tip is larger than in the photographs' . ( '' === Build::kind( $parts, 'prong' ) ? ', at most a third slimmer than in the photographs' : '' ) . '. No extra prongs, no added rim.';
		if ( self::EARRING === $job['type'] ) {
			// Vẽ thử #1544 ngày 2027-01-01: mép lượn của chốt cánh bướm phía sau bị vẽ thành ba hạt bạc gắn trên ổ đá.
			$lines[] = 'EAR STUDS: each stud has exactly ONE post, leaving the middle of the setting straight to the back, in the direction it has in the photograph. A second post beside it is a mirror image or a mistake. The scalloped rim, loops or embossed dots that show behind or beside the stone belong to the clutch on the back of the post. They are never beads, balls or extra prongs on the setting. Draw the clutch as it is, behind the stone, but without the stamp on it, and keep the setting free of anything the photographs do not show on it.';
		}
		if ( $pearl ) {
			$lines[] = 'PEARL: perfectly round, ' . $colour . '. Metal keeps its own colour from the photographs.' . $small;
		} elseif ( self::PLAIN !== $job['code'] ) {
			$lines[] = 'MAIN STONE: cut as in the photographs, ' . ( $base ? 'the facets and the lively, slightly irregular light of the real stone in picture 1, freed of dust and haze' : 'with the lively, slightly irregular facets of a real stone' ) . ', sharp and transparent, never an evenly drawn pattern. It looks alive: crisp facet edges, a few facets flashing almost white, others right beside them deep and dark, light coming through from behind; no haze, no flat or milky area. Colour of ' . ( $sent['colour'] ? 'picture ' . $next : 'the description' ) . ' and not the colour cast of the photographs: ' . $colour . '.' . $small;
		}
		$lines[] = 'METAL: bright, freshly polished, real soft reflections, clean gradients with white highlights, mid greys and a few narrow dark reflections that show its form; crisp edges, every groove and seam of the real piece still there; ' . $metal . ', lustrous like a studio macro photograph; not chrome, not plastic, not flat grey, not a computer drawing, no scratches, stains or dust; no hallmarks, letters, numbers, dots or engraved marks anywhere: a stamp seen in the photographs is polished away and the place is plain and smooth; no coloured reflections of the stone.';
		$lines[] = 'Remove hands, props, stone plates, mirror images on a glossy table, chains that do not belong to the piece, and the old background. Pure white #ffffff background up to all edges, generous white margin' . ( in_array( $job['type'], [ self::CHAIN, self::BRACELET ], true ) ? ' except where a chain leaves picture ' . $frame : '' ) . '; the upper right corner stays empty. One soft natural contact shadow, darkest right where the piece touches the surface and melting away quickly, so that the piece stands and does not float. No double shadow, no black halo, no floating, no mirror copy. ' . $tail;
		return implode( "\n", $lines ) . $extra;
	}

	/**
	 * One place is wrong in a picture that is good otherwise: change that and leave the rest alone. Drawing everything again
	 * made the same mistake three times (#1544, 2027-01-01).
	 *
	 * @param array{type:string,build:string,facts:string[],parts?:array<string,int|string>} $job    What is known.
	 * @param int                                                                            $photos Photographs that are sent after the picture.
	 * @param string                                                                         $fix    What is wrong.
	 * @param bool                                                                           $colour The last picture shows the right colour of the stone.
	 * @param bool                                                                           $detail An enlarged part follows the photographs.
	 */
	public static function correction( array $job, int $photos, string $fix, bool $colour = false, bool $detail = false ): string {
		$lines = [
			'Picture 1 is a nearly finished catalogue picture of ONE real piece of silver jewellery, ' . ( self::TYPES[ $job['type'] ][2] ?? 'a piece of jewellery' ) . '. ' . ( $photos > 1 ? 'The next ' . $photos . ' pictures are photographs' : 'Picture 2 is a photograph' ) . ' of the real piece: only to see how it is built.' . ( $detail ? ' Picture ' . ( $photos + 2 ) . self::CLOSE : '' ),
			'Edit picture 1. CORRECT ONLY THIS: ' . $fix . ( $colour ? ' The LAST picture shows a stone in exactly the right colour: use it only for that colour.' : '' ),
			'Take away completely what does not belong there, and close the place cleanly with what lies behind it: white background, silver or stone.',
			'Everything else stays exactly as it is in picture 1: camera, framing, position and size of every part, outline, each stone with its facets' . ( $colour ? '' : ' and its colour' ) . ', the bright polished silver, the soft shadow, the pure white #ffffff background up to all edges. Do not move, turn, mirror, crop or zoom. Do not add, remove or redesign anything else.',
		];
		if ( $job['facts'] ) {
			$lines[] = "The real piece:\n- " . implode( "\n- ", $job['facts'] );
		}
		$told = self::declared( $job );
		if ( '' !== $told ) {
			$lines[] = $told;
		}
		$lines[] = 'Square 1:1. No text, no logo, no watermark, no sparkles, no hallmarks or engraved marks.';
		return implode( "\n", $lines );
	}

	/**
	 * What the shop says about the real piece. It has the piece in its hand, so it is right.
	 *
	 * @param array{build:string,parts?:array<string,int|string>} $job What is known.
	 * @return string '' = nothing was declared.
	 */
	public static function declared( array $job ): string {
		$lines = Build::lines( $job['parts'] ?? [] );
		if ( '' !== $job['build'] ) {
			$lines[] = 'The shop adds, in Vietnamese: ' . $job['build'];
		}
		return $lines ? "DECLARED BY THE SHOP WITH THE REAL PIECE IN HAND. This is right, also where a photograph or a sentence above seems to say something else. Do not guess, do not replace it with a commoner form:\n- " . implode( "\n- ", $lines ) : '';
	}

	/** The question for the AI that looks at the finished pictures next to the photos. */
	public static function question( int $photos ): string {
		return 'Ảnh 1' . ( $photos > 1 ? ' đến ' . $photos : '' ) . ' là ảnh chụp thật một món trang sức. ' . ( 1 + $photos ) . ' và ' . ( 2 + $photos ) . ' là hai ảnh dựng lại của chính món đó, nhìn gần và nhìn cạnh.
So từng chi tiết: số chấu và kiểu chấu giữ viên chính (lá dẹp, thanh tròn, hạt tròn, vuốt nhọn), số đá nhỏ nhìn thấy, hình dáng khung, móc treo, chuôi, mắt dây. Chỉ nêu điều nhìn thấy rõ, không đoán. Màu nền, ánh sáng, tay người không tính là khác. Những thứ sau cố ý bỏ đi, cũng không tính: dấu dập, chữ và số khắc trên bạc, vết xước, sợi dây luồn qua móc treo của mặt dây, hộp và đồ bày kèm.
- "khac": danh sách chỗ ảnh dựng lại khác món thật, mỗi chỗ một câu tiếng Việt ngắn. Không có thì để [].
- "da": trong ảnh ' . ( 1 + $photos ) . ', hình chữ nhật sát mép viên đá hoặc viên ngọc chính (không tính chấu): [trái, trên, phải, dưới], phần trăm của ảnh từ 0 đến 100. Có hai viên bằng nhau thì lấy viên bên phải. Không có thì null.
Trả về JSON: {"khac":["Ảnh dựng có 4 chấu, món thật có 6 chấu"],"da":[40,35,62,57]}';
	}
}
