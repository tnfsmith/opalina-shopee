<?php
/**
 * Price list of the shop's products on Shopee as an Excel file, from the products already synced. The basic list is one
 * sheet with prices and stock. The full one adds everything Shopee says about each variation and each product.
 * No buyer data and no cost prices: the file may be passed on.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Export;

use Opalina\ShopeeSync\Catalog\ListingCheck;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;
use Opalina\ShopeeSync\Catalog\WooDraft;
use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class PriceList {

	/** Số sản phẩm đọc dữ liệu gốc mỗi lần (mô tả, ảnh… khá nặng). */
	const CHUNK = 50;

	const CONDITIONS = [
		'NEW'  => 'Mới',
		'USED' => 'Đã sử dụng',
	];

	/** @var int */
	private $shop_id;

	public function __construct( int $shop_id ) {
		$this->shop_id = $shop_id;
	}

	/** File name: day of the export, and "nang-cao" for the full list. */
	public static function filename( bool $full, int $at ): string {
		return 'bang-gia-shopee-' . ( $full ? 'nang-cao-' : '' ) . Time::format( $at, 'Y-m-d' ) . '.xlsx';
	}

	/**
	 * @param string                                                    $from       First day (Y-m-d) of the units sold in the full list.
	 * @param string                                                    $to         Last day.
	 * @param array<int,array{id:int,parent:int,name:string,leaf:bool}> $categories ShopeeStandard::categories(); empty = only ids.
	 * @throws SyncException When the dates are wrong or the shop has no product yet.
	 */
	public function build( bool $full, string $shop_label, string $from, string $to, array $categories = [], ?int $at = null ): Xlsx {
		$units = $this->units( $full );
		if ( ! $units ) {
			throw new SyncException( 'Chưa có sản phẩm Shopee nào để xuất. Hãy đồng bộ sản phẩm trước.' );
		}
		$at    = $at ?? time();
		$intro = [
			[ 'Shop', $shop_label ],
			[ 'Số dòng', count( $units ) . ' phân loại của ' . count( array_unique( array_column( $units, 'item_id' ) ) ) . ' sản phẩm đang có trên Shopee' ],
			[ 'Số liệu lấy từ Shopee lúc', max( array_map( 'intval', array_column( $units, 'synced_at' ) ) ), 'stamp' ],
			[ 'Xuất lúc', $at, 'stamp' ],
		];
		$xlsx  = new Xlsx( 'Bảng giá sản phẩm Shopee' );
		$xlsx->add_sheet( 'Bảng giá', self::price_columns(), $this->price_rows( $units ), $intro );
		if ( $full ) {
			[ $from_ts, $to_ts ] = Time::day_range( $from, $to );
			$sold                = [];
			foreach ( ( new Queries( $this->shop_id ) )->models_sold( $from_ts, $to_ts ) as $row ) {
				$sold[ (int) $row['item_id'] ][ (int) $row['model_id'] ] = [ (int) $row['units'], (int) $row['revenue'] ];
			}
			$period = ' ' . Time::format( $from_ts, 'd/m/Y' ) . ' – ' . Time::format( $to_ts, 'd/m/Y' );
			$xlsx->add_sheet( 'Sản phẩm', self::item_columns( $period ), $this->item_rows( $units, $sold, $categories ) );
			$xlsx->add_sheet( 'Phân loại', self::unit_columns( $period ), self::unit_rows( $units, $sold ) );
		}
		return $xlsx;
	}

	/**
	 * Every variation of the products still on Shopee, by name.
	 *
	 * @param bool $raw Also what Shopee said about the variation.
	 * @return array<int,array<string,mixed>>
	 */
	private function units( bool $raw ): array {
		global $wpdb;
		$m     = Tables::name( 'models' );
		$it    = Tables::name( 'items' );
		$extra = $raw ? ', m.raw' : '';
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.item_id, m.model_id, m.sku, m.model_name, m.model_status, m.currency, m.current_price, m.original_price, m.stock_available, m.stock_reserved, m.stock_seller, m.synced_at, i.item_name, i.item_status{$extra}
				FROM {$m} m JOIN {$it} i ON i.shop_id = m.shop_id AND i.item_id = m.item_id
				WHERE m.shop_id = %d AND i.item_status NOT IN ('MISSING','SELLER_DELETE','SHOPEE_DELETE') ORDER BY i.item_name, m.item_id, m.model_id",
				$this->shop_id
			),
			ARRAY_A
		);
	}

	/**
	 * @return array<int,array{title:string,type:string,width?:float}>
	 */
	private static function price_columns(): array {
		return [
			self::col( 'STT', 'int', 6 ),
			self::col( 'SKU', 'text', 20 ),
			self::col( 'Tên sản phẩm', 'text', 60 ),
			self::col( 'Phân loại', 'text', 26 ),
			self::col( 'Giá gốc', 'money' ),
			self::col( 'Giá đang bán', 'money' ),
			self::col( 'Giảm (%)', 'number' ),
			self::col( 'Tồn kho', 'int' ),
			self::col( 'Trạng thái', 'text', 14 ),
			self::col( 'ID sản phẩm', 'text', 16 ),
			self::col( 'Trang bán trên Shopee', 'text', 48 ),
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $units units().
	 * @return \Generator<int,array<int,mixed>>
	 */
	private function price_rows( array $units ): \Generator {
		foreach ( $units as $i => $row ) {
			yield [
				$i + 1,
				$row['sku'],
				$row['item_name'],
				$row['model_name'],
				$row['original_price'] ?? $row['current_price'],
				$row['current_price'],
				self::discount( $row ),
				$row['stock_available'],
				self::status( (string) $row['item_status'] ),
				(string) $row['item_id'],
				$this->page( (int) $row['item_id'] ),
			];
		}
	}

	/**
	 * @return array<int,array{title:string,type:string,width?:float}>
	 */
	private static function unit_columns( string $period ): array {
		return [
			self::col( 'ID sản phẩm', 'text', 16 ),
			self::col( 'ID phân loại', 'text', 16 ),
			self::col( 'Tên sản phẩm', 'text', 60 ),
			self::col( 'Phân loại', 'text', 26 ),
			self::col( 'SKU', 'text', 20 ),
			self::col( 'Trạng thái phân loại', 'text', 20 ),
			self::col( 'Tiền tệ', 'text', 9 ),
			self::col( 'Giá gốc', 'money' ),
			self::col( 'Giá đang bán', 'money' ),
			self::col( 'Giảm (%)', 'number' ),
			self::col( 'Tồn khách mua được', 'int', 14 ),
			self::col( 'Tồn giữ cho khuyến mãi', 'int', 14 ),
			self::col( 'Tồn shop đặt', 'int', 14 ),
			self::col( 'Đã bán' . $period, 'int', 16 ),
			self::col( 'Doanh số' . $period, 'money' ),
			self::col( 'Mã vạch (GTIN)', 'text', 18 ),
			self::col( 'Cân nặng riêng (kg)', 'number', 12 ),
			self::col( 'Số liệu lấy lúc', 'datetime' ),
		];
	}

	/**
	 * @param array<int,array<string,mixed>>               $units units().
	 * @param array<int,array<int,array{0:int,1:int}>> $sold  item_id => model_id => units, revenue.
	 * @return \Generator<int,array<int,mixed>>
	 */
	private static function unit_rows( array $units, array $sold ): \Generator {
		foreach ( $units as $row ) {
			$raw    = self::decode( $row['raw'] ?? null );
			$bought = $sold[ (int) $row['item_id'] ][ (int) $row['model_id'] ] ?? [ 0, 0 ];
			yield [
				(string) $row['item_id'],
				(int) $row['model_id'] ? (string) $row['model_id'] : '',
				$row['item_name'],
				$row['model_name'],
				$row['sku'],
				'MODEL_UNAVAILABLE' === $row['model_status'] ? 'Không bán' : 'Đang bán',
				$row['currency'],
				$row['original_price'] ?? $row['current_price'],
				$row['current_price'],
				self::discount( $row ),
				$row['stock_available'],
				$row['stock_reserved'],
				$row['stock_seller'],
				$bought[0],
				$bought[1],
				self::gtin( $raw ),
				self::positive( $raw['weight'] ?? null ),
				(int) $row['synced_at'],
			];
		}
	}

	/**
	 * @return array<int,array{title:string,type:string,width?:float}>
	 */
	private static function item_columns( string $period ): array {
		return [
			self::col( 'ID sản phẩm', 'text', 16 ),
			self::col( 'Tên sản phẩm', 'text', 60 ),
			self::col( 'SKU sản phẩm', 'text', 20 ),
			self::col( 'Trạng thái', 'text', 14 ),
			self::col( 'Ngành hàng', 'text', 44 ),
			self::col( 'ID ngành hàng', 'text', 14 ),
			self::col( 'Thương hiệu', 'text', 18 ),
			self::col( 'Tình trạng hàng', 'text', 14 ),
			self::col( 'Số phân loại', 'int' ),
			self::col( 'Giá thấp nhất', 'money' ),
			self::col( 'Giá cao nhất', 'money' ),
			self::col( 'Giá bán sỉ', 'text', 30 ),
			self::col( 'Tổng tồn kho', 'int' ),
			self::col( 'Đã bán' . $period, 'int', 16 ),
			self::col( 'Doanh số' . $period, 'money' ),
			self::col( 'Đã bán tích lũy (Shopee)', 'int', 14 ),
			self::col( 'Lượt xem (Shopee)', 'int', 12 ),
			self::col( 'Lượt thích', 'int' ),
			self::col( 'Điểm đánh giá', 'number' ),
			self::col( 'Số đánh giá', 'int' ),
			self::col( 'Mức chất lượng bài đăng', 'text', 16 ),
			self::col( 'Việc Shopee gợi ý sửa', 'text', 40 ),
			self::col( 'Mã vạch (GTIN)', 'text', 18 ),
			self::col( 'Cân nặng (kg)', 'number', 12 ),
			self::col( 'Dài (cm)', 'number' ),
			self::col( 'Rộng (cm)', 'number' ),
			self::col( 'Cao (cm)', 'number' ),
			self::col( 'Hàng đặt trước', 'text', 12 ),
			self::col( 'Số ngày chuẩn bị hàng', 'int', 12 ),
			self::col( 'Đơn vị vận chuyển đang bật', 'text', 36 ),
			self::col( 'Thuộc tính', 'text', 50 ),
			self::col( 'Mô tả', 'text', 60 ),
			self::col( 'Số ảnh', 'int' ),
			self::col( 'Địa chỉ ảnh', 'text', 50 ),
			self::col( 'Địa chỉ video', 'text', 40 ),
			self::col( 'Ngày tạo', 'datetime' ),
			self::col( 'Ngày sửa gần nhất', 'datetime' ),
			self::col( 'Trang bán trên Shopee', 'text', 48 ),
			self::col( 'Kênh Người Bán', 'text', 50 ),
			self::col( 'Số liệu lấy lúc', 'datetime' ),
		];
	}

	/**
	 * One row per product, in the order of the price list.
	 *
	 * @param array<int,array<string,mixed>>                            $units      units().
	 * @param array<int,array<int,array{0:int,1:int}>>                  $sold       item_id => model_id => units, revenue.
	 * @param array<int,array{id:int,parent:int,name:string,leaf:bool}> $categories Categories.
	 * @return \Generator<int,array<int,mixed>>
	 */
	private function item_rows( array $units, array $sold, array $categories ): \Generator {
		global $wpdb;
		$it      = Tables::name( 'items' );
		$count   = array_count_values( array_map( 'intval', array_column( $units, 'item_id' ) ) );
		$quality = ListingCheck::last( $this->shop_id )['rows'];
		foreach ( array_chunk( array_keys( $count ), self::CHUNK ) as $ids ) {
			$in    = Db::placeholders( $ids, '%d' );
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$it} WHERE shop_id = %d AND item_id IN ({$in})", array_merge( [ $this->shop_id ], $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
			$items = array_column( $rows, null, 'item_id' );
			foreach ( $ids as $id ) {
				if ( isset( $items[ $id ] ) ) {
					yield $this->item_row( $items[ $id ], $count[ $id ], $sold[ $id ] ?? [], $categories, $quality[ $id ] ?? [] );
				}
			}
		}
	}

	/**
	 * @param array<string,mixed>                                       $item       Row of items.
	 * @param array<int,array{0:int,1:int}>                             $sold       model_id => units, revenue.
	 * @param array<int,array{id:int,parent:int,name:string,leaf:bool}> $categories Categories.
	 * @param array<string,mixed>                                       $quality    Row of ListingCheck::last(), empty when never asked.
	 * @return array<int,mixed>
	 */
	private function item_row( array $item, int $variations, array $sold, array $categories, array $quality ): array {
		$id     = (int) $item['item_id'];
		$base   = Field::dig( self::decode( $item['raw'] ), [ 'base' ] );
		$base   = is_array( $base ) ? $base : [];
		$size   = is_array( $base['dimension'] ?? null ) ? $base['dimension'] : [];
		$images = Field::dig( $base, [ 'image', 'image_url_list' ] );
		$images = array_filter( is_array( $images ) ? $images : [], 'is_string' );
		$order  = is_array( $base['pre_order'] ?? null ) ? $base['pre_order'] : [];
		$facts  = array_map(
			static function ( array $fact ): string {
				return $fact['name'] . ': ' . $fact['value'];
			},
			WooDraft::facts( $base )
		);
		$tasks  = array_intersect_key( ListingCheck::TASKS, array_flip( array_map( 'intval', (array) ( $quality['tasks'] ?? [] ) ) ) );
		return [
			(string) $id,
			$item['item_name'],
			$item['item_sku'],
			self::status( (string) $item['item_status'] ),
			ShopeeStandard::path( $categories, (int) $item['category_id'] )['name'],
			(int) $item['category_id'] ? (string) $item['category_id'] : '',
			$item['brand_name'],
			self::CONDITIONS[ strtoupper( Field::str( $base['condition'] ?? '' ) ) ] ?? '',
			$variations,
			$item['price_min'],
			$item['price_max'],
			self::wholesale( $base, (string) $item['currency'] ),
			$item['stock_total'],
			array_sum( array_column( $sold, 0 ) ),
			array_sum( array_column( $sold, 1 ) ),
			$item['sale'],
			$item['views'],
			$item['likes'],
			$item['rating_star'],
			$item['comment_count'],
			isset( $quality['level'] ) ? ListingCheck::LEVELS[ (int) $quality['level'] ][0] ?? '' : '',
			implode( '; ', $tasks ),
			self::gtin( $base ),
			self::positive( $base['weight'] ?? null ),
			self::positive( $size['package_length'] ?? null ),
			self::positive( $size['package_width'] ?? null ),
			self::positive( $size['package_height'] ?? null ),
			$order ? ( empty( $order['is_pre_order'] ) ? 'Không' : 'Có' ) : '',
			self::positive( $order['days_to_ship'] ?? null ),
			self::couriers( $base ),
			implode( '; ', $facts ),
			WooDraft::description( $base ),
			count( $images ),
			implode( "\n", $images ),
			self::videos( $base ),
			$item['create_time'],
			$item['update_time'],
			$this->page( $id ),
			'https://banhang.shopee.vn/portal/product/' . $id,
			(int) $item['synced_at'],
		];
	}

	/** The product's public page. */
	private function page( int $item_id ): string {
		return 'https://shopee.vn/product/' . $this->shop_id . '/' . $item_id;
	}

	private static function status( string $status ): string {
		return Queries::ITEM_STATUSES[ $status ] ?? $status;
	}

	/**
	 * How much below the original price it sells, in percent; null when it does not.
	 *
	 * @param array<string,mixed> $row Unit.
	 */
	private static function discount( array $row ): ?float {
		$original = (int) $row['original_price'];
		$current  = (int) $row['current_price'];
		return null !== $row['current_price'] && $original > $current ? round( ( $original - $current ) * 100 / $original, 1 ) : null;
	}

	/**
	 * @param array<string,mixed> $base Base info.
	 */
	private static function wholesale( array $base, string $currency ): string {
		$out = [];
		foreach ( is_array( $base['wholesales'] ?? null ) ? $base['wholesales'] : [] as $tier ) {
			$price = is_array( $tier ) ? Field::money( $tier['unit_price'] ?? null ) : null;
			if ( null !== $price ) {
				$out[] = 'Mua ' . (int) ( $tier['min_count'] ?? 0 ) . '–' . (int) ( $tier['max_count'] ?? 0 ) . ': ' . Money::format( $price, $currency );
			}
		}
		return implode( '; ', $out );
	}

	/**
	 * @param array<string,mixed> $base Base info.
	 */
	private static function couriers( array $base ): string {
		$out = [];
		foreach ( is_array( $base['logistic_info'] ?? null ) ? $base['logistic_info'] : [] as $channel ) {
			if ( is_array( $channel ) && ! empty( $channel['enabled'] ) ) {
				$out[] = Field::str( $channel['logistic_name'] ?? '' );
			}
		}
		return implode( ', ', array_filter( $out ) );
	}

	/**
	 * @param array<string,mixed> $base Base info.
	 */
	private static function videos( array $base ): string {
		$out = [];
		foreach ( is_array( $base['video_info'] ?? null ) ? $base['video_info'] : [] as $video ) {
			$out[] = is_array( $video ) ? Field::str( $video['video_url'] ?? '', 1000 ) : '';
		}
		return implode( "\n", array_filter( $out ) );
	}

	/**
	 * Barcode; Shopee writes "00" for "this product has none".
	 *
	 * @param array<string,mixed> $source Base info or model.
	 */
	private static function gtin( array $source ): string {
		$code = Field::str( $source['gtin_code'] ?? '' );
		return '' === trim( $code, '0' ) ? '' : $code;
	}

	/**
	 * @param mixed $value Number from Shopee; 0 means not stated.
	 */
	private static function positive( $value ): ?float {
		return is_numeric( $value ) && (float) $value > 0 ? (float) $value : null;
	}

	/**
	 * @param mixed $json Stored JSON.
	 * @return array<string,mixed>
	 */
	private static function decode( $json ): array {
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $data ) ? $data : [];
	}

	/**
	 * @return array{title:string,type:string,width?:float}
	 */
	private static function col( string $title, string $type = 'text', ?float $width = null ): array {
		$col = [
			'title' => $title,
			'type'  => $type,
		];
		return null === $width ? $col : $col + [ 'width' => $width ];
	}
}
