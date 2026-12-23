<?php
/**
 * The ids of a product on both platforms, always written the same way: the id opens what customers see, "Sửa" opens
 * where the product is edited.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

final class ProductLinks {

	/** Trang sửa sản phẩm trong Kênh Người Bán, thêm mã sản phẩm vào cuối. */
	const SELLER_ITEM_URL = 'https://banhang.shopee.vn/portal/product/';

	/** Trạng thái của sản phẩm Woo mà khách chưa xem được. */
	const NOT_PUBLIC = [
		'draft'   => 'bản nháp',
		'pending' => 'chờ duyệt',
		'future'  => 'hẹn giờ đăng',
		'private' => 'riêng tư',
	];

	/** Where the seller edits a listing. */
	public static function seller_url( int $item_id ): string {
		return self::SELLER_ITEM_URL . $item_id;
	}

	/** The listing as buyers see it. */
	public static function shopee_url( int $shop_id, int $item_id ): string {
		return 'https://shopee.vn/product/' . $shop_id . '/' . $item_id;
	}

	/** The product page of the website, a preview while it is not published; '' when there is no such product. */
	public static function woo_url( int $product_id ): string {
		$status = (string) get_post_status( $product_id );
		if ( '' === $status || 'trash' === $status ) {
			return '';
		}
		return (string) ( in_array( $status, [ 'publish', 'private' ], true ) ? get_permalink( $product_id ) : get_preview_post_link( $product_id ) );
	}

	/**
	 * Load the products of one page at once instead of one by one.
	 *
	 * @param int[] $product_ids Woo products.
	 */
	public static function prime( array $product_ids ): void {
		_prime_post_caches( array_values( array_unique( array_filter( $product_ids ) ) ), true, false );
	}

	/**
	 * "Shopee 55263313534 ↗ · Sửa trên Shopee ↗".
	 *
	 * @param string $status Status of the listing, '' = not known.
	 * @return string Escaped HTML.
	 */
	public static function shopee( int $shop_id, int $item_id, string $status = '' ): string {
		if ( ! $item_id ) {
			return self::none( 'Shopee: chưa có' );
		}
		$note = in_array( $status, [ '', 'NORMAL' ], true ) ? '' : ' ' . Html::badge( Queries::ITEM_STATUSES[ $status ] ?? $status, 'muted' );
		return '<span class="opl-ids">' . self::link( self::shopee_url( $shop_id, $item_id ), 'Shopee ' . $item_id, 'Xem sản phẩm này trên Shopee như người mua thấy' ) . $note
			. ' · ' . self::link( self::seller_url( $item_id ), 'Sửa trên Shopee', 'Mở sản phẩm này trong Kênh Người Bán để sửa' ) . '</span>';
	}

	/**
	 * "Website #1542 ↗ · Sửa trên website ↗".
	 *
	 * @return string Escaped HTML.
	 */
	public static function woo( int $product_id ): string {
		if ( ! $product_id ) {
			return self::none( 'Website: chưa có' );
		}
		$url  = self::woo_url( $product_id );
		$name = 'Website #' . $product_id;
		if ( '' === $url ) {
			return '<span class="opl-ids">' . esc_html( $name ) . ' ' . Html::badge( 'đã xóa', 'bad' ) . '</span>';
		}
		$note = self::NOT_PUBLIC[ (string) get_post_status( $product_id ) ] ?? '';
		$edit = (string) get_edit_post_link( $product_id, 'raw' );
		return '<span class="opl-ids">' . self::link( $url, $name, '' === $note ? 'Xem sản phẩm này trên website như khách thấy' : 'Xem trước, khách chưa thấy sản phẩm này' ) . ( '' !== $note ? ' ' . Html::badge( $note, 'muted' ) : '' )
			. ( '' !== $edit ? ' · ' . self::link( $edit, 'Sửa trên website', 'Mở sản phẩm này trong WooCommerce để sửa' ) : '' ) . '</span>';
	}

	/**
	 * The website products one listing sells besides the main one, folded up.
	 *
	 * @param int[] $product_ids Woo products.
	 * @return string Escaped HTML.
	 */
	public static function more( array $product_ids ): string {
		if ( ! $product_ids ) {
			return '';
		}
		$html = '<details class="opl-more"><summary>và ' . count( $product_ids ) . ' sản phẩm website khác</summary><ul>';
		foreach ( $product_ids as $id ) {
			$html .= '<li>' . esc_html( get_the_title( $id ) ) . self::woo( $id ) . '</li>';
		}
		return $html . '</ul></details>';
	}

	/**
	 * Both sides of one product under each other.
	 *
	 * @param int[]  $product_ids Its Woo products, the main one first; [] = none yet.
	 * @param string $status      Status of the listing, '' = not known.
	 * @return string Escaped HTML.
	 */
	public static function both( int $shop_id, int $item_id, array $product_ids, string $status = '' ): string {
		return self::shopee( $shop_id, $item_id, $status ) . self::woo( (int) reset( $product_ids ) ) . self::more( array_slice( $product_ids, 1 ) );
	}

	private static function none( string $text ): string {
		return '<span class="opl-ids opl-muted">' . esc_html( $text ) . '</span>';
	}

	private static function link( string $url, string $label, string $title ): string {
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $title ) . '">' . esc_html( $label ) . ' ↗</a>';
	}
}
