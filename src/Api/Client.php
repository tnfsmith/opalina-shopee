<?php
/**
 * Low-level Shopee v2 HTTP client. Only paths in the whitelists below can be
 * called: read APIs, the stock (shop_write()), what is needed to list a new
 * product that the owner asked for (shop_write(), upload_image()), and the ad
 * settings the owner approved (ads_write()), the pictures, video and texts of a
 * listing the owner approved (content_write(), upload_video_part()...), the
 * options of a listing the owner approved (variation_write()), and printing the
 * shipping label of an order the shop has already arranged (waybill()). Never
 * changes orders, shipping, or the prices of a product or a variation that is
 * already on Shopee.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Api;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Client {

	/** API đọc gọi bằng GET. */
	const READ_GET_PATHS = [
		'/api/v2/shop/get_shop_info',
		'/api/v2/shop/get_profile',
		'/api/v2/product/get_item_list',
		'/api/v2/product/get_item_base_info',
		'/api/v2/product/get_item_extra_info',
		'/api/v2/product/get_model_list',
		'/api/v2/order/get_order_list',
		'/api/v2/order/get_order_detail',
		'/api/v2/returns/get_return_list',
		'/api/v2/returns/get_return_detail',
		'/api/v2/payment/get_escrow_detail',
		'/api/v2/bundle_deal/get_bundle_deal_list',
		'/api/v2/product/get_category',
		'/api/v2/product/category_recommend',
		'/api/v2/product/get_attribute_tree',
		'/api/v2/product/get_brand_list',
		'/api/v2/product/get_item_limit',
		'/api/v2/logistics/get_channel_list',
		'/api/v2/logistics/get_tracking_number',
		'/api/v2/product/get_recommend_attribute',
		'/api/v2/product/get_item_violation_info',
		'/api/v2/ads/get_total_balance',
		'/api/v2/ads/get_product_level_campaign_id_list',
		'/api/v2/ads/get_product_level_campaign_setting_info',
		'/api/v2/ads/get_all_cpc_ads_daily_performance',
		'/api/v2/ads/get_all_cpc_ads_hourly_performance',
		'/api/v2/ads/get_product_campaign_daily_performance',
		'/api/v2/ads/get_product_campaign_hourly_performance',
		'/api/v2/ads/get_shop_toggle_info',
		'/api/v2/ads/get_recommended_item_list',
		'/api/v2/ads/get_product_recommended_roi_target',
		'/api/v2/ads/get_create_product_ad_budget_suggestion',
		'/api/v2/ads/get_recommended_keyword_list',
		'/api/v2/product/get_item_promotion',
		'/api/v2/shop_flash_sale/get_shop_flash_sale_list',
		'/api/v2/shop_flash_sale/get_shop_flash_sale_items',
		'/api/v2/voucher/get_voucher_list',
		'/api/v2/media_space/get_video_upload_result',
	];

	/** API đọc nhưng Shopee yêu cầu POST. */
	const READ_POST_PATHS = [
		'/api/v2/payment/get_escrow_detail_batch',
		'/api/v2/product/get_item_content_diagnosis_result',
		'/api/v2/ads/get_gms_campaign_performance',
		'/api/v2/ads/get_gms_item_performance',
	];

	/** Ghi tồn kho (Stock\StockSync, chỉ khi bật trong trang Tồn kho): số tuyệt đối nên gửi lại không sao. */
	const WRITE_PATHS = [
		'/api/v2/product/update_stock',
	];

	/**
	 * Ghi sản phẩm (Catalog\*, chỉ khi người dùng bấm nút). Không bao giờ tự gửi lại: gửi lại là tạo trùng sản phẩm.
	 * Giá trị là các trường được phép ở lớp ngoài cùng, null = không giới hạn (sản phẩm mới). update_item và
	 * update_model ở đây chỉ được sửa SKU của sản phẩm đang bán; ảnh, bài đăng đi đường riêng: content_write().
	 */
	const CATALOG_PATHS = [
		'/api/v2/product/add_item'            => null,
		'/api/v2/product/init_tier_variation' => null,
		'/api/v2/product/update_item'         => [ 'item_id', 'item_sku' ],
		'/api/v2/product/update_model'        => [ 'item_id', 'model' ],
		'/api/v2/product/unlist_item'         => [ 'item_list' ],
	];

	/** Các trường được phép của mỗi phân loại trong update_model. */
	const MODEL_FIELDS = [ 'model_id', 'model_sku' ];

	/**
	 * Sửa ảnh, video, tên, mô tả của sản phẩm đang bán (Catalog\SyncWriter, chỉ khi người quản trị đã xem trước và bấm
	 * đồng bộ sản phẩm đó). Mỗi lần gửi đúng một nhóm dưới đây, để Shopee từ chối nhóm này thì nhóm khác không bị kéo theo.
	 * Không có giá, tồn kho, SKU, phân loại, trạng thái.
	 */
	const CONTENT_PATH = '/api/v2/product/update_item';

	const CONTENT_FIELDS = [
		'image'           => [ 'image' ],
		'description'     => [ 'description', 'description_type', 'description_info' ],
		'item_name'       => [ 'item_name' ],
		'video_upload_id' => [ 'video_upload_id' ],
	];

	/**
	 * Thêm, bớt phân loại của sản phẩm đang bán (Catalog\VariationWriter, chỉ khi người quản trị đã xem trước và bấm ghi).
	 * update_tier_variation nhận danh sách phân loại được giữ: phân loại không có trong đó sẽ mất, nên không bao giờ gửi
	 * danh sách rỗng. Phân loại được giữ chỉ gửi mã và vị trí, không gửi giá, tồn, SKU; giá chỉ có ở phân loại mới.
	 */
	const VARIATION_PATHS = [
		'/api/v2/product/update_tier_variation' => [ 'item_id', 'model_list', 'standardise_tier_variation', 'tier_variation' ],
		'/api/v2/product/add_model'             => [ 'item_id', 'model_list' ],
	];

	/** Các trường bắt buộc, và cũng là các trường duy nhất, của mỗi phân loại. */
	const VARIATION_FIELDS = [
		'/api/v2/product/update_tier_variation' => [ 'model_id', 'tier_index' ],
		'/api/v2/product/add_model'             => [ 'tier_index', 'original_price', 'model_sku', 'seller_stock' ],
	];

	/**
	 * Ghi quảng cáo (Ads\AdsWriter, chỉ khi người quản trị bấm áp dụng một đề xuất): tiêu tiền thật nên chỉ có đúng các
	 * trường và việc dưới đây. Không có xóa, không có dừng hẳn, vì hai việc đó không quay lại được.
	 */
	const ADS_PATHS = [
		'/api/v2/ads/edit_manual_product_ads'   => [ 'reference_id', 'campaign_id', 'edit_action', 'budget', 'roas_target' ],
		'/api/v2/ads/create_manual_product_ads' => [ 'reference_id', 'budget', 'start_date', 'end_date', 'bidding_method', 'item_id', 'roas_target' ],
	];

	const ADS_ACTIONS = [ 'pause', 'resume', 'change_budget', 'change_roas_target' ];

	/**
	 * Phiếu gửi hàng (Sync\WaybillSync, chỉ khi bật ở Cài đặt): in lại phiếu của đơn shop đã chuẩn bị hàng. Không đổi
	 * trạng thái đơn hay vận chuyển; mỗi đơn chỉ được có các trường dưới đây.
	 */
	const WAYBILL_PATHS = [
		'/api/v2/logistics/get_shipping_document_parameter',
		'/api/v2/logistics/create_shipping_document',
		'/api/v2/logistics/get_shipping_document_result',
		'/api/v2/logistics/download_shipping_document',
	];

	const WAYBILL_FIELDS = [ 'order_sn', 'package_number', 'tracking_number', 'shipping_document_type' ];

	/** Tải ảnh lên (public, multipart). */
	const UPLOAD_PATH = '/api/v2/media_space/upload_image';

	/** Tải video lên: mở phiên (shop), gửi từng phần (public, multipart), báo đã gửi đủ (public). */
	const VIDEO_INIT_PATH = '/api/v2/media_space/init_video_upload';
	const VIDEO_PART_PATH = '/api/v2/media_space/upload_video_part';
	const VIDEO_DONE_PATH = '/api/v2/media_space/complete_video_upload';

	/** API lấy/làm mới token (public, POST). */
	const AUTH_PATHS = [
		'/api/v2/auth/token/get',
		'/api/v2/auth/access_token/get',
	];

	const MAX_BODY = 10485760;

	/** @var string */
	private $env;

	/** @var int */
	private $partner_id;

	/** @var string */
	private $partner_key;

	/** @var callable(string,string,?string,string):array{0:int,1:string} */
	private $transport;

	/** @var int */
	private $max_retries;

	/**
	 * @param callable|null $transport fn(method, url, body|null, content type): [status, body].
	 * @throws SyncException When the partner credentials are missing.
	 */
	public function __construct( string $env, int $partner_id, string $partner_key, ?callable $transport = null, int $max_retries = 2 ) {
		if ( $partner_id < 1 || '' === $partner_key ) {
			throw new SyncException( 'Chưa có Partner ID và Partner Key cho môi trường này.' );
		}
		$this->env         = Environment::check( $env );
		$this->partner_id  = $partner_id;
		$this->partner_key = $partner_key;
		$this->transport   = $transport ?? [ self::class, 'wp_transport' ];
		$this->max_retries = max( 0, $max_retries );
	}

	/**
	 * Public-level POST (token exchange / refresh).
	 *
	 * @param array<string,mixed> $body JSON body.
	 * @return array<string,mixed>
	 * @throws SyncException When the path is not allowed.
	 */
	public function auth_post( string $path, array $body ): array {
		if ( ! in_array( $path, self::AUTH_PATHS, true ) ) {
			throw new SyncException( 'API không nằm trong danh sách cho phép.' );
		}
		return $this->send( 'POST', $path, $this->public_query( $path ), self::json( $body ) );
	}

	/**
	 * Shop-level read request.
	 *
	 * @param array<string,mixed> $params Query (GET) or JSON body (POST).
	 * @return array<string,mixed>
	 * @throws SyncException When the path is not allowed.
	 */
	public function shop_request( string $method, string $path, array $params, int $shop_id, string $access_token ): array {
		$method  = strtoupper( $method );
		$allowed = 'GET' === $method ? self::READ_GET_PATHS : ( 'POST' === $method ? self::READ_POST_PATHS : [] );
		if ( ! in_array( $path, $allowed, true ) ) {
			throw new SyncException( 'API không nằm trong danh sách chỉ đọc được phép.' );
		}
		return $this->shop_call( $method, $path, $params, $shop_id, $access_token );
	}

	/**
	 * Shop-level write request (POST).
	 *
	 * @param array<string,mixed> $body JSON body.
	 * @return array<string,mixed>
	 * @throws SyncException When the path or a field is not allowed.
	 */
	public function shop_write( string $path, array $body, int $shop_id, string $access_token ): array {
		if ( in_array( $path, self::WRITE_PATHS, true ) ) {
			return $this->shop_call( 'POST', $path, $body, $shop_id, $access_token );
		}
		if ( ! array_key_exists( $path, self::CATALOG_PATHS ) ) {
			throw new SyncException( 'API không nằm trong danh sách ghi được phép.' );
		}
		$fields = self::CATALOG_PATHS[ $path ];
		$extra  = null === $fields ? [] : array_diff( array_keys( $body ), $fields );
		if ( '/api/v2/product/update_model' === $path ) {
			foreach ( (array) ( $body['model'] ?? [] ) as $model ) {
				$extra = array_merge( $extra, array_diff( array_keys( (array) $model ), self::MODEL_FIELDS ) );
			}
		}
		if ( $extra ) {
			throw new SyncException( 'Không được phép ghi trường này lên Shopee: ' . implode( ', ', $extra ) . '.' );
		}
		return $this->shop_call( 'POST', $path, $body, $shop_id, $access_token, 0 );
	}

	/**
	 * Change the pictures, the description, the name or the video of a listing. One of them at a time, and nothing else.
	 *
	 * @param array<string,mixed> $body item_id and the fields of one group of CONTENT_FIELDS.
	 * @return array<string,mixed>
	 * @throws SyncException When a field is not allowed.
	 */
	public function content_write( array $body, int $shop_id, string $access_token ): array {
		$sent = array_diff( array_keys( $body ), [ 'item_id' ] );
		foreach ( self::CONTENT_FIELDS as $main => $fields ) {
			if ( ! in_array( $main, $sent, true ) || array_diff( $sent, $fields ) ) {
				continue;
			}
			if ( (int) ( $body['item_id'] ?? 0 ) < 1 || ( 'image' === $main && ( array_diff( array_keys( (array) $body['image'] ), [ 'image_id_list', 'image_ratio' ] ) || empty( $body['image']['image_id_list'] ) ) ) ) {
				break;
			}
			return $this->shop_call( 'POST', self::CONTENT_PATH, $body, $shop_id, $access_token, 0 );
		}
		throw new SyncException( 'Không được phép ghi các trường này lên sản phẩm đang bán: ' . implode( ', ', $sent ) . '.' );
	}

	/**
	 * Take options away from a listing, or add variations to it. Sent once.
	 *
	 * @param array<string,mixed> $body JSON body.
	 * @return array<string,mixed>
	 * @throws SyncException When the path or a field is not allowed, or when no variation would be left.
	 */
	public function variation_write( string $path, array $body, int $shop_id, string $access_token ): array {
		$fields = self::VARIATION_PATHS[ $path ] ?? null;
		if ( null === $fields ) {
			throw new SyncException( 'API không nằm trong danh sách ghi phân loại được phép.' );
		}
		$extra = array_diff( array_keys( $body ), $fields );
		$list  = is_array( $body['model_list'] ?? null ) ? $body['model_list'] : [];
		$short = (int) ( $body['item_id'] ?? 0 ) < 1 || ! $list;
		foreach ( $list as $model ) {
			$has   = array_keys( (array) $model );
			$extra = array_merge( $extra, array_diff( $has, self::VARIATION_FIELDS[ $path ] ) );
			$short = $short || array_diff( self::VARIATION_FIELDS[ $path ], $has ) || ( isset( $model['model_id'] ) && (int) $model['model_id'] < 1 );
		}
		if ( $extra ) {
			throw new SyncException( 'Không được phép ghi trường này lên phân loại: ' . implode( ', ', array_unique( $extra ) ) . '.' );
		}
		if ( $short ) {
			throw new SyncException( 'Danh sách phân loại gửi lên Shopee bị thiếu nên không gửi.' );
		}
		return $this->shop_call( 'POST', $path, $body, $shop_id, $access_token, 0 );
	}

	/**
	 * Change or create an ad campaign. Sent once: reference_id keeps Shopee from doing the same thing twice.
	 *
	 * @param array<string,mixed> $body JSON body.
	 * @return array<string,mixed>
	 * @throws SyncException When the path, a field or the action is not allowed.
	 */
	public function ads_write( string $path, array $body, int $shop_id, string $access_token ): array {
		$fields = self::ADS_PATHS[ $path ] ?? null;
		if ( null === $fields ) {
			throw new SyncException( 'API không nằm trong danh sách ghi quảng cáo được phép.' );
		}
		$extra = array_diff( array_keys( $body ), $fields );
		if ( $extra ) {
			throw new SyncException( 'Không được phép ghi trường này lên quảng cáo: ' . implode( ', ', $extra ) . '.' );
		}
		if ( isset( $body['edit_action'] ) && ! in_array( $body['edit_action'], self::ADS_ACTIONS, true ) ) {
			throw new SyncException( 'Không được phép làm việc này với chiến dịch quảng cáo.' );
		}
		if ( '' === (string) ( $body['reference_id'] ?? '' ) ) {
			throw new SyncException( 'Thiếu mã chống gửi trùng cho quảng cáo.' );
		}
		return $this->shop_call( 'POST', $path, $body, $shop_id, $access_token, 0 );
	}

	/**
	 * One step of printing a shipping label. The download returns the file itself.
	 *
	 * @param array<string,mixed> $body order_list, and shipping_document_type for the download.
	 * @return array<string,mixed>|string JSON answer, or the bytes of the file for the download.
	 * @throws SyncException When the path or a field is not allowed.
	 * @throws ApiException On API errors.
	 */
	public function waybill( string $path, array $body, int $shop_id, string $access_token ) {
		if ( ! in_array( $path, self::WAYBILL_PATHS, true ) ) {
			throw new SyncException( 'API không nằm trong danh sách in phiếu được phép.' );
		}
		$extra = array_diff( array_keys( $body ), [ 'order_list', 'shipping_document_type' ] );
		foreach ( (array) ( $body['order_list'] ?? [] ) as $order ) {
			$extra = array_merge( $extra, array_diff( array_keys( (array) $order ), self::WAYBILL_FIELDS ) );
		}
		if ( $extra || empty( $body['order_list'] ) ) {
			throw new SyncException( 'Không được phép gửi trường này khi in phiếu: ' . implode( ', ', $extra ) . '.' );
		}
		if ( '/api/v2/logistics/download_shipping_document' !== $path ) {
			return $this->shop_call( 'POST', $path, $body, $shop_id, $access_token );
		}
		if ( $shop_id < 1 || '' === $access_token ) {
			throw new SyncException( 'Shop chưa được kết nối.' );
		}
		$ts     = time();
		$query  = [
			'partner_id'   => $this->partner_id,
			'timestamp'    => $ts,
			'access_token' => $access_token,
			'shop_id'      => $shop_id,
			'sign'         => Signer::sign( $this->partner_id, $path, $ts, $this->partner_key, $access_token, (string) $shop_id ),
		];
		$result = call_user_func( $this->transport, 'POST', Environment::api_host( $this->env ) . $path . '?' . self::build_query( $query ), self::json( $body ), 'application/json' );
		$raw    = (string) $result[1];
		if ( 0 === strpos( ltrim( substr( $raw, 0, 16 ) ), '%PDF' ) && (int) $result[0] >= 200 && (int) $result[0] < 300 ) {
			return $raw;
		}
		self::decode( (int) $result[0], $raw ); // Lỗi của Shopee là JSON: báo đúng lỗi đó.
		throw new ApiException( 'not_pdf', 'Shopee không trả tệp PDF của phiếu.', '', (int) $result[0] );
	}

	/**
	 * Upload a picture to Shopee's media space. It belongs to no product until add_item or update_item uses its id.
	 *
	 * @param string               $bytes  File content (JPG or PNG).
	 * @param array<string,string> $fields scene (normal|desc), ratio (1:1|3:4), proc_mode (padding|crop).
	 * @return array<string,mixed>
	 * @throws ApiException On API errors.
	 */
	public function upload_image( string $bytes, string $mime, string $filename, array $fields = [] ): array {
		return $this->upload( self::UPLOAD_PATH, $fields + [ 'scene' => 'normal' ], 'image', $bytes, $mime, $filename );
	}

	/**
	 * Open an upload session for a video.
	 *
	 * @param string $md5 Of the whole file.
	 * @return array<string,mixed>
	 * @throws ApiException On API errors.
	 */
	public function init_video_upload( string $md5, int $size, int $shop_id, string $access_token ): array {
		return $this->shop_call(
			'POST',
			self::VIDEO_INIT_PATH,
			[
				'file_md5'  => $md5,
				'file_size' => $size,
			],
			$shop_id,
			$access_token
		);
	}

	/**
	 * One part of a video. Sending a part again replaces it.
	 *
	 * @param string $bytes Exactly 4 MB, except for the last part.
	 * @return array<string,mixed>
	 * @throws ApiException On API errors.
	 */
	public function upload_video_part( string $upload_id, int $number, string $bytes ): array {
		$fields = [
			'video_upload_id' => $upload_id,
			'part_seq'        => (string) $number,
			'content_md5'     => md5( $bytes ),
		];
		return $this->upload( self::VIDEO_PART_PATH, $fields, 'part_content', $bytes, 'application/octet-stream', 'part-' . $number );
	}

	/**
	 * Every part is there: Shopee starts to convert the video.
	 *
	 * @param int $milliseconds How long the upload took.
	 * @return array<string,mixed>
	 * @throws ApiException On API errors.
	 */
	public function complete_video_upload( string $upload_id, int $parts, int $milliseconds ): array {
		$body = [
			'video_upload_id' => $upload_id,
			'part_seq_list'   => range( 0, max( 0, $parts - 1 ) ),
			'report_data'     => [ 'upload_cost' => max( 1, $milliseconds ) ],
		];
		return $this->send( 'POST', self::VIDEO_DONE_PATH, $this->public_query( self::VIDEO_DONE_PATH ), self::json( $body ) );
	}

	/**
	 * Multipart request signed without the shop's token.
	 *
	 * @param array<string,string> $fields Text fields.
	 * @param string               $file   Name of the file field.
	 * @return array<string,mixed>
	 * @throws ApiException On API errors.
	 */
	private function upload( string $path, array $fields, string $file, string $bytes, string $mime, string $filename ): array {
		$boundary = 'opl' . bin2hex( random_bytes( 16 ) );
		$filename = (string) preg_replace( '/[^A-Za-z0-9._-]/', '-', $filename );
		$payload  = '';
		foreach ( $fields as $name => $value ) {
			$payload .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
		}
		$payload .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$file}\"; filename=\"{$filename}\"\r\nContent-Type: {$mime}\r\n\r\n{$bytes}\r\n--{$boundary}--\r\n";
		return $this->send( 'POST', $path, $this->public_query( $path ), $payload, 'multipart/form-data; boundary=' . $boundary );
	}

	/**
	 * @return array<string,mixed> Query of a call that needs no token.
	 */
	private function public_query( string $path ): array {
		$ts = time();
		return [
			'partner_id' => $this->partner_id,
			'timestamp'  => $ts,
			'sign'       => Signer::sign( $this->partner_id, $path, $ts, $this->partner_key ),
		];
	}

	/**
	 * @param array<string,mixed> $params  Query (GET) or JSON body (POST).
	 * @param int|null            $retries See send().
	 * @return array<string,mixed>
	 * @throws SyncException When the shop is not connected.
	 */
	private function shop_call( string $method, string $path, array $params, int $shop_id, string $access_token, ?int $retries = null ): array {
		if ( $shop_id < 1 || '' === $access_token ) {
			throw new SyncException( 'Shop chưa được kết nối.' );
		}
		$ts    = time();
		$query = [
			'partner_id'   => $this->partner_id,
			'timestamp'    => $ts,
			'access_token' => $access_token,
			'shop_id'      => $shop_id,
			'sign'         => Signer::sign( $this->partner_id, $path, $ts, $this->partner_key, $access_token, (string) $shop_id ),
		];
		if ( 'GET' === $method ) {
			return $this->send( 'GET', $path, $query + $params, null );
		}
		return $this->send( 'POST', $path, $query, self::json( $params ), 'application/json', $retries );
	}

	/**
	 * @param array<string,mixed> $body Body.
	 */
	private static function json( array $body ): string {
		return (string) wp_json_encode( (object) $body );
	}

	/**
	 * @param array<string,mixed> $query   Query parameters.
	 * @param int|null            $retries Attempts after a transient error (null = the client's default).
	 * @return array<string,mixed>
	 * @throws ApiException On API or transport errors.
	 */
	private function send( string $method, string $path, array $query, ?string $payload, string $type = 'application/json', ?int $retries = null ): array {
		$url     = Environment::api_host( $this->env ) . $path . '?' . self::build_query( $query );
		$retries = $retries ?? $this->max_retries;
		$attempt = 0;
		while ( true ) {
			try {
				$result = call_user_func( $this->transport, $method, $url, $payload, $type );
				return self::decode( (int) $result[0], (string) $result[1] );
			} catch ( ApiException $e ) {
				if ( ! $e->is_retryable() || $e->is_rate_limited() || $attempt >= $retries ) {
					throw $e;
				}
				++$attempt;
				sleep( $attempt );
			}
		}
	}

	/**
	 * Build a query string. Arrays become repeated keys (item_status=A&item_status=B),
	 * booleans become "true"/"false".
	 *
	 * @param array<string,mixed> $params Params.
	 */
	public static function build_query( array $params ): string {
		$parts = [];
		foreach ( $params as $key => $value ) {
			$values = is_array( $value ) ? $value : [ $value ];
			foreach ( $values as $item ) {
				if ( is_bool( $item ) ) {
					$item = $item ? 'true' : 'false';
				}
				$parts[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $item );
			}
		}
		return implode( '&', $parts );
	}

	/**
	 * @return array<string,mixed>
	 * @throws ApiException When the response is an error or not JSON.
	 */
	public static function decode( int $status, string $raw ): array {
		if ( '' === trim( $raw ) ) {
			throw new ApiException( 'empty_body', 'Shopee trả phản hồi rỗng (HTTP ' . $status . ').', '', $status );
		}
		if ( strlen( $raw ) > self::MAX_BODY ) {
			throw new ApiException( 'body_too_large', 'Phản hồi Shopee quá lớn.', '', $status );
		}
		$data = json_decode( $raw, true, 512, JSON_BIGINT_AS_STRING );
		if ( ! is_array( $data ) ) {
			throw new ApiException( 'invalid_json', 'Shopee trả dữ liệu không phải JSON (HTTP ' . $status . ').', '', $status );
		}
		$error = isset( $data['error'] ) && is_scalar( $data['error'] ) ? trim( (string) $data['error'] ) : '';
		if ( '' !== $error || $status >= 400 || $status < 200 ) {
			$message = isset( $data['message'] ) && is_scalar( $data['message'] ) ? (string) $data['message'] : '';
			$request = isset( $data['request_id'] ) && is_scalar( $data['request_id'] ) ? (string) $data['request_id'] : '';
			throw new ApiException( '' !== $error ? $error : 'http_' . $status, $message, $request, $status );
		}
		return $data;
	}

	/**
	 * Default transport using the WordPress HTTP API.
	 *
	 * @return array{0:int,1:string}
	 * @throws ApiException On transport errors.
	 */
	public static function wp_transport( string $method, string $url, ?string $body, string $type = 'application/json' ): array {
		$args = [
			'method'              => $method,
			'timeout'             => 'application/json' === $type ? 25 : 60,
			'redirection'         => 0,
			'sslverify'           => true,
			'limit_response_size' => self::MAX_BODY,
			'user-agent'          => 'OpalinaShopeeSync/' . ( defined( 'OPL_SHOPEE_VERSION' ) ? OPL_SHOPEE_VERSION : 'dev' ) . '; WordPress',
			'headers'             => [ 'Accept' => 'application/json' ],
		];
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = $type;
			$args['body']                    = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			// Không đưa URL (có access_token) vào thông báo lỗi.
			$message = preg_replace( '/https?:\/\/\S+/', '[url]', $response->get_error_message() );
			throw new ApiException( 'transport', 'Không kết nối được Shopee: ' . $message );
		}
		return [ (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) ];
	}
}
