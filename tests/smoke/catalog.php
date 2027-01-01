<?php
/**
 * Smoke test of "Ghép 2 sàn" on a real WordPress + WooCommerce + MySQL, with a fake Shopee and a fake AI gateway behind
 * the WordPress HTTP API: a product goes from Shopee to Woo and another one from Woo to Shopee, all through the admin
 * page and its buttons. Run by CI after stock.php, on the same throwaway site:
 *
 *   wp eval-file tests/smoke/catalog.php
 *
 * @package OpalinaShopeeSync
 */

use Opalina\ShopeeSync\Admin\Admin;
use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\Pages\AdsPage;
use Opalina\ShopeeSync\Admin\Pages\AiPage;
use Opalina\ShopeeSync\Admin\Pages\CatalogPage;
use Opalina\ShopeeSync\Admin\Pages\CostForm;
use Opalina\ShopeeSync\Admin\Pages\DashboardPage;
use Opalina\ShopeeSync\Admin\Pages\FinancePage;
use Opalina\ShopeeSync\Admin\Pages\OrdersPage;
use Opalina\ShopeeSync\Admin\Pages\ProductsPage;
use Opalina\ShopeeSync\Admin\Pages\StockPage;
use Opalina\ShopeeSync\Admin\Pages\SyncPage;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Ai\AiPrompts;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Sync\ProductSync;
use Opalina\ShopeeSync\Sync\Scheduler;

require __DIR__ . '/lib.php';

/** Ảnh vẽ bằng máy: mỗi tên một hình khác hẳn nhau, cùng tên thì giống nhau dù khác cỡ. */
function opl_smoke_photo( string $name, int $width, int $height = 0, string $type = 'png' ): string {
	$height = $height ? $height : $width;
	$seed   = array_values( unpack( 'C*', md5( $name, true ) . md5( 'hai' . $name, true ) ) );
	$canvas = imagecreatetruecolor( $width, $height );
	$back   = 0 === strpos( $name, 'trang' ) ? [ 252, 252, 252 ] : [ 244, 241, 236 ];
	imagefilledrectangle( $canvas, 0, 0, $width, $height, imagecolorallocate( $canvas, $back[0], $back[1], $back[2] ) );
	$side = min( $width, $height );
	for ( $i = 0; $i < 25; $i += 5 ) {
		$x = (int) ( $width / 2 + ( $seed[ $i ] / 255 - 0.5 ) * 0.5 * $side );
		$y = (int) ( $height / 2 + ( $seed[ $i + 1 ] / 255 - 0.5 ) * 0.5 * $side );
		imagefilledellipse( $canvas, $x, $y, (int) ( 0.4 * $side ), (int) ( ( 0.2 + $seed[ $i ] / 1000 ) * $side ), imagecolorallocate( $canvas, $seed[ $i + 2 ], $seed[ $i + 3 ], $seed[ $i + 4 ] ) );
	}
	ob_start();
	call_user_func( 'image' . $type, $canvas );
	return (string) ob_get_clean();
}

/** Shopee và cổng AI giả lập. */
final class Opl_Smoke_Catalog {

	/** @var array<int,array{base:array<string,mixed>,tiers:array<int,mixed>,models:array<int,array<string,mixed>>}> */
	public $items = [];

	/** @var array<string,array<int,array<string,mixed>>> path => bodies of the write calls. */
	public $writes = [];

	/** @var string[] */
	public $unknown = [];

	/** @var string[] Questions the AI got. */
	public $asked = [];

	/** @var array<int,array{0:string,1:int,2:bool}> Reasoning level, output limit and stream of the same questions. */
	public $tuned = [];

	/** @var string[] Authorization headers the AI got. */
	public $keys = [];

	/** @var bool[] Was the certificate of the AI gateway checked? */
	public $verify = [];

	/** @var int Daily budget of ad campaign 11. */
	public $ad_budget = 100000;

	/** @var int */
	public $uploads = 0;

	/** @var array<string,string> Files on Shopee's picture server, id => bytes. */
	public $files = [];

	/** @var array<int,array{0:int,1:int,2:string,3:int}> Width, height, type and bytes of every picture the shop got. */
	public $sent = [];

	/** @var array<string,string> Field of update_item => error Shopee answers. */
	public $refuse = [];

	/** @var string Error Shopee answers to update_tier_variation. */
	public $refuse_tiers = '';

	/** @var string[] What Shopee says to the next calls of add_model instead of doing it. */
	public $refuse_add = [];

	/** @var array<int,array<int,array<string,mixed>>> item_id => rows of get_item_promotion. */
	public $promos = [];

	/** @var array<string,string> Files in the bucket of Cloudflare R2, path => bytes. */
	public $bucket = [];

	/** @var array<string,string> Files in a second bucket. */
	public $second = [];

	/** @var string[] What was read from the bucket. */
	public $reads = [];

	/** @var int Answer of a broken bucket, 0 = it works. */
	public $bucket_error = 0;

	/** @var int How often Shopee still answers with the pictures from before the next change. */
	public $stale = 0;

	/** @var array<int,array<string,mixed>> Item => those pictures. */
	private $before = [];

	/** @var int[] Bytes of every part of a video. */
	public $parts = [];

	/** @var int How often Shopee says it is still converting the video. */
	public $converting = 1;

	/** @var string Body of the request being answered. */
	private $body = '';

	public function __construct() {
		foreach ( [ 'a' => 1200, 'b' => 1200, 'c' => 800, 'd' => 900 ] as $id => $size ) {
			$this->files[ $id ] = opl_smoke_photo( $id, $size );
		}
	}

	/** @param string[] $ids Pictures. */
	public static function images( array $ids ): array {
		return [
			'image_id_list'  => $ids,
			'image_url_list' => array_map( static function ( $id ) { return 'https://cf.shopee.vn/file/' . $id; }, $ids ),
			'image_ratio'    => '1:1',
		];
	}

	public static function stock( int $stock ): array {
		return [
			'summary_info' => [ 'total_available_stock' => $stock, 'total_reserved_stock' => 0 ],
			'seller_stock' => [ [ 'stock' => $stock ] ],
		];
	}

	public static function model( int $id, int $index, string $sku, int $price, int $stock ): array {
		return [
			'model_id'      => $id,
			'tier_index'    => [ $index ],
			'model_sku'     => $sku,
			'price_info'    => [ [ 'currency' => 'VND', 'original_price' => $price, 'current_price' => $price - 50000 ] ],
			'stock_info_v2' => self::stock( $stock ),
		];
	}

