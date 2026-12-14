<?php
/**
 * Read-only REST API for reports: /wp-json/opalina-shopee/v1/…
 * Auth: logged-in cookie + nonce, or Application Passwords.
 * Money is returned in major units (VND). Times are Unix timestamps.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Rest;

use Opalina\ShopeeSync\Admin\Csv;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Mapper\EscrowMapper;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class DataController {

	const NS = 'opalina-shopee/v1';

	const BUYER_FIELDS = [ 'buyer_username', 'buyer_user_id', 'buyer_user_name', 'buyer_email', 'recipient_name', 'recipient_phone', 'recipient_town', 'recipient_district', 'recipient_full_address', 'recipient_zipcode', 'message_to_seller', 'note' ];

	const EXTRA_MONEY = [ 'gross', 'escrow', 'fees', 'aov', 'refund', 'revenue', 'amount', 'platform_fees' ];

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
	}

	public function routes(): void {
		$list_args = [
			'from'     => [
				'type'    => 'string',
				'pattern' => '^\d{4}-\d{2}-\d{2}$',
			],
			'to'       => [
				'type'    => 'string',
				'pattern' => '^\d{4}-\d{2}-\d{2}$',
			],
			'status'   => [ 'type' => 'string' ],
			'search'   => [ 'type' => 'string' ],
			'orderby'  => [ 'type' => 'string' ],
			'order'    => [
				'type' => 'string',
				'enum' => [ 'asc', 'desc' ],
			],
			'page'     => [
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			],
			'per_page' => [
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 500,
				'default' => 50,
			],
		];
		$routes    = [
			'/summary'                                  => 'summary',
			'/orders'                                   => 'orders',
			'/orders/(?P<order_sn>[A-Za-z0-9_-]{1,64})' => 'order',
			'/products'                                 => 'products',
			'/finance'                                  => 'finance',
			'/returns'                                  => 'returns',
		];
		foreach ( $routes as $route => $method ) {
			register_rest_route(
				self::NS,
				$route,
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, $method ],
					'permission_callback' => [ $this, 'can_read' ],
					'args'                => 'order' === $method ? [] : ( 'products' === $method ? $list_args + [ 'match' => [ 'type' => 'string' ] ] : $list_args ),
				]
			);
		}
	}

	public function can_read(): bool {
		return Caps::can_view();
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function summary( \WP_REST_Request $request ) {
		$range = $this->range( $request );
		if ( $range instanceof \WP_Error ) {
			return $range;
		}
		$q = $this->queries();
		return rest_ensure_response(
			[
				'shop_id' => $q->shop_id(),
				'from'    => $range[0],
				'to'      => $range[1],
				'summary' => $this->clean( $q->summary( $range[0], $range[1] ) ),
				'daily'   => array_map( [ $this, 'clean' ], $q->daily( $range[0], $range[1] ) ),
				'status'  => array_map( [ $this, 'clean' ], $q->status_breakdown( $range[0], $range[1] ) ),
				'top'     => array_map( [ $this, 'clean' ], $q->top_products( $range[0], $range[1], 20 ) ),
			]
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function orders( \WP_REST_Request $request ) {
		return $this->listing( $request, 'orders' );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function products( \WP_REST_Request $request ) {
		return $this->listing( $request, 'products' );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function finance( \WP_REST_Request $request ) {
		return $this->listing( $request, 'finance' );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function returns( \WP_REST_Request $request ) {
		return $this->listing( $request, 'returns' );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function order( \WP_REST_Request $request ) {
		$q     = $this->queries();
		$sn    = (string) $request['order_sn'];
		$order = $q->order( $sn );
		if ( ! $order ) {
			return new \WP_Error( 'opl_shopee_not_found', 'Không tìm thấy đơn hàng.', [ 'status' => 404 ] );
		}
		$income = $q->income( $sn );
		return rest_ensure_response(
			[
				'order'   => $this->clean( $order ),
				'items'   => array_map( [ $this, 'clean' ], $q->order_items( $sn ) ),
				'income'  => $income ? $this->clean( $income ) : null,
				'returns' => array_map( [ $this, 'clean' ], $q->order_returns( $sn ) ),
			]
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function listing( \WP_REST_Request $request, string $type ) {
		$range = $this->range( $request );
		if ( $range instanceof \WP_Error ) {
			return $range;
		}
		$args   = [
			'from'         => $range[0],
			'to'           => $range[1],
			'status'       => (string) $request['status'],
			'search'       => (string) $request['search'],
			'search_buyer' => Caps::can_view_buyer(),
			'orderby'      => (string) $request['orderby'],
			'order'        => (string) $request['order'],
			'match'        => (string) $request['match'],
			'page'         => (int) $request['page'],
			'per_page'     => (int) $request['per_page'],
		];
		$q      = $this->queries();
		$result = $q->{$type}( $args );
		$data   = [
			'total'    => $result['total'],
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
			'items'    => array_map( [ $this, 'clean' ], $result['rows'] ),
		];
		if ( 'finance' === $type ) {
			$data['totals'] = $this->clean( $q->finance_totals( $range[0], $range[1] ) );
		}
		$response = rest_ensure_response( $data );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $result['total'] / max( 1, $args['per_page'] ) ) );
		return $response;
	}

	/**
	 * @return array{0:int,1:int}|\WP_Error
	 */
	private function range( \WP_REST_Request $request ) {
		[ $from, $to ] = Time::default_dates( 30 );
		$from          = $request['from'] ? (string) $request['from'] : $from;
		$to            = $request['to'] ? (string) $request['to'] : $to;
		try {
			return Time::day_range( $from, $to );
		} catch ( SyncException $e ) {
			return new \WP_Error( 'opl_shopee_bad_range', $e->getMessage(), [ 'status' => 400 ] );
		}
	}

	private function queries(): Queries {
		return new Queries( $this->plugin->report_shop_id() );
	}

	/**
	 * Remove internal / personal fields, convert money to major units.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public function clean( array $row ): array {
		static $money = null;
		if ( null === $money ) {
			$money = array_flip( array_merge( Csv::MONEY_COLUMNS, EscrowMapper::MONEY_FIELDS, self::EXTRA_MONEY ) );
		}
		unset( $row['raw'], $row['id'], $row['income_id'], $row['escrow_dirty'], $row['escrow_attempts'], $row['escrow_failed_at'], $row['detail_raw'], $row['detail_dirty'], $row['detail_attempts'], $row['detail_failed_at'] );
		if ( ! Caps::can_view_buyer() ) {
			foreach ( self::BUYER_FIELDS as $field ) {
				unset( $row[ $field ] );
			}
		}
		foreach ( $row as $key => $value ) {
			if ( isset( $money[ $key ] ) && null !== $value && is_numeric( $value ) ) {
				$row[ $key ] = Money::major( (int) $value );
			}
		}
		return $row;
	}
}
