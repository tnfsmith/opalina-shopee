<?php
/**
 * Shared WP_List_Table behaviour. Column methods return escaped HTML.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Tables;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

abstract class BaseTable extends \WP_List_Table {

	/** @var Queries */
	protected $queries;

	/** @var array{from:string,to:string,from_ts:int,to_ts:int} */
	protected $range;

	/** @var string */
	protected $page_slug;

	/**
	 * @param array{from:string,to:string,from_ts:int,to_ts:int} $range Date range.
	 */
	public function __construct( Queries $queries, array $range, string $page_slug, string $singular, string $plural ) {
		$this->queries   = $queries;
		$this->range     = $range;
		$this->page_slug = $page_slug;
		parent::__construct(
			[
				'singular' => $singular,
				'plural'   => $plural,
				'ajax'     => false,
			]
		);
	}

	/**
	 * Query args from the request (validated by Queries).
	 *
	 * @return array<string,mixed>
	 */
	protected function request_args(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- bộ lọc chỉ đọc.
		return [
			'from'     => $this->range['from_ts'],
			'to'       => $this->range['to_ts'],
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'status'   => isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '',
			'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '',
			'order'    => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : '',
			'page'     => $this->get_pagenum(),
			'per_page' => $this->get_items_per_page( 'opl_shopee_per_page', 25 ),
		];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * @param array{rows:array<int,array<string,mixed>>,total:int} $result Query result.
	 */
	protected function set_result( array $result, int $per_page ): void {
		$this->items = $result['rows'];
		$this->set_pagination_args(
			[
				'total_items' => $result['total'],
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $result['total'] / max( 1, $per_page ) ),
			]
		);
		$this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), $this->get_primary_column_name() ];
	}

	/**
	 * @param array<string,mixed> $item        Row.
	 * @param string              $column_name Column.
	 */
	protected function column_default( $item, $column_name ) {
		return Html::text( $item[ $column_name ] ?? '' );
	}

	public function no_items(): void {
		echo 'Chưa có dữ liệu trong khoảng đã chọn. Nếu shop vừa kết nối, hãy chờ đồng bộ chạy xong (xem trang Đồng bộ).';
	}

	/**
	 * <select> filter.
	 *
	 * @param array<string,string> $options Value => label.
	 */
	protected function select( string $name, array $options, string $all_label ): void {
		$current = isset( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<select name="' . esc_attr( $name ) . '"><option value="">' . esc_html( $all_label ) . '</option>';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
	}

	/** Hidden inputs that keep the page and date range in the list form. */
	public function hidden_fields(): void {
		echo '<input type="hidden" name="page" value="' . esc_attr( $this->page_slug ) . '">';
		echo '<input type="hidden" name="from" value="' . esc_attr( $this->range['from'] ) . '">';
		echo '<input type="hidden" name="to" value="' . esc_attr( $this->range['to'] ) . '">';
	}

	protected function order_link( string $order_sn ): string {
		$url = Html::url( 'opl-shopee-orders', [ 'order_sn' => $order_sn ] );
		return '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( $order_sn ) . '</strong></a>';
	}
}