	/**
	 * @param mixed               $short Short-circuit value.
	 * @param array<string,mixed> $args  Request.
	 * @return mixed
	 */
	public function http( $short, $args, $url ) {
		if ( false !== $short ) {
			return $short; // Đã có nơi khác trả lời, ví dụ Canva giả trong decor.php.
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( 'cf.shopee.vn' === $host || 'cvf.shopee.vn' === $host ) {
			$file = $this->files[ basename( $path ) ] ?? '';
			if ( ! empty( $args['filename'] ) ) {
				file_put_contents( $args['filename'], $file );
			}
			return self::answer( empty( $args['filename'] ) ? $file : '', '' === $file ? 404 : 200 );
		}
		if ( '9router.aivnd.com' === $host || '192.168.1.10' === $host ) {
			$this->keys[]   = $args['headers']['Authorization'] ?? '';
			$this->verify[] = $args['sslverify'];
			return self::answer( $this->ai( $path, (string) ( $args['body'] ?? '' ) ), 200 );
		}
		if ( 'r2.cloudflarestorage.com' === substr( $host, 33 ) ) {
			return $this->r2( $path, $args );
		}
		if ( false === strpos( $host, 'shopee' ) ) {
			return new WP_Error( 'smoke', 'Không gọi mạng khi chạy thử.' );
		}
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$data = 'POST' === $args['method'] ? (array) json_decode( (string) $args['body'], true ) : $query;
		$this->body = 'POST' === $args['method'] ? (string) $args['body'] : '';
		if ( 'POST' === $args['method'] ) {
			$this->writes[ $path ][] = $data;
		}
		foreach ( '/api/v2/product/update_item' === $path ? $this->refuse : [] as $field => $error ) {
			if ( isset( $data[ $field ] ) ) {
				return self::answer( (string) wp_json_encode( [ 'error' => $error, 'message' => 'Item is locked.' ] ), 200 );
			}
		}
		if ( $this->refuse_tiers && '/api/v2/product/update_tier_variation' === $path ) {
			return self::answer( (string) wp_json_encode( [ 'error' => $this->refuse_tiers, 'message' => 'Item is in promotion.' ] ), 200 );
		}
		if ( $this->refuse_add && '/api/v2/product/add_model' === $path ) {
			return self::answer( (string) wp_json_encode( [ 'error' => 'product.error_param', 'message' => array_shift( $this->refuse_add ) ] ), 200 );
		}
		return self::answer( (string) wp_json_encode( [ 'error' => '', 'response' => $this->shopee( $path, $data ) ] ), 200 );
	}

	/** A bucket that wants every request signed, over exactly the bytes that were sent. */
	private function r2( string $path, array $args ): array {
		$head = $args['headers'];
		$body = (string) ( $args['body'] ?? '' );
		if ( $this->bucket_error ) {
			return self::answer( '<Error><Code>InternalError</Code></Error>', $this->bucket_error );
		}
		if ( hash( 'sha256', $body ) !== $head['x-amz-content-sha256'] || ! preg_match( '~^AWS4-HMAC-SHA256 Credential=A{32}/\d{8}/auto/s3/aws4_request,SignedHeaders=(?:content-type;)?host;x-amz-content-sha256;x-amz-date,Signature=[a-f0-9]{64}$~', $head['authorization'] ) ) {
			return self::answer( '<Error><Code>SignatureDoesNotMatch</Code></Error>', 403 );
		}
		[ , $name, $file ] = explode( '/', $path, 3 ) + [ '', '', '' ];
		if ( ! in_array( $name, [ 'kho-thu', 'kho-hai' ], true ) ) {
			return self::answer( '<Error><Code>NoSuchBucket</Code></Error>', 404 );
		}
		$files = &$this->{ 'kho-hai' === $name ? 'second' : 'bucket' };
		if ( 'PUT' === $args['method'] ) {
			$files[ $file ] = $body;
			return self::answer( '', 200 );
		}
		if ( 'GET' !== $args['method'] ) {
			return self::answer( '<Error><Code>MethodNotAllowed</Code></Error>', 405 );
		}
		if ( '' === $file ) {
			ksort( $files );
			$list = '';
			foreach ( $files as $key => $bytes ) {
				$list .= '<Contents><Key>' . esc_html( $key ) . '</Key><Size>' . strlen( $bytes ) . '</Size><ETag>&quot;' . md5( $bytes ) . '&quot;</ETag></Contents>';
			}
			return self::answer( '<ListBucketResult><IsTruncated>false</IsTruncated>' . $list . '</ListBucketResult>', 200 );
		}
		$this->reads[] = $file;
		return isset( $files[ $file ] ) ? self::answer( $files[ $file ], 200 ) : self::answer( '<Error><Code>NoSuchKey</Code></Error>', 404 );
	}

	/** Số quảng cáo mỗi ngày trong khoảng được hỏi. */
	private static function ad_days( array $data, int $spent ): array {
		$out = [];
		$to  = (int) strtotime( $data['end_date'] . ' 12:00:00 UTC' );
		for ( $at = (int) strtotime( $data['start_date'] . ' 12:00:00 UTC' ), $i = 0; $at <= $to; $at += 86400, $i++ ) {
			$cost  = $spent + $spent * ( $i % 5 ) / 10;
			$out[] = [ 'date' => gmdate( 'd-m-Y', $at ), 'impression' => 2400 + 100 * ( $i % 7 ), 'clicks' => 40 + $i % 9, 'expense' => $cost, 'broad_gmv' => $cost * ( 2 + $i % 4 ), 'broad_order' => 1 + $i % 3, 'broad_order_amount' => 2, 'direct_gmv' => $cost * 2, 'direct_order' => 1, 'direct_order_amount' => 1 ];
		}
		return $out;
	}

	private static function ad_hours( string $date ): array {
		$out = [];
		foreach ( [ 8 => 3000, 12 => 9000, 13 => 8000, 20 => 21000, 21 => 26000, 22 => 12000 ] as $hour => $cost ) {
			$out[] = [ 'date' => $date, 'hour' => $hour, 'impression' => 300, 'clicks' => 8, 'expense' => $cost, 'broad_gmv' => $cost * ( $hour > 19 ? 6 : 1 ), 'broad_order' => $hour > 19 ? 1 : 0 ];
		}
		return $out;
	}

	private static function answer( string $body, int $code ): array {
		return [
			'headers'  => [],
			'body'     => $body,
			'response' => [ 'code' => $code, 'message' => 'OK' ],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/** One file of the multipart body. */
	private function part( string $name ): string {
		$from = strpos( $this->body, "\r\n\r\n", (int) strpos( $this->body, 'name="' . $name . '"' ) ) + 4;
		return substr( $this->body, $from, strrpos( $this->body, "\r\n--" ) - $from );
	}

	private function shopee( string $path, array $data ): array {
		$item = (int) ( $data['item_id'] ?? 0 );
		switch ( $path ) {
			case '/api/v2/product/get_item_base_info':
				$found = array_column( array_intersect_key( $this->items, array_flip( explode( ',', $data['item_id_list'] ) ) ), 'base' );
				foreach ( $found as &$base ) {
					if ( $this->stale-- > 0 ) {
						$base['image'] = $this->before[ $base['item_id'] ] ?? $base['image'];
					} else {
						$this->before = [];
					}
				}
				return [ 'item_list' => $found ];
			case '/api/v2/product/get_item_extra_info':
				return [ 'item_list' => [] ];
			case '/api/v2/product/get_model_list':
				return [ 'tier_variation' => $this->items[ $item ]['tiers'], 'model' => array_values( $this->items[ $item ]['models'] ), 'standardise_tier_variation' => $this->items[ $item ]['standard'] ?? [] ];
			case '/api/v2/product/update_tier_variation':
				$this->items[ $item ]['standard'] = $data['standardise_tier_variation'];
				$this->items[ $item ]['tiers']    = [];
				foreach ( $data['standardise_tier_variation'] as $tier ) {
					$this->items[ $item ]['tiers'][] = [
						'name'        => $tier['variation_name'],
						'option_list' => array_map( static function ( $option ) { return [ 'option' => $option['variation_option_name'] ]; }, $tier['variation_option_list'] ),
					];
				}
				$left = [];
				foreach ( $data['model_list'] as $row ) {
					$left[ $row['model_id'] ] = [ 'tier_index' => $row['tier_index'] ] + $this->items[ $item ]['models'][ $row['model_id'] ];
				}
				$this->items[ $item ]['models'] = $left; // Phân loại không được gửi thì mất, như Shopee thật.
				return [];
			case '/api/v2/product/get_item_promotion':
				$rows = [];
				foreach ( array_intersect_key( $this->promos, array_flip( explode( ',', $data['item_id_list'] ) ) ) as $id => $promos ) {
					$rows[] = [ 'item_id' => $id, 'promotion' => $promos ];
				}
				return [ 'success_list' => $rows ];
			case '/api/v2/product/add_model':
				foreach ( $data['model_list'] as $i => $row ) {
					$this->items[ $item ]['models'][ 101 + $i ] = self::model( 101 + $i, $row['tier_index'][0], $row['model_sku'], $row['original_price'], $row['seller_stock'][0]['stock'] );
				}
				return [ 'model' => [] ];
			case '/api/v2/product/get_category':
				return [
					'category_list' => [
						[ 'category_id' => 10, 'parent_category_id' => 0, 'display_category_name' => 'Phụ kiện', 'has_children' => true ],
						[ 'category_id' => 100, 'parent_category_id' => 10, 'display_category_name' => 'Mặt dây chuyền', 'has_children' => false ],
						[ 'category_id' => 101, 'parent_category_id' => 10, 'display_category_name' => 'Nhẫn', 'has_children' => false ],
					],
				];
			case '/api/v2/product/get_attribute_tree':
				return [
					'list' => [
						[
							'attribute_tree' => [
								[
									'attribute_id'         => 1,
									'mandatory'            => true,
									'name'                 => 'Chất liệu',
									'attribute_value_list' => [ [ 'value_id' => 11, 'name' => 'Bạc' ], [ 'value_id' => 12, 'name' => 'Vàng' ] ],
									'attribute_info'       => [ 'input_type' => 1 ],
								],
							],
						],
					],
				];
			case '/api/v2/product/get_brand_list':
				return [ 'brand_list' => [ [ 'brand_id' => 0, 'original_brand_name' => 'NoBrand' ], [ 'brand_id' => 77, 'original_brand_name' => 'Opalina' ] ], 'is_mandatory' => true ];
			case '/api/v2/product/get_item_limit':
				return [ 'item_name_length_limit' => [ 'min_limit' => 10, 'max_limit' => 120 ], 'item_description_length_limit' => [ 'min_limit' => 100, 'max_limit' => 3000 ] ];
			case '/api/v2/logistics/get_channel_list':
				return [ 'logistics_channel_list' => [ [ 'logistics_channel_id' => 5001, 'logistics_channel_name' => 'Nhanh', 'enabled' => true ] ] ];
			case '/api/v2/media_space/upload_image':
				$id                 = 'img' . ( ++$this->uploads );
				$this->files[ $id ] = $this->part( 'image' );
				$size               = getimagesizefromstring( $this->files[ $id ] );
				$this->sent[]       = [ $size[0], $size[1], $size['mime'], strlen( $this->files[ $id ] ) ];
				return [ 'image_info' => [ 'image_id' => $id ] ];
			case '/api/v2/media_space/init_video_upload':
				return [ 'video_upload_id' => 'vid-' . substr( $data['file_md5'], 0, 6 ) . '-' . $data['file_size'] ];
			case '/api/v2/media_space/upload_video_part':
				$this->parts[] = strlen( $this->part( 'part_content' ) );
				return [];
			case '/api/v2/media_space/complete_video_upload':
				return [];
			case '/api/v2/media_space/get_video_upload_result':
				return [ 'status' => $this->converting-- > 0 ? 'TRANSCODING' : 'SUCCEEDED' ];
			case '/api/v2/product/add_item':
				$this->items[1000] = [
					'base'   => [
						'item_id'       => 1000,
						'item_name'     => $data['item_name'],
						'item_sku'      => $data['item_sku'],
						'item_status'   => $data['item_status'],
						'has_model'     => false,
						'category_id'   => $data['category_id'],
						'create_time'   => time(),
						'image'         => self::images( $data['image']['image_id_list'] ),
						'description'   => $data['description'],
						'stock_info_v2' => self::stock( $data['seller_stock'][0]['stock'] ),
					],
					'tiers'  => [],
					'models' => [],
				];
				return [ 'item_id' => 1000 ];
			case '/api/v2/product/init_tier_variation':
				foreach ( $data['model'] as $i => $model ) {
					$this->items[ $item ]['models'][ $i + 1 ] = self::model( $i + 1, $model['tier_index'][0], $model['model_sku'], $model['original_price'], $model['seller_stock'][0]['stock'] );
				}
				foreach ( $data['standardise_tier_variation'] as $tier ) {
					$this->items[ $item ]['tiers'][] = [
						'name'        => $tier['variation_name'],
						'option_list' => array_map( static function ( $option ) { return [ 'option' => $option['variation_option_name'] ]; }, $tier['variation_option_list'] ),
					];
				}
				$this->items[ $item ]['base']['has_model'] = true;
				return [];
			case '/api/v2/product/update_item':
				$base = &$this->items[ $item ]['base'];
				foreach ( array_intersect_key( $data, array_flip( [ 'item_sku', 'item_name', 'description', 'description_type' ] ) ) as $field => $value ) {
					$base[ $field ] = $value;
				}
				if ( isset( $data['image'] ) ) {
					$this->before  = $this->stale > 0 ? [ $item => $base['image'] ] : [];
					$base['image'] = array_merge( self::images( $data['image']['image_id_list'] ), [ 'image_ratio' => $data['image']['image_ratio'] ?? $base['image']['image_ratio'] ?? '1:1' ] );
				}
				if ( isset( $data['video_upload_id'] ) ) {
					$base['video_info'] = '' === $data['video_upload_id'][0] ? [] : [ [ 'video_url' => 'https://cvf.shopee.vn/file/' . $data['video_upload_id'][0] . '.mp4', 'duration' => 20 ] ];
				}
				return [];
			case '/api/v2/product/update_model':
				foreach ( $data['model'] as $model ) {
					$this->items[ $item ]['models'][ $model['model_id'] ]['model_sku'] = $model['model_sku'];
				}
				return [];
			case '/api/v2/product/unlist_item':
				$this->items[ $data['item_list'][0]['item_id'] ]['base']['item_status'] = $data['item_list'][0]['unlist'] ? 'UNLIST' : 'NORMAL';
				return [ 'failure_list' => [] ];
			case '/api/v2/product/get_recommend_attribute':
				return [ 'attribute_list' => [ [ 'attribute_id' => 1, 'attribute_value_list' => [ [ 'value_id' => 11 ] ] ] ] ];
			case '/api/v2/product/get_item_content_diagnosis_result':
				$rows = [];
				foreach ( $data['item_id_list'] as $i => $id ) {
					$rows[] = [ 'item_id' => $id, 'quality_level' => 3 - $i % 3, 'unfinished_task' => 0 === $i % 3 ? [] : [ [ 'issue_type' => 1 ], [ 'issue_type' => 10 ], [ 'issue_type' => 11 ] ] ];
				}
				return [ 'success_item_list' => $rows, 'failure_item_list' => [] ];
			case '/api/v2/product/get_item_violation_info':
				return [
					'item_list' => [
						[
							'item_id'         => 910,
							'item_status'     => 'NORMAL',
							'deboost'         => true,
							'deboost_details' => [ [ 'violation_type' => 'Spam', 'violation_reason' => 'Wrong Category', 'suggestion' => 'Đổi ngành hàng', 'fix_deadline_time' => time() + 86400 ] ],
						],
					],
				];
			case '/api/v2/ads/get_total_balance':
				return [ 'total_balance' => 1250000.0 ];
			case '/api/v2/ads/get_product_level_campaign_id_list':
				return [ 'campaign_list' => [ [ 'campaign_id' => 11 ], [ 'campaign_id' => 12 ] ], 'has_next_page' => false ];
			case '/api/v2/ads/get_product_level_campaign_setting_info':
				return [
					'campaign_list' => [
						[
							'campaign_id'       => 11,
							'common_info'       => [ 'ad_type' => 'manual', 'ad_name' => 'Mặt dây Garnet <b>6 li</b>', 'campaign_status' => 'ongoing', 'bidding_method' => 'auto', 'campaign_placement' => 'all', 'campaign_budget' => $this->ad_budget, 'campaign_duration' => [ 'start_time' => time() - 40 * 86400, 'end_time' => 0 ], 'item_id_list' => [ 900 ] ],
							'auto_bidding_info' => [ 'roas_target' => 6.5 ],
						],
						[
							'campaign_id'         => 12,
							'common_info'         => [ 'ad_type' => 'manual', 'ad_name' => 'Nhẫn ngọc trai', 'campaign_status' => 'paused', 'bidding_method' => 'manual', 'campaign_placement' => 'search', 'campaign_budget' => 0, 'campaign_duration' => [ 'start_time' => time() - 40 * 86400, 'end_time' => 0 ], 'item_id_list' => [ 910 ] ],
							'manual_bidding_info' => [ 'selected_keywords' => [ [ 'keyword' => 'nhẫn ngọc trai', 'status' => 'normal', 'match_type' => 'broad', 'bid_price_per_click' => 1200 ] ] ],
						],
					],
				];
			case '/api/v2/ads/get_shop_toggle_info':
				return [ 'auto_top_up' => false, 'campaign_surge' => true ];
			case '/api/v2/ads/get_all_cpc_ads_daily_performance':
				return self::ad_days( $data, 90000 );
			case '/api/v2/ads/get_product_campaign_daily_performance':
				return [ [ 'campaign_list' => [ [ 'campaign_id' => 11, 'metrics_list' => self::ad_days( $data, 60000 ) ], [ 'campaign_id' => 12, 'metrics_list' => self::ad_days( $data, 30000 ) ] ] ] ];
			case '/api/v2/ads/get_all_cpc_ads_hourly_performance':
				return self::ad_hours( $data['performance_date'] );
			case '/api/v2/ads/get_product_campaign_hourly_performance':
				return [ [ 'campaign_list' => [ [ 'campaign_id' => 11, 'metrics_list' => self::ad_hours( $data['performance_date'] ) ] ] ] ];
			case '/api/v2/ads/get_gms_campaign_performance':
				return [ 'campaign_id' => 99, 'report' => [ 'expense' => 250000, 'broad_gmv' => 900000, 'broad_order' => 3, 'direct_roi' => 2.5 ] ];
			case '/api/v2/ads/get_gms_item_performance':
				return [ 'result_list' => [ [ 'item_id' => 900, 'report' => [ 'expense' => 150000, 'broad_gmv' => 900000, 'broad_order' => 3, 'clicks' => 70, 'impression' => 4000 ] ], [ 'item_id' => 910, 'report' => [ 'expense' => 100000, 'broad_gmv' => 0, 'broad_order' => 0, 'clicks' => 45, 'impression' => 5200 ] ] ], 'has_next_page' => false ];
		}
		$this->unknown[] = $path;
		return [];
	}

	private function ai( string $path, string $body ): string {
		if ( '/v1/models' === $path ) {
			return '{"data":[{"id":"cc/claude-opus-5-5","context_length":200000,"max_completion_tokens":64000},{"id":"gc/gemini"}]}';
		}
		if ( '/v1/models/image' === $path ) {
			return '{"data":[{"id":"cx/gpt-image-2.6-sunburst"},{"id":"cx/gpt-image-2.6-flare"}]}';
		}
		$ask           = (array) json_decode( $body, true );
		$question      = (string) $ask['messages'][1]['content'];
		$this->asked[] = $question;
		$this->tuned[] = [ $ask['reasoning_effort'] ?? '', $ask['max_tokens'], $ask['stream'] ];
		$reply         = 'Kết nối thành công';
		if ( false !== strpos( $question, 'website opalina.vn từ thông tin' ) ) {
			$reply = wp_json_encode(
				[
					'name'            => 'Mặt Dây Garnet Tròn 6 Li – Bạc S925 Xi Bạch Kim',
					'short'           => 'Mặt dây Garnet tròn 6 li trên nền bạc S925 xi bạch kim, sắc đỏ rượu vang ấm và sang, hợp đeo hằng ngày hoặc làm quà tặng.',
					'html'            => '<p>' . str_repeat( 'Mặt dây Garnet 6 li bạc S925. ', 60 ) . '</p><h3>Thông số sản phẩm</h3><ul><li>Đá chủ: Garnet</li></ul><h3>Câu hỏi thường gặp về mặt dây Garnet</h3><h4>Có kèm dây không?</h4><p>Không.</p>',
					'tags'            => [ 'mặt dây garnet', 'bạc S925' ],
					'seo_title'       => 'Mặt Dây Garnet 6 Li Bạc S925',
					'seo_description' => 'Mặt dây Garnet tròn 6 li bạc S925 xi bạch kim của Opalina.',
					'keyword'         => 'mặt dây garnet',
					'sku'             => 'OPL-PT-GAR-6',
					'unit_skus'       => [ [ 'no' => 1, 'sku' => 'OPL-PT-GAR-6-M' ], [ 'no' => 2, 'sku' => 'opl-pt-gar-6-c' ] ],
					'warnings'        => [],
				]
			);
		} elseif ( false !== strpos( $question, 'lên Shopee Việt Nam' ) ) {
			$reply = wp_json_encode(
				[
					'name'        => 'Mặt dây chuyền cỏ bốn lá Amethyst 6 li bạc S925 Opalina',
					'description' => "Mặt dây cỏ bốn lá đính đá Amethyst.\n" . str_repeat( "- Bạc S925 xi bạch kim, đá Amethyst 6 li.\n", 10 ),
					'attributes'  => [],
					'warnings'    => [ 'Chưa rõ nguồn gốc đá' ],
				]
			);
		} elseif ( false !== strpos( $question, 'CÙNG MỘT sản phẩm' ) ) {
			$reply = '{"issues":[{"level":"bad","text":"Shopee ghi Garnet, web ghi Ruby"}]}';
		}
		return wp_json_encode( [ 'choices' => [ [ 'message' => [ 'content' => $reply ], 'finish_reason' => 'stop' ] ] ] ) . "\n\ndata: [DONE]\n\n";
	}
}

/** The ids of a product, linked to what customers see and to where it is edited, in a new tab. */
function opl_smoke_ids( string $html, int $item, int $product, string $where ): void {
	$found = [];
	preg_match_all( '~<a\b([^>]*)>([^<]*)</a>~', $html, $links, PREG_SET_ORDER );
	foreach ( $links as $link ) {
		if ( preg_match( '~href="([^"]*)"~', $link[1], $href ) && false !== strpos( $link[1], 'target="_blank"' ) ) {
			$found[] = $link[2] . ' ' . html_entity_decode( $href[1] );
		}
	}
	$need = $item ? [ 'Shopee ' . $item . ' ↗ https://shopee.vn/product/1/' . $item, 'Sửa trên Shopee ↗ https://banhang.shopee.vn/portal/product/' . $item ] : [];
	if ( $product ) {
		$need[] = 'Website #' . $product . ' ↗ ' . ProductLinks::woo_url( $product );
		$need[] = 'Sửa trên website ↗ ' . get_edit_post_link( $product, 'raw' );
	}
	opl_smoke_is( [], array_values( array_diff( $need, $found ) ), $where . ': đủ ID và liên kết của Shopee ' . $item . ', website #' . $product );
}

/** Run the background job until the draft stops waiting. */
function opl_smoke_draft( Plugin $plugin, string $direction, int $source ): array {
	for ( $i = 0; $i < 8; $i++ ) {
		as_unschedule_all_actions( Scheduler::H_CATALOG );
		do_action( Scheduler::H_CATALOG );
		$draft = ( new DraftRepository() )->find( 1, $direction, $source );
		if ( DraftRepository::WAIT !== $draft['state'] ) {
			return $draft;
		}
	}
	WP_CLI::error( 'Bản nháp chạy mãi không xong: ' . $draft['error'] );
}

function opl_smoke_picture( string $file, int $width = 1200, int $height = 0 ): int {
	$type   = pathinfo( $file, PATHINFO_EXTENSION );
	$height = $height ? $height : $width;
	$upload = wp_upload_bits( $file, null, opl_smoke_photo( $file, $width, $height, $type ) );
	$id     = wp_insert_attachment( [ 'post_title' => $file, 'post_mime_type' => 'image/' . $type ], $upload['file'] );
	wp_update_attachment_metadata( $id, [ 'width' => $width, 'height' => $height, 'file' => _wp_relative_upload_path( $upload['file'] ) ] );
	return $id;
}

global $wpdb, $submenu;
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
$fake   = new Opl_Smoke_Catalog();
$plugin = Plugin::instance();
( new \Opalina\ShopeeSync\Catalog\Decor\DecorConfig() )->save_strict( false ); // Phần "Chỉ nhận ảnh theo chuẩn" thử riêng ở standard.php.
add_filter( 'pre_http_request', [ $fake, 'http' ], 10, 3 );
( new Admin( $plugin ) )->register();
do_action( 'admin_menu' );
$slugs = array_column( $submenu[ Admin::SLUG ] ?? [], 2 );
opl_smoke_is( true, in_array( CatalogPage::SLUG, $slugs, true ) && in_array( AiPage::SLUG, $slugs, true ), 'Menu có Ghép 2 sàn và Cấu hình AI' );

/* ---------- Website kiểu opalina.vn ---------- */

foreach ( [ 'chat-lieu' => 'Chất liệu', 'da-chu' => 'Đá chủ' ] as $slug => $name ) {
	wc_create_attribute( [ 'name' => $name, 'slug' => $slug ] );
	register_taxonomy( 'pa_' . $slug, 'product' );
	$GLOBALS['wc_product_attributes'][ 'pa_' . $slug ] = (object) [ 'attribute_name' => $slug ]; // WooCommerce làm việc này ở lần tải trang sau.
}
$silver = wp_insert_term( 'Bạc S925', 'pa_chat-lieu' )['term_id'];
$purple = wp_insert_term( 'Amethyst', 'pa_da-chu' )['term_id'];
$garnet = wp_insert_term( 'Garnet', 'pa_da-chu' )['term_id'];
$necks  = wp_insert_term( 'Dây Chuyền & Mặt Dây', 'product_cat' )['term_id'];
$rings  = wp_insert_term( 'Nhẫn', 'product_cat' )['term_id'];
$brand  = taxonomy_exists( 'product_brand' ) ? wp_insert_term( 'Opalina', 'product_brand' )['term_id'] : 0;

$attributes = [];
foreach ( [ [ wc_attribute_taxonomy_id_by_name( 'pa_chat-lieu' ), 'pa_chat-lieu', [ $silver ], false ], [ wc_attribute_taxonomy_id_by_name( 'pa_da-chu' ), 'pa_da-chu', [ $purple ], false ], [ 0, 'Phân loại', [ 'Mặt dây', 'Combo (Mặt + Dây 42cm)' ], true ] ] as $row ) {
	$attribute = new WC_Product_Attribute();
	$attribute->set_id( $row[0] );
	$attribute->set_name( $row[1] );
	$attribute->set_options( $row[2] );
	$attribute->set_visible( true );
	$attribute->set_variation( $row[3] );
	$attributes[] = $attribute;
}
$model = new WC_Product_Variable();
$model->set_props(
	[
		'name'              => 'Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925 Xi Bạch Kim',
		'sku'               => 'OPL-PC-AME-6',
		'attributes'        => $attributes,
		'category_ids'      => [ $necks ],
		'image_id'          => opl_smoke_picture( 'OPL-PC-AME-6.png' ),
		'gallery_image_ids' => [ opl_smoke_picture( 'OPL-PC-AME-6-2.png' ) ],
		'short_description' => 'Mặt dây cỏ bốn lá đính đá Amethyst.',
		'description'       => '<p>' . str_repeat( 'Mặt dây cỏ bốn lá Amethyst 6 li. ', 20 ) . '</p><h3>Cam kết từ Opalina</h3><p>Bạc S925 chuẩn, bảo hành xi.</p><h3>Hướng dẫn bảo quản</h3><p>Lau bằng khăn mềm. Xem opalina.vn</p>',
	]
);
$model = $model->save();
wp_set_object_terms( $model, [ 'amethyst', 'bạc S925' ], 'product_tag' );
if ( $brand ) {
	wp_set_object_terms( $model, [ $brand ], 'product_brand' );
}
update_post_meta( $model, 'rank_math_title', 'Mặt Dây Amethyst | Opalina' );
foreach ( [ 'Mặt dây' => [ 'OPL-PC-AME-6-MAT', 6 ], 'Combo (Mặt + Dây 42cm)' => [ 'OPL-PC-AME-6-COMBO', 4 ] ] as $option => $row ) {
	$variation = new WC_Product_Variation();
	$variation->set_props( [ 'parent_id' => $model, 'sku' => $row[0], 'regular_price' => '600000', 'sale_price' => '450000', 'manage_stock' => true, 'stock_quantity' => $row[1], 'attributes' => [ sanitize_title( 'Phân loại' ) => $option ] ] );
	$variation->save();
}
$ring = new WC_Product_Simple();
$ring->set_props( [ 'name' => 'Nhẫn Ngọc Trai 7 Li', 'sku' => 'OPL-RG-PRL-7', 'regular_price' => '300000', 'category_ids' => [ $rings ] ] );
$ring = $ring->save();

/* ---------- Gian hàng Shopee ---------- */

$images              = [ 'image_url_list' => [ 'https://cf.shopee.vn/file/a', 'https://cf.shopee.vn/file/b' ] ];
$fake->items[900]    = [
	'base'   => [
		'item_id'        => 900,
		'item_name'      => '[Opalina] Mặt dây Garnet tròn 6 li bạc S925',
		'item_sku'       => 'OPL-PT-GAR-6',
		'item_status'    => 'NORMAL',
		'has_model'      => true,
		'category_id'    => 100,
		'description'    => "Mặt dây Garnet tròn 6 li bằng bạc S925 xi bạch kim, hợp đeo hằng ngày hoặc làm quà.\n- Đá Garnet",
		'image'          => $images,
		'attribute_list' => [ [ 'attribute_id' => 1, 'original_attribute_name' => 'Chất liệu', 'attribute_value_list' => [ [ 'value_id' => 11, 'original_value_name' => 'Bạc' ] ] ] ],
		'brand'          => [ 'brand_id' => 77, 'original_brand_name' => 'Opalina' ],
		'weight'         => '0.05',
		'logistic_info'  => [ [ 'logistic_id' => 5001, 'enabled' => true ] ],
	],
	'tiers'  => [ [ 'name' => 'Loại', 'option_list' => [ [ 'option' => 'Mặt dây', 'image' => [ 'image_url' => 'https://cf.shopee.vn/file/c' ] ], [ 'option' => 'Combo' ] ] ] ],
	'models' => [ 1 => Opl_Smoke_Catalog::model( 1, 0, 'OPL-PT-GAR-6-MAT', 500000, 5 ), 2 => Opl_Smoke_Catalog::model( 2, 1, '', 700000, 2 ) ],
];
$fake->items[910]    = [
	'base'   => [
		'item_id'       => 910,
		'item_name'     => 'Nhẫn ngọc trai 7 li',
		'item_sku'      => '',
		'item_status'   => 'NORMAL',
		'has_model'     => false,
		'category_id'   => 101,
		'stock_info_v2' => Opl_Smoke_Catalog::stock( 8 ),
	],
	'tiers'  => [],
	'models' => [],
];
opl_smoke_is( 2, ( new ProductSync( $plugin->context() ) )->process( [ 900, 910 ] ), 'Đồng bộ 2 sản phẩm Shopee' );

/* ---------- Trang khi chưa có AI ---------- */

$page = new CatalogPage( $plugin );
$html = opl_smoke_page( $page );
opl_smoke_has( 'Kéo về Woo', $html, 'Bảng so sánh có nút kéo về Woo' );
opl_smoke_has( 'Đưa lên Shopee', $html, 'Bảng so sánh có nút đưa lên Shopee' );
opl_smoke_has( '1 phân loại chưa có SKU trên Shopee', $html, 'Báo phân loại thiếu SKU' );
opl_smoke_has( '1 phân loại chưa có SKU riêng', $html, 'Báo phân loại dùng SKU chung' );
opl_smoke_has( 'AI chưa bật: bài được ghép theo mẫu cố định', $html, 'Nói rõ khi chưa có AI' );
opl_smoke_is( false, strpos( $html, 'AI rà soát' ), 'Chưa có AI thì không có nút AI' );
opl_smoke_has( '<option value="20" selected', preg_replace( "/='selected'/", '', str_replace( " selected='selected'", ' selected', $html ) ), 'Mặc định 20 sản phẩm mỗi trang' );
opl_smoke_has( "value=\"10\" selected='selected'", opl_smoke_page( $page, [ 'per' => '10' ] ), 'Chọn được số sản phẩm mỗi trang' );
opl_smoke_has( '/wp-admin/admin.php?page=opl-shopee-catalog&group=shopee&per=10"', html_entity_decode( opl_smoke_page( $page, [ 'per' => '10' ] ) ), 'Bấm ô lọc thì giữ số đang chọn' );
opl_smoke_has( "value=\"20\" selected='selected'", opl_smoke_page( $page ), 'Mở lại tab thì về 20 sản phẩm' );
opl_smoke_ids( $html, 900, 0, 'So sánh 2 sàn' );
opl_smoke_ids( $html, 0, $model, 'So sánh 2 sàn' );
foreach ( [ [ 'group' => 'shopee' ], [ 'group' => 'issues' ], [ 's' => 'GAR' ], [ 'view' => 'drafts' ], [ 'view' => 'link' ], [ 'view' => 'draft', 'id' => '99' ] ] as $get ) {
	opl_smoke_has( 'nav-tab-active', opl_smoke_page( $page, $get ), 'Trang Ghép 2 sàn ' . wp_json_encode( $get ) );
}
opl_smoke_has( 'SKU trên Shopee', opl_smoke_page( $page, [ 'view' => 'standard' ] ), 'Trang kiểm tra cấu hình' );
opl_smoke_post( 'catalog_queue', [ 'op' => 'to_woo' ] );
opl_smoke_post( 'catalog_queue', [ 'one' => 'audit:item:900' ] );
opl_smoke_is( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}opl_shopee_catalog_drafts" ), 'Chưa chọn gì hoặc chưa có AI thì không xếp việc' );

/* ---------- Cấu hình AI ---------- */

$ai_page = new AiPage( $plugin );
opl_smoke_has( 'https://9router.aivnd.com/v1', opl_smoke_page( $ai_page ), 'Trang AI điền sẵn địa chỉ 9Router' );
opl_smoke_post( 'ai_settings', [ 'ai_enabled' => '1', 'ai_url' => 'http://khong-an-toan.test/v1', 'ai_key' => 'sk-smoke', 'save' => '1' ] );
opl_smoke_is( '', $plugin->ai()->key(), 'Địa chỉ không an toàn thì không lưu khóa' );
opl_smoke_post( 'ai_settings', [ 'ai_enabled' => '1', 'ai_url' => 'https://9router.aivnd.com', 'ai_key' => 'sk-smoke-bi-mat', 'ai_model' => 'cc/claude-opus-5-5', 'save' => '1' ] );
opl_smoke_is( [ true, [] ], [ $plugin->ai()->ready(), $fake->keys ], 'AI sẵn sàng; lưu thì không tự test' );
$form = [ 'ai_url' => 'https://9router.aivnd.com/v1', 'ai_key' => '', 'ai_model' => 'cc/claude-opus-5-5', 'ai_image_model' => 'cx/gpt-image-2.6-sunburst' ];
$json = opl_smoke_ajax( 'ai_test', 'ai_settings', [ 'part' => 'link' ] + $form );
opl_smoke_is( [ true, [ 'ok', 'ok', 'ok' ], [], [ 'cx/gpt-image-2.6-flare', 'cx/gpt-image-2.6-sunburst' ] ], [ $json['ok'], array_column( $json['rows'], 'tone' ), $fake->asked, $json['images'] ], 'Test kết nối không hỏi model nào' );
$json = opl_smoke_ajax( 'ai_test', 'ai_settings', [ 'part' => 'link', 'ai_image_model' => 'cx/khong-co' ] + $form );
opl_smoke_has( 'cx/khong-co không có trong danh sách', $json['rows'][2]['text'], 'Gõ sai tên model ảnh thì báo' );
opl_smoke_is( 'Bearer sk-smoke-bi-mat', end( $fake->keys ), 'Khóa gửi đúng kiểu' );
$html = opl_smoke_page( $ai_page );
opl_smoke_is( false, strpos( $html, 'sk-smoke-bi-mat' ), 'Khóa không hiện lại trên trang' );
opl_smoke_has( 'gc/gemini', $html, 'Có danh sách model' );
opl_smoke_has( '<option value="cx/gpt-image-2.6-flare">', $html, 'Có danh sách model vẽ ảnh' );
foreach ( [ 'link', 'text', 'eyes', 'image', 'search', 'tavily' ] as $part ) {
	opl_smoke_has( 'data-opl-ai-part="' . $part . '"', $html, 'Có nút test riêng ' . $part );
}
opl_smoke_has( 'data-opl-ai-group="search,tavily"', $html, 'Có nút test cả nhóm' );
opl_smoke_has( 'Lần test gần nhất', $html, 'Trang nhớ kết quả lần test trước' );
opl_smoke_has( 'Tự động theo model – đang là 200K', $html, 'Trang AI biết context của model' );
$try  = [ 'ai_url' => 'https://9router.aivnd.com/v1', 'ai_key' => '', 'ai_model' => 'gc/gemini', 'ai_context' => '128000', 'ai_reasoning' => 'high' ];
$json = opl_smoke_ajax( 'ai_test', 'ai_settings', $try );
opl_smoke_is( [ true, 'Kết nối', [ 'cc/claude-opus-5-5', 'gc/gemini' ] ], [ $json['ok'], $json['rows'][0]['label'], $json['models'] ], 'Test model viết bài trả kết quả' );
opl_smoke_is( [ 'high', 44000, true ], end( $fake->tuned ), 'Test model dùng đúng mức suy luận và độ dài đang điền' );
opl_smoke_is( [ 'Bearer sk-smoke-bi-mat', 'cc/claude-opus-5-5', 'auto' ], [ end( $fake->keys ), $plugin->ai()->model(), $plugin->ai()->reasoning() ], 'Test model dùng khóa đã lưu và không lưu gì' );
$json = opl_smoke_ajax( 'ai_test', 'ai_settings', [ 'ai_url' => 'https://khac.test/v1' ] + $try );
opl_smoke_is( [ false, 'bad' ], [ $json['ok'], $json['rows'][0]['tone'] ], 'Khóa đã lưu không được thử ở máy chủ khác' );
opl_smoke_post( 'ai_settings', [ 'ai_enabled' => '1', 'ai_url' => 'https://9router.aivnd.com', 'ai_model' => 'cc/claude-opus-5-5', 'ai_context' => '200000', 'ai_reasoning' => 'medium', 'save' => '1' ] );
$html = opl_smoke_page( $ai_page );
opl_smoke_has( '<option value="200000" selected', str_replace( "selected='selected'", 'selected', $html ), 'Nhớ context đã chọn' );
opl_smoke_has( '<option value="medium" selected', str_replace( "selected='selected'", 'selected', $html ), 'Nhớ mức suy luận đã chọn' );
opl_smoke_has( 'opl-prompt-audit', $html, 'Trang AI cho sửa lời dặn' );
opl_smoke_has( 'http://192.168.1.201:20128/v1', $html, 'Ví dụ LAN là địa chỉ thật của shop' );
$mine = 'Lời dặn riêng của shop: viết gọn cho website opalina.vn từ thông tin Shopee, dùng thẻ <h3>. </textarea><script>alert(1)</script>';
opl_smoke_post( 'ai_prompt', [ 'key' => 'woo', 'go' => 'save', 'text' => wp_slash( $mine ) ] );
$html = opl_smoke_page( $ai_page, [ 'prompt' => 'woo' ] );
opl_smoke_has( esc_textarea( $mine ), $html, 'Lưu nguyên văn lời dặn đã sửa' );
opl_smoke_is( false, strpos( $html, '<script>alert(1)' ), 'Lời dặn được in an toàn' );
opl_smoke_has( 'Về mặc định', $html, 'Có nút về mặc định khi đã sửa' );
opl_smoke_post( 'ai_prompt', [ 'key' => 'woo', 'go' => 'save', 'text' => 'ngắn' ] );
opl_smoke_is( $mine, AiPrompts::text( 'woo' ), 'Lời dặn quá ngắn thì không lưu' );
opl_smoke_post( 'ai_prompt', [ 'key' => 'woo', 'go' => 'reset' ] );
opl_smoke_is( AiPrompts::default_text( 'woo' ), AiPrompts::text( 'woo' ), 'Về mặc định được' );
$mine = 'RIENG. ' . AiPrompts::default_text( 'woo' );
opl_smoke_post( 'ai_prompt', [ 'key' => 'woo', 'go' => 'save', 'text' => wp_slash( $mine ) ] );
$html = opl_smoke_page( $page );
opl_smoke_has( 'name="ai" value="1" checked', $html, 'Ô nhờ AI viết bài nằm trên bảng, đánh dấu sẵn' );
opl_smoke_has( 'class="button opl-ai" name="op" value="audit"', $html, 'Nút AI có dấu riêng' );
opl_smoke_is( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE '%sk-smoke-bi-mat%'" ), 'Khóa không nằm trong CSDL dạng chữ thường' );

opl_smoke_is( true, end( $fake->verify ), 'Ngoài Internet thì kiểm tra chứng chỉ' );
$form = [ 'ai_enabled' => '1', 'ai_url' => 'http://192.168.1.10:20128/v1', 'ai_model' => 'cc/claude-opus-5-5', 'ai_reasoning' => 'medium', 'save' => '1' ];
opl_smoke_post( 'ai_settings', $form );
opl_smoke_is( 'https://9router.aivnd.com/v1', $plugin->ai()->url(), 'Chưa cho phép LAN thì không lưu địa chỉ LAN' );
opl_smoke_post( 'ai_settings', $form + [ 'ai_lan' => '1' ] );
opl_smoke_ajax( 'ai_test', 'ai_settings', $form + [ 'ai_lan' => '1' ] );
opl_smoke_is( [ 'http://192.168.1.10:20128/v1', '', '', false ], [ $plugin->ai()->url(), $plugin->ai()->key(), end( $fake->keys ), end( $fake->verify ) ], 'Gọi được cổng trong LAN; khóa của máy chủ cũ không bị gửi sang' );
opl_smoke_post( 'ai_settings', $form + [ 'ai_lan' => '1', 'ai_key' => 'sk-smoke-bi-mat' ] );
opl_smoke_ajax( 'ai_test', 'ai_settings', $form + [ 'ai_lan' => '1' ] );
opl_smoke_is( 'Bearer sk-smoke-bi-mat', end( $fake->keys ), 'Khóa được gửi cho cổng trong LAN' );
opl_smoke_has( 'name="ai_lan" value="1" checked', opl_smoke_page( $ai_page ), 'Trang AI nhớ tùy chọn LAN' );

/* ---------- Shopee → Woo ---------- */

opl_smoke_post( 'catalog_queue', [ 'one' => 'to_woo:item:900', 'ai' => '1' ] );
opl_smoke_is( true, $plugin->scheduler()->has_pending( Scheduler::H_CATALOG ), 'Có tác vụ nền soạn bản nháp' );
$draft = opl_smoke_draft( $plugin, DraftRepository::TO_WOO, 900 );
opl_smoke_is( [ DraftRepository::DRAFT, '' ], [ $draft['state'], $draft['error'] ], 'Bản nháp Woo soạn xong' );
$data = $draft['data'];
opl_smoke_is( 'Mặt Dây Garnet Tròn 6 Li – Bạc S925 Xi Bạch Kim', $data['name'], 'AI viết tên' );
opl_smoke_is( $model, $data['template'], 'Chọn đúng sản phẩm mẫu' );
opl_smoke_is( [ $necks ], $data['categories'], 'Danh mục theo tên sản phẩm' );
opl_smoke_is( [ $silver, $garnet ], array_column( $data['attributes'], 'term' ), 'Nhận ra chất liệu và đá chủ' );
opl_smoke_is( [ 'OPL-PT-GAR-6-MAT', 'OPL-PT-GAR-6-C' ], array_column( $data['units'], 'sku' ), 'SKU đề xuất chỉ điền vào phân loại còn thiếu' );
opl_smoke_has( 'RIENG. Viết bài sản phẩm', end( $fake->asked ), 'AI nhận lời dặn đã sửa' );
opl_smoke_has( 'OPL-PC-AME-6 = Mặt Dây Cỏ Bốn Lá', end( $fake->asked ), 'AI nhận bảng SKU của website' );
opl_smoke_is( true, strpos( $data['description'], 'Hướng dẫn bảo quản' ) < strpos( $data['description'], 'Câu hỏi thường gặp' ), 'Đoạn cố định đứng trước phần hỏi đáp' );
opl_smoke_has( 'Hướng dẫn bảo quản', $data['description'], 'Có đoạn cố định của website' );
opl_smoke_is( 'cc/claude-opus-5-5', $data['ai_model'], 'Ghi lại model đã viết bài' );
opl_smoke_has( 'Mặt dây Garnet tròn 6 li bằng bạc S925', end( $fake->asked ), 'AI nhận mô tả Shopee' );
opl_smoke_is( null, wc_get_product( wc_get_product_id_by_sku( 'OPL-PT-GAR-6' ) ) ?: null, 'Chưa duyệt thì chưa tạo gì' );
$html = opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] );
opl_smoke_has( 'Tạo sản phẩm Woo (nháp)', $html, 'Trang bản nháp Woo' );
opl_smoke_has( 'Bài do AI viết, model cc/claude-opus-5-5', $html, 'Trang bản nháp nói rõ bài do AI viết' );
opl_smoke_has( 'AI đề xuất OPL-PT-GAR-6-M<', $html, 'Trang bản nháp hiện SKU đề xuất' );
opl_smoke_has( '<th scope="row">Đá chủ</th>', $html, 'Thuộc tính hiện tên tiếng Việt' );

$form = [
	'id'          => $draft['id'],
	'name'        => $data['name'],
	'sku'         => '',
	'short'       => $data['short'],
	'description' => wp_slash( $data['description'] ),
	'categories'  => [ $necks ],
	'attributes'  => [ 'pa_chat-lieu' => $silver, 'pa_da-chu' => $garnet ],
	'tags'        => 'mặt dây garnet, bạc S925',
	'has_images'  => '1',
	'images'      => [ '0', '1' ],
	'options'     => [ [ 'Mặt dây', 'Combo (Mặt + Dây)' ] ],
	'units'       => [ 1 => [ 'sku' => 'OPL-PC-AME-6-MAT', 'regular' => '500.000', 'sale' => '450.000' ], 2 => [ 'sku' => 'OPL-PT-GAR-6-COMBO', 'regular' => '700000', 'sale' => '' ] ],
	'seo_title'   => $data['seo']['title'],
	'write_skus'  => '1',
	'link_stock'  => '1',
];
opl_smoke_post( 'catalog_draft', $form + [ 'go' => 'create' ] );
$draft = ( new DraftRepository() )->get( 1, (int) $draft['id'] );
opl_smoke_is( DraftRepository::DRAFT, $draft['state'], 'SKU đã có trên Woo thì không cho tạo' );
$form['units'][1]['sku'] = 'OPL-PT-GAR-6-MAT';
$form['sku']             = 'OPL-PT-GAR-6';
opl_smoke_post( 'catalog_draft', $form + [ 'go' => 'create' ] );
opl_smoke_post( 'catalog_draft', $form + [ 'go' => 'create' ] );
$draft = opl_smoke_draft( $plugin, DraftRepository::TO_WOO, 900 );
opl_smoke_is( [ DraftRepository::DONE, '' ], [ $draft['state'], $draft['error'] ], 'Đã tạo sản phẩm Woo' );

$new = wc_get_product( (int) $draft['target_id'] );
opl_smoke_is( [ 'draft', 'variable', 'OPL-PT-GAR-6', $form['name'] ], [ $new->get_status(), $new->get_type(), $new->get_sku(), $new->get_name() ], 'Sản phẩm Woo là bản nháp có biến thể' );
opl_smoke_is( [ $necks ], $new->get_category_ids(), 'Đúng danh mục' );
opl_smoke_has( 'href="' . get_term_link( $necks, 'product_cat' ) . '"', str_replace( '&#038;', '&', $new->get_description() ), 'Cuối bài có liên kết danh mục' );
opl_smoke_has( '#Opalina #TinhHoaNgocTrai #TrangSucBacS925 #MatDayGarnet #BacS925', $new->get_description(), 'Cuối bài có hashtag kiểu website' );
opl_smoke_is( 'Garnet', $new->get_attribute( 'pa_da-chu' ), 'Đúng đá chủ' );
opl_smoke_is( 1, count( $new->get_gallery_image_ids() ), 'Có ảnh phụ' );
opl_smoke_has( 'OPL-PT-GAR-6', (string) get_attached_file( $new->get_image_id() ), 'Tên tệp ảnh theo SKU' );
opl_smoke_is( 'Mặt Dây Garnet Tròn 6 Li Opalina', get_post_meta( $new->get_image_id(), '_wp_attachment_image_alt', true ), 'Ảnh có chữ thay thế' );
opl_smoke_is( 'Mặt Dây Garnet 6 Li Bạc S925', get_post_meta( $new->get_id(), 'rank_math_title', true ), 'Có SEO Rank Math' );
opl_smoke_is( 2, count( wp_get_object_terms( $new->get_id(), 'product_tag' ) ), 'Có thẻ' );
if ( $brand ) {
	opl_smoke_is( [ $brand ], wp_get_object_terms( $new->get_id(), 'product_brand', [ 'fields' => 'ids' ] ), 'Có thương hiệu' );
}
$units = [];
foreach ( $new->get_children() as $child ) {
	$child                       = wc_get_product( $child );
	$units[ $child->get_sku() ] = [ $child->get_attribute( 'Phân loại' ), $child->get_regular_price(), $child->get_sale_price(), $child->get_stock_quantity(), $child->get_image_id( 'edit' ) > 0 ];
}
ksort( $units );
opl_smoke_is(
	[
		'OPL-PT-GAR-6-COMBO' => [ 'Combo (Mặt + Dây)', '700000', '', 2, false ],
		'OPL-PT-GAR-6-MAT'   => [ 'Mặt dây', '500000', '450000', 5, true ],
	],
	$units,
	'Biến thể đúng tên, giá, tồn, ảnh'
);
opl_smoke_is( [ [ 'item_id' => 900, 'model' => [ [ 'model_id' => 2, 'model_sku' => 'OPL-PT-GAR-6-COMBO' ] ] ] ], $fake->writes['/api/v2/product/update_model'], 'Chỉ ghi SKU còn thiếu lên Shopee' );
opl_smoke_is( '2', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}opl_shopee_stock_sync WHERE item_id = 900" ), 'Hai SKU vào đồng bộ tồn kho' );
opl_smoke_is( '', get_post_meta( $new->get_id(), '_opl_shopee_creating', true ), 'Không còn dấu đang tạo dở' );
opl_smoke_has( 'Mọi SKU có ở cả hai sàn', opl_smoke_page( $page, [ 'group' => 'linked', 's' => 'garnet' ] ), 'Bảng so sánh sau khi tạo' );

/* ---------- Thêm phân loại mới của Shopee vào Woo ---------- */

$fake->items[900]['tiers'][0]['option_list'][] = [ 'option' => 'Dây' ];
$fake->items[900]['models'][3]                 = Opl_Smoke_Catalog::model( 3, 2, 'OPL-PT-GAR-6-DAY', 250000, 7 );
( new ProductSync( $plugin->context() ) )->process( [ 900 ] );
opl_smoke_has( 'value="add:item:900:' . $new->get_id() . '"', opl_smoke_page( $page, [ 's' => 'garnet' ] ), 'Nút thêm phân loại ghi rõ vào sản phẩm website nào' );
opl_smoke_post( 'catalog_queue', [ 'one' => 'add:item:900:' . $model ] );
opl_smoke_has( 'không có phân loại nào đủ SKU riêng', opl_smoke_notice(), 'Không thêm phân loại vào sản phẩm khác' );
opl_smoke_post( 'catalog_queue', [ 'one' => 'add:item:900:' . $new->get_id() ] );
$draft = opl_smoke_draft( $plugin, DraftRepository::TO_WOO, 900 );
opl_smoke_is( [ DraftRepository::DRAFT, 1 ], [ $draft['state'], count( $draft['data']['units'] ?? [] ) ], 'Bản nháp chỉ có phân loại còn thiếu ' . $draft['error'] );
opl_smoke_has( 'Thêm các phân loại vào Woo', opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] ), 'Trang thêm phân loại' );
opl_smoke_post( 'catalog_draft', [ 'id' => $draft['id'], 'go' => 'create', 'write_skus' => '1', 'link_stock' => '1' ] );
$draft = opl_smoke_draft( $plugin, DraftRepository::TO_WOO, 900 );
opl_smoke_is( [ DraftRepository::DONE, '' ], [ $draft['state'], $draft['error'] ], 'Đã thêm phân loại' );
$new = wc_get_product( $new->get_id() );
$day = wc_get_product( wc_get_product_id_by_sku( 'OPL-PT-GAR-6-DAY' ) );
opl_smoke_is( [ 3, $new->get_id(), 'Dây', 7 ], [ count( $new->get_children() ), $day->get_parent_id(), $day->get_attribute( 'Phân loại' ), $day->get_stock_quantity() ], 'Biến thể mới nằm đúng sản phẩm, đủ tồn' );

