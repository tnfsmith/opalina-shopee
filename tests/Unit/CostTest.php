<?php
/**
 * Cost prices per group, break-even ROAS and the verdict about a campaign. The products are those of opalina.vn in
 * December 2026 (tests/fixtures/website-products.json, public data).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Costs\AdsTax;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Costs\CostParts;
use Opalina\ShopeeSync\Costs\ShopEconomics;
use PHPUnit\Framework\TestCase;

final class CostTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	protected function tearDown(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	/**
	 * @return array<int,array<string,mixed>> As CostBook gets them.
	 */
	private static function products(): array {
		$out = [];
		foreach ( (array) json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/website-products.json' ), true ) as $i => $row ) {
			$units = [];
			foreach ( $row['options'] ? $row['options'] : [ '' ] as $n => $option ) {
				$units[] = [ 'id' => 100 * $i + $n, 'sku' => $row['options'] ? '' : $row['sku'], 'name' => $option, 'price' => 100 * self::price( $row, $option ), 'stock' => 1 ];
			}
			$out[ $i + 1 ] = [ 'id' => $i + 1, 'name' => $row['name'], 'sku' => $row['sku'], 'status' => 'publish', 'variable' => (bool) $row['options'], 'stone' => $row['stone'], 'stone_size' => $row['size'], 'units' => $units ];
		}
		return $out;
	}

	/** Website chỉ công khai giá thấp nhất và cao nhất: dây là giá thấp, combo là giá cao, mặt là phần chênh. */
	private static function price( array $row, string $option ): int {
		if ( 0 === strpos( $row['sku'], 'OPL-P' ) ) {
			return 'Dây' === $option ? $row['min'] : ( false !== strpos( $option, 'Combo' ) ? $row['max'] : $row['max'] - $row['min'] );
		}
		return false !== strpos( $option, 'chiếc' ) ? $row['min'] : $row['max'];
	}

	public function test_every_piece_of_the_website_is_recognised(): void {
		$book  = new CostBook( self::products(), [] );
		$units = $book->units();
		$this->assertCount( 33, self::products() );
		$this->assertGreaterThan( 120, count( $units ) );
		foreach ( $units as $unit ) {
			$this->assertNotSame( [], $unit['parts'], $unit['name'] . ' / ' . $unit['option'] );
			foreach ( array_keys( $unit['parts'] ) as $key ) {
				$this->assertNotSame( CostParts::OTHER, CostParts::split( $key )[0], $unit['name'] );
			}
		}
		$frames = $book->frames();
		$this->assertSame( [ 'ring', 'earring', 'pendant', 'necklace', 'chain' ], array_keys( $frames ) );
		$this->assertSame( [ 'Nhẫn 7 li' ], array_values( $frames['ring']['rows'] ) );
		$this->assertSame( [ 'Amethyst', 'Citrine', 'Garnet', 'Moissanite Trắng', 'Moissanite Xanh Lá' ], array_values( $frames['ring']['stones'] ) );
		$this->assertSame( [ 'Nụ trơn 4 li', 'Nụ trơn 5 li', 'Nụ 4 cánh hoa 4 li' ], array_values( $frames['earring']['rows'] ) );
		$this->assertSame( [ 'Một viên đá 4 li', 'Một viên đá 5 li', '3 cánh hoa 4 li', '4 cánh hoa 6 li' ], array_values( $frames['pendant']['rows'] ) );
		$this->assertCount( 3, $frames['necklace']['rows'], 'Mỗi mẫu dây ngọc trai một dòng.' );
		$this->assertSame( [ 'Dây bán kèm mặt, không ghi độ dài', 'Dây bán kèm mặt 42cm', 'Dây bán kèm mặt 45cm', 'Dây mắc xích 42cm' ], array_slice( array_values( $frames['chain']['rows'] ), 0, 4 ) );
		$this->assertContains( 'Dây mắc xích 45cm', $frames['chain']['rows'] );
		$cells = 0;
		foreach ( $frames as $frame ) {
			foreach ( $frame['cells'] as $row ) {
				$cells += count( $row );
			}
		}
		$this->assertLessThan( 45, $cells, 'Khung phải đủ gọn để nhập trong một lần.' );
	}

	public function test_what_a_piece_is_made_of(): void {
		$parts = new CostParts();
		foreach ( [
			[ 'OPL-PC-GAR-6-C42', '', '', [ 'pendant|PC|6|garnet' => 1.0, 'chain|kem|42|' => 1.0 ] ],
			[ 'OPL-PC-GAR-6-C', '', '', [ 'pendant|PC|6|garnet' => 1.0, 'chain|kem|45|' => 1.0 ] ],
			[ 'OPL-PC-GAR-6', 'Mặt Dây Garnet', 'Combo (Mặt + Dây 42cm)', [ 'pendant|PC|6|garnet' => 1.0, 'chain|kem|42|' => 1.0 ] ],
			[ 'OPL-PC-GAR-6-M', '', '', [ 'pendant|PC|6|garnet' => 1.0 ] ],
			[ 'OPL-PC-GAR-6-D', '', '', [ 'chain|kem||' => 1.0 ] ],
			[ 'OPL-PP-MSW-5', '', 'Mặt dây 4 li', [ 'pendant|PP|4|moissanite trang' => 1.0 ] ],
			[ 'OPL-PP-MSW-5', '', 'Combo (Mặt 4 li + Dây)', [ 'pendant|PP|4|moissanite trang' => 1.0, 'chain|kem||' => 1.0 ] ],
			[ 'OPL-E3-MSG-4-CHIEC5', '', '', [ 'earring|E3|5|moissanite xanh la' => 0.5 ] ],
			[ 'OPL-E3-MSG-4', '', '1 đôi 5 li', [ 'earring|E3|5|moissanite xanh la' => 1.0 ] ],
			[ 'OPL-RG-GAR-7-S12', '', 'Size 12', [ 'ring|RG|7|garnet' => 1.0 ] ],
			[ 'OPL-NK-PRL-2', '', '', [ 'necklace|NK-PRL-2||' => 1.0 ] ],
			[ 'OPL-CH-MXCB', '', 'Dây chấm bi 45cm', [ 'chain|cham bi|45|' => 1.0 ] ],
			// Bài Shopee: SKU trống hoặc của sản phẩm khác, phân loại nói rõ loại đá.
			[ '', 'Mặt dây chuyền 4 cánh hoa đá Garnet, Amethyst, Citrine 6 li bạc S925', 'Amethyst,Combo Mặt+Dây 42cm', [ 'pendant|PC|6|amethyst' => 1.0, 'chain|kem|42|' => 1.0 ] ],
			[ '', 'Nhẫn bạc S925 đá Garnet 7 li', 'Size 10', [ 'ring|RG|7|garnet' => 1.0 ] ],
			[ '', 'Mặt dây Garnet, Amethyst 6 li', 'Mặt dây', [] ],
			[ '', 'Nhẫn bạc đính đá', '', [] ],
			[ '', 'Hộp quà', '', [] ],
			[ 'OPL-VT-SAP-5-DO', 'Vòng tay', 'Đỏ', [ 'other|VT-SAP-5||' => 1.0 ] ],
			[ 'SERUM', 'Serum', '', [ 'other|SERUM||' => 1.0 ] ],
		] as [ $sku, $name, $option, $want ] ) {
			$this->assertSame( $want, $parts->read( $sku, $name, $option ), $sku . ' / ' . $name . ' / ' . $option );
		}
		$this->assertSame( [ 'ring|RG|7|sapphire' => 1.0 ], ( new CostParts( [ [ 'sku' => 'OPL-RG-SAP-7', 'stone' => 'Sapphire' ] ] ) )->read( 'OPL-RG-SAP-7-S9', '', '' ), 'Đá mới được học từ website.' );
	}

	public function test_what_may_be_typed(): void {
		foreach ( [ '250.000' => '250000', '250k' => '250000', ' 1.994.000 ₫' => '1994000', '250000' => '250000', '40%' => '40%', '40' => '40%', '37,5 %' => '37.5%', '' => '' ] as $typed => $want ) {
			$this->assertSame( $want, CostBook::clean( (string) $typed ), (string) $typed );
		}
		foreach ( [ '250', '0', 'abc', '120%', '-5000', '25.0000', '<b>' ] as $typed ) {
			$this->assertNull( CostBook::clean( $typed ), $typed );
		}
		$this->assertNull( CostBook::clean( '250000', true ), 'Ô của nhóm chỉ nhận phần trăm.' );
	}

	public function test_saving_keeps_what_was_not_understood(): void {
		CostBook::save( [ 'ring|RG|7|garnet' => '700k', 'pendant|PC|6|garnet' => '500.000', 'lạ|x' => '5' ], [ 'ring' => '40' ], '15.000' );
		$wrong = CostBook::save( [ 'ring|RG|7|garnet' => '700', 'pendant|PC|6|garnet' => '' ], [ 'ring' => 'hai phần' ], '20%' );
		$this->assertSame( [ '700', 'hai phần', '20%' ], $wrong );
		$this->assertSame( [ 'parts' => [ 'ring|RG|7|garnet' => '700000' ], 'groups' => [ 'ring' => '40%' ], 'packing' => 15000 ], get_option( CostBook::OPTION ) );
	}

	private static function book(): CostBook {
		return new CostBook(
			self::products(),
			[
				'parts'   => [ 'ring|RG|7|garnet' => '800000', 'earring|E3|4|moissanite trang' => '150000', 'pendant|PC|6|garnet' => '600000', 'chain|kem|45|' => '90000', 'chain|kem|42|' => '80000', 'ring|RG|7|citrine' => '50%' ],
				'groups'  => [ 'ring' => '40%', 'pendant' => '30%' ],
				'packing' => 15000,
			]
		);
	}

	public function test_costs_add_up(): void {
		$book = self::book();
		$cost = static function ( string $sku, string $option = '' ) use ( $book ): ?array {
			return $book->cost( $book->parts()->read( $sku, '', $option ) );
		};
		$this->assertSame( [ 'cost' => 68000000, 'how' => 'Mặt 4 cánh hoa 6 li Garnet + Dây bán kèm mặt 42cm', 'exact' => true ], $cost( 'OPL-PC-GAR-6-C42' ) );
		$this->assertSame( 9000000, $cost( 'OPL-PC-GAR-6-D' )['cost'], 'Dây không ghi độ dài tính theo loại đắt hơn.' );
		$like = [];
		foreach ( $book->frames()['chain']['cells'] as $row ) {
			$like[ $row['']['key'] ] = $row['']['like'];
		}
		$this->assertSame( [ 'Dây bán kèm mặt 45cm', '' ], [ $like['chain|kem||'], $like['chain|kem|42|'] ], 'Ô trống mà đang mượn giá của dây khác thì nói rõ là dây nào.' );
		$this->assertSame( [ 15000000, 7500000 ], [ $cost( 'OPL-E3-MSW-4-DOI4' )['cost'], $cost( 'OPL-E3-MSW-4-CHIEC4' )['cost'] ], 'Một chiếc bằng nửa đôi.' );
		$this->assertSame( 98100000, $cost( 'OPL-RG-CIT-7-S9' )['cost'], '50% của 1.962.000 ₫.' );
		$amethyst = $cost( 'OPL-RG-AME-7-S9' );
		$this->assertSame( [ 77920000, false ], [ $amethyst['cost'], $amethyst['exact'] ], 'Ô trống lấy 40% của nhóm.' );
		$this->assertStringContainsString( 'theo % của nhóm', $amethyst['how'] );
		$this->assertNull( $cost( 'OPL-E3-GAR-4' ), 'Nhóm không có phần trăm thì nói là chưa biết, không đoán.' );
		$this->assertNull( $cost( '' ) );
		$this->assertSame( 1500000, $book->packing() );
	}

	private static function economics( array $sold, array $orders = [] ): ShopEconomics {
		return new ShopEconomics( self::book(), $orders + [ 'orders' => 100, 'cancelled' => 10, 'revenue' => 90 * 100000000, 'paid_out' => 80 * 100000000, 'settled' => 90, 'settled_revenue' => 100 * 100000000 ], $sold );
	}

	/** Shopee tính doanh số quảng cáo trên cả đơn bị hủy: phần giữ lại phải theo tiền. */
	public function test_cancelled_orders_count_by_money(): void {
		$cheap = new ShopEconomics( self::book(), [ 'orders' => 100, 'cancelled' => 50, 'revenue' => 50 * 100000000, 'placed_revenue' => 250 * 100000000, 'paid_out' => 35 * 100000000, 'settled' => 50, 'settled_revenue' => 50 * 100000000 ], [] );
		$shop  = $cheap->shop();
		$this->assertSame( [ 0.2, 0.5 ], [ round( (float) $shop['kept'], 3 ), round( (float) $shop['kept_orders'], 3 ) ], 'Đơn hủy là đơn to: theo tiền chỉ giữ 20%.' );
		$this->assertSame( 7.3, round( 1 / (float) $cheap->best_margin(), 2 ), 'Giá vốn bằng 0 vẫn phải đạt ROAS 7,30 mới hòa: 0,2 × (0,7 − 1,5% đóng gói).' );
		$this->assertNull( ( new ShopEconomics( self::book(), [ 'orders' => 3, 'cancelled' => 0, 'revenue' => 1, 'paid_out' => 1, 'settled' => 1, 'settled_revenue' => 1 ], [] ) )->best_margin(), 'Ít đơn thì chưa nói.' );
		$this->assertSame( [ 'accounts' => 0, 'orders' => 0, 'revenue' => 0 ], $cheap->skipped() );
		$this->assertSame( [ 'from' => 0, 'to' => 0 ], $cheap->window(), 'Dựng tay thì không biết khoảng ngày, trang tự nói "trong 90 ngày"' );
	}

	/** Tài khoản chỉ đặt rồi hủy được kể riêng; số đơn của chúng đã bị Queries bỏ ra trước. */
	public function test_repeat_cancellers_are_told_apart(): void {
		$skip = [
			777 => [ 'orders' => 4, 'revenue' => 4 * 925000000 ],
			778 => [ 'orders' => 3, 'revenue' => 3 * 925000000 ],
		];
		$shop = new ShopEconomics( self::book(), [ 'orders' => 100, 'cancelled' => 50, 'revenue' => 50 * 100000000, 'placed_revenue' => 250 * 100000000, 'paid_out' => 35 * 100000000, 'settled' => 50, 'settled_revenue' => 50 * 100000000 ], [], $skip );
		$this->assertSame( [ 'accounts' => 2, 'orders' => 7, 'revenue' => 7 * 925000000 ], $shop->skipped() );
		$this->assertSame( 0.2, round( (float) $shop->shop()['kept'], 3 ), 'Tỷ lệ giữ lại chỉ tính từ số đơn đã truyền vào.' );
	}

	public function test_the_break_even_roas(): void {
		$sold      = [
			[ 'item_id' => 1, 'sku' => 'OPL-RG-GAR-7-S9', 'item_name' => 'Nhẫn', 'model_name' => 'Size 9', 'units' => 10, 'revenue' => 10 * 200000000 ],
			[ 'item_id' => 2, 'sku' => 'OPL-PC-GAR-6-M', 'item_name' => 'Mặt dây', 'model_name' => '', 'units' => 5, 'revenue' => 5 * 120000000 ],
			[ 'item_id' => 2, 'sku' => '', 'item_name' => 'Mặt dây', 'model_name' => 'lạ', 'units' => 1, 'revenue' => 120000000 ],
			[ 'item_id' => 3, 'sku' => '', 'item_name' => 'Không rõ', 'model_name' => '', 'units' => 1, 'revenue' => 100000000 ],
		];
		$economics = self::economics( $sold );
		// Nhẫn: bán 2.000.000, thực nhận 80%, vốn 40%, đóng gói 15.000 trên đơn 1.000.000 = 1,5%, giữ được 90% đơn.
		$this->assertEqualsWithDelta( 0.9 * ( 0.8 - 0.4 - 0.015 ), $economics->margin( 1 ), 1e-9 );
		$this->assertEqualsWithDelta( 2.886, ShopEconomics::break_even( $economics->margin( 1 ) ), 0.001 );
		$this->assertEqualsWithDelta( 0.9 * ( 0.8 - 0.5 - 0.015 ), $economics->margin( 2 ), 1e-9, 'Phân loại không rõ giá vốn thì không kéo lệch.' );
		$this->assertNull( $economics->margin( 3 ) );
		$this->assertSame( 'chưa biết giá vốn vì không nhận ra kiểu, loại đá hoặc cỡ từ SKU và tên; cần đặt SKU trên Shopee, không phải điền thêm giá vốn', $economics->missing( 3 ) );
		$this->assertStringContainsString( 'chưa bán được', $economics->missing( 9 ) );
		$this->assertSame( 200000000, $economics->price( 1 ) );

		// Tiêu 1 triệu, ra 4 triệu của chính nhẫn và 1 triệu sản phẩm khác.
		$profit = $economics->profit( [ 'expense' => 100000000, 'gmv' => 500000000, 'direct_gmv' => 400000000 ], 1 );
		$this->assertSame( (int) round( 400000000 * $economics->margin( 1 ) + 100000000 * $economics->margin() - 100000000 ), $profit );
		$this->assertNull( $economics->profit( [ 'expense' => 1 ], 3 ) );

		$few = self::economics( $sold, [ 'orders' => 9 ] );
		$this->assertNull( $few->margin( 1 ) );
		$this->assertStringContainsString( 'chưa đủ 10 đơn', $few->missing( 1 ) );
		$this->assertSame( INF, ShopEconomics::break_even( -0.1 ) );
		$this->assertNull( ShopEconomics::break_even( null ) );
		$this->assertStringContainsString( 'chưa nhập giá vốn', ( new ShopEconomics( new CostBook( [], [] ), [ 'orders' => 0, 'cancelled' => 0, 'revenue' => 0, 'paid_out' => 0, 'settled' => 0, 'settled_revenue' => 0 ], [] ) )->missing() );
	}

	/** Shopee cộng thuế GTGT vào tiền nạp: người bán không được khấu trừ thì đó là tiền mất thật. */
	public function test_the_tax_on_the_ads_money(): void {
		$this->assertSame( [ 8, 8, 10, 10 ], array_map( [ AdsTax::class, 'rate' ], [ '2026-01-01', '2026-12-31', '2027-01-01', '2028-05-01' ] ) );
		$this->assertSame( [ 'auto', 'auto', '8', '10', 'none' ], array_map( [ AdsTax::class, 'mode' ], [ '', 'x', 8, '10', 'none' ] ) );
		$sold = [ [ 'item_id' => 1, 'sku' => 'OPL-RG-GAR-7-S9', 'item_name' => 'Nhẫn', 'model_name' => 'Size 9', 'units' => 10, 'revenue' => 10 * 200000000 ] ];
		$make = static function ( string $mode, string $day, int $withheld ) use ( $sold ): ShopEconomics {
			return self::economics( $sold, [ 'withheld' => $withheld ] )->with_ads_tax( $mode, $day );
		};
		$firm = $make( 'auto', '2026-12-23', 0 );
		$home = $make( 'auto', '2026-12-23', 5000000 );
		$this->assertSame( [ 0, false, 8, true ], [ $firm->ads_tax(), $firm->is_withheld(), $home->ads_tax(), $home->is_withheld() ], 'Tự động: Shopee có khấu trừ thuế trên đơn thì mới tính.' );
		$this->assertSame( [ 10, 10, 0 ], [ $make( '10', '2026-12-23', 0 )->ads_tax(), $make( 'auto', '2027-01-01', 5000000 )->ads_tax(), $make( 'none', '2026-12-23', 5000000 )->ads_tax() ] );
		$this->assertSame( $firm->margin( 1 ), $home->margin( 1 ), 'Thuế quảng cáo không nằm trong lãi của món hàng.' );
		$this->assertEqualsWithDelta( (float) $firm->even( $firm->margin( 1 ) ) * 1.08, $home->even( $home->margin( 1 ) ), 1e-9 );
		$sum = [ 'expense' => 100000000, 'gmv' => 500000000, 'direct_gmv' => 500000000 ];
		$this->assertEqualsWithDelta( 8000000, $firm->profit( $sum, 1 ) - $home->profit( $sum, 1 ), 1, 'Tiêu 1.000.000 ₫ thì lãi bớt 80.000 ₫.' );
		$this->assertNull( $home->even( null ) );
	}

	/** Như Dây Chuyền Bướm: đã có giá vốn nhưng 90 ngày qua chưa bán được món nào. */
	public function test_a_product_nobody_bought_lately_still_has_its_cost(): void {
		$book    = new CostBook( self::products(), [ 'parts' => [ 'pendant|PC|6|garnet' => '600000', 'ring|RG|7|garnet' => '800000' ], 'packing' => '15000' ] );
		$orders  = [ 'orders' => 100, 'cancelled' => 10, 'revenue' => 90 * 100000000, 'paid_out' => 80 * 100000000, 'settled' => 90, 'settled_revenue' => 100 * 100000000 ];
		$sold    = [ [ 'item_id' => 1, 'sku' => 'OPL-RG-GAR-7-S9', 'item_name' => 'Nhẫn', 'model_name' => 'Size 9', 'units' => 10, 'revenue' => 10 * 200000000 ] ];
		$offered = [
			[ 'item_id' => 1, 'sku' => 'OPL-RG-GAR-7-S9', 'item_name' => 'Nhẫn', 'model_name' => 'Size 9', 'price' => 900000000 ],
			[ 'item_id' => 4, 'sku' => 'OPL-PC-GAR-6-M', 'item_name' => 'Mặt dây', 'model_name' => '', 'price' => 150000000 ],
			[ 'item_id' => 5, 'sku' => 'OPL-PC-GAR-6', 'item_name' => 'Mặt dây Garnet', 'model_name' => 'Mặt 6 li + Dây', 'price' => 200000000 ],
			[ 'item_id' => 8, 'sku' => 'OPL-PC-GAR-6-M', 'item_name' => 'Chưa có giá', 'model_name' => '', 'price' => 0 ],
		];
		$shop    = new ShopEconomics( $book, $orders, $sold, [], [], $offered );
		$before  = new ShopEconomics( $book, $orders, $sold );
		$this->assertStringContainsString( 'chưa bán được', $before->missing( 4 ) );
		$this->assertNull( $before->margin( 4 ) );

		$this->assertSame( '', $shop->missing( 4 ) );
		$this->assertEqualsWithDelta( 0.9 * ( 0.8 - 0.4 - 0.015 ), $shop->margin( 4 ), 1e-9, 'Vốn 600.000 trên giá đang bán 1.500.000 là 40%.' );
		$this->assertSame( [ true, false, false ], [ $shop->by_list_price( 4 ), $shop->by_list_price( 1 ), $shop->by_list_price( 5 ) ] );
		$this->assertSame( $before->margin( 1 ), $shop->margin( 1 ), 'Món có bán thì vẫn theo giá bán thực tế.' );
		$this->assertSame( $before->margin(), $shop->margin(), 'Mức trung bình của shop không đổi.' );
		$this->assertSame( 'còn trống ô giá vốn "Dây bán kèm mặt, không ghi độ dài" ở khung Dây chuyền trơn', $shop->missing( 5 ), 'Chưa bán được vẫn gọi tên đúng ô còn trống.' );
		$this->assertSame( [], $shop->empty_cells(), 'Danh sách ô thiếu của cả shop chỉ gồm món đang bán được.' );
		$this->assertStringContainsString( 'chưa bán được', $shop->missing( 8 ) );
	}

	/** Như dây trơn của shop: 90 ngày qua chỉ bán 2 sợi giá 216.000, nay đang bán 399.000. */
	public function test_few_sales_at_another_price_go_by_the_price_of_today(): void {
		$book   = new CostBook( self::products(), [ 'parts' => [ 'pendant|PC|6|garnet' => '600000', 'ring|RG|7|garnet' => '800000' ], 'packing' => '15000' ] );
		$orders = [ 'orders' => 100, 'cancelled' => 10, 'revenue' => 90 * 100000000, 'paid_out' => 80 * 100000000, 'settled' => 90, 'settled_revenue' => 100 * 100000000 ];
		$sale   = static function ( int $units, int $price ): array {
			return [
				[ 'item_id' => 1, 'model_id' => 11, 'sku' => 'OPL-RG-GAR-7-S9', 'item_name' => 'Nhẫn', 'model_name' => 'Size 9', 'units' => 10, 'revenue' => 10 * 200000000 ],
				[ 'item_id' => 2, 'model_id' => 21, 'sku' => 'OPL-PC-GAR-6-M', 'item_name' => 'Mặt dây', 'model_name' => '', 'units' => $units, 'revenue' => $units * $price ],
			];
		};
		$now    = static function ( int $price ): array {
			return [
				[ 'item_id' => 1, 'model_id' => 11, 'sku' => 'OPL-RG-GAR-7-S9', 'item_name' => 'Nhẫn', 'model_name' => 'Size 9', 'price' => 400000000 ],
				[ 'item_id' => 2, 'model_id' => 21, 'sku' => 'OPL-PC-GAR-6-M', 'item_name' => 'Mặt dây', 'model_name' => '', 'price' => $price ],
				[ 'item_id' => 2, 'model_id' => 22, 'sku' => 'OPL-PC-GAR-6-M', 'item_name' => 'Mặt dây', 'model_name' => 'Bản nhỏ', 'price' => 90000000 ],
			];
		};
		$make   = static function ( array $sold, array $offered ) use ( $book, $orders ): ShopEconomics {
			return new ShopEconomics( $book, $orders, $sold, [], [], $offered );
		};
		$old    = $make( $sale( 2, 80000000 ), [] );
		$shop   = $make( $sale( 2, 80000000 ), $now( 150000000 ) );
		$this->assertEqualsWithDelta( 0.9 * ( 0.8 - 0.75 - 0.015 ), $old->margin( 2 ), 1e-9 );
		$this->assertEqualsWithDelta( 0.9 * ( 0.8 - 0.4 - 0.015 ), $shop->margin( 2 ), 1e-9, 'Vốn 600.000 trên giá đang bán 1.500.000; phân loại chưa bán không chen vào.' );
		$this->assertSame( [ true, 150000000, 80000000 ], [ $shop->is_repriced( 2 ), $shop->price( 2 ), $shop->sold_price( 2 ) ] );
		$this->assertFalse( $shop->by_list_price( 2 ), 'Món này có bán, không phải chưa bán được.' );
		$this->assertSame( $old->margin(), $shop->margin(), 'Mức trung bình của shop không đổi.' );
		$this->assertSame( [ false, 200000000 ], [ $shop->is_repriced( 1 ), $shop->price( 1 ) ], 'Đã bán từ 10 món thì giá bán thực tế đáng tin hơn.' );

		$gone = $make( $sale( 2, 80000000 ), array_slice( $now( 150000000 ), 0, 1 ) );
		$this->assertSame( [ false, $old->margin( 2 ) ], [ $gone->is_repriced( 2 ), $gone->margin( 2 ) ], 'Món không còn phân loại nào đang bán thì giữ giá bán thực tế.' );
		$other = $make( $sale( 2, 80000000 ), array_replace( $now( 150000000 ), [ 1 => [ 'model_id' => 23 ] + $now( 150000000 )[1] ] ) );
		$this->assertSame( [ true, 120000000 ], [ $other->is_repriced( 2 ), $other->price( 2 ) ], 'Phân loại đã bán bị xóa trên Shopee thì lấy trung bình các phân loại đang bán (1.500.000 và 900.000).' );
		$this->assertEqualsWithDelta( 0.9 * ( 0.8 - 0.5 - 0.015 ), $other->margin( 2 ), 1e-9 );
		$this->assertFalse( $other->by_list_price( 2 ) );

		$cheaper = $make( $sale( 2, 150000000 ), $now( 90000000 ) );
		$this->assertEqualsWithDelta( 0.9 * ( 0.8 - 600000 / 900000 - 0.015 ), $cheaper->margin( 2 ), 1e-9, 'Giảm giá thì mức hòa vốn cũng phải tăng theo.' );
		foreach ( [ $make( $sale( 2, 140000000 ), $now( 150000000 ) ), $make( $sale( 9, 150000000 ), $now( 170000000 ) ), $make( $sale( 10, 80000000 ), $now( 150000000 ) ) ] as $same ) {
			$this->assertFalse( $same->is_repriced( 2 ), 'Lệch dưới 20% hoặc bán đủ nhiều thì giữ giá bán thực tế.' );
		}
		$ads = [ 'orders' => 20, 'expense' => 0, 'gmv' => 400000000, 'direct_gmv' => 400000000 ];
		$this->assertEqualsWithDelta( 0, $shop->with_ads( [ 2 => $ads ] )->profit( [ 'expense' => (int) round( 400000000 * $shop->margin( 2 ) ) ] + $ads, 2 ), 1, 'Ở đúng mức hòa vốn thì lãi vẫn bằng 0.' );
	}

	/** Như shop thật: cả shop bị hủy 55% tiền, riêng mặt dây chỉ 23%. */
	public function test_each_product_counts_with_its_own_cancelled_orders(): void {
		$sold   = [
			[ 'item_id' => 1, 'sku' => 'OPL-RG-GAR-7-S9', 'item_name' => 'Nhẫn', 'model_name' => 'Size 9', 'units' => 10, 'revenue' => 10 * 200000000 ],
			[ 'item_id' => 2, 'sku' => 'OPL-PC-GAR-6-M', 'item_name' => 'Mặt dây', 'model_name' => '', 'units' => 10, 'revenue' => 10 * 120000000 ],
			[ 'item_id' => 3, 'sku' => '', 'item_name' => 'Không rõ', 'model_name' => '', 'units' => 1, 'revenue' => 100000000 ],
		];
		$orders = [ 'orders' => 100, 'cancelled' => 40, 'revenue' => 45 * 100000000, 'placed_revenue' => 100 * 100000000, 'paid_out' => 80 * 100000000, 'settled' => 90, 'settled_revenue' => 100 * 100000000 ];
		$cancel = [
			1 => [ 'orders' => 5, 'cancelled' => 0, 'revenue' => 1000, 'cancelled_revenue' => 0 ],
			2 => [ 'orders' => 20, 'cancelled' => 4, 'revenue' => 1000, 'cancelled_revenue' => 234 ],
			3 => [ 'orders' => 12, 'cancelled' => 12, 'revenue' => 1000, 'cancelled_revenue' => 1000 ],
		];
		$shop   = new ShopEconomics( self::book(), $orders, $sold, [], $cancel );
		$this->assertEqualsWithDelta( 0.45, $shop->kept(), 1e-9 );
		$this->assertEqualsWithDelta( 0.766, $shop->kept( 2 ), 1e-9, 'Đủ 10 đơn: chỉ tính đơn hủy của chính món đó.' );
		$this->assertEqualsWithDelta( 0.725, $shop->kept( 1 ), 1e-9, 'Mới 5 đơn: nửa của món, nửa của shop.' );
		$this->assertEqualsWithDelta( 0.45, $shop->kept( 9 ), 1e-9, 'Chưa có đơn nào: lấy của shop.' );
		$this->assertSame( ShopEconomics::MIN_KEPT, $shop->kept( 3 ), 'Bị hủy hết vẫn chia được.' );

		$packing = (float) $shop->shop()['packing'];
		$this->assertEqualsWithDelta( 0.766 * ( 0.8 - 0.5 - $packing ), $shop->margin( 2 ), 1e-9 );
		$this->assertEqualsWithDelta( 0.766 * ( 0.8 - $packing ), $shop->best_margin( 2 ), 1e-9 );
		$this->assertEqualsWithDelta( 0.45 * ( 0.8 - $packing ), $shop->best_margin(), 1e-9, 'Mức của cả shop không đổi.' );

		// Một phần tư doanh số quảng cáo là món khác: phần đó theo mức trung bình của shop, đúng như cách tính lãi.
		$ads   = [ 'orders' => 20, 'expense' => 100000000, 'gmv' => 400000000, 'direct_gmv' => 300000000 ];
		$own   = $shop->margin( 2 );
		$mixed = $shop->with_ads( [ 2 => $ads ] )->margin( 2 );
		$this->assertEqualsWithDelta( 0.75 * $own + 0.25 * $shop->margin(), $mixed, 1e-9 );
		$this->assertEqualsWithDelta( 0, $shop->profit( [ 'expense' => (int) round( 400000000 * $mixed ) ] + $ads, 2 ), 1, 'Ở đúng mức hòa vốn thì lãi bằng 0.' );
		$few = $shop->with_ads( [ 2 => [ 'orders' => 1, 'gmv' => 100, 'direct_gmv' => 0 ] ] )->margin( 2 );
		$this->assertEqualsWithDelta( 0.9 * $own + 0.1 * $shop->margin(), $few, 1e-9, 'Một đơn quảng cáo chưa nói lên gì nhiều.' );
	}

	/** Như shop thật: combo chưa có giá vốn chỉ vì một ô trống ở khung Dây chuyền trơn. */
	public function test_the_empty_cell_is_named(): void {
		$book = new CostBook( self::products(), [ 'parts' => [ 'pendant|PC|6|garnet' => '600000', 'ring|RG|7|garnet' => '800000' ] ] );
		$sold = [
			[ 'item_id' => 5, 'sku' => 'OPL-PC-GAR-6', 'item_name' => 'Mặt dây Garnet', 'model_name' => 'Mặt 6 li + Dây', 'units' => 4, 'revenue' => 4 * 200000000 ],
			[ 'item_id' => 6, 'sku' => 'OPL-VT-SAP-5-DO', 'item_name' => 'Vòng tay Sapphire', 'model_name' => 'Đỏ', 'units' => 1, 'revenue' => 90000000 ],
			[ 'item_id' => 7, 'sku' => '', 'item_name' => 'Mặt dây Garnet, Amethyst 6 li', 'model_name' => 'Mặt dây', 'units' => 1, 'revenue' => 90000000 ],
		];
		$shop = new ShopEconomics( $book, [ 'orders' => 100, 'cancelled' => 10, 'revenue' => 90 * 100000000, 'paid_out' => 80 * 100000000, 'settled' => 90, 'settled_revenue' => 100 * 100000000 ], $sold );
		$this->assertSame( 'còn trống ô giá vốn "Dây bán kèm mặt, không ghi độ dài" ở khung Dây chuyền trơn', $shop->missing( 5 ) );
		$this->assertSame( 'còn trống ô giá vốn "Vòng tay Sapphire" ở khung Sản phẩm khác', $shop->missing( 6 ) );
		$this->assertSame( 'chưa biết giá vốn vì không nhận ra kiểu, loại đá hoặc cỡ từ SKU và tên của phân loại "Mặt dây"; cần đặt SKU trên Shopee, không phải điền thêm giá vốn', $shop->missing( 7 ) );
		$cells = $shop->empty_cells();
		$this->assertSame( [ 'chain|kem||', 'other|VT-SAP-5||' ], array_keys( $cells ), 'Ô chặn nhiều doanh số nhất đứng đầu.' );
		$this->assertSame( [ 'name' => 'Mặt dây Garnet', 'revenue' => 800000000, 'items' => 1 ], $cells['chain|kem||'] );

		$this->assertArrayNotHasKey( 'other', $book->frames(), 'Website không bán vòng tay.' );
		$this->assertSame( [ 'Vòng tay Sapphire' ], array_values( $book->frames( $cells )['other']['rows'] ), 'Món chỉ bán trên Shopee vẫn có ô để điền.' );
	}

	public function test_why_orders_were_cancelled_in_vietnamese(): void {
		foreach ( [
			'Need to Modify Order' => 'cần sửa đơn',
			'Modify existing order (colour, size, address, voucher, etc.)' => 'cần sửa đơn (màu, cỡ, địa chỉ, mã giảm giá…)',
			'OUT_OF_STOCK'         => 'hết hàng',
			'Others / change of mind' => 'đổi ý hoặc lý do khác',
			'Khách đổi ý'          => 'Khách đổi ý',
			''                     => 'không ghi',
		] as $reason => $want ) {
			$this->assertSame( $want, \Opalina\ShopeeSync\Reports\Queries::cancel_reason_label( $reason ) );
		}
	}

	/** Trên Shopee, bốn phân loại dây trơn của shop đều chưa có SKU. */
	public function test_a_plain_chain_without_a_sku_is_told_by_its_name(): void {
		$parts = new CostParts();
		$name  = 'Dây Chuyền Mắc Xích & Dây Chuyền Chấm Bi Nữ Thời Trang – Thiết Kế Thanh Lịch, Dễ Phối Đồ, Tôn Vẻ Đẹp Cá Tính';
		$this->assertSame( [ 'chain|mac xich|42|' => 1.0 ], $parts->read( '', $name, 'Dây mắc xích,42cm' ) );
		$this->assertSame( [ 'chain|cham bi|45|' => 1.0 ], $parts->read( '', $name, 'Dây chấm bi,45cm' ) );
		$this->assertSame( [ 'chain|mac xich|45|' => 1.0 ], $parts->read( '', 'Dây chuyền mắc xích bạc S925', '45cm' ) );
		$this->assertSame( [], $parts->read( '', $name, '42cm' ), 'Tên có hai kiểu mà phân loại không nói kiểu nào.' );
		$this->assertSame( [], $parts->read( '', 'Dây chuyền đính ngọc trai, dây mắc xích', '42cm' ), 'Dây gắn ngọc không phải dây trơn.' );
		$this->assertSame( [], $parts->read( '', 'Không rõ', '' ) );
		$this->assertSame( [ 'other|VT-SAP-5||' => 1.0 ], $parts->read( 'OPL-VT-SAP-5', 'Vòng mắc xích', '' ), 'Có SKU riêng thì vẫn có ô riêng.' );
	}
}
