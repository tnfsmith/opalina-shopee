<?php
/**
 * Reads both sides of every product that is on both platforms, for ContentSync: from what was synced last and from
 * WooCommerce, without asking Shopee anything.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Catalog\Decor\DecorStore;

defined( 'ABSPATH' ) || exit;

final class ContentCompare {

	/** Dấu vân tay hai bên của lần gần nhất người quản trị làm cho khớp, theo mã sản phẩm Shopee. */
	const AGREED_META = '_opl_shopee_same';

	/** Loại chênh lệch đếm được, xem is(). */
	const KINDS = [ 'ok', 'images', 'odd', 'wide', 'text', 'poor', 'video', 'wait' ];

	/** @var int */
	private $shop_id;

	/** @var PictureLooks */
	private $looks;

	/** @var array<int,array<string,mixed>>|null */
	private $rows;

	/** @var array<string,int[]> Files known to be a picture on Shopee, read by rows(). */
	private $files = [];

	/** @var int[] Products only the website has, read by rows(). */
	private $single = [];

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
		$all    = $woo->products();
		$out    = [];
		$linked = [];
		foreach ( Matcher::rows( $shopee->items( $this->shop_id ), $all ) as $row ) {
			if ( ! $row['item'] || ! $row['product'] || ! isset( $bases[ $row['item']['id'] ] ) ) {
				continue;
			}
			$products = array_values( array_filter( array_map( [ $woo, 'content' ], $row['products'] ) ) );
			if ( $products ) {
				$linked                   += array_flip( $row['products'] );
				$out[ $row['item']['id'] ] = [
					'item'     => $row['item'],
					'shopee'   => ContentSync::shopee( $bases[ $row['item']['id'] ], Kinds::missing( $row['item']['units'], array_intersect_key( $all, array_flip( $row['products'] ) ) ) ),
					'products' => $products,
				];
			}
		}
		$this->single                 = array_keys( array_diff_key( $all, $linked ) );
		[ $this->rows, $this->files ] = DecorStore::recognise( $out );
		return $this->rows;
	}

	/**
	 * What is remembered of the pictures of all rows.
	 *
	 * @return array{0:array<string,array<string,mixed>>,1:array<int,array<string,mixed>>} PictureLooks::shopee() and woo().
	 */
	private function seen(): array {
		$shopee  = [];
		$website = [];
		foreach ( $this->rows() as $row ) {
			$shopee  = array_merge( $shopee, array_column( $row['shopee']['images'], 'image' ) );
			$website = array_merge( $website, ContentSync::attachments( $row['products'] ) );
		}
		return [ $this->looks->shopee( $shopee ), $this->looks->woo( $website ) ];
	}

	/**
	 * Every picture of Shopee with every file of the website.
	 *
	 * @param array<int|string,array<string,mixed>> $looks PictureLooks::shopee().
	 * @param array<int|string,array<string,mixed>> $own   PictureLooks::woo().
	 * @return array<int,array{0:array<string,mixed>,1:array<string,mixed>}> Those that could be read.
	 */
	public static function couples( array $looks, array $own ): array {
		$out = [];
		foreach ( array_filter( $looks ) as $a ) {
			foreach ( array_filter( $own ) as $b ) {
				$out[] = [ $a, $b ];
			}
		}
		return $out;
	}

	/**
	 * @param array<string,array<string,mixed>> $looks PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own   PictureLooks::woo().
	 * @return array<int,array<int,array{0:array<string,mixed>,1:array<string,mixed>}>> item_id => couples(), remembered ones ready.
	 */
	private function meet( array $looks, array $own ): array {
		$out = [];
		foreach ( $this->rows() as $id => $row ) {
			$out[ $id ] = self::couples( array_intersect_key( $looks, array_flip( array_column( $row['shopee']['images'], 'image' ) ) ), array_intersect_key( $own, array_flip( ContentSync::attachments( $row['products'] ) ) ) );
		}
		$this->looks->recall( array_merge( [], ...array_values( $out ) ) );
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>> rows() with state (ContentSync::state()), pairs (ContentSync::pairs()) and framed
	 *         (ContentSync::framed()).
	 */
	public function states(): array {
		$rows            = $this->rows();
		[ $looks, $own ] = $this->seen();
		$this->meet( $looks, $own );
		$files = $this->files;
		$match = [ $this->looks, 'same' ];
		$looks = DecorStore::mark( $looks, ...array_column( array_column( $rows, 'shopee' ), 'decor' ) );
		$own   = DecorStore::mark( $own, ...array_column( array_merge( [], ...array_column( $rows, 'products' ) ), 'decor' ) );
		foreach ( $rows as $id => &$row ) {
			$row['pairs']  = ContentSync::pairs( array_diff( array_column( $row['shopee']['images'], 'image' ), $row['shopee']['extras'] ), ContentSync::attachments( $row['products'] ), $looks, $own, $files, $match );
			$row['framed'] = ContentSync::framed( $row['pairs'], $looks, $own, $files, $match );
			$row['state']  = ContentSync::state( $row['shopee'], $row['products'], $looks, $own, $files, $match, self::agreed( $row['products'][0]['id'], $id ) );
		}
		unset( $row );
		return $rows;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows states().
	 * @return array{total:int,ok:int,images:int,odd:int,wide:int,text:int,poor:int,video:int,wait:int} Number of products.
	 */
	public static function totals( array $rows ): array {
		$out = [ 'total' => count( $rows ) ] + array_fill_keys( self::KINDS, 0 );
		foreach ( $rows as $row ) {
			foreach ( self::KINDS as $kind ) {
				$out[ $kind ] += self::is( $row['state'], $kind ) ? 1 : 0;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $state ContentSync::state().
	 * @param string              $kind  todo or one of KINDS.
	 */
	public static function is( array $state, string $kind ): bool {
		switch ( $kind ) {
			case 'ok':
				return $state['ok'];
			case 'todo':
				return ! $state['ok'];
			case 'images':
				return in_array( $state['images'], [ ContentSync::DIFFER, ContentSync::ORDER, ContentSync::FRAME ], true );
			case 'odd':
				return ContentSync::ODD === $state['images'];
			case 'wide':
				return ContentSync::WIDE === $state['images'];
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
	 * @return array{0:array<string,string>,1:int[]} Pictures nobody has looked at: image_id => address, attachments. Also those
	 *         of products only the website has, which can be decorated too.
	 */
	private function unseen(): array {
		$urls    = [];
		$website = [];
		foreach ( $this->rows() as $row ) {
			$urls   += array_column( $row['shopee']['images'], 'url', 'image' );
			$website = array_merge( $website, ContentSync::attachments( $row['products'] ) );
		}
		$woo = new WooCatalog();
		foreach ( $this->single as $id ) {
			$website = array_merge( $website, $woo->content( $id )['images'] ?? [] );
		}
		$urls = array_diff_key( $urls, $this->looks->shopee( array_map( 'strval', array_keys( $urls ) ) ) );
		return [ $urls, array_values( array_diff( array_unique( $website ), array_keys( $this->looks->woo( $website ) ) ) ) ];
	}

	/**
	 * @return array{pictures:int,products:int} Pictures nobody has looked at yet, and products with pictures nobody has compared yet.
	 */
	public function pending(): array {
		$out = [
			'pictures' => 0,
			'products' => 0,
		];
		if ( Picture::available() ) {
			$out['pictures'] = count( $this->unseen(), COUNT_RECURSIVE ) - 2;
			foreach ( $this->meet( ...$this->seen() ) as $couples ) {
				$out['products'] += $this->open( $couples ) ? 1 : 0;
			}
		}
		return $out;
	}

	/**
	 * @param array<int,array{0:array<string,mixed>,1:array<string,mixed>}> $couples couples().
	 * @return array<int,array{0:array<string,mixed>,1:array<string,mixed>}> Those nobody has compared yet.
	 */
	private function open( array $couples ): array {
		return array_filter(
			$couples,
			function ( array $couple ): bool {
				return null === $this->looks->same( $couple[0], $couple[1] );
			}
		);
	}

	/**
	 * Look at new pictures in the background, then compare them.
	 *
	 * @return bool true when nothing is left.
	 */
	public function learn( int $deadline ): bool {
		if ( ! Picture::available() ) {
			return true;
		}
		[ $urls, $website ] = $this->unseen();
		if ( ! $this->looks->learn( $urls, $website, $deadline ) ) {
			return false;
		}
		foreach ( $this->meet( ...$this->seen() ) as $couples ) {
			foreach ( $this->open( $couples ) as [ $a, $b ] ) {
				if ( time() >= $deadline ) {
					return false;
				}
				$this->looks->same( $a, $b, true );
			}
		}
		return true;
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
