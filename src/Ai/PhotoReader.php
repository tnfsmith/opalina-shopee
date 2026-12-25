<?php
/**
 * Lets the AI look at product photos: what does each one show, where is the main stone, and what has to stay in sight when
 * the photo is shown from nearby. It only sorts photos; it does not write or change anything a customer sees. Only photos are sent, no order and no buyer.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\NineSet;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class PhotoReader {

	/** Which model could read a picture: AiClient::mark(). */
	const EYES = 'opl_shopee_ai_eyes';

	/** Nhiều ảnh hơn thì model hay nhầm thứ tự. */
	const AT_ONCE = 6;

	/** Đủ để nhận ra viên đá, mà câu hỏi vẫn nhẹ. */
	const SIDE = 768;

	const ANSWER = 1500;

	/** Cloudflare ngắt trang quản trị sau 100 giây. */
	const SECONDS = 80;

	const SYSTEM = 'Bạn xếp loại ảnh sản phẩm cho một shop trang sức. Chỉ dựa vào điều nhìn thấy trong ảnh, không đoán. Chỉ trả về JSON, không viết gì khác.';

	/** Ảnh cận cảnh phải thấy trọn phần nào, theo loại món. Chia sẵn cho AI thì nó không khoanh cả sợi dây hay cả vòng nhẫn. */
	const PARTS = [
		NineSet::EARRING  => 'cả hai chiếc bông tai, kể cả phần chuôi và phần rủ xuống. Ảnh chỉ có một chiếc thì ôm trọn chiếc đó',
		NineSet::RING     => 'mặt nhẫn: viên đá chính, ổ đá và các viên đá tấm quanh nó, không tính vòng đai phía sau',
		NineSet::NECKLACE => 'mặt dây: viên đá, khung viền và móc treo, không tính sợi dây. Không có mặt dây thì ôm viên ngọc hoặc viên đá chính',
		NineSet::BRACELET => 'viên ngọc hoặc viên đá chính cùng các chi tiết liền kề hai bên, không tính cả sợi dây',
		''                => 'phần chính của món hàng: viên đá và các chi tiết quanh nó',
	];

	/** @var AiClient */
	private $client;

	public function __construct( AiClient $client ) {
		$this->client = $client;
	}

	/** The reader for the AI in use. Sorting photos needs little thinking. */
	public static function of( AiConfig $config ): self {
		return new self( $config->client( 'low' ) );
	}

	/**
	 * Some gateways drop pictures for a model that cannot see, and the model then makes something up. So it has to read a
	 * number from a picture once.
	 *
	 * @throws SyncException When it cannot see.
	 */
	public function test(): void {
		if ( get_option( self::EYES ) === $this->client->mark() ) {
			return;
		}
		$number = (string) wp_rand( 1000, 9999 );
		$answer = $this->client->look( 'Bạn đọc số trong ảnh.', 'Trong ảnh có một số gồm 4 chữ số. Chỉ trả lời đúng số đó. Không thấy ảnh thì trả lời: khong.', [ self::sign( $number ) ], 50, self::SECONDS );
		if ( ! preg_match( '/(?<!\d)' . $number . '(?!\d)/', $answer ) ) {
			throw new SyncException( 'Model ' . $this->client->model() . ' không xem được ảnh. Vào Shopee Sync → Cấu hình AI, chọn model có khả năng xem ảnh.' );
		}
		update_option( self::EYES, $this->client->mark(), false );
	}

	/** @return string JPG with this number. */
	private static function sign( string $number ): string {
		$small = imagecreatetruecolor( 9 * strlen( $number ) + 12, 24 );
		imagefill( $small, 0, 0, (int) imagecolorallocate( $small, 255, 255, 255 ) );
		imagestring( $small, 5, 6, 4, $number, (int) imagecolorallocate( $small, 0, 0, 0 ) );
		$large = imagescale( $small, 8 * imagesx( $small ), 8 * imagesy( $small ), IMG_NEAREST_NEIGHBOUR );
		ob_start();
		imagejpeg( $large ? $large : $small, null, 90 );
		return (string) ob_get_clean();
	}

	/**
	 * Look at the photos of one product and remember what they show.
	 *
	 * @param int[]  $photos Attachments, not more than AT_ONCE.
	 * @param string $name   Product.
	 * @return array<int,string> Photo => what it shows, one of PhotoRole::LABELS. A photo the AI said nothing about is missing.
	 * @throws SyncException When there is no usable answer.
	 */
	public function read( array $photos, string $name ): array {
		$photos = array_slice( array_values( $photos ), 0, self::AT_ONCE );
		$sheets = [];
		foreach ( $photos as $i => $photo ) {
			try {
				$sheets[] = CutStore::sheet( $photo, self::SIDE );
			} catch ( SyncException $e ) {
				unset( $photos[ $i ] );
			}
		}
		$photos = array_values( $photos );
		$out    = [];
		if ( ! $photos ) {
			return $out;
		}
		foreach ( self::answers( $this->client->look( self::SYSTEM, self::question( $name, count( $photos ) ), $sheets, self::ANSWER, self::SECONDS ), count( $photos ) ) as $i => [ $role, $spot, $box ] ) {
			PhotoRole::learn( $photos[ $i ], $role, $spot, $box );
			$out[ $photos[ $i ] ] = $role;
		}
		return $out;
	}

	/** The question about this many photos. */
	public static function question( string $name, int $count ): string {
		return 'Có ' . $count . ' ảnh của sản phẩm "' . $name . '", đánh số từ 1 theo thứ tự gửi. Với mỗi ảnh cho biết:
- "loai": đúng một trong các chữ sau
  item = chỉ có món hàng, không có người, không có hộp
  worn = người thật đang đeo món hàng (thấy tay, cổ, tai hoặc người)
  set = món hàng đặt cùng món trang sức khác
  box = món hàng nằm trong hộp, hoặc túi, hộp, thẻ của shop
  cert = giấy kiểm định, giấy chứng nhận
  other = không thuộc loại nào ở trên
- "da": vị trí viên đá chính, viên lớn nhất: [x tâm, y tâm, bề ngang viên đá], tính bằng phần trăm của ảnh từ 0 đến 100, x từ trái sang, y từ trên xuống. Không thấy rõ viên đá thì để null.
- "khung": hình chữ nhật nhỏ nhất ôm trọn ' . self::PARTS[ NineSet::type( $name ) ] . ': [cạnh trái, cạnh trên, cạnh phải, cạnh dưới], cùng đơn vị phần trăm. Không được cắt mất phần nào. Không thấy trọn thì để null.
Trả về JSON: {"anh":[{"so":1,"loai":"item","da":[50,42,12],"khung":[30,25,71,64]}]}';
	}

	/**
	 * @return array<int,array{0:string,1:array{0:float,1:float,2:float}|null,2:array{0:float,1:float,2:float,3:float}|null}>
	 *         Place of the photo from 0 => what it shows, where the stone is and what has to stay in sight.
	 * @throws SyncException When the answer has nothing usable.
	 */
	public static function answers( string $text, int $count ): array {
		$out  = [];
		$list = AiWriter::json( $text )['anh'] ?? null;
		foreach ( is_array( $list ) ? $list : [] as $one ) {
			$at   = is_array( $one ) && is_numeric( $one['so'] ?? null ) ? (int) $one['so'] - 1 : -1;
			$role = is_array( $one ) && is_string( $one['loai'] ?? null ) ? strtolower( trim( $one['loai'] ) ) : '';
			if ( $at >= 0 && $at < $count && isset( PhotoRole::LABELS[ $role ] ) ) {
				$spot       = PhotoRole::spot( self::parts( $one['da'] ?? null, 3 ) );
				$out[ $at ] = [ $role, $spot, self::around( $spot, PhotoRole::box( self::parts( $one['khung'] ?? null, 4 ) ) ) ];
			}
		}
		if ( ! $out ) {
			throw new SyncException( 'AI chưa xếp loại được ảnh nào. Thử lại hoặc chọn model khác.', true );
		}
		return $out;
	}

	/**
	 * @param mixed $values Numbers in percent. Some models answer in parts of 1 whatever they are told.
	 * @return float[]|null Parts of 1, null = not this many numbers.
	 */
	private static function parts( $values, int $count ): ?array {
		$values = is_array( $values ) ? array_values( array_filter( $values, 'is_numeric' ) ) : [];
		if ( count( $values ) !== $count ) {
			return null;
		}
		$whole = max( $values ) <= 1 ? 1 : 100;
		return array_map(
			static function ( $value ) use ( $whole ): float {
				return (float) $value / $whole;
			},
			$values
		);
	}

	/**
	 * The stone belongs into the box. When it does not lie there, one of the two is wrong, and nobody knows which.
	 *
	 * @param array{0:float,1:float,2:float}|null           $spot PhotoRole::spot().
	 * @param array{0:float,1:float,2:float,3:float}|null $box  PhotoRole::box().
	 * @return array{0:float,1:float,2:float,3:float}|null
	 */
	private static function around( ?array $spot, ?array $box ): ?array {
		if ( ! $spot || ! $box ) {
			return $box;
		}
		return $spot[0] >= $box[0] && $spot[0] <= $box[2] && $spot[1] >= $box[1] && $spot[1] <= $box[3] ? $box : null;
	}

	/** Can the AI in use be asked at all? */
	public static function ready( AiConfig $config ): bool {
		return $config->ready() && Picture::available();
	}
}