/* ---------- Woo → Shopee ---------- */

opl_smoke_post( 'catalog_queue', [ 'op' => 'to_shopee', 'rows' => [ 'product:' . $model, 'item:900' ], 'ai' => '1' ] );
$draft = opl_smoke_draft( $plugin, DraftRepository::TO_SHOPEE, $model );
opl_smoke_is( [ DraftRepository::DRAFT, '' ], [ $draft['state'], $draft['error'] ], 'Bản nháp Shopee soạn xong' );
$data = $draft['data'];
opl_smoke_is( [ 900, 100, 77, [ 5001 ], 0.05 ], [ $data['template'], $data['category_id'], $data['brand']['id'], $data['channels'], $data['weight'] ], 'Học ngành hàng, thương hiệu, vận chuyển, cân nặng từ sản phẩm tương tự' );
opl_smoke_is( [ 11 ], $data['attributes'][1]['values'], 'Điền thuộc tính bắt buộc' );
opl_smoke_is( [ 'Mặt dây', 'Combo Mặt+Dây 42cm' ], $data['tiers'][0]['labels'], 'Rút gọn tên phân loại theo giới hạn Shopee' );
$html = opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'], 'cat_q' => 'nhan' ] );
opl_smoke_has( 'Phụ kiện › Nhẫn', $html, 'Tìm được ngành hàng khác' );
opl_smoke_has( 'AI: Chưa rõ nguồn gốc đá', $html, 'Hiện lời nhắc của AI' );
$form = [
	'id'          => $draft['id'],
	'name'        => 'Mặt dây giảm giá sốc',
	'description' => $data['description'],
	'category_id' => '101',
	'brand'       => '77',
	'weight'      => '50',
	'channels'    => [ '5001' ],
	'has_images'  => '1',
	'images'      => [ '0', '1' ],
	'link_stock'  => '1',
];
opl_smoke_post( 'catalog_draft', $form + [ 'go' => 'create' ] );
$draft = ( new DraftRepository() )->get( 1, (int) $draft['id'] );
opl_smoke_is( [ DraftRepository::DRAFT, 101 ], [ $draft['state'], $draft['data']['category_id'] ], 'Tên phạm quy thì không cho tạo; đổi được ngành hàng' );
$form['name']        = $data['name'];
$form['category_id'] = '100';
opl_smoke_post( 'catalog_draft', $form + [ 'go' => 'create' ] );
$draft = opl_smoke_draft( $plugin, DraftRepository::TO_SHOPEE, $model );
opl_smoke_is( [ DraftRepository::DONE, '', '1000', [] ], [ $draft['state'], $draft['error'], $draft['target_id'], $draft['issues'] ], 'Đã tạo sản phẩm Shopee' );
opl_smoke_is( 1, count( $fake->writes['/api/v2/product/add_item'] ), 'Chỉ gửi lệnh tạo một lần' );
$sent = $fake->writes['/api/v2/product/add_item'][0];
opl_smoke_is( [ 'UNLIST', 'OPL-PC-AME-6', 450000, 2 ], [ $sent['item_status'], $sent['item_sku'], $sent['original_price'], count( $sent['image']['image_id_list'] ) ], 'Sản phẩm Shopee đang ẩn, đúng SKU, giá, ảnh' );
opl_smoke_is( false, strpos( $sent['description'], 'opalina.vn' ), 'Mô tả không có địa chỉ website' );
$stocks = [];
foreach ( $fake->items[1000]['models'] as $row ) {
	$stocks[ $row['model_sku'] ] = $row['stock_info_v2']['seller_stock'][0]['stock'];
}
$kept = (int) $plugin->settings()->get( 'stock_buffer' );
opl_smoke_is( [ 'OPL-PC-AME-6-MAT' => 6 - $kept, 'OPL-PC-AME-6-COMBO' => 4 - $kept ], $stocks, 'Phân loại Shopee đúng SKU và tồn Woo trừ số giữ lại' );
opl_smoke_has( 'Cho hiện trên Shopee', opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] ), 'Có nút cho hiện' );
opl_smoke_post( 'catalog_draft', [ 'id' => $draft['id'], 'go' => 'publish' ] );
opl_smoke_is( 'NORMAL', $fake->items[1000]['base']['item_status'], 'Đã cho hiện' );

