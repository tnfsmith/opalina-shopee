<?php
/**
 * A second copy of the photos and videos of the products, exactly as they were uploaded, in the private buckets. Only when
 * the owner asked for it. The files of the media library are read, never changed.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\ShopeeVideo;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Originals {

	/** Bản sao của một tệp trong Thư viện đang nằm ở đâu. */
	const META = '_opl_shopee_kept';

	/** Đã xem hết chưa, và tệp nào không cất được. */
	const OPTION = 'opl_shopee_r2_originals';

	const FOLDER = 'ban-goc';

	/** Lớn hơn thì máy chủ dễ hết bộ nhớ. Video Shopee nhận tối đa 30 MB. */
	const MAX_BYTES = 67108864;

	/** Look at everything again. */
	public static function restart(): void {
		update_option( self::OPTION, [], false );
	}

	/** Is it wanted, and is something left to do? */
	public static function waits( R2Stores $stores ): bool {
		return $stores->originals() && $stores->ready() && empty( self::state()['done'] );
	}

	/**
	 * @return array{done:bool,at:int,files:int,kept:int,failed:array<int,string>}
	 */
	public static function state(): array {
		$saved = get_option( self::OPTION, [] );
		$saved = is_array( $saved ) ? $saved : [];
		return [
			'done'   => ! empty( $saved['done'] ),
			'at'     => (int) ( $saved['at'] ?? 0 ),
			'files'  => (int) ( $saved['files'] ?? 0 ),
			'kept'   => (int) ( $saved['kept'] ?? 0 ),
			'failed' => array_filter( (array) ( $saved['failed'] ?? [] ), 'is_string' ),
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @return array<int,array{0:int,1:string}> Attachment => product it is filed under, and its name.
	 */
	private static function files( array $rows ): array {
		$out = [];
		foreach ( $rows as $row ) {
			foreach ( $row['products'] as $product ) {
				foreach ( array_merge( DecorRows::originals( $product ), ShopeeVideo::of_product( $product['id'] ) ) as $file ) {
					$out += [ $file => [ $product['id'], $product['name'] ] ];
				}
			}
		}
		return $out;
	}

	/** The file as it was uploaded: WordPress may show a smaller one. */
	private static function path( int $file ): string {
		$path = wp_attachment_is_image( $file ) ? Picture::source( $file ) : (string) get_attached_file( $file );
		return '' !== $path && is_readable( $path ) ? $path : '';
	}

	/** Which file it was: another one under the same id has to be kept too. */
	private static function stamp( string $path ): string {
		return wp_basename( $path ) . ':' . (int) filesize( $path );
	}

	/** Name in the bucket: "ban-goc/1524-nhan-moissanite/2117-nhan.jpg". */
	public static function name( int $product, string $title, int $file, string $path ): string {
		$clean = static function ( string $text ): string {
			return rtrim( substr( (string) preg_replace( '/[^a-z0-9-]/', '', sanitize_title( remove_accents( $text ) ) ), 0, 60 ), '-' );
		};
		$type  = strtolower( (string) preg_replace( '/[^A-Za-z0-9]/', '', pathinfo( $path, PATHINFO_EXTENSION ) ) );
		return self::FOLDER . '/' . rtrim( $product . '-' . $clean( $title ), '-' ) . '/' . rtrim( $file . '-' . $clean( pathinfo( $path, PATHINFO_FILENAME ) ), '-' ) . ( '' !== $type ? '.' . $type : '' );
	}

	/**
	 * Go on keeping copies.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @return bool Everything is there.
	 * @throws SyncException When a bucket does not answer.
	 */
	public static function run( R2Stores $stores, array $rows, int $deadline ): bool {
		$files  = self::files( $rows );
		$failed = [];
		$made   = 0;
		$kept   = 0;
		foreach ( $files as $file => [ $product, $title ] ) {
			$path  = self::path( $file );
			$saved = get_post_meta( $file, self::META, true );
			if ( '' === $path ) {
				$failed[ $file ] = 'không đọc được tệp.';
				continue;
			}
			if ( is_array( $saved ) && ( $saved['of'] ?? '' ) === self::stamp( $path ) && $stores->client( (string) ( $saved['in'] ?? '' ) ) ) {
				++$kept;
				continue;
			}
			if ( filesize( $path ) > self::MAX_BYTES ) {
				$failed[ $file ] = 'nặng ' . Money::bytes( (int) filesize( $path ) ) . ', mỗi tệp tối đa ' . Money::bytes( self::MAX_BYTES ) . '.';
				continue;
			}
			if ( $made && time() >= $deadline ) {
				return false;
			}
			$bytes = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$in    = $stores->pick( StoreFiles::bytes() );
			$name  = self::name( $product, $title, $file, $path );
			$r2    = $stores->client( $in );
			if ( ! $r2 ) {
				return true;
			}
			$r2->put( $name, $bytes, (string) get_post_mime_type( $file ) );
			StoreFiles::grown( $in, strlen( $bytes ) );
			update_post_meta(
				$file,
				self::META,
				wp_slash(
					[
						'of'    => self::stamp( $path ),
						'in'    => $in,
						'path'  => $name,
						'hash'  => md5( $bytes ),
						'bytes' => strlen( $bytes ),
						'at'    => time(),
					]
				)
			);
			++$made;
			++$kept;
		}
		update_option(
			self::OPTION,
			[
				'done'   => true,
				'at'     => time(),
				'files'  => count( $files ),
				'kept'   => $kept,
				'failed' => $failed,
			],
			false
		);
		return true;
	}
}
