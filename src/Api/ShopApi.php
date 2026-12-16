<?php
/**
 * Shop-level API with automatic token handling and normalized responses. Reads only, except update_stock().
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Api;

use Opalina\ShopeeSync\Auth\TokenManager;

defined( 'ABSPATH' ) || exit;

final class ShopApi {

	/** Trường tùy chọn của get_order_detail (phù hợp shop Việt Nam). */
	const ORDER_OPTIONAL_FIELDS = 'buyer_user_id,buyer_username,estimated_shipping_fee,recipient_address,actual_shipping_fee,note,note_update_time,item_list,pay_time,split_up,buyer_cancel_reason,cancel_by,cancel_reason,actual_shipping_fee_confirmed,fulfillment_flag,pickup_done_time,package_list,shipping_carrier,payment_method,total_amount,order_chargeable_weight_gram,return_request_due_date,payment_info';

	const RETURNS_PAGE_BASE_OPTION = 'opl_shopee_returns_page_base';

	/** @var Client */
	private $client;

	/** @var TokenManager */
	private $tokens;

	/** @var string */
	private $env;

	/** @var int */
	private $shop_id;

	public function __construct( Client $client, TokenManager $tokens, string $env, int $shop_id ) {
		$this->client  = $client;
		$this->tokens  = $tokens;
		$this->env     = $env;
		$this->shop_id = $shop_id;
	}

	public function shop_id(): int {
		return $this->shop_id;
	}

	public function env(): string {
		return $this->env;
	}

	/**
	 * @param array<string,mixed> $query Query.
	 * @return array<string,mixed>
	 */
	public function get( string $path, array $query = [] ): array {
		return $this->call( 'GET', $path, $query );
	}

	/**
	 * @param array<string,mixed> $body Body.
	 * @return array<string,mixed>
	 */
	public function post( string $path, array $body = [] ): array {
		return $this->call( 'POST', $path, $body );
	}

	/**
	 * @param array<string,mixed> $params Params.
	 * @return array<string,mixed>
	 * @throws ApiException On API errors.
	 */
	private function call( string $method, string $path, array $params ): array {
		$creds = $this->tokens->valid_credentials( $this->env );
		try {
			return $this->client->shop_request( $method, $path, $params, $this->shop_id, (string) $creds['access_token'] );
		} catch ( ApiException $e ) {
			if ( ! $e->is_auth_error() ) {
				throw $e;
			}
			// Token có thể vừa bị thu hồi/đổi: làm mới đúng một lần rồi thử lại.
			$creds = $this->tokens->valid_credentials( $this->env, (string) $creds['access_token'] );
			return $this->client->shop_request( $method, $path, $params, $this->shop_id, (string) $creds['access_token'] );
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	public function shop_info(): array {
		$data = $this->get( '/api/v2/shop/get_shop_info' );
		return is_array( $data['response'] ?? null ) ? array_merge( $data, $data['response'] ) : $data;
	}

	/**
	 * @param string[] $statuses Item statuses.
	 * @return array{items:array<int,array{item_id:int,item_status:string,update_time:int}>,has_next:bool,next_offset:int,total:int}
	 * @throws ApiException On invalid pagination.
	 */
	public function item_list( int $offset, array $statuses, ?int $update_from = null, ?int $update_to = null, int $page_size = 25 ): array {
		$query = [
			'offset'      => $offset,
			'page_size'   => $page_size,
			'item_status' => $statuses,
		];
		if ( null !== $update_from && null !== $update_to ) {
			$query['update_time_from'] = $update_from;
			$query['update_time_to']   = $update_to;
		}
		$data  = $this->get( '/api/v2/product/get_item_list', $query );
		$r     = is_array( $data['response'] ?? null ) ? $data['response'] : [];
		$items = [];
		foreach ( (array) ( $r['item'] ?? [] ) as $row ) {
			if ( is_array( $row ) && isset( $row['item_id'] ) && (int) $row['item_id'] > 0 ) {
				$items[] = [
					'item_id'     => (int) $row['item_id'],
					'item_status' => (string) ( $row['item_status'] ?? '' ),
					'update_time' => (int) ( $row['update_time'] ?? 0 ),
				];
			}
		}
		$has_next = ! empty( $r['has_next_page'] );
		$next     = (int) ( $r['next_offset'] ?? 0 );
		if ( $has_next && $next <= $offset ) {
			throw new ApiException( 'pagination', 'Shopee trả phân trang sản phẩm không tiến triển.' );
		}
		return [
			'items'       => $items,
			'has_next'    => $has_next,
			'next_offset' => $next,
			'total'       => (int) ( $r['total_count'] ?? 0 ),
		];
	}

	/**
	 * @param int[] $item_ids Up to 50 ids.
	 * @return array<int,array<string,mixed>>
	 */
	public function item_base_info( array $item_ids ): array {
		$data = $this->get(
			'/api/v2/product/get_item_base_info',
			[ 'item_id_list' => implode( ',', array_map( 'intval', $item_ids ) ) ]
		);
		return self::list_of( $data['response']['item_list'] ?? [] );
	}

	/**
	 * @param int[] $item_ids Up to 50 ids.
	 * @return array<int,array<string,mixed>> keyed by item_id
	 */
	public function item_extra_info( array $item_ids ): array {
		$data = $this->get(
			'/api/v2/product/get_item_extra_info',
			[ 'item_id_list' => implode( ',', array_map( 'intval', $item_ids ) ) ]
		);
		$out  = [];
		foreach ( self::list_of( $data['response']['item_list'] ?? [] ) as $row ) {
			$out[ (int) ( $row['item_id'] ?? 0 ) ] = $row;
		}
		return $out;
	}

	/**
	 * @return array<string,mixed> response with tier_variation and model.
	 */
	public function model_list( int $item_id ): array {
		$data = $this->get( '/api/v2/product/get_model_list', [ 'item_id' => $item_id ] );
		return is_array( $data['response'] ?? null ) ? $data['response'] : [];
	}

	/**
	 * Set the seller stock of one item's models (absolute numbers, so sending it twice is harmless).
	 *
	 * @param array<int,array{stock:int,location:string}> $stocks model_id (0 = item without models) => stock, up to 50.
	 * @return array<int,string> model_id => reason, for the models Shopee refused.
	 * @throws ApiException On API errors. "error_auth" does not refresh the token: see ApiException::is_token_error().
	 */
	public function update_stock( int $item_id, array $stocks ): array {
		$list = [];
		foreach ( $stocks as $model_id => $row ) {
			$seller = [ 'stock' => $row['stock'] ];
			if ( '' !== $row['location'] ) {
				$seller['location_id'] = $row['location'];
			}
			$list[] = [
				'model_id'     => (int) $model_id,
				'seller_stock' => [ $seller ],
			];
		}
		$path  = '/api/v2/product/update_stock';
		$body  = [
			'item_id'    => $item_id,
			'stock_list' => $list,
		];
		$creds = $this->tokens->valid_credentials( $this->env );
		try {
			$data = $this->client->shop_write( $path, $body, $this->shop_id, (string) $creds['access_token'] );
		} catch ( ApiException $e ) {
			if ( ! $e->is_token_error() ) {
				throw $e;
			}
			$creds = $this->tokens->valid_credentials( $this->env, (string) $creds['access_token'] );
			$data  = $this->client->shop_write( $path, $body, $this->shop_id, (string) $creds['access_token'] );
		}
		$refused = [];
		foreach ( self::list_of( $data['response']['failure_list'] ?? [] ) as $row ) {
			$reason                                     = is_scalar( $row['failed_reason'] ?? null ) ? (string) $row['failed_reason'] : '';
			$refused[ (int) ( $row['model_id'] ?? 0 ) ] = '' !== $reason ? $reason : 'không rõ lý do';
		}
		return $refused;
	}

	/**
	 * @return array{sns:string[],more:bool,next_cursor:string,warning:string}
	 * @throws ApiException On invalid pagination.
	 */
	public function order_list( string $time_field, int $from, int $to, string $cursor = '' ): array {
		$data = $this->get(
			'/api/v2/order/get_order_list',
			[
				'time_range_field'             => $time_field,
				'time_from'                    => $from,
				'time_to'                      => $to,
				'page_size'                    => 100,
				'cursor'                       => $cursor,
				'request_order_status_pending' => true,
			]
		);
		$r    = is_array( $data['response'] ?? null ) ? $data['response'] : [];
		$sns  = [];
		foreach ( (array) ( $r['order_list'] ?? [] ) as $row ) {
			if ( is_array( $row ) && is_string( $row['order_sn'] ?? null ) && '' !== $row['order_sn'] ) {
				$sns[] = $row['order_sn'];
			}
		}
		$more = ! empty( $r['more'] );
		$next = is_scalar( $r['next_cursor'] ?? null ) ? (string) $r['next_cursor'] : '';
		if ( $more && ( '' === $next || $next === $cursor ) ) {
			throw new ApiException( 'pagination', 'Shopee trả phân trang đơn hàng không tiến triển.' );
		}
		return [
			'sns'         => array_values( array_unique( $sns ) ),
			'more'        => $more,
			'next_cursor' => $next,
			'warning'     => is_scalar( $data['warning'] ?? null ) ? (string) $data['warning'] : '',
		];
	}

	/**
	 * @param string[] $order_sns Up to 50 order numbers.
	 * @return array<int,array<string,mixed>>
	 */
	public function order_detail( array $order_sns ): array {
		$data = $this->get(
			'/api/v2/order/get_order_detail',
			[
				'order_sn_list'                => implode( ',', $order_sns ),
				'response_optional_fields'     => self::ORDER_OPTIONAL_FIELDS,
				'request_order_status_pending' => true,
			]
		);
		return self::list_of( $data['response']['order_list'] ?? [] );
	}

	/**
	 * @param string[] $order_sns Up to 50 (recommended ≤ 20) order numbers.
	 * @return array<int,array<string,mixed>> entries: either escrow detail or ['fail_error' => ..., 'escrow_detail' => ['order_sn' => ...]].
	 */
	public function escrow_detail_batch( array $order_sns ): array {
		$data = $this->post( '/api/v2/payment/get_escrow_detail_batch', [ 'order_sn_list' => array_values( $order_sns ) ] );
		if ( isset( $data['response'] ) && is_array( $data['response'] ) ) {
			$list = isset( $data['response']['escrow_detail_list'] ) ? $data['response']['escrow_detail_list'] : $data['response'];
		} else {
			$list = $data['escrow_detail_list'] ?? [];
		}
		return self::list_of( $list );
	}

	/**
	 * @param array<string,int|string> $filters create_time_from/to or update_time_from/to.
	 * @return array{returns:array<int,array<string,mixed>>,more:bool}
	 * @throws ApiException On API errors.
	 */
	public function return_list( int $page, array $filters ): array {
		$base  = (int) get_option( self::RETURNS_PAGE_BASE_OPTION, 0 );
		$query = $filters + [
			'page_no'   => $page + $base,
			'page_size' => 100,
		];
		try {
			$data = $this->get( '/api/v2/returns/get_return_list', $query );
		} catch ( ApiException $e ) {
			// Tài liệu Shopee không rõ page_no bắt đầu từ 0 hay 1: thử 1 nếu 0 bị từ chối.
			if ( 0 !== $base || 0 !== $page || 'error_param' !== $e->short_code() ) {
				throw $e;
			}
			$query['page_no'] = 1;
			$data             = $this->get( '/api/v2/returns/get_return_list', $query );
			update_option( self::RETURNS_PAGE_BASE_OPTION, 1, false );
		}
		$r = is_array( $data['response'] ?? null ) ? $data['response'] : [];
		return [
			'returns' => self::list_of( $r['return'] ?? [] ),
			'more'    => ! empty( $r['more'] ),
		];
	}

	/**
	 * get_return_detail: dòng hàng có refund_amount, activity[] (combo), thương lượng, bồi thường...
	 *
	 * @return array<string,mixed> The response object ([] when Shopee returns none).
	 */
	public function return_detail( string $return_sn ): array {
		$data = $this->get( '/api/v2/returns/get_return_detail', [ 'return_sn' => $return_sn ] );
		return is_array( $data['response'] ?? null ) ? $data['response'] : [];
	}

	/**
	 * Combo khuyến mãi (bundle deal) của shop, mọi trạng thái.
	 *
	 * @param int $page Page number, from 1.
	 * @return array{deals:array<int,array<string,mixed>>,more:bool}
	 */
	public function bundle_deal_list( int $page ): array {
		$data = $this->get(
			'/api/v2/bundle_deal/get_bundle_deal_list',
			[
				'time_status' => 1,
				'page_no'     => max( 1, $page ),
				'page_size'   => 1000,
			]
		);
		$r    = is_array( $data['response'] ?? null ) ? $data['response'] : [];
		return [
			'deals' => self::list_of( $r['bundle_deal_list'] ?? [] ),
			'more'  => ! empty( $r['more'] ),
		];
	}

	/**
	 * @param mixed $value Value.
	 * @return array<int,array<string,mixed>>
	 */
	private static function list_of( $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}
		return array_values( array_filter( $value, 'is_array' ) );
	}
}