/* ---------- Ghép sản phẩm đã có ở hai bên ---------- */

$asked = count( $fake->asked );
opl_smoke_post( 'catalog_queue', [ 'one' => 'to_woo:item:910' ] );
$draft = opl_smoke_draft( $plugin, DraftRepository::TO_WOO, 910 );
opl_smoke_has( 'tên gần giống: "Nhẫn Ngọc Trai 7 Li"', implode( ' ', array_column( $draft['issues'], 'text' ) ), 'Nhắc khi website đã có sản phẩm tên gần giống' );
opl_smoke_is( [ $asked, false ], [ count( $fake->asked ), isset( $draft['data']['ai_model'] ) ], 'Bỏ dấu ô AI thì không gọi AI' );
$html = opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] );
opl_smoke_has( 'Bài ghép theo mẫu cố định, chưa dùng AI', $html, 'Bản nháp nói rõ chưa dùng AI' );
opl_smoke_is( false, strpos( $html, 'Không cần bản nháp này nữa' ), 'Chưa ghép thì bản nháp còn cần' );

$html = opl_smoke_page( $page, [ 'view' => 'link', 'item' => '910', 'product' => $ring ] );
opl_smoke_has( 'Ghép các phân loại đã chọn', $html, 'Trang ghép SKU' );
opl_smoke_post( 'catalog_link', [ 'item' => '910', 'product' => $ring, 'pairs' => [ 0 => (string) ( $ring + 999 ) ], 'keep' => 'woo' ] );
opl_smoke_is( '', $fake->items[910]['base']['item_sku'], 'Sản phẩm lạ thì không ghép' );
opl_smoke_post( 'catalog_link', [ 'item' => '910', 'product' => $ring, 'pairs' => [ 0 => (string) $ring ], 'keep' => 'woo', 'manage_stock' => '1', 'link_stock' => '1' ] );
opl_smoke_is( 'OPL-RG-PRL-7', $fake->items[910]['base']['item_sku'], 'SKU Woo được ghi lên Shopee' );
opl_smoke_is( [ true, 8 ], [ wc_get_product( $ring )->get_manage_stock(), wc_get_product( $ring )->get_stock_quantity() ], 'Woo bắt đầu quản lý tồn theo số Shopee' );
foreach ( [ 'trang bản nháp' => [ 'view' => 'draft', 'id' => $draft['id'] ], 'tab Bản nháp' => [ 'view' => 'drafts' ], 'tab So sánh' => [ 's' => '910' ] ] as $where => $args ) {
	opl_smoke_has( 'đã có trên website ở #' . $ring, opl_smoke_page( $page, $args ), 'Ghép xong thì bản nháp cũ báo không cần nữa: ' . $where );
}
opl_smoke_has( '>Xem SKU</a>', opl_smoke_page( $page, [ 's' => '910' ] ), 'Bản nháp thừa không che các nút của dòng đó' );
opl_smoke_post( 'catalog_draft', [ 'id' => $draft['id'], 'go' => 'delete' ] );

