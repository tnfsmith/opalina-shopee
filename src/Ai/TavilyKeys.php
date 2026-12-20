<?php
/**
 * Several Tavily keys, used in turn so one plan's credits do not stop the weekly research. The keys themselves stay in
 * AiConfig (encrypted); here they are known only by a short hash, with the credits Tavily last reported for each.
 *
 * Two ways to pick the key for a new research:
 *   - quota: keep one key until its credits left are fewer than a research costs, then take the next key with enough.
 *   - turn:  each research takes the next key, so the credits go down evenly.
 * Either way, a key Tavily refuses (wrong key, too many calls, no credit) gives its place to the next one.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

defined( 'ABSPATH' ) || exit;

final class TavilyKeys {

	const OPTION = 'opl_shopee_tavily_keys';

	/** Nhiều nhất chừng này khóa. */
	const MAX = 10;

	/** Số credit đọc trong chừng này giây thì dùng luôn, không hỏi lại Tavily. */
	const FRESH = 600;

	/** Số credit cũ hơn chừng này thì coi như chưa biết: có thể đã sang tháng mới. */
	const OLD = 86400;

	/** Khóa vừa bị Tavily từ chối thì chừng này giây sau mới thử trước các khóa khác. */
	const REST = 21600;

	/** Cách xoay khóa => tên cho chủ shop. */
	const MODES = [
		'quota' => 'Dùng một khóa tới khi gần hết credit rồi mới đổi (xem credit còn lại trước mỗi lần nghiên cứu)',
		'turn'  => 'Xoay vòng: mỗi lần nghiên cứu dùng khóa kế tiếp',
	];

	const KEY = '/^tvly-[A-Za-z0-9_-]{8,200}$/D';

	/**
	 * @param mixed $value Value.
	 */
	public static function mode( $value ): string {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return isset( self::MODES[ $value ] ) ? $value : 'quota';
	}

	public static function valid( string $key ): bool {
		return 1 === preg_match( self::KEY, $key );
	}

	/** Short name of a key: a hash, not the key. */
	public static function id( string $key ): string {
		return substr( hash( 'sha256', 'opl-tavily|' . $key ), 0, 12 );
	}

	/** The last four characters, to tell keys apart on the page. */
	public static function tail( string $key ): string {
		return '…' . substr( $key, -4 );
	}

	/**
	 * Keys typed in one box: separated by spaces, commas, semicolons or lines.
	 *
	 * @return string[]
	 */
	public static function split( string $typed ): array {
		return array_values( array_unique( array_filter( array_map( 'trim', (array) preg_split( '/[\s,;]+/u', $typed ) ) ) ) );
	}

	/**
	 * Credits left, null when Tavily never said.
	 *
	 * @param array<string,mixed> $usage note().
	 */
	public static function left( array $usage ): ?int {
		return ! empty( $usage['limit'] ) ? max( 0, (int) $usage['limit'] - (int) ( $usage['used'] ?? 0 ) ) : null;
	}

	/**
	 * In which order to try the keys for a new research (pure). Keys with credit enough come first, in the order of the
	 * mode; then keys whose credits are not known; then keys with a little left, the most first; then keys Tavily
	 * refused a short while ago. Keys known to have nothing left are not tried.
	 *
	 * @param string[]            $ids   Ids of the keys, in the order they were added.
	 * @param array<string,mixed> $state state().
	 * @param int                 $need  Credits a research may cost.
	 * @return string[]
	 */
	public static function order( array $ids, string $mode, array $state, int $need, int $now ): array {
		$ids = array_values( $ids );
		if ( count( $ids ) < 2 ) {
			return $ids; // Một khóa thì cứ thử: Tavily sẽ báo nếu hết credit.
		}
		$from    = 'turn' === $mode ? (string) ( $state['last'] ?? '' ) : (string) ( $state['current'] ?? '' );
		$at      = array_search( $from, $ids, true );
		$start   = false === $at ? 0 : ( 'turn' === $mode ? $at + 1 : $at );
		$turned  = array_merge( array_slice( $ids, $start % count( $ids ) ), array_slice( $ids, 0, $start % count( $ids ) ) );
		$enough  = [];
		$unknown = [];
		$little  = [];
		$refused = [];
		foreach ( $turned as $id ) {
			$usage = (array) ( $state['usage'][ $id ] ?? [] );
			$left  = ! empty( $usage['at'] ) && $now - (int) $usage['at'] <= self::OLD ? self::left( $usage ) : null;
			if ( ! empty( $usage['error_at'] ) && $now - (int) $usage['error_at'] < self::REST ) {
				$refused[] = $id;
			} elseif ( null === $left ) {
				$unknown[] = $id;
			} elseif ( $left >= $need ) {
				$enough[] = $id;
			} elseif ( $left > 0 ) {
				$little[ $id ] = $left;
			}
		}
		arsort( $little );
		return array_merge( $enough, $unknown, array_map( 'strval', array_keys( $little ) ), $refused );
	}

	/**
	 * @return array{current?:string,last?:string,usage?:array<string,array<string,mixed>>}
	 */
	public static function state(): array {
		$state = get_option( self::OPTION, [] );
		return is_array( $state ) ? $state : [];
	}

	/**
	 * @param array<string,mixed> $state state().
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Credits of one key, as Tavily reported them.
	 *
	 * @param array{plan:string,used:int,limit:int,research:int} $usage TavilyResearch::usage().
	 */
	public static function note( string $id, array $usage, int $now ): void {
		$state                 = self::state();
		$state['usage'][ $id ] = [ 'at' => $now ] + $usage;
		self::save( $state );
	}

	/**
	 * Why a key did not work this time; kept until it works again.
	 */
	public static function fail( string $id, string $error, int $now ): void {
		$state                 = self::state();
		$usage                 = (array) ( $state['usage'][ $id ] ?? [] );
		$state['usage'][ $id ] = array_merge(
			$usage,
			[
				'error'    => mb_substr( $error, 0, 200 ),
				'error_at' => $now,
			]
		);
		self::save( $state );
	}

	/**
	 * A research started with this key.
	 */
	public static function used( string $id ): void {
		$state            = self::state();
		$state['current'] = $id;
		$state['last']    = $id;
		if ( isset( $state['usage'][ $id ]['error'] ) ) {
			unset( $state['usage'][ $id ]['error'], $state['usage'][ $id ]['error_at'] );
		}
		self::save( $state );
	}

	/**
	 * Forget what is known of keys that are gone.
	 *
	 * @param string[] $ids Ids of the keys that remain.
	 */
	public static function keep( array $ids ): void {
		$state = self::state();
		if ( ! $state ) {
			return;
		}
		$state['usage'] = array_intersect_key( (array) ( $state['usage'] ?? [] ), array_flip( $ids ) );
		foreach ( [ 'current', 'last' ] as $field ) {
			if ( isset( $state[ $field ] ) && ! in_array( $state[ $field ], $ids, true ) ) {
				unset( $state[ $field ] );
			}
		}
		self::save( $state );
	}

	/**
	 * Credits of all keys together, for the page.
	 *
	 * @param string[] $ids Ids of the keys.
	 * @return array{used:int,limit:int,known:int}
	 */
	public static function total( array $ids ): array {
		$usage = (array) ( self::state()['usage'] ?? [] );
		$out   = [
			'used'  => 0,
			'limit' => 0,
			'known' => 0,
		];
		foreach ( $ids as $id ) {
			if ( ! empty( $usage[ $id ]['limit'] ) ) {
				$out['used']  += (int) $usage[ $id ]['used'];
				$out['limit'] += (int) $usage[ $id ]['limit'];
				++$out['known'];
			}
		}
		return $out;
	}
}
