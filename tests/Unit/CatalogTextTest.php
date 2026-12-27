<?php
/**
 * Text helpers of the catalogue and the matching of both platforms (pure functions).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Admin\Pages\CatalogPage;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Health;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Catalog\Text;
use PHPUnit\Framework\TestCase;

final class CatalogTextTest extends TestCase {

	public function test_fold_removes_vietnamese_accents(): void {
		$this->assertSame( 'mat day co bon la amethyst 6 li bac s925', Text::fold( 'Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925' ) );
		$this->assertSame( 'duong', Text::fold( 'Đường' ) );
		// Chữ gõ kiểu dấu rời (tổ hợp) cũng phải ra như nhau.
		$this->assertSame( 'mat', Text::fold( "Ma\u{0323}\u{0306}t" ) );
	}

	/** Mã sản phẩm gõ đúng như trang đang ghi thì phải tìm ra. */
	public function test_finds_an_id_the_way_the_pages_write_it(): void {
		$text = ' 55263313534 Bông Tai Nụ 4 Cánh Hoa Garnet OPL-E3-GAR-4 1542 Bông Tai Nụ Garnet Thiên Nhiên';
		foreach ( [ '', '1542', '#1542', 'Website #1542', 'website 1542', 'Shopee 55263313534', 'ID 55263313534', 'opl-e3-gar', 'bong tai', 'Bông Tai Nụ Garnet' ] as $search ) {
			$this->assertTrue( Text::finds( $search, $text ), $search );
		}
		foreach ( [ '#1545', 'Shopee 1545', 'nhẫn', 'website' ] as $search ) {
			$this->assertFalse( Text::finds( $search, $text ), $search );
		}
	}

	public function test_sizes_know_vietnamese_units(): void {
		$this->assertSame( [ '6mm' ], Text::sizes( 'Mặt dây 6 Li' ) );
		$this->assertSame( [ '6mm' ], Text::sizes( 'Mặt dây 6mm' ) );
		$this->assertSame( [ '6.5mm', '42cm' ], Text::sizes( 'Đá 6,5 ly, dây 42cm' ) );
		$this->assertSame( [ '5mm', '7mm' ], Text::sizes( 'Đá 5x7mm' ) );
		$this->assertSame( [], Text::sizes( 'Size 8, bạc S925, 3 limit' ) );
		$this->assertTrue( Text::sizes_differ( 'Garnet 6 Li', 'Garnet 8mm' ) );
		$this->assertFalse( Text::sizes_differ( 'Garnet 6 Li', 'Garnet 6mm, dây 42cm' ) );
		$this->assertFalse( Text::sizes_differ( 'Garnet 6 Li', 'Garnet' ) );
	}

	public function test_score_tells_products_apart(): void {
		$name = 'Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925 Xi Bạch Kim';
		$this->assertGreaterThan( 0.7, Text::score( $name, 'Mặt dây chuyền cỏ bốn lá đá Amethyst 6mm bạc S925 Opalina' ) );
		$this->assertLessThan( Matcher::ALIKE, Text::score( $name, 'Mặt Dây Cỏ Bốn Lá Amethyst 8 Li – Bạc S925' ) );
		$this->assertLessThan( Matcher::ALIKE, Text::score( $name, 'Nhẫn Ngọc Trai 7 Li – Bạc S925 Xi Bạch Kim' ) );
		$this->assertSame( 0.0, Text::score( $name, '' ) );
	}

	public function test_html_to_plain_and_back(): void {
		$html = '<p>Mở đầu &amp; <strong>đậm</strong>.</p><h3>Thông số</h3><ul><li>Bạc</li><li>Đá</li></ul><script>alert(1)</script><p>Cuối<br>dòng</p>';
		$this->assertSame( "Mở đầu & đậm.\n\nThông số\n- Bạc\n- Đá\nCuối\ndòng", Text::to_plain( $html ) );
		$back = Text::to_html( "THÔNG TIN SẢN PHẨM\n- Bạc <S925>\n• Đá 6 li\n\nMô tả dài.\nDòng hai" );
		$this->assertSame( "<h3>THÔNG TIN SẢN PHẨM</h3>\n<ul>\n<li>Bạc &lt;S925&gt;</li>\n<li>Đá 6 li</li>\n</ul>\n<p>Mô tả dài.<br>Dòng hai</p>", $back );
	}

	public function test_clean_for_shopee(): void {
		$text = "Xem thêm tại https://opalina.vn/a?b=1 hoặc opalina.vn.\nGọi 0901 234 567, +84 901234567, mail shop@opalina.vn\nĐá 6 li, dây 42cm, giá 1250000\n" . implode( ' ', array_map( static function ( $i ) { return '#the' . $i; }, range( 1, 25 ) ) );
		$out  = Text::clean_for_shopee( $text );
		$this->assertStringNotContainsString( 'opalina.vn', $out );
		$this->assertStringNotContainsString( '234', $out );
		$this->assertStringNotContainsString( '@', $out );
		$this->assertStringContainsString( 'Đá 6 li, dây 42cm, giá 1250000', $out );
		$this->assertSame( Text::MAX_HASHTAGS, substr_count( $out, '#' ) );
		$this->assertSame( $out, Text::clean_for_shopee( $out ) );
	}

	public function test_names_follow_the_rules_of_shopee(): void {
		$this->assertSame( 'Mặt Dây Garnet 6 Li', Text::clean_name( '[HOT] ✨ Mặt Dây  Garnet ★ 6 Li' ) );
		$this->assertSame( [], Text::name_problems( 'Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925', 10, 120 ) );
		$this->assertStringContainsString( 'giảm giá', implode( ' ', Text::name_problems( 'Mặt dây garnet giảm giá lớn', 10, 120 ) ) );
		$this->assertStringContainsString( 'viết hoa', implode( ' ', Text::name_problems( 'MẶT DÂY GARNET BẠC', 10, 120 ) ) );
		$this->assertStringContainsString( 'lặp 4 lần', implode( ' ', Text::name_problems( 'Bạc nhẫn bạc vòng bạc dây bạc', 10, 120 ) ) );
		$this->assertStringContainsString( 'dài 3 ký tự', implode( ' ', Text::name_problems( 'Đá ', 10, 120 ) ) );
	}

	public function test_clip_keeps_whole_words(): void {
		$this->assertSame( 'Mặt dây', Text::clip( 'Mặt dây chuyền', 10 ) );
		$this->assertSame( 'Mặt dây', Text::clip( 'Mặt dây', 7 ) );
	}

	public function test_sections(): void {
		$out = Text::sections( '<p>a</p><h3 class="x">Cam kết từ Opalina</h3><p>b</p><h3>Hỏi đáp</h3><h4>c?</h4>' );
		$this->assertSame( [ '', 'Cam kết từ Opalina', 'Hỏi đáp' ], array_column( $out, 'title' ) );
		$this->assertSame( '<h3 class="x">Cam kết từ Opalina</h3><p>b</p>', $out[1]['html'] );
	}

	/* ---------- So khớp ---------- */

	private static function unit( int $id, string $sku, string $name = '', ?int $stock = 1, ?int $price = 10000000 ): array {
		return [
			'id'      => $id,
			'sku'     => $sku,
			'own_sku' => $sku,
			'name'    => $name,
			'price'   => $price,
			'stock'   => $stock,
		];
	}

	private static function item( int $id, string $name, array $units, string $status = 'NORMAL' ): array {
		return [
			'id'     => $id,
			'name'   => $name,
			'status' => $status,
			'image'  => '',
			'sku'    => '',
			'units'  => $units,
		];
	}

	private static function product( int $id, string $name, array $units, string $sku = '' ): array {
		return [
			'id'       => $id,
			'name'     => $name,
			'status'   => 'publish',
			'sku'      => $sku,
			'variable' => count( $units ) > 1,
			'units'    => $units,
		];
	}

	public function test_an_unpublished_product_is_named_in_vietnamese(): void {
		foreach ( [ 'draft' => 'bản nháp', 'pending' => 'chờ duyệt', 'private' => 'riêng tư' ] as $status => $words ) {
			$rows = Matcher::rows( [], [ 1 => [ 'status' => $status ] + self::product( 1, 'Bông tai', [ self::unit( 1, 'A' ) ] ) ] );
			$this->assertContains( 'Chưa đăng trên website (' . $words . ').', array_column( $rows[0]['issues'], 'text' ) );
		}
	}

	public function test_rows_of_both_platforms(): void {
		$items    = [
			1 => self::item( 1, 'Bông tai Garnet 5 li', [ self::unit( 0, 'opl-e3' ) ] ),
			2 => self::item( 2, 'Mặt dây Citrine 6 li', [ self::unit( 11, 'PC-1', 'Mặt', 4 ), self::unit( 12, 'PC-2', 'Combo' ) ] ),
			3 => self::item( 3, 'Mặt dây cỏ bốn lá Amethyst 6mm', [ self::unit( 0, '' ) ], 'UNLIST' ),
		];
		$products = [
			101 => self::product( 101, 'Bông Tai Garnet 5 Li', [ self::unit( 101, 'OPL-E3' ) ] ),
			102 => self::product( 102, 'Mặt Dây Citrine 8 Li', [ self::unit( 201, 'PC-1', 'Mặt', 9 ), self::unit( 202, 'PC-3', 'Dây', null ) ] ),
			103 => self::product( 103, 'Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925', [ self::unit( 103, 'PC-AME' ) ] ),
		];
		$rows     = Matcher::rows( $items, $products );
		$this->assertSame( [ Matcher::LINKED, Matcher::PARTIAL, Matcher::SHOPEE, Matcher::WOO ], array_column( $rows, 'group' ) );
		$this->assertSame(
			[
				Matcher::SHOPEE  => 1,
				Matcher::WOO     => 1,
				Matcher::PARTIAL => 1,
				Matcher::LINKED  => 1,
			],
			Matcher::counts( $rows )
		);
		$this->assertSame( [], $rows[0]['issues'] );
		$this->assertSame( [ 12 ], array_column( $rows[1]['missing_woo'], 'id' ) );
		$this->assertSame( [ 202 ], array_column( $rows[1]['missing_shopee'], 'id' ) );
		$texts = implode( ' | ', array_column( $rows[1]['issues'], 'text' ) );
		$this->assertStringContainsString( 'Kích thước trong tên khác nhau', $texts );
		$this->assertStringContainsString( 'tồn Shopee 4, Woo 9', $texts );
		// Chưa có SKU chung thì chỉ gợi ý, không tự ghép.
		$this->assertNull( $rows[2]['product'] );
		$this->assertSame( 103, $rows[2]['guess']['id'] );
		$this->assertSame( 3, $rows[3]['guess']['id'] );
	}

	public function test_duplicates_and_parent_skus_are_reported(): void {
		$items    = [
			1 => self::item( 1, 'A', [ self::unit( 11, 'X' ), self::unit( 12, 'X' ) ] ),
			2 => self::item( 2, 'B', [ self::unit( 21, 'CHA' ), self::unit( 22, 'CHA' ) ] ),
		];
		$products = [
			101 => self::product( 101, 'A', [ self::unit( 101, 'X' ) ] ),
			102 => self::product( 102, 'A bản sao', [ self::unit( 102, 'x' ) ] ),
			103 => self::product( 103, 'B', [ self::unit( 301, 'CHA-1' ), self::unit( 302, 'CHA-2' ) ], 'CHA' ),
		];
		$rows     = Matcher::rows( $items, $products );
		$this->assertContains( Matcher::DUPLICATE, array_column( $rows[0]['issues'], 'code' ) );
		// Mọi phân loại Shopee dùng SKU của sản phẩm cha: cùng một sản phẩm, cần sửa SKU chứ không tạo mới.
		$this->assertSame( Matcher::PARTIAL, $rows[1]['group'] );
		$this->assertSame( 103, $rows[1]['product']['id'] );
		$this->assertStringContainsString( 'SKU chung của sản phẩm Woo', implode( ' ', array_column( $rows[1]['issues'], 'text' ) ) );
	}

	/** Bài bán nhiều sản phẩm: thiếu phân loại của món phụ cũng phải báo; món cố ý không bán trên Shopee thì thôi. */
	public function test_missing_units_of_every_product_of_a_listing(): void {
		$kept     = self::unit( 302, 'OPL-PF-GAR-4-D', 'Dây' ) + [ 'skip' => true ];
		$items    = [ 1 => self::item( 1, 'Mặt dây nhiều đá', [ self::unit( 11, 'OPL-PF-CIT-4-M', 'Citrine' ), self::unit( 12, 'OPL-PF-GAR-4-M', 'Garnet' ) ] ) ];
		$products = [
			5 => self::product( 5, 'Mặt Dây Citrine', [ self::unit( 201, 'OPL-PF-CIT-4-M' ), self::unit( 202, 'OPL-PF-CIT-4-C' ) ] ),
			6 => [ 'status' => 'draft' ] + self::product( 6, 'Mặt Dây Garnet', [ self::unit( 301, 'OPL-PF-GAR-4-M' ), $kept, self::unit( 303, 'OPL-PF-GAR-4-C' ) ] ),
		];
		$row      = Matcher::rows( $items, $products )[0];
		$this->assertSame( [ 202 => 5, 303 => 6 ], array_column( $row['missing_shopee'], 'owner', 'id' ) );
		$this->assertSame( Matcher::PARTIAL, $row['group'] );
		$this->assertContains( 'Sản phẩm website #6 chưa đăng (bản nháp).', array_column( $row['issues'], 'text' ) );
		$products[5]['units'] = [ self::unit( 201, 'OPL-PF-CIT-4-M' ) ];
		$products[6]['units'] = [ self::unit( 301, 'OPL-PF-GAR-4-M' ), $kept ];
		$this->assertSame( Matcher::LINKED, Matcher::rows( $items, $products )[0]['group'], 'Đánh dấu không bán trên Shopee thì coi là khớp.' );
	}

	public function test_only_prices_off_the_rule_are_named(): void {
		$unit              = self::unit( 11, 'A' );
		$unit['price']     = 186300000;
		$unit['now']       = 105000000;
		$ours              = self::unit( 5, 'A' );
		$ours['price']     = 105000000;
		$ours['regular']   = 186300000;
		$product           = [ 'categories' => [ 7 ] ] + self::product( 5, 'A', [ $ours ] );
		$row               = static function ( ?PriceRule $rule ) use ( $unit, $product ): array {
			return Matcher::rows( [ 1 => self::item( 1, 'A', [ $unit ] ) ], [ 5 => $product ], $rule )[0];
		};
		$this->assertSame( [], $row( null )['issues'], 'Giá gốc và giá giảm đều đúng như website thì không nhắc.' );
		$found = $row( new PriceRule( 0.0, [ 7 => 25.0 ] ) );
		$this->assertSame( [ 'A: Shopee đang bán 1.050.000 ₫, theo tiêu chuẩn là 1.313.000 ₫ (website 1.050.000 ₫, cộng 25 %).' ], array_map( static function ( string $text ): string { return str_replace( "\u{a0}", ' ', $text ); }, array_column( $found['issues'], 'text' ) ) );
		$this->assertSame( [ Matcher::INFO ], array_column( $found['issues'], 'level' ) );
		$this->assertCount( 1, $found['prices'] );
		$this->assertSame( [], $row( new PriceRule( 0.0, [], [], PriceRule::REGULAR ) )['issues'], 'Tính từ giá gốc: giá gốc hai bên bằng nhau, phần giảm của chương trình không phải lỗi.' );
		$found = $row( new PriceRule( 0.0, [ 7 => 25.0 ], [], PriceRule::REGULAR ) );
		$this->assertSame( [ 'A: giá gốc trên Shopee là 1.863.000 ₫, theo tiêu chuẩn là 2.329.000 ₫ (giá gốc website 1.863.000 ₫, cộng 25 %).' ], array_map( static function ( string $text ): string { return str_replace( "\u{a0}", ' ', $text ); }, array_column( $found['issues'], 'text' ) ) );
	}

	/** Như gian hàng thật: một bài Shopee 12 phân loại đều mang SKU của sản phẩm Woo cha. Báo một dòng, không phải 24 dòng. */
	public function test_many_models_with_one_sku_are_one_issue(): void {
		$units = [];
		for ( $i = 1; $i <= 12; $i++ ) {
			$units[] = self::unit( $i, 'OPL-PC-MSW-6', 'Mặt trắng,' . $i );
		}
		$units[]  = self::unit( 13, 'OPL-PC-MSW-6-MOI', 'Loại mới' );
		$products = [ 1536 => self::product( 1536, 'Mặt Dây Moissanite', [ self::unit( 201, 'OPL-PC-MSW-6-M', 'Mặt dây' ), self::unit( 202, 'OPL-PC-MSW-6-D', 'Dây' ) ], 'OPL-PC-MSW-6' ) ];
		$row      = Matcher::rows( [ 1 => self::item( 1, 'Dây chuyền Moissanite', $units ) ], $products )[0];
		$this->assertSame(
			[
				'12 phân loại Shopee dùng chung SKU OPL-PC-MSW-6.',
				'SKU OPL-PC-MSW-6 là SKU chung của sản phẩm Woo, chưa chỉ rõ phân loại nào (12 phân loại Shopee).',
			],
			array_column( $row['issues'], 'text' )
		);
		$this->assertSame( Matcher::PARTIAL, $row['group'] );
		$this->assertCount( 13, $row['missing_woo'] );
		$this->assertSame( [ 13 ], array_column( $row['addable'], 'id' ), 'Phân loại trùng SKU không được đem tạo thành biến thể Woo.' );
	}

	/** Mặt dây bán kèm dây 42/45/50cm vẫn là một mặt dây trên Woo: dùng chung SKU là đúng, chỉ nhắc. */
	public function test_models_may_share_the_sku_of_one_woo_unit(): void {
		$row = Matcher::rows(
			[ 1 => self::item( 1, 'A', [ self::unit( 11, 'M', '42cm' ), self::unit( 12, 'M', '45cm' ) ] ) ],
			[ 5 => self::product( 5, 'A', [ self::unit( 5, 'M' ) ] ) ]
		)[0];
		$this->assertSame( [ Matcher::LINKED, [ Matcher::INFO ] ], [ $row['group'], array_column( $row['issues'], 'level' ) ] );
		$this->assertStringContainsString( 'mỗi phân loại đều hiện đủ tồn Woo', $row['issues'][0]['text'] );
	}

	/** Một món bán ở hai bài Shopee là chủ ý của shop: một dòng ghi chú, không phải mỗi SKU một dòng "Kiểm tra". */
	public function test_goods_in_several_listings_are_one_note(): void {
		$units = [];
		$woo   = [];
		foreach ( range( 1, 8 ) as $i ) {
			$units[] = self::unit( $i, 'S' . $i );
			$woo[]   = self::unit( 100 + $i, 'S' . $i );
		}
		$rows = Matcher::rows( [ 1 => self::item( 1, 'A', $units ), 2 => self::item( 2, 'B', [ self::unit( 21, 'S1' ) ] + $units ) ], [ 5 => self::product( 5, 'A', $woo ) ] );
		$this->assertSame( [ [ 'level' => Matcher::INFO, 'text' => 'Cũng bán ở bài Shopee khác, nên bài nào cũng hiện đủ tồn Woo: S1, S2, S3, S4, S5, S6 và 2 SKU khác.' ] ], $rows[0]['issues'] );
		$rows = Matcher::rows( [ 1 => self::item( 1, 'A', $units ), 2 => self::item( 2, 'B', [ self::unit( 21, 'S3' ) ] ) ], [ 5 => self::product( 5, 'A', $woo ) ] );
		$this->assertStringEndsWith( ': S3.', $rows[0]['issues'][0]['text'] );
	}

	public function test_a_draft_for_goods_both_sides_have_is_no_longer_needed(): void {
		$draft = static function ( array $change ): array {
			return $change + [
				'direction' => DraftRepository::TO_WOO,
				'source_id' => '9',
				'target_id' => '0',
				'state'     => DraftRepository::DRAFT,
			];
		};
		$index = [
			'sold'   => [
				9 => [ 1525, 1526 ],
				8 => [ 1530 ],
			],
			'lacks'  => [
				9 => false,
				8 => true,
			],
			'listed' => [ 1525 => 9 ],
		];
		$this->assertStringContainsString( '#1525, #1526', CatalogPage::spare( $draft( [] ), $index ) );
		$this->assertSame( '', CatalogPage::spare( $draft( [ 'source_id' => '8' ] ), $index ), 'Website còn thiếu phân loại.' );
		$this->assertSame( '', CatalogPage::spare( $draft( [ 'source_id' => '7' ] ), $index ) );
		$this->assertSame( '', CatalogPage::spare( $draft( [ 'target_id' => '1525' ] ), $index ), 'Đang tạo dở hoặc thêm phân loại.' );
		$this->assertSame( '', CatalogPage::spare( $draft( [ 'state' => DraftRepository::DONE ] ), $index ) );
		$this->assertSame( '', CatalogPage::spare( $draft( [ 'direction' => DraftRepository::SYNC ] ), $index ) );
		$up = [
			'direction' => DraftRepository::TO_SHOPEE,
			'source_id' => '1525',
		];
		$this->assertStringContainsString( 'bài Shopee 9', CatalogPage::spare( $draft( $up ), $index ) );
		$this->assertSame( '', CatalogPage::spare( $draft( [ 'source_id' => '1599' ] + $up ), $index ) );
	}

	public function test_the_only_model_may_use_the_sku_of_the_item(): void {
		$unit            = self::unit( 11, 'OPL-E4-AME-4', 'Amethyst 4 li' );
		$unit['own_sku'] = '';
		$item            = self::item( 1, 'A', [ $unit ] );
		$item['sku']     = 'OPL-E4-AME-4';
		$row             = Matcher::rows( [ 1 => $item ], [ 5 => self::product( 5, 'A', [ self::unit( 5, 'OPL-E4-AME-4' ) ] ) ] )[0];
		$this->assertSame( [ Matcher::LINKED, [ Matcher::INFO ] ], [ $row['group'], array_column( $row['issues'], 'level' ) ] );
		$this->assertSame( 0, Matcher::without_sku( $item ) );
		$item['units'][] = $unit;
		$this->assertSame( 2, Matcher::without_sku( $item ) );
	}

	public function test_pair_units(): void {
		$shopee = [ self::unit( 1, '', 'Mặt dây' ), self::unit( 2, 'K2', 'gì đó' ), self::unit( 3, '', 'Size 9' ), self::unit( 4, '', 'Combo Mặt+Dây 42cm' ), self::unit( 5, '', 'Lạ' ) ];
		$woo    = [ self::unit( 101, 'A', 'Size 8' ), self::unit( 102, 'B', 'mặt dây' ), self::unit( 103, 'k2', 'Khác' ), self::unit( 104, 'C', 'Combo (Mặt + Dây 42cm)' ) ];
		$this->assertSame(
			[
				1 => 102,
				2 => 103,
				3 => 0,
				4 => 104,
				5 => 0,
			],
			Matcher::pair_units( $shopee, $woo )
		);
		$this->assertSame( [ 0 => 7 ], Matcher::pair_units( [ self::unit( 0, '' ) ], [ self::unit( 7, 'Z' ) ] ) );
	}

	/** Phân loại trống SKU thì đơn hàng mang SKU của sản phẩm: khớp nhầm cả sản phẩm, phải báo. */
	public function test_models_without_their_own_sku_are_reported(): void {
		$unit            = self::unit( 11, 'CHUNG', 'Mặt' );
		$unit['own_sku'] = '';
		$item            = self::item( 1, 'A', [ $unit, self::unit( 12, 'RIENG', 'Dây' ) ] );
		$item['sku']     = 'CHUNG';
		$rows            = Matcher::rows( [ 1 => $item ], [] );
		$this->assertSame( [ '1 phân loại chưa có SKU riêng, đang dùng SKU chung của sản phẩm (CHUNG).' ], array_column( $rows[0]['issues'], 'text' ) );
	}

	public function test_health(): void {
		$rows  = Matcher::rows(
			[ 1 => self::item( 1, 'A', [ self::unit( 0, 'A' ) ] ), 2 => self::item( 2, 'B', [ self::unit( 0, '' ) ] ) ],
			[ 101 => self::product( 101, 'A', [ self::unit( 101, 'A', '', null ) ] ) ]
		);
		$state = [
			'blocker'      => '',
			'manage_stock' => true,
			'currency'     => 'VND',
			'synced_at'    => 1000000,
			'stock_sync'   => true,
			'chosen'       => 0,
			'ruled'        => 1,
			'template'     => 5,
			'ai_ready'     => false,
		];
		$by    = array_column( Health::check( $rows, $state, 1000100 ), null, 'label' );
		$this->assertSame( Health::BAD, $by['SKU trên Shopee']['level'] );
		$this->assertSame( Health::OK, $by['SKU trên Woo']['level'] );
		$this->assertSame( Health::WARN, $by['Tồn kho Woo']['level'] );
		$this->assertStringContainsString( '0 trên 1 SKU', $by['Đồng bộ tồn kho']['text'] );
		$this->assertSame( Matcher::SHOPEE, $by['Chỉ có trên Shopee']['fix'] );
		$this->assertSame( 'ai', $by['AI']['fix'] );
		$this->assertArrayNotHasKey( 'Tiền tệ', $by );
		$state['manage_stock'] = false;
		$state['currency']     = 'USD';
		$by                    = array_column( Health::check( [], $state, 1000100 ), null, 'label' );
		$this->assertSame( [ Health::BAD, Health::BAD ], [ $by['Woo quản lý kho']['level'], $by['Tiền tệ']['level'] ] );
		$this->assertArrayNotHasKey( $by['Tiền tệ']['fix'], Matcher::GROUPS, 'Phải mở cài đặt WooCommerce, không phải nhóm "Chỉ có trên Woo".' );
	}
}
