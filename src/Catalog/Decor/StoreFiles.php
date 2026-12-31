<?php
/**
 * Every file this website has in its buckets, whatever it is: decorated pictures, cut-outs, originals. Counts them,
 * checks that they are really there, and moves them from one bucket to another. Nothing is ever deleted in a bucket.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Storage\R2;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class StoreFiles {

	const SET      = 'set';
	const CUT      = 'cut';
	const ORIGINAL = 'original';
	const READY    = 'ready';
	const OPTION   = 'option';

	const LABELS = [
		self::SET      => 'ảnh ghép sẵn',
		self::READY    => 'ảnh đã duyệt',
		self::OPTION   => 'ảnh phân loại',
		self::CUT      => 'ảnh tách nền',
		self::ORIGINAL => 'bản gốc ảnh và video',
	];

	/** Tên "mẫu" trong sổ kho => loại tệp. Mẫu khác là ảnh plugin ghép. */
	const STYLES = [
		ReadySet::STYLE     => self::READY,
		OptionPhotos::STYLE => self::OPTION,
	];

	/** Việc chuyển kho đang làm dở. */
	const MOVE = 'opl_shopee_r2_move';

	/** Kiểm kê lại sau chừng này giây. */
	const CHECK_AGAIN = 604800;

	/** @var array<string,int>|null */
	private static $bytes = null;

	/**
	 * What is remembered of the files in the buckets.
	 *
	 * @param string $store Bucket, '' = all of them.
	 * @return array<int,array{what:string,id:int,meta:string,store:string,files:array<string,array{bytes:int,hash:string}>}>
	 *         id = row or attachment; meta = where it is remembered; files = path => size and MD5, 0 and '' = not known.
	 */
	public static function records( string $store = '' ): array {
		global $wpdb;
		$table = Tables::name( 'decor_sets' );
		$out   = [];
		foreach ( (array) $wpdb->get_results( "SELECT id, style, path, store, bytes, hash FROM {$table}", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed name.
			if ( '' === $store || $store === $row['store'] ) {
				$out[] = [
					'what'  => self::STYLES[ $row['style'] ] ?? self::SET,
					'id'    => (int) $row['id'],
					'meta'  => '',
					'store' => (string) $row['store'],
					'files' => [
						$row['path'] => [
							'bytes' => (int) $row['bytes'],
							'hash'  => (string) $row['hash'],
						],
					],
				];
			}
		}
		$metas = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN (%s,%s,%s)", CutStore::META, CutStore::WAIT, Originals::META ), ARRAY_A );
		foreach ( (array) $metas as $row ) {
			$saved = maybe_unserialize( $row['meta_value'] );
			$in    = is_array( $saved ) && isset( $saved['path'] ) ? (string) ( $saved['in'] ?? '' ) : '';
			if ( '' === $in || ( '' !== $store && $store !== $in ) ) {
				continue;
			}
			$files = [
				$saved['path'] => [
					'bytes' => (int) ( $saved['bytes'] ?? 0 ),
					'hash'  => (string) ( $saved['hash'] ?? '' ),
				],
			];
			if ( isset( $saved['small'] ) ) {
				$files[ $saved['small'] ] = [
					'bytes' => 0,
					'hash'  => '',
				];
			}
			$out[] = [
				'what'  => Originals::META === $row['meta_key'] ? self::ORIGINAL : self::CUT,
				'id'    => (int) $row['post_id'],
				'meta'  => (string) $row['meta_key'],
				'store' => $in,
				'files' => $files,
			];
		}
		return $out;
	}

	/**
	 * @return array<string,int> Bucket => bytes this website put there and still uses.
	 */
	public static function bytes(): array {
		if ( null === self::$bytes ) {
			self::$bytes = [];
			foreach ( self::records() as $record ) {
				self::grown( $record['store'], (int) array_sum( array_column( $record['files'], 'bytes' ) ) );
			}
		}
		return self::$bytes;
	}

	/** A file was just put there. */
	public static function grown( string $store, int $bytes ): void {
		if ( null !== self::$bytes ) {
			self::$bytes[ $store ] = ( self::$bytes[ $store ] ?? 0 ) + $bytes;
		}
	}

	/** Look again next time. */
	public static function recount(): void {
		self::$bytes = null;
	}

	/**
	 * @return array<string,array<string,array{files:int,bytes:int}>> Bucket => kind of file => how many and how large.
	 */
	public static function counts(): array {
		$out = [];
		foreach ( self::records() as $record ) {
			$was = $out[ $record['store'] ][ $record['what'] ] ?? [
				'files' => 0,
				'bytes' => 0,
			];

			$out[ $record['store'] ][ $record['what'] ] = [
				'files' => $was['files'] + 1,
				'bytes' => $was['bytes'] + (int) array_sum( array_column( $record['files'], 'bytes' ) ),
			];
		}
		return $out;
	}

	/** Before 0.40.0 there was one bucket and nobody had to write down which. */
	public static function settle(): void {
		global $wpdb;
		$first = array_key_first( ( new R2Stores() )->all() );
		if ( $first ) {
			$wpdb->update( Tables::name( 'decor_sets' ), [ 'store' => $first ], [ 'store' => '' ] );
		}
	}

	/* ---------- Kiểm kê ---------- */

	/**
	 * What is missing and what nobody knows.
	 *
	 * @param array<int,array<string,mixed>>             $records records() of one bucket.
	 * @param array<string,array{bytes:int,hash:string}> $there   What the bucket says it has.
	 * @return array{lost:array<int,array<string,mixed>>,extra:string[]} Records with a file that is not there or is another one, and paths.
	 */
	public static function compare( array $records, array $there ): array {
		$lost  = [];
		$known = [ R2::PROBE => true ];
		foreach ( $records as $record ) {
			$fine = true;
			foreach ( $record['files'] as $path => $file ) {
				$known[ $path ] = true;
				$found          = $there[ $path ] ?? null;
				$fine           = $fine && $found && ( ! $file['bytes'] || $file['bytes'] === $found['bytes'] ) && ( '' === $file['hash'] || '' === $found['hash'] || $file['hash'] === $found['hash'] );
			}
			if ( ! $fine ) {
				$lost[] = $record;
			}
		}
		return [
			'lost'  => $lost,
			'extra' => array_values( array_diff( array_map( 'strval', array_keys( $there ) ), array_map( 'strval', array_keys( $known ) ) ) ),
		];
	}

	/**
	 * Look through a bucket. What can be made or sent again is forgotten when it is missing, so the next run puts it back.
	 *
	 * @return array{at:int,files:int,bytes:int,again:int,healed:int,ready:string[],photos:int[],extra:int} healed = approved pictures
	 *         put back from the media library; ready = those that are nowhere, and photos = attachments whose cut-out is gone: only
	 *         the owner can bring those back.
	 * @throws SyncException When the bucket does not answer.
	 */
	public static function check( R2Stores $stores, string $id ): array {
		global $wpdb;
		$r2 = $stores->client( $id );
		if ( ! $r2 ) {
			throw new SyncException( 'Kho này chưa nối được lần nào.' );
		}
		$records = self::records( $id ); // Đọc sổ trước rồi mới đếm kho: tệp vừa cất trong lúc đếm không bị coi là mất.
		$there   = [];
		$after   = '';
		do {
			$page   = $r2->files( $after );
			$there += $page['files'];
			$after  = $page['next'];
		} while ( '' !== $after );
		$found = self::compare( $records, $there );
		$audit = [
			'at'     => time(),
			'files'  => count( $there ),
			'bytes'  => (int) array_sum( array_column( $there, 'bytes' ) ),
			'again'  => 0,
			'healed' => 0,
			'ready'  => [],
			'photos' => [],
			'extra'  => count( $found['extra'] ),
		];
		foreach ( $found['lost'] as $record ) {
			if ( self::CUT === $record['what'] ) {
				$audit['photos'][] = $record['id'];
				continue;
			}
			if ( in_array( $record['what'], self::STYLES, true ) ) {
				$gone = self::OPTION === $record['what'] ? OptionPhotos::heal( $record['id'] ) : ReadySet::heal( $record['id'] );
				if ( '' === $gone ) {
					++$audit['healed'];
				} else {
					$audit['ready'][] = $gone;
				}
				continue;
			}
			++$audit['again'];
			if ( self::SET === $record['what'] ) {
				$wpdb->delete( Tables::name( 'decor_sets' ), [ 'id' => $record['id'] ] );
			} else {
				delete_post_meta( $record['id'], Originals::META );
			}
		}
		self::recount();
		$stores->note( $id, $audit );
		return $audit;
	}

	/** Look through every bucket nobody looked through for a week. */
	public static function check_old( R2Stores $stores, Logger $logger, int $deadline ): void {
		foreach ( $stores->all() as $id => $store ) {
			if ( ! $store['ok'] || (int) ( $store['audit']['at'] ?? 0 ) > time() - self::CHECK_AGAIN || time() >= $deadline ) {
				continue;
			}
			try {
				$audit = self::check( $stores, $id );
			} catch ( SyncException $e ) {
				$logger->warning( 'catalog', 'Chưa kiểm kê được kho R2 "' . $store['name'] . '": ' . $e->getMessage() );
				continue;
			}
			if ( $audit['again'] || $audit['healed'] || $audit['ready'] || $audit['photos'] ) {
				$logger->warning( 'catalog', 'Kiểm kê kho R2 "' . $store['name'] . '": ' . self::said( $audit ) );
			}
		}
	}

	/**
	 * @param array<string,mixed> $audit check().
	 */
	public static function said( array $audit ): string {
		$out = Money::number( $audit['files'] ) . ' tệp, ' . Money::bytes( (int) $audit['bytes'] ) . '.';
		if ( $audit['again'] ) {
			$out .= ' Thiếu ' . Money::number( $audit['again'] ) . ' tệp, plugin tự cất lại ở nền.';
		}
		if ( $audit['photos'] ) {
			$out .= ' Mất ảnh tách nền của ảnh #' . implode( ', #', $audit['photos'] ) . ', cần tải lên lại.';
		}
		if ( ! empty( $audit['healed'] ) ) {
			$out .= ' Thiếu ' . Money::number( $audit['healed'] ) . ' ảnh đã duyệt, đã cất lại từ Thư viện website.';
		}
		if ( ! empty( $audit['ready'] ) ) {
			$out .= ' Mất ảnh đã duyệt ' . implode( ', ', $audit['ready'] ) . ', cần tải lên lại.';
		}
		return $out . ( $audit['again'] || $audit['photos'] || ! empty( $audit['healed'] ) || ! empty( $audit['ready'] ) ? '' : ' Đủ, không thiếu tệp nào.' ) . ( $audit['extra'] ? ' Có ' . Money::number( $audit['extra'] ) . ' tệp cũ không còn dùng.' : '' );
	}

	/* ---------- Chuyển sang kho khác ---------- */

	/**
	 * @return array{from:string,to:string,at:int,failed:array<string,string>}|null null = nothing is being moved.
	 */
	public static function moving(): ?array {
		$saved = get_option( self::MOVE, [] );
		return is_array( $saved ) && isset( $saved['from'], $saved['to'] ) ? [
			'from'   => (string) $saved['from'],
			'to'     => (string) $saved['to'],
			'at'     => (int) ( $saved['at'] ?? 0 ),
			'failed' => array_filter( (array) ( $saved['failed'] ?? [] ), 'is_string' ),
		] : null;
	}

	/**
	 * Move everything in the background. The old bucket takes nothing new from now on and keeps its files.
	 *
	 * @throws SyncException When it cannot be done.
	 */
	public static function start( R2Stores $stores, string $from, string $to ): void {
		if ( $from === $to || ! $stores->client( $from ) || empty( $stores->all()[ $to ]['ok'] ) ) {
			throw new SyncException( 'Chọn một kho khác đang nối được để chuyển ảnh sang.' );
		}
		if ( self::moving() ) {
			throw new SyncException( 'Đang chuyển dở một kho. Chờ xong rồi chuyển tiếp.' );
		}
		$stores->pause( $from );
		update_option(
			self::MOVE,
			[
				'from'   => $from,
				'to'     => $to,
				'at'     => time(),
				'failed' => [],
			],
			false
		);
	}

	/**
	 * Go on moving.
	 *
	 * @return bool Nothing is left to move.
	 * @throws SyncException When a bucket does not answer.
	 */
	public static function move( R2Stores $stores, Logger $logger, int $deadline ): bool {
		$job = self::moving();
		if ( ! $job ) {
			return true;
		}
		$from = $stores->client( $job['from'] );
		$to   = $stores->client( $job['to'] );
		if ( ! $from || ! $to ) {
			delete_option( self::MOVE );
			$logger->warning( 'catalog', 'Dừng chuyển kho R2: một trong hai kho đã bị bỏ khỏi website.' );
			return true;
		}
		$done = 0;
		foreach ( self::records( $job['from'] ) as $record ) {
			$name = (string) array_key_first( $record['files'] );
			if ( isset( $job['failed'][ $name ] ) ) {
				continue;
			}
			if ( $done && time() >= $deadline ) {
				return false;
			}
			try {
				foreach ( $record['files'] as $path => $file ) {
					$bytes = $from->get( (string) $path, max( R2::MAX_BYTES, $file['bytes'] ) );
					if ( '' !== $file['hash'] && md5( $bytes ) !== $file['hash'] ) {
						throw new SyncException( 'tệp không còn đúng như lúc cất.' );
					}
					$to->put( (string) $path, $bytes, self::ORIGINAL === $record['what'] ? (string) get_post_mime_type( $record['id'] ) : 'image/jpeg' );
				}
				self::now_in( $record, $job['to'] );
				++$done;
			} catch ( SyncException $e ) {
				if ( $e->is_retryable() ) {
					throw $e;
				}
				$job['failed'][ $name ] = $e->getMessage();
				update_option( self::MOVE, $job, false );
			}
		}
		self::recount();
		delete_option( self::MOVE );
		$logger->info( 'catalog', 'Đã chuyển xong ảnh từ kho R2 "' . $stores->name( $job['from'] ) . '" sang "' . $stores->name( $job['to'] ) . '".' . ( $job['failed'] ? ' Không chuyển được ' . count( $job['failed'] ) . ' tệp: ' . implode( ', ', array_slice( array_keys( $job['failed'] ), 0, 5 ) ) . '.' : '' ) );
		return true;
	}

	/**
	 * Remember the new bucket of a file.
	 *
	 * @param array<string,mixed> $record One of records().
	 */
	private static function now_in( array $record, string $store ): void {
		global $wpdb;
		if ( in_array( $record['what'], [ self::SET, self::READY, self::OPTION ], true ) ) {
			$wpdb->update( Tables::name( 'decor_sets' ), [ 'store' => $store ], [ 'id' => $record['id'] ] );
			ReadySet::forget();
			OptionPhotos::forget();
			return;
		}
		$saved = get_post_meta( $record['id'], $record['meta'], true );
		if ( is_array( $saved ) && ( $saved['path'] ?? '' ) === array_key_first( $record['files'] ) ) {
			update_post_meta( $record['id'], $record['meta'], wp_slash( [ 'in' => $store ] + $saved ) );
		}
	}
}
