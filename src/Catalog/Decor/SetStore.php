<?php
/**
 * Decorated pictures that wait ready-made in a private bucket of Cloudflare R2, and which of them are there. Everything
 * works without it: a picture that is not there, or not the right one, is drawn here as before.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Storage\R2;
use Opalina\ShopeeSync\Storage\R2Config;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class SetStore {

	/** Tên tệp trong kho theo loại ảnh. */
	const NAMES = [
		Frames::COVER  => 'dai-dien',
		Frames::PHOTO  => 'khung-mong',
		Frames::TRIO   => 'ghep-ba-goc',
		Frames::VIEW   => 'hinh-that',
		Frames::CLOSE  => 'can-canh',
		Frames::PAIR   => 'hai-goc',
		Frames::ANGLES => 'nhieu-goc',
		Frames::SPEC   => 'thong-so',
		Frames::SIZE   => 'bang-size',
		Frames::CHAIN  => 'do-dai-day',
		Frames::GIFT   => 'goi-qua',
		Frames::CARE   => 'bao-hanh',
		Frames::SHOP   => 'bia-shop',
		Frames::WIDE   => 'banner',
	];

	/** @var bool R2 did not answer: do not wait for it again and again while one page or job runs. */
	private static $down = false;

	/** @var R2|null */
	private $r2;

	public function __construct() {
		$this->r2 = ( new R2Config() )->client();
	}

	public function ready(): bool {
		return null !== $this->r2;
	}

	/**
	 * Place of a picture in a set: one frame around one photo.
	 *
	 * @param array<string,mixed> $spec DecorRows::spec().
	 */
	public static function slot( array $spec ): string {
		return $spec['kind'] . '-' . (int) $spec['sources'][0];
	}

	/**
	 * Name in the bucket, so that a set can also be found by hand: "san-pham/2001-nhan-moissanite/vong/dai-dien-15.jpg".
	 *
	 * @param array<string,mixed> $spec    DecorRows::spec().
	 * @param int                 $item_id Listing on Shopee, 0 = a banner of the shop.
	 * @param bool                $web     It is a product of the website instead.
	 */
	public static function path( array $spec, int $item_id, string $name, bool $web = false ): string {
		$name = rtrim( substr( sanitize_title( remove_accents( $name ) ), 0, 60 ), '-' );
		$name = (string) preg_replace( '/[^a-z0-9-]/', '', $name );
		$in   = $item_id ? ( $web ? 'website/' : 'san-pham/' ) . $item_id . ( '' !== $name ? '-' . $name : '' ) : 'gian-hang';
		return $in . '/' . sanitize_key( $spec['style'] ) . '/' . ( self::NAMES[ $spec['kind'] ] ?? 'anh' ) . '-' . (int) $spec['sources'][0] . '.jpg';
	}

	/**
	 * Put a picture into the bucket. A newer version of the same picture takes the place of the old one.
	 *
	 * @param array<string,mixed> $spec    DecorRows::spec().
	 * @param string              $bytes   JPG.
	 * @param int                 $item_id Listing on Shopee, 0 = a banner of the shop.
	 * @param bool                $web     It is a product of the website instead.
	 * @throws SyncException When it cannot be stored.
	 */
	public function put( array $spec, string $bytes, int $item_id, string $name, bool $web = false ): void {
		global $wpdb;
		if ( ! $this->r2 ) {
			throw new SyncException( 'Chưa nối với Cloudflare R2.' );
		}
		$table = Tables::name( 'decor_sets' );
		$slot  = self::slot( $spec );
		$path  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT path FROM {$table} WHERE style = %s AND item_id = %d AND slot = %s", $spec['style'], $item_id, $slot ) );
		$path  = '' !== $path ? $path : self::path( $spec, $item_id, $name, $web );
		$this->r2->put( $path, $bytes, 'image/jpeg' );
		Db::upsert(
			$table,
			[
				'style'     => $spec['style'],
				'item_id'   => $item_id,
				'slot'      => $slot,
				'made_key'  => $spec['key'],
				'hash'      => md5( $bytes ),
				'bytes'     => strlen( $bytes ),
				'path'      => $path,
				'stored_at' => time(),
			],
			[ 'style', 'item_id', 'slot' ]
		);
	}

	/**
	 * The ready-made picture. Never breaks the change it is needed for.
	 *
	 * @param array<string,mixed> $spec DecorRows::spec().
	 * @return string JPG, '' = it has to be drawn.
	 */
	public function get( array $spec ): string {
		global $wpdb;
		if ( ! $this->r2 || self::$down ) {
			return '';
		}
		$table = Tables::name( 'decor_sets' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE made_key = %s LIMIT 1", $spec['key'] ), ARRAY_A );
		if ( ! $row ) {
			return '';
		}
		$log = Plugin::instance()->logger();
		try {
			$bytes = $this->r2->get( (string) $row['path'] );
			if ( md5( $bytes ) === $row['hash'] && Picture::info( $bytes ) ) {
				return $bytes;
			}
			$why = 'tệp trong kho không còn đúng như lúc cất';
		} catch ( SyncException $e ) {
			$why = $e->getMessage();
			if ( $e->is_retryable() ) {
				self::$down = true;
				$log->warning( 'catalog', 'Không lấy được ảnh từ kho R2 nên ghép tại chỗ. ' . $why );
				return '';
			}
		}
		$wpdb->delete( $table, [ 'id' => (int) $row['id'] ] ); // Lần cất sau sẽ đưa lên lại.
		$log->warning( 'catalog', 'Không dùng được ' . $row['path'] . ' trong kho R2 nên ghép tại chỗ: ' . $why );
		return '';
	}

	public function link( string $path ): string {
		return $this->r2 ? $this->r2->link( $path ) : '';
	}

	/**
	 * What is in the bucket.
	 *
	 * @return array<string,array<int,array<string,array{key:string,path:string,bytes:int,at:int}>>> Style => listing or product (0 = banners) => slot.
	 */
	public static function all(): array {
		global $wpdb;
		$table = Tables::name( 'decor_sets' );
		$out   = [];
		foreach ( (array) $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed name.
			$out[ $row['style'] ][ (int) $row['item_id'] ][ $row['slot'] ] = [
				'key'   => (string) $row['made_key'],
				'path'  => (string) $row['path'],
				'bytes' => (int) $row['bytes'],
				'at'    => (int) $row['stored_at'],
			];
		}
		return $out;
	}

	/** Another bucket is empty, whatever was in the one before. */
	public static function forget(): void {
		global $wpdb;
		$table = Tables::name( 'decor_sets' );
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed name.
	}
}
