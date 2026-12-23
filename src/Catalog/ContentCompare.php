<?php
/**
 * Reads both sides of every product that is on both platforms, for ContentSync: from what was synced last and from
 * WooCommerce, without asking Shopee anything.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class ContentCompare {

	/** Dấu vân tay hai bên của lần gần nhất người quản trị làm cho khớp, theo mã sản phẩm Shopee. */
	const AGREED_META = '_opl_shopee_same';

	/** @var int */
	private $shop_id;

	/** @var PictureLooks */
	private $looks;

	/** @var array<int,array<string,mixed>>|null */
	private $rows;

	public function __construct( int $shop_id ) {
		$this->shop_id = $shop_id;
		$this->looks   = new PictureLooks();
	}

	/**
	 * @return array<int,array{item:array<string,mixed>,shopee:array<string,mixed>,products:array<int,array<string,mixed>>}>
	 *         item_id => Matcher item, ContentSync::shopee(), WooCatalog::content() of the linked products (main one first).
	 */
	public function rows(): array {
		if ( null !== $this->rows ) {
			return $this->rows;
		}
		$shopee = new ShopeeCatalog();
		$woo    = new WooCatalog();
		$bases  = $shopee->bases( $this->shop_id );
		$out    = [];
		foreach ( Matcher::rows( $shopee->items( $this->shop_id ), $woo->products() ) as $row ) {
			if ( ! $row['item'] || ! $row['product'] || ! isset( $bases[ $row['item']['id'] ] ) ) {
				continue;
			}
			$products = array_values( array_filter( array_map( [ $woo, 'content' ], $row['products'] ) ) );
			if ( $products ) {
				$out[ $row['item']['id'] ] = [
					'item'     => $row['item'],
					'shopee'   => ContentSync::shopee( $bases[ $row['item']['id'] ] ),
					'products' => $products,
				];
			}
		}
		$this->rows = $out;
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>> rows() with state (ContentSync::state()) and pairs (ContentSync::pairs()).
	 */
	public function states(): array {
		$rows    = $this->rows();
		$shopee  = [];
		$website = [];
		foreach ( $rows as $row ) {
			$shopee  = array_merge( $shopee, array_column( $row['shopee']['images'], 'image' ) );
			$website = array_merge( $website, ContentSync::attachments( $row['products'] ) );
		}
		$looks = $this->looks->shopee( $shopee );
		$own   = $this->looks->woo( $website );
		$files = ShopeeMedia::files( $shopee );
		foreach ( $rows as $id => &$row ) {
			$row['pairs'] = ContentSync::pairs( array_column( $row['shopee']['images'], 'image' ), ContentSync::attachments( $row['products'] ), $looks, $own, $files );
			$row['state'] = ContentSync::state( $row['shopee'], $row['products'], $looks, $own, $files, self::agreed( $row['products'][0]['id'], $id ) );
		}
		unset( $row );
		return $rows;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows states().
	 * @return array{total:int,ok:int,images:int,text:int,poor:int,video:int,wait:int} Number of products.
	 */
	public static function totals( array $rows ): array {
		$out = [ 'total' => count( $rows ) ] + array_fill_keys( [ 'ok', 'images', 'text', 'poor', 'video', 'wait' ], 0 );
		foreach ( $rows as $row ) {
			foreach ( [ 'ok', 'images', 'text', 'poor', 'video', 'wait' ] as $kind ) {
				$out[ $kind ] += self::is( $row['state'], $kind ) ? 1 : 0;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $state ContentSync::state().
	 * @param string              $kind  ok, todo, images, text, poor, video, wait.
	 */
	public static function is( array $state, string $kind ): bool {
		switch ( $kind ) {
			case 'ok':
				return $state['ok'];
			case 'todo':
				return ! $state['ok'];
			case 'images':
				return in_array( $state['images'], [ ContentSync::DIFFER, ContentSync::ORDER ], true );
			case 'text':
				return ContentSync::DIFFER === $state['text'];
			case 'poor':
				return $state['small'] + $state['tiny'] > 0;
			case 'video':
				return in_array( $state['video'], [ 'shopee', 'woo' ], true );
			case 'wait':
				return ContentSync::WAIT === $state['images'];
		}
		return true;
	}

	/**
	 * @return array{0:array<string,string>,1:int[]} Pictures of linked products nobody has looked at: image_id => address, attachments.
	 */
	private function unseen(): array {
		$urls    = [];
		$website = [];
		foreach ( $this->rows() as $row ) {
			$urls   += array_column( $row['shopee']['images'], 'url', 'image' );
			$website = array_merge( $website, ContentSync::attachments( $row['products'] ) );
		}
		$urls = array_diff_key( $urls, $this->looks->shopee( array_map( 'strval', array_keys( $urls ) ) ) );
		return [ $urls, array_values( array_diff( array_unique( $website ), array_keys( $this->looks->woo( $website ) ) ) ) ];
	}

	/** How many pictures have not been looked at yet. */
	public function pending(): int {
		return Picture::available() ? count( $this->unseen(), COUNT_RECURSIVE ) - 2 : 0;
	}

	/**
	 * Look at new pictures in the background.
	 *
	 * @return bool true when nothing is left.
	 */
	public function learn( int $deadline ): bool {
		[ $urls, $website ] = $this->unseen();
		return $this->looks->learn( $urls, $website, $deadline );
	}

	/**
	 * @return array<string,string> Prints both sides had when the owner made them the same, [] = never.
	 */
	public static function agreed( int $product_id, int $item_id ): array {
		$saved = get_post_meta( $product_id, self::AGREED_META, true );
		return is_array( $saved ) && is_array( $saved[ $item_id ] ?? null ) ? $saved[ $item_id ] : [];
	}

	/** One side was just made from the other one and the owner read it first: pictures and text agree as they are. */
	public static function created( int $shop_id, int $product_id, int $item_id ): void {
		$base = ( new ShopeeCatalog() )->bases( $shop_id, $item_id )[ $item_id ] ?? null;
		$woo  = $base ? ( new WooCatalog() )->content( $product_id ) : null;
		if ( $base && $woo ) {
			self::agree( $product_id, $item_id, array_intersect_key( ContentSync::prints( ContentSync::shopee( $base ), $woo ), array_flip( [ 'shopee_images', 'woo_images', 'shopee_text', 'woo_text' ] ) ) );
		}
	}

	/**
	 * @param array<string,string> $prints Prints of the parts that are the same now; [] = forget it.
	 */
	public static function agree( int $product_id, int $item_id, array $prints ): void {
		$saved             = get_post_meta( $product_id, self::AGREED_META, true );
		$saved             = is_array( $saved ) ? $saved : [];
		$saved[ $item_id ] = $prints ? $prints + ( is_array( $saved[ $item_id ] ?? null ) ? $saved[ $item_id ] : [] ) : [];
		update_post_meta( $product_id, self::AGREED_META, array_filter( $saved ) );
	}
}
