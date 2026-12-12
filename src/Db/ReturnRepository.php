<?php
/**
 * Returns / refunds persistence.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Mapper\ReturnMapper;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class ReturnRepository {

	/** @var Logger */
	private $log;

	public function __construct( Logger $log ) {
		$this->log = $log;
	}

	/**
	 * @param array<int,array<string,mixed>> $returns Raw returns.
	 */
	public function save_returns( array $returns, int $shop_id ): int {
		$table = Tables::name( 'returns' );
		$saved = 0;
		$now   = time();
		foreach ( $returns as $raw ) {
			try {
				Db::upsert( $table, ReturnMapper::map( $raw, $shop_id, $now ), [ 'shop_id', 'return_sn' ] );
				++$saved;
			} catch ( SyncException $e ) {
				$this->log->warning( 'returns', $e->getMessage() );
			}
		}
		return $saved;
	}

	public function count( int $shop_id ): int {
		global $wpdb;
		$table = Tables::name( 'returns' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE shop_id = %d", $shop_id ) );
	}
}
