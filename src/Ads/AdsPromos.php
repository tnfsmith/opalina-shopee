<?php
/**
 * Promotions the products take part in: Shopee's own programmes the shop joined, and the shop's discounts, flash sales
 * and vouchers. The API only tells what runs now or soon, so every promotion seen is kept: that history shows whether
 * ads were worth their money while Shopee was already bringing buyers.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class AdsPromos {

	const ITEM    = 'item';
	const FLASH   = 'flash';
	const VOUCHER = 'voucher';

	/** Số sản phẩm mỗi lần hỏi. */
	const BATCH = 50;

	/** Shop thường để giá giảm chạy quanh năm: khuyến mãi dài hơn chừng này ngày không tính là sự kiện. */
	const EVENT_DAYS = 31;

	/** Loại khuyến mãi của Shopee (bỏ dấu cách, chữ thường) => tên, có phải do sàn tổ chức không. */
	const KINDS = [
		'campaign'           => [ 'Chiến dịch của Shopee', true ],
		'flashsale'          => [ 'Flash Sale của Shopee', true ],
		'brandsale'          => [ 'Brand Sale của Shopee', true ],
		'platformstreaming'  => [ 'Giá livestream của Shopee', true ],
		'groupbuy'           => [ 'Mua chung', true ],
		'inshopflashsale'    => [ 'Flash Sale của shop', false ],
		'discountpromotions' => [ 'Giảm giá của shop', false ],
		'bundledeal'         => [ 'Combo khuyến mãi', false ],
		'addondiscount'      => [ 'Mua kèm giá giảm', false ],
		'giftwithpurchase'   => [ 'Mua tặng quà', false ],
		'wholesale'          => [ 'Giá mua nhiều', false ],
		'welcomepackage'     => [ 'Quà khách mới', false ],
		'exclusiveprice'     => [ 'Giá riêng', false ],
		'sellerstreaming'    => [ 'Giá livestream của shop', false ],
		'voucher'            => [ 'Mã giảm giá', false ],
		'deepdiscount'       => [ 'Giảm giá sâu (Deep Discount)', false ],
	];

	/** Loại chưa chắc do ai tổ chức: trang ghi "Chưa rõ" thay vì "Shop". */
	const UNSURE = [ 'deepdiscount' ];

	/** "In ShopFlash Sale" → "inshopflashsale". */
	public static function kind( string $type ): string {
		return (string) preg_replace( '/[^a-z]/', '', strtolower( $type ) );
	}

	/** Name of a kind for the owner. */
	public static function label( string $kind, bool $by_shopee = false ): string {
		if ( self::VOUCHER === $kind && $by_shopee ) {
			return 'Mã giảm giá của Shopee';
		}
		return self::KINDS[ $kind ][0] ?? ( '' !== $kind ? 'Khuyến mãi "' . $kind . '"' : 'Khuyến mãi' );
	}

	/**
	 * Put the rows of every variation together.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows of one item from get_item_promotion.
	 * @return array<string,array<string,mixed>> promo id => kind, by_shopee, name, price, start_at, end_at.
	 */
	public static function merge( array $rows ): array {
		$out = [];
		foreach ( $rows as $row ) {
			$id    = substr( (string) preg_replace( '/\D/', '', is_scalar( $row['promotion_id'] ?? null ) ? (string) $row['promotion_id'] : '' ), 0, 32 );
			$kind  = self::kind( is_scalar( $row['promotion_type'] ?? null ) ? (string) $row['promotion_type'] : '' );
			$start = (int) Field::ts( $row['start_time'] ?? null );
			$end   = (int) Field::ts( $row['end_time'] ?? null );
			if ( '' === $kind || ! $start ) {
				continue;
			}
			$price = Money::minor_or_null( $row['promotion_price_info'][0]['promotion_price'] ?? null );
			$key   = '' !== $id && '0' !== $id ? $id : $kind . $start;
			$old   = $out[ $key ] ?? null;

			$out[ $key ] = [
				'kind'      => substr( $kind, 0, 40 ),
				'by_shopee' => (int) ( self::KINDS[ $kind ][1] ?? false ),
				'name'      => '',
				'price'     => $old && null !== $old['price'] && ( null === $price || $old['price'] < $price ) ? $old['price'] : $price,
				'start_at'  => $old ? min( $old['start_at'], $start ) : $start,
				'end_at'    => $old ? max( $old['end_at'], $end ) : $end,
			];
		}
		return $out;
	}

	/**
	 * Read what runs now or soon for these products.
	 *
	 * @param int[] $item_ids Up to BATCH.
	 * @throws ApiException On API errors.
	 */
	public static function sync_items( Context $ctx, array $item_ids, int $now ): void {
		foreach ( $ctx->api->item_promotions( $item_ids ) as $item_id => $rows ) {
			foreach ( self::merge( $rows ) as $id => $promo ) {
				self::save( $ctx->shop_id, self::ITEM, (string) $id, $item_id, $promo, $now );
			}
		}
	}

	/**
	 * Flash sales of the shop itself.
	 *
	 * @throws ApiException On API errors.
	 */
	public static function sync_flash_sales( Context $ctx, int $now ): void {
		foreach ( $ctx->api->flash_sales() as $sale ) {
			$id = preg_replace( '/\D/', '', is_scalar( $sale['flash_sale_id'] ?? null ) ? (string) $sale['flash_sale_id'] : '' );
			if ( ! $id || 1 !== (int) ( $sale['status'] ?? 0 ) || ! (int) ( $sale['enabled_item_count'] ?? 0 ) ) {
				continue;
			}
			foreach ( $ctx->api->flash_sale_items( $id ) as $item_id ) {
				self::save(
					$ctx->shop_id,
					self::FLASH,
					$id,
					$item_id,
					[
						'kind'      => 'inshopflashsale',
						'by_shopee' => 0,
						'name'      => '',
						'price'     => null,
						'start_at'  => (int) Field::ts( $sale['start_time'] ?? null ),
						'end_at'    => (int) Field::ts( $sale['end_time'] ?? null ),
					],
					$now
				);
			}
		}
	}

	/**
	 * Vouchers, the shop's own and the ones Shopee made.
	 *
	 * @throws ApiException On API errors.
	 */
	public static function sync_vouchers( Context $ctx, int $now ): void {
		foreach ( $ctx->api->vouchers() as $voucher ) {
			$id = preg_replace( '/\D/', '', is_scalar( $voucher['voucher_id'] ?? null ) ? (string) $voucher['voucher_id'] : '' );
			if ( ! $id ) {
				continue;
			}
			// Mã đang nằm trong một chiến dịch của sàn và được duyệt thì tính là của sàn.
			$by_shopee = ! empty( $voucher['is_admin'] ) || 2 === (int) ( $voucher['cmt_voucher_status'] ?? 0 );
			self::save(
				$ctx->shop_id,
				self::VOUCHER,
				$id,
				0,
				[
					'kind'      => self::VOUCHER,
					'by_shopee' => (int) $by_shopee,
					'name'      => Field::str( $voucher['voucher_name'] ?? '', 255 ),
					'price'     => null,
					'start_at'  => (int) Field::ts( $voucher['start_time'] ?? null ),
					'end_at'    => (int) Field::ts( $voucher['end_time'] ?? null ),
				],
				$now
			);
		}
	}

	/**
	 * @param array<string,mixed> $promo kind, by_shopee, name, price, start_at, end_at.
	 */
	private static function save( int $shop_id, string $source, string $promo_id, int $item_id, array $promo, int $now ): void {
		global $wpdb;
		$table = Tables::name( 'ads_promos' );
		$first = (int) $wpdb->get_var( $wpdb->prepare( "SELECT first_at FROM {$table} WHERE shop_id = %d AND source = %s AND promo_id = %s AND item_id = %d", $shop_id, $source, $promo_id, $item_id ) );
		Db::upsert(
			$table,
			[
				'shop_id'  => $shop_id,
				'source'   => $source,
				'promo_id' => $promo_id,
				'item_id'  => $item_id,
				'first_at' => $first ? $first : $now,
				'seen_at'  => $now,
			] + $promo,
			[ 'shop_id', 'source', 'promo_id', 'item_id' ]
		);
	}

	/**
	 * Promotions that touch a period, the ones that end first in front.
	 *
	 * @return array<int,array{source:string,promo_id:string,item_id:int,kind:string,by_shopee:bool,name:string,price:?int,start_at:int,end_at:int}>
	 */
	public static function between( int $shop_id, int $from, int $to ): array {
		global $wpdb;
		$table = Tables::name( 'ads_promos' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT source, promo_id, item_id, kind, by_shopee, name, price, start_at, end_at FROM {$table} WHERE shop_id = %d AND end_at >= %d AND start_at <= %d ORDER BY end_at, start_at, promo_id, item_id", $shop_id, $from, $to ), ARRAY_A );
		$out   = [];
		foreach ( (array) $rows as $row ) {
			$out[] = [
				'source'    => (string) $row['source'],
				'promo_id'  => (string) $row['promo_id'],
				'item_id'   => (int) $row['item_id'],
				'kind'      => (string) $row['kind'],
				'by_shopee' => (bool) (int) $row['by_shopee'],
				'name'      => (string) $row['name'],
				'price'     => null === $row['price'] ? null : (int) $row['price'],
				'start_at'  => (int) $row['start_at'],
				'end_at'    => (int) $row['end_at'],
			];
		}
		return $out;
	}

	/**
	 * Days on which a product was in a programme of Shopee.
	 *
	 * @param array<int,array<string,mixed>> $promos between().
	 * @param callable                       $day    fn( int timestamp ): string Y-m-d at the shop.
	 * @return array<int,array<string,bool>> item_id => Y-m-d => true.
	 */
	public static function shopee_days( array $promos, callable $day, int $now ): array {
		$out = [];
		foreach ( $promos as $promo ) {
			if ( ! $promo['by_shopee'] || ! $promo['item_id'] || $promo['end_at'] - $promo['start_at'] > self::EVENT_DAYS * DAY_IN_SECONDS ) {
				continue;
			}
			$last = $day( min( $promo['end_at'], $now ) );
			for ( $d = $day( $promo['start_at'] ), $i = 0; $d <= $last && $i <= self::EVENT_DAYS; $d = AdsMetrics::shift( $d, 1 ), $i++ ) {
				$out[ $promo['item_id'] ][ $d ] = true;
			}
		}
		return $out;
	}
}
