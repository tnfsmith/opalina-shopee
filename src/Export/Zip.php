<?php
/**
 * Minimal in-memory ZIP writer (deflate), enough to build .xlsx files without
 * depending on the zip extension.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Export;

defined( 'ABSPATH' ) || exit;

final class Zip {

	/** @var array<int,array{name:string,crc:int,csize:int,usize:int,offset:int,method:int}> */
	private $entries = [];

	/** @var string */
	private $data = '';

	/** @var int */
	private $dos_time;

	/** @var int */
	private $dos_date;

	public function __construct( ?int $timestamp = null ) {
		$t              = new \DateTimeImmutable( '@' . ( $timestamp ?? time() ) );
		$this->dos_time = ( (int) $t->format( 'G' ) << 11 ) | ( (int) $t->format( 'i' ) << 5 ) | intdiv( (int) $t->format( 's' ), 2 );
		$this->dos_date = ( ( max( 1980, (int) $t->format( 'Y' ) ) - 1980 ) << 9 ) | ( (int) $t->format( 'n' ) << 5 ) | (int) $t->format( 'j' );
	}

	public function add( string $name, string $content ): void {
		$stored = function_exists( 'gzdeflate' ) ? gzdeflate( $content, 6 ) : false;
		$method = 8;
		if ( false === $stored || strlen( $stored ) >= strlen( $content ) ) {
			$stored = $content;
			$method = 0;
		}
		$entry           = [
			'name'   => $name,
			'crc'    => crc32( $content ),
			'csize'  => strlen( $stored ),
			'usize'  => strlen( $content ),
			'offset' => strlen( $this->data ),
			'method' => $method,
		];
		$this->data     .= pack( 'VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $this->dos_time, $this->dos_date, $entry['crc'], $entry['csize'], $entry['usize'], strlen( $name ), 0 ) . $name . $stored;
		$this->entries[] = $entry;
	}

	public function finish(): string {
		$central = '';
		foreach ( $this->entries as $e ) {
			$central .= pack( 'VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $e['method'], $this->dos_time, $this->dos_date, $e['crc'], $e['csize'], $e['usize'], strlen( $e['name'] ), 0, 0, 0, 0, 0, $e['offset'] ) . $e['name'];
		}
		$count = count( $this->entries );
		return $this->data . $central . pack( 'VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen( $central ), strlen( $this->data ), 0 );
	}
}
