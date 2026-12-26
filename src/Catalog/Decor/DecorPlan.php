<?php
/**
 * Which picture of a product gets which frame, in which order, and what is written on it (pure functions).
 *
 * The first photo gets the frame with the promises, then maybe one picture with three photos, the others a thin frame,
 * and the last one stays as it is: Shopee wants at least one real photo without anything on it.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class DecorPlan {

	/** Không viết cam kết nào. */
	const NO_LINE = 'none';

	/** Dòng hàng có giấy kiểm định, mỗi dòng một loại giấy. */
	const PAPERS = [ 'moi', 'da', 'ngoc' ];

	/** Tên đá thiên nhiên hay gặp, dùng để chọn dòng cam kết. */
	const STONES = 'garnet|amethyst|citrine|peridot|topaz|ruby|sapphire|aquamarine|tourmaline|spinel|zircon|opal|thạch anh|ngọc hồng lựu|ngọc lục bảo|emerald|ngọc bích|cẩm thạch|mã não|mắt hổ|đá quý|đá thiên nhiên';

	/** Các ô lời của ảnh bìa, theo thứ tự cất: hai dòng lớn, dòng nhỏ, dòng ở góc, rồi nhãn của từng món. */
	const BANNER = [ 'h1', 'h2', 'sub', 'goc', 'm1', 'm2', 'm3', 'm4', 'm5', 'm6', 'm7' ];

	const FOCUS = [ 50.0, 50.0, 1.0 ];

	/** Phóng to tối đa, quá mức này thì ảnh vỡ. */
	const MAX_ZOOM = 3.0;

	/**
	 * @param int[]                            $photos Files, the best one first.
	 * @param array<string,mixed>              $kinds  Frames the style has (Frames::COVER, PHOTO, TRIO as keys), [] = no frame at all.
	 * @param array{trio:bool,frames:bool}     $wish   Add the picture with three photos; put the others in a thin frame.
	 * @param int                              $max    Most pictures, 0 = any number.
	 * @return array<int,array{kind:string,sources:int[]}>
	 */
	public static function arrange( array $photos, array $kinds, array $wish, int $max ): array {
		$photos = array_values( $photos );
		$clean  = static function ( int $id ): array {
			return [
				'kind'    => Frames::CLEAN,
				'sources' => [ $id ],
			];
		};
		if ( ! $photos ) {
			return [];
		}
		if ( ! isset( $kinds[ Frames::COVER ] ) && ! isset( $kinds[ Frames::PHOTO ] ) ) {
			return array_map( $clean, $max ? array_slice( $photos, 0, $max ) : $photos );
		}
		$out = [
			[
				'kind'    => isset( $kinds[ Frames::COVER ] ) ? Frames::COVER : Frames::PHOTO,
				'sources' => [ $photos[0] ],
			],
		];
		if ( $wish['trio'] && isset( $kinds[ Frames::TRIO ] ) && count( $photos ) >= 3 && ( ! $max || $max >= 3 ) ) {
			$out[] = [
				'kind'    => Frames::TRIO,
				'sources' => array_slice( $photos, 0, 3 ),
			];
		}
		$rest = count( $photos ) > 1 ? array_slice( $photos, 1 ) : $photos; // Chỉ có một ảnh thì ảnh đó vừa có khung vừa để nguyên.
		$rest = $max ? array_slice( $rest, 0, max( 0, $max - count( $out ) ) ) : $rest;
		$last = count( $rest ) - 1;
		foreach ( $rest as $i => $id ) {
			$out[] = $wish['frames'] && $i < $last && isset( $kinds[ Frames::PHOTO ] ) ? [
				'kind'    => Frames::PHOTO,
				'sources' => [ $id ],
			] : $clean( $id );
		}
		return $out;
	}

	/**
	 * Which promises fit this product: the stone its name mentions first decides.
	 *
	 * @param string $text Everything else that is known of it, plain text.
	 * @return string moi, da, ngoc, chung or NO_LINE. Only what the name or the text says is promised.
	 */
	public static function line( string $name, string $text ): string {
		$name   = mb_strtolower( $name );
		$all    = $name . "\n" . mb_strtolower( $text );
		$silver = (bool) preg_match( '/\bbạc\b|s925|\b925\b/u', $all );
		$first  = '';
		$at     = PHP_INT_MAX;
		foreach ( [
			'moi'  => 'moissanite',
			'ngoc' => 'ngọc trai',
			'da'   => self::STONES,
		] as $line => $words ) {
			if ( preg_match( '/' . $words . '/u', $name, $found, PREG_OFFSET_CAPTURE ) && $found[0][1] < $at ) {
				$at    = $found[0][1];
				$first = $line;
			}
		}
		if ( 'da' === $first && ! preg_match( '/nhân tạo|tổng hợp|mô phỏng/u', $name ) ) {
			return 'da';
		}
		if ( ! $silver ) {
			return self::NO_LINE;
		}
		if ( 'ngoc' === $first ) {
			return preg_match( '/nước mặn|ngọc trai biển|akoya|south sea|tahiti/u', $all ) && ! preg_match( '/nước ngọt/u', $name ) ? 'ngoc' : 'chung';
		}
		return 'moi' === $first ? 'moi' : 'chung';
	}

	/**
	 * Moissanite comes with a GRA card, gems and pearls with a DOJILAB report on request: pictures for the wrong one would
	 * promise something the box does not hold.
	 *
	 * @param string $chosen Line the owner chose, '' = none.
	 * @param string $auto   line().
	 */
	public static function mixed_up( string $chosen, string $auto ): bool {
		return $chosen !== $auto && in_array( $chosen, self::PAPERS, true ) && in_array( $auto, self::PAPERS, true );
	}

	/** Does the name speak of a stone? */
	public static function has_stone( string $name ): bool {
		return 1 === preg_match( '/moissanite|' . self::STONES . '/u', mb_strtolower( $name ) );
	}

	/** "Mặt Dây Garnet 4 Li (Kèm GRA) – Bạc S925 Xi Bạch Kim" → "Mặt Dây Garnet 4 Li". */
	public static function short_name( string $name ): string {
		$name = (string) preg_replace( '/\s*[(\[][^)\]]*[)\]]/u', '', $name );
		$part = (string) ( preg_split( '/\s+[–—|-]\s+/u', $name )[0] ?? '' );
		$part = trim( mb_strlen( trim( $part ) ) >= 6 ? $part : $name );
		return rtrim( mb_substr( $part, 0, 70 ), ' ,;' );
	}

	/**
	 * What is written into the frame, and its icons.
	 *
	 * @param array<string,mixed>                          $frame  Frames::kind().
	 * @param array<int,array{0:string,1:string,2:string}> $line   Icon, first and second part of every promise; [] = none.
	 * @param string[]                                     $banner In the order of BANNER.
	 * @param array<string,string>                         $more   Words only this picture has, by their place in the frame.
	 * @return array{0:array<string,string>,1:string[]} Only what this frame has a place for.
	 */
	public static function words( array $frame, array $line, string $name, array $banner = [], array $more = [] ): array {
		$all = $more + [
			'name' => $name,
		];
		foreach ( self::BANNER as $i => $key ) {
			$all += [ $key => (string) ( $banner[ $i ] ?? '' ) ];
		}
		foreach ( array_values( $line ) as $i => [ , $first, $second ] ) {
			$all[ 'a' . $i ] = $first;
			$all[ 'b' . $i ] = $second;
			$all[ 'l' . $i ] = trim( $first . ' ' . $second );
		}
		$all['all'] = implode( ' · ', array_filter( array_intersect_key( $all, array_flip( [ 'l0', 'l1', 'l2' ] ) ) ) );
		return [
			array_diff( array_intersect_key( $all, array_flip( array_column( $frame['texts'], 'k' ) ) ), [ '' ] ),
			$frame['icons'] ? array_column( $line, 0 ) : [],
		];
	}

	/**
	 * @param mixed $value Raw focus: percent from the left, percent from the top, zoom.
	 * @return array{0:float,1:float,2:float}
	 */
	public static function focus( $value ): array {
		$value  = is_array( $value ) ? array_values( $value ) : [];
		$number = static function ( int $i, float $min, float $max ) use ( $value ): float {
			return is_numeric( $value[ $i ] ?? null ) ? round( max( $min, min( $max, (float) $value[ $i ] ) ), 2 ) : self::FOCUS[ $i ];
		};
		return [ $number( 0, 0, 100 ), $number( 1, 0, 100 ), $number( 2, 1, self::MAX_ZOOM ) ];
	}

	/**
	 * How a photo has to lie in its window when nobody aimed it: in the middle, or moved so that the product is not cut off.
	 *
	 * @param int                                          $width  Of the photo, px.
	 * @param int                                          $height Of the photo, px.
	 * @param array{0:float,1:float,2:float,3:float} $box    Left, top, right and bottom of the product, 0 to 1 of the photo.
	 * @param array{w:float|int,h:float|int}               $slot   The window.
	 * @return array{0:float,1:float,2:float} focus().
	 */
	public static function aim( int $width, int $height, array $box, array $slot ): array {
		$out = self::FOCUS;
		if ( $width < 1 || $height < 1 ) {
			return $out;
		}
		[ $left, $top, $wide, $high ] = Composer::crop( $width, $height, $slot['w'], $slot['h'], $out[0], $out[1], $out[2] );
		foreach ( [ [ $width, $left, $wide, $box[0], $box[2] ], [ $height, $top, $high, $box[1], $box[3] ] ] as $i => [ $full, $from, $part, $begin, $end ] ) {
			$air = NineSet::AIR * ( $end - $begin ) * $full;
			if ( $full - $part >= 1 && ( $begin * $full - $air < $from || $end * $full + $air > $from + $part ) ) {
				$out[ $i ] = 100 * ( ( $begin + $end ) / 2 * $full - $part / 2 ) / ( $full - $part );
			}
		}
		return self::focus( $out );
	}

	/**
	 * Which photo every decorated picture of one side stands for, so that the two sides can be compared. A picture of one
	 * photo stands for it. The others stand for the first of their photos that is not shown alone.
	 *
	 * @param array<int|string,array{kind:string,sources:int[]}> $made Decorated pictures, by the id used in $list.
	 * @param array<int,int|string>                              $list Pictures of one side in order.
	 * @return array<int|string,int> Decorated picture => photo, 0 = none: it is there on top of the photos.
	 */
	public static function stands( array $made, array $list ): array {
		$out  = [];
		$seen = [];
		foreach ( [ true, false ] as $alone ) {
			foreach ( $list as $id ) {
				if ( ! isset( $made[ $id ] ) || in_array( $made[ $id ]['kind'], Frames::ALONE, true ) !== $alone ) {
					continue;
				}
				$out[ $id ] = 0;
				foreach ( Frames::TRIO === $made[ $id ]['kind'] ? [] : $made[ $id ]['sources'] as $photo ) { // Ba ảnh trong ảnh ghép ba góc luôn được bày riêng ở sau.
					if ( $photo && ! isset( $seen[ $photo ] ) ) {
						$out[ $id ]     = (int) $photo;
						$seen[ $photo ] = true;
						break;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Photos shown somewhere in a set with a job for every picture (NineSet): one that is only a part of a picture with
	 * several angles is not missing, and the order of the set is not the one of the website.
	 *
	 * @param array<int|string,array{kind:string,sources:int[]}> $made Decorated pictures of one side.
	 * @return int[] Empty = no such set.
	 */
	public static function inside( array $made ): array {
		$nine = array_diff( array_column( $made, 'kind' ), [ Frames::COVER, Frames::PHOTO, Frames::TRIO ] );
		return $nine ? array_values( array_unique( array_merge( [], ...array_column( $made, 'sources' ) ) ) ) : [];
	}

	/**
	 * The pictures of the listing that are only there once more, or show several photos: they have no partner of their own
	 * on the other side.
	 *
	 * @param array<int|string,array{kind:string,sources:int[]}> $made  Decorated pictures, by the id used in $list.
	 * @param array<int,int|string>                              $list  Pictures of one side in order.
	 * @param array<int|string,int[]>                            $files Files known to be a picture; on the website a file is itself.
	 * @return array<int,int|string>
	 */
	public static function extras( array $made, array $list, array $files ): array {
		$out    = [];
		$stands = self::stands( $made, $list );
		$seen   = array_fill_keys( $stands, true );
		foreach ( $stands ? $list : [] as $id ) {
			$source = (int) ( $files[ $id ][0] ?? 0 );
			if ( isset( $made[ $id ] ) ? ! $stands[ $id ] : ( $source && isset( $seen[ $source ] ) ) ) {
				$out[] = $id;
			}
			$seen += isset( $made[ $id ] ) ? [] : [ $source => true ];
		}
		return $out;
	}
}