/* ---------- Một bài Shopee gồm nhiều sản phẩm Woo, SKU đang trùng nhau ---------- */

$red                   = wc_get_product_id_by_sku( 'SON-DO' );
$serum                 = wc_get_product_id_by_sku( 'SERUM' );
$fake->items[920]      = [
	'base'   => [
		'item_id'     => 920,
		'item_name'   => 'Son đỏ và serum, nhiều lựa chọn',
		'item_sku'    => 'CHUNG',
		'item_status' => 'NORMAL',
		'has_model'   => true,
		'category_id' => 101,
	],
	'tiers'  => [ [ 'name' => 'Loại', 'option_list' => [ [ 'option' => 'Serum' ], [ 'option' => 'Son hộp' ], [ 'option' => 'Son túi' ], [ 'option' => 'Chưa rõ' ] ] ] ],
	'models' => [
		1 => Opl_Smoke_Catalog::model( 1, 0, 'CHUNG', 150000, 5 ),
		2 => Opl_Smoke_Catalog::model( 2, 1, 'CHUNG', 150000, 5 ),
		3 => Opl_Smoke_Catalog::model( 3, 2, 'CHUNG', 150000, 5 ),
		4 => Opl_Smoke_Catalog::model( 4, 3, 'CHUNG', 150000, 5 ),
	],
];
( new ProductSync( $plugin->context() ) )->process( [ 920 ] );
$parent = wp_get_post_parent_id( $red );
$html   = opl_smoke_page( $page, [ 'view' => 'link', 'item' => '920', 'product' => $parent ] );
opl_smoke_ids( $html, 920, $parent, 'Trang ghép SKU' );
opl_smoke_has( '<optgroup label="Serum – #' . $serum . '">', $html, 'Chọn được phân loại của sản phẩm Woo khác' );
$form = [ 'item' => '920', 'product' => $parent, 'pairs' => [ 1 => (string) $serum, 2 => (string) $red, 3 => (string) $red, 4 => '0' ], 'link_stock' => '1' ];
opl_smoke_post( 'catalog_link', $form + [ 'keep' => 'woo' ] );
opl_smoke_is( [ 'SERUM', 'SON-DO', 'SON-DO', 'CHUNG' ], array_column( $fake->items[920]['models'], 'model_sku' ), 'Ghép một bài Shopee với hai sản phẩm Woo, sửa từng phần được' );
opl_smoke_is( [ '1', '2', '3' ], $wpdb->get_col( "SELECT model_id FROM {$wpdb->prefix}opl_shopee_stock_sync WHERE item_id = 920 ORDER BY model_id" ), 'Chỉ phân loại đã ghép vào đồng bộ tồn kho' );
$fake->items[920]['models'][2]['model_sku'] = 'KHAC';
( new ProductSync( $plugin->context() ) )->process( [ 920 ] );
opl_smoke_post( 'catalog_link', $form + [ 'keep' => 'shopee' ] );
opl_smoke_is( $red, wc_get_product_id_by_sku( 'SON-DO' ), 'Một phân loại Woo không nhận hai SKU khác nhau' );

