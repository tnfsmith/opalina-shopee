<?php
/**
 * Remembers what the pictures of both platforms look like (PictureLook) and which of them show the same photo
 * (PictureMatch), so that pages can compare them without downloading or measuring anything.
 *
 * One table holds all of it: Shopee's pictures by image id, the website's files as woo:<attachment>, compared pairs as
 * same:<fingerprint of both>.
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

	/** Nơi 0.29.0 cất dấu vân tay của ảnh website; nay dọn đi. */
	const OLD_META = '_opl_shopee_look';

	/** Đổi cách tính thì tăng số này để tính lại. */
	const VERSION = 2;

	/** Ảnh không tải được thì sau chừng này giây mới thử lại. */
	const RETRY = DAY_IN_SECONDS;

	const MAX_BYTES = 10485760;

	/** @var array<string,array{score:float,frame:bool}|false> Compared pairs, by pair(). */
	private $known = [];

	/**
	 * @param string[] $ids image_id column.
	 * @return array<string,array{look:array<string,mixed>|null,old:bool,seen_at:int}> look null = unreadable, or old: kept by
	 *         another version of the plugin.
	 */
	private static function read( array $ids ): array {
		global $wpdb;
		$table = Tables::name( 'pictures' );
		$out   = [];
		foreach ( array_chunk( array_values( array_unique( Text::filled( $ids ) ) ), 200 ) as $part ) {
			$in = Db::placeholders( $part );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT image_id, look, seen_at FROM {$table} WHERE image_id IN ({$in})", $part ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- placeholders are built dynamically.
				$look                             = json_decode( (string) $row['look'], true );
				$out[ (string) $row['image_id'] ] = [
					'look'    => is_array( $look ) && self::VERSION === ( $look['v'] ?? 0 ) ? $look : null,
					'old'     => is_array( $look ) && self::VERSION !== ( $look['v'] ?? 0 ),
					'seen_at' => (int) $row['seen_at'],
				];
			}
		}
		return $out;
	}

	/** @param array<string,mixed>|null $look What to remember, null = could not be read. */
	private static function keep( string $id, ?array $look ): void {
		Db::upsert(
			Tables::name( 'pictures' ),
			[
				'image_id' => $id,
				'look'     => $look ? Field::json( [ 'v' => self::VERSION ] + $look ) : '',
				'seen_at'  => time(),
			],
			[ 'image_id' ]
		);
	}

	/**
	 * @param string[] $image_ids Shopee ids.
	 * @return array<string,array<string,mixed>> image_id => PictureLook::of(); [] = could not be read lately.
	 */
	public function shopee( array $image_ids ): array {
		$out = [];
		foreach ( self::read( $image_ids ) as $id => $row ) {
			if ( null !== $row['look'] ) {
				$out[ $id ] = $row['look'];
			} elseif ( ! $row['old'] && $row['seen_at'] > time() - self::RETRY ) { // Bản ghi cũ không phải là ảnh hỏng: xem lại ngay.
				$out[ $id ] = [];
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
		$rows           = self::read( array_map( [ self::class, 'file_key' ], $attachment_ids ) );
		update_meta_cache( 'post', $attachment_ids );
		$out = [];
		foreach ( $attachment_ids as $id ) {
			$look = $rows[ self::file_key( $id ) ]['look'] ?? null;
			if ( $look && self::stamp( $id ) === ( $look['file'] ?? '' ) ) {
				$out[ $id ] = isset( $look['w'] ) ? $look : [];
			}
		}
		return $out;
	}

	private static function file_key( int $attachment_id ): string {
		return 'woo:' . $attachment_id;
	}

	/**
	 * @param array<string,mixed> $a PictureLook::of().
	 * @param array<string,mixed> $b PictureLook::of().
	 */
	private static function pair( array $a, array $b ): string {
		return 'same:' . md5( $a['key'] . $b['key'] );
	}

	/**
	 * Get ready to answer same() for all these pairs at once.
	 *
	 * @param array<int,array{0:array<string,mixed>,1:array<string,mixed>}> $pairs Looks, Shopee's first.
	 */
	public function recall( array $pairs ): void {
		$keys = [];
		foreach ( $pairs as [ $a, $b ] ) {
			$key = self::pair( $a, $b );
			if ( ! isset( $this->known[ $key ] ) ) {
				$keys[] = $key;
			}
		}
		foreach ( self::read( $keys ) as $key => $row ) {
			if ( null !== $row['look'] ) {
				$this->known[ $key ] = empty( $row['look']['s'] ) ? false : [
					'score' => (float) $row['look']['s'],
					'frame' => ! empty( $row['look']['f'] ),
				];
			}
		}
	}

	/**
	 * Do two pictures show the same photo?
	 *
	 * @param array<string,mixed> $a   PictureLook::of(); the one from Shopee, when there is one: a frame is only looked for there.
	 * @param array<string,mixed> $b   PictureLook::of().
	 * @param bool                $now Compare them now if nobody has yet.
	 * @return array{score:float,frame:bool}|false|null PictureMatch::compare(); null = not compared yet.
	 */
	public function same( array $a, array $b, bool $now = false ) {
		$key = self::pair( $a, $b );
		if ( ! isset( $this->known[ $key ] ) && $now ) {
			$same                = PictureMatch::compare( $a, $b );
			$this->known[ $key ] = $same;
			self::keep(
				$key,
				[
					's' => $same ? $same['score'] : 0,
					'f' => $same && $same['frame'] ? 1 : 0,
				]
			);
		}
		return $this->known[ $key ] ?? null;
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
		self::keep( $image_id, null ); // Ghi trước: ảnh nào làm sập lượt chạy thì lượt sau bỏ qua nó, không sập mãi.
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
			self::keep( $image_id, $look );
		}
	}

	private function see_woo( int $attachment_id ): void {
		$path = (string) get_attached_file( $attachment_id );
		$base = [ 'file' => self::stamp( $attachment_id ) ];
		self::keep( self::file_key( $attachment_id ), $base );
		delete_post_meta( $attachment_id, self::OLD_META );
		$look = '' !== $path && is_readable( $path ) ? self::of( (string) file_get_contents( $path ) ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( $look ) {
			self::keep( self::file_key( $attachment_id ), $base + $look );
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
