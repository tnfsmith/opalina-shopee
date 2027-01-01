<?php
/**
 * Looks at the photos of one piece before anything is drawn: how it is built, where it lies in each photo and which photo
 * each picture of the set is retouched from. Afterwards it holds every drawn picture against the photos. It sees product
 * photos without people and nothing else.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class PieceReader {

	/** Cạnh ảnh gửi đi xem, px. Ảnh chụp còn cả nền nên phải lớn hơn lúc xếp loại. */
	const SIDE = 1600;

	const ANSWER  = 3000;
	const SECONDS = 180;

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
	 * @param array{type:string,build:string} $job    What the shop knows.
	 * @return array{facts:string[],said:string[],box:array<int,array{0:float,1:float,2:float,3:float}|null>,base:array<int,array{0:int,1:array{0:float,1:float,2:float,3:float}|null}>}
	 * @throws SyncException When there is no usable answer.
	 */
	public function learn( array $sheets, array $job ): array {
		return self::learnt( $this->client->look( self::SYSTEM, self::study( $job, count( $sheets ) ), array_values( $sheets ), self::ANSWER, self::SECONDS ), array_keys( $sheets ) );
	}

	/**
	 * @param array{type:string,build:string} $job What the shop knows.
	 */
	public static function study( array $job, int $count ): string {
		$views = [];
		foreach ( MakePlan::ANGLES[ $job['type'] ] ?? [] as $slot => $view ) {
			$views[] = '  ' . $slot . ' = ' . $view;
		}
		return 'There are ' . $count . ' photographs, numbered from 1, of ONE real piece of silver jewellery: ' . ( MakePlan::TYPES[ $job['type'] ][2] ?? 'a piece of jewellery' ) . '. They will be retouched into catalogue pictures, and nothing of the real piece may change.
' . ( '' !== $job['build'] ? 'The shop counted on the real piece, in Vietnamese, and this is right: ' . $job['build'] . "\n" : '' ) . 'Return:
- "facts": 4 to ' . self::MOST . ' short English sentences that describe the construction so exactly that somebody who never saw it could draw it. Number of main stones and their cut; prongs for EACH main stone: how many, where they sit, shape and width of the tip in percent of the stone; the setting under the stone: open or closed, shape, thickness and curve of its bars or walls, where they meet; small side stones: how many, how set; bail, post, clutch, band, chain and how they are joined; their size compared with the stone. Name everything that is easily misread, for example a part of the clutch behind the stone that looks like beads on the setting. Only what the photographs show.
- "said": the same facts for the owner, up to 6 short sentences in Vietnamese.
- "photos": for every photograph {"n":1,"box":[left,top,right,bottom]}, the smallest rectangle around the WHOLE piece (for a pair: both), with posts, clutches and bail, in percent of the photograph from 0 to 100. Leave out mirror images on a glossy table, shadows and props. null when the piece is cut off or not sharp.
- "pictures": which photograph each catalogue picture is retouched from, keeping the camera angle of the photograph:
' . implode( "\n", $views ) . '
  The angle does not have to match exactly; sharp, complete and well lit counts more. Use one photograph for only ONE of 1, 3, 5 and 6, and fill 1 first, then 5, then 6. 3 only from a photograph taken straight from the front. 7 is a closer look: take the photograph where the setting is sharpest, it may be used again, and add "box": for a pair the rectangle around ONE complete piece with post and clutch, otherwise around the part where setting and stone are seen best. null when no photograph is good enough.
JSON: {"facts":["..."],"said":["..."],"photos":[{"n":1,"box":[20,35,80,70]}],"pictures":{"1":{"n":1},"3":null,"5":{"n":2},"6":null,"7":{"n":2,"box":[20,40,50,70]}}}';
	}

	/**
	 * @param int[] $photos The photos in the order they were sent.
	 * @return array{facts:string[],said:string[],box:array<int,array{0:float,1:float,2:float,3:float}|null>,base:array<int,array{0:int,1:array{0:float,1:float,2:float,3:float}|null}>}
	 * @throws SyncException When the answer has nothing usable.
	 */
	public static function learnt( string $text, array $photos ): array {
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
			if ( $box ) {
				$base[ $slot ]  = [ $photo, $box ];
				$used[ $photo ] = true;
			}
		}
		return [
			'facts' => $facts,
			'said'  => self::lines( $answer['said'] ?? null, 6, 250 ),
			'box'   => $boxes,
			'base'  => $base,
		];
	}

	/**
	 * Does this picture show the real piece?
	 *
	 * @param string[]                                          $sheets JPGs: photographs, then the picture.
	 * @param array{type:string,build:string,facts:string[]} $job    What is known.
	 * @param bool                                              $kept   The picture was retouched from the first photograph.
	 * @return array<int,array{bad:bool,said:string,fix:string}> What is wrong.
	 * @throws SyncException When there is no usable answer.
	 */
	public function judge( array $sheets, array $job, bool $kept ): array {
		return self::judged( $this->client->look( self::SYSTEM, self::trial( $job, count( $sheets ) - 1, $kept ), $sheets, self::ANSWER, self::SECONDS ) );
	}

	/**
	 * @param array{type:string,build:string,facts:string[]} $job What is known.
	 */
	public static function trial( array $job, int $photos, bool $kept ): string {
		$last = $photos + 1;
		return ( $photos > 1 ? 'Pictures 1 to ' . $photos . ' are photographs' : 'Picture 1 is a photograph' ) . ' of ONE real piece of silver jewellery, ' . ( MakePlan::TYPES[ $job['type'] ][2] ?? 'a piece of jewellery' ) . '. Picture ' . $last . ' is a catalogue picture of it' . ( $kept ? ', retouched from picture 1 with the same camera angle' : ', taken from another side' ) . '. A customer buys after picture ' . $last . ', so it has to show the same piece.
What is known about the real piece:
- ' . implode( "\n- ", $job['facts'] ) . ( '' !== $job['build'] ? "\n- Counted by the shop, in Vietnamese: " . $job['build'] : '' ) . '
Check picture ' . $last . ' part by part: count the prongs on each stone one by one; size of the prong tips; setting open or closed, shape and thickness of its bars or walls; number and place of the small stones; bail, post, clutch, band and links complete, straight and joined where they belong; proportions; nothing added, doubled or melted together' . ( $kept ? '; same camera angle and position of each part as in picture 1' : '' ) . '; does it look like a real photograph and not like a computer drawing.
These are wanted and no fault: white background, clean polished silver, another stone colour than in the photographs, slimmer prong tips than in the photographs, a soft shadow, parts that are hidden at this angle, missing hands, props and mirror images' . ( 7 === ( $job['slot'] ?? 0 ) ? ', only one piece of a pair, parts outside the frame' : '' ) . '.
Return "faults": only what you see clearly, [] when there is none. "bad": true when a customer would get something else than the picture shows, or when it looks broken or unreal; false for a small difference. "said": one short Vietnamese sentence. "fix": one English sentence that tells the retoucher what to do.
JSON: {"faults":[{"bad":true,"said":"Viên trái có 5 chấu, món thật có 4.","fix":"The left stone has exactly four prongs, at the four diagonals."}]}';
	}

	/**
	 * @return array<int,array{bad:bool,said:string,fix:string}>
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
					'bad'  => true === ( $one['bad'] ?? null ),
					'said' => $said[0],
					'fix'  => self::lines( [ $one['fix'] ?? null ], 1, 300 )[0] ?? '',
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
