<?php
/**
 * The set in which every picture answers one question of a customer: what is it, how does it look when worn, how does the
 * stone look, from other sides, with what does it go, what is it made of, which size, what comes with it, what is promised
 * (pure functions).
 *
 * A picture is only made when there is material for it. Nothing is invented: words come from the attributes of the product
 * and the promises of the shop.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class NineSet {

	const RING     = 'ring';
	const BRACELET = 'bracelet';
	const EARRING  = 'earring';
	const NECKLACE = 'necklace';

	/** Loại món theo tên, để ghi đúng "trên tay", "trên cổ". Xét theo thứ tự này. */
	const TYPES = [
		self::EARRING  => 'bông tai|khuyên tai|hoa tai',
		self::BRACELET => 'lắc tay|vòng tay|lắc chân',
		self::NECKLACE => 'mặt dây|dây chuyền|vòng cổ|choker',
		self::RING     => 'nhẫn',
	];

	const WORN = [
		self::EARRING  => 'Đeo thật trên tai',
		self::BRACELET => 'Đeo thật trên cổ tay',
		self::NECKLACE => 'Đeo thật trên cổ',
		self::RING     => 'Đeo thật trên tay',
	];

	/** Bảng thông số có chừng này dòng, và phải có ít nhất chừng này dòng là thuộc tính thật của món hàng. */
	const ROWS  = 5;
	const FACTS = 3;

	/** Dài hơn mức này thì một dòng của bảng không đủ chỗ. */
	const MAX_NAME  = 26;
	const MAX_VALUE = 34;

	/** Cam kết thứ tư của ảnh bảo hành: điều shop hứa với mọi món. */
	const SHINE = [ 'shine', 'Làm sạch, đánh bóng', 'miễn phí trọn đời' ];
	const GIFT  = [ 'gift', 'Gói quà Opalina', 'kèm thẻ bảo hành' ];

	/** Viên đá chiếm chừng này bề ngang của ảnh cận cảnh. */
	const STONE = 0.42;

	/** Cắt nhỏ hơn mức này (px của ảnh gốc) thì ảnh cận cảnh bị vỡ. */
	const LEAST_CROP = 800;

	/** Phóng ít hơn mức này thì không còn là cận cảnh. */
	const LEAST_ZOOM = 1.25;

	/** Bỏ dần từ cuối danh sách này khi shop được ít ảnh hơn. */
	const FIRST = [ Frames::COVER, PhotoRole::WORN, Frames::CLOSE, Frames::SPEC, Frames::SIZE, Frames::CHAIN, PhotoRole::CERT, Frames::ANGLES, Frames::PAIR, Frames::GIFT, PhotoRole::SET, Frames::CARE ];

	/**
	 * @param int[]                $photos Photos, the one for the cover first.
	 * @param array<int,string>    $roles  Photo => role (PhotoRole).
	 * @param array<string,mixed>  $kinds  Frames that can be used for this product, by kind.
	 * @param int                  $close  Photo with the stone from nearby, 0 = none.
	 * @param int                  $max    Most pictures, 0 = any number, then every photo is shown.
	 * @return array<int,array{kind:string,sources:int[]}>
	 */
	public static function arrange( array $photos, array $roles, array $kinds, int $close, int $max ): array {
		if ( ! $photos ) {
			return [];
		}
		$photos = array_values( $photos );
		$cover  = $photos[0];
		$of     = static function ( string $role ) use ( $photos, $roles, $cover ): array {
			return array_values(
				array_filter(
					$photos,
					static function ( int $id ) use ( $role, $roles, $cover ): bool {
						return $id !== $cover && ( $roles[ $id ] ?? PhotoRole::OTHER ) === $role;
					}
				)
			);
		};
		$worn   = $of( PhotoRole::WORN );
		$sets   = $of( PhotoRole::SET );
		$certs  = $of( PhotoRole::CERT );
		$sides  = array_merge( [ $cover ], $of( PhotoRole::ITEM ), array_slice( $worn, 1 ), $of( PhotoRole::OTHER ) );
		$sides  = 2 === count( $sides ) && $worn ? [ $sides[0], $sides[1], $worn[0] ] : array_slice( $sides, 0, 3 );

		$plan = [
			[ Frames::COVER, Frames::COVER, [ $cover ] ],
			[ PhotoRole::WORN, Frames::VIEW, array_slice( $worn, 0, 1 ) ],
			[ Frames::CLOSE, Frames::CLOSE, array_filter( [ $close ] ) ],
			count( $sides ) > 2 ? [ Frames::ANGLES, Frames::ANGLES, $sides ] : [ Frames::PAIR, Frames::PAIR, count( $sides ) > 1 ? $sides : [] ],
			[ PhotoRole::SET, Frames::VIEW, array_slice( $sets, 0, 1 ) ],
			[ PhotoRole::CERT, Frames::VIEW, array_slice( $certs, 0, 1 ) ],
			[ Frames::SPEC, Frames::SPEC, [ $cover ] ],
			[ Frames::SIZE, Frames::SIZE, [ $cover ] ],
			[ Frames::CHAIN, Frames::CHAIN, [ $cover ] ],
			[ Frames::GIFT, Frames::GIFT, [ $cover ] ], // Tấm này vẽ sẵn, không bày ảnh nào của món hàng.
			[ '', Frames::VIEW, [] ], // Chỗ của các ảnh chưa dùng: sau gói quà, để xếp lại lần nữa vẫn ra đúng thứ tự này.
			[ Frames::CARE, Frames::CARE, [ $cover ] ],
		];
		$out  = [];
		$used = [];
		foreach ( $plan as [ $what, $kind, $sources ] ) {
			if ( $sources && isset( $kinds[ $kind ] ) ) {
				$out[] = [
					'what'    => $what,
					'kind'    => $kind,
					'sources' => array_values( $sources ),
				];
				$used  = array_merge( $used, $sources );
			} elseif ( '' === $what ) {
				$place = count( $out );
			}
		}
		if ( $max && count( $out ) > $max ) {
			$rank = array_flip( self::FIRST );
			$last = array_map(
				static function ( array $step ) use ( $rank ): int {
					return $rank[ $step['what'] ];
				},
				$out
			);
			arsort( $last );
			$out = array_values( array_diff_key( $out, array_slice( $last, 0, count( $out ) - $max, true ) ) );
		}
		$more = isset( $kinds[ Frames::VIEW ] ) ? array_values( array_diff( $photos, $used ) ) : [];
		$more = $max ? array_slice( $more, 0, max( 0, $max - count( $out ) ) ) : $more;
		array_splice(
			$out,
			min( $place ?? 0, count( $out ) ),
			0,
			array_map(
				static function ( int $id ): array {
					return [
						'what'    => '',
						'kind'    => Frames::VIEW,
						'sources' => [ $id ],
					];
				},
				$more
			)
		);
		return array_map(
			static function ( array $step ): array {
				return [
					'kind'    => $step['kind'],
					'sources' => $step['sources'],
				];
			},
			$out
		);
	}

	/**
	 * What the set of a product lacks, and what to do about it.
	 *
	 * @param string[]          $kinds Kinds of the pictures in the set.
	 * @param array<int,string> $roles Photo => role (PhotoRole).
	 * @param string            $name  Name of the product.
	 * @return string[]
	 */
	public static function missing( array $kinds, array $roles, string $name ): array {
		$type = self::type( $name );
		$out  = [];
		if ( ! in_array( PhotoRole::WORN, $roles, true ) ) {
			$out[] = 'Đeo thật: chưa có ảnh nào được nhận là "' . PhotoRole::LABELS[ PhotoRole::WORN ] . '".';
		}
		if ( ! in_array( Frames::CLOSE, $kinds, true ) ) {
			$out[] = 'Cận cảnh: chưa biết viên đá nằm ở đâu, hoặc ảnh không đủ nét để phóng. Chọn ảnh ở mục Cận cảnh bên dưới.';
		}
		if ( ! array_intersect( [ Frames::ANGLES, Frames::PAIR ], $kinds ) ) {
			$out[] = 'Nhiều góc: sản phẩm mới có một góc chụp.';
		}
		if ( ! in_array( Frames::SPEC, $kinds, true ) ) {
			$out[] = 'Thông số: thuộc tính của sản phẩm trên website chưa đủ ' . self::FACTS . ' dòng.';
		}
		if ( self::RING === $type && ! in_array( Frames::SIZE, $kinds, true ) ) {
			$out[] = 'Bảng size: sản phẩm chưa có phân loại size.';
		}
		if ( self::NECKLACE === $type && ! in_array( Frames::CHAIN, $kinds, true ) ) {
			$out[] = 'Độ dài dây: sản phẩm không bán kèm cả dây 42 cm và 45 cm.';
		}
		return $out;
	}

	/** What it is, by its name: one of TYPES, '' = something else. */
	public static function type( string $name ): string {
		$name = mb_strtolower( $name );
		foreach ( self::TYPES as $type => $words ) {
			if ( preg_match( '/' . $words . '/u', $name ) ) {
				return $type;
			}
		}
		return '';
	}

	/**
	 * Words under a photo that is shown alone.
	 *
	 * @param string $name  Name of the product.
	 * @param string $short Short name for pictures.
	 * @return array{t:string,s:string}
	 */
	public static function caption( string $kind, string $role, string $name, string $short ): array {
		if ( Frames::CLOSE === $kind ) {
			$pearl = preg_match( '/ngọc trai/u', mb_strtolower( $name ) );
			return [
				't' => $pearl ? 'Cận cảnh ngọc trai' : ( DecorPlan::has_stone( $name ) ? 'Cận cảnh viên đá' : 'Cận cảnh chi tiết' ),
				's' => $short,
			];
		}
		$title = [
			PhotoRole::WORN => self::WORN[ self::type( $name ) ] ?? 'Đeo thật',
			PhotoRole::SET  => 'Phối cùng bộ',
			PhotoRole::BOX  => 'Trong hộp Opalina',
			PhotoRole::CERT => 'Giấy kiểm định',
		][ $role ] ?? 'Hình thật sản phẩm';
		return [
			't' => $title,
			's' => PhotoRole::SET === $role ? 'Gợi ý phối cùng trang sức Opalina' : $short,
		];
	}

	/**
	 * Rows of the table with the facts, as words for the frame.
	 *
	 * @param array<int,array{name:string,values:string[]}>        $facts WooCatalog::facts().
	 * @param array<int,array{0:string,1:string,2:string}> $line  Promises.
	 * @return array<string,string> n0, v0, n1, v1, …; [] = the product says too little of itself.
	 */
	public static function table( array $facts, array $line ): array {
		$rows = [];
		foreach ( $facts as $fact ) {
			$value = implode( ', ', $fact['values'] );
			$value = 'round cut' === mb_strtolower( $value ) ? 'Tròn (Round Cut)' : $value;
			if ( mb_strlen( $value ) > self::MAX_VALUE ) {
				$value = trim( (string) preg_replace( '/\s*[(\[][^)\]]*[)\]]/u', '', $value ) );
			}
			if ( '' !== $value && mb_strlen( $value ) <= self::MAX_VALUE && mb_strlen( $fact['name'] ) <= self::MAX_NAME && count( $rows ) < self::ROWS ) {
				$rows[ $fact['name'] ] = $value;
			}
		}
		if ( count( $rows ) < self::FACTS ) {
			return [];
		}
		foreach ( $line as [ $icon, $first, $second ] ) {
			if ( 'shield' === $icon ) {
				$rows += [ $first => $second ];
			}
		}
		$rows += [ 'Gói kèm' => 'Hộp, túi, thẻ bảo hành' ];
		$out   = [];
		foreach ( array_slice( $rows, 0, self::ROWS, true ) as $name => $value ) {
			$i               = intdiv( count( $out ), 2 );
			$out[ 'n' . $i ] = (string) $name;
			$out[ 'v' . $i ] = (string) $value;
		}
		return $out;
	}

	/**
	 * Which tables of sizes help here: only for what this product can really be ordered in.
	 *
	 * @param string   $name    Name of the product.
	 * @param string[] $options What a customer can choose.
	 * @return string[] Frames::SIZE, Frames::CHAIN.
	 */
	public static function measures( string $name, array $options ): array {
		$all  = mb_strtolower( implode( ' | ', $options ) );
		$type = self::type( $name );
		$out  = [];
		if ( self::RING === $type && preg_match_all( '/\bsize\s*\d{1,2}\b/u', $all ) >= 3 ) {
			$out[] = Frames::SIZE;
		}
		if ( self::NECKLACE === $type && preg_match( '/\b42\s*cm/u', $all ) && preg_match( '/\b45\s*cm/u', $all ) ) {
			$out[] = Frames::CHAIN;
		}
		return $out;
	}

	/**
	 * The promises with a fourth one.
	 *
	 * @param array<int,array{0:string,1:string,2:string}> $line Promises.
	 * @return array<int,array{0:string,1:string,2:string}>
	 */
	public static function promises( array $line ): array {
		return $line ? array_merge( array_values( $line ), [ in_array( 'shine', array_column( $line, 0 ), true ) ? self::GIFT : self::SHINE ] ) : [];
	}

	/**
	 * How the frame has to look at a photo so that the stone fills a good part of it.
	 *
	 * @param int                               $width  Of the photo, px.
	 * @param int                               $height Of the photo, px.
	 * @param array{0:float,1:float,2:float} $spot   Middle of the stone and its width, 0 to 1 of the photo.
	 * @param array{w:int,h:int}                $slot   Place of the photo in the frame.
	 * @return array{0:float,1:float,2:float}|null DecorPlan::focus(), null = there is not enough to see.
	 */
	public static function zoom( int $width, int $height, array $spot, array $slot ): ?array {
		if ( $width < 1 || $height < 1 || $spot[2] <= 0 ) {
			return null;
		}
		$whole = max( $slot['w'] / $width, $slot['h'] / $height ); // Phóng 1 lần: ảnh vừa phủ kín khung.
		$shown = $slot['w'] / $whole; // Bề ngang nhìn thấy khi phóng 1 lần, px của ảnh.
		$zoom  = min( DecorPlan::MAX_ZOOM, self::STONE * $shown / ( $spot[2] * $width ), $shown / self::LEAST_CROP );
		if ( $zoom < self::LEAST_ZOOM ) {
			return null;
		}
		$at = static function ( float $middle, float $full, float $seen ): float {
			return $full - $seen < 1 ? 50.0 : 100 * max( 0.0, min( 1.0, ( $middle * $full - $seen / 2 ) / ( $full - $seen ) ) );
		};
		return DecorPlan::focus( [ $at( $spot[0], $width, $shown / $zoom ), $at( $spot[1], $height, $slot['h'] / $whole / $zoom ), $zoom ] );
	}
}
