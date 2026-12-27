<?php
/**
 * What the owner chose on the page "Thêm, bớt phân loại trên Shopee", between looking at the plan and writing it, and
 * everything that page is about.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class VariationChoice {

	const LATER = 'later';
	const ADD   = 'add';
	const SKIP  = 'skip';

	const LABELS = [
		self::LATER => 'Để sau',
		self::ADD   => 'Thêm lên Shopee',
		self::SKIP  => 'Không bán trên Shopee',
	];

	/** Lựa chọn được giữ chừng này để xem trước, giây. */
	const KEEP = 3600;

	/**
	 * @return array{live:array<string,mixed>,products:array<int,array<string,mixed>>,offers:array<int,array<string,mixed>>,known:array<string,bool>}
	 *         live: VariationPlan::read(); products: the website products sold in this listing, the main one first; offers:
	 *         VariationPlan::offers(); known: SKU keys the website sells.
	 * @throws SyncException When Shopee does not return the product.
	 */
	public static function page( Context $ctx, Settings $settings, int $item_id ): array {
		$items    = ( new ShopeeCatalog() )->items( $ctx->shop_id );
		$products = ( new WooCatalog() )->products();
		$rule     = PriceRule::load( $settings );
		$live     = ( new VariationWriter( $ctx ) )->live( $item_id );
		$own      = [];
		foreach ( Matcher::rows( $items, $products, $rule ) as $row ) {
			if ( $row['item'] && $item_id === $row['item']['id'] ) {
				foreach ( $row['products'] as $id ) {
					$own[ $id ] = $products[ $id ];
				}
			}
		}
		$sold  = [];
		$known = [];
		unset( $items[ $item_id ] ); // Bài này thì theo số vừa đọc từ Shopee.
		$units = array_merge( array_values( $live['models'] ), ...array_values( array_column( $items, 'units' ) ) );
		foreach ( array_filter( array_column( $units, 'sku' ) ) as $sku ) {
			$sold[ WooStock::key( $sku ) ] = true;
		}
		foreach ( array_filter( array_column( array_merge( [], ...array_values( array_column( $products, 'units' ) ) ), 'sku' ) ) as $sku ) {
			$known[ WooStock::key( $sku ) ] = true;
		}
		return [
			'live'     => $live,
			'products' => $own,
			'offers'   => VariationPlan::offers( $live, $own, $sold, $rule ),
			'known'    => $known,
		];
	}

	/**
	 * The form, cleaned: only options and units this page has.
	 *
	 * @param array<string,mixed> $post Unslashed fields.
	 * @param array<string,mixed> $page page().
	 * @return array{stamp:string,gone:string[],units:array<int,array{do:string,name:string,price:int}>,link:bool}
	 */
	public static function read( array $post, array $page ): array {
		$gone = [];
		foreach ( $page['live']['tiers'] as $t => $tier ) {
			foreach ( array_keys( $tier['options'] ) as $o ) {
				if ( in_array( $t . ':' . $o, (array) ( $post['gone'] ?? [] ), true ) ) {
					$gone[] = $t . ':' . $o;
				}
			}
		}
		$units = [];
		foreach ( $page['offers'] as $offer ) {
			$typed = (array) ( $post['units'][ $offer['id'] ] ?? [] );
			$do    = is_string( $typed['do'] ?? null ) && isset( self::LABELS[ $typed['do'] ] ) ? $typed['do'] : self::LATER;
			$name  = is_string( $typed['name'] ?? null ) ? trim( sanitize_text_field( $typed['name'] ) ) : $offer['name'];
			$price = is_scalar( $typed['price'] ?? null ) ? preg_replace( '/\D/', '', (string) $typed['price'] ) : (string) $offer['price'];

			$units[ $offer['id'] ] = [
				'do'    => $do,
				'name'  => $name,
				'price' => (int) $price,
			];
		}
		return [
			'stamp' => (string) $page['live']['stamp'],
			'gone'  => $gone,
			'units' => $units,
			'link'  => ! empty( $post['link'] ),
		];
	}

	/**
	 * The variations to add, for VariationPlan::after() and VariationWriter::apply().
	 *
	 * @param array<string,mixed> $choice read().
	 * @param array<string,mixed> $page   page().
	 * @return array<int,array{id:int,name:string,sku:string,price:int,stock:int,photo:int}>
	 */
	public static function wanted( array $choice, array $page ): array {
		$out = [];
		foreach ( $page['offers'] as $offer ) {
			$unit = $choice['units'][ $offer['id'] ] ?? null;
			if ( ! $unit || self::ADD !== $unit['do'] ) {
				continue;
			}
			$photo = (int) get_post_thumbnail_id( $offer['id'] );
			$out[] = [
				'id'    => $offer['id'],
				'name'  => $unit['name'],
				'sku'   => $offer['sku'],
				'price' => $unit['price'],
				'stock' => (int) $offer['stock'],
				'photo' => $photo ? $photo : (int) get_post_thumbnail_id( $offer['owner'] ),
			];
		}
		return $out;
	}

	/**
	 * Remember which units are not for Shopee: they are no longer reported as missing.
	 *
	 * @param array<string,mixed> $choice read().
	 * @param array<string,mixed> $page   page().
	 * @return int Marks that changed.
	 */
	public static function mark( array $choice, array $page ): int {
		$changed = 0;
		foreach ( $page['offers'] as $offer ) {
			$skip = self::SKIP === ( $choice['units'][ $offer['id'] ]['do'] ?? '' );
			if ( $skip === $offer['skip'] ) {
				continue;
			}
			++$changed;
			if ( $skip ) {
				update_post_meta( $offer['id'], WooCatalog::SKIP_META, '1' );
			} else {
				delete_post_meta( $offer['id'], WooCatalog::SKIP_META );
			}
		}
		return $changed;
	}

	private static function key( int $item_id ): string {
		return 'opl_shopee_variations_' . get_current_user_id() . '_' . $item_id;
	}

	/**
	 * @param array<string,mixed> $choice read().
	 */
	public static function save( int $item_id, array $choice ): void {
		set_transient( self::key( $item_id ), $choice, self::KEEP );
	}

	/**
	 * @return array<string,mixed>|null null = nothing chosen, or too long ago.
	 */
	public static function get( int $item_id ): ?array {
		$choice = get_transient( self::key( $item_id ) );
		return is_array( $choice ) && isset( $choice['stamp'], $choice['gone'], $choice['units'] ) ? $choice : null;
	}

	public static function clear( int $item_id ): void {
		delete_transient( self::key( $item_id ) );
	}
}
