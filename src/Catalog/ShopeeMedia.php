<?php
/**
 * Pictures and videos that go from Shopee into the media library: each one is downloaded once, and a file that came
 * from the website in the first place is found again instead of being downloaded.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class ShopeeMedia {

	/** Mã ảnh hoặc video trên Shopee của một tệp trong thư viện; một tệp có thể có nhiều mã. */
	const META = '_opl_shopee_image';

	/** Chỉ tải từ máy chủ ảnh và video của Shopee. */
	const HOSTS = [ 'shopee.vn', 'shopee.sg', 'shopee.com', 'susercontent.com', 'shopeemobile.com' ];

	const TYPES = [
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	];

	public static function is_shopee( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return false;
		}
		foreach ( self::HOSTS as $allowed ) {
			if ( $host === $allowed || substr( $host, -strlen( $allowed ) - 1 ) === '.' . $allowed ) {
				return true;
			}
		}
		return false;
	}

	/** "https://cf.shopee.vn/file/sg-111-abc_tn" → "sg-111-abc". */
	public static function id( string $url ): string {
		$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		return substr( (string) preg_replace( '/(?:_tn)?(?:\.[a-z0-9]{2,5})?$/i', '', $name ), 0, 150 );
	}

	/**
	 * Files of the media library that are these pictures.
	 *
	 * @param string[] $ids Shopee ids.
	 * @return array<string,int[]> Shopee id => attachment ids.
	 */
	public static function files( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( Text::filled( $ids ) ) );
		$out = [];
		foreach ( array_chunk( $ids, 200 ) as $part ) {
			$in   = implode( ',', array_fill( 0, count( $part ), '%s' ) );
			$rows = $wpdb->get_results(
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- placeholders are built dynamically.
					"SELECT m.meta_value, m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'attachment' WHERE m.meta_key = %s AND m.meta_value IN ({$in}) ORDER BY m.meta_id",
					array_merge( [ self::META ], $part )
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				$out[ (string) $row['meta_value'] ][] = (int) $row['post_id'];
			}
		}
		return $out;
	}

	/** This file is that picture on Shopee. */
	public static function remember( int $attachment_id, string $shopee_id ): void {
		if ( '' !== $shopee_id && ! in_array( $shopee_id, array_map( 'strval', (array) get_post_meta( $attachment_id, self::META, false ) ), true ) ) {
			add_post_meta( $attachment_id, self::META, $shopee_id );
		}
	}

	/** A file downloaded or sent before, 0 = none that still exists. */
	private static function find( string $shopee_id ): int {
		foreach ( self::files( [ $shopee_id ] )[ $shopee_id ] ?? [] as $id ) {
			if ( is_readable( (string) get_attached_file( $id ) ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * A picture of a listing as a file of the media library.
	 *
	 * @param string $file Name for the file, without its ending.
	 * @return int Attachment id.
	 * @throws SyncException When it cannot be downloaded or is not a picture.
	 */
	public static function picture( string $url, int $product_id, string $file, string $alt ): int {
		if ( ! self::is_shopee( $url ) ) {
			throw new SyncException( 'Ảnh không nằm trên máy chủ của Shopee: ' . $url );
		}
		$known = self::find( self::id( $url ) );
		if ( $known ) {
			return $known;
		}
		$tmp  = self::download( $url, 'ảnh', 30 );
		$type = self::TYPES[ (string) wp_get_image_mime( $tmp ) ] ?? '';
		$id   = self::store( $tmp, '' === $type ? '' : $file . '.' . $type, $product_id, $alt, 'tệp không phải ảnh JPG, PNG hay WebP' );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		self::remember( $id, self::id( $url ) );
		return $id;
	}

	/**
	 * The video of a listing as a file of the media library.
	 *
	 * @param string $file Name for the file, without its ending.
	 * @return int Attachment id.
	 * @throws SyncException When it cannot be downloaded or is not a video.
	 */
	public static function video( string $url, int $product_id, string $file, string $title ): int {
		if ( ! self::is_shopee( $url ) ) {
			throw new SyncException( 'Video không nằm trên máy chủ của Shopee: ' . $url );
		}
		$known = self::find( self::id( $url ) );
		if ( $known ) {
			return $known;
		}
		$tmp = self::download( $url, 'video', 120 );
		// Tệp MP4 bắt đầu bằng khối "ftyp".
		$head = (string) file_get_contents( $tmp, false, null, 0, 12 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$id   = self::store( $tmp, 'ftyp' === substr( $head, 4, 4 ) ? $file . '.mp4' : '', $product_id, $title, 'tệp không phải video MP4' );
		self::remember( $id, self::id( $url ) );
		return $id;
	}

	/**
	 * @return string Temporary file.
	 * @throws SyncException When it cannot be downloaded.
	 */
	private static function download( string $url, string $what, int $timeout ): string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, $timeout );
		if ( is_wp_error( $tmp ) ) {
			throw new SyncException( 'Không tải được ' . $what . ' từ Shopee: ' . $tmp->get_error_message(), true );
		}
		return $tmp;
	}

	/**
	 * @param string $tmp  Temporary file, moved or deleted here.
	 * @param string $name File name, '' = not a file we take.
	 * @param string $why  Said when it is not.
	 * @return int Attachment id.
	 * @throws SyncException When the media library does not take it.
	 */
	public static function store( string $tmp, string $name, int $product_id, string $title, string $why ): int {
		$id = '' === $name ? new \WP_Error( 'type', $why ) : media_handle_sideload(
			[
				'name'     => $name,
				'tmp_name' => $tmp,
			],
			$product_id,
			$title
		);
		if ( is_wp_error( $id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			throw new SyncException( 'Không lưu được tệp vào thư viện: ' . $id->get_error_message() );
		}
		return $id;
	}

	/**
	 * The same for a picture this plugin made and packed itself: Imagify, where a website has it, would pack it a second time
	 * and blur the stones.
	 *
	 * @throws SyncException When the media library does not take it.
	 */
	public static function store_as_is( string $tmp, string $name, int $product_id, string $title, string $why ): int {
		$no = static function (): bool {
			return false;
		};
		add_filter( 'imagify_auto_optimize_attachment', $no, PHP_INT_MAX );
		try {
			return self::store( $tmp, $name, $product_id, $title, $why );
		} finally {
			remove_filter( 'imagify_auto_optimize_attachment', $no, PHP_INT_MAX );
		}
	}
}