/* ---------- Gõ SKU cho phân loại website không bán, và SKU sản phẩm ---------- */

$html = opl_smoke_page( $page, [ 'view' => 'link', 'item' => '920' ] );
opl_smoke_has( 'name="skus[4]" value="CHUNG"', $html, 'Chưa chọn sản phẩm Woo vẫn gõ được SKU' );
opl_smoke_has( 'website không có SKU này', $html, 'Nói rõ SKU nào website không có' );
$fake->writes = [];
$typed        = [ 'item' => '920', 'product' => $parent, 'own' => 'OPL-SON-1', 'skus' => [ 1 => 'SERUM', 2 => 'KHAC', 3 => '', 4 => 'OPL-SON-1-C50' ] ];
opl_smoke_post( 'catalog_sku', [ 'own' => 'SKU có dấu' ] + $typed );
opl_smoke_is( [ [], true ], [ $fake->writes, false !== strpos( opl_smoke_notice(), 'không dùng được' ) ], 'SKU có dấu thì không ghi gì' );
$prices = array_column( $fake->items[920]['models'], 'price_info' );
opl_smoke_post( 'catalog_sku', $typed );
opl_smoke_has( 'Đã ghi 2 SKU', opl_smoke_notice(), 'Báo đúng số SKU đã ghi' );
opl_smoke_is( [ 'SERUM', 'KHAC', 'SON-DO', 'OPL-SON-1-C50' ], array_column( $fake->items[920]['models'], 'model_sku' ), 'Chỉ ô đã sửa mới ghi, ô trống giữ nguyên' );
opl_smoke_is(
	[
		'/api/v2/product/update_model' => [ [ 'item_id' => 920, 'model' => [ [ 'model_id' => 4, 'model_sku' => 'OPL-SON-1-C50' ] ] ] ],
		'/api/v2/product/update_item'  => [ [ 'item_id' => 920, 'item_sku' => 'OPL-SON-1' ] ],
	],
	$fake->writes,
	'Lên Shopee chỉ có SKU, không có giá, tồn, tên'
);
opl_smoke_is( $prices, array_column( $fake->items[920]['models'], 'price_info' ), 'Giá không đổi' );
opl_smoke_has( 'value="OPL-SON-1"', opl_smoke_page( $page, [ 'view' => 'link', 'item' => '920', 'product' => $parent ] ), 'Trang hiện SKU vừa ghi' );

/* ---------- Thêm, bớt phân loại của bài đang bán ---------- */

require __DIR__ . '/variations.php';

/* ---------- AI rà soát ---------- */

opl_smoke_post( 'catalog_queue', [ 'one' => 'audit:item:900' ] );
$draft = opl_smoke_draft( $plugin, DraftRepository::AUDIT, 900 );
opl_smoke_is( [ DraftRepository::DONE, 'Shopee ghi Garnet, web ghi Ruby' ], [ $draft['state'], $draft['issues'][0]['text'] ?? $draft['error'] ], 'AI báo chỗ lệch' );
$html = opl_smoke_page( $page, [ 'view' => 'drafts' ] );
opl_smoke_has( '1 điểm lệch', $html, 'Danh sách bản nháp hiện kết quả' );
opl_smoke_has( "value=\"20\" selected='selected'", $html, 'Tab Bản nháp mặc định 20 sản phẩm' );
opl_smoke_ids( $html, 900, (int) $draft['target_id'], 'Bản nháp' );
foreach ( [ '#' . $draft['target_id'], 'Website #' . $draft['target_id'], 'Shopee 900', 'OPL-PT-GAR-6' ] as $search ) {
	opl_smoke_has( 'view=draft&id=' . $draft['id'] . '"', html_entity_decode( opl_smoke_page( $page, [ 'view' => 'drafts', 's' => $search ] ) ), 'Bản nháp tìm ra bằng ' . $search );
}
opl_smoke_has( 'Không có bản nào khớp bộ lọc', opl_smoke_page( $page, [ 'view' => 'drafts', 'state' => 'error' ] ), 'Lọc bản nháp theo trạng thái' );
opl_smoke_ids( opl_smoke_page( $page, [ 'view' => 'draft', 'id' => $draft['id'] ] ), 900, (int) $draft['target_id'], 'Trang một bản nháp' );

