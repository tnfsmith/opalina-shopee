<?php
/**
 * Shopee variants matched with WooCommerce products by SKU.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Tables;

use Opalina\ShopeeSync\Admin\Html;

defined( 'ABSPATH' ) || exit;

final class ProductsTable extends BaseTable {

	const ITEM_STATUSES = [
		'NORMAL'        => 'Đang bán',
		'UNLIST'        => 'Đã ẩn',
		'BANNED'        => 'Bị khóa',
		'REVIEWING'     => 'Đang duyệt',
		'SELLER_DELETE' => 'Shop đã xóa',
		'SHOPEE_DELETE' => 'Shopee đã xóa',
		'MISSING'       => 'Không còn thấy',
	];

	const MATCH = [
		'matched'   => 'Đã khớp SKU Woo',
		'unmatched' => 'Chưa khớp SKU Woo',
		'nosku'     => 'Chưa có SKU',
	];

	public function get_columns() {
		return [
			'product'         => 'Sản phẩm Shopee',
			'sku'             => 'SKU',
			'item_status'     => 'Trạng thái',
			'current_price'   => 'Giá Shopee',
			'stock_available' => 'Tồn Shopee',
			'woo'             => 'Sản phẩm Woo',
			'woo_stock'       => 'Tồn Woo',
			'shopee_units'    => 'Bán Shopee*',
			'woo_units'       => 'Bán Woo*',
			'sale'            => 'Đã bán (Shopee, tích lũy)',
		];
	}

	protected function get_sortable_columns() {
		return [
			'product'         => [ 'name', false ],
			'sku'             => [ 'sku', false ],
			'current_price'   => [ 'price', false ],
			'stock_available' => [ 'stock', false ],
			'sale'            => [ 'sale', true ],
		];
	}

	protected function get_primary_column_name() {
		return 'product';
	}

	public function prepare_items(): void {
		$args             = $this->request_args();
		$args['per_page'] = Html::per_page( 'products' );
		$args['match']    = isset( $_GET['match'] ) ? sanitize_key( wp_unslash( $_GET['match'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->set_result( $this->queries->products( $args ), (int) $args['per_page'] );
	}

	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		echo '<div class="alignleft actions">';
		$this->select( 'status', self::ITEM_STATUSES, 'Đang có trên Shopee' );
		$this->select( 'match', self::MATCH, 'Mọi trạng thái khớp' );
		Html::per_page_select( Html::per_page( 'products' ), 'phân loại' );
		submit_button( 'Lọc', '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_product( $item ): string {
		$html = '';
		if ( ! empty( $item['image_url'] ) ) {
			$html .= '<img class="opl-thumb" src="' . esc_url( (string) $item['image_url'] ) . '" alt="" loading="lazy" referrerpolicy="no-referrer">';
		}
		$html .= '<strong>' . esc_html( (string) $item['item_name'] ) . '</strong>';
		if ( '' !== (string) $item['model_name'] ) {
			$html .= '<br><span class="opl-muted">' . esc_html( (string) $item['model_name'] ) . '</span>';
		}
		$html .= '<br><small class="opl-muted">ID ' . esc_html( $item['item_id'] . ( (int) $item['model_id'] ? ' / ' . $item['model_id'] : '' ) ) . '</small>';
		return $html;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_item_status( $item ): string {
		$status = (string) $item['item_status'];
		$tone   = 'NORMAL' === $status ? 'ok' : ( in_array( $status, [ 'BANNED', 'SELLER_DELETE', 'SHOPEE_DELETE', 'MISSING' ], true ) ? 'bad' : 'muted' );
		return Html::badge( self::ITEM_STATUSES[ $status ] ?? $status, $tone );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_current_price( $item ): string {
		$html = Html::money( $item['current_price'], (string) $item['currency'] );
		if ( null !== $item['original_price'] && (int) $item['original_price'] > (int) $item['current_price'] ) {
			$html .= '<br><del class="opl-muted">' . Html::money( $item['original_price'], (string) $item['currency'] ) . '</del>';
		}
		return $html;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_stock_available( $item ): string {
		return Html::number( $item['stock_available'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_woo( $item ): string {
		if ( '' === (string) $item['sku'] ) {
			return '<span class="opl-muted">Chưa có SKU</span>';
		}
		if ( empty( $item['woo_id'] ) ) {
			return Html::badge( 'Không có SKU này trên Woo', 'warn' );
		}
		$parent = wp_get_post_parent_id( (int) $item['woo_id'] );
		$html   = '<a href="' . esc_url( (string) get_edit_post_link( $parent ? $parent : (int) $item['woo_id'] ) ) . '">#' . esc_html( (string) $item['woo_id'] ) . ' ' . esc_html( (string) get_the_title( (int) $item['woo_id'] ) ) . '</a>';
		if ( null !== $item['woo_price'] ) {
			$html .= '<br><span class="opl-muted">' . esc_html( number_format_i18n( (float) $item['woo_price'] ) ) . '</span>';
		}
		if ( (int) $item['woo_matches'] > 1 ) {
			$html .= '<br>' . Html::badge( 'Trùng SKU ở ' . (int) $item['woo_matches'] . ' sản phẩm', 'warn' );
		}
		return $html;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_woo_stock( $item ): string {
		if ( empty( $item['woo_id'] ) ) {
			return '';
		}
		if ( null === $item['woo_stock'] ) {
			return '<span class="opl-muted">Không quản lý</span>';
		}
		$html = Html::number( $item['woo_stock'] );
		if ( null !== $item['stock_available'] && (int) $item['woo_stock'] !== (int) $item['stock_available'] ) {
			$html .= ' ' . Html::badge( 'lệch ' . ( (int) $item['woo_stock'] - (int) $item['stock_available'] ), 'warn' );
		}
		return $html;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_shopee_units( $item ): string {
		return Html::number( $item['shopee_units'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_woo_units( $item ): string {
		return empty( $item['woo_id'] ) ? '' : Html::number( $item['woo_units'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_sale( $item ): string {
		return Html::number( $item['sale'] );
	}
}
