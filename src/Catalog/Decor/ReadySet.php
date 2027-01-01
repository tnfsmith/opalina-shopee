<?php
/**
 * Sets of pictures the owner approved: finished files, not drawn here. They wait in the bucket like the others, and the
 * set of nine uses them, as they are, for the product or listing they belong to. A new version never writes over an old
 * one, and a file that is lost in the bucket is put back from the media library when it is still there.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\ShopeeCatalog;
use Opalina\ShopeeSync\Catalog\WooCatalog;
use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class ReadySet {

	/** Tên "mẫu" của các ảnh này trong sổ kho. */
	const STYLE = 'duyet';

	/** Thư mục trong kho. */
	const FOLDER = 'bo-anh-duyet';

	/** Số tấm phải có, từ 01. Tấm sau đó là thêm. */
	const NEED = 9;

	/** Việc của từng tấm. */
	const SLOTS = [
		1  => [ Frames::COVER, 'Ảnh bìa' ],
		2  => [ Frames::VIEW, 'Khi đeo' ],
		3  => [ Frames::CLOSE, 'Nhìn gần' ],
		4  => [ Frames::SPEC, 'Thông số' ],
		5  => [ Frames::VIEW, 'Góc nhìn 1' ],
		6  => [ Frames::VIEW, 'Góc nhìn 2' ],
		7  => [ Frames::VIEW, 'Góc nhìn 3' ],
		8  => [ Frames::GIFT, 'Gói quà' ],
		9  => [ Frames::CARE, 'Bảo hành' ],
		10 => [ Frames::SIZE, 'Bảng size, chỉ cho website' ],
	];

	/** Cạnh nhỏ nhất, px. */
	const MIN_SIDE = 1200;

	/** Ghi tối đa chừng này ảnh gốc cho mỗi tấm: cột trong bảng chỉ dài có hạn. */
	const MOST_SOURCES = 24;

	/** @var array<int,array<int,array<string,mixed>>>|null */
	private static $all = null;

	/**
	 * @return array<int,array<int,array{id:int,key:string,hash:string,path:string,store:string,bytes:int,at:int}>> Listing or
	 *         product => number of the picture => its file.
	 */
	public static function all(): array {
		global $wpdb;
		if ( null === self::$all ) {
			self::$all = [];
			$table     = Tables::name( 'decor_sets' );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE style = %s ORDER BY slot", self::STYLE ), ARRAY_A ) as $row ) {
				self::$all[ (int) $row['item_id'] ][ (int) $row['slot'] ] = [
					'id'    => (int) $row['id'],
					'key'   => (string) $row['made_key'],
					'hash'  => (string) $row['hash'],
					'path'  => (string) $row['path'],
					'store' => (string) $row['store'],
					'bytes' => (int) $row['bytes'],
					'at'    => (int) $row['stored_at'],
				];
			}
		}
		return self::$all;
	}

	/** Look again next time. */
	public static function forget(): void {
		self::$all = null;
	}

	/**
	 * By this key the picture is known on both sides, whatever version of the plugin sends it. Many sets have the same
	 * picture of the gift box: each keeps its own copy, or a product would take over the photos of another one.
	 *
	 * @param int $id Listing or product the set belongs to.
	 */
	public static function key( string $hash, int $id ): string {
		return md5( self::STYLE . $id . '-' . $hash );
	}

	/**
	 * What keeps a set from being used.
	 *
	 * @param array<int,array<string,mixed>> $files One of all().
	 * @return string '' = nothing.
	 */
	public static function lacks( array $files ): string {
		$gone = array_diff( range( 1, self::NEED ), array_keys( $files ) );
		if ( $gone ) {
			return 'thiếu tấm ' . implode( ', ', array_map( [ self::class, 'number' ], $gone ) );
		}
		$seen = [];
		foreach ( $files as $slot => $file ) {
			if ( isset( $seen[ $file['hash'] ] ) ) {
				return 'tấm ' . self::number( $slot ) . ' giống hệt tấm ' . self::number( $seen[ $file['hash'] ] );
			}
			$seen[ $file['hash'] ] = $slot;
		}
		return '';
	}

	/** "01" to "10". */
	public static function number( int $slot ): string {
		return sprintf( '%02d', $slot );
	}

	/**
	 * Whose set this side shows: the listing's own, or that of its product when it sells only one to choose.
	 *
	 * @param array<string,mixed> $row  One of DecorRows::every().
	 * @param string              $side One of StyleWatch::SIDES.
	 * @return int Listing or product, 0 = none was approved.
	 */
	public static function of( array $row, string $side ): int {
		$ids = 'woo' === $side || empty( $row['members'] ) ? [ (int) $row['products'][0]['id'] ] : [];
		if ( 'shopee' === $side && empty( $row['web'] ) ) {
			array_unshift( $ids, (int) $row['item']['id'] );
		}
		foreach ( $ids as $id ) {
			if ( isset( self::all()[ $id ] ) && '' === self::lacks( self::all()[ $id ] ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Does an approved set stand for everything this row can change?
	 *
	 * @param array<string,mixed> $row One of DecorRows::every().
	 */
	public static function whole( array $row ): bool {
		return ( ! empty( $row['web'] ) || self::of( $row, 'shopee' ) ) && ( count( $row['products'] ) > 1 || self::of( $row, 'woo' ) );
	}

	/**
	 * Rows that still need a set of their own.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @return array<int,array<string,mixed>> The same rows.
	 */
	public static function missing( array $rows ): array {
		return array_filter(
			$rows,
			static function ( array $row ): bool {
				return ! self::whole( $row );
			}
		);
	}

	/**
	 * Does this product of the website show its approved set, and nothing besides?
	 *
	 * @param int[] $images Files it shows, the cover first.
	 */
	public static function shown( int $product_id, array $images ): bool {
		$files = self::all()[ $product_id ] ?? [];
		if ( ! $files || '' !== self::lacks( $files ) || count( $images ) < self::NEED ) {
			return false;
		}
		$made = DecorStore::made( [], $images )[1];
		$here = [];
		foreach ( $images as $image ) {
			$here[] = $made[ $image ]['key'] ?? '';
		}
		$want = [];
		foreach ( $files as $file ) {
			$want[] = $file['key'];
		}
		return array_slice( $want, 0, self::NEED ) === array_slice( $here, 0, self::NEED ) && ! array_diff( $here, $want );
	}

	/**
	 * The pictures of a set in the form of DecorRows::spec().
	 *
	 * @param array<string,mixed> $row  One of DecorRows::every().
	 * @param string              $side One of StyleWatch::SIDES.
	 * @return array<int,array<string,mixed>> ready = listing or product, number and MD5; [] = no set.
	 */
	public static function specs( array $row, string $style, string $side ): array {
		$id  = self::of( $row, $side );
		$out = [];
		foreach ( $id ? self::all()[ $id ] : [] as $slot => $file ) {
			if ( isset( self::SLOTS[ $slot ] ) && ( 'woo' === $side || $slot <= self::NEED ) ) {
				$out[] = self::spec( $style, $slot, self::turned( $row['photos'], $slot ), $file['hash'], $id );
			}
		}
		return $out;
	}

	/**
	 * @param int[] $sources Photos of the product.
	 * @return array<string,mixed>
	 */
	private static function spec( string $style, int $slot, array $sources, string $hash, int $id ): array {
		return [
			'key'     => self::key( $hash, $id ),
			'style'   => $style,
			'kind'    => self::SLOTS[ $slot ][0],
			'sources' => $sources,
			'focus'   => [],
			'texts'   => [],
			'icons'   => [],
			'ready'   => [ $id, $slot, $hash ],
		];
	}

	/**
	 * Every picture remembers all photos of the product, so none is lost when the finished pictures take their place, and
	 * each begins with another one, so that both sides can be compared one by one.
	 *
	 * @param int[] $photos Photos.
	 * @return int[]
	 */
	public static function turned( array $photos, int $slot ): array {
		$photos = array_slice( array_values( $photos ), 0, self::MOST_SOURCES );
		$from   = $photos ? ( $slot - 1 ) % count( $photos ) : 0;
		return array_merge( array_slice( $photos, $from ), array_slice( $photos, 0, $from ) );
	}

	/* ---------- Tải lên ---------- */

	/**
	 * "1525-01.jpg" or "1525-01-anh-bia.jpg": whose picture it is and which one.
	 *
	 * @return array{0:int,1:int} Listing or product, and number.
	 * @throws SyncException When the name does not say it.
	 */
	public static function parse( string $name ): array {
		if ( ! preg_match( '/^(\d{2,20})[-_ ](\d{1,2})(?!\d)/', $name, $found ) || ! isset( self::SLOTS[ (int) $found[2] ] ) ) {
			throw new SyncException( 'Tên tệp phải là mã sản phẩm rồi số tấm từ 01 đến ' . count( self::SLOTS ) . ', ví dụ 1525-01.jpg.' );
		}
		return [ (int) $found[1], (int) $found[2] ];
	}

	/**
	 * Name of the product or the listing.
	 *
	 * @throws SyncException When this shop has neither.
	 */
	public static function title( int $shop_id, int $id ): string {
		if ( 'product' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
			return (string) get_the_title( $id );
		}
		$base = ( new ShopeeCatalog() )->bases( $shop_id, $id )[ $id ] ?? null;
		if ( ! $base ) {
			throw new SyncException( 'Không có sản phẩm website hay bài Shopee nào mã ' . $id . '.' );
		}
		return (string) ( $base['item_name'] ?? '' );
	}

	/**
	 * A finished picture goes to both sides as it is, so it has to fit them as it is.
	 *
	 * @throws SyncException When it does not.
	 */
	public static function check( string $bytes ): void {
		$info = Picture::info( $bytes );
		if ( ! $info || IMAGETYPE_JPEG !== (int) $info[2] ) {
			throw new SyncException( 'Tệp không phải ảnh JPG.' );
		}
		if ( $info[0] !== $info[1] || $info[0] < self::MIN_SIDE || $info[0] > Picture::MAX_SIDE ) {
			throw new SyncException( 'Ảnh ' . $info[0] . ' × ' . $info[1] . ' px. Cần ảnh vuông, cạnh từ ' . self::MIN_SIDE . ' đến ' . Picture::MAX_SIDE . ' px.' );
		}
		if ( strlen( $bytes ) > Picture::MAX_BYTES ) {
			throw new SyncException( 'Ảnh nặng hơn 2 MB, Shopee không nhận.' );
		}
	}

	/**
	 * Keep one picture. The file of an earlier version stays in the bucket under its own name.
	 *
	 * @param int    $id   Listing or product.
	 * @param string $name Its name, for the folder.
	 * @throws SyncException When it does not fit or cannot be stored.
	 */
	public static function put( int $id, int $slot, string $bytes, string $name ): void {
		self::check( $bytes );
		$hash = md5( $bytes );
		$old  = self::all()[ $id ][ $slot ] ?? null;
		if ( ! $old || $old['hash'] !== $hash || ! self::there( $old ) ) {
			$others = array_column( self::all()[ $id ] ?? [], 'store' );
			self::keep(
				[
					'style'    => self::STYLE,
					'item_id'  => $id,
					'slot'     => self::number( $slot ),
					'made_key' => self::key( $hash, $id ),
					'path'     => self::path( $id, $slot, $hash, $name ),
				],
				$bytes,
				(string) end( $others )
			);
			self::forget();
		}
		self::adopt( $id, $slot, $hash, strlen( $bytes ) );
	}

	/**
	 * Put a finished file into a bucket, read it back to be sure, and only then write down where it is.
	 *
	 * @param array{style:string,item_id:int,slot:string,made_key:string,path:string} $row  What it is.
	 * @param string                                                                  $near Bucket the files next to it are in, '' = any.
	 * @throws SyncException When it cannot be stored.
	 */
	public static function keep( array $row, string $bytes, string $near = '' ): void {
		$stores = new R2Stores();
		$store  = $stores->pick( StoreFiles::bytes(), $near );
		$r2     = $stores->client( $store );
		if ( ! $r2 ) {
			throw new SyncException( 'Chưa nối với Cloudflare R2.' );
		}
		$r2->put( $row['path'], $bytes, 'image/jpeg' );
		if ( md5( $r2->get( $row['path'] ) ) !== md5( $bytes ) ) {
			throw new SyncException( 'Kho R2 trả lại tệp khác với tệp vừa gửi. Thử lại.' );
		}
		StoreFiles::grown( $store, strlen( $bytes ) );
		Db::upsert(
			Tables::name( 'decor_sets' ),
			$row + [
				'hash'      => md5( $bytes ),
				'bytes'     => strlen( $bytes ),
				'store'     => $store,
				'stored_at' => time(),
			],
			[ 'style', 'item_id', 'slot' ]
		);
	}

	/** "bo-anh-duyet/1525-bong-tai-moissanite/01-0a1b2c3d.jpg". */
	public static function path( int $id, int $slot, string $hash, string $name ): string {
		$name = (string) preg_replace( '/[^a-z0-9-]/', '', rtrim( substr( sanitize_title( remove_accents( $name ) ), 0, 60 ), '-' ) );
		return self::FOLDER . '/' . $id . ( '' !== $name ? '-' . $name : '' ) . '/' . self::number( $slot ) . '-' . substr( $hash, 0, 8 ) . '.jpg';
	}

	/**
	 * Is this very file still in its bucket?
	 *
	 * @param array<string,mixed> $file One of all().
	 * @throws SyncException When the bucket does not answer.
	 */
	public static function there( array $file ): bool {
		$r2 = ( new R2Stores() )->client( $file['store'] );
		if ( ! $r2 ) {
			return false;
		}
		try {
			return md5( $r2->get( $file['path'] ) ) === $file['hash'];
		} catch ( SyncException $e ) {
			if ( $e->is_retryable() ) {
				throw $e;
			}
			return false;
		}
	}

	/**
	 * The website may show this very picture already, put there by hand: from now on it is known what it is, and which
	 * photos the product had before.
	 */
	private static function adopt( int $id, int $slot, string $hash, int $bytes ): void {
		$product = 'product' === get_post_type( $id ) ? ( new WooCatalog() )->content( $id ) : null;
		$images  = $product ? $product['images'] : [];
		$made    = DecorStore::made( [], $images )[1];
		$frames  = new Frames( ( new DecorConfig() )->own() );
		foreach ( array_diff( $images, array_keys( $made ) ) as $image ) {
			$path = (string) get_attached_file( $image );
			if ( is_readable( $path ) && filesize( $path ) === $bytes && md5_file( $path ) === $hash ) {
				$photos = self::photos( $id );
				DecorStore::add( self::spec( $frames->nine_style(), $slot, self::turned( $photos ? $photos : [ $image ], $slot ), $hash, $id ), '', $image );
			}
		}
	}

	/**
	 * Photos the pictures of this product were made from before.
	 *
	 * @return int[]
	 */
	private static function photos( int $product_id ): array {
		global $wpdb;
		$table = Tables::name( 'decor' );
		$lists = $wpdb->get_col( $wpdb->prepare( "SELECT d.sources FROM {$table} d JOIN {$wpdb->posts} p ON p.ID = d.attachment_id WHERE p.post_parent = %d ORDER BY d.id DESC", $product_id ) );
		$out   = DecorConfig::product( $product_id )['known'];
		foreach ( (array) $lists as $list ) {
			$out = array_merge( $out, array_map( 'intval', explode( ',', (string) $list ) ) );
		}
		return array_values( array_filter( array_unique( $out ), 'wp_attachment_is_image' ) );
	}

	/* ---------- Lấy ra dùng ---------- */

	/**
	 * The file itself: from the bucket, or the same file from the media library, which then goes back into the bucket.
	 *
	 * @param array<string,mixed> $spec One of specs().
	 * @return string JPG.
	 * @throws SyncException When it is nowhere, or the bucket does not answer and the website has no copy.
	 */
	public static function bytes( array $spec ): string {
		[ $id, $slot, $hash ] = $spec['ready'];
		$file                 = self::all()[ $id ][ $slot ] ?? null;
		if ( ! $file || $file['hash'] !== $hash ) {
			throw new SyncException( 'bộ ảnh đã duyệt của #' . $id . ' vừa được thay sau khi xem trước. Xem lại rồi đổi lại' );
		}
		$r2    = ( new R2Stores() )->client( $file['store'] );
		$later = false;
		try {
			$bytes = $r2 ? $r2->get( $file['path'] ) : '';
			if ( md5( $bytes ) === $hash ) {
				return $bytes;
			}
		} catch ( SyncException $e ) {
			$later = $e->is_retryable();
		}
		$bytes = self::copy( $spec['key'], $hash );
		if ( '' === $bytes ) {
			throw new SyncException( $later ? 'kho R2 chưa trả lời' : 'kho R2 mất tấm ' . self::number( $slot ) . ' của bộ ảnh đã duyệt #' . $id . '. Tải tấm này lên lại', $later );
		}
		if ( ! $later ) {
			self::back( $file, $bytes );
		}
		return $bytes;
	}

	/**
	 * One picture of a set as it was approved.
	 *
	 * @param int $id Listing or product.
	 * @return string JPG.
	 * @throws SyncException When it is nowhere.
	 */
	public static function picture( int $id, int $slot ): string {
		$file = self::all()[ $id ][ $slot ] ?? null;
		if ( ! $file ) {
			throw new SyncException( 'Bộ ảnh đã duyệt #' . $id . ' không có tấm ' . self::number( $slot ) . '.' );
		}
		return self::bytes(
			[
				'key'   => $file['key'],
				'ready' => [ $id, $slot, $file['hash'] ],
			]
		);
	}

	/** The same file in the media library, '' = none. */
	private static function copy( string $key, string $hash ): string {
		$there = DecorStore::attachment( $key );
		$path  = $there ? (string) get_attached_file( $there ) : '';
		$bytes = '' !== $path ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		return md5( $bytes ) === $hash ? $bytes : '';
	}

	/**
	 * Put a lost file back where it was.
	 *
	 * @param array<string,mixed> $file One of all().
	 */
	public static function back( array $file, string $bytes ): bool {
		$r2 = ( new R2Stores() )->client( $file['store'] );
		try {
			if ( $r2 ) {
				$r2->put( $file['path'], $bytes, 'image/jpeg' );
				return true;
			}
		} catch ( SyncException $e ) {
			return false;
		}
		return false;
	}

	/**
	 * A look through the bucket did not find this file.
	 *
	 * @param int $row_id Row in the book of the buckets.
	 * @return string Which one the owner has to upload again, '' = it is back.
	 */
	public static function heal( int $row_id ): string {
		foreach ( self::all() as $id => $files ) {
			foreach ( $files as $slot => $file ) {
				if ( $row_id === $file['id'] ) {
					$bytes = self::copy( $file['key'], $file['hash'] );
					return '' !== $bytes && self::back( $file, $bytes ) ? '' : '#' . $id . ' tấm ' . self::number( $slot );
				}
			}
		}
		return '';
	}
}
