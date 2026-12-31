<?php
/**
 * The library of styles: the seven that come with the plugin (drawn once, see docs/trang-tri) and the frames the owner
 * uploaded. A style has one frame for every kind of picture; all sizes in a frame are in units of its w and h.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class Frames {

	/** Không khung: ảnh gốc. */
	const PLAIN = 'none';

	const COVER = 'cover';
	const PHOTO = 'photo';
	const TRIO  = 'trio';
	const SHOP  = 'shop';
	const WIDE  = 'wide';

	/** Banner vuông và banner ở tab Sản phẩm, chỉ có ở các bộ ảnh bìa dựng sẵn (covers). */
	const SQUARE = 'square';
	const CARD   = 'card';

	/** Đứng trước mã của bộ ảnh bìa dựng sẵn, để không lẫn với mẫu trang trí. */
	const COVERS = 'bia-';

	/** Các ảnh của mẫu Bộ 9 Ảnh, mỗi ảnh một việc (NineSet). */
	const VIEW   = 'view';
	const CLOSE  = 'close';
	const PAIR   = 'pair';
	const ANGLES = 'angles';
	const SPEC   = 'spec';
	const SIZE   = 'size';
	const CHAIN  = 'chain';
	const GIFT   = 'gift';
	const CARE   = 'care';

	/** Bài bán nhiều sản phẩm: mỗi món một ô, có tên màu hoặc loại đá (GroupSet). Bản vẽ theo số món trong tấm. */
	const MIX = 'mix';

	/** Ảnh gốc nằm giữa các ảnh có khung. */
	const CLEAN = 'clean';

	const KINDS = [
		self::COVER  => 'Ảnh đại diện',
		self::PHOTO  => 'Ảnh chi tiết',
		self::TRIO   => 'Ảnh ghép ba góc',
		self::VIEW   => 'Ảnh thật có lời',
		self::CLOSE  => 'Cận cảnh',
		self::PAIR   => 'Hai góc nhìn',
		self::ANGLES => 'Nhiều góc nhìn',
		self::MIX    => 'Các mẫu để chọn',
		self::SPEC   => 'Thông số',
		self::SIZE   => 'Bảng size nhẫn',
		self::CHAIN  => 'Độ dài dây',
		self::GIFT   => 'Gói quà',
		self::CARE   => 'Bảo hành, cam kết',
		self::SHOP   => 'Ảnh bìa shop',
		self::WIDE   => 'Banner',
		self::CLEAN  => 'Ảnh gốc',
	];

	/** Ảnh chỉ bày một tấm ảnh gốc: tấm có khung này là chính tấm đó. Các loại còn lại là ảnh ghép thêm. */
	const ALONE = [ self::COVER, self::PHOTO, self::VIEW, self::CLOSE ];

	/** Trong mẫu Bộ 9 Ảnh, các loại này dùng ảnh tách nền. Loại còn lại cho thấy ảnh thật. */
	const ON_WHITE = [ self::COVER, self::MIX, self::PAIR, self::ANGLES, self::SPEC, self::SIZE, self::CHAIN, self::CARE ];

	/** Biểu tượng theo đúng thứ tự trong tệp icons.webp của từng mẫu. */
	const ICONS = [
		'gem'    => 'Viên đá',
		'cert'   => 'Giấy kiểm định',
		'shield' => 'Khiên bảo hành',
		'pearl'  => 'Ngọc trai',
		'shine'  => 'Làm sạch',
		'gift'   => 'Hộp quà',
	];

	/** @var array<string,mixed>|null */
	private static $file;

	/** @var array<string,array<string,mixed>> */
	private $styles;

	/**
	 * @param array<string,array<string,mixed>> $own DecorConfig::own().
	 */
	public function __construct( array $own = [] ) {
		$this->styles = self::file()['styles'];
		foreach ( $own as $id => $frame ) {
			$this->styles[ $id ] = [
				'name'   => $frame['name'],
				'when'   => $frame['when'],
				'about'  => '',
				'banner' => [ '', '', '' ],
				'own'    => $frame['file'],
				'kinds'  => [
					self::COVER => [
						'w'      => 1200,
						'h'      => 1200,
						'photos' => [ $frame['slot'] ],
						'texts'  => [],
						'icons'  => [],
					],
				],
			];
		}
	}

	/**
	 * @return array{v:int,styles:array<string,array<string,mixed>>,covers:array<string,array<string,mixed>>}
	 */
	private static function file(): array {
		if ( null === self::$file ) {
			$read       = json_decode( (string) file_get_contents( self::folder() . '/frames.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			self::$file = is_array( $read ) ? $read : [
				'v'      => 0,
				'styles' => [],
				'covers' => [],
			];
			foreach ( self::$file['styles'] as $id => $style ) {
				if ( isset( $style['like'] ) ) { // Cùng khung với mẫu khác, chỉ khác ảnh đặt vào.
					self::$file['styles'][ $id ]['kinds'] = self::$file['styles'][ $style['like'] ]['kinds'];
				}
			}
		}
		return self::$file;
	}

	/**
	 * Finished covers of the shop for each occasion: scenes with several products, only the words are added.
	 *
	 * @return array<string,array{name:string,when:string,months:int[],about:string,banner:string[],kinds:array<string,array<string,mixed>>,more?:array<int,array{banner:string[],kinds:array<string,array<string,mixed>>}>}>
	 */
	public static function covers(): array {
		return self::file()['covers'] ?? [];
	}

	/**
	 * The pictures of one set: the first one, and the others with the same colours but other products and words.
	 *
	 * @param array<string,mixed> $cover covers() entry.
	 * @return array<int,array{banner:string[],kinds:array<string,array<string,mixed>>}> Counted from 1.
	 */
	public static function shots( array $cover ): array {
		$out = [];
		foreach ( array_merge( [ $cover ], $cover['more'] ?? [] ) as $i => $shot ) {
			$out[ $i + 1 ] = [
				'banner' => $shot['banner'],
				'kinds'  => $shot['kinds'],
			];
		}
		return $out;
	}

	/** Under which name the words of a picture are kept. The first one has the name it had when a set was one picture. */
	public static function cover_key( string $id, int $shot ): string {
		return self::COVERS . $id . ( $shot > 1 ? '-' . $shot : '' );
	}

	public static function folder(): string {
		return dirname( __DIR__, 3 ) . '/assets/frames';
	}

	public static function font( string $name ): string {
		return dirname( __DIR__, 3 ) . '/assets/fonts/' . ( [
			'sans-bold'  => 'WorkSans-Bold',
			'serif'      => 'Lora-Regular',
			'serif-bold' => 'Lora-Bold',
		][ $name ] ?? 'WorkSans-Regular' ) . '.ttf';
	}

	/**
	 * @return array<string,array<string,mixed>> id => name, when, about, banner, kinds; own = attachment of an uploaded frame;
	 *         like = style whose frames it uses; cut = it shows the products cut out (CutStore); nine = every picture has its own
	 *         job (NineSet).
	 */
	public function styles(): array {
		return $this->styles;
	}

	public function has( string $style ): bool {
		return self::PLAIN === $style || isset( $this->styles[ $style ] );
	}

	public function name( string $style ): string {
		return self::PLAIN === $style ? 'Ảnh gốc, không khung' : (string) ( $this->styles[ $style ]['name'] ?? 'Mẫu đã xóa' );
	}

	/**
	 * @param string $line One of DecorConfig::LINES: some pictures are drawn differently for each, such as with a certificate.
	 *                     For MIX the number of products in it, see drawing().
	 * @return array{w:int,h:int,photos:array<int,array<string,mixed>>,texts:array<int,array<string,mixed>>,icons:array<int,array<string,mixed>>,at?:int,note?:string}|null
	 *         at = when it was drawn again, note = what is different since, for the owner.
	 */
	public function kind( string $style, string $kind, string $line = '' ): ?array {
		$frame = $this->styles[ $style ]['kinds'][ $kind ] ?? null;
		return $frame ? ( $frame['for'][ $line ] ?? [] ) + $frame : null;
	}

	/**
	 * Which drawing of a kind is used, for kind() and version().
	 *
	 * @param string $line  One of DecorConfig::LINES.
	 * @param int    $count Photos in the picture.
	 */
	public static function drawing( string $kind, string $line, int $count ): string {
		return self::MIX === $kind ? (string) $count : $line;
	}

	/**
	 * Changes when the drawing does, so that pictures made with the old one are not taken for the new one. A kind drawn again
	 * alone has a number of its own, and so has its drawing for one line of products: the others stay as they are.
	 *
	 * @param string $line As in kind().
	 */
	public function version( string $style, string $kind = '', string $line = '' ): string {
		$own = (string) ( ( (array) $this->kind( $style, $kind, $line ) )['v'] ?? '' );
		return isset( $this->styles[ $style ]['own'] ) ? 'f' . $this->styles[ $style ]['own'] : 'v' . self::file()['v'] . ( '' !== $own ? '.' . $own : '' );
	}

	/** All these numbers together: another drawing somewhere means that the bucket has to be looked through again. */
	public static function drawn(): string {
		$out = 'v' . self::file()['v'];
		foreach ( self::file()['styles'] as $id => $style ) {
			foreach ( $style['kinds'] as $kind ) {
				foreach ( array_column( array_merge( [ $kind ], array_values( $kind['for'] ?? [] ) ), 'v' ) as $own ) {
					$out .= ' ' . $id . $own;
				}
			}
		}
		return $out;
	}

	/** Does this style show the products cut out of their photos? */
	public function cuts( string $style ): bool {
		return ! empty( $this->styles[ $style ]['cut'] );
	}

	/** Has every picture of this style a job of its own (NineSet)? */
	public function nine( string $style ): bool {
		return ! empty( $this->styles[ $style ]['nine'] );
	}

	/** The style with a job for every picture, '' = there is none. */
	public function nine_style(): string {
		return (string) current( array_filter( array_map( 'strval', array_keys( $this->styles ) ), [ $this, 'nine' ] ) );
	}

	/** Folder with the files of a style. */
	public function files( string $style ): string {
		return (string) ( $this->styles[ $style ]['like'] ?? $style );
	}

	/** File with the frame, transparent where the photos go. */
	public function overlay( string $style, string $kind, string $line = '' ): string {
		$own = (int) ( $this->styles[ $style ]['own'] ?? 0 );
		return $own ? (string) get_attached_file( $own ) : self::folder() . '/' . ( $this->kind( $style, $kind, $line )['file'] ?? $this->files( $style ) . '/' . $kind ) . '.webp'; // file = dùng chung hình khung với loại khác.
	}

	/** Row of icons in the colour of the style. */
	public function icons( string $style ): string {
		return self::folder() . '/' . $this->files( $style ) . '/icons.webp';
	}
}
