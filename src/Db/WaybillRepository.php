<?php
/**
 * Shipping labels of Shopee orders, kept for 30 days. A label shows the recipient's name, phone and address, so the
 * file is kept encrypted in the database (never as a file anyone could open by its address) and only people allowed
 * to see buyers may download it.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class WaybillRepository {

	/** Giữ phiếu bao nhiêu ngày; cũng là khoảng ngày đặt của các đơn được lấy phiếu. */
	const DAYS = 30;

	/** Trạng thái đơn đã hoặc sắp có mã vận đơn, Shopee còn cho in phiếu. */
	const PRINTABLE = [ 'READY_TO_SHIP', 'PROCESSED', 'RETRY_SHIP', 'SHIPPED' ];

	const WAIT     = 'wait';
	const CREATING = 'creating';
	const READY    = 'ready';
	const ERROR    = 'error';

	const STATUSES = [
		self::WAIT     => [ 'Chờ shop chuẩn bị hàng', 'muted' ],
		self::CREATING => [ 'Shopee đang tạo phiếu', 'info' ],
		self::READY    => [ 'Có phiếu', 'ok' ],
		self::ERROR    => [ 'Chưa lấy được', 'warn' ],
	];

	/** Lỗi chừng này lần thì thôi thử. */
	const MAX_TRIES = 5;

	/** Đơn chưa có mã vận đơn hoặc vừa lỗi thì bao lâu hỏi lại, giây. */
	const RECHECK = 1200;

	/** @var Vault */
	private $vault;

	public function __construct( ?Vault $vault = null ) {
		$this->vault = $vault ?? new Vault( 'opalina-shopee-waybills-v1', 'opl-wb-v1' );
	}

	/**
	 * Orders whose label is still to get: placed in the last DAYS days, in a status Shopee prints, and either never
	 * tried, or waiting for the shop, for Shopee, or after an error.
	 *
	 * @param string[] $skip Order numbers already tried in this run.
	 * @return array<int,array{order_sn:string,package_number:string,status:string,tracking_number:string,doc_type:string,tries:int}>
	 */
	public function queue( int $shop_id, int $now, int $limit, array $skip = [] ): array {
		global $wpdb;
		$o      = Tables::name( 'orders' );
		$w      = Tables::name( 'waybills' );
		$states = implode( ',', array_fill( 0, count( self::PRINTABLE ), '%s' ) );
		$not    = $skip ? ' AND o.order_sn NOT IN (' . implode( ',', array_fill( 0, count( $skip ), '%s' ) ) . ')' : '';
		$rows   = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- tên bảng cố định, chỗ trống đếm theo mảng.
				"SELECT o.order_sn, o.raw, w.status, w.package_number, w.tracking_number, w.doc_type, w.tries
				FROM {$o} o LEFT JOIN {$w} w ON w.shop_id = o.shop_id AND w.order_sn = o.order_sn
				WHERE o.shop_id = %d AND o.create_time >= %d AND o.order_status IN ({$states}){$not}
				AND ( w.id IS NULL OR ( w.status = %s AND w.checked_at <= %d ) OR ( w.status IN (%s, %s) AND w.checked_at <= %d AND w.tries < %d ) )
				ORDER BY o.create_time DESC LIMIT %d",
				array_merge(
					[ $shop_id, $now - self::DAYS * DAY_IN_SECONDS ],
					self::PRINTABLE,
					$skip,
					[ self::CREATING, $now - 60, self::WAIT, self::ERROR, $now - self::RECHECK, self::MAX_TRIES, $limit ]
				)
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out    = [];
		foreach ( (array) $rows as $row ) {
			$package = (string) ( $row['package_number'] ?? '' );
			if ( '' === $package && ! empty( $row['raw'] ) ) {
				$raw     = json_decode( (string) $row['raw'], true );
				$first   = is_array( $raw['package_list'][0] ?? null ) ? $raw['package_list'][0] : [];
				$package = is_scalar( $first['package_number'] ?? null ) ? (string) $first['package_number'] : '';
			}
			$out[] = [
				'order_sn'        => (string) $row['order_sn'],
				'package_number'  => $package,
				'status'          => (string) ( $row['status'] ?? '' ),
				'tracking_number' => (string) ( $row['tracking_number'] ?? '' ),
				'doc_type'        => (string) ( $row['doc_type'] ?? '' ),
				'tries'           => (int) ( $row['tries'] ?? 0 ),
			];
		}
		return $out;
	}

	/**
	 * Write how far an order's label got. Fields not given keep their value.
	 *
	 * @param array<string,mixed> $fields status, error, tracking_number, doc_type, package_number, tries.
	 */
	public function mark( int $shop_id, string $order_sn, array $fields, int $now ): void {
		global $wpdb;
		$w      = Tables::name( 'waybills' );
		$fields = array_intersect_key( $fields, array_flip( [ 'status', 'error', 'tracking_number', 'doc_type', 'package_number', 'tries' ] ) );
		if ( isset( $fields['error'] ) ) {
			$fields['error'] = mb_substr( (string) $fields['error'], 0, 250 );
		}
		$fields['checked_at'] = $now;
		$id                   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$w} WHERE shop_id = %d AND order_sn = %s", $shop_id, $order_sn ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- tên bảng cố định.
		if ( $id ) {
			$wpdb->update( $w, $fields, [ 'id' => $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		$wpdb->insert(
			$w,
			$fields + [
				'shop_id'  => $shop_id,
				'order_sn' => $order_sn,
			]
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Keep the label, encrypted, for DAYS days.
	 *
	 * @throws SyncException When it cannot be encrypted.
	 */
	public function keep( int $shop_id, string $order_sn, string $pdf, string $type, int $now ): void {
		global $wpdb;
		$this->mark(
			$shop_id,
			$order_sn,
			[
				'status'   => self::READY,
				'error'    => '',
				'doc_type' => $type,
			],
			$now
		);
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Tables::name( 'waybills' ),
			[
				'doc'        => $this->vault->seal( [ 'pdf' => base64_encode( $pdf ) ] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- tệp nhị phân trong JSON.
				'bytes'      => strlen( $pdf ),
				'fetched_at' => $now,
				'expires_at' => $now + self::DAYS * DAY_IN_SECONDS,
			],
			[
				'shop_id'  => $shop_id,
				'order_sn' => $order_sn,
			]
		);
	}

	/**
	 * The label as a PDF, '' when there is none or it has expired.
	 *
	 * @throws SyncException When it cannot be decrypted.
	 */
	public function file( int $shop_id, string $order_sn, int $now ): string {
		global $wpdb;
		$w   = Tables::name( 'waybills' );
		$doc = $wpdb->get_var( $wpdb->prepare( "SELECT doc FROM {$w} WHERE shop_id = %d AND order_sn = %s AND status = %s AND expires_at > %d", $shop_id, $order_sn, self::READY, $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- tên bảng cố định.
		if ( ! is_string( $doc ) || '' === $doc ) {
			return '';
		}
		$pdf = base64_decode( (string) ( $this->vault->unseal( $doc )['pdf'] ?? '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- tệp nhị phân trong JSON.
		return is_string( $pdf ) ? $pdf : '';
	}

	/**
	 * How far the label of each order got, without the file.
	 *
	 * @param string[] $order_sns Orders.
	 * @return array<string,array{status:string,error:string,tries:int,bytes:int,fetched_at:int,expires_at:int}>
	 */
	public function states( int $shop_id, array $order_sns ): array {
		global $wpdb;
		$order_sns = array_values(
			array_filter(
				array_map( 'strval', $order_sns ),
				static function ( string $sn ): bool {
					return '' !== $sn;
				}
			)
		);
		if ( ! $order_sns ) {
			return [];
		}
		$w    = Tables::name( 'waybills' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tên bảng cố định, chỗ trống đếm theo mảng.
				"SELECT order_sn, status, error, tries, bytes, fetched_at, expires_at FROM {$w} WHERE shop_id = %d AND order_sn IN (" . implode( ',', array_fill( 0, count( $order_sns ), '%s' ) ) . ')',
				array_merge( [ $shop_id ], $order_sns )
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['order_sn'] ] = [
				'status'     => (string) $row['status'],
				'error'      => (string) $row['error'],
				'tries'      => (int) $row['tries'],
				'bytes'      => (int) $row['bytes'],
				'fetched_at' => (int) $row['fetched_at'],
				'expires_at' => (int) $row['expires_at'],
			];
		}
		return $out;
	}

	/**
	 * Labels kept now, and how many bytes they take.
	 *
	 * @return array{count:int,bytes:int}
	 */
	public function totals( int $shop_id ): array {
		global $wpdb;
		$w   = Tables::name( 'waybills' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(bytes),0) AS b FROM {$w} WHERE shop_id = %d AND status = %s", $shop_id, self::READY ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- tên bảng cố định.
		return [
			'count' => (int) ( $row['n'] ?? 0 ),
			'bytes' => (int) ( $row['b'] ?? 0 ),
		];
	}

	/** Delete labels past their DAYS days, and old rows of orders that never got one. */
	public function purge( int $now ): int {
		global $wpdb;
		$w = Tables::name( 'waybills' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$w} WHERE ( status = %s AND expires_at <= %d ) OR ( status <> %s AND checked_at <= %d )", self::READY, $now, self::READY, $now - self::DAYS * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- tên bảng cố định.
	}
}
