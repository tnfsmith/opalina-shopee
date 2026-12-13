<?php
/**
 * Minimal $wpdb stand-in backed by in-memory SQLite, for tests that need to
 * run the plugin's real SQL. Only the parts of wpdb the tested classes use.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Support;

final class SqliteWpdb {

	/** @var string */
	public $prefix = 'wp_';

	/** @var string */
	public $options = 'wp_options';

	/** @var string */
	public $last_error = '';

	/** @var \PDO */
	public $pdo;

	public function __construct() {
		$this->pdo = new \PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( \PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION );
		$this->pdo->setAttribute( \PDO::ATTR_STRINGIFY_FETCHES, true );
		$this->pdo->sqliteCreateFunction( 'FLOOR', static function ( $v ) {
			return (int) floor( (float) $v );
		}, 1 );
		$this->pdo->sqliteCreateFunction( 'FIELD', static function ( $needle, ...$list ) {
			$pos = array_search( $needle, $list, true );
			return false === $pos ? 0 : $pos + 1;
		} );
		$this->pdo->sqliteCreateFunction( 'GET_LOCK', static function () {
			return 1;
		} );
		$this->pdo->sqliteCreateFunction( 'RELEASE_LOCK', static function () {
			return 1;
		} );
	}

	/** Create tables (SQLite syntax). */
	public function exec( string $sql ): void {
		$this->pdo->exec( $sql );
	}

	/**
	 * @param mixed ...$args Values.
	 */
	public function prepare( string $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return (string) preg_replace_callback(
			'/%%|%d|%s|%f/',
			function ( $m ) use ( &$i, $args ) {
				if ( '%%' === $m[0] ) {
					return '%';
				}
				$value = $args[ $i++ ];
				if ( '%d' === $m[0] ) {
					return (string) (int) $value;
				}
				if ( '%f' === $m[0] ) {
					return (string) (float) $value;
				}
				return $this->pdo->quote( (string) $value );
			},
			$query
		);
	}

	/**
	 * @return int|false
	 */
	public function query( string $sql ) {
		$sql = self::translate( $sql );
		if ( preg_match( '/^\s*SELECT/i', $sql ) ) {
			return count( $this->pdo->query( $sql )->fetchAll() );
		}
		return $this->pdo->exec( $sql );
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function get_results( string $sql, $output = 'OBJECT' ): array {
		return $this->pdo->query( self::translate( $sql ) )->fetchAll( \PDO::FETCH_ASSOC );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function get_row( string $sql, $output = 'OBJECT' ): ?array {
		$row = $this->pdo->query( self::translate( $sql ) )->fetch( \PDO::FETCH_ASSOC );
		return false === $row ? null : $row;
	}

	/**
	 * @return mixed
	 */
	public function get_var( string $sql ) {
		$value = $this->pdo->query( self::translate( $sql ) )->fetchColumn();
		return false === $value ? null : $value;
	}

	/**
	 * @return array<int,mixed>
	 */
	public function get_col( string $sql ): array {
		return $this->pdo->query( self::translate( $sql ) )->fetchAll( \PDO::FETCH_COLUMN );
	}

	/**
	 * @param array<string,mixed> $data   Row.
	 * @param mixed               $format Ignored.
	 * @return int|false
	 */
	public function insert( string $table, array $data, $format = null ) {
		$cols  = implode( ', ', array_keys( $data ) );
		$marks = implode( ', ', array_fill( 0, count( $data ), '?' ) );
		$stmt  = $this->pdo->prepare( "INSERT INTO {$table} ({$cols}) VALUES ({$marks})" );
		return $stmt->execute( array_values( $data ) ) ? 1 : false;
	}

	/**
	 * @param array<string,mixed> $data  Values.
	 * @param array<string,mixed> $where Conditions.
	 * @return int|false
	 */
	public function update( string $table, array $data, array $where ) {
		$set  = implode( ', ', array_map( static fn( $c ) => "{$c} = ?", array_keys( $data ) ) );
		$cond = implode( ' AND ', array_map( static fn( $c ) => "{$c} = ?", array_keys( $where ) ) );
		$stmt = $this->pdo->prepare( "UPDATE {$table} SET {$set} WHERE {$cond}" );
		$stmt->execute( array_merge( array_values( $data ), array_values( $where ) ) );
		return $stmt->rowCount();
	}

	public function suppress_errors( bool $suppress = true ): bool {
		return false;
	}

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	private static function translate( string $sql ): string {
		return (string) preg_replace( '/^\s*INSERT IGNORE/i', 'INSERT OR IGNORE', $sql );
	}
}
