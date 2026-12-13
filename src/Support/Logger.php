<?php
/**
 * Sync log stored in {prefix}opl_shopee_log. Never stores secrets: context keys
 * that look like tokens/keys are redacted.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

use Opalina\ShopeeSync\Db\Tables;

defined( 'ABSPATH' ) || exit;

final class Logger {

	const LEVELS = [ 'info', 'warning', 'error' ];

	/**
	 * @param array<string,mixed> $context Extra data.
	 */
	public function info( string $channel, string $message, array $context = [] ): void {
		$this->log( 'info', $channel, $message, $context );
	}

	/**
	 * @param array<string,mixed> $context Extra data.
	 */
	public function warning( string $channel, string $message, array $context = [] ): void {
		$this->log( 'warning', $channel, $message, $context );
	}

	/**
	 * @param array<string,mixed> $context Extra data.
	 */
	public function error( string $channel, string $message, array $context = [] ): void {
		$this->log( 'error', $channel, $message, $context );
	}

	/**
	 * @param array<string,mixed> $context Extra data.
	 */
	public function log( string $level, string $channel, string $message, array $context = [] ): void {
		global $wpdb;
		$level    = in_array( $level, self::LEVELS, true ) ? $level : 'info';
		$context  = self::redact( $context );
		$row      = [
			'created_at' => time(),
			'level'      => $level,
			'channel'    => substr( $channel, 0, 40 ),
			'message'    => self::cut( $message, 2000 ),
			'context'    => $context ? wp_json_encode( $context ) : null,
		];
		$suppress = $wpdb->suppress_errors( true );
		$ok       = $wpdb->insert( Tables::name( 'log' ), $row, [ '%d', '%s', '%s', '%s', '%s' ] );
		$wpdb->suppress_errors( $suppress );
		if ( false === $ok ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- fallback when the log table is unavailable.
			error_log( '[opalina-shopee-sync] ' . $level . ' ' . $channel . ': ' . $message );
		}
	}

	/**
	 * @param array<mixed> $context Context.
	 * @return array<mixed>
	 */
	public static function redact( array $context ): array {
		foreach ( $context as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/token|partner_key|secret|password|authorization|sign$/i', $key ) ) {
				$context[ $key ] = '***';
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = self::redact( $value );
			}
		}
		return $context;
	}

	public function prune( int $days ): int {
		global $wpdb;
		$table = Tables::name( 'log' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %d", time() - $days * DAY_IN_SECONDS ) );
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function recent( int $limit = 200, string $level = '' ): array {
		global $wpdb;
		$table = Tables::name( 'log' );
		if ( in_array( $level, self::LEVELS, true ) ) {
			$sql = $wpdb->prepare( "SELECT * FROM {$table} WHERE level = %s ORDER BY id DESC LIMIT %d", $level, $limit );
		} else {
			$sql = $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit );
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		return is_array( $rows ) ? $rows : [];
	}

	public function count_since( int $since, string $level = 'error' ): int {
		global $wpdb;
		$table = Tables::name( 'log' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE level = %s AND created_at >= %d", $level, $since ) );
	}

	public function clear(): void {
		global $wpdb;
		$table = Tables::name( 'log' );
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no user input.
	}

	private static function cut( string $text, int $max ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
