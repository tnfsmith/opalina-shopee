<?php
/**
 * How a piece is built, declared part by part by the owner and told to the AI in the words of the trade. A model that has to
 * guess draws the commonest thing it knows, round dots for every prong (#1544, 2027-01-02), so nothing is drawn before every
 * part of the piece is named here. A kind of part that is not in the list is described in words.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class Build {

	/** Khai báo đã được người quản trị xác nhận, lưu theo sản phẩm. */
	const META = '_opl_shopee_build';

	/** Kiểu không có trong danh sách: phải tả ở ô Ghi thêm. */
	const OTHER = 'khac';

	const MOST_PRONGS = 12;

	/** Giữ đá mà không có chấu: không hỏi số chấu và chỗ đặt. */
	const PRONGLESS = [ 'vien', 'nua', 'gan' ];

	/** Từng bộ phận: tên, rồi khóa => [ tên kiểu, lời tả cho AI ]. Số chấu là một con số nên để riêng. */
	const PARTS = [
		'prong' => [
			'Kiểu chấu giữ đá chủ',
			[
				'la'   => [ 'Lá dẹp (dải bạc dẹt, uốn gập lên mép đá)', 'FLAT LEAF PRONGS. Each prong is a flat strip of silver, clearly wider than it is thick, that rises along the side of the stone, tapers a little and is bent over the edge of the stone. Its outer face is flat or hardly curved, with two crisp long edges; it ends in a flat, softly rounded tip that lies on the stone like the end of a small leaf. It is NOT a round wire, NOT a ball or dot, NOT a spike.' ],
				'tron' => [ 'Thanh tròn (cọng bạc tròn, đầu hơi bo)', 'ROUND BAR PRONGS. Each prong is a straight round wire of even thickness, like a tiny column beside the stone, with one narrow highlight along its length and a low domed end that just grips the edge of the stone. It is NOT a flat strip, NOT pointed, and has NO ball on top that is wider than the bar.' ],
				'hat'  => [ 'Hạt tròn (nhìn từ trước chỉ thấy viên bi nhỏ)', 'ROUND BEAD PRONGS. From the front each prong is one small, smooth ball of silver that overlaps the edge of the stone. It is NOT a flat strip, NOT a long claw.' ],
				'nhon' => [ 'Vuốt nhọn (thuôn dần, đầu nhọn cong xuống)', 'CLAW PRONGS. Each prong is slender and tapers to a fine, smooth point that curves down onto the stone. It is NOT blunt, NOT a ball, NOT a flat strip.' ],
				'doi'  => [ 'Chấu đôi (hai chấu sát nhau ở mỗi chỗ)', 'DOUBLE PRONGS. At each place two thin prongs stand side by side with a narrow gap between them. Never one thick prong instead.' ],
				'v'    => [ 'Chữ V ôm góc đá', 'V PRONGS. Each corner of the stone sits in a small V-shaped cap of silver with two thin walls.' ],
				'vien' => [ 'Không chấu, viền bạc kín quanh đá', 'NO PRONGS. One unbroken, even rim of silver runs all round the edge of the stone.' ],
				'nua'  => [ 'Không chấu, hai má bạc ôm hai bên', 'NO PRONGS. Two curved walls of silver hold the stone at two opposite sides; between them the edge of the stone is free.' ],
				'gan'  => [ 'Ngọc cắm đinh, không có gì giữ phía trước', 'NO PRONGS. The pearl sits on a hidden pin. Nothing holds it from the front; at most a small shallow cup shows behind it.' ],
			],
		],
		'at'    => [
			'Chấu nằm ở đâu, nhìn thẳng từ trước',
			[
				'cheo' => [ 'Bốn góc chéo, như dấu ×', 'at the diagonals, like an X: upper left, upper right, lower left, lower right' ],
				'thap' => [ 'Trên, dưới, trái, phải, như dấu +', 'at the top, the right, the bottom and the left, like a plus sign' ],
				'deu'  => [ 'Cách đều nhau quanh đá', 'evenly spaced round the stone' ],
			],
		],
		'head'  => [
			'Ổ đá phía dưới',
			[
				'chum' => [ 'Hở, các chấu chụm về một gốc (chữ V)', 'OPEN SETTING, ONE ROOT. The arms of the prongs rise from one point at the back and spread like an open tulip, joined only at the bottom by smooth curved saddles. Wide gaps between the arms, and the side of the stone is seen through them. No ring and no rim round the stone.' ],
				'gio'  => [ 'Giỏ hở, có vòng bạc ngang nối các chấu', 'OPEN BASKET WITH A RAIL. The prongs are joined below the stone by one or two thin horizontal rings of silver. Gaps above and below the rings, and the side of the stone is seen through them.' ],
				'cao'  => [ 'Ổ cao, chấu xòe lên từ cổ tròn trên đai', 'TALL OPEN HEAD. The prongs flare up from a round collar that stands on the band, with open gaps between them. The stone sits high above the band.' ],
				'de'   => [ 'Chấu đứng trên đế bạc đặc (hoa, cánh, tấm)', 'PRONGS ON A SOLID BASE. The prongs stand on top of a solid silver shape, such as a flower. The stone sits a little above it, with a narrow shadowed gap between stone and base.' ],
				'kin'  => [ 'Chén kín, không thấy hông đá', 'CLOSED CUP. An unbroken wall of silver goes round and under the stone. Nothing of the side of the stone is seen.' ],
				'dinh' => [ 'Chén nhỏ hoặc đinh cắm ngọc', 'PIN AND SMALL CUP. The pearl is fixed on a pin in a shallow silver cup, which the pearl mostly hides.' ],
			],
		],
		'cut'   => [
			'Dáng đá chủ',
			[
				'tron'     => [ 'Tròn', 'round brilliant: circular outline, a flat table in the middle, kite and triangle facets round it' ],
				'oval'     => [ 'Oval', 'oval brilliant: an even oval outline' ],
				'giot'     => [ 'Giọt nước', 'pear shape: one rounded end and one point' ],
				'thoi'     => [ 'Hạt thóc (marquise)', 'marquise: long, with a point at both ends' ],
				'vuong'    => [ 'Vuông (princess)', 'princess: square with sharp corners' ],
				'cushion'  => [ 'Vuông bo góc (cushion)', 'cushion: square with rounded corners and softly curved sides' ],
				'emerald'  => [ 'Chữ nhật vát góc (emerald)', 'emerald cut: rectangle with cut corners and long straight step facets' ],
				'tim'      => [ 'Tim', 'heart shape with a clear notch at the top' ],
				'cabochon' => [ 'Mặt vòm trơn (cabochon)', 'cabochon: a smooth polished dome without any facets' ],
				'ngoc'     => [ 'Ngọc tròn', 'a round pearl, smooth, without any facets' ],
				'baroque'  => [ 'Ngọc giọt hoặc méo tự nhiên', 'a pearl of drop or baroque shape; keep exactly the outline of the photographs' ],
			],
		],
		'side'  => [
			'Đá nhỏ đính kèm',
			[
				'khong' => [ 'Không có', 'There are NO small side stones anywhere on the piece.' ],
				'pave'  => [ 'Đính sát nhau, giữ bằng hạt bạc li ti', 'PAVÉ: small round colourless stones close together, each held by tiny silver beads between them.' ],
				'kenh'  => [ 'Nằm trong rãnh, hai bên thành bạc trơn', 'CHANNEL: small colourless stones in one row between two smooth silver walls, no beads between them.' ],
				'halo'  => [ 'Một vòng đá nhỏ quanh đá chủ', 'HALO: one even ring of small round colourless stones all round the main stone.' ],
				'rieng' => [ 'Từng viên riêng, mỗi viên một ổ nhỏ', 'SINGLE SIDE STONES: each small colourless stone sits in its own small setting, apart from the others.' ],
			],
		],
		'band'  => [
			'Đai nhẫn',
			[
				'phang' => [ 'Mặt ngoài phẳng', 'the band is flat outside, with two crisp edges' ],
				'tron'  => [ 'Mặt ngoài vòm tròn', 'the band is softly domed outside' ],
				'song'  => [ 'Có sống nhọn ở giữa', 'the band has a sharp ridge along its middle and two sloping sides' ],
				'xoan'  => [ 'Xoắn hoặc hai đai đan nhau', 'the band is twisted or made of two strands that cross; each strand can be followed all the way' ],
				'mo'    => [ 'Hở, chỉnh được cỡ', 'the band is open: its two ends do not meet' ],
			],
		],
		'back'  => [
			'Chốt bông tai',
			[
				'buom'    => [ 'Cánh bướm', 'butterfly clutch: a small plate with two rolled loops and a scalloped edge, pushed on a straight post' ],
				'vit'     => [ 'Vít vặn', 'screw back: a round disc on a threaded post' ],
				'moc'     => [ 'Móc câu', 'ear wire: a thin curved hook, no clutch' ],
				'bat'     => [ 'Khuyên bật', 'hinged hoop with a snap closure' ],
				'silicon' => [ 'Nút silicon', 'a small clear silicone stopper on a straight post' ],
				'an'      => [ 'Chốt tròn đặc', 'a small smooth solid ball or disc on a straight post' ],
			],
		],
		'bail'  => [
			'Móc treo mặt dây',
			[
				'gap'  => [ 'Dải bạc dẹt gập lại, lồng dây qua', 'the bail is one flat strip of silver folded into a loop, wider at the front, with a smooth plain face' ],
				'da'   => [ 'Dải bạc có đính đá hoặc chạm rãnh', 'the bail is a folded strip with small stones or grooves on its front, as in the photographs' ],
				'vong' => [ 'Vòng bạc tròn nhỏ', 'the bail is a small round wire ring' ],
				'an'   => [ 'Giấu phía sau, nhìn trước không thấy', 'the bail is hidden behind the piece and not seen from the front' ],
				'lien' => [ 'Hai khoen liền hai bên', 'there is no bail: the chain is fixed to a small ring on each side' ],
			],
		],
		'link'  => [
			'Kiểu mắt dây',
			[
				'cap'   => [ 'Mắt oval (cáp)', 'cable chain: small equal oval links, each turned a quarter to the next' ],
				'rolo'  => [ 'Mắt tròn (rolo)', 'rolo chain: small equal round links' ],
				'hop'   => [ 'Mắt hộp vuông', 'box chain: small square links close together' ],
				'ran'   => [ 'Dây rắn trơn', 'snake chain: smooth, round and dense, without visible single links' ],
				'xoan'  => [ 'Dây xoắn', 'rope chain: links twisted into a spiral' ],
				'bi'    => [ 'Dây bi', 'bead chain: small equal balls' ],
				'curb'  => [ 'Mắt dẹt (curb)', 'curb chain: flat links lying in one plane' ],
				'thanh' => [ 'Mắt dài ngắn xen kẽ', 'chain of long and short links in turn, in the same order as in the photographs' ],
			],
		],
		'clasp' => [
			'Khóa',
			[
				'khoen' => [ 'Khoen tròn lò xo', 'spring ring clasp: a small round ring with a tiny lever' ],
				'cang'  => [ 'Càng cua', 'lobster clasp: a smooth claw-shaped hook with a tiny lever' ],
				'gai'   => [ 'Gài hộp hoặc chữ T', 'box or toggle clasp, as in the photographs' ],
				'rut'   => [ 'Dây rút, bi chặn', 'sliding clasp: a small ball through which both ends of the chain run' ],
			],
		],
		'metal' => [
			'Màu bạc',
			[
				'trang' => [ 'Bạc trắng', 'neutral white silver' ],
				'hong'  => [ 'Xi vàng hồng', 'rose plated silver, a soft warm pink on every part' ],
				'vang'  => [ 'Xi vàng', 'yellow gold plated silver, a soft warm yellow on every part' ],
			],
		],
	];

	/** Bộ phận nào hỏi cho loại món nào. */
	const ASKED = [
		MakePlan::RING     => [ 'prong', 'count', 'at', 'head', 'cut', 'side', 'band', 'metal' ],
		MakePlan::EARRING  => [ 'prong', 'count', 'at', 'head', 'cut', 'side', 'back', 'metal' ],
		MakePlan::PENDANT  => [ 'prong', 'count', 'at', 'head', 'cut', 'side', 'bail', 'metal' ],
		MakePlan::CHAIN    => [ 'prong', 'count', 'at', 'head', 'cut', 'side', 'link', 'metal' ],
		MakePlan::BRACELET => [ 'prong', 'count', 'at', 'head', 'cut', 'side', 'link', 'clasp', 'metal' ],
	];

	/** Món không có đá chủ thì không hỏi các phần này. */
	const OF_STONE = [ 'prong', 'count', 'at', 'head', 'cut' ];

	/** Chấu được làm gọn tới đâu: dải dẹp mà gọt nhiều thì thành chấm tròn. */
	const SLIM = [
		'la' => 'Keep this flat leaf shape on every prong in every picture, also where it is small. Clean its edges and make it at most a quarter slimmer than in the photographs, never wider; never round it off into a dot.',
		''   => 'Keep this kind of prong on every stone in every picture. Clean it and make it at most a third slimmer than in the photographs, never thicker, neat and close to the stone.',
	];

	/** Chữ ở ô Ghi thêm chỉ rõ một kiểu chấu => những kiểu chọn được cùng với nó. */
	const WORDS = [
		'chấu tròn|chấu thanh tròn|thanh tròn|hạt tròn|chấu hạt|chấu bi' => [ 'tron', 'hat', 'doi' ],
		'lá dẹp|lá dẹt|chấu dẹp|chấu dẹt|chấu lá' => [ 'la', 'doi' ],
		'vuốt nhọn|chấu nhọn'                     => [ 'nhon', 'doi' ],
	];

	/**
	 * What has to be declared for such a piece.
	 *
	 * @return string[]
	 */
	public static function fields( string $type, string $code ): array {
		$fields = self::ASKED[ $type ] ?? self::ASKED[ MakePlan::PENDANT ];
		return MakePlan::PLAIN === $code ? array_values( array_diff( $fields, self::OF_STONE ) ) : $fields;
	}

	/**
	 * Only what can be meant: known parts with known kinds.
	 *
	 * @param mixed    $value  From a form, the AI or the database.
	 * @param string[] $fields fields().
	 * @return array<string,int|string>
	 */
	public static function clean( $value, array $fields ): array {
		$out = [];
		foreach ( $fields as $field ) {
			$one = is_array( $value ) ? ( $value[ $field ] ?? null ) : null;
			if ( 'count' === $field ) {
				if ( is_numeric( $one ) && $one >= 1 && $one <= self::MOST_PRONGS ) {
					$out[ $field ] = (int) $one;
				}
			} elseif ( is_string( $one ) && ( self::OTHER === $one || isset( self::PARTS[ $field ][1][ $one ] ) ) ) {
				$out[ $field ] = $one;
			}
		}
		if ( in_array( $out['prong'] ?? '', self::PRONGLESS, true ) ) {
			unset( $out['count'], $out['at'] );
		}
		return $out;
	}

	/**
	 * What is still to be said before the AI may draw.
	 *
	 * @param array<string,int|string> $parts  clean().
	 * @param string[]                 $fields fields().
	 * @param string                   $note   The owner's own words.
	 * @return string[] Names of parts.
	 */
	public static function missing( array $parts, array $fields, string $note ): array {
		$out = [];
		if ( in_array( $parts['prong'] ?? '', self::PRONGLESS, true ) ) {
			$fields = array_diff( $fields, [ 'count', 'at' ] );
		}
		foreach ( $fields as $field ) {
			if ( ! isset( $parts[ $field ] ) ) {
				$out[] = self::label( $field );
			}
		}
		if ( ! $out && in_array( self::OTHER, $parts, true ) && mb_strlen( trim( $note ) ) < 5 ) {
			$out[] = 'ô Ghi thêm (đã chọn "Khác")';
		}
		return $out;
	}

	/**
	 * Where the owner's own words say the opposite of what was chosen. The AI would have to guess which is right: #1544 still
	 * said "4 chấu tròn nhỏ" when flat leaves were chosen (2027-01-02).
	 *
	 * @param array<string,int|string> $parts clean().
	 * @param string                   $note  The owner's own words.
	 * @return string[] Sentences for the owner.
	 */
	public static function against( array $parts, string $note ): array {
		// Bỏ phần đứng sau chữ "không" và những câu nói về đá nhỏ: chấu hạt giữ đá nhỏ trên vai không ngược với chấu đá chủ.
		$said  = preg_split( '/[.,;\r\n]+/u', (string) preg_replace( '/(?<!\p{L})không(?!\p{L})[^.,;\r\n]*/u', '', mb_strtolower( $note ) ) );
		$note  = implode( '. ', preg_grep( '/đá nhỏ|đá tấm|đá phụ|đá trắng|vai nhẫn|đai nhẫn|halo/u', $said ? $said : [], PREG_GREP_INVERT ) );
		$prong = (string) ( $parts['prong'] ?? '' );
		$out   = [];
		foreach ( '' === $prong || self::OTHER === $prong ? [] : self::WORDS as $words => $kinds ) {
			if ( ! in_array( $prong, $kinds, true ) && preg_match( '/(?:' . $words . ')(?!\p{L})/u', $note, $found ) ) {
				$out[] = 'ghi "' . $found[0] . '" mà Kiểu chấu chọn "' . self::kind( $parts, 'prong' ) . '"';
			}
		}
		if ( isset( $parts['count'] ) && preg_match( '/(?<!\d)(\d{1,2})\s*chấu/u', $note, $found ) && (int) $found[1] !== (int) $parts['count'] ) {
			$out[] = 'ghi "' . $found[0] . '" mà Số chấu chọn ' . $parts['count'];
		}
		return $out;
	}

	public static function label( string $field ): string {
		return 'count' === $field ? 'Số chấu trên mỗi viên đá chủ' : ( self::PARTS[ $field ][0] ?? $field );
	}

	/** The kind in Vietnamese, without what stands in brackets. '' = not declared, or described in words. */
	public static function kind( array $parts, string $field ): string {
		return trim( (string) preg_replace( '/\s*\([^)]*\)/u', '', self::PARTS[ $field ][1][ $parts[ $field ] ?? '' ][0] ?? '' ) );
	}

	/**
	 * The declaration in short, for the log and the page.
	 *
	 * @param array<string,int|string> $parts clean().
	 * @return string[]
	 */
	public static function said( array $parts ): array {
		$out = [];
		foreach ( $parts as $field => $one ) {
			$out[] = 'count' === $field ? $one . ' chấu' : self::label( $field ) . ': ' . mb_strtolower( self::OTHER === $one ? 'khác' : self::kind( $parts, $field ) );
		}
		return $out;
	}

	/**
	 * The declaration as the AI reads it.
	 *
	 * @param array<string,int|string> $parts clean().
	 * @return string[] English sentences.
	 */
	public static function lines( array $parts ): array {
		$out  = [];
		$kind = (string) ( $parts['prong'] ?? '' );
		$is   = static function ( string $field ) use ( $parts ): string {
			return self::PARTS[ $field ][1][ $parts[ $field ] ?? '' ][1] ?? '';
		};
		if ( '' !== $is( 'prong' ) ) {
			$out[] = $is( 'prong' ) . ( in_array( $kind, self::PRONGLESS, true ) ? '' : ' ' . ( self::SLIM[ $kind ] ?? self::SLIM[''] ) );
		}
		if ( isset( $parts['count'] ) ) {
			$where = $is( 'at' );
			$out[] = 'Exactly ' . $parts['count'] . ( 'doi' === $kind ? ' places with a double prong' : ' prongs' ) . ' on EACH main stone' . ( '' !== $where ? ', ' . $where . ', when the piece is seen straight from the front; a piece that lies turned in its photograph keeps that turn' : '' ) . '. A prong behind the stone may be hidden at some angles, but there is never one more.';
		}
		foreach ( [
			'head'  => 'The setting under the main stone: ',
			'cut'   => 'Cut of the main stone: ',
			'side'  => '',
			'band'  => 'Band: ',
			'back'  => 'Fastening: ',
			'bail'  => 'Bail: ',
			'link'  => 'Chain: ',
			'clasp' => 'Clasp: ',
			'metal' => 'Metal: ',
		] as $field => $before ) {
			if ( '' !== $is( $field ) ) {
				$out[] = $before . rtrim( $is( $field ), '.' ) . '.';
			}
		}
		return $out;
	}

	/**
	 * The kinds to choose from, for the AI that reads the photographs.
	 *
	 * @param string[] $fields fields().
	 * @return string[]
	 */
	public static function choices( array $fields ): array {
		$out = [];
		foreach ( $fields as $field ) {
			if ( 'count' === $field ) {
				$out[] = '  "count" = number of prongs on ONE main stone, 1 to ' . self::MOST_PRONGS . '; null without prongs';
				continue;
			}
			$kinds = [];
			foreach ( self::PARTS[ $field ][1] as $key => [ , $words ] ) {
				$kinds[] = '"' . $key . '" ' . rtrim( $words, '.' );
			}
			$out[] = '  "' . $field . '" = one of: ' . implode( '; ', $kinds ) . '; "' . self::OTHER . '" something else';
		}
		return $out;
	}

	/**
	 * What the owner declared for this product before.
	 *
	 * @return array{parts:array<string,int|string>,note:string}
	 */
	public static function saved( int $product, string $type, string $code ): array {
		$saved = get_post_meta( $product, self::META, true );
		return [
			'parts' => self::clean( is_array( $saved ) ? ( $saved['parts'] ?? null ) : null, self::fields( $type, $code ) ),
			'note'  => is_array( $saved ) && is_string( $saved['note'] ?? null ) ? $saved['note'] : '',
		];
	}

	/**
	 * @param array<string,int|string> $parts clean().
	 */
	public static function save( int $product, array $parts, string $note ): void {
		update_post_meta(
			$product,
			self::META,
			wp_slash(
				[
					'parts' => $parts,
					'note'  => $note,
					'by'    => get_current_user_id(),
					'at'    => time(),
				]
			)
		);
	}
}