/* ---------- Các trang còn lại ---------- */

opl_smoke_post( 'catalog_settings', [ 'catalog_template' => (string) $model, 'shopee_price' => 'regular', 'shopee_price_percent' => '5', 'shopee_weight' => '80', 'shopee_length' => '10', 'shopee_width' => '10', 'shopee_height' => '4' ] );
opl_smoke_is( [ $model, 'regular', 5.0, 80 ], [ $plugin->settings()->get( 'catalog_template' ), $plugin->settings()->get( 'shopee_price' ), $plugin->settings()->get( 'shopee_price_percent' ), $plugin->settings()->get( 'shopee_weight' ) ], 'Lưu tiêu chuẩn' );
$rates = [ 'catalog_template' => (string) $model, 'shopee_price' => 'sale', 'shopee_price_percent' => '5', 'percents' => [ $necks => '33,5', $rings => '', 999999 => '50' ], 'shopee_chain_price' => '399.000', 'woo_chain_price' => '266000' ];
opl_smoke_post( 'catalog_settings', [ 'percents' => [ $necks => 'ba mươi' ] ] + $rates );
opl_smoke_is( [], $plugin->settings()->get( 'shopee_price_categories' ), 'Mức cộng gõ sai thì không lưu' );
opl_smoke_post( 'catalog_settings', $rates );
opl_smoke_is( [ [ $necks => 33.5 ], 399000 ], [ $plugin->settings()->get( 'shopee_price_categories' ), $plugin->settings()->get( 'shopee_chain_price' ) ], 'Lưu mức cộng riêng từng danh mục' );
$html = opl_smoke_page( $page, [ 'view' => 'standard' ] );
opl_smoke_has( 'name="percents[' . $necks . ']"', $html, 'Bảng mức cộng có đủ danh mục' );
opl_smoke_has( 'id="opl-prices"', $html, 'Có bảng giá so với tiêu chuẩn' );
opl_smoke_has( 'Website đang bán', $html, 'Tính từ giá đang bán thì bảng ghi giá đang bán' );
opl_smoke_has( 'Shopee đang hơn web', $html, 'Bảng mức cộng có cột so hai sàn' );
opl_smoke_has( 'Cả shop', $html, 'Bảng mức cộng có dòng cả shop' );
opl_smoke_post( 'catalog_settings', [ 'shopee_price' => 'regular' ] + $rates );
opl_smoke_has( 'cần xem lại mức cộng', opl_smoke_notice(), 'Đổi loại giá mà giữ mức cũ thì được nhắc' );
$html = opl_smoke_page( $page, [ 'view' => 'standard' ] );
opl_smoke_has( 'Giá gốc website', $html, 'Tính từ giá gốc thì bảng ghi giá gốc' );
opl_smoke_post( 'catalog_settings', [ 'shopee_price' => 'sale', 'percents' => [ $necks => '20' ] ] + $rates );
opl_smoke_has( 'Đã lưu tiêu chuẩn', opl_smoke_notice(), 'Đổi cả mức cộng thì không nhắc' );
opl_smoke_post( 'catalog_settings', [ 'percents' => [ $necks => '' ] ] + $rates );
$html = opl_smoke_page( new SyncPage( $plugin ) );
opl_smoke_has( 'Cập nhật tất cả ngay', $html, 'Trang Đồng bộ có nút cập nhật tất cả' );
opl_smoke_has( 'Khớp cả hai sàn', $html, 'Trang Đồng bộ có số liệu hai sàn' );
opl_smoke_post( 'sync_all', [] );
opl_smoke_is( true, $plugin->scheduler()->has_pending( Scheduler::H_ORDERS, [ 'continue' ] ), 'Nút cập nhật tất cả xếp tác vụ' );
opl_smoke_has( 'OPL-RG-PRL-7', opl_smoke_page( new StockPage( $plugin ) ), 'SKU vừa ghép có ở trang Tồn kho' );
opl_smoke_post( 'catalog_draft', [ 'id' => $draft['id'], 'go' => 'delete' ] );
opl_smoke_is( null, ( new DraftRepository() )->get( 1, (int) $draft['id'] ), 'Xóa được bản nháp' );
/* ---------- Đơn hàng, Sản phẩm, Tài chính ---------- */

$income = [
	'shop_id' => 1, 'order_sn' => 'SMOKE0002', 'buyer_total_amount' => 35437500, 'order_selling_price' => 49690000, 'seller_discount' => 4316801, 'voucher_from_seller' => 1200000,
	'voucher_from_shopee' => 4474143, 'coins' => 34900, 'buyer_paid_shipping_fee' => 1600000, 'final_shipping_fee' => -1600000, 'shopee_shipping_rebate' => 1313100,
	'commission_fee' => 3460624, 'service_fee' => 1108713, 'seller_transaction_fee' => 1166682, 'order_ams_commission_fee' => 363656, 'withholding_vat_tax' => 120000, 'escrow_amount' => 32741200,
];
$wpdb->insert( $wpdb->prefix . 'opl_shopee_order_income', $income );
foreach ( [ 'products' => new ProductsPage( $plugin ), 'orders' => new OrdersPage( $plugin ), 'finance' => new FinancePage( $plugin ) ] as $name => $list ) {
	set_current_screen( 'shopee-sync_page_opl-shopee-' . $name );
	$pages[ $name ] = opl_smoke_page( $list );
}
opl_smoke_has( 'phân loại mỗi trang', $pages['products'], 'Trang Sản phẩm chọn được số dòng mỗi trang' );
set_current_screen( 'toplevel_page_opl-shopee' );
$pages['dashboard'] = opl_smoke_page( new DashboardPage( $plugin ) );
foreach ( [ 'products', 'dashboard' ] as $name ) {
	opl_smoke_has( 'value="opl_shopee_price_list"', $pages[ $name ], 'Trang ' . $name . ' có nút Xuất bảng giá' );
	opl_smoke_has( '<input type="checkbox" name="full" value="1">', $pages[ $name ], 'Trang ' . $name . ' có ô Nâng cao, mặc định không tick' );
}
foreach ( $pages as $name => $html ) {
	opl_smoke_has( '>v' . OPL_SHOPEE_VERSION . '</span>', $html, 'Trang ' . $name . ' ghi phiên bản plugin' );
}
opl_smoke_page( new ProductsPage( $plugin ), [ 'per' => '30' ] );
opl_smoke_is( '30', get_user_meta( 1, 'opl_shopee_products_per_page', true ), 'Trang Sản phẩm nhớ số dòng' );
opl_smoke_has( 'SMOKE0002', $pages['orders'], 'Trang Đơn hàng' );
opl_smoke_has( 'opl-breakdown__group', $pages['finance'], 'Trang Tài chính chia nhóm' );
opl_smoke_has( 'Phí sàn và thuế', $pages['finance'], 'Trang Tài chính có nhóm phí' );
opl_smoke_has( 'SKU mỗi trang', opl_smoke_page( new StockPage( $plugin ) ), 'Trang Tồn kho chọn được số dòng mỗi trang' );

/* ---------- Shopee chấm bài, quyền quảng cáo ---------- */

opl_smoke_has( 'Lấy kết quả chấm từ Shopee', opl_smoke_page( $page, [ 'view' => 'quality' ] ), 'Trang chấm bài khi chưa có gì' );
opl_smoke_post( 'catalog_check', [] );
$html = opl_smoke_page( $page, [ 'view' => 'quality' ] );
opl_smoke_has( 'Thêm ảnh, cần ít nhất 3 ảnh', $html, 'Nói việc cần làm bằng tiếng Việt' );
opl_smoke_has( 'Bị hạ hiển thị', $html, 'Báo bài bị hạ hiển thị' );
opl_smoke_has( "value=\"20\" selected='selected'", $html, 'Tab Shopee chấm bài mặc định 20 sản phẩm' );
opl_smoke_ids( $html, 900, wc_get_product_id_by_sku( 'OPL-PT-GAR-6' ), 'Shopee chấm bài' );
opl_smoke_is( 1, preg_match( '~<a class="button button-primary" href="https://banhang\.shopee\.vn/portal/product/\d+" target="_blank"~', $html ), 'Bài còn việc nên làm có nút sửa trong Kênh Người Bán' );
$html = opl_smoke_page( $page, [ 'view' => 'quality', 's' => 'Shopee 900' ] );
opl_smoke_is( [ 1, true ], [ substr_count( $html, '>Shopee 9' ), false !== strpos( $html, '1–1 trong 1 sản phẩm' ) ], 'Tìm một bài theo ID Shopee' );
foreach ( [ '3', '2', '1', '0', 'bad' ] as $level ) {
	opl_smoke_has( 'nav-tab-active', opl_smoke_page( $page, [ 'view' => 'quality', 'level' => $level ] ), 'Lọc bài theo mức ' . $level );
}

$ads_page = new AdsPage( $plugin );
opl_smoke_has( 'Bật đồng bộ quảng cáo', opl_smoke_page( $ads_page ), 'Chưa bật thì trang Quảng cáo mở phần Thiết lập' );
opl_smoke_post( 'ads_probe', [] );
opl_smoke_has( '2 chiến dịch: 1 đang chạy, 1 tạm dừng', opl_smoke_page( $ads_page, [ 'view' => 'setup' ] ), 'Kiểm tra quyền đọc được chiến dịch' );
opl_smoke_post( 'ads_settings', [ 'go' => 'on' ] );
opl_smoke_is( [ true, true ], [ $plugin->settings()->get( 'ads_sync' ), as_has_scheduled_action( Scheduler::H_ADS, [], Scheduler::GROUP ) ], 'Bật đồng bộ quảng cáo thì có tác vụ mỗi giờ' );
opl_smoke_is( true, $plugin->scheduler()->run( Scheduler::H_ADS, 30, false ), 'Đồng bộ quảng cáo: ' . ( $plugin->scheduler()->status( Scheduler::H_ADS )['message'] ?? '' ) );
for ( $i = 0; $i < 20 && true !== $plugin->scheduler()->run( Scheduler::H_ADS_BACKFILL, 30, false ); $i++ ) {
	continue;
}
$fake->ad_budget = 120000;
opl_smoke_post( 'ads_refresh', [] );
$html = opl_smoke_page( $ads_page );
opl_smoke_has( 'tự tăng ngân sách ngày sale', $html, 'Nhắc công tắc có thể tiêu vượt ngân sách' );
opl_smoke_has( 'Tiền quảng cáo theo giờ trong ngày', $html, 'Có biểu đồ theo giờ' );
$html = opl_smoke_page( $ads_page, [ 'view' => 'campaigns' ] );
opl_smoke_has( 'Mặt dây Garnet &lt;b&gt;6 li&lt;/b&gt;', $html, 'Tên chiến dịch được in an toàn' );
opl_smoke_has( 'src="https://cf.shopee.vn/file/a"', $html, 'Chiến dịch có ảnh sản phẩm' );
opl_smoke_has( '12 tháng</a>', $html, 'Chọn được 12 tháng' );
opl_smoke_has( 'Số liệu quảng cáo có từ', $html, 'Nói rõ số liệu có từ ngày nào khi xem 12 tháng' );
$html = opl_smoke_page( $ads_page, [ 'view' => 'campaign', 'id' => '11' ] );
opl_smoke_has( '<td>100.000 ₫</td><td>120.000 ₫</td>', $html, 'Ghi lại ngân sách cũ và mới' );
opl_smoke_has( 'nhẫn ngọc trai (broad, 1.200 ₫)', opl_smoke_page( $ads_page, [ 'view' => 'campaign', 'id' => '12' ] ), 'Hiện từ khóa và giá thầu' );
opl_smoke_has( 'GMV Max toàn shop, 28 ngày', opl_smoke_page( $ads_page, [ 'view' => 'products' ] ), 'Có số từng sản phẩm của GMV Max' );

