<?php
/**
 * Does every product still show the style the owner chose for Shopee and for the website? Looks after new products, new
 * photos and pictures that would be drawn differently today. It only counts and tells; changing a page that is for sale
 * stays a press of a button.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Support\Logger;

defined( 'ABSPATH' ) || exit;

final class StyleWatch {

	const OPTION = 'opl_shopee_style_watch';

	const SIDES = [
		'shopee' => 'Shopee',
		'woo'    => 'Website',
	];

	const LOOK = 'look';
	const NEW  = 'new';
	const OLD  = 'old';
	const BUSY = 'busy';
	const OK   = 'ok';

	/** Tình trạng của một sản phẩm ở một bên: tên, màu, nghĩa là gì. */
	const STATES = [
		self::OK   => [ 'Đúng mẫu', 'ok', 'Ảnh đang đăng đúng mẫu đã chọn và mới nhất.' ],
		self::NEW  => [ 'Chưa theo mẫu', 'warn', 'Đang dùng ảnh gốc hoặc một mẫu khác.' ],
		self::OLD  => [ 'Cần cập nhật', 'warn', 'Đã theo mẫu, nhưng từ đó tới nay có ảnh mới, lời cam kết đổi, hoặc mẫu được vẽ đẹp hơn.' ],
		self::LOOK => [ 'Phải xem riêng', 'bad', 'Chưa có Bộ 9 Ảnh đã duyệt, hoặc plugin không chắc ảnh nào thuộc bài nào. Lý do ghi ở từng dòng.' ],
		self::BUSY => [ 'Đang đổi', 'info', 'Đang được ghi ở nền.' ],
	];

	/**
	 * @param array<int,array<string,mixed>>    $rows  DecorRows::every().
	 * @param array{shopee:string,woo:string} $goals DecorConfig::goals().
	 * @param int[]                             $busy  Rows that are being changed now.
	 * @return array<int,array<string,array{state:string,why:string}>> Listing or product => side => what about it. A side is
	 *         left out when no style was chosen for it, or when another row stands for it: a listing with several products of
	 *         the website has one row for each of them there, and two listings of one product count it once.
	 */
	public static function board( DecorRows $decor, array $rows, array $goals, array $busy = [] ): array {
		$out = [];
		$web = DecorRows::alone( $rows );
		foreach ( $rows as $id => $row ) {
			$out[ $id ] = [];
			foreach ( array_filter( $goals ) as $side => $style ) {
				if ( 'shopee' === $side ? empty( $row['web'] ) : isset( $web[ $id ] ) ) {
					$out[ $id ][ $side ] = in_array( (int) $id, $busy, true ) ? [
						'state' => self::BUSY,
						'why'   => '',
					] : self::side( $decor, (int) $id, $row, (string) $side, $style );
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row One of DecorRows::every().
	 * @return array{state:string,why:string}
	 */
	private static function side( DecorRows $decor, int $id, array $row, string $side, string $style ): array {
		$follows           = $style === $row['using'][ $side ];
		[ , $want, $kind ] = $decor->outlook(
			$row,
			[
				'style' => $style,
				'to'    => $side,
				'wish'  => $follows ? $decor->chosen( $id, $style ) : $decor->usual( $style ), // Chưa theo mẫu thì giống lựa chọn có sẵn ở trang Đổi ảnh sản phẩm.
			]
		);
		if ( 'done' === $kind || ( $follows && ! $want && $row['photos'] ) ) {
			return [
				'state' => self::OK,
				'why'   => '',
			];
		}
		return [
			'state' => 'skip' === $kind ? self::LOOK : ( $follows ? self::OLD : self::NEW ),
			'why'   => 'skip' === $kind ? DecorRows::why_not( $row, $side, $decor->frames->nine( $style ) ) : '',
		];
	}

	/**
	 * @param array<int,array<string,array{state:string,why:string}>> $board board().
	 * @return array<string,array<string,int>> Side => state => products.
	 */
	public static function counts( array $board ): array {
		$out = [];
		foreach ( array_keys( self::SIDES ) as $side ) {
			$states = array_column( array_column( $board, $side ), 'state' );
			if ( $states ) {
				$out[ $side ] = array_count_values( $states ) + array_fill_keys( array_keys( self::STATES ), 0 );
			}
		}
		return $out;
	}

	/**
	 * Count once more and remember it, so that the menu can tell without looking at every photo.
	 *
	 * @param array<string,array<string,int>> $counts counts().
	 * @param array<string,array<string,int>> $old    Redrawn::counts().
	 */
	public static function note( array $counts, array $old, ?Logger $logger = null ): void {
		$todo  = self::todo( $counts );
		$saved = self::saved();
		$tell  = static function ( array $products ): string {
			$parts = [];
			foreach ( array_filter( $products ) as $side => $count ) {
				$parts[] = $count . ' sản phẩm trên ' . self::SIDES[ $side ];
			}
			return implode( ', ', $parts );
		};
		if ( $logger && array_sum( $todo ) && self::todo( $saved['counts'] ) !== $todo ) {
			$logger->info( 'catalog', 'Theo dõi mẫu: còn ' . $tell( $todo ) . ' chưa theo mẫu đã chọn.' );
		}
		$late = array_map( 'array_sum', $old );
		if ( $logger && array_sum( $late ) && array_map( 'array_sum', $saved['old'] ) !== $late ) {
			$logger->info( 'catalog', 'Cập nhật mẫu: còn ' . $tell( $late ) . ' đăng ảnh theo bản vẽ cũ.' );
		}
		update_option(
			self::OPTION,
			[
				'at'     => time(),
				'counts' => $counts,
				'old'    => $old,
				'drawn'  => Frames::drawn(),
			],
			false
		);
	}

	/** The daily look, and the one after something changed. */
	public static function run( DecorRows $decor, Logger $logger ): void {
		$rows = $decor->every();
		self::note( self::counts( self::board( $decor, $rows, $decor->config->goals( $decor->frames ) ) ), Redrawn::counts( Redrawn::board( $decor, $rows ) ), $logger );
	}

	/** Did this version of the plugin bring other drawings than those of the last look? */
	public static function waits(): bool {
		return Frames::drawn() !== self::saved()['drawn'];
	}

	/** Did the owner choose a style to look after? */
	public static function on(): bool {
		return (bool) array_filter( ( new DecorConfig() )->goals() );
	}

	/**
	 * @return array{at:int,counts:array<string,array<string,int>>,old:array<string,array<string,int>>,drawn:string} What the last look
	 *         found; old = Redrawn::counts(), drawn = Frames::drawn() at that time.
	 */
	public static function saved(): array {
		$saved = get_option( self::OPTION, [] );
		return [
			'at'     => (int) ( $saved['at'] ?? 0 ),
			'counts' => is_array( $saved['counts'] ?? null ) ? $saved['counts'] : [],
			'old'    => is_array( $saved['old'] ?? null ) ? $saved['old'] : [],
			'drawn'  => (string) ( $saved['drawn'] ?? '' ),
		];
	}

	/**
	 * @param array<string,array<string,int>> $counts counts().
	 * @return array<string,int> Side => products one press of the button would change.
	 */
	public static function todo( array $counts ): array {
		return array_map(
			static function ( array $states ): int {
				return ( $states[ self::NEW ] ?? 0 ) + ( $states[ self::OLD ] ?? 0 );
			},
			array_intersect_key( $counts, self::SIDES )
		);
	}

	/**
	 * @return array<string,int> Side => products whose pictures were made with an older drawing.
	 */
	public static function late(): array {
		return array_map( 'array_sum', array_intersect_key( self::saved()['old'], self::SIDES ) );
	}

	/** Products that wait for one of these buttons, for the menu and the tab. Where a style was chosen, those with older drawings are counted there. */
	public static function open(): int {
		$goals = array_filter( ( new DecorConfig() )->goals() );
		return (int) array_sum( array_intersect_key( self::todo( self::saved()['counts'] ), $goals ) ) + (int) array_sum( array_diff_key( self::late(), $goals ) );
	}
}
