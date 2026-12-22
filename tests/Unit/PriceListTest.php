<?php
/**
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\ListingCheck;
use Opalina\ShopeeSync\Export\PriceList;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class PriceListTest extends TestCase {

	const SHOP = 77;

	const CATEGORIES = [
		10 => [
			'id'     => 10,
			'parent' => 0,
			'name'   => 'Phụ kiện',
			'leaf'   => false,
		],
		11 => [
			'id'     => 11,
			'parent' => 10,
			'name'   => 'Dây chuyền',
			'leaf'   => true,
		],
	];

	/** @var mixed */
	private $saved_wpdb;

	/** @var SqliteWpdb */
	private $db;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) || ! class_exists( \ZipArchive::class ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite và ZipArchive.' );
		}
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$this->db                    = new SqliteWpdb();
		$GLOBALS['wpdb']             = $this->db;
		$GLOBALS['opl_test_options'] = [];
		$this->db->create_tables( [ 'items', 'models', 'orders', 'order_items' ] );
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	public function test_basic_list_has_prices_of_products_still_on_shopee(): void {
		$this->shop();
		$sheets = $this->sheets( ( new PriceList( self::SHOP ) )->build( false, 'OPALINA (#77)', '', '', [], self::ts( '2026-12-22 09:00' ) )->build() );

		$this->assertSame( [ 'Bảng giá' ], array_keys( $sheets ) );
		[ $header, $rows ] = $this->table( $sheets['Bảng giá'] );
		$this->assertSame( [ 'STT', 'SKU', 'Tên sản phẩm', 'Phân loại', 'Giá gốc', 'Giá đang bán', 'Giảm (%)', 'Tồn kho', 'Trạng thái', 'ID sản phẩm', 'Trang bán trên Shopee' ], $header );
		$this->assertSame(
			[
				[ '1', 'OPL-N-1', 'Dây chuyền <bạc> & đá', 'Tím, 45cm', '500000', '400000', '20', '7', 'Đang bán', '40000000001', 'https://shopee.vn/product/77/40000000001' ],
				[ '2', 'OPL-N-2', 'Dây chuyền <bạc> & đá', 'Hồng, 45cm', '500000', '500000', '', '0', 'Đang bán', '40000000001', 'https://shopee.vn/product/77/40000000001' ],
				[ '3', '=1+1', 'Nhẫn ngọc trai', '', '350000', '350000', '', '3', 'Đã ẩn', '40000000002', 'https://shopee.vn/product/77/40000000002' ],
			],
			$rows
		);
		$this->assertStringContainsString( '3 phân loại của 2 sản phẩm', implode( ' ', array_merge( ...$sheets['Bảng giá'] ) ) );
		$this->sample( false );
	}

	public function test_full_list_adds_everything_about_the_products(): void {
		$this->shop();
		$GLOBALS['opl_test_options'][ ListingCheck::OPTION ] = [
			'shop' => self::SHOP,
			'at'   => 1,
			'rows' => [
				40000000001 => [
					'level' => 1,
					'tasks' => [ 1, 6 ],
				],
			],
		];

		$sheets = $this->sheets( ( new PriceList( self::SHOP ) )->build( true, 'OPALINA (#77)', '2026-12-01', '2026-12-22', self::CATEGORIES, self::ts( '2026-12-22 09:00' ) )->build() );
		$this->assertSame( [ 'Bảng giá', 'Sản phẩm', 'Phân loại' ], array_keys( $sheets ) );

		[ $header, $rows ] = $this->table( $sheets['Sản phẩm'] );
		$this->assertCount( 2, $rows );
		$first = array_combine( $header, $rows[0] );
		$this->assertSame( 'Phụ kiện › Dây chuyền', $first['Ngành hàng'] );
		$this->assertSame( 'Mới', $first['Tình trạng hàng'] );
		$this->assertSame( '2', $first['Số phân loại'] );
		$this->assertSame( [ '400000', '500000' ], [ $first['Giá thấp nhất'], $first['Giá cao nhất'] ] );
		$this->assertStringContainsString( 'Mua 3–10: 380.000', $first['Giá bán sỉ'] );
		$this->assertSame( [ '3', '1200000' ], [ $first['Đã bán 01/12/2026 – 22/12/2026'], $first['Doanh số 01/12/2026 – 22/12/2026'] ] );
		$this->assertSame( [ '120', '4.85' ], [ $first['Đã bán tích lũy (Shopee)'], $first['Điểm đánh giá'] ] );
		$this->assertSame( [ 'Cần cải thiện', 'Thêm ảnh, cần ít nhất 3 ảnh; Điền thương hiệu' ], [ $first['Mức chất lượng bài đăng'], $first['Việc Shopee gợi ý sửa'] ] );
		$this->assertSame( '', $first['Mã vạch (GTIN)'] );
		$this->assertSame( [ '0.15', '20', '10', '5' ], [ $first['Cân nặng (kg)'], $first['Dài (cm)'], $first['Rộng (cm)'], $first['Cao (cm)'] ] );
		$this->assertSame( [ 'Không', '2' ], [ $first['Hàng đặt trước'], $first['Số ngày chuẩn bị hàng'] ] );
		$this->assertSame( 'Hỏa Tốc', $first['Đơn vị vận chuyển đang bật'] );
		$this->assertSame( 'Chất liệu: Bạc 925', $first['Thuộc tính'] );
		$this->assertSame( "Dòng một\nDòng hai", $first['Mô tả'] );
		$this->assertSame( [ '2', "https://cf.shopee.vn/a\nhttps://cf.shopee.vn/b" ], [ $first['Số ảnh'], $first['Địa chỉ ảnh'] ] );
		$this->assertSame( 'https://cf.shopee.vn/v.mp4', $first['Địa chỉ video'] );
		$this->assertSame( 'https://banhang.shopee.vn/portal/product/40000000001', $first['Kênh Người Bán'] );

		// Sản phẩm chưa có dữ liệu gốc: vẫn có dòng, ô không biết để trống.
		$second = array_combine( $header, $rows[1] );
		$this->assertSame( [ 'Nhẫn ngọc trai', 'Đã ẩn', '', '0', '' ], [ $second['Tên sản phẩm'], $second['Trạng thái'], $second['Mô tả'], $second['Số ảnh'], $second['Hàng đặt trước'] ] );

		[ $header, $rows ] = $this->table( $sheets['Phân loại'] );
		$this->assertCount( 3, $rows );
		$first = array_combine( $header, $rows[0] );
		$this->assertSame( [ '90000000001', '7', '1', '8', '3', '8930000000017', '0.2' ], [ $first['ID phân loại'], $first['Tồn khách mua được'], $first['Tồn giữ cho khuyến mãi'], $first['Tồn shop đặt'], $first['Đã bán 01/12/2026 – 22/12/2026'], $first['Mã vạch (GTIN)'], $first['Cân nặng riêng (kg)'] ] );
		$this->assertSame( '', $rows[2][1] );
		$this->sample( true );
	}

	public function test_without_category_names_the_id_is_still_there(): void {
		$this->shop();
		$sheets            = $this->sheets( ( new PriceList( self::SHOP ) )->build( true, 'OPALINA', '2026-12-01', '2026-12-22' )->build() );
		[ $header, $rows ] = $this->table( $sheets['Sản phẩm'] );
		$first             = array_combine( $header, $rows[0] );
		$this->assertSame( [ '', '11' ], [ $first['Ngành hàng'], $first['ID ngành hàng'] ] );
	}

	/** More products than are read at once: all of them, once each, in order. */
	public function test_many_products(): void {
		for ( $i = 1; $i <= PriceList::CHUNK * 2 + 1; $i++ ) {
			$this->item( $i, sprintf( 'Món %03d', $i ), 'NORMAL', null );
			$this->model( $i, 0, 'M' . $i, '', 1000000, 1000000, 1, null );
		}
		$sheets = $this->sheets( ( new PriceList( self::SHOP ) )->build( true, 'OPALINA', '2026-12-01', '2026-12-22' )->build() );
		$rows   = $this->table( $sheets['Sản phẩm'] )[1];
		$this->assertSame( array_map( 'strval', range( 1, PriceList::CHUNK * 2 + 1 ) ), array_column( $rows, 0 ) );
	}

	public function test_empty_shop_says_what_to_do(): void {
		$this->item( 1, 'Đã xóa', 'SELLER_DELETE', null );
		$this->model( 1, 0, 'X', '', 1000000, 1000000, 1, null );
		$this->expectException( SyncException::class );
		$this->expectExceptionMessage( 'Hãy đồng bộ sản phẩm trước' );
		( new PriceList( self::SHOP ) )->build( false, 'OPALINA', '', '' );
	}

	public function test_full_list_refuses_wrong_dates(): void {
		$this->shop();
		$this->expectException( SyncException::class );
		( new PriceList( self::SHOP ) )->build( true, 'OPALINA', 'hôm nay', '2026-12-22' );
	}

	public function test_file_name(): void {
		$at = self::ts( '2026-12-22 00:30' );
		$this->assertSame( 'bang-gia-shopee-2026-12-22.xlsx', PriceList::filename( false, $at ) );
		$this->assertSame( 'bang-gia-shopee-nang-cao-2026-12-22.xlsx', PriceList::filename( true, $at ) );
	}

	private static function ts( string $local ): int {
		return ( new \DateTimeImmutable( $local, wp_timezone() ) )->getTimestamp();
	}

	/** Two products on Shopee, one the shop deleted, one of another shop, and three orders. */
	private function shop(): void {
		$base = [
			'condition'        => 'NEW',
			'gtin_code'        => '00',
			'weight'           => '0.15',
			'dimension'        => [
				'package_length' => 20,
				'package_width'  => 10,
				'package_height' => 5,
			],
			'pre_order'        => [
				'is_pre_order' => false,
				'days_to_ship' => 2,
			],
			'logistic_info'    => [
				[
					'logistic_name' => 'Hỏa Tốc',
					'enabled'       => true,
				],
				[
					'logistic_name' => 'Nhanh',
					'enabled'       => false,
				],
			],
			'attribute_list'   => [
				[
					'original_attribute_name' => 'Chất liệu',
					'attribute_value_list'    => [ [ 'original_value_name' => 'Bạc 925' ] ],
				],
			],
			'description_info' => [
				'extended_description' => [
					'field_list' => [
						[
							'field_type' => 'text',
							'text'       => 'Dòng một',
						],
						[ 'field_type' => 'image' ],
						[
							'field_type' => 'text',
							'text'       => 'Dòng hai',
						],
					],
				],
			],
			'image'            => [ 'image_url_list' => [ 'https://cf.shopee.vn/a', 'https://cf.shopee.vn/b' ] ],
			'video_info'       => [ [ 'video_url' => 'https://cf.shopee.vn/v.mp4' ] ],
			'wholesales'       => [
				[
					'min_count'  => 3,
					'max_count'  => 10,
					'unit_price' => 380000,
				],
			],
		];
		$this->item( 40000000001, 'Dây chuyền <bạc> & đá', 'NORMAL', [ 'base' => $base ] );
		$this->model(
			40000000001,
			90000000001,
			'OPL-N-1',
			'Tím, 45cm',
			50000000,
			40000000,
			7,
			[
				'gtin_code' => '8930000000017',
				'weight'    => 0.2,
			]
		);
		$this->model( 40000000001, 90000000002, 'OPL-N-2', 'Hồng, 45cm', 50000000, 50000000, 0, null );
		$this->item( 40000000002, 'Nhẫn ngọc trai', 'UNLIST', null );
		$this->model( 40000000002, 0, '=1+1', '', 35000000, 35000000, 3, null );
		$this->item( 40000000003, 'Món đã xóa', 'SELLER_DELETE', null );
		$this->model( 40000000003, 0, 'OLD', '', 10000000, 10000000, 1, null );
		$this->item( 40000000004, 'Shop khác', 'NORMAL', null, 88 );
		$this->model( 40000000004, 0, 'OTHER', '', 10000000, 10000000, 1, null, 88 );
		$this->order( 'A', '2026-12-01 00:00', 'COMPLETED', 2 );
		$this->order( 'B', '2026-12-22 23:59', 'READY_TO_SHIP', 1 );
		$this->order( 'C', '2026-12-10 10:00', 'CANCELLED', 5 );
		$this->order( 'D', '2026-11-30 23:59', 'COMPLETED', 9 );
	}

	private function item( int $id, string $name, string $status, ?array $raw, int $shop = self::SHOP ): void {
		$this->db->insert(
			'wp_opl_shopee_items',
			[
				'shop_id'       => $shop,
				'item_id'       => $id,
				'item_name'     => $name,
				'item_sku'      => '',
				'item_status'   => $status,
				'category_id'   => 11,
				'brand_name'    => 'OPALINA',
				'currency'      => 'VND',
				'price_min'     => 40000000,
				'price_max'     => 50000000,
				'stock_total'   => 7,
				'sale'          => 120,
				'views'         => 3000,
				'likes'         => 45,
				'rating_star'   => 4.85,
				'comment_count' => 20,
				'create_time'   => self::ts( '2026-05-01 08:00' ),
				'update_time'   => self::ts( '2026-12-20 08:00' ),
				'raw'           => null === $raw ? null : (string) json_encode( $raw ),
				'synced_at'     => self::ts( '2026-12-22 08:30' ),
			]
		);
	}

	private function model( int $item, int $model, string $sku, string $name, int $original, int $current, int $stock, ?array $raw, int $shop = self::SHOP ): void {
		$this->db->insert(
			'wp_opl_shopee_models',
			[
				'shop_id'         => $shop,
				'item_id'         => $item,
				'model_id'        => $model,
				'model_sku'       => $sku,
				'sku'             => $sku,
				'model_name'      => $name,
				'model_status'    => 'MODEL_NORMAL',
				'currency'        => 'VND',
				'current_price'   => $current,
				'original_price'  => $original,
				'stock_available' => $stock,
				'stock_reserved'  => 1,
				'stock_seller'    => $stock + 1,
				'raw'             => null === $raw ? null : (string) json_encode( $raw ),
				'synced_at'       => self::ts( '2026-12-22 08:30' ),
			]
		);
	}

	private function order( string $sn, string $created, string $status, int $quantity ): void {
		$this->db->insert(
			'wp_opl_shopee_orders',
			[
				'shop_id'      => self::SHOP,
				'order_sn'     => $sn,
				'order_status' => $status,
				'create_time'  => self::ts( $created ),
				'update_time'  => self::ts( $created ),
			]
		);
		$this->db->insert(
			'wp_opl_shopee_order_items',
			[
				'shop_id'          => self::SHOP,
				'order_sn'         => $sn,
				'line_no'          => 1,
				'item_id'          => 40000000001,
				'model_id'         => 90000000001,
				'quantity'         => $quantity,
				'discounted_price' => 40000000,
			]
		);
	}

	/**
	 * @return array<string,array<int,string[]>> Sheet name => rows, every cell as text at its own column.
	 */
	private function sheets( string $bytes ): array {
		$file = (string) tempnam( sys_get_temp_dir(), 'opl' );
		file_put_contents( $file, $bytes );
		$zip = new \ZipArchive();
		$this->assertTrue( $zip->open( $file ) );
		$book = simplexml_load_string( (string) $zip->getFromName( 'xl/workbook.xml' ) );
		$this->assertNotFalse( $book );
		$out = [];
		$i   = 0;
		foreach ( $book->sheets->sheet as $sheet ) {
			$xml = simplexml_load_string( (string) $zip->getFromName( 'xl/worksheets/sheet' . ( ++$i ) . '.xml' ) );
			$this->assertNotFalse( $xml );
			$rows = [];
			foreach ( $xml->sheetData->row as $row ) {
				$cells = [];
				foreach ( $row->c as $cell ) {
					$n = 0;
					foreach ( str_split( (string) preg_replace( '/\d+/', '', (string) $cell['r'] ) ) as $letter ) {
						$n = $n * 26 + ord( $letter ) - 64;
					}
					$this->assertCount( 0, $cell->f ); // Không có công thức nào trong file.
					$cells[ $n - 1 ] = isset( $cell->is ) ? (string) $cell->is->t : (string) $cell->v;
				}
				$rows[] = $cells ? array_replace( array_fill( 0, max( array_keys( $cells ) ) + 1, '' ), $cells ) : [];
			}
			$out[ (string) $sheet['name'] ] = $rows;
		}
		$zip->close();
		unlink( $file );
		return $out;
	}

	/**
	 * @param array<int,string[]> $rows Rows of a sheet.
	 * @return array{0:string[],1:array<int,string[]>} Header and data, every row as wide as the header.
	 */
	private function table( array $rows ): array {
		foreach ( $rows as $i => $row ) {
			if ( in_array( 'SKU', $row, true ) || in_array( 'ID sản phẩm', $row, true ) ) {
				$width = count( $row );
				$data  = array_map(
					static function ( array $cells ) use ( $width ): array {
						return array_pad( $cells, $width, '' );
					},
					array_slice( $rows, $i + 1 )
				);
				return [ $row, $data ];
			}
		}
		$this->fail( 'Không thấy dòng tiêu đề.' );
	}

	/** CI keeps a file of each kind, to open in Excel. */
	private function sample( bool $full ): void {
		$dir = (string) getenv( 'OPL_XLSX_SAMPLES' );
		if ( '' !== $dir && is_dir( $dir ) ) {
			$at = self::ts( '2026-12-22 09:00' );
			file_put_contents( $dir . '/' . PriceList::filename( $full, $at ), ( new PriceList( self::SHOP ) )->build( $full, 'OPALINA (#77)', '2026-12-01', '2026-12-22', self::CATEGORIES, $at )->build() );
		}
	}
}