/* ---------- Cập nhật ngay tại trang ---------- */

$html = opl_smoke_page( $ads_page, [ 'view' => 'campaigns' ] );
opl_smoke_has( '<input type="hidden" name="bar" value="ads">', $html, 'Tab Chiến dịch có nút Cập nhật ngay của Quảng cáo' );
opl_smoke_has( 'cập nhật lúc', $html, 'Thanh nói số liệu lấy lúc nào' );
opl_smoke_post( 'refresh', [ 'bar' => 'ads' ] );
opl_smoke_is( 'Quảng cáo: đã lấy số mới nhất.', opl_smoke_notice(), 'Bấm Cập nhật ngay ở trang Quảng cáo thì lấy số mới' );
opl_smoke_is( 'ok', $plugin->scheduler()->status( Scheduler::H_ADS )['status'] ?? '', 'Trang Đồng bộ thấy lần cập nhật này' );
opl_smoke_post( 'refresh', [ 'bar' => 'khac' ] );
opl_smoke_is( 'Không rõ cần cập nhật dữ liệu nào.', opl_smoke_notice(), 'Không chạy tác vụ lạ' );
opl_smoke_is( admin_url( 'admin.php?page=opl-shopee-ads&view=campaigns&id=11' ), SyncBar::back( 'ads', admin_url( 'admin.php?page=opl-shopee-ads&view=campaigns&id=11' ) ), 'Quay lại đúng tab đang xem' );
opl_smoke_is( Html::url( AdsPage::SLUG ), SyncBar::back( 'ads', admin_url( 'admin.php?page=opl-shopee-orders' ) ), 'Trang khác thì về trang của thanh' );
foreach ( [ 'products' => new ProductsPage( $plugin ), 'orders' => new OrdersPage( $plugin ), 'finance' => new FinancePage( $plugin ), 'stock' => new StockPage( $plugin ), 'catalog' => $page ] as $bar => $screen ) {
	set_current_screen( 'shopee-sync_page_' . SyncBar::PAGES[ $bar ][0] );
	$html = opl_smoke_page( $screen );
	opl_smoke_has( '<div class="opl-syncbar">', $html, 'Trang ' . $bar . ' có thanh Dữ liệu từ Shopee' );
	if ( 'stock' !== $bar || $plugin->settings()->get( 'stock_sync' ) ) {
		opl_smoke_has( '<input type="hidden" name="bar" value="' . $bar . '">', $html, 'Trang ' . $bar . ' có nút Cập nhật ngay' );
	}
}

/* ---------- Giá vốn theo nhóm ---------- */

$html = opl_smoke_page( $ads_page, [ 'view' => 'costs' ] );
opl_smoke_has( 'name="cost[pendant|PC|6|amethyst]"', $html, 'Khung giá vốn dựng từ sản phẩm và thuộc tính của website' );
opl_smoke_post( 'costs', [ 'cost' => [ 'pendant|PC|6|amethyst' => '180k', 'chain|kem||' => '60.000', 'ring|RG|7|ngoc trai bien' => '250' ], 'group' => [ 'ring' => '40%' ], 'packing' => '15.000' ] );
opl_smoke_is( '180000', get_option( 'opl_shopee_costs' )['parts']['pendant|PC|6|amethyst'], 'Lưu giá vốn' );
$html = opl_smoke_page( $ads_page, [ 'view' => 'costs' ] );
opl_smoke_has( 'value="180.000"', $html, 'Hiện lại giá vốn đã lưu' );
opl_smoke_has( 'Mặt 4 cánh hoa 6 li Amethyst + Dây bán kèm mặt', $html, 'Combo cộng mặt và dây' );
opl_smoke_has( 'chưa đủ 10 đơn', $html, 'Ít đơn thì nói chưa tính được' );
$html = opl_smoke_page( $ads_page, [ 'view' => 'campaigns' ] );
opl_smoke_has( 'Nhận định', $html, 'Bảng chiến dịch có nhận định' );

/** Trang giá vốn với sản phẩm thật của website, để xem giao diện ở cỡ thật. */
final class Opl_Smoke_Costs {

	public function render(): void {
		$products = [];
		foreach ( json_decode( file_get_contents( __DIR__ . '/../fixtures/website-products.json' ), true ) as $i => $row ) {
			$units = [];
			foreach ( $row['options'] ? $row['options'] : [ '' ] as $option ) {
				$price   = 0 !== strpos( $row['sku'], 'OPL-P' ) ? ( false !== strpos( $option, 'chiếc' ) ? $row['min'] : $row['max'] ) : ( 'Dây' === $option ? $row['min'] : ( false !== strpos( $option, 'Combo' ) ? $row['max'] : $row['max'] - $row['min'] ) );
				$units[] = [ 'id' => $i, 'sku' => $row['options'] ? '' : $row['sku'], 'name' => $option, 'price' => 100 * $price, 'stock' => 1 ];
			}
			$products[ $i ] = [ 'id' => $i, 'name' => $row['name'], 'sku' => $row['sku'], 'status' => 'publish', 'variable' => (bool) $row['options'], 'stone' => $row['stone'], 'stone_size' => $row['size'], 'units' => $units ];
		}
		$book = new CostBook( $products, [ 'parts' => [ 'ring|RG|7|garnet' => '800000', 'ring|RG|7|moissanite trang' => '1300000', 'pendant|PC|6|garnet' => '600000', 'chain|kem|45|' => '90000' ], 'groups' => [ 'ring' => '40%', 'pendant' => '35%', 'necklace' => '45%' ], 'packing' => 15000 ] );
		$sold = [ [ 'item_id' => 1, 'sku' => 'OPL-RG-GAR-7-S9', 'item_name' => '', 'model_name' => 'Size 9', 'units' => 40, 'revenue' => 40 * 180000000 ], [ 'item_id' => 2, 'sku' => '', 'item_name' => 'Không rõ', 'model_name' => '', 'units' => 5, 'revenue' => 5 * 100000000 ] ];
		echo '<div class="wrap opl-shopee">';
		( new CostForm( $book, new ShopEconomics( $book, [ 'orders' => 50, 'cancelled' => 4, 'revenue' => 46 * 165000000, 'paid_out' => 46 * 140000000, 'settled' => 46, 'settled_revenue' => 46 * 165000000 ], $sold ) ) )->render();
		echo '</div>';
	}
}
opl_smoke_has( 'Nụ 4 cánh hoa 4 li', opl_smoke_page( new Opl_Smoke_Costs() ), 'Trang giá vốn với sản phẩm thật' );

opl_smoke_post( 'ads_settings', [ 'go' => 'save', 'ads_cap_day' => '200.000', 'ads_cap_month' => '' ] );
opl_smoke_is( [ 200000, 0, true ], [ $plugin->settings()->get( 'ads_cap_day' ), $plugin->settings()->get( 'ads_cap_month' ), $plugin->settings()->get( 'ads_sync' ) ], 'Lưu hạn mức, không đụng công tắc' );
opl_smoke_has( 'Đã lấy xong', opl_smoke_page( $ads_page, [ 'view' => 'setup' ] ), 'Lịch sử 6 tháng đã lấy xong' );
opl_smoke_has( 'Quảng cáo</strong>', opl_smoke_page( new SyncPage( $plugin ) ), 'Trang Đồng bộ có dòng Quảng cáo' );
opl_smoke_post( 'ads_settings', [ 'go' => 'off' ] );
opl_smoke_is( [ false, false ], [ $plugin->settings()->get( 'ads_sync' ), as_has_scheduled_action( Scheduler::H_ADS, [], Scheduler::GROUP ) ], 'Tắt thì gỡ tác vụ' );
$html = opl_smoke_page( $ads_page, [ 'view' => 'campaigns' ] );
opl_smoke_has( 'Bật ở tab Thiết lập', $html, 'Tắt thì thanh nói chỗ bật lại' );
opl_smoke_is( false, strpos( $html, 'name="bar"' ), 'Tắt thì không có nút Cập nhật ngay' );
opl_smoke_is( [], preg_grep( '#/ads/(?!get_)#', array_keys( $fake->writes ) ), 'Không gọi API nào sửa quảng cáo' );

opl_smoke_post( 'ai_settings', [ 'forget' => '1' ] );
opl_smoke_is( false, $plugin->ai()->ready(), 'Xóa được khóa AI' );

/* ---------- Đồng bộ ảnh, bài, video của sản phẩm có ở cả hai sàn ---------- */

require __DIR__ . '/content.php';

/* ---------- Trang trí ảnh theo mẫu ---------- */

require __DIR__ . '/decor.php';
opl_smoke_keep_pictures( $fake->files, $fake->bucket );

/* ---------- Nhiều sản phẩm: mỗi tab mở ra đúng 20 dòng ---------- */

for ( $i = 1; $i <= 45; $i++ ) {
	$one = new WC_Product_Simple();
	$one->set_name( 'Thử nhiều dòng ' . $i );
	$one->set_status( $i % 2 ? 'publish' : 'draft' );
	$many[] = $one->save();
	( new DraftRepository() )->queue( 1, DraftRepository::TO_SHOPEE, end( $many ), 'Thử nhiều dòng ' . $i, [], 1 );
}
foreach ( [ '' => 'rows[]', 'drafts' => '>Mở</a>' ] as $view => $mark ) {
	$get = [ 's' => 'thử nhiều dòng' ] + ( '' === $view ? [] : [ 'view' => $view ] );
	foreach ( [ [ [], 20, '1–20 trong 45' ], [ [ 'paged' => '3' ], 5, '41–45 trong 45' ], [ [ 'per' => '30' ], 30, '1–30 trong 45' ] ] as [ $more, $rows, $says ] ) {
		$html = opl_smoke_page( $page, $get + $more );
		opl_smoke_is( [ $rows, true ], [ substr_count( $html, $mark ), false !== strpos( $html, $says . ' sản phẩm' ) ], 'Tab "' . $view . '" ' . wp_json_encode( $more ) . ' hiện ' . $rows . ' dòng' );
	}
}
$html = opl_smoke_page( $page, [ 's' => 'thử nhiều dòng', 'paged' => '2' ] );
opl_smoke_is( [ true, true, true ], [ false !== strpos( $html, '« Trước</a>' ), false !== strpos( $html, 'Sau »</a>' ), false !== strpos( $html, 'Chưa đăng trên website (bản nháp).' ) ], 'Nút lật trang và trạng thái viết bằng tiếng Việt' );
opl_smoke_ids( opl_smoke_page( $page, [ 's' => '#' . $many[1] ] ), 0, $many[1], 'Sản phẩm website còn là bản nháp' );
opl_smoke_has( 'preview=true', ProductLinks::woo_url( $many[1] ), 'Bản nháp thì mở trang xem trước' );
$from = admin_url( 'admin.php?page=opl-shopee-catalog&view=drafts&s=nhi%E1%BB%81u&paged=2' );
$row  = ( new DraftRepository() )->find( 1, DraftRepository::TO_SHOPEE, $many[44] );
( new DraftRepository() )->save( (int) $row['id'], [ 'state' => DraftRepository::DRAFT ], $row['data'] );
opl_smoke_is( $from, opl_smoke_post( 'catalog_draft', [ 'id' => $row['id'], 'go' => 'delete' ], $from ), 'Xóa một bản nháp thì ở lại đúng trang đang lọc' );
opl_smoke_is( null, ( new DraftRepository() )->find( 1, DraftRepository::TO_SHOPEE, $many[44] ), 'Bản nháp đã xóa' );
$from = admin_url( 'admin.php?page=opl-shopee-catalog&view=content&show=odd' );
opl_smoke_is( $from, opl_smoke_post( 'catalog_queue', [ 'op' => 'sync' ], $from ), 'Quên đánh dấu dòng thì ở lại tab Ảnh và bài đăng' );
wp_trash_post( $many[0] );
opl_smoke_has( 'Website #' . $many[0] . ' <span class="opl-badge opl-badge--bad">đã xóa</span>', opl_smoke_page( $page, [ 'view' => 'drafts', 's' => '#' . $many[0] ] ), 'Sản phẩm đã xóa thì nói rõ, không dẫn tới trang lỗi' );

opl_smoke_is( [], $fake->unknown, 'Không gọi API Shopee nào khác' );
opl_smoke_no_errors();
opl_smoke_done( 'Ghép 2 sàn chạy đúng trên WordPress + WooCommerce thật.' );
