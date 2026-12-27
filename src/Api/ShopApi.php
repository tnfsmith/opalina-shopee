<?php
/**
 * Shop-level API with automatic token handling and normalized responses. Reads only, except update_stock(), the
 * catalogue methods at the end (new products, SKUs) and ads_edit() / ads_create(), which only run when the owner presses
 * a button.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Api;

use Opalina\ShopeeSync\Ads\AdsKeywords;
use Opalina\ShopeeSync\Auth\TokenManager;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Mapper\Field;

defined( 'ABSPATH' ) || exit;

final class ShopApi {

	/** Trường tùy chọn của get_order_detail (phù hợp shop Việt Nam). */
	const ORDER_OPTIONAL_FIELDS = 'buyer_user_id,buyer_username,estimated_shipping_fee,recipient_address,actual_shipping_fee,note,note_update_time,item_list,pay_time,split_up,buyer_cancel_reason,cancel_by,cancel_reason,actual_shipping_fee_confirmed,fulfillment_flag,pickup_done_time,package_list,shipping_carrier,payment_method,total_amount,order_chargeable_weight_gram,return_request_due_date,payment_info';

	/** Các bước in phiếu gửi hàng và trường Shopee nhận ở mỗi bước. */
	const WAYBILL_STEPS = [
		'get_shipping_document_parameter' => [ '/api/v2/logistics/get_shipping_document_parameter', [ 'order_sn', 'package_number' ] ],
		'create_shipping_document'        => [ '/api/v2/logistics/create_shipping_document', [ 'order_sn', 'package_number', 'tracking_number', 'shipping_document_type' ] ],
		'get_shipping_document_result'    => [ '/api/v2/logistics/get_shipping_document_result', [ 'order_sn', 'package_number', 'shipping_document_type' ] ],
	];

	/** Số giây giữa hai lần hỏi API quảng cáo: Shopee giới hạn riêng nhóm này và không công bố mức nào. */
	const ADS_GAP = 1.0;

	const RETURNS_PAGE_BASE_OPTION = 'opl_shopee_returns_page_base';

	/** @var Client */
	private $client;

	/** @var TokenManager */
	private $tokens;

	/** @var string */
	private $env;

	/** @var int */
	private $shop_id;

	/** @var float When the ads API was last asked. */
	private $ads_at = 0.0;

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

	/** Keep some time between two questions to the ads API. */
	private function pace(): void {
		$wait = $this->ads_at + (float) apply_filters( 'opl_shopee_ads_gap', self::ADS_GAP ) - microtime( true );
		if ( $this->ads_at > 0 && $wait > 0 ) {
			usleep( (int) ( $wait * 1000000 ) );
		}
		$this->ads_at = microtime( true );
	}

	/**
	 * @param array<string,mixed> $params Params.
	 * @return array<string,mixed>
	 * @throws ApiException On API errors.
	 */
	private function call( string $method, string $path, array $params ): array {
		if ( false !== strpos( $path, '/ads/' ) ) {
			$this->pace();
		}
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
		$data    = $this->write(
			'/api/v2/product/update_stock',
			[
				'item_id'    => $item_id,
				'stock_list' => $list,
			]
		);
		$refused = [];
		foreach ( self::list_of( $data['response']['failure_list'] ?? [] ) as $row ) {
			$reason                                     = is_scalar( $row['failed_reason'] ?? null ) ? (string) $row['failed_reason'] : '';
			$refused[ (int) ( $row['model_id'] ?? 0 ) ] = '' !== $reason ? $reason : 'không rõ lý do';
		}
		return $refused;
	}

	/**
	 * @param array<string,mixed> $body Body.
	 * @return array<string,mixed>
	 * @throws ApiException On API errors.
	 */
	private function write( string $path, array $body ): array {
		$send  = isset( Client::ADS_PATHS[ $path ] ) ? [ $this->client, 'ads_write' ] : [ $this->client, 'shop_write' ];
		$creds = $this->tokens->valid_credentials( $this->env );
		if ( false !== strpos( $path, '/ads/' ) ) {
			$this->pace();
		}
		try {
			return $send( $path, $body, $this->shop_id, (string) $creds['access_token'] );
		} catch ( ApiException $e ) {
			// Token bị từ chối nghĩa là Shopee chưa làm gì cả: gửi lại an toàn, kể cả lệnh tạo sản phẩm.
			if ( ! $e->is_token_error() ) {
				throw $e;
			}
			$creds = $this->tokens->valid_credentials( $this->env, (string) $creds['access_token'] );
			return $send( $path, $body, $this->shop_id, (string) $creds['access_token'] );
		}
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

	/* ---------- Sản phẩm mới ---------- */

	/**
	 * Every category of the shop's region (several thousand rows).
	 *
	 * @return array<int,array{id:int,parent:int,name:string,leaf:bool}>
	 */
	public function categories(): array {
		$data = $this->get( '/api/v2/product/get_category', [ 'language' => 'vi' ] );
		$out  = [];
		foreach ( self::list_of( $data['response']['category_list'] ?? [] ) as $row ) {
			$name  = (string) ( $row['display_category_name'] ?? '' );
			$out[] = [
				'id'     => (int) ( $row['category_id'] ?? 0 ),
				'parent' => (int) ( $row['parent_category_id'] ?? 0 ),
				'name'   => '' !== $name ? $name : (string) ( $row['original_category_name'] ?? '' ),
				'leaf'   => empty( $row['has_children'] ),
			];
		}
		return $out;
	}

	/**
	 * @return int[] Category ids Shopee suggests for a product name, best first.
	 */
	public function recommend_categories( string $name ): array {
		$data = $this->get( '/api/v2/product/category_recommend', [ 'item_name' => $name ] );
		$ids  = $data['response']['category_id'] ?? [];
		return array_values( array_filter( array_map( 'intval', is_array( $ids ) ? $ids : [ $ids ] ) ) );
	}

	/**
	 * @return array<int,array<string,mixed>> Attributes of a leaf category.
	 * @throws ApiException On API errors.
	 */
	public function attribute_tree( int $category_id ): array {
		$query = [
			'category_id_list' => (string) $category_id,
			'language'         => 'vn',
		];
		try {
			$data = $this->get( '/api/v2/product/get_attribute_tree', $query );
		} catch ( ApiException $e ) {
			if ( 'error_param' !== $e->short_code() ) {
				throw $e;
			}
			unset( $query['language'] ); // Mã ngôn ngữ khác nhau giữa các tài liệu của Shopee: không nhận thì lấy bản mặc định.
			$data = $this->get( '/api/v2/product/get_attribute_tree', $query );
		}
		return self::list_of( $data['response']['list'][0]['attribute_tree'] ?? [] );
	}

	/**
	 * @return array{brands:array<int,string>,mandatory:bool} brand_id => name, up to 500 brands.
	 */
	public function brand_list( int $category_id ): array {
		$brands    = [];
		$mandatory = false;
		$offset    = 0;
		for ( $page = 0; $page < 5; $page++ ) {
			$data      = $this->get(
				'/api/v2/product/get_brand_list',
				[
					'offset'      => $offset,
					'page_size'   => 100,
					'category_id' => $category_id,
					'status'      => 1,
					'language'    => 'vi',
				]
			);
			$r         = is_array( $data['response'] ?? null ) ? $data['response'] : [];
			$mandatory = ! empty( $r['is_mandatory'] );
			foreach ( self::list_of( $r['brand_list'] ?? [] ) as $row ) {
				$brands[ (int) ( $row['brand_id'] ?? 0 ) ] = (string) ( $row['original_brand_name'] ?? $row['display_brand_name'] ?? '' );
			}
			$next = (int) ( $r['next_offset'] ?? 0 );
			if ( empty( $r['has_next_page'] ) || $next <= $offset ) {
				break;
			}
			$offset = $next;
		}
		return [
			'brands'    => $brands,
			'mandatory' => $mandatory,
		];
	}

	/**
	 * @return array<string,mixed> Limits of a category (price_limit, item_name_length_limit...).
	 */
	public function item_limit( int $category_id ): array {
		$data = $this->get( '/api/v2/product/get_item_limit', [ 'category_id' => $category_id ] );
		$out  = is_array( $data['response'] ?? null ) ? $data['response'] : [];
		if ( is_array( $data['gtin_limit'] ?? null ) ) {
			$out['gtin_limit'] = $data['gtin_limit']; // Tài liệu Shopee đặt riêng phần này bên ngoài "response".
		}
		return $out;
	}

	/**
	 * Attribute values Shopee expects for a product with this name.
	 *
	 * @return array<int,int[]> attribute_id => value ids.
	 */
	public function recommend_attributes( string $name, int $category_id ): array {
		$data = $this->get(
			'/api/v2/product/get_recommend_attribute',
			[
				'item_name'   => $name,
				'category_id' => $category_id,
			]
		);
		$out  = [];
		foreach ( self::list_of( $data['response']['attribute_list'] ?? [] ) as $row ) {
			$values = array_filter( array_map( 'intval', array_column( self::list_of( $row['attribute_value_list'] ?? [] ), 'value_id' ) ) );
			if ( $values ) {
				$out[ (int) ( $row['attribute_id'] ?? 0 ) ] = array_values( $values );
			}
		}
		return $out;
	}

	/**
	 * How good Shopee finds the listings, and what it wants improved.
	 *
	 * @param int[] $item_ids Up to 48 ids.
	 * @return array<int,array{level:int,tasks:int[]}> item_id => level (1 to 3, 0 = none) and issue types.
	 */
	public function content_quality( array $item_ids ): array {
		$data = $this->post( '/api/v2/product/get_item_content_diagnosis_result', [ 'item_id_list' => array_map( 'intval', array_values( $item_ids ) ) ] );
		$out  = [];
		foreach ( self::list_of( $data['response']['success_item_list'] ?? [] ) as $row ) {
			$out[ (int) ( $row['item_id'] ?? 0 ) ] = [
				'level' => (int) ( $row['quality_level'] ?? 0 ),
				'tasks' => array_map( 'intval', array_column( self::list_of( $row['unfinished_task'] ?? [] ), 'issue_type' ) ),
			];
		}
		return $out;
	}

	/**
	 * Listings that Shopee banned or shows less, and why.
	 *
	 * @param int[] $item_ids Up to 50 ids.
	 * @return array<int,array<string,mixed>> item_id => item_status, deboost, item_status_details, deboost_details.
	 */
	public function violations( array $item_ids ): array {
		$data = $this->get( '/api/v2/product/get_item_violation_info', [ 'item_id_list' => implode( ',', array_map( 'intval', $item_ids ) ) ] );
		return array_column( self::list_of( $data['response']['item_list'] ?? [] ), null, 'item_id' );
	}

	/* ---------- Quảng cáo: chỉ đọc ---------- */

	/** Ads credit left, in the shop's currency. */
	public function ads_balance(): float {
		$data = $this->get( '/api/v2/ads/get_total_balance' );
		return (float) ( $data['response']['total_balance'] ?? 0 );
	}

	/**
	 * Switches of the ads account that can spend more than the budgets say.
	 *
	 * @return array{auto_top_up:bool,campaign_surge:bool}
	 */
	public function ads_toggles(): array {
		$data = $this->get( '/api/v2/ads/get_shop_toggle_info' );
		return [
			'auto_top_up'    => ! empty( $data['response']['auto_top_up'] ),
			'campaign_surge' => ! empty( $data['response']['campaign_surge'] ),
		];
	}

	/**
	 * All ads of the shop on one day, hour by hour.
	 *
	 * @param string $day d-m-Y.
	 * @return array<int,array<string,mixed>>
	 */
	public function ads_hourly( string $day ): array {
		$data = $this->get( '/api/v2/ads/get_all_cpc_ads_hourly_performance', [ 'performance_date' => $day ] );
		return self::list_of( $data['response'] ?? [] );
	}

	/**
	 * Numbers per campaign: day by day for a range, hour by hour for one day.
	 *
	 * @param int[]  $campaign_ids Up to 100 ids.
	 * @param string $from         d-m-Y.
	 * @param string $to           d-m-Y, '' = only $from, per hour.
	 * @return array<int,array<int,array<string,mixed>>> campaign_id => rows.
	 */
	public function ads_campaign_report( array $campaign_ids, string $from, string $to = '' ): array {
		$query = [ 'campaign_id_list' => implode( ',', array_map( 'intval', $campaign_ids ) ) ];
		$data  = '' === $to
			? $this->get( '/api/v2/ads/get_product_campaign_hourly_performance', $query + [ 'performance_date' => $from ] )
			: $this->get(
				'/api/v2/ads/get_product_campaign_daily_performance',
				$query + [
					'start_date' => $from,
					'end_date'   => $to,
				]
			);
		$out   = [];
		// Tài liệu ghi "response" là một danh sách shop; nhận cả khi Shopee trả thẳng một shop.
		$shops = isset( $data['response']['campaign_list'] ) ? [ $data['response'] ] : self::list_of( $data['response'] ?? [] );
		foreach ( $shops as $shop ) {
			foreach ( self::list_of( $shop['campaign_list'] ?? [] ) as $campaign ) {
				$out[ (int) ( $campaign['campaign_id'] ?? 0 ) ] = self::list_of( $campaign['metrics_list'] ?? [] );
			}
		}
		return $out;
	}

	/**
	 * The products of the shop-wide GMV Max campaign over a period.
	 *
	 * @return array<int,array<string,mixed>> item_id => report.
	 */
	public function ads_shop_campaign_items( string $from, string $to ): array {
		$out = [];
		for ( $page = 0; $page < 50; $page++ ) {
			$data = $this->post(
				'/api/v2/ads/get_gms_item_performance',
				[
					'start_date' => $from,
					'end_date'   => $to,
					'offset'     => $page * 100,
					'limit'      => 100,
				]
			);
			$rows = self::list_of( $data['response']['result_list'] ?? [] );
			foreach ( $rows as $row ) {
				$out[ (int) ( $row['item_id'] ?? 0 ) ] = is_array( $row['report'] ?? null ) ? $row['report'] : [];
			}
			if ( ! $rows || empty( $data['response']['has_next_page'] ) ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @return int[] Ids of the product campaigns, up to 5.000.
	 */
	public function ads_campaigns(): array {
		$out = [];
		for ( $page = 0; $page < 50; $page++ ) {
			$data = $this->get(
				'/api/v2/ads/get_product_level_campaign_id_list',
				[
					'ad_type' => 'all',
					'offset'  => $page * 100,
					'limit'   => 100,
				]
			);
			$rows = self::list_of( $data['response']['campaign_list'] ?? [] );
			$out  = array_merge( $out, array_map( 'intval', array_column( $rows, 'campaign_id' ) ) );
			if ( ! $rows || empty( $data['response']['has_next_page'] ) ) {
				break;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param int[] $campaign_ids Up to 100 ids.
	 * @return array<int,array<string,mixed>> campaign_id => common_info, manual_bidding_info, auto_bidding_info, auto_product_ads_info.
	 */
	public function ads_settings( array $campaign_ids ): array {
		$data = $this->get(
			'/api/v2/ads/get_product_level_campaign_setting_info',
			[
				'info_type_list'   => '1,2,3,4',
				'campaign_id_list' => implode( ',', array_map( 'intval', $campaign_ids ) ),
			]
		);
		return array_column( self::list_of( $data['response']['campaign_list'] ?? [] ), null, 'campaign_id' );
	}

	/**
	 * All ads of the shop, day by day.
	 *
	 * @param string $from d-m-Y, at most 6 months ago.
	 * @param string $to   d-m-Y, later than $from, at most one month.
	 * @return array<int,array<string,mixed>>
	 */
	public function ads_daily( string $from, string $to ): array {
		$data = $this->get(
			'/api/v2/ads/get_all_cpc_ads_daily_performance',
			[
				'start_date' => $from,
				'end_date'   => $to,
			]
		);
		return self::list_of( $data['response'] ?? [] );
	}

	/**
	 * The shop-wide GMV Max campaign over a period.
	 *
	 * @return array{campaign_id:int,report:array<string,mixed>}
	 */
	public function ads_shop_campaign( string $from, string $to ): array {
		$data = $this->post(
			'/api/v2/ads/get_gms_campaign_performance',
			[
				'start_date' => $from,
				'end_date'   => $to,
			]
		);
		return [
			'campaign_id' => (int) ( $data['response']['campaign_id'] ?? 0 ),
			'report'      => is_array( $data['response']['report'] ?? null ) ? $data['response']['report'] : [],
		];
	}

	/**
	 * Products Shopee would advertise, with the reason.
	 *
	 * @return array<int,string[]> item_id => tags such as "best selling", "best ROI", "top search".
	 */
	public function ads_recommended_items(): array {
		$data = $this->get( '/api/v2/ads/get_recommended_item_list' );
		$out  = [];
		foreach ( self::list_of( $data['response'] ?? [] ) as $row ) {
			$tags = is_array( $row['sku_tag_list'] ?? null ) ? $row['sku_tag_list'] : [];

			$out[ (int) ( $row['item_id'] ?? 0 ) ] = array_values( array_filter( array_map( 'strval', array_filter( $tags, 'is_scalar' ) ) ) );
		}
		unset( $out[0] );
		return $out;
	}

	/**
	 * ROAS goals Shopee suggests for a product.
	 *
	 * @return array{low:float,mid:float,high:float} 0 = not said. A low goal shows the ad to more people.
	 */
	public function ads_roas_hint( int $item_id ): array {
		$data = $this->get(
			'/api/v2/ads/get_product_recommended_roi_target',
			[
				'reference_id' => self::reference(),
				'item_id'      => $item_id,
			]
		);
		$r    = is_array( $data['response'] ?? null ) ? $data['response'] : [];
		return [
			'low'  => (float) ( $r['lower_bound']['value'] ?? 0 ),
			'mid'  => (float) ( $r['exact']['value'] ?? 0 ),
			'high' => (float) ( $r['upper_bound']['value'] ?? 0 ),
		];
	}

	/**
	 * Daily budget Shopee suggests for a new GMV Max campaign of one product, in major units.
	 *
	 * @return array{min:int,suggested:int,max:int} 0 = not said.
	 */
	public function ads_budget_hint( int $item_id, float $roas ): array {
		$data = $this->get(
			'/api/v2/ads/get_create_product_ad_budget_suggestion',
			[
				'reference_id'       => self::reference(),
				'product_selection'  => 'manual',
				'campaign_placement' => 'all',
				'bidding_method'     => 'auto',
				'roas_target'        => $roas,
				'item_id'            => $item_id,
			]
		);
		$r    = is_array( $data['response']['budget'] ?? null ) ? $data['response']['budget'] : [];
		return [
			'min'       => (int) round( (float) ( $r['min_budget'] ?? 0 ) ),
			'suggested' => (int) round( (float) ( $r['recommended_budget'] ?? 0 ) ),
			'max'       => (int) round( (float) ( $r['max_budget'] ?? 0 ) ),
		];
	}

	/**
	 * Phrases people type on Shopee to find products like this one.
	 *
	 * @return array<int,array{word:string,searches:int,quality:int,bid:int}> AdsKeywords::read().
	 */
	public function ads_keywords( int $item_id ): array {
		$data = $this->get( '/api/v2/ads/get_recommended_keyword_list', [ 'item_id' => $item_id ] );
		return AdsKeywords::read( $data['response']['suggested_keywords'] ?? [] );
	}

	/** Shopee wants a new one with every question of this kind. */
	private static function reference(): string {
		return 'opl-' . bin2hex( random_bytes( 12 ) );
	}

	/**
	 * Change one setting of a campaign. Spends the owner's money: only AdsWriter calls this.
	 *
	 * @param string             $action    One of Client::ADS_ACTIONS.
	 * @param array<string,float> $values    budget (major units) or roas_target.
	 * @param string             $reference The same for the same change, so it can never be made twice.
	 * @throws ApiException On API errors.
	 */
	public function ads_edit( int $campaign_id, string $action, array $values, string $reference ): void {
		$this->write(
			'/api/v2/ads/edit_manual_product_ads',
			[
				'reference_id' => $reference,
				'campaign_id'  => $campaign_id,
				'edit_action'  => $action,
			] + $values
		);
	}

	/**
	 * Start a GMV Max campaign for one product. Spends the owner's money: only AdsWriter calls this.
	 *
	 * @param string $from      d-m-Y.
	 * @param string $to        d-m-Y, '' = no end (then $from has to be today).
	 * @param string $reference The same for the same campaign, so it can never be created twice.
	 * @return int campaign_id.
	 * @throws ApiException On API errors.
	 */
	public function ads_create( int $item_id, int $budget, float $roas, string $from, string $to, string $reference ): int {
		$data = $this->write(
			'/api/v2/ads/create_manual_product_ads',
			[
				'reference_id'   => $reference,
				'budget'         => $budget,
				'start_date'     => $from,
				'end_date'       => $to,
				'bidding_method' => 'auto',
				'item_id'        => $item_id,
				'roas_target'    => $roas,
			]
		);
		$rows = self::list_of( $data['response'] ?? [] );
		return (int) ( $rows[0]['campaign_id'] ?? $data['response']['campaign_id'] ?? 0 );
	}

	/* ---------- Khuyến mãi ---------- */

	/**
	 * Promotions the products are in now or soon, whoever made them.
	 *
	 * @param int[] $item_ids Up to 50.
	 * @return array<int,array<int,array<string,mixed>>> item_id => rows of Shopee, one per variation.
	 */
	public function item_promotions( array $item_ids ): array {
		$data = $this->get( '/api/v2/product/get_item_promotion', [ 'item_id_list' => implode( ',', array_map( 'intval', $item_ids ) ) ] );
		$out  = [];
		foreach ( self::list_of( $data['response']['success_list'] ?? [] ) as $row ) {
			$out[ (int) ( $row['item_id'] ?? 0 ) ] = self::list_of( $row['promotion'] ?? [] );
		}
		return $out;
	}

	/**
	 * Flash sales of the shop itself that run now or will run.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function flash_sales(): array {
		$out = [];
		foreach ( [ 2, 1 ] as $type ) {
			$data = $this->get(
				'/api/v2/shop_flash_sale/get_shop_flash_sale_list',
				[
					'type'   => $type,
					'offset' => 0,
					'limit'  => 50,
				]
			);
			$out  = array_merge( $out, self::list_of( $data['response']['flash_sale_list'] ?? [] ) );
		}
		return $out;
	}

	/**
	 * @return int[] Products of one flash sale of the shop.
	 */
	public function flash_sale_items( string $id ): array {
		$data = $this->get(
			'/api/v2/shop_flash_sale/get_shop_flash_sale_items',
			[
				'flash_sale_id' => $id,
				'offset'        => 0,
				'limit'         => 100,
			]
		);
		return array_values( array_filter( array_map( 'intval', array_column( self::list_of( $data['response']['item_info'] ?? [] ), 'item_id' ) ) ) );
	}

	/**
	 * Vouchers that can be used now or soon, the shop's own and Shopee's.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function vouchers(): array {
		$out = [];
		foreach ( [ 'ongoing', 'upcoming' ] as $status ) {
			$data = $this->get(
				'/api/v2/voucher/get_voucher_list',
				[
					'status'    => $status,
					'page_no'   => 1,
					'page_size' => 100,
				]
			);
			$out  = array_merge( $out, self::list_of( $data['response']['voucher_list'] ?? [] ) );
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>> Shipping channels of the shop.
	 */
	public function channels(): array {
		$data = $this->get( '/api/v2/logistics/get_channel_list' );
		return self::list_of( $data['response']['logistics_channel_list'] ?? [] );
	}

	/**
	 * @param string $bytes JPG or PNG, at most 10 MB.
	 * @param string $ratio Picture::SQUARE, or Picture::TALL for shops Shopee lets use it.
	 * @return string image_id.
	 * @throws ApiException When Shopee refused the picture.
	 */
	public function upload_image( string $bytes, string $mime, string $filename, string $ratio = Picture::SQUARE ): string {
		$fields = Picture::SQUARE === $ratio ? [] : [ 'ratio' => $ratio ];
		$size   = Picture::info( $bytes );
		if ( $size && ! Picture::has_shape( $size[0], $size[1], $ratio ) ) {
			$fields['proc_mode'] = 'padding'; // Ảnh chưa đúng khuôn thì để Shopee thêm viền, đừng cắt mất sản phẩm.
		}
		$data = $this->client->upload_image( $bytes, $mime, $filename, $fields );
		$r    = is_array( $data['response'] ?? null ) ? $data['response'] : [];
		$row  = self::list_of( $r['image_info_list'] ?? [] )[0] ?? [];
		$id   = $r['image_info']['image_id'] ?? $row['image_info']['image_id'] ?? '';
		if ( ! is_string( $id ) || '' === $id ) {
			$reason = is_scalar( $row['message'] ?? null ) ? (string) $row['message'] : '';
			throw new ApiException( 'image_refused', '' !== $reason ? $reason : 'không nhận ảnh ' . $filename );
		}
		return $id;
	}

	/**
	 * Create a product. Sent once: after an unclear answer, look for the product before calling this again.
	 *
	 * @param array<string,mixed> $body add_item body.
	 * @return int item_id.
	 * @throws ApiException On API errors.
	 */
	public function add_item( array $body ): int {
		$data = $this->write( '/api/v2/product/add_item', $body );
		$id   = (int) ( $data['response']['item_id'] ?? 0 );
		if ( $id < 1 ) {
			throw new ApiException( 'empty_body', 'Shopee không trả mã sản phẩm mới.' );
		}
		return $id;
	}

	/**
	 * Give a product that was just created its variations.
	 *
	 * @param array<int,array{name:string,options:array<int,array{name:string,image:string}>}>          $tiers  Up to 2.
	 * @param array<int,array{tier_index:int[],price:int|float,sku:string,stock:int,location:string}> $models Models.
	 * @throws ApiException On API errors.
	 */
	public function init_tier_variation( int $item_id, array $tiers, array $models ): void {
		$body                  = [
			'item_id' => $item_id,
			'model'   => self::new_models( $models ),
		];
		[ $standard, $simple ] = self::tier_formats( $tiers );
		try {
			$this->write( '/api/v2/product/init_tier_variation', $body + [ 'standardise_tier_variation' => $standard ] );
		} catch ( ApiException $e ) {
			if ( 'error_param' !== $e->short_code() ) {
				throw $e;
			}
			$this->write( '/api/v2/product/init_tier_variation', $body + [ 'tier_variation' => $simple ] ); // Kiểu cũ, có shop chưa được chuyển sang kiểu mới.
		}
	}

	/**
	 * Change the options of a listing. Models that are not in $keep disappear from Shopee for good.
	 *
	 * @param array<int,array{id?:int,group?:int,name:string,options:array<int,array{id?:int,name:string,image:string}>}> $tiers All options it should have.
	 * @param array<int,int[]>                                                                                          $keep  model_id => its place in these options.
	 * @throws ApiException On API errors.
	 */
	public function change_options( int $item_id, array $tiers, array $keep ): void {
		$list = [];
		foreach ( $keep as $model_id => $index ) {
			$list[] = [
				'model_id'   => (int) $model_id,
				'tier_index' => array_values( $index ),
			];
		}
		$body                  = [
			'item_id'    => $item_id,
			'model_list' => $list,
		];
		[ $standard, $simple ] = self::tier_formats( $tiers );
		try {
			$this->variation( '/api/v2/product/update_tier_variation', $body + [ 'standardise_tier_variation' => $standard ] );
		} catch ( ApiException $e ) {
			if ( 'error_param' !== $e->short_code() ) {
				throw $e;
			}
			$this->variation( '/api/v2/product/update_tier_variation', $body + [ 'tier_variation' => $simple ] );
		}
	}

	/**
	 * Add variations for options the listing has already.
	 *
	 * @param array<int,array{tier_index:int[],price:int|float,sku:string,stock:int,location:string}> $models Models.
	 * @throws ApiException On API errors.
	 */
	public function add_models( int $item_id, array $models ): void {
		$this->variation(
			'/api/v2/product/add_model',
			[
				'item_id'    => $item_id,
				'model_list' => self::new_models( $models ),
			]
		);
	}

	/**
	 * @param array<string,mixed> $body See Client::VARIATION_PATHS.
	 * @throws ApiException On API errors.
	 */
	private function variation( string $path, array $body ): void {
		$creds = $this->tokens->valid_credentials( $this->env );
		try {
			$this->client->variation_write( $path, $body, $this->shop_id, (string) $creds['access_token'] );
		} catch ( ApiException $e ) {
			if ( ! $e->is_token_error() ) {
				throw $e;
			}
			$creds = $this->tokens->valid_credentials( $this->env, (string) $creds['access_token'] );
			$this->client->variation_write( $path, $body, $this->shop_id, (string) $creds['access_token'] );
		}
	}

	/**
	 * @param array<int,array{tier_index:int[],price:int|float,sku:string,stock:int,location:string}> $models Models.
	 * @return array<int,array<string,mixed>> As Shopee wants them.
	 */
	private static function new_models( array $models ): array {
		$list = [];
		foreach ( $models as $model ) {
			$stock = [ 'stock' => $model['stock'] ];
			if ( '' !== $model['location'] ) {
				$stock['location_id'] = $model['location'];
			}
			$list[] = [
				'tier_index'     => $model['tier_index'],
				'original_price' => $model['price'],
				'model_sku'      => $model['sku'],
				'seller_stock'   => [ $stock ],
			];
		}
		return $list;
	}

	/**
	 * @param array<int,array{id?:int,group?:int,name:string,options:array<int,array{id?:int,name:string,image:string}>}> $tiers Tiers.
	 * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>} standardise_tier_variation, and the older tier_variation.
	 */
	private static function tier_formats( array $tiers ): array {
		$standard = [];
		$simple   = [];
		foreach ( $tiers as $tier ) {
			$new = [];
			$old = [];
			foreach ( $tier['options'] as $option ) {
				$image = '' !== $option['image'] ? $option['image'] : null;
				$new[] = array_filter(
					[
						'variation_option_id'   => $option['id'] ?? 0,
						'variation_option_name' => $option['name'],
						'image_id'              => $image,
					],
					[ self::class, 'is_set' ]
				);
				$old[] = array_filter(
					[
						'option' => $option['name'],
						'image'  => null === $image ? null : [ 'image_id' => $image ],
					],
					[ self::class, 'is_set' ]
				);
			}
			$standard[] = [
				'variation_id'          => $tier['id'] ?? 0,
				'variation_group_id'    => $tier['group'] ?? 0,
				'variation_name'        => $tier['name'],
				'variation_option_list' => $new,
			];
			$simple[]   = [
				'name'        => $tier['name'],
				'option_list' => $old,
			];
		}
		return [ $standard, $simple ];
	}

	/**
	 * @param mixed $value Value.
	 */
	private static function is_set( $value ): bool {
		return null !== $value;
	}

	/* ---------- Ảnh, video, bài của sản phẩm đang bán: chỉ sau khi người quản trị bấm đồng bộ ---------- */

	/**
	 * @param string[] $image_ids In order; the first one is the cover.
	 * @param bool     $changes   The listing shows pictures of another shape now, so Shopee has to be told.
	 * @throws ApiException On API errors.
	 */
	public function set_pictures( int $item_id, array $image_ids, string $ratio = Picture::SQUARE, bool $changes = false ): void {
		$image = [ 'image_id_list' => array_values( $image_ids ) ];
		if ( $changes || Picture::SQUARE !== $ratio ) {
			$image['image_ratio'] = $ratio;
		}
		$this->content( $item_id, [ 'image' => $image ] );
	}

	/**
	 * @param array<int,array<string,mixed>> $fields Parts of an extended description (text, image); [] = plain text.
	 * @throws ApiException On API errors.
	 */
	public function set_description( int $item_id, string $text, array $fields = [] ): void {
		$this->content(
			$item_id,
			$fields ? [
				'description'      => $text,
				'description_type' => 'extended',
				'description_info' => [ 'extended_description' => [ 'field_list' => $fields ] ],
			] : [
				'description'      => $text,
				'description_type' => 'normal',
			]
		);
	}

	/**
	 * @throws ApiException On API errors.
	 */
	public function set_name( int $item_id, string $name ): void {
		$this->content( $item_id, [ 'item_name' => $name ] );
	}

	/**
	 * @param string $upload_id Session of a converted video, '' = take the video away.
	 * @throws ApiException On API errors.
	 */
	public function set_video( int $item_id, string $upload_id ): void {
		$this->content( $item_id, [ 'video_upload_id' => [ $upload_id ] ] );
	}

	/**
	 * @param array<string,mixed> $fields One group of Client::CONTENT_FIELDS.
	 * @throws ApiException On API errors.
	 */
	private function content( int $item_id, array $fields ): void {
		$body  = [ 'item_id' => $item_id ] + $fields;
		$creds = $this->tokens->valid_credentials( $this->env );
		try {
			$this->client->content_write( $body, $this->shop_id, (string) $creds['access_token'] );
		} catch ( ApiException $e ) {
			if ( ! $e->is_token_error() ) {
				throw $e;
			}
			$creds = $this->tokens->valid_credentials( $this->env, (string) $creds['access_token'] );
			$this->client->content_write( $body, $this->shop_id, (string) $creds['access_token'] );
		}
	}

	/**
	 * Open an upload session for a video.
	 *
	 * @return string video_upload_id.
	 * @throws ApiException On API errors.
	 */
	public function start_video( string $md5, int $size ): string {
		$creds = $this->tokens->valid_credentials( $this->env );
		$data  = $this->client->init_video_upload( $md5, $size, $this->shop_id, (string) $creds['access_token'] );
		$id    = $data['response']['video_upload_id'] ?? '';
		if ( ! is_string( $id ) || '' === $id ) {
			throw new ApiException( 'empty_body', 'Shopee không mở được phiên tải video.' );
		}
		return $id;
	}

	/**
	 * @throws ApiException On API errors.
	 */
	public function send_video_part( string $upload_id, int $number, string $bytes ): void {
		$this->client->upload_video_part( $upload_id, $number, $bytes );
	}

	/**
	 * @throws ApiException On API errors.
	 */
	public function finish_video( string $upload_id, int $parts, int $milliseconds ): void {
		try {
			$this->client->complete_video_upload( $upload_id, $parts, $milliseconds );
		} catch ( ApiException $e ) {
			if ( 'error_already_completed' !== $e->short_code() ) {
				throw $e;
			}
		}
	}

	/**
	 * @return array{status:string,message:string} status: INITIATED, TRANSCODING, SUCCEEDED, FAILED, CANCELLED.
	 */
	public function video_status( string $upload_id ): array {
		$data = $this->get( '/api/v2/media_space/get_video_upload_result', [ 'video_upload_id' => $upload_id ] );
		return [
			'status'  => strtoupper( Field::str( $data['response']['status'] ?? '', 32 ) ),
			'message' => Field::str( $data['response']['message'] ?? '', 255 ),
		];
	}

	/** Change only the SKU of a product. */
	public function set_item_sku( int $item_id, string $sku ): void {
		$this->write(
			'/api/v2/product/update_item',
			[
				'item_id'  => $item_id,
				'item_sku' => $sku,
			]
		);
	}

	/**
	 * Change only the SKUs of a product's models.
	 *
	 * @param array<int,string> $skus model_id => SKU, up to 50.
	 */
	public function set_model_skus( int $item_id, array $skus ): void {
		$list = [];
		foreach ( $skus as $model_id => $sku ) {
			$list[] = [
				'model_id'  => (int) $model_id,
				'model_sku' => (string) $sku,
			];
		}
		$this->write(
			'/api/v2/product/update_model',
			[
				'item_id' => $item_id,
				'model'   => $list,
			]
		);
	}

	/**
	 * Show a hidden product to buyers.
	 *
	 * @throws ApiException When Shopee refused.
	 */
	public function publish_item( int $item_id ): void {
		$data = $this->write(
			'/api/v2/product/unlist_item',
			[
				'item_list' => [
					[
						'item_id' => $item_id,
						'unlist'  => false,
					],
				],
			]
		);
		foreach ( self::list_of( $data['response']['failure_list'] ?? [] ) as $row ) {
			throw new ApiException( 'refused', is_scalar( $row['failed_reason'] ?? null ) ? (string) $row['failed_reason'] : 'không rõ lý do' );
		}
	}

	/**
	 * Tracking number of an order, once the shop has arranged the shipment. '' = not yet.
	 *
	 * @throws ApiException On API errors.
	 */
	public function tracking_number( string $order_sn, string $package_number = '' ): string {
		$query = [ 'order_sn' => $order_sn ] + ( '' !== $package_number ? [ 'package_number' => $package_number ] : [] );
		$data  = $this->get( '/api/v2/logistics/get_tracking_number', $query );
		$value = $data['response']['tracking_number'] ?? '';
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * One step of printing the shipping label of one order: "get_shipping_document_parameter",
	 * "create_shipping_document" or "get_shipping_document_result".
	 *
	 * @param array<string,string> $order order_sn, and package_number, tracking_number, shipping_document_type.
	 * @return array<string,mixed> The order's line of result_list.
	 * @throws ApiException On API errors, or when Shopee refuses this order.
	 */
	public function waybill_step( string $step, array $order ): array {
		if ( ! isset( self::WAYBILL_STEPS[ $step ] ) ) {
			throw new ApiException( 'bad_step', 'Bước in phiếu không hợp lệ.' );
		}
		[ $path, $keep ] = self::WAYBILL_STEPS[ $step ];
		$data            = $this->waybill_call( $path, [ 'order_list' => [ self::filled( array_intersect_key( $order, array_flip( $keep ) ) ) ] ] );
		$row             = self::list_of( is_array( $data ) ? ( $data['response']['result_list'] ?? [] ) : [] )[0] ?? [];
		$fail            = is_scalar( $row['fail_error'] ?? null ) ? trim( (string) $row['fail_error'] ) : '';
		if ( '' !== $fail ) {
			throw new ApiException( $fail, is_scalar( $row['fail_message'] ?? null ) ? (string) $row['fail_message'] : '' );
		}
		return $row;
	}

	/**
	 * The label as a PDF file.
	 *
	 * @param array<string,string> $order order_sn, and package_number.
	 * @throws ApiException On API errors.
	 */
	public function waybill_file( array $order, string $type ): string {
		$file = $this->waybill_call(
			'/api/v2/logistics/download_shipping_document',
			[
				'shipping_document_type' => $type,
				'order_list'             => [
					self::filled(
						array_intersect_key(
							$order,
							[
								'order_sn'       => 1,
								'package_number' => 1,
							]
						)
					),
				],
			]
		);
		return is_string( $file ) ? $file : '';
	}

	/**
	 * @param array<string,string> $fields Fields.
	 * @return array<string,string> The ones with a value.
	 */
	private static function filled( array $fields ): array {
		return array_filter(
			$fields,
			static function ( string $value ): bool {
				return '' !== $value;
			}
		);
	}

	/**
	 * @param array<string,mixed> $body Body.
	 * @return array<string,mixed>|string
	 * @throws ApiException On API errors.
	 */
	private function waybill_call( string $path, array $body ) {
		$creds = $this->tokens->valid_credentials( $this->env );
		try {
			return $this->client->waybill( $path, $body, $this->shop_id, (string) $creds['access_token'] );
		} catch ( ApiException $e ) {
			if ( ! $e->is_auth_error() ) {
				throw $e;
			}
			$creds = $this->tokens->valid_credentials( $this->env, (string) $creds['access_token'] );
			return $this->client->waybill( $path, $body, $this->shop_id, (string) $creds['access_token'] );
		}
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
