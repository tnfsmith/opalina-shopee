<?php
/**
 * Analyses of the ads and the advice in them, kept for good: what was proposed, what the owner did with it, and how the
 * numbers went afterwards.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdviceRepository {

	const FRESH     = 'new';
	const CHECKING  = 'checking';
	const APPLIED   = 'applied';
	const FAILED    = 'failed';
	const DISMISSED = 'dismissed';
	const DONE      = 'done';
	const UNDONE    = 'undone';
	const EXPIRED   = 'expired';

	/** Trạng thái => tên, màu nhãn. */
	const STATUSES = [
		self::FRESH     => [ 'Chờ quyết định', 'info' ],
		self::CHECKING  => [ 'Đang đối chiếu', 'warn' ],
		self::APPLIED   => [ 'Đã áp dụng', 'ok' ],
		self::FAILED    => [ 'Chưa áp dụng được', 'bad' ],
		self::DISMISSED => [ 'Đã bỏ qua', 'muted' ],
		self::DONE      => [ 'Đã làm', 'ok' ],
		self::UNDONE    => [ 'Đã trả về số cũ', 'muted' ],
		self::EXPIRED   => [ 'Hết hạn', 'muted' ],
	];

	/** Đề xuất để quá chừng này ngày thì số liệu đã khác. */
	const FRESH_DAYS = 3;

	/** So số của chừng này ngày trước và sau khi đổi. */
	const COMPARE_DAYS = 7;

	/**
	 * @param string              $source ai|agent|owner.
	 * @param array<string,mixed> $body   headline, summary, strategy, events, missing, rejected, coverage.
	 * @return int Its id.
	 */
	public function add_report( int $shop_id, string $source, string $author, array $body, int $now ): int {
		global $wpdb;
		Db::check(
			$wpdb->insert(
				Tables::name( 'ads_reports' ),
				[
					'shop_id'    => $shop_id,
					'created_at' => $now,
					'source'     => $source,
					'author'     => mb_substr( $author, 0, 150 ),
					'body'       => Field::json( $body ),
				]
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string,mixed> $body title, why, risk, check_days, old, new, evidence, warnings.
	 * @return int Its id.
	 */
	public function add( int $shop_id, int $report_id, string $action, int $campaign_id, int $item_id, array $body, int $now ): int {
		global $wpdb;
		Db::check(
			$wpdb->insert(
				Tables::name( 'ads_advice' ),
				[
					'shop_id'     => $shop_id,
					'report_id'   => $report_id,
					'created_at'  => $now,
					'action'      => $action,
					'campaign_id' => $campaign_id,
					'item_id'     => $item_id,
					'status'      => self::FRESH,
					'body'        => Field::json( $body ),
					'result'      => '',
				]
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string,mixed> $row Row of the database.
	 * @return array<string,mixed> With body as an array and numbers as numbers.
	 */
	private static function row( array $row ): array {
		foreach ( [ 'id', 'report_id', 'created_at', 'campaign_id', 'item_id', 'decided_by', 'decided_at' ] as $key ) {
			if ( isset( $row[ $key ] ) ) {
				$row[ $key ] = (int) $row[ $key ];
			}
		}
		$body        = json_decode( (string) ( $row['body'] ?? '' ), true );
		$row['body'] = is_array( $body ) ? $body : [];
		return $row;
	}

	/**
	 * @return array<int,array<string,mixed>> Newest first.
	 */
	public function reports( int $shop_id, int $limit = 1 ): array {
		global $wpdb;
		$table = Tables::name( 'ads_reports' );
		return array_map( [ self::class, 'row' ], (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d ORDER BY id DESC LIMIT %d", $shop_id, $limit ), ARRAY_A ) );
	}

	/** Id of the newest analysis, 0 = none yet. */
	public function latest_report( int $shop_id ): int {
		global $wpdb;
		$table = Tables::name( 'ads_reports' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM {$table} WHERE shop_id = %d", $shop_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * @param string[] $statuses Statuses.
	 * @return array<int,array<string,mixed>> Newest first.
	 */
	public function with_status( int $shop_id, array $statuses, int $limit = 50 ): array {
		global $wpdb;
		$table = Tables::name( 'ads_advice' );
		$in    = Db::placeholders( $statuses );
		return array_map( [ self::class, 'row' ], (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND status IN ({$in}) ORDER BY id DESC LIMIT %d", array_merge( [ $shop_id ], array_values( $statuses ), [ $limit ] ) ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find( int $shop_id, int $id ): ?array {
		global $wpdb;
		$table = Tables::name( 'ads_advice' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND id = %d", $shop_id, $id ), ARRAY_A );
		return is_array( $row ) ? self::row( $row ) : null;
	}

	/**
	 * @param string $result What happened, for the owner.
	 * @param int    $by     User who decided, 0 = keep the one there is.
	 */
	public function decide( int $id, string $status, string $result, int $by, int $now ): void {
		global $wpdb;
		$set = [
			'status' => $status,
			'result' => $result,
		];
		if ( $by ) {
			$set['decided_by'] = $by;
			$set['decided_at'] = $now;
		} elseif ( in_array( $status, [ self::DONE, self::EXPIRED ], true ) ) {
			$set['decided_at'] = $now; // Tự đóng thì không có người quyết định, nhưng vẫn có ngày.
		}
		Db::check( $wpdb->update( Tables::name( 'ads_advice' ), $set, [ 'id' => $id ] ) );
	}

	/**
	 * @param array<string,mixed> $body New body.
	 */
	public function rewrite( int $id, array $body, int $campaign_id ): void {
		global $wpdb;
		Db::check(
			$wpdb->update(
				Tables::name( 'ads_advice' ),
				[
					'body'        => Field::json( $body ),
					'campaign_id' => $campaign_id,
				],
				[ 'id' => $id ]
			)
		);
	}

	/**
	 * Advice nobody decided on: replaced by a newer analysis, or too old.
	 *
	 * @param int $before_report Reports before this one, 0 = only the old ones.
	 */
	public function expire( int $shop_id, int $before_report, int $now ): void {
		global $wpdb;
		$table = Tables::name( 'ads_advice' );
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s WHERE shop_id = %d AND status = %s AND (created_at < %d OR report_id < %d)", self::EXPIRED, $shop_id, self::FRESH, $now - self::FRESH_DAYS * DAY_IN_SECONDS, $before_report ) ) );
	}

	/**
	 * What was advised lately and how it went, for the next analysis.
	 *
	 * @return array<int,array<string,mixed>> Newest first.
	 */
	public function digest( int $shop_id, AdsRepository $ads, int $now, int $limit = 15 ): array {
		$out = [];
		foreach ( $this->with_status( $shop_id, [ self::APPLIED, self::DISMISSED, self::DONE, self::UNDONE, self::FAILED ], $limit ) as $row ) {
			$entry = [
				'day'         => Time::format( $row['decided_at'] ? $row['decided_at'] : $row['created_at'], 'Y-m-d' ),
				'action'      => (string) $row['action'],
				'campaign_id' => $row['campaign_id'],
				'title'       => (string) ( $row['body']['title'] ?? '' ),
				'decision'    => (string) $row['status'],
			];
			foreach ( [ 'old', 'new' ] as $side ) {
				if ( ! empty( $row['body'][ $side ] ) ) {
					$entry[ $side ] = $row['body'][ $side ];
				}
			}
			$went  = $this->outcome( $shop_id, $row, $ads, $now );
			$out[] = $went ? $entry + $went : $entry;
		}
		return $out;
	}

	/**
	 * The campaign in the week before the decision and the week after it.
	 *
	 * @param array<string,mixed> $advice Row.
	 * @return array{before:array<string,int|float|null>,after:array<string,int|float|null>,final:bool}|null null = too early, or
	 *         there is nothing to compare; final = Shopee has finished counting.
	 */
	public function outcome( int $shop_id, array $advice, AdsRepository $ads, int $now ): ?array {
		if ( ! $advice['campaign_id'] || ! $advice['decided_at'] || self::APPLIED !== $advice['status'] || AdviceGuard::CREATE === $advice['action'] ) {
			return null;
		}
		$day  = Time::format( $advice['decided_at'], 'Y-m-d' );
		$last = AdsMetrics::shift( $day, self::COMPARE_DAYS );
		if ( Time::format( $now, 'Y-m-d' ) <= $last ) {
			return null;
		}
		$side = static function ( string $from, string $to ) use ( $shop_id, $ads, $advice ): array {
			$sum = $ads->totals( $shop_id, $from, $to )[ $advice['campaign_id'] ] ?? [];
			$got = AdsMetrics::rates( $sum );
			return [
				'spent'  => (int) round( Money::major( $sum['expense'] ?? 0 ) ),
				'orders' => (int) ( $sum['orders'] ?? 0 ),
				'roas'   => null === $got['roas'] ? null : round( $got['roas'], 2 ),
			];
		};
		return [
			'before' => $side( AdsMetrics::shift( $day, -self::COMPARE_DAYS ), AdsMetrics::shift( $day, -1 ) ),
			'after'  => $side( AdsMetrics::shift( $day, 1 ), $last ),
			'final'  => AdsMetrics::shift( $last, AdsMetrics::OPEN_DAYS ) < Time::format( $now, 'Y-m-d' ),
		];
	}
}
