<?php
/**
 * Work of the "Ghép 2 sàn" page, one row per product and direction: the draft being prepared, what is wrong with it,
 * how far its creation got. Creation is resumed from here, so a run that stops halfway never creates a product twice.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Mapper\Field;

defined( 'ABSPATH' ) || exit;

final class DraftRepository {

	/** Shopee → Woo: source = item_id, target = mã sản phẩm Woo. */
	const TO_WOO = 'to_woo';

	/** Woo → Shopee: source = mã sản phẩm Woo, target = item_id. */
	const TO_SHOPEE = 'to_shopee';

	/** AI so hai bên của một sản phẩm đã ghép: source = item_id, target = mã sản phẩm Woo. */
	const AUDIT = 'audit';

	/** Làm cho ảnh, bài, video hai bên của một sản phẩm đã ghép giống nhau: source = item_id, target = mã sản phẩm Woo. */
	const SYNC = 'sync';

	/**
	 * Đổi ảnh của một sản phẩm sang mẫu trang trí khác: source = item_id, target = mã sản phẩm Woo. Sản phẩm chỉ đổi được
	 * trên website thì cả hai là mã sản phẩm Woo, xem web_only().
	 */
	const DECOR = 'decor';

	/**
	 * Đổi ảnh nhỏ của các phân loại: bài Shopee thì source = item_id, target = 0; sản phẩm website thì cả hai là mã sản phẩm
	 * Woo. Có trang riêng (Trang trí → Ảnh phân loại), không hiện ở tab Bản nháp.
	 */
	const OPTION = 'option';

	/** Ghi lên sản phẩm đang có ở cả hai sàn, khôi phục được. */
	const WRITES = [ self::SYNC, self::DECOR ];

	const DIRECTIONS = [
		self::TO_WOO    => 'Shopee → Woo',
		self::TO_SHOPEE => 'Woo → Shopee',
		self::AUDIT     => 'AI rà soát',
		self::SYNC      => 'Đồng bộ ảnh, bài',
		self::DECOR     => 'Trang trí ảnh',
		self::OPTION    => 'Ảnh phân loại',
	];

	const WAIT  = 'wait';
	const DRAFT = 'draft';
	const DONE  = 'done';
	const ERROR = 'error';

	const STATES = [
		self::WAIT  => [ 'Đang chạy', 'info' ],
		self::DRAFT => [ 'Chờ duyệt', 'warn' ],
		self::DONE  => [ 'Đã tạo', 'ok' ],
		self::ERROR => [ 'Lỗi', 'bad' ],
	];

	const PREPARE = 'prepare';
	const WRITE   = 'ai';
	const CREATE  = 'create';

	/**
	 * Queue a product. A finished or failed draft of the same product starts again; one whose product is being created
	 * is left alone.
	 *
	 * @param array<string,mixed> $data First data (choices of the user).
	 * @return int Draft id, 0 when it is busy.
	 */
	public function queue( int $shop_id, string $direction, int $source_id, string $title, array $data, int $user_id, int $target_id = 0 ): int {
		$old = $this->find( $shop_id, $direction, $source_id );
		if ( $old && ( self::CREATE === $old['task'] || self::started( $old['data'] ) ) ) {
			return 0;
		}
		if ( $old && ( self::OPTION === $direction || in_array( $direction, self::WRITES, true ) ) ) {
			$data += array_intersect_key( $old['data'], array_flip( [ 'history', 'before', 'mine' ] ) ); // Còn khôi phục được các lần ghi trước.
		}
		$now = time();
		Db::upsert(
			Tables::name( 'catalog_drafts' ),
			[
				'shop_id'    => $shop_id,
				'direction'  => $direction,
				'source_id'  => $source_id,
				'target_id'  => $target_id,
				'state'      => self::WAIT,
				'task'       => [
					self::AUDIT  => self::WRITE,
					self::DECOR  => self::CREATE, // Đã xem trước ở tab Trang trí.
					self::OPTION => self::CREATE,
				][ $direction ] ?? self::PREPARE,
				'next_at'    => 0,
				'title'      => $title,
				'data'       => Field::json( (object) $data ),
				'issues'     => '[]',
				'error'      => '',
				'user_id'    => $user_id,
				'created_at' => $now,
				'updated_at' => $now,
			],
			[ 'shop_id', 'direction', 'source_id' ]
		);
		$row = $this->find( $shop_id, $direction, $source_id );
		return $row ? (int) $row['id'] : 0;
	}

	/**
	 * The product may exist already on the other side, unfinished.
	 *
	 * @param array<string,mixed> $data Draft data.
	 */
	public static function started( array $data ): bool {
		$progress = $data['progress'] ?? [];
		return ! empty( $progress['product_id'] ) || ! empty( $progress['item_id'] ) || ! empty( $progress['adding_at'] );
	}

	/**
	 * It is about a product of the website alone: nothing on Shopee is read or written.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function web_only( array $draft ): bool {
		return in_array( $draft['direction'], [ self::DECOR, self::OPTION ], true ) && (int) $draft['source_id'] === (int) $draft['target_id'];
	}

	/**
	 * What to call it on the pages: the same product may have one draft for Shopee and one for the website alone.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function label( array $draft ): string {
		return ( self::DIRECTIONS[ $draft['direction'] ] ?? '' ) . ( self::web_only( $draft ) ? ', riêng website' : '' );
	}

	/**
	 * Which product a draft is about, on both platforms.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array{0:int,1:int} Shopee item_id, main Woo product; 0 = not there yet.
	 */
	public static function sides( array $draft ): array {
		$sides = [ self::web_only( $draft ) ? 0 : (int) $draft['source_id'], (int) $draft['target_id'] ];
		return self::TO_SHOPEE === $draft['direction'] ? array_reverse( $sides ) : $sides;
	}

	/**
	 * @return array<string,mixed>|null Row with data and issues decoded.
	 */
	public function get( int $shop_id, int $id ): ?array {
		global $wpdb;
		$table = Tables::name( 'catalog_drafts' );
		return self::decode( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND id = %d", $shop_id, $id ), ARRAY_A ) );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find( int $shop_id, string $direction, int $source_id ): ?array {
		global $wpdb;
		$table = Tables::name( 'catalog_drafts' );
		return self::decode( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND direction = %s AND source_id = %d", $shop_id, $direction, $source_id ), ARRAY_A ) );
	}

	/**
	 * Every draft without its data, newest first. Pictures of variations have a list of their own, options().
	 *
	 * @return array<int,array<string,mixed>> issues decoded.
	 */
	public function all( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'catalog_drafts' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, direction, source_id, target_id, state, task, title, issues, error, updated_at FROM {$table} WHERE shop_id = %d AND direction <> %s ORDER BY updated_at DESC, id DESC LIMIT 1000", $shop_id, self::OPTION ), ARRAY_A );
		$out   = [];
		foreach ( (array) $rows as $row ) {
			$row['issues'] = self::json( $row['issues'] );
			$out[]         = $row;
		}
		return $out;
	}

	/**
	 * The last change of the pictures of variations, with its data.
	 *
	 * @return array<int,array<string,mixed>> Listing or product => draft.
	 */
	public function options( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'catalog_drafts' );
		$out   = [];
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND direction = %s", $shop_id, self::OPTION ), ARRAY_A ) as $row ) {
			$row = self::decode( $row );
			if ( $row ) {
				$out[ (int) $row['source_id'] ] = $row;
			}
		}
		return $out;
	}

	/**
	 * all() leaves out the data, but the lists have to say what a finished write did: which platform, put back or not.
	 *
	 * @param array<int|string,array<string,mixed>> $drafts Rows of all(), only those that are shown.
	 * @return array<int|string,array<string,mixed>> The same with told (ContentSync::told()).
	 */
	public function with_told( array $drafts ): array {
		global $wpdb;
		$ids = [];
		foreach ( $drafts as $draft ) {
			if ( in_array( $draft['direction'], self::WRITES, true ) && self::DONE === $draft['state'] ) {
				$ids[] = (int) $draft['id'];
			}
		}
		if ( ! $ids ) {
			return $drafts;
		}
		$told  = [];
		$table = Tables::name( 'catalog_drafts' );
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, data FROM {$table} WHERE id IN ({$marks})", $ids ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$told[ (int) $row['id'] ] = ContentSync::told( self::json( $row['data'] ) );
		}
		foreach ( $drafts as $key => $draft ) {
			$drafts[ $key ]['told'] = $told[ (int) $draft['id'] ] ?? ContentSync::told( [] );
		}
		return $drafts;
	}

	/**
	 * The next draft with work to do, taken: whoever dies while working on it leaves the attempt counted, so a draft
	 * that kills the process every time is not tried forever.
	 *
	 * @return array<string,mixed>|null
	 */
	public function take( int $shop_id, int $now, int $retry_after, int $ai_retry_after = 0 ): ?array {
		global $wpdb;
		$table = Tables::name( 'catalog_drafts' );
		$row   = self::decode( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND task <> '' AND next_at <= %d ORDER BY next_at, id LIMIT 1", $shop_id, $now ), ARRAY_A ) );
		if ( ! $row ) {
			return null;
		}
		$row['data']['tries'] = (int) ( $row['data']['tries'] ?? 0 ) + 1;
		$wait                 = self::WRITE === $row['task'] ? max( $retry_after, $ai_retry_after ) : $retry_after;
		$this->save( (int) $row['id'], [ 'next_at' => $now + $wait ], $row['data'] );
		return $row;
	}

	/** Seconds until the next draft is due, null when nothing waits. */
	public function next_in( int $shop_id, int $now ): ?int {
		global $wpdb;
		$table = Tables::name( 'catalog_drafts' );
		$next  = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(next_at) FROM {$table} WHERE shop_id = %d AND task <> ''", $shop_id ) );
		return null === $next ? null : max( 0, (int) $next - $now );
	}

	/**
	 * @param array<string,int|string>                                    $columns Columns to change.
	 * @param array<string,mixed>|null                                    $data    New data.
	 * @param array<int,array{level:string,text:string}>|null $issues  New issues.
	 */
	public function save( int $id, array $columns, ?array $data = null, ?array $issues = null ): void {
		global $wpdb;
		if ( null !== $data ) {
			$columns['data'] = Field::json( (object) $data );
		}
		if ( null !== $issues ) {
			$columns['issues'] = Field::json( $issues );
		}
		$columns['updated_at'] = time();
		Db::check( $wpdb->update( Tables::name( 'catalog_drafts' ), $columns, [ 'id' => $id ] ) );
	}

	public function delete( int $shop_id, int $id ): void {
		global $wpdb;
		$table = Tables::name( 'catalog_drafts' );
		Db::check( $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE shop_id = %d AND id = %d", $shop_id, $id ) ) );
	}

	/**
	 * @param mixed $row Database row.
	 * @return array<string,mixed>|null
	 */
	private static function decode( $row ): ?array {
		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['data']   = self::json( $row['data'] );
		$row['issues'] = self::json( $row['issues'] );
		return $row;
	}

	/**
	 * @param mixed $value JSON.
	 * @return array<int|string,mixed>
	 */
	private static function json( $value ): array {
		$data = json_decode( (string) $value, true );
		return is_array( $data ) ? $data : [];
	}
}
