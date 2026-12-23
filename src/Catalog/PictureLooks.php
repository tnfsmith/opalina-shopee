<?php
/**
 * Remembers what the pictures of both platforms look like (PictureLook), so that pages can compare them without
 * downloading anything. Shopee's are kept by image id, the website's beside the file they belong to.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class PictureLooks {

	const META = '_opl_shopee_look';

	/** Đổi cách tính thì tăng số này để tính lại. */
	const VERSION = 1;

	/** Ảnh không tải được thì sau chừng này giây mới thử lại. */
	const RETRY = DAY_IN_SECONDS;

	const MAX_BYTES = 10485760;

	/**
	 * @param string[] $image_ids Shopee ids.
	 * @return array<string,array<string,mixed>> image_id => PictureLook::of(); [] = could not be read lately.
	 */
	public function shopee( array $image_ids ): array {
		global $wpdb;
		$table = Tables::name( 'pictures' );
		$out   = [];
		foreach ( array_chunk( array_values( array_unique( Text::filled( $image_ids ) ) ), 200 ) as $part ) {
			$in = Db::placeholders( $part );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT image_id, look, seen_at FROM {$table} WHERE image_id IN ({$in})", $part ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- placeholders are built dynamically.
				$look = json_decode( (string) $row['look'], true );
				if ( is_array( $look ) && self::VERSION === ( $look['v'] ?? 0 ) ) {
					$out[ (string) $row['image_id'] ] = $look;
				} elseif ( (int) $row['seen_at'] > time() - self::RETRY ) {
					$out[ (string) $row['image_id'] ] = [];
				}
			}
		}
		return $out;
	}

	/**
	 * @param int[] $attachment_ids Attachments.
	 * @return array<int,array<string,mixed>> attachment id => PictureLook::of(); [] = the file cannot be read.
	 */
	public function woo( array $attachment_ids ): array {
		$attachment_ids = array_values( array_unique( array_filter( array_map( 'intval', $attachment_ids ) ) ) );
		update_meta_cache( 'post', $attachment_ids );
		$out = [];
		foreach ( $attachment_ids as $id ) {
			$look = get_post_meta( $id, self::META, true );
			if ( is_array( $look ) && self::VERSION === ( $look['v'] ?? 0 ) && self::stamp( $id ) === ( $look['file'] ?? '' ) ) {
				$out[ $id ] = isset( $look['w'] ) ? $look : [];
			}
		}
		return $out;
	}

	/** Which file it was: another file under the same id has to be looked at again. */
	private static function stamp( int $attachment_id ): string {
		$path = (string) get_attached_file( $attachment_id );
		return basename( $path ) . ':' . ( '' !== $path && is_readable( $path ) ? (int) filesize( $path ) : 0 );
	}

	/**
	 * Look at pictures that were not seen yet.
	 *
	 * @param array<string,string> $shopee      image_id => address.
	 * @param int[]                $attachments Attachments.
	 * @param bool                 $again       Also try those that could not be read lately.
	 * @return bool true when nothing is left, false when the time is over.
	 */
	public function learn( array $shopee, array $attachments, int $deadline, bool $again = false ): bool {
		if ( ! Picture::available() ) {
			return true;
		}
		wp_raise_memory_limit( 'image' );
		$seen = $this->shopee( array_map( 'strval', array_keys( $shopee ) ) );
		foreach ( array_diff_key( $shopee, $again ? array_filter( $seen ) : $seen ) as $id => $url ) {
			if ( time() >= $deadline ) {
				return false;
			}
			$this->see_shopee( (string) $id, $url );
		}
		foreach ( array_diff( $attachments, array_keys( $this->woo( $attachments ) ) ) as $id ) {
			if ( time() >= $deadline ) {
				return false;
			}
			$this->see_woo( (int) $id );
		}
		return true;
	}

	private function see_shopee( string $image_id, string $url ): void {
		$look = null;
		self::keep_shopee( $image_id, null ); // Ghi trước: ảnh nào làm sập lượt chạy thì lượt sau bỏ qua nó, không sập mãi.
		if ( ShopeeMedia::is_shopee( $url ) ) {
			$answer = wp_safe_remote_get(
				$url,
				[
					'timeout'             => 15,
					'limit_response_size' => self::MAX_BYTES,
				]
			);
			if ( ! is_wp_error( $answer ) && 200 === (int) wp_remote_retrieve_response_code( $answer ) ) {
				$look = self::of( (string) wp_remote_retrieve_body( $answer ) );
			}
		}
		if ( $look ) {
			self::keep_shopee( $image_id, $look );
		}
	}

	/** @param array<string,mixed>|null $look PictureLook::of(), null = could not be read. */
	private static function keep_shopee( string $image_id, ?array $look ): void {
		Db::upsert(
			Tables::name( 'pictures' ),
			[
				'image_id' => $image_id,
				'look'     => $look ? Field::json( [ 'v' => self::VERSION ] + $look ) : '',
				'seen_at'  => time(),
			],
			[ 'image_id' ]
		);
	}

	private function see_woo( int $attachment_id ): void {
		$path = (string) get_attached_file( $attachment_id );
		$base = [
			'v'    => self::VERSION,
			'file' => self::stamp( $attachment_id ),
		];
		update_post_meta( $attachment_id, self::META, $base );
		$look = '' !== $path && is_readable( $path ) ? self::of( (string) file_get_contents( $path ) ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( $look ) {
			update_post_meta( $attachment_id, self::META, $base + $look );
		}
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function of( string $bytes ): ?array {
		try {
			return PictureLook::of( $bytes );
		} catch ( SyncException $e ) {
			return null; // Ảnh quá lớn so với bộ nhớ: coi như không đọc được, đừng làm hỏng cả lượt chạy.
		}
	}
}
