<?php
/**
 * The private buckets of Cloudflare R2 this website keeps pictures and videos in, the keys to them, and the rule that
 * says where a new file goes. A file is remembered together with its bucket, so what is in one bucket stays readable
 * when newer files go to another. The keys are encrypted in the database, never shown again and only go to Cloudflare as
 * a signature.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Storage;

use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class R2Stores {

	const OPTION = 'opl_shopee_r2';

	const ONE  = 'one';
	const TURN = 'turn';
	const TIME = 'time';

	const MODES = [
		self::ONE  => [ 'Dùng kho chính', 'Ảnh mới vào kho đứng đầu danh sách. Kho đó đầy thì tự sang kho kế tiếp.' ],
		self::TURN => [ 'Xoay vòng, chia đều', 'Sản phẩm mới vào kho đang chứa ít nhất. Ảnh ghép của một sản phẩm luôn nằm chung một kho, dễ tìm.' ],
		self::TIME => [ 'Theo từng đợt', 'Mỗi kho nhận ảnh từ ngày đã hẹn, ví dụ mỗi quý hoặc mỗi năm một kho. Tới ngày thì tự chuyển.' ],
	];

	const GB = 1073741824;

	/** Cloudflare cho 10 GB miễn phí: chừa một phần cho việc khác của tài khoản. */
	const FULL = 9;

	const MOST = 20;

	/** @var string */
	private $mode;

	/** @var bool Keep the originals too. */
	private $originals;

	/**
	 * @var array<string,array<string,mixed>> id() => name, url, keys (sealed), ok (the last check went well), at (time of
	 *      that check), since (first good check, 0 = never), from (day it takes over, '' = none), full (GB), off (takes
	 *      nothing new), audit (StoreFiles::check()).
	 */
	private $stores = [];

	/** @var Vault */
	private $vault;

	public function __construct() {
		$saved       = get_option( self::OPTION, [] );
		$saved       = is_array( $saved ) ? $saved : [];
		$this->vault = new Vault( 'opalina-shopee-r2-v1', 'opl-r2-v1' );
		if ( isset( $saved['url'] ) ) { // Trước 0.40.0 chỉ có một kho.
			$saved = [ 'stores' => [ self::id( (string) $saved['url'] ) => [ 'since' => empty( $saved['ok'] ) ? 0 : (int) ( $saved['at'] ?? 0 ) ] + $saved ] ];
		}
		$this->mode      = isset( self::MODES[ $saved['mode'] ?? '' ] ) ? (string) $saved['mode'] : self::ONE;
		$this->originals = ! empty( $saved['originals'] );
		foreach ( (array) ( $saved['stores'] ?? [] ) as $id => $store ) {
			$this->stores[ (string) $id ] = (array) $store + [
				'name'  => '',
				'url'   => '',
				'keys'  => '',
				'ok'    => false,
				'at'    => 0,
				'since' => 0,
				'from'  => '',
				'full'  => self::FULL,
				'off'   => false,
				'audit' => [],
			];
		}
	}

	/**
	 * The "S3 API" address on the page of a bucket, account and bucket in one.
	 *
	 * @param string $typed What was pasted.
	 * @return string '' when it is not the address of a bucket at Cloudflare.
	 */
	public static function address( string $typed ): string {
		$typed = rtrim( trim( $typed ), '/' );
		return preg_match( '~^(?:https://)?([a-f0-9]{32}(?:\.[a-z]{2,10})?\.r2\.cloudflarestorage\.com/[a-z0-9][a-z0-9-]{1,61}[a-z0-9])$~', $typed, $found ) ? 'https://' . $found[1] : '';
	}

	/** How a bucket is known: the same one gets the same name when it is added again, so its files are found again. */
	public static function id( string $url ): string {
		return md5( $url );
	}

	/**
	 * @return array<string,array<string,mixed>> Every bucket without its keys: name, bucket, tail (last characters of the key id), ok, at, since, from, full, off, audit.
	 */
	public function all(): array {
		$out = [];
		foreach ( $this->stores as $id => $store ) {
			$bucket     = basename( $store['url'] );
			$out[ $id ] = [
				'name'   => '' !== $store['name'] ? $store['name'] : $bucket,
				'bucket' => $bucket,
				'tail'   => substr( $this->keys( $id )[0] ?? '', -4 ),
			] + array_diff_key( $store, array_flip( [ 'keys' ] ) );
		}
		return $out;
	}

	public function mode(): string {
		return $this->mode;
	}

	public function originals(): bool {
		return $this->originals;
	}

	/** Can pictures be read from, and written to, at least one bucket? */
	public function ready(): bool {
		return (bool) array_filter( array_column( $this->stores, 'since' ) );
	}

	/** Name to show for a bucket that a file remembers. */
	public function name( string $id ): string {
		return $this->all()[ $id ]['name'] ?? 'kho đã bỏ';
	}

	/** A bucket that has worked before, null = unknown or never reached. A check that failed once does not make its files unknown. */
	public function client( string $id ): ?R2 {
		return empty( $this->stores[ $id ]['since'] ) ? null : $this->open( $id );
	}

	private function open( string $id ): ?R2 {
		$keys = $this->keys( $id );
		return $keys ? new R2( $this->stores[ $id ]['url'], $keys[0], $keys[1] ) : null;
	}

	/**
	 * @return string[] Access key id and secret, [] = none, or they can no longer be decrypted.
	 */
	private function keys( string $id ): array {
		if ( empty( $this->stores[ $id ]['keys'] ) ) {
			return [];
		}
		try {
			$open = $this->vault->unseal( (string) $this->stores[ $id ]['keys'] );
		} catch ( SyncException $e ) {
			return [];
		}
		return [ (string) ( $open['id'] ?? '' ), (string) ( $open['secret'] ?? '' ) ];
	}

	/**
	 * Where a new file goes.
	 *
	 * @param array<string,int> $bytes What is in each bucket already.
	 * @param string            $home  Bucket that has other files of the same product.
	 * @param string            $today Y-m-d, '' = today.
	 * @throws SyncException When no bucket can take it.
	 */
	public function pick( array $bytes, string $home = '', string $today = '' ): string {
		$today = '' !== $today ? $today : wp_date( 'Y-m-d' );
		$open  = array_filter(
			$this->stores,
			static function ( array $store, string $id ) use ( $bytes ): bool {
				return $store['ok'] && ! $store['off'] && ( $bytes[ $id ] ?? 0 ) < $store['full'] * self::GB;
			},
			ARRAY_FILTER_USE_BOTH
		);
		if ( ! $open ) {
			throw new SyncException( $this->ready() ? 'Kho R2 nào cũng đầy, đang tạm dừng hoặc không nối được. Xem ở Shopee Sync → Cài đặt → tab Kho ảnh R2.' : 'Chưa nối với Cloudflare R2.' );
		}
		$ids = array_keys( $open );
		if ( self::TURN === $this->mode ) {
			if ( isset( $open[ $home ] ) ) {
				return $home;
			}
			usort(
				$ids,
				static function ( string $a, string $b ) use ( $bytes, $ids ): int {
					return [ $bytes[ $a ] ?? 0, array_search( $a, $ids, true ) ] <=> [ $bytes[ $b ] ?? 0, array_search( $b, $ids, true ) ];
				}
			);
		} elseif ( self::TIME === $this->mode ) {
			$turn = static function ( string $id ) use ( $open, $today ): string {
				$from = $open[ $id ]['from'];
				return '' === $from ? '1' : ( $from <= $today ? '2' . $from : '0' ); // Đợt mới nhất đã tới ngày, rồi kho không hẹn ngày, sau cùng mới tới kho chưa đến ngày.
			};
			usort(
				$ids,
				static function ( string $a, string $b ) use ( $turn, $ids ): int {
					return [ $turn( $b ), array_search( $a, $ids, true ) ] <=> [ $turn( $a ), array_search( $b, $ids, true ) ];
				}
			);
		}
		return $ids[0];
	}

	/**
	 * Add a bucket, or give one other keys or another name.
	 *
	 * @param string $was    Bucket that is changed, '' = a new one. Its address only counts when it never worked: another bucket is another entry.
	 * @param string $key_id Access Key ID, '' = keep both keys.
	 * @param string $secret Secret Access Key.
	 * @return string id().
	 * @throws SyncException When something is not usable.
	 */
	public function save( string $was, string $url, string $key_id, string $secret, string $name = '' ): string {
		$old    = $this->stores[ $was ] ?? null;
		$url    = $old && $old['since'] ? $old['url'] : self::address( $url );
		$key_id = trim( $key_id );
		$secret = trim( $secret );
		if ( '' === $url ) {
			throw new SyncException( 'Chưa lưu: địa chỉ kho không đúng. Chép dòng S3 API ở trang Settings của kho, có dạng https://….r2.cloudflarestorage.com/ten-kho.' );
		}
		$id = self::id( $url );
		if ( $id !== $was && isset( $this->stores[ $id ] ) ) {
			throw new SyncException( 'Chưa lưu: kho ' . basename( $url ) . ' đã có trong danh sách.' );
		}
		if ( ! $old && count( $this->stores ) >= self::MOST ) {
			throw new SyncException( 'Chưa lưu: tối đa ' . self::MOST . ' kho.' );
		}
		$keys = (string) ( $old['keys'] ?? '' );
		if ( '' !== $key_id || '' !== $secret || ! $old || ! $this->keys( $was ) ) {
			if ( ! preg_match( '/^[A-Za-z0-9]{16,128}$/', $key_id ) || ! preg_match( '~^[A-Za-z0-9/+=]{32,128}$~', $secret ) ) {
				throw new SyncException( 'Chưa lưu: cần cả Access Key ID và Secret Access Key, chép ở mục dành cho S3 khi vừa tạo token.' );
			}
			$keys = $this->vault->seal(
				[
					'id'     => $key_id,
					'secret' => $secret,
				]
			);
		}
		$store  = [
			'name' => mb_substr( trim( sanitize_text_field( $name ) ), 0, 60 ),
			'url'  => $url,
			'keys' => $keys,
			'ok'   => false,
		] + (array) $old + [
			'at'    => 0,
			'since' => 0,
			'from'  => '',
			'full'  => self::FULL,
			'off'   => false,
			'audit' => [],
		];
		$stores = [];
		foreach ( $this->stores as $at => $one ) { // Giữ đúng chỗ trong danh sách: chỗ đứng là thứ tự dùng.
			$stores[ $at === $was ? $id : $at ] = $at === $was ? $store : $one;
		}
		$stores[ $id ] = $store;
		$this->stores  = $stores;
		$this->put();
		return $id;
	}

	/**
	 * How new files are spread.
	 *
	 * @param array<string,array{from:string,full:int,off:bool}> $rules Bucket => its part.
	 * @throws SyncException When it cannot work like this.
	 */
	public function rule( string $mode, array $rules, bool $originals ): void {
		$this->mode      = isset( self::MODES[ $mode ] ) ? $mode : self::ONE;
		$this->originals = $originals;
		foreach ( array_intersect_key( $rules, $this->stores ) as $id => $rule ) {
			$this->stores[ $id ] = [
				'from' => preg_match( '/^\d{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])$/', $rule['from'] ) ? $rule['from'] : '',
				'full' => max( 1, min( 100000, $rule['full'] ) ),
				'off'  => $rule['off'],
			] + $this->stores[ $id ];
		}
		if ( $this->stores && ! array_filter( $this->stores, [ self::class, 'takes' ] ) ) {
			throw new SyncException( 'Chưa lưu: phải còn ít nhất một kho nhận ảnh mới.' );
		}
		$dates = self::TIME === $this->mode ? array_filter( array_column( $this->stores, 'from' ) ) : [];
		if ( self::TIME === $this->mode && ! $dates ) {
			throw new SyncException( 'Chưa lưu: chọn "' . self::MODES[ self::TIME ][0] . '" thì ghi ngày bắt đầu cho ít nhất một kho.' );
		}
		if ( count( $dates ) !== count( array_unique( $dates ) ) ) {
			throw new SyncException( 'Chưa lưu: hai kho có cùng ngày bắt đầu.' );
		}
		$this->put();
	}

	/** @param array<string,mixed> $store Bucket. */
	private static function takes( array $store ): bool {
		return ! $store['off'];
	}

	/** This bucket leads the list. */
	public function lead( string $id ): void {
		if ( isset( $this->stores[ $id ] ) ) {
			$this->stores = [ $id => $this->stores[ $id ] ] + $this->stores;
			$this->put();
		}
	}

	/** Take nothing new from now on; what is there stays in use. */
	public function pause( string $id ): void {
		if ( isset( $this->stores[ $id ] ) ) {
			$this->stores[ $id ]['off'] = true;
			$this->put();
		}
	}

	/**
	 * Try a bucket, and use it from now on when it answers.
	 *
	 * @throws SyncException When it does not work.
	 */
	public function check( string $id ): void {
		$client = isset( $this->stores[ $id ] ) ? $this->open( $id ) : null;
		if ( ! $client ) {
			throw new SyncException( 'Chưa có khóa, hoặc khóa đã lưu không còn đọc được. Dán lại cả hai khóa.' );
		}
		$this->stores[ $id ]['ok'] = false;
		$this->stores[ $id ]['at'] = time();
		try {
			$client->check();
			$this->stores[ $id ]['ok']    = true;
			$this->stores[ $id ]['since'] = $this->stores[ $id ]['since'] ? $this->stores[ $id ]['since'] : time();
		} finally {
			$this->put();
		}
	}

	/**
	 * What was found when a bucket was looked through.
	 *
	 * @param array<string,mixed> $audit StoreFiles::check().
	 */
	public function note( string $id, array $audit ): void {
		if ( isset( $this->stores[ $id ] ) ) {
			$this->stores[ $id ]['audit'] = $audit;
			$this->put();
		}
	}

	/** Remove the keys of a bucket from this website. Its files stay at Cloudflare. */
	public function forget( string $id ): void {
		unset( $this->stores[ $id ] );
		$this->put();
	}

	private function put(): void {
		if ( ! $this->stores ) {
			delete_option( self::OPTION );
			return;
		}
		update_option(
			self::OPTION,
			[
				'mode'      => $this->mode,
				'originals' => $this->originals,
				'stores'    => $this->stores,
			],
			false
		);
	}
}
