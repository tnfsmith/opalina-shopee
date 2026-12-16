<?php
/**
 * The shop's own bundle deals (get_bundle_deal_list), so reports can tell a shop combo from a Shopee one by
 * comparing escrow items[].activity_id. Kept in a non-autoloaded option per environment + shop, refreshed daily
 * by the shop-info job. When the app has no permission for the Bundle Deal API the error is kept and the call is
 * retried weekly; is_shop_deal() then answers null ("unknown").
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class BundleDeals {

	const PREFIX = 'opl_shopee_bundle_deals_';

	/** Làm mới mỗi ngày. */
	const REFRESH = DAY_IN_SECONDS;

	/** Lỗi tạm thời: thử lại sau 1 giờ. Lỗi khác (thường là app chưa có quyền API combo): sau 7 ngày. */
	const RETRY_TRANSIENT = HOUR_IN_SECONDS;
	const RETRY_DENIED    = 7 * DAY_IN_SECONDS;

	const MAX_PAGES = 20;

	public static function option( string $env, int $shop_id ): string {
		return self::PREFIX . preg_replace( '/[^a-z]/', '', $env ) . '_' . $shop_id;
	}

	/**
	 * @return array{synced_at:int,next_at:int,error:string,deals:array<int|string,mixed>} deals keyed by bundle_deal_id: name, start_time, end_time.
	 */
	public static function get( string $env, int $shop_id ): array {
		$saved = get_option( self::option( $env, $shop_id ), [] );
		$saved = is_array( $saved ) ? $saved : [];
		return [
			'synced_at' => (int) ( $saved['synced_at'] ?? 0 ),
			'next_at'   => (int) ( $saved['next_at'] ?? 0 ),
			'error'     => (string) ( $saved['error'] ?? '' ),
			'deals'     => is_array( $saved['deals'] ?? null ) ? $saved['deals'] : [],
		];
	}

	/**
	 * Is this escrow activity_id one of the shop's own bundle deals?
	 *
	 * @return bool|null null when the list has never been fetched.
	 */
	public static function is_shop_deal( string $env, int $shop_id, int $activity_id ): ?bool {
		$saved = self::get( $env, $shop_id );
		if ( ! $saved['synced_at'] ) {
			return null;
		}
		return isset( $saved['deals'][ $activity_id ] );
	}

	/**
	 * Fetch the list when it is due. Never throws: a failure is stored and retried later.
	 *
	 * @param int|null $now Unix time (tests).
	 */
	public static function refresh( Context $ctx, ?int $now = null ): void {
		$now   = $now ?? time();
		$saved = self::get( $ctx->env, $ctx->shop_id );
		if ( $saved['next_at'] > $now ) {
			return;
		}
		$deals = [];
		try {
			for ( $page = 1; $page <= self::MAX_PAGES; ++$page ) {
				$result = $ctx->api->bundle_deal_list( $page );
				$deals += self::parse( $result['deals'] );
				if ( ! $result['more'] || ! $result['deals'] ) {
					break;
				}
			}
		} catch ( SyncException $e ) {
			if ( '' === $saved['error'] ) {
				$ctx->log->warning( 'shop', 'Không lấy được danh sách combo khuyến mãi của shop: ' . $e->getMessage(), $e instanceof ApiException ? $e->context() : [] );
			}
			$saved['error']   = $e->getMessage();
			$saved['next_at'] = $now + ( $e->is_retryable() ? self::RETRY_TRANSIENT : self::RETRY_DENIED );
			update_option( self::option( $ctx->env, $ctx->shop_id ), $saved, false );
			return;
		}
		update_option(
			self::option( $ctx->env, $ctx->shop_id ),
			[
				'synced_at' => $now,
				'next_at'   => $now + self::REFRESH,
				'error'     => '',
				'deals'     => $deals,
			],
			false
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $list bundle_deal_list entries.
	 * @return array<int,array{name:string,start_time:int,end_time:int}> keyed by bundle_deal_id
	 */
	public static function parse( array $list ): array {
		$out = [];
		foreach ( $list as $row ) {
			$id = Field::id( $row['bundle_deal_id'] ?? null );
			if ( null === $id ) {
				continue;
			}
			$out[ $id ] = [
				'name'       => Field::str( $row['name'] ?? '', 255 ),
				'start_time' => (int) Field::ts( $row['start_time'] ?? null ),
				'end_time'   => (int) Field::ts( $row['end_time'] ?? null ),
			];
		}
		return $out;
	}
}
