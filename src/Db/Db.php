<?php
/**
 * Small helpers over $wpdb: upserts with typed placeholders and error checks.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Db {

	/**
	 * INSERT ... ON DUPLICATE KEY UPDATE for one row. Values must be int, string or null.
	 *
	 * @param array<string,int|string|null> $row     Column => value.
	 * @param string[]                      $update  Columns to update on duplicate (default: all but keys).
	 * @param string[]                      $keys    Columns forming the unique key.
	 */
	public static function upsert( string $table, array $row, array $keys, array $update = [] ): void {
		global $wpdb;
		$columns      = array_keys( $row );
		$placeholders = [];
		$values       = [];
		foreach ( $row as $value ) {
			if ( null === $value ) {
				$placeholders[] = 'NULL';
				continue;
			}
			$placeholders[] = is_int( $value ) ? '%d' : '%s';
			$values[]       = $value;
		}
		$update   = $update ? $update : array_diff( $columns, $keys );
		$set      = array_map(
			static function ( $column ) {
				return "{$column} = VALUES({$column})";
			},
			$update
		);
		$sql      = "INSERT INTO {$table} (" . implode( ',', $columns ) . ') VALUES (' . implode( ',', $placeholders ) . ') ON DUPLICATE KEY UPDATE ' . implode( ',', $set );
		$prepared = $values ? $wpdb->prepare( $sql, $values ) : $sql; // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
		self::check( $wpdb->query( $prepared ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	}

	/**
	 * Multi-row INSERT for rows sharing the same columns.
	 *
	 * @param array<int,array<string,int|string|null>> $rows Rows.
	 */
	public static function insert_many( string $table, array $rows ): void {
		global $wpdb;
		if ( ! $rows ) {
			return;
		}
		$columns = array_keys( reset( $rows ) );
		foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			$groups = [];
			$values = [];
			foreach ( $chunk as $row ) {
				$placeholders = [];
				foreach ( $columns as $column ) {
					$value = $row[ $column ] ?? null;
					if ( null === $value ) {
						$placeholders[] = 'NULL';
						continue;
					}
					$placeholders[] = is_int( $value ) ? '%d' : '%s';
					$values[]       = $value;
				}
				$groups[] = '(' . implode( ',', $placeholders ) . ')';
			}
			$sql      = "INSERT INTO {$table} (" . implode( ',', $columns ) . ') VALUES ' . implode( ',', $groups );
			$prepared = $values ? $wpdb->prepare( $sql, $values ) : $sql; // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
			self::check( $wpdb->query( $prepared ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		}
	}

	/**
	 * "%s,%s,%s" for IN() lists.
	 *
	 * @param array<int,mixed> $values Values.
	 */
	public static function placeholders( array $values, string $type = '%s' ): string {
		return implode( ',', array_fill( 0, count( $values ), $type ) );
	}

	/**
	 * @param mixed $result $wpdb->query() result.
	 * @throws SyncException When the query failed.
	 */
	public static function check( $result ): void {
		global $wpdb;
		if ( false === $result ) {
			throw new SyncException( 'Lỗi CSDL: ' . ( $wpdb->last_error ? $wpdb->last_error : 'không rõ' ) );
		}
	}
}
