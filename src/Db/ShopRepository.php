<?php
/**
 * Shop info persistence.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Mapper\Field;

defined( 'ABSPATH' ) || exit;

final class ShopRepository {

	/**
	 * @param array<string,mixed> $info get_shop_info response.
	 */
	public function save( array $info, int $shop_id, string $env ): void {
		Db::upsert(
			Tables::name( 'shops' ),
			[
				'shop_id'     => $shop_id,
				'env'         => $env,
				'shop_name'   => Field::str( $info['shop_name'] ?? '', 255 ),
				'region'      => Field::str( $info['region'] ?? '', 8 ),
				'status'      => Field::str( $info['status'] ?? '', 32 ),
				'is_cb'       => Field::bool( $info['is_cb'] ?? false ),
				'auth_time'   => Field::ts( $info['auth_time'] ?? null ),
				'expire_time' => Field::ts( $info['expire_time'] ?? null ),
				'raw'         => Field::json( $info ),
				'synced_at'   => time(),
			],
			[ 'shop_id' ]
		);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function get( int $shop_id ): ?array {
		global $wpdb;
		$table = Tables::name( 'shops' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT shop_id, env, shop_name, region, status, is_cb, auth_time, expire_time, synced_at FROM {$table} WHERE shop_id = %d", $shop_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}
}
