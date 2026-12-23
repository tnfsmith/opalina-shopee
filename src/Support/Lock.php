<?php
/**
 * Cross-process lock. Uses MySQL GET_LOCK (released automatically if the
 * connection dies) and falls back to an atomic row in wp_options with a TTL
 * on databases without GET_LOCK (e.g. SQLite).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

defined( 'ABSPATH' ) || exit;

final class Lock {

	/** @var array<string,string> lock key => 'mysql'|'option' */
	private $held = [];

	/** @var string|null 'mysql' | 'option' once detected. */
	private static $mode = null;

	/** @var bool */
	private $shutdown_registered = false;

	/**
	 * @param string $name Logical lock name.
	 * @param int    $ttl  Seconds before an option lock is considered stale.
	 * @param int    $wait Seconds to wait for the lock.
	 */
	public function acquire( string $name, int $ttl = 300, int $wait = 0 ): bool {
		$key = $this->key( $name );
		if ( isset( $this->held[ $key ] ) ) {
			return false;
		}
		if ( ! $this->shutdown_registered ) {
			register_shutdown_function( [ $this, 'release_all' ] );
			$this->shutdown_registered = true;
		}
		$deadline = microtime( true ) + max( 0, $wait );
		do {
			$mode = $this->try_acquire( $key, $ttl );
			if ( null !== $mode ) {
				$this->held[ $key ] = $mode;
				return true;
			}
			if ( microtime( true ) >= $deadline ) {
				return false;
			}
			usleep( 500000 );
		} while ( true );
	}

	/** Does nobody hold it? With MySQL this is also true as soon as the process that held it is gone. */
	public function is_free( string $name ): bool {
		global $wpdb;
		$key = $this->key( $name );
		if ( isset( $this->held[ $key ] ) ) {
			return false;
		}
		if ( 'option' !== self::$mode ) {
			$suppress = $wpdb->suppress_errors( true );
			$result   = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $key ) );
			$wpdb->suppress_errors( $suppress );
			if ( '' !== $result ) {
				return '1' === $result;
			}
		}
		$until = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", '_opl_shopee_lock_' . $key ) );
		return '' === $until || (int) $until < time();
	}

	/**
	 * Is a lock held by this process certain to stay for so long while the database is not used? MySQL drops a quiet
	 * connection after wait_timeout, and its locks with it.
	 */
	public function outlasts( int $seconds ): bool {
		global $wpdb;
		if ( 'mysql' !== self::$mode ) {
			return true;
		}
		return (int) $wpdb->get_var( 'SELECT @@SESSION.wait_timeout' ) > $seconds;
	}

	public function release( string $name ): void {
		$this->release_key( $this->key( $name ) );
	}

	public function release_all(): void {
		foreach ( array_keys( $this->held ) as $key ) {
			$this->release_key( $key );
		}
	}

	private function try_acquire( string $key, int $ttl ): ?string {
		global $wpdb;
		if ( 'option' !== self::$mode ) {
			$suppress = $wpdb->suppress_errors( true );
			$result   = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) );
			$wpdb->suppress_errors( $suppress );
			if ( '1' === (string) $result ) {
				self::$mode = 'mysql';
				return 'mysql';
			}
			if ( '0' === (string) $result || 'mysql' === self::$mode ) {
				// Đang bị giữ (hoặc lỗi tạm thời trên MySQL vốn hỗ trợ GET_LOCK).
				self::$mode = 'mysql';
				return null;
			}
			// CSDL không hỗ trợ GET_LOCK (vd. SQLite): dùng khóa bằng wp_options.
			self::$mode = 'option';
		}
		return $this->acquire_option( $key, $ttl ) ? 'option' : null;
	}

	private function acquire_option( string $key, int $ttl ): bool {
		global $wpdb;
		$name     = '_opl_shopee_lock_' . $key;
		$now      = time();
		$expires  = (string) ( $now + max( 1, $ttl ) );
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $expires ) );
		if ( 1 === (int) $inserted ) {
			return true;
		}
		$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( '' !== $current && (int) $current < $now ) {
			$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $expires, $name, $current ) );
			return 1 === (int) $updated;
		}
		return false;
	}

	private function release_key( string $key ): void {
		global $wpdb;
		if ( ! isset( $this->held[ $key ] ) ) {
			return;
		}
		$mode = $this->held[ $key ];
		unset( $this->held[ $key ] );
		$suppress = $wpdb->suppress_errors( true );
		if ( 'mysql' === $mode ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		} else {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", '_opl_shopee_lock_' . $key ) );
		}
		$wpdb->suppress_errors( $suppress );
	}

	/** GET_LOCK names are server-wide: scope them to this site's database and prefix. */
	private function key( string $name ): string {
		global $wpdb;
		$db = defined( 'DB_NAME' ) ? DB_NAME : '';
		return 'oplss_' . substr( hash( 'sha256', $db . '|' . $wpdb->prefix . '|' . $name ), 0, 40 );
	}
}
