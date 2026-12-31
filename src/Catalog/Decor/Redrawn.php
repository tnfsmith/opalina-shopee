<?php
/**
 * Pictures that are for sale and that would look different today: the style they wear was drawn again since, or its words
 * or photos changed. Works for whatever style a product wears, whether or not the owner chose one to look after
 * (StyleWatch). It only finds them; changing them stays a press of a button.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class Redrawn {

	const DESIGN  = 'design';
	const CONTENT = 'content';
	const ADDED   = 'added';
	const DROPPED = 'dropped';
	const READY   = 'ready';

	/** Vì sao một tấm phải thay. */
	const WHY = [
		self::DESIGN  => 'Mẫu được vẽ lại',
		self::CONTENT => 'Ảnh gốc, tên hoặc lời cam kết đã đổi',
		self::ADDED   => 'Tấm mới của mẫu, bài chưa có',
		self::READY   => 'Ảnh đã duyệt thay ảnh plugin ghép',
		self::DROPPED => 'Mẫu không còn dùng tấm này cho bài này',
	];

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @param int[]                          $busy Rows that are being changed now.
	 * @return array<int,array<string,array{style:string,choice:array<string,mixed>,want:array<string,mixed>,look:string,pictures:array<int,array{kind:string,before:int|string,after:array<string,mixed>,why:string,note:string}>}>>
	 *         Listing or product => side => what it wears and what would be new. look = why it cannot be changed together with
	 *         the others, '' = it can. Every product of the website counts once, as in StyleWatch::board().
	 */
	public static function board( DecorRows $decor, array $rows, array $busy = [] ): array {
		$out = [];
		$web = DecorRows::alone( $rows );
		foreach ( array_diff_key( $rows, array_flip( $busy ) ) as $id => $row ) {
			foreach ( array_keys( StyleWatch::SIDES ) as $side ) {
				$here = 'shopee' === $side ? empty( $row['web'] ) : isset( $web[ $id ] );
				$one  = $here && isset( $decor->frames->styles()[ $row['using'][ $side ] ] ) ? self::side( $decor, (int) $id, $row, (string) $side ) : null;
				if ( $one ) {
					$out[ $id ][ $side ] = $one;
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row One of DecorRows::every().
	 * @return array{style:string,choice:array<string,mixed>,want:array<string,mixed>,look:string,pictures:array<int,array{kind:string,before:int|string,after:array<string,mixed>,why:string,note:string}>}|null
	 *         null = everything there is as it would be drawn today.
	 */
	private static function side( DecorRows $decor, int $id, array $row, string $side ): ?array {
		$style             = $row['using'][ $side ];
		$choice            = [
			'style' => $style,
			'to'    => $side,
			'wish'  => $decor->chosen( $id, $style ),
		];
		[ , $want, $kind ] = $decor->outlook( $row, $choice );
		$pictures          = self::pictures( $decor->frames, $want[ $side . '_images' ] ?? [], 'shopee' === $side ? $row['shopee']['decor'] : $row['products'][0]['decor'], $row['line'] );
		return $pictures ? [
			'style'    => $style,
			'choice'   => $choice,
			'want'     => $want,
			'look'     => 'skip' === $kind ? DecorRows::why_not( $row, $side, $decor->frames->nine( $style ) ) : '',
			'pictures' => $pictures,
		] : null;
	}

	/**
	 * Which picture takes the place of which: the one with the same job made from the same photos, or else with the same job.
	 * Pictures that nothing takes the place of come last.
	 *
	 * @param array<int,array<string,mixed>>                                                                          $list List of DecorRows::want().
	 * @param array<int|string,array{key:string,style:string,kind:string,sources:int[],at?:int}> $live What is there now, DecorStore::made().
	 * @return array<int,array{kind:string,before:int|string,after:array<string,mixed>,why:string,note:string}> before = picture there, '' = none; after = [] when it goes and nothing takes its place.
	 */
	public static function pictures( Frames $frames, array $list, array $live, string $line ): array {
		$left = array_diff_key( $live, array_flip( array_merge( array_column( $list, 'image' ), array_column( $list, 'id' ) ) ) );
		$news = array_values( array_filter( array_column( $list, 'deco' ) ) );
		$out  = [];
		foreach ( [ true, false ] as $exact ) {
			foreach ( $news as $i => $spec ) {
				foreach ( isset( $out[ $i ] ) ? [] : $left as $id => $made ) {
					if ( $made['kind'] === $spec['kind'] && $made['style'] === $spec['style'] && ( ! $exact || $made['sources'] === $spec['sources'] ) ) {
						$frame     = (array) $frames->kind( $spec['style'], $spec['kind'], $spec['for'] ?? $line );
						$drawn     = (int) ( $frame['at'] ?? 0 ) > (int) ( $made['at'] ?? 0 );
						$out[ $i ] = [
							'kind'   => $spec['kind'],
							'before' => $id,
							'after'  => $spec,
							'why'    => isset( $spec['ready'] ) ? self::READY : ( $drawn ? self::DESIGN : self::CONTENT ),
							'note'   => $drawn && ! isset( $spec['ready'] ) ? (string) ( $frame['note'] ?? '' ) : '',
						];
						unset( $left[ $id ] );
						break;
					}
				}
			}
		}
		foreach ( array_diff_key( $news, $out ) as $i => $spec ) {
			$out[ $i ] = [
				'kind'   => $spec['kind'],
				'before' => '',
				'after'  => $spec,
				'why'    => isset( $spec['ready'] ) ? self::READY : self::ADDED,
				'note'   => '',
			];
		}
		ksort( $out );
		foreach ( $list ? $left : [] as $id => $made ) { // Không có danh sách mới thì không tấm nào bị bỏ.
			$out[] = [
				'kind'   => $made['kind'],
				'before' => $id,
				'after'  => [],
				'why'    => self::DROPPED,
				'note'   => '',
			];
		}
		return array_values( $out );
	}

	/**
	 * @param array<int,array<string,array<string,mixed>>> $board board().
	 * @return array<string,array<string,int>> Side => style => products one press of the button would change.
	 */
	public static function counts( array $board ): array {
		$out = [];
		foreach ( array_keys( StyleWatch::SIDES ) as $side ) {
			$ready        = array_filter(
				array_column( $board, $side ),
				static function ( array $one ): bool {
					return '' === $one['look'];
				}
			);
			$out[ $side ] = array_count_values( array_column( $ready, 'style' ) );
		}
		return $out;
	}

	/**
	 * What was drawn again in the styles, the newest first.
	 *
	 * @return array<int,array{style:string,kind:string,at:int,note:string}>
	 */
	public static function news( Frames $frames ): array {
		$out = [];
		foreach ( $frames->styles() as $style => $about ) {
			foreach ( isset( $about['like'] ) ? [] : $about['kinds'] as $kind => $frame ) {
				if ( isset( $frame['note'] ) ) {
					$out[] = [
						'style' => (string) $style,
						'kind'  => (string) $kind,
						'at'    => max( array_merge( [ (int) ( $frame['at'] ?? 0 ) ], array_column( $frame['for'] ?? [], 'at' ) ) ),
						'note'  => $frame['note'],
					];
				}
			}
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return [ $b['at'], $a['kind'] ] <=> [ $a['at'], $b['kind'] ];
			}
		);
		return $out;
	}
}
