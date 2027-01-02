<?php
/**
 * Looks at the photos of one piece before anything is drawn: how it is built, where it lies in each photo and which photo
 * each picture of the set is retouched from. Afterwards it holds every drawn picture against the photos. It sees product
 * photos without people and nothing else.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Catalog\Decor\Build;
use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class PieceReader {

	/** Cạnh ảnh gửi đi xem, px. Ảnh chụp còn cả nền nên phải lớn hơn lúc xếp loại. */
	const SIDE = 1600;

	const ANSWER  = 3000;
	const SECONDS = 180;

	/**
	 * Lỗi khiến khách nhận món khác với ảnh: phải sửa. Lỗi khác (độ dài theo góc nhìn, ánh bạc, hai chiếc giống nhau) chỉ
	 * ghi lại, vì sửa tới sửa lui làm tấm đã đẹp xấu đi (#1544, 2027-01-02).
	 */
	const GRAVE = [
		'count'   => 'another number of prongs, stones, posts, bails, links or other parts than the real piece',
		'prong'   => 'another KIND of prong than the real piece has, such as round dots or balls where it has flat strips, or flat strips where it has round bars; prongs of the right kind that are only slimmer or cleaner are "small"',
		'setting' => 'an open setting drawn closed or a closed one drawn open, or another kind of setting; bars or arms that are only a little thinner or thicker are "small"',
		'extra'   => 'a part the real piece does not have, or one that could not be seen from this side',
		'missing' => 'a part is missing that must be seen from this side',
		'broken'  => 'parts bent, torn off, melted together or joined where they do not belong',
		'marks'   => 'letters, numbers, hallmarks or anything that looks like them in the silver',
		'turned'  => 'a whole piece is mirrored or faces the opposite way, so that its post or bail points to the other side than in picture 1; standing a little straighter is "small"',
	];

	/** Cả chiếc quay sai hướng thì không sửa một chỗ được: chỉnh lại từ ảnh chụp. */
	const WHOLE = 'turned';

	/** Nhiều câu hơn thì lời dặn vẽ loãng. */
	const MOST = 10;

	const SYSTEM = 'You are a goldsmith and photo retoucher who checks product pictures of a jewellery shop. Say only what is clearly visible. Answer with JSON only.';

	/** @var AiClient */
	private $client;

	public function __construct( AiClient $client ) {
		$this->client = $client;
	}

	/**
	 * How the piece is built, and what to retouch.
	 *
	 * @param array<int,string>                $sheets Photo => JPG.
	 * @param array{type:string,build:string,code?:string,parts?:array<string,int|string>} $job What the shop knows.
	 * @return array<string,mixed> learnt().
	 * @throws SyncException When there is no usable answer.
	 */
	public function learn( array $sheets, array $job ): array {
		return self::learnt( $this->client->look( self::SYSTEM, self::study( $job, count( $sheets ) ), array_values( $sheets ), self::ANSWER, self::SECONDS ), array_keys( $sheets ), MakePlan::EARRING === $job['type'], Build::fields( $job['type'], $job['code'] ?? '' ) );
	}

	/**
	 * @param array{type:string,build:string,code?:string,parts?:array<string,int|string>} $job What the shop knows.
	 */
	public static function study( array $job, int $count ): string {
		$views = [];
		foreach ( MakePlan::ANGLES[ $job['type'] ] ?? [] as $slot => $view ) {
			$views[] = '  ' . $slot . ' = ' . $view;
		}
		$told = MakePlan::declared( $job );
		return 'There are ' . $count . ' photographs, numbered from 1, of ONE real piece of silver jewellery: ' . ( MakePlan::TYPES[ $job['type'] ][2] ?? 'a piece of jewellery' ) . '. They will be retouched into catalogue pictures, and nothing of the real piece may change.
' . ( '' !== $told ? $told . "\n" : '' ) . 'Return:
- "facts": 4 to ' . self::MOST . ' short English sentences that describe the construction so exactly that somebody who never saw it could draw it. Number of main stones and their cut; prongs for EACH main stone: how many, where they sit, shape of arm and tip seen from the front and from the side (flat strip, round bar, bead, pointed claw), with the width in percent of the stone; the setting under the stone: open or closed, shape, thickness and curve of its bars or walls, where they meet; small side stones: how many, how set; bail, post, clutch, band, chain and how they are joined; their size compared with the stone, but no length of a part that is seen at an angle. Name everything that is easily misread, for example a part of the clutch behind the stone that looks like beads on the setting. Only what the photographs show.
- "said": the same facts for the owner, up to 6 short sentences in Vietnamese.
- "parts": the kind of each part. Enlarge the photographs in your mind and compare the prongs from the front AND from the side: a flat strip that is bent over the stone looks like a small dot from the front, but it is "la" and not "hat". null when the photographs do not show it clearly; never guess:
' . implode( "\n", Build::choices( Build::fields( $job['type'], $job['code'] ?? '' ) ) ) . '
- "detail": {"n":1,"box":[left,top,right,bottom]}, in percent of the photograph: the ONE place where the prongs and the setting of a main stone are largest and sharpest, seen from the side or at an angle if possible; the rectangle goes closely round that one stone with its prongs and setting. null when no photograph shows them sharply.
- "photos": for every photograph {"n":1,"box":[left,top,right,bottom]}, the smallest rectangle around the WHOLE piece (for a pair: both), with posts, clutches and bail, in percent of the photograph from 0 to 100. Leave out mirror images on a glossy table, shadows and props. null only when the photograph itself cuts off the piece or the main part is not sharp. The end of a post that stands in a cushion or a part behind another one is no reason for null: it is completed from the other photographs.
- "pictures": which photograph each catalogue picture is retouched from, keeping the camera angle of the photograph:
' . implode( "\n", $views ) . '
  The angle does not have to match, any view that differs from the others is welcome; sharp and well lit counts more. Every photograph with a box should be used once before a picture is left null. Use one photograph for only ONE of 1, 3, 5 and 6, and fill 1 first, then 5, then 6. 3 only from a photograph taken straight from the front. 7 is a closer look: take the photograph where the setting is sharpest, it may be used again, and add "box": for a pair the rectangle around ONE complete piece with post and clutch, otherwise around the part where setting and stone are seen best. null when no photograph is good enough.
JSON: {"facts":["..."],"said":["..."],"parts":{"prong":"...","count":null,"at":null},"detail":{"n":2,"box":[40,30,55,48]},"photos":[{"n":1,"box":[20,35,80,70]}],"pictures":{"1":{"n":1},"3":null,"5":{"n":2},"6":null,"7":{"n":2,"box":[20,40,50,70]}}}';
	}

	/**
	 * @param int[]    $photos The photos in the order they were sent.
	 * @param bool     $pair   Two pieces: the closer look shows one of them.
	 * @param string[] $fields Build::fields().
	 * @return array{facts:string[],said:string[],parts:array<string,int|string>,detail:array{0:int,1:array{0:float,1:float,2:float,3:float}}|null,box:array<int,array{0:float,1:float,2:float,3:float}|null>,base:array<int,array{0:int,1:array{0:float,1:float,2:float,3:float}|null}>}
	 * @throws SyncException When the answer has nothing usable.
	 */
	public static function learnt( string $text, array $photos, bool $pair = false, array $fields = [] ): array {
		$answer = AiWriter::json( $text );
		$facts  = self::lines( $answer['facts'] ?? null, self::MOST, 400 );
		if ( ! $facts ) {
			throw new SyncException( 'AI chưa đọc được cấu tạo món hàng từ ảnh chụp.', true );
		}
		$boxes = array_fill_keys( $photos, null );
		foreach ( is_array( $answer['photos'] ?? null ) ? $answer['photos'] : [] as $one ) {
			$photo = self::photo( $one, $photos );
			if ( $photo ) {
				$boxes[ $photo ] = self::box( $one );
			}
		}
		$base = [];
		$used = [];
		foreach ( [ 1, 5, 6, 3, 7 ] as $slot ) { // Ít ảnh thì bìa được chọn trước.
			$one   = is_array( $answer['pictures'] ?? null ) ? ( $answer['pictures'][ $slot ] ?? null ) : null;
			$photo = self::photo( $one, $photos );
			if ( ! $photo || ( 7 !== $slot && ( isset( $used[ $photo ] ) || ! $boxes[ $photo ] ) ) ) {
				continue; // Hai tấm cùng một ảnh thì trùng góc; ảnh không thấy trọn món thì không dựng cả món từ đó.
			}
			$box = 7 === $slot ? self::box( $one ) : $boxes[ $photo ];
			if ( 7 === $slot && $pair && $box && $boxes[ $photo ] && self::most( $box, $boxes[ $photo ] ) ) {
				continue; // Cả đôi thì trùng góc với tấm khác: để AI vẽ một chiếc.
			}
			if ( $box ) {
				$base[ $slot ]  = [ $photo, $box ];
				$used[ $photo ] = true;
			}
		}
		$photo = self::photo( $answer['detail'] ?? null, $photos );
		$box   = self::box( $answer['detail'] ?? null );
		return [
			'facts'  => $facts,
			'said'   => self::lines( $answer['said'] ?? null, 6, 250 ),
			'parts'  => Build::clean( $answer['parts'] ?? null, $fields ),
			'detail' => $photo && $box ? [ $photo, $box ] : null,
			'box'    => $boxes,
			'base'   => $base,
		];
	}

	/**
	 * Is the one box nearly the whole other box?
	 *
	 * @param array{0:float,1:float,2:float,3:float} $part  Part of a photo.
	 * @param array{0:float,1:float,2:float,3:float} $whole The piece, or the pair.
	 */
	private static function most( array $part, array $whole ): bool {
		return ( $part[2] - $part[0] ) * ( $part[3] - $part[1] ) > 0.7 * ( $whole[2] - $whole[0] ) * ( $whole[3] - $whole[1] );
	}

	/**
	 * Does this picture show the real piece?
	 *
	 * @param string[]                                          $sheets JPGs: photographs, then the picture.
	 * @param array{type:string,build:string,facts:string[],detail?:bool} $job    What is known; detail = the last photograph is an enlarged part.
	 * @param bool                                              $kept   The picture was retouched from the first photograph.
	 * @return array<int,array{bad:bool,said:string,fix:string,all:bool}> What is wrong; all = it cannot be put right in one place.
	 * @throws SyncException When there is no usable answer.
	 */
	public function judge( array $sheets, array $job, bool $kept ): array {
		return self::judged( $this->client->look( self::SYSTEM, self::trial( $job, count( $sheets ) - 1, $kept ), $sheets, self::ANSWER, self::SECONDS ) );
	}

	/**
	 * @param array{type:string,build:string,facts:string[],detail?:bool,parts?:array<string,int|string>} $job What is known.
	 */
	public static function trial( array $job, int $photos, bool $kept ): string {
		$last  = $photos + 1;
		$told  = MakePlan::declared( $job );
		$grave = [];
		foreach ( self::GRAVE as $kind => $what ) {
			if ( $kept || self::WHOLE !== $kind ) { // Góc mới thì không có hướng nào để so.
				$grave[] = '  "' . $kind . '" = ' . $what;
			}
		}
		return ( $photos > 1 ? 'Pictures 1 to ' . $photos . ' are photographs' : 'Picture 1 is a photograph' ) . ' of ONE real piece of silver jewellery, ' . ( MakePlan::TYPES[ $job['type'] ][2] ?? 'a piece of jewellery' ) . '. ' . ( empty( $job['detail'] ) ? '' : 'Picture ' . $photos . ' is an enlarged part of one of them and shows the true shape of the prongs. ' ) . 'Picture ' . $last . ' is a catalogue picture of it' . ( $kept ? ', retouched from picture 1 with the same camera angle' : ', taken from another side' ) . '. A customer buys after picture ' . $last . ', so it has to show the same piece.
What is known about the real piece:
- ' . implode( "\n- ", $job['facts'] ) . ( '' !== $told ? "\n" . $told : '' ) . '
Check picture ' . $last . ' part by part: count the prongs on each stone one by one; KIND of the prongs, their face, edges and tip, next to the enlarged photograph; setting open or closed, shape and thickness of its bars or walls; number and place of the small stones; bail, post, clutch, band and links complete, straight and joined where they belong; nothing added, doubled or melted together; nothing in sight that could not be seen from this side, such as a post that stands up behind a stone seen straight from the front' . ( $kept ? '; same camera angle and position of each part as in picture 1' : '' ) . '; readable or made-up letters and numbers in the silver; marks in the silver.
These are wanted and no fault: white background, clean polished silver, another stone colour than in the photographs, prongs of the right kind that are slimmer and cleaner than in the photographs, missing hallmarks and engraved marks, a soft shadow, parts that are hidden at this angle, a post or bar that looks shorter because of the angle, two pieces of a pair that look alike, very even light and silver, missing hands, props and mirror images' . ( 7 === ( $job['slot'] ?? 0 ) ? ', only one piece of a pair, parts outside the frame' : '' ) . '.' . ( 7 === ( $job['slot'] ?? 0 ) && MakePlan::EARRING === $job['type'] ? ' This picture has to show exactly ONE earring; a second one in it is a fault of the kind "extra".' : '' ) . '
Return "faults": only what you see clearly, [] when there is none. Count again before you name a wrong number. "kind": one of
' . implode( "\n", $grave ) . '
  "small" = anything else worth telling the owner
"said": one short Vietnamese sentence. "fix": one or two English sentences for a retoucher who sees only picture ' . $last . ': which part, exactly where it is in the picture (left or right piece, direction), and whether to remove, add or reshape it.
JSON: {"faults":[{"kind":"count","said":"Viên trái có 5 chấu, món thật có 4.","fix":"On the left piece remove the fifth prong at the lower edge of the stone; keep the four at the diagonals."}]}';
	}

	/**
	 * @return array<int,array{bad:bool,said:string,fix:string,all:bool}>
	 * @throws SyncException When it is no answer to the question.
	 */
	public static function judged( string $text ): array {
		$faults = AiWriter::json( $text )['faults'] ?? null;
		if ( ! is_array( $faults ) ) {
			throw new SyncException( 'AI chưa so được ảnh dựng với ảnh chụp.', true );
		}
		$out = [];
		foreach ( array_slice( $faults, 0, 8 ) as $one ) {
			$said = self::lines( [ $one['said'] ?? null ], 1, 200 );
			if ( $said ) {
				$out[] = [
					'bad'  => is_string( $one['kind'] ?? null ) && isset( self::GRAVE[ $one['kind'] ] ),
					'said' => $said[0],
					'fix'  => self::lines( [ $one['fix'] ?? null ], 1, 300 )[0] ?? '',
					'all'  => self::WHOLE === ( $one['kind'] ?? null ),
				];
			}
		}
		return $out;
	}

	/**
	 * @param mixed $value  Something with the number of a photo.
	 * @param int[] $photos Photos.
	 * @return int 0 = none.
	 */
	private static function photo( $value, array $photos ): int {
		return is_array( $value ) && is_numeric( $value['n'] ?? null ) ? (int) ( $photos[ (int) $value['n'] - 1 ] ?? 0 ) : 0;
	}

	/**
	 * @param mixed $value Something with a box in percent.
	 * @return array{0:float,1:float,2:float,3:float}|null
	 */
	private static function box( $value ): ?array {
		$box   = is_array( $value ) && is_array( $value['box'] ?? null ) ? array_values( array_filter( $value['box'], 'is_numeric' ) ) : [];
		$whole = $box && max( $box ) <= 1 ? 1 : 100; // Có model trả phần của 1 dù đã dặn phần trăm.
		foreach ( $box as $i => $side ) {
			$box[ $i ] = (float) $side / $whole;
		}
		return 4 === count( $box ) ? PhotoRole::box( $box ) : null;
	}

	/**
	 * @param mixed $value List of sentences.
	 * @return string[]
	 */
	private static function lines( $value, int $most, int $long ): array {
		$out = [];
		foreach ( is_array( $value ) ? $value : [] as $line ) {
			$line = is_string( $line ) ? trim( mb_substr( sanitize_text_field( $line ), 0, $long ) ) : '';
			if ( '' !== $line && count( $out ) < $most ) {
				$out[] = $line;
			}
		}
		return $out;
	}
}
