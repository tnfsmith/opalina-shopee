<?php
/**
 * The product video: what Shopee takes, and sending one in parts. Shopee converts a video for a few minutes after it
 * has arrived; the state of the upload is kept by the caller, so a run that is cut off goes on where it stopped.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class ShopeeVideo {

	const MAX_BYTES = 31457280;

	const PART = 4194304;

	const SECONDS = [ 10, 60 ];

	const MAX_SIDE = 1280;

	/** Hỏi lại sau chừng này giây khi Shopee đang chuyển đổi video. */
	const POLL = 20;

	const GIVE_UP = 1200;

	/** WoodMart: video hiện thay cho một ảnh trong bộ ảnh sản phẩm. */
	const WOODMART_META = 'woodmart_wc_video_gallery';

	/**
	 * @return array{id:int,name:string,url:string,bytes:int,seconds:int,w:int,h:int,mime:string}|null null when there is no such file.
	 */
	public static function facts( int $attachment_id ): ?array {
		$path = $attachment_id > 0 ? (string) get_attached_file( $attachment_id ) : '';
		if ( '' === $path || ! is_readable( $path ) ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) || empty( $meta['length'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$meta = wp_read_video_metadata( $path );
		}
		$meta = is_array( $meta ) ? $meta : [];
		return [
			'id'      => $attachment_id,
			'name'    => basename( $path ),
			'url'     => (string) wp_get_attachment_url( $attachment_id ),
			'bytes'   => (int) filesize( $path ),
			'seconds' => (int) ( $meta['length'] ?? 0 ),
			'w'       => (int) ( $meta['width'] ?? 0 ),
			'h'       => (int) ( $meta['height'] ?? 0 ),
			'mime'    => (string) get_post_mime_type( $attachment_id ),
		];
	}

	/**
	 * @param array<string,mixed> $facts facts().
	 * @return string[] Why Shopee would not take it.
	 */
	public static function problems( array $facts ): array {
		$out = [];
		if ( 'video/mp4' !== $facts['mime'] ) {
			$out[] = 'không phải tệp MP4';
		}
		if ( $facts['bytes'] > self::MAX_BYTES ) {
			$out[] = 'nặng ' . round( $facts['bytes'] / 1048576, 1 ) . ' MB, tối đa 30 MB';
		}
		if ( $facts['seconds'] && ( $facts['seconds'] < self::SECONDS[0] || $facts['seconds'] > self::SECONDS[1] ) ) {
			$out[] = 'dài ' . $facts['seconds'] . ' giây, phải từ ' . self::SECONDS[0] . ' đến ' . self::SECONDS[1] . ' giây';
		}
		if ( max( $facts['w'], $facts['h'] ) > self::MAX_SIDE ) {
			$out[] = 'khung ' . $facts['w'] . '×' . $facts['h'] . ', cạnh dài tối đa ' . self::MAX_SIDE . ' px';
		}
		return $out;
	}

	/**
	 * Videos of a product on the website: those in its gallery, then those uploaded for it.
	 *
	 * @return int[] Attachment ids.
	 */
	public static function of_product( int $product_id ): array {
		$out = [];
		foreach ( (array) get_post_meta( $product_id, self::WOODMART_META, true ) as $row ) {
			if ( is_array( $row ) && 'mp4' === ( $row['video_type'] ?? '' ) && ! empty( $row['upload_video_id'] ) ) {
				$out[] = (int) $row['upload_video_id'];
			}
		}
		$children = get_posts(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_parent'    => $product_id,
				'post_mime_type' => 'video',
				'numberposts'    => 5,
				'fields'         => 'ids',
			]
		);
		return array_values( array_unique( array_merge( $out, array_map( 'intval', $children ) ) ) );
	}

	/**
	 * Go on sending a video.
	 *
	 * @param array<string,mixed> $state Kept between runs, changed here; starts as [].
	 * @param callable            $save  Saves the state.
	 * @return int|null null when Shopee has the video ready ($state['id']), 0 = go on in the next run, else seconds to wait.
	 * @throws SyncException When Shopee does not take it.
	 */
	public static function send( Context $ctx, int $attachment_id, array &$state, callable $save, int $deadline ): ?int {
		$path = (string) get_attached_file( $attachment_id );
		if ( '' === $path || ! is_readable( $path ) ) {
			throw new SyncException( 'Không đọc được video #' . $attachment_id . ' trong thư viện.' );
		}
		$size  = (int) filesize( $path );
		$parts = (int) ceil( $size / self::PART );
		if ( empty( $state['id'] ) ) {
			$state = [
				'id'    => $ctx->api->start_video( (string) md5_file( $path ), $size ),
				'parts' => 0,
				'cost'  => 0,
				'since' => 0,
			];
			$save();
		}
		while ( $state['parts'] < $parts ) {
			$bytes = (string) file_get_contents( $path, false, null, $state['parts'] * self::PART, self::PART ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$start = microtime( true );
			$ctx->api->send_video_part( (string) $state['id'], (int) $state['parts'], $bytes );
			$state['cost'] += (int) round( 1000 * ( microtime( true ) - $start ) );
			++$state['parts'];
			$save();
			if ( time() >= $deadline ) {
				return 0;
			}
		}
		if ( ! $state['since'] ) {
			$ctx->api->finish_video( (string) $state['id'], $parts, (int) $state['cost'] );
			$state['since'] = time();
			$save();
		}
		$status = $ctx->api->video_status( (string) $state['id'] );
		if ( 'SUCCEEDED' === $status['status'] ) {
			return null;
		}
		$failed = in_array( $status['status'], [ 'FAILED', 'CANCELLED' ], true );
		if ( $failed || time() - $state['since'] > self::GIVE_UP ) {
			$state = [];
			$save();
			throw new SyncException( $failed ? 'Shopee không nhận video' . ( '' !== $status['message'] ? ': ' . $status['message'] : '' ) . '.' : 'Shopee chuyển đổi video quá lâu, hãy thử lại sau.' );
		}
		return self::POLL;
	}

	/** Is the website's theme one that can show a video among the pictures of a product? */
	public static function theme_shows_videos(): bool {
		return 'woodmart' === get_template();
	}

	/**
	 * @return array<int,array<string,mixed>> Picture of the gallery => the video shown in its place.
	 */
	private static function shown( int $product_id ): array {
		$rows = get_post_meta( $product_id, self::WOODMART_META, true );
		return self::playing( is_array( $rows ) ? $rows : [] );
	}

	/**
	 * @param array<int,mixed> $rows What the theme keeps for the gallery.
	 * @return array<int,array<string,mixed>> Only the pictures that show a video.
	 */
	public static function playing( array $rows ): array {
		return array_filter(
			$rows,
			static function ( $row ): bool {
				return is_array( $row ) && ( ! empty( $row['upload_video_id'] ) || ! empty( $row['upload_video_url'] ) || ! empty( $row['youtube_url'] ) || ! empty( $row['vimeo_url'] ) );
			}
		);
	}

	/**
	 * The gallery got other pictures: a video that hung on one that is gone moves to the last picture without a video.
	 *
	 * @param int[] $before Pictures of the product before, the cover first.
	 * @param int[] $after  And now.
	 * @return bool false when a video has no place left.
	 */
	public static function follow( int $product_id, array $before, array $after ): bool {
		$shown = self::shown( $product_id );
		$lost  = array_intersect( array_keys( $shown ), array_diff( $before, $after ) );
		$left  = true;
		foreach ( $lost as $picture ) {
			$free = array_diff( array_slice( $after, 1 ), array_keys( $shown ) );
			if ( ! $free ) {
				$left = false;
				continue;
			}
			$shown[ (int) end( $free ) ] = $shown[ $picture ];
			unset( $shown[ $picture ] );
			update_post_meta( $product_id, self::WOODMART_META, $shown );
		}
		return $left;
	}

	/**
	 * Show a video in the gallery of a product, in the place of its last picture, so the cover stays.
	 *
	 * @return bool false when the theme or the product has no place for it.
	 */
	public static function show( int $product_id, int $attachment_id ): bool {
		$product = wc_get_product( $product_id );
		if ( ! self::theme_shows_videos() || ! $product instanceof \WC_Product ) {
			return false;
		}
		$shown = self::shown( $product_id );
		$free  = array_diff( $product->get_gallery_image_ids(), array_keys( $shown ) );
		if ( ! $free ) {
			return false;
		}
		$shown[ (int) end( $free ) ] = [
			'video_type'       => 'mp4',
			'upload_video_id'  => (string) $attachment_id,
			'upload_video_url' => (string) wp_get_attachment_url( $attachment_id ),
			'youtube_url'      => '',
			'vimeo_url'        => '',
			'autoplay'         => '0',
			'video_size'       => 'contain',
			'video_control'    => 'theme',
			'hide_gallery_img' => '0',
			'hide_information' => '0',
			'audio_status'     => 'unmute',
		];
		update_post_meta( $product_id, self::WOODMART_META, $shown );
		return true;
	}
}
