<?php
/**
 * The set with a job for every picture (NineSet) for a listing that sells several products of the website: one customer
 * looks for the white stone, the next one for the green one. The cover stays the product the listing is named after, one
 * picture shows all there is to choose from, and the other products take their turn (pure functions).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class GroupSet {

	/** Một tấm bày chừng này món là vừa, nhiều hơn thì chia hai tấm. */
	const MOST = 6;

	/** Tên chung ngắn hơn chừng này từ thì không nói lên món gì. */
	const LEAST_WORDS = 3;

	/** Bỏ dần từ cuối danh sách này khi shop được ít ảnh hơn. */
	const FIRST = [ Frames::COVER, Frames::MIX, PhotoRole::WORN, Frames::CLOSE, Frames::SPEC, Frames::SIZE, Frames::CHAIN, Frames::GIFT, Frames::CARE ];

	/**
	 * Words of a name; a number and its unit stay together: "Mặt Dây Garnet 4 Li" => Mặt, Dây, Garnet, 4 Li.
	 *
	 * @return string[]
	 */
	private static function words( string $name ): array {
		preg_match_all( '/\d+(?:[.,]\d+)?\s*(?:li|ly|mm|cm)(?!\p{L})|\S+/iu', $name, $found );
		return $found[0];
	}

	/**
	 * The words two lists have in common, in their order.
	 *
	 * @param string[] $a Words.
	 * @param string[] $b Words.
	 * @return string[] As they are written in the first list.
	 */
	private static function common( array $a, array $b ): array {
		$rows = count( $a );
		$cols = count( $b );
		$long = array_fill( 0, $rows + 1, array_fill( 0, $cols + 1, 0 ) );
		$same = static function ( int $i, int $j ) use ( $a, $b ): bool {
			return mb_strtolower( $a[ $i ] ) === mb_strtolower( $b[ $j ] );
		};
		for ( $i = $rows - 1; $i >= 0; $i-- ) {
			for ( $j = $cols - 1; $j >= 0; $j-- ) {
				$long[ $i ][ $j ] = $same( $i, $j ) ? $long[ $i + 1 ][ $j + 1 ] + 1 : max( $long[ $i + 1 ][ $j ], $long[ $i ][ $j + 1 ] );
			}
		}
		$out = [];
		$i   = 0;
		$j   = 0;
		while ( $i < $rows && $j < $cols ) {
			if ( $same( $i, $j ) ) {
				$out[] = $a[ $i ];
				++$i;
				++$j;
			} elseif ( $long[ $i + 1 ][ $j ] >= $long[ $i ][ $j + 1 ] ) {
				++$i;
			} else {
				++$j;
			}
		}
		return $out;
	}

	/**
	 * What the products are called together, and what makes each of them different.
	 *
	 * @param array<int,string> $names Product => short name.
	 * @param string            $other Name for all of them when they have too little in common.
	 * @return array{0:string,1:array<int,string>} "Mặt Dây 4 Cánh Hoa Moissanite 6 Li", and product => "Trắng".
	 */
	public static function names( array $names, string $other ): array {
		$words  = array_map( [ self::class, 'words' ], $names );
		$common = $words ? array_reduce( array_slice( $words, 1 ), [ self::class, 'common' ], reset( $words ) ) : [];
		$labels = [];
		foreach ( $words as $id => $list ) {
			$left = $common;
			$own  = [];
			foreach ( $list as $word ) {
				if ( $left && mb_strtolower( $left[0] ) === mb_strtolower( $word ) ) {
					array_shift( $left );
				} else {
					$own[] = $word;
				}
			}
			$labels[ $id ] = $own ? implode( ' ', $own ) : $names[ $id ];
		}
		$name = implode( ' ', $common );
		return [ count( $common ) >= self::LEAST_WORDS || '' === $other ? $name : $other, $labels ];
	}

	/**
	 * What else to call them when their short names have too little in common: the words all their full names share, such as
	 * the silver. The name of the listing itself speaks to the search on Shopee and is too long for a picture.
	 *
	 * @param string[] $names Full names.
	 * @param string   $other Name for all of them when these have too little in common as well.
	 * @return string "Mặt Dây Bạc S925 Xi Bạch Kim".
	 */
	public static function shared( array $names, string $other ): string {
		$words = [];
		foreach ( $names as $name ) {
			$words[] = self::words( (string) preg_replace( [ '/\s*[(\[][^)\]]*[)\]]/u', '/\s+[–—|-]\s+|[,;]/u' ], [ '', ' ' ], $name ) );
		}
		$common = $words ? array_reduce( array_slice( $words, 1 ), [ self::class, 'common' ], reset( $words ) ) : [];
		return count( $common ) >= self::LEAST_WORDS ? DecorPlan::short_name( implode( ' ', $common ) ) : $other;
	}

	/**
	 * Whose promises stand on the pictures of all of them. Moissanite comes with a GRA card and gems do not, so a listing
	 * with both says which is which.
	 *
	 * @param string[] $lines Line of every product.
	 */
	public static function line( array $lines ): string {
		$lines = array_values( array_unique( $lines ) );
		if ( 1 === count( $lines ) ) {
			return $lines[0];
		}
		if ( ! $lines || in_array( DecorPlan::NO_LINE, $lines, true ) ) {
			return DecorPlan::NO_LINE;
		}
		return in_array( 'moi', $lines, true ) && array_intersect( [ 'da', 'ngoc' ], $lines ) ? DecorConfig::MIXED : 'chung';
	}

	/**
	 * Facts that hold for every product of the listing: the same for all, or few enough to be named together.
	 *
	 * @param array<int,array<int,array{name:string,values:string[]}>> $facts WooCatalog::facts() of every product, the main one first.
	 * @return array<int,array{name:string,values:string[]}>
	 */
	public static function facts( array $facts ): array {
		$out = [];
		foreach ( reset( $facts ) ? reset( $facts ) : [] as $fact ) {
			$values = [];
			foreach ( $facts as $list ) {
				$there = array_column( $list, 'values', 'name' )[ $fact['name'] ] ?? [];
				if ( ! $there ) {
					continue 2; // Có món không nói tới điều này: nói cho cả bài là nói sai.
				}
				$values = array_merge( $values, $there );
			}
			$values = array_values( array_unique( $values ) );
			if ( mb_strlen( implode( ', ', $values ) ) <= NineSet::MAX_VALUE || count( $values ) === count( $fact['values'] ) ) {
				$out[] = [
					'name'   => $fact['name'],
					'values' => $values,
				];
			}
		}
		return $out;
	}

	/**
	 * @param array<int,int[]>    $photos Product => its photos, the one for the cover first; the main product first.
	 * @param array<int,string>   $roles  Photo => role (PhotoRole).
	 * @param array<string,mixed> $kinds  Frames that can be used here, by kind.
	 * @param int[]               $close  Photos with the stone from nearby, the best one first.
	 * @param int[]               $again  Photos nearly the same as another one.
	 * @param bool                $more   Fill the set up with other views.
	 * @param int                 $max    Most pictures, 0 = as many as a whole set has.
	 * @return array<int,array{kind:string,sources:int[]}>
	 */
	public static function arrange( array $photos, array $roles, array $kinds, array $close, array $again, bool $more, int $max ): array {
		$photos = array_filter( $photos );
		if ( ! $photos ) {
			return [];
		}
		$leads = array_map( 'current', array_map( 'array_values', $photos ) );
		$cover = reset( $leads );
		$whole = $max ? min( NineSet::WHOLE, $max ) : NineSet::WHOLE;
		$all   = self::turns( $photos );
		$worn  = array_values(
			array_filter(
				$all,
				static function ( int $id ) use ( $roles, $cover ): bool {
					return $id !== $cover && PhotoRole::WORN === ( $roles[ $id ] ?? '' );
				}
			)
		);
		$plan  = [ [ Frames::COVER, Frames::COVER, [ $cover ] ] ];
		foreach ( count( $leads ) > 1 ? self::pages( array_values( $leads ) ) : [] as $page ) {
			$plan[] = [ Frames::MIX, Frames::MIX, $page ];
		}
		$plan  = array_merge(
			$plan,
			[
				[ PhotoRole::WORN, Frames::VIEW, array_slice( $worn, 0, 1 ) ],
				[ Frames::CLOSE, Frames::CLOSE, array_slice( $close, 0, 1 ) ],
				[ '', Frames::VIEW, [] ], // Chỗ của ảnh các món còn lại.
				[ Frames::SPEC, Frames::SPEC, [ $cover ] ],
				[ Frames::SIZE, Frames::SIZE, [ $cover ] ],
				[ Frames::CHAIN, Frames::CHAIN, [ $cover ] ],
				[ Frames::GIFT, Frames::GIFT, [ $cover ] ],
				[ Frames::CARE, Frames::CARE, [ $cover ] ],
			]
		);
		$out   = [];
		$place = 0;
		foreach ( $plan as [ $what, $kind, $sources ] ) {
			if ( '' === $what ) {
				$place = count( $out );
			} elseif ( $sources && isset( $kinds[ $kind ] ) ) {
				$out[] = [
					'what'    => $what,
					'kind'    => $kind,
					'sources' => $sources,
				];
			}
		}
		$rank = array_flip( self::FIRST );
		for ( $much = count( $out ) - $whole; $much > 0; $much-- ) {
			$last = 0;
			foreach ( $out as $i => $step ) {
				$last = $rank[ $step['what'] ] >= $rank[ $out[ $last ]['what'] ] ? $i : $last;
			}
			$place -= $last < $place ? 1 : 0;
			array_splice( $out, $last, 1 );
		}
		$used  = [ $worn[0] ?? 0, $cover ];
		$views = isset( $kinds[ Frames::VIEW ] ) && $more ? array_values( array_diff( self::turns( self::others( $photos, $worn[0] ?? 0, $roles ) ), $used, $again ) ) : [];
		$extra = array_map(
			static function ( int $id ): array {
				return [
					'kind'    => Frames::VIEW,
					'sources' => [ $id ],
				];
			},
			array_slice( $views, 0, max( 0, $whole - count( $out ) ) )
		);
		array_splice( $out, $place, 0, $extra );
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
	 * The products not worn in the picture before come first, each with the photo that says most: how it is worn, then the
	 * plain product.
	 *
	 * @param array<int,int[]>  $photos Product => photos.
	 * @param int               $worn   Photo that is shown already.
	 * @param array<int,string> $roles  Photo => role.
	 * @return array<int,int[]>
	 */
	private static function others( array $photos, int $worn, array $roles ): array {
		$last = [];
		foreach ( $photos as $id => $list ) {
			usort(
				$list,
				static function ( int $a, int $b ) use ( $list, $roles ): int {
					$rank = static function ( int $photo ) use ( $list, $roles ): array {
						return [ PhotoRole::WORN === ( $roles[ $photo ] ?? '' ) ? 0 : 1, array_search( $photo, $list, true ) ];
					};
					return $rank( $a ) <=> $rank( $b );
				}
			);
			$photos[ $id ] = $list;
			if ( in_array( $worn, $list, true ) ) {
				$last[ $id ] = $list;
			}
		}
		return array_diff_key( $photos, $last ) + $last;
	}

	/**
	 * The first photo of every product, then the second one of each, and so on.
	 *
	 * @param array<int,int[]> $photos Product => photos.
	 * @return int[] Each once.
	 */
	private static function turns( array $photos ): array {
		$out  = [];
		$most = $photos ? max( array_map( 'count', $photos ) ) : 0;
		for ( $i = 0; $i < $most; $i++ ) {
			foreach ( $photos as $list ) {
				$out[] = array_values( $list )[ $i ] ?? 0;
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * @param int[] $leads First photo of every product.
	 * @return array<int,int[]> Those shown together in one picture, never one alone.
	 */
	private static function pages( array $leads ): array {
		return array_chunk( $leads, count( $leads ) > self::MOST ? (int) ceil( count( $leads ) / ceil( count( $leads ) / self::MOST ) ) : self::MOST );
	}
}
