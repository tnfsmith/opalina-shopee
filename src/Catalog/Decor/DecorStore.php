<?php
/**
 * Decorated pictures that were made: which photo and which style is behind a picture on Shopee or a file of the
 * website. The photos themselves never change, so another style always starts from them again.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\ShopeeMedia;
use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class DecorStore {

	/**
	 * @param string[] $images      Shopee ids.
	 * @param int[]    $attachments Files.
	 * @return array{0:array<string,array{key:string,style:string,kind:string,sources:int[],at:int}>,1:array<int,array{key:string,style:string,kind:string,sources:int[],at:int}>}
	 *         Those that were made here, by Shopee id and by file.
	 */
	public static function made( array $images, array $attachments ): array {
		global $wpdb;
		$table = Tables::name( 'decor' );
		$out   = [ [], [] ];
		foreach ( [
			[ 'image_id', '%s', Text::filled( array_map( 'strval', $images ) ) ],
			[ 'attachment_id', '%d', array_filter( array_map( 'intval', $attachments ) ) ],
		] as $side => [ $column, $type, $ids ] ) {
			foreach ( array_chunk( array_values( array_unique( $ids ) ), 200 ) as $part ) {
				$marks = Db::placeholders( $part, $type );
				$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$column} IN ({$marks}) ORDER BY id", $part ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders -- fixed names, placeholders are built dynamically.
				foreach ( (array) $rows as $row ) {
					$out[ $side ][ $row[ $column ] ] = [
						'key'     => (string) $row['made_key'],
						'style'   => (string) $row['style'],
						'kind'    => (string) $row['kind'],
						'sources' => array_map( 'intval', explode( ',', (string) $row['sources'] ) ),
						'at'      => (int) $row['made_at'],
					];
				}
			}
		}
		return $out;
	}

	/**
	 * This picture on Shopee, or this file, was made from that.
	 *
	 * @param array<string,mixed> $spec DecorRows::spec().
	 */
	public static function add( array $spec, string $image_id, int $attachment_id = 0 ): void {
		global $wpdb;
		$known = self::made( [ $image_id ], [ $attachment_id ] );
		$same  = $known[0][ $image_id ] ?? $known[1][ $attachment_id ] ?? null;
		if ( $same && $same['key'] === $spec['key'] ) {
			return;
		}
		$table = Tables::name( 'decor' );
		Db::check(
			$wpdb->insert(
				$table,
				[
					'image_id'      => $image_id,
					'attachment_id' => $attachment_id,
					'made_key'      => $spec['key'],
					'style'         => $spec['style'],
					'kind'          => $spec['kind'],
					'sources'       => implode( ',', $spec['sources'] ),
					'made_at'       => time(),
				]
			)
		);
	}

	/** A file made before that is the same picture, 0 = none that still exists. */
	public static function attachment( string $key ): int {
		global $wpdb;
		$table = Tables::name( 'decor' );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$table} WHERE made_key = %s AND attachment_id > 0 ORDER BY id DESC", $key ) );
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			if ( wp_attachment_is_image( $id ) && is_readable( (string) get_attached_file( $id ) ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * See through the frames: every decorated picture counts as the photo it was made from, on both sides. Pictures that
	 * have no partner by nature (three photos in one, the same photo once more without a frame) are named in "extras". A
	 * picture on Shopee that was sent as a decorated file of the website is that decorated picture.
	 *
	 * @param array<int|string,array<string,mixed>> $rows Each with shopee (ContentSync::shopee()) and products (WooCatalog::content()).
	 * @return array{0:array<int|string,array<string,mixed>>,1:array<string,int[]>} The rows, where both sides have decor (id =>
	 *         made()) and extras, and shopee has copies (id => file, only pictures without a frame) and inside; and ShopeeMedia::files().
	 */
	public static function recognise( array $rows ): array {
		$images = [];
		$own    = [];
		foreach ( $rows as $row ) {
			$images = array_merge( $images, array_map( 'strval', array_column( $row['shopee']['images'], 'image' ) ) );
			$own    = array_merge( $own, ...array_column( $row['products'], 'images' ) );
		}
		$files            = ShopeeMedia::files( $images );
		[ $there, $here ] = self::made( $images, $own );
		$sent             = array_diff_key( $files, $there );
		$known            = $sent ? self::made( [], array_merge( ...array_values( $sent ) ) )[1] : [];
		foreach ( $sent as $image => $ids ) {
			$made = array_intersect_key( $known, array_flip( $ids ) );
			if ( $made ) {
				$there[ $image ] = current( $made );
			}
		}
		$copies = [];
		foreach ( $rows as $row ) {
			foreach ( $row['products'] as $product ) {
				foreach ( array_filter( DecorPlan::stands( $here, $product['images'] ) ) as $id => $photo ) {
					$copies[ $photo ][ $id ] = (int) $id;
				}
			}
		}
		foreach ( $rows as &$row ) {
			$ids                     = array_map( 'strval', array_column( $row['shopee']['images'], 'image' ) );
			$row['shopee']['copies'] = [];
			$stands                  = DecorPlan::stands( $there, $ids );
			foreach ( $ids as $image ) {
				$known = $files[ $image ] ?? [];
				if ( isset( $there[ $image ] ) ) {
					$known = array_filter( [ $stands[ $image ] ] );
				} elseif ( $known ) {
					$row['shopee']['copies'][ $image ] = $known[0];
				}
				foreach ( $known as $id ) {
					$known = array_merge( $known, array_values( $copies[ $id ] ?? [] ) );
				}
				if ( $known ) {
					$files[ $image ] = array_values( array_unique( $known ) );
				}
			}
			$row['shopee']['decor']  = array_intersect_key( $there, array_flip( $ids ) );
			$row['shopee']['extras'] = DecorPlan::extras( $there, $ids, $files );
			$row['shopee']['inside'] = DecorPlan::inside( $row['shopee']['decor'] );
			foreach ( $row['products'] as &$product ) {
				$self = [];
				foreach ( $product['images'] as $id ) {
					$self[ $id ] = [ $id ];
				}
				$product['decor']  = array_intersect_key( $here, $self );
				$product['extras'] = DecorPlan::extras( $here, $product['images'], $self );
			}
			unset( $product );
		}
		unset( $row );
		return [ $rows, $files ];
	}

	/**
	 * A frame makes a picture look like another one; what it was made from is known, so its look must not say otherwise.
	 *
	 * @param array<int|string,array<string,mixed>> $looks PictureLooks::shopee() or woo().
	 * @param array<int|string,mixed>               ...$made Decorated pictures by the same id.
	 * @return array<int|string,array<string,mixed>>
	 */
	public static function mark( array $looks, array ...$made ): array {
		foreach ( $made as $some ) {
			foreach ( array_keys( $some ) as $id ) {
				if ( ! empty( $looks[ $id ] ) ) {
					$looks[ $id ]['made'] = true;
				}
			}
		}
		return $looks;
	}

	/**
	 * A decorated picture to use: the one that waits in the bucket, or a new one.
	 *
	 * @param array<string,mixed> $spec DecorRows::spec().
	 * @return string JPG.
	 * @throws SyncException When it is not there and cannot be drawn.
	 */
	public static function picture( array $spec ): string {
		if ( isset( $spec['ready'] ) ) {
			return ReadySet::bytes( $spec ); // Ảnh đã duyệt thì dùng đúng tệp đó, không bao giờ ghép ảnh khác thay vào.
		}
		$ready = ( new SetStore() )->get( $spec );
		return '' !== $ready ? $ready : self::compose( $spec );
	}

	/**
	 * Draw a decorated picture.
	 *
	 * @param array<string,mixed> $spec DecorRows::spec().
	 * @return string JPG.
	 * @throws SyncException When the style or a photo is gone.
	 */
	public static function compose( array $spec ): string {
		$frames = new Frames( ( new DecorConfig() )->own() );
		$line   = (string) ( $spec['for'] ?? '' );
		$frame  = $frames->kind( (string) $spec['style'], (string) $spec['kind'], $line );
		if ( ! $frame ) {
			throw new SyncException( 'mẫu trang trí này không còn. Chọn mẫu khác rồi đổi lại.' );
		}
		wp_raise_memory_limit( 'image' );
		$cuts   = new CutStore();
		$photos = [];
		foreach ( $spec['sources'] as $i => $id ) {
			$photos[] = array_merge( [ isset( $spec['cut'][ $i ] ) ? $cuts->bytes( (int) $id, (string) $spec['cut'][ $i ] ) : self::bytes( (int) $id ) ], DecorPlan::focus( $spec['focus'][ $i ] ?? [] ), array_filter( [ $spec['white'][ $i ] ?? null ] ) );
		}
		return Composer::draw( $frame, $frames->overlay( (string) $spec['style'], (string) $spec['kind'], $line ), $frames->icons( (string) $spec['style'] ), $photos, $spec['texts'], $spec['icons'] );
	}

	/**
	 * A finished cover of the shop with its words.
	 *
	 * @param array<string,mixed> $frame One of the kinds in Frames::covers().
	 * @param string[]            $words Two lines and a small one.
	 * @param int                 $width As wide as this place in the shop wants it, px, 0 = as drawn.
	 * @param int                 $bytes No heavier than this.
	 * @return string JPG.
	 * @throws SyncException When it cannot be made.
	 */
	public static function cover( array $frame, array $words, int $width = 0, int $bytes = Picture::MAX_BYTES ): string {
		$drawn = Composer::draw( $frame, Frames::folder() . '/' . $frame['file'] . '.webp', '', [], DecorPlan::words( $frame, [], '', $words )[0], [] );
		return Picture::sized( $drawn, $width, $bytes );
	}

	/**
	 * @throws SyncException When it cannot be read.
	 */
	private static function bytes( int $id ): string {
		$path  = Picture::source( $id );
		$bytes = '' !== $path && is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( '' === $bytes || ! Picture::info( $bytes ) ) {
			throw new SyncException( 'không đọc được ảnh gốc #' . $id . ' trong thư viện' );
		}
		return $bytes;
	}

	/**
	 * The decorated picture as a file of the media library, made once. Lighter than the one for Shopee, unless it was
	 * finished and approved as it is.
	 *
	 * @param array<string,mixed> $spec DecorRows::spec().
	 * @param string              $name File name without its ending.
	 * @return int Attachment id.
	 * @throws SyncException When it cannot be made.
	 */
	public static function file( array $spec, int $product_id, string $name, string $alt ): int {
		$known = self::attachment( (string) $spec['key'] );
		if ( $known ) {
			return $known;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$bytes = self::picture( $spec );
		$tmp   = wp_tempnam( 'opl-trang-tri' );
		file_put_contents( $tmp, isset( $spec['ready'] ) ? $bytes : Picture::lighter( $bytes ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary file.
		$id = ShopeeMedia::store_as_is( $tmp, $name . '.jpg', $product_id, $alt, 'không ghép được ảnh' );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		self::add( $spec, '', $id );
		return $id;
	}
}
