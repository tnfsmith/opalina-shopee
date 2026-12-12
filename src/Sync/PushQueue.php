<?php
/**
 * Orders announced by Shopee push (order status / tracking number), stored as
 * one row per order so duplicates collapse. Written with plain SQL so a
 * persistent object cache can never hide a row.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

defined( 'ABSPATH' ) || exit;

final class PushQueue {

	const PREFIX = 'opl_shopee_pq_';

	/** Trần an toàn: vượt quá thì bỏ qua, đồng bộ định kỳ vẫn bắt kịp. */
	const MAX = 5000;

	const BATCH = 50;

	/** @var Context */
	private $ctx;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	public static function add( string $order_sn, int $code ): bool {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $order_sn ) || self::size() >= self::MAX ) {
			return false;
		}
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				self::PREFIX . md5( $order_sn ),
				wp_json_encode(
					[
						'sn'   => $order_sn,
						'code' => $code,
						'at'   => time(),
					]
				)
			)
		);
		return true;
	}

	public static function size(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
	}

	public static function clear(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
	}

	/**
	 * @return bool true when the queue is empty.
	 */
	public function process( int $deadline ): bool {
		global $wpdb;
		while ( time() < $deadline ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id LIMIT %d",
					$wpdb->esc_like( self::PREFIX ) . '%',
					self::BATCH
				),
				ARRAY_A
			);
			if ( ! $rows ) {
				return true;
			}
			$sns   = [];
			$names = [];
			foreach ( (array) $rows as $row ) {
				$names[] = (string) $row['option_name'];
				$item    = json_decode( (string) $row['option_value'], true );
				if ( is_array( $item ) && is_string( $item['sn'] ?? null ) ) {
					$sns[] = $item['sn'];
				}
			}
			// Nhận việc trước khi gọi API: push mới cho cùng đơn trong lúc xử lý sẽ được giữ lại.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name IN (" . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					$names
				)
			);
			try {
				( new OrderSync( $this->ctx ) )->refresh( $sns );
			} catch ( \Throwable $e ) {
				foreach ( $sns as $sn ) {
					self::add( $sn, 0 );
				}
				throw $e;
			}
		}
		return false;
	}
}
