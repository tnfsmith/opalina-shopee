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

	/** Chừa quanh món hàng mỗi bên chừng này phần bề ngang của nó. Sát mép ảnh thì chịu mức nhỏ hơn. */
	const AIR       = 0.14;
	const LEAST_AIR = 0.05;

	/** Tâm món hàng được lệch khỏi tâm ảnh cận cảnh tối đa chừng này phần của khung. */
	const OFF = 0.06;

	/** Chỉ biết chỗ viên đá mà nó chiếm ít hơn chừng này của ảnh cận cảnh thì ảnh chủ yếu là nền. */
	const LEAST_STONE = 0.17;

	/** Khung ôm cả hai chiếc bông tai phải rộng hơn viên đá chừng này lần. */
	const PAIR = 1.7;

	/** Cắt nhỏ hơn mức này (px của ảnh gốc) thì ảnh cận cảnh bị vỡ. */
	const LEAST_CROP = 800;

	/** Phóng ít hơn mức này thì không còn là cận cảnh. */
	const LEAST_ZOOM = 1.25;

	/** Một bộ đủ có chừng này ảnh. */
	const WHOLE = 9;

	/** Thêm nhiều ảnh cận cảnh hơn mức này thì bộ ảnh lặp lại. */
	const MORE_CLOSE = 2;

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
	 * More pictures from the photos of the product until the set is whole, instead of old pictures in other frames. Each
	 * one shows the customer something the set does not show yet: a side that was only a small part of another picture, a
	 * second look from nearby, the scene behind a cut-out, and last the product next to how it is worn.
	 *
	 * @param array<int,array{kind:string,sources:int[]}>   $set    arrange().
	 * @param int[]                                         $photos Photos, the one for the cover first.
	 * @param array<int,string>                             $roles  Photo => role (PhotoRole).
	 * @param array<string,mixed>                           $kinds  Frames that can be used for this product, by kind.
	 * @param array{scene:bool,close:int[],again:int[]} $more   scene = the cover shows a cut-out, so its photo is something new;
	 *                                                              close = photos with enough to see from nearby; again =
	 *                                                              photos nearly the same as another one.
	 * @param int                                           $max    Most pictures, 0 = any number.
	 * @return array<int,array{kind:string,sources:int[]}>
	 */
	public static function fill( array $set, array $photos, array $roles, array $kinds, array $more, int $max ): array {
		$room = ( $max ? min( self::WHOLE, $max ) : self::WHOLE ) - count( $set );
		if ( ! $set || $room < 1 ) {
			return $set;
		}
		$cover = $set[0]['sources'][0];
		$alone = [
			Frames::VIEW  => [],
			Frames::CLOSE => [],
		];
		$first = 0; // Hết các tấm mở đầu: ảnh bìa, đeo thật, cận cảnh. Tấm hai góc đứng ngay sau đó như thường lệ.
		foreach ( $set as $i => $step ) {
			if ( isset( $alone[ $step['kind'] ] ) ) {
				$alone[ $step['kind'] ][] = $step['sources'][0];
			}
			$opens = Frames::COVER === $step['kind'] || Frames::CLOSE === $step['kind'] || ( Frames::VIEW === $step['kind'] && PhotoRole::WORN === ( $roles[ $step['sources'][0] ] ?? '' ) );
			$first = $opens && $i === $first ? $i + 1 : $first;
		}
		$steps = static function ( string $kind, array $ids ) use ( $kinds ): array {
			return isset( $kinds[ $kind ] ) ? array_map(
				static function ( int $id ) use ( $kind ): array {
					return [
						'kind'    => $kind,
						'sources' => [ $id ],
					];
				},
				array_values( $ids )
			) : [];
		};
		$extra = array_slice(
			array_merge(
				$steps( Frames::VIEW, array_diff( $photos, $alone[ Frames::VIEW ], $more['again'], [ $cover ] ) ),
				$steps( Frames::CLOSE, array_slice( array_diff( $more['close'], $alone[ Frames::CLOSE ], $more['again'] ), 0, self::MORE_CLOSE ) ),
				$steps( Frames::VIEW, $more['scene'] ? array_diff( [ $cover ], $alone[ Frames::VIEW ] ) : [] )
			),
			0,
			$room
		);
		$worn  = array_search( PhotoRole::WORN, array_diff_key( $roles, [ $cover => 1 ] ), true );
		$last  = end( $set );
		array_splice( $set, Frames::CARE === $last['kind'] ? count( $set ) - 1 : count( $set ), 0, $extra );
		if ( count( $extra ) < $room && $worn && isset( $kinds[ Frames::PAIR ] ) && ! array_intersect( [ Frames::ANGLES, Frames::PAIR ], array_column( $set, 'kind' ) ) ) {
			array_splice(
				$set,
				$first,
				0,
				[
					[
						'kind'    => Frames::PAIR,
						'sources' => [ $cover, $worn ],
					],
				]
			);
		}
		return $set;
	}

	/**
	 * What the set of a product lacks, and what to do about it.
	 *
	 * @param string[]          $kinds Kinds of the pictures in the set.
	 * @param array<int,string> $roles Photo => role (PhotoRole).
	 * @param string            $name  Name of the product.
	 * @return array<string,string> PhotoRole::WORN or one of Frames::KINDS => what to do.
	 */
	public static function missing( array $kinds, array $roles, string $name ): array {
		$type = self::type( $name );
		$out  = [];
		if ( ! in_array( PhotoRole::WORN, $roles, true ) ) {
			$out[ PhotoRole::WORN ] = 'Đeo thật: chưa có ảnh nào được nhận là "' . PhotoRole::LABELS[ PhotoRole::WORN ] . '".';
		}
		if ( ! in_array( Frames::CLOSE, $kinds, true ) ) {
			$out[ Frames::CLOSE ] = 'Cận cảnh: chưa biết viên đá nằm ở đâu, hoặc ảnh không đủ nét để phóng. Chọn ảnh ở mục Cận cảnh bên dưới.';
		}
		if ( ! array_intersect( [ Frames::ANGLES, Frames::PAIR ], $kinds ) ) {
			$out[ Frames::ANGLES ] = 'Nhiều góc: sản phẩm mới có một góc chụp.';
		}
		if ( ! in_array( Frames::SPEC, $kinds, true ) ) {
			$out[ Frames::SPEC ] = 'Thông số: thuộc tính của sản phẩm trên website chưa đủ ' . self::FACTS . ' dòng.';
		}
		if ( self::RING === $type && ! in_array( Frames::SIZE, $kinds, true ) ) {
			$out[ Frames::SIZE ] = 'Bảng size: sản phẩm chưa có phân loại size.';
		}
		if ( self::NECKLACE === $type && ! in_array( Frames::CHAIN, $kinds, true ) ) {
			$out[ Frames::CHAIN ] = 'Độ dài dây: sản phẩm không bán kèm cả dây 42 cm và 45 cm.';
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
	 * @param bool   $again Not the first look from nearby.
	 * @return array{t:string,s:string}
	 */
	public static function caption( string $kind, string $role, string $name, string $short, bool $again = false ): array {
		if ( Frames::CLOSE === $kind ) {
			$pearl = preg_match( '/ngọc trai/u', mb_strtolower( $name ) );
			return [
				't' => $again && PhotoRole::WORN === $role ? 'Cận cảnh khi đeo' : ( $pearl ? 'Cận cảnh ngọc trai' : ( DecorPlan::has_stone( $name ) ? 'Cận cảnh viên đá' : 'Cận cảnh chi tiết' ) ),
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
	 * @param string[] $options What a customer can choose on the website.
	 * @param string[]|null $sold What the listing on Shopee sells, null = the picture is for the website. A listing of the
	 *                            pendant alone must not talk about chains: a customer would expect one in the box.
	 * @return string[] Frames::SIZE, Frames::CHAIN.
	 */
	public static function measures( string $name, array $options, ?array $sold = null ): array {
		$all  = mb_strtolower( implode( ' | ', $options ) );
		$both = static function ( string $words ): bool {
			return preg_match( '/\b42\s*cm/u', $words ) && preg_match( '/\b45\s*cm/u', $words );
		};
		$type = self::type( $name );
		$out  = [];
		if ( self::RING === $type && preg_match_all( '/\bsize\s*\d{1,2}\b/u', $all ) >= 3 ) {
			$out[] = Frames::SIZE;
		}
		if ( self::NECKLACE === $type && $both( $all ) && ( null === $sold || $both( mb_strtolower( implode( ' | ', $sold ) ) ) ) ) {
			$out[] = Frames::CHAIN;
		}
		return $out;
	}

	/**
	 * Which drawing of Frames::CHAIN tells the truth: a chain that can be ordered has to be in it.
	 *
	 * @param string[]      $options What a customer can choose on the website.
	 * @param string[]|null $sold    What the listing on Shopee sells, null = the picture is for the website.
	 * @return string One of the drawings of its own, '' = the usual one with 42 and 45 cm.
	 */
	public static function lengths( array $options, ?array $sold = null ): string {
		return preg_match( '/\b50\s*cm/ui', implode( ' | ', $sold ?? $options ) ) ? '50' : '';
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
	 * How the frame has to look at a photo from nearby: all of what has to be seen, in the middle, with some air around it.
	 *
	 * @param int                                              $width  Of the photo, px.
	 * @param int                                              $height Of the photo, px.
	 * @param array{0:float,1:float,2:float}|null           $spot   Middle of the stone and its width, 0 to 1 of the photo.
	 * @param array{0:float,1:float,2:float,3:float}|null $box    Left, top, right and bottom of what has to stay in sight, null = the stone only.
	 * @param array{w:int,h:int}                               $slot   Place of the photo in the frame.
	 * @return array{0:float,1:float,2:float}|null DecorPlan::focus(), null = there is not enough to see.
	 */
	public static function zoom( int $width, int $height, ?array $spot, ?array $box, array $slot ): ?array {
		if ( $width < 1 || $height < 1 || ( ! $spot && ! $box ) ) {
			return null;
		}
		$shape = $slot['h'] / $slot['w'];
		$shown = min( $width, $height / $shape ); // Bề ngang nhìn thấy khi phóng 1 lần (ảnh vừa phủ kín khung), px của ảnh.
		$mid   = $box ? [ ( $box[0] + $box[2] ) / 2 * $width, ( $box[1] + $box[3] ) / 2 * $height ] : [ $spot[0] * $width, $spot[1] * $height ];
		$whole = $box ? max( ( $box[2] - $box[0] ) * $width, ( $box[3] - $box[1] ) * $height / $shape ) : $spot[2] * $width;
		$least = max( self::LEAST_CROP, $shown / DecorPlan::MAX_ZOOM, $whole * ( 1 + 2 * self::LEAST_AIR ) );
		$seen  = max( $least, $whole * ( 1 + 2 * self::AIR ), $spot ? $spot[2] * $width / self::STONE : 0 );
		$level = 2 * min( $mid[0], $width - $mid[0], $mid[1] / $shape, ( $height - $mid[1] ) / $shape ); // Rộng hơn mức này thì chạm mép ảnh, món hàng bị lệch.
		$seen  = min( $seen, max( $least, min( $level, $shown / self::LEAST_ZOOM ) ) );
		if ( $seen > $shown / self::LEAST_ZOOM || ( ! $box && $whole < self::LEAST_STONE * $seen ) ) {
			return null;
		}
		$at    = [];
		$sizes = [ [ $width, $seen ], [ $height, $seen * $shape ] ];
		foreach ( $sizes as $i => [ $full, $part ] ) {
			$from = max( 0.0, min( $full - $part, $mid[ $i ] - $part / 2 ) );
			if ( abs( $from + $part / 2 - $mid[ $i ] ) > self::OFF * $part ) {
				return null;
			}
			$at[] = $full - $part < 1 ? 50.0 : 100 * $from / ( $full - $part );
		}
		return DecorPlan::focus( [ $at[0], $at[1], $shown / $seen ] );
	}

	/**
	 * Does this photo show both of a pair? One of them alone, or cut in half, is not what the customer gets.
	 *
	 * @param array{0:float,1:float,2:float}|null           $spot Middle of the stone and its width, 0 to 1 of the photo.
	 * @param array{0:float,1:float,2:float,3:float}|null $box  What has to stay in sight.
	 */
	public static function both( ?array $spot, ?array $box ): bool {
		return $box && ( ! $spot || max( $box[2] - $box[0], $box[3] - $box[1] ) > self::PAIR * $spot[2] );
	}
}
