<?php
/**
 * Pictures the owner approved for single variations ("Mặt dây", "Combo 42cm", "1 chiếc 4 li"), and which variation gets
 * which. The files wait in the bucket beside the approved sets, under their own names; the list says where they go.
 *
 * A name like "bia-1520" is no file of its own: it is the cover of the approved set of that product (ReadySet).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\ShopeeMedia;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class OptionPhotos {

	/** Tên "mẫu" của các ảnh này trong sổ kho. */
	const STYLE = 'phanloai';

	/** Thư mục trong kho. */
	const FOLDER = 'anh-phan-loai';

	/** Bảng gán: phân loại nào dùng ảnh nào. */
	const LIST = 'opl_shopee_option_photos';

	/** Trên tệp trong Thư viện: MD5 của ảnh phân loại mà tệp này là bản sao. */
	const META = '_opl_option_photo';

	/** Ảnh bìa trong bộ đã duyệt của một sản phẩm. */
	const COVER = '/^bia-(\d{2,20})$/';

	const NAME = '/^[a-z][a-z0-9-]{1,38}[a-z0-9]$/';

	/** @var array<string,array<string,mixed>>|null */
	private static $all = null;

	/**
	 * @return array<string,array{name:string,id:int,key:string,hash:string,path:string,store:string,bytes:int}> Name => its file.
	 */
	public static function all(): array {
		global $wpdb;
		if ( null === self::$all ) {
			self::$all = [];
			$table     = Tables::name( 'decor_sets' );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE style = %s ORDER BY slot", self::STYLE ), ARRAY_A ) as $row ) {
				self::$all[ (string) $row['slot'] ] = [
					'name'  => (string) $row['slot'],
					'id'    => (int) $row['id'],
					'key'   => (string) $row['made_key'],
					'hash'  => (string) $row['hash'],
					'path'  => (string) $row['path'],
					'store' => (string) $row['store'],
					'bytes' => (int) $row['bytes'],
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
	 * The file behind a name of the list.
	 *
	 * @return array<string,mixed>|null One of all(), or of ReadySet::all() with ready = whose cover it is; null = not uploaded yet.
	 */
	public static function find( string $name ): ?array {
		if ( preg_match( self::COVER, $name, $found ) ) {
			$file = ReadySet::all()[ (int) $found[1] ][1] ?? null;
			return $file ? [
				'name'  => $name,
				'ready' => (int) $found[1],
			] + $file : null;
		}
		return self::all()[ $name ] ?? null;
	}

	/* ---------- Tải lên ---------- */

	/**
	 * Keep one picture. The file of an earlier version stays in the bucket under its own name.
	 *
	 * @param string $file "mat-1530.jpg".
	 * @throws SyncException When it does not fit or cannot be stored.
	 */
	public static function put( string $file, string $bytes ): string {
		$name = self::parse( $file );
		ReadySet::check( $bytes );
		$hash = md5( $bytes );
		$old  = self::all()[ $name ] ?? null;
		if ( ! $old || $old['hash'] !== $hash || ! ReadySet::there( $old ) ) {
			$others = array_column( self::all(), 'store' );
			ReadySet::keep(
				[
					'style'    => self::STYLE,
					'item_id'  => 0,
					'slot'     => $name,
					'made_key' => md5( self::STYLE . $name . '-' . $hash ),
					'path'     => self::FOLDER . '/' . $name . '-' . substr( $hash, 0, 8 ) . '.jpg',
				],
				$bytes,
				(string) end( $others )
			);
			self::forget();
		}
		return $name;
	}

	/**
	 * @throws SyncException When the name of the file is not the name of such a picture.
	 */
	public static function parse( string $file ): string {
		$name = (string) preg_replace( '/\.jpe?g$/i', '', $file );
		if ( $name === $file || ! preg_match( self::NAME, $name ) || preg_match( self::COVER, $name ) ) {
			throw new SyncException( 'Tên tệp phải là tên ảnh trong bảng gán, chữ thường không dấu, ví dụ mat-1530.jpg.' );
		}
		return $name;
	}

	/**
	 * Which variation gets which picture.
	 *
	 * @return array{shopee:array<int,array<string,string>>,website:array<int,array<int,string>>,alt:array<string,string>} Listing => name
	 *         of the option => picture; product => variation => picture; picture => what it shows, in words.
	 */
	public static function assigned(): array {
		$saved = get_option( self::LIST, [] );
		return ( is_array( $saved ) ? $saved : [] ) + [
			'shopee'  => [],
			'website' => [],
			'alt'     => [],
		];
	}

	/**
	 * Take a new list; the one from before is gone. Nothing changes on either side by this.
	 *
	 * @param string $json {"shopee":{"item":{"option":"picture"}},"website":{"product":{"variation":"picture"}},"alt":{"picture":"words"}}.
	 * @return array{0:int,1:int} Listings and products in it.
	 * @throws SyncException When something in it is wrong: then the old list stays.
	 */
	public static function assign( string $json ): array {
		$raw = json_decode( $json, true );
		$out = [
			'shopee'  => [],
			'website' => [],
			'alt'     => [],
		];
		foreach ( [ 'shopee', 'website' ] as $side ) {
			foreach ( is_array( $raw[ $side ] ?? null ) ? $raw[ $side ] : [] as $id => $list ) {
				foreach ( is_array( $list ) ? $list : [] as $option => $name ) {
					$option = 'website' === $side ? (int) $option : trim( (string) $option );
					if ( (int) $id < 1 || ! $option || ! is_string( $name ) || ! preg_match( self::NAME, $name ) ) {
						throw new SyncException( 'Bảng gán sai ở mã ' . (string) $id . ', phân loại "' . $option . '".' );
					}
					$out[ $side ][ (int) $id ][ $option ] = $name;
				}
			}
		}
		if ( ! $out['shopee'] && ! $out['website'] ) {
			throw new SyncException( 'Tệp không phải bảng gán ảnh phân loại.' );
		}
		foreach ( is_array( $raw['alt'] ?? null ) ? $raw['alt'] : [] as $name => $text ) {
			$out['alt'][ (string) $name ] = is_string( $text ) ? sanitize_text_field( $text ) : '';
		}
		update_option( self::LIST, $out, false );
		return [ count( $out['shopee'] ), count( $out['website'] ) ];
	}

	/* ---------- Lấy ra dùng ---------- */

	/**
	 * The file itself: from the bucket, or the same file from the media library, which then goes back into the bucket.
	 *
	 * @param string $hash The one the owner looked at.
	 * @return string JPG.
	 * @throws SyncException When it was replaced since, or is nowhere.
	 */
	public static function bytes( string $name, string $hash ): string {
		$file = self::find( $name );
		if ( ! $file || $file['hash'] !== $hash ) {
			throw new SyncException( 'Ảnh ' . $name . ' vừa được thay sau khi xem trước. Xem lại rồi đổi lại.' );
		}
		if ( isset( $file['ready'] ) ) {
			return ReadySet::bytes(
				[
					'key'   => $file['key'],
					'ready' => [ $file['ready'], 1, $hash ],
				]
			);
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
		$bytes = self::copy( $hash );
		if ( '' === $bytes ) {
			throw new SyncException( $later ? 'Kho R2 chưa trả lời.' : 'Kho R2 mất ảnh phân loại ' . $name . '. Tải ảnh này lên lại.', $later );
		}
		if ( ! $later ) {
			ReadySet::back( $file, $bytes );
		}
		return $bytes;
	}

	/** The file of the media library that is this picture, 0 = none. */
	public static function attachment( string $hash ): int {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id DESC", self::META, $hash ) );
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			if ( wp_attachment_is_image( $id ) && is_readable( (string) get_attached_file( $id ) ) ) {
				return $id;
			}
		}
		return 0;
	}

	/** Which of these pictures a file of the media library is: its MD5, '' = none. */
	public static function shown( int $attachment_id ): string {
		return $attachment_id ? (string) get_post_meta( $attachment_id, self::META, true ) : '';
	}

	/**
	 * Put a picture into the media library, once for all variations that show it.
	 *
	 * @throws SyncException When it cannot be read or stored.
	 */
	public static function file( string $name, string $hash, int $product_id ): int {
		$known = self::attachment( $hash );
		if ( $known ) {
			return $known;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$bytes = self::bytes( $name, $hash );
		$alt   = self::assigned()['alt'][ $name ] ?? '';
		$alt   = '' !== $alt ? $alt : (string) get_the_title( $product_id );
		$tmp   = wp_tempnam( 'opl-phan-loai' );
		file_put_contents( $tmp, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary file.
		$id = ShopeeMedia::store_as_is( $tmp, 'opalina-' . $name . '.jpg', $product_id, $alt, 'không đọc được ảnh' );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		update_post_meta( $id, self::META, $hash );
		return $id;
	}

	/** The same file in the media library, '' = none. */
	private static function copy( string $hash ): string {
		$there = self::attachment( $hash );
		$bytes = $there ? (string) file_get_contents( (string) get_attached_file( $there ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		return md5( $bytes ) === $hash ? $bytes : '';
	}

	/**
	 * A look through the bucket did not find this file.
	 *
	 * @param int $row_id Row in the book of the buckets.
	 * @return string Which one the owner has to upload again, '' = it is back.
	 */
	public static function heal( int $row_id ): string {
		foreach ( self::all() as $name => $file ) {
			if ( $row_id === $file['id'] ) {
				$bytes = self::copy( $file['hash'] );
				return '' !== $bytes && ReadySet::back( $file, $bytes ) ? '' : 'phân loại ' . $name;
			}
		}
		return '';
	}
}
