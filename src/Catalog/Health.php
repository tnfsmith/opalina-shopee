<?php
/**
 * Is everything set up so that products, SKUs and stock stay the same on both platforms? (pure function)
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class Health {

	const OK   = 'ok';
	const WARN = 'warn';
	const BAD  = 'bad';

	/**
	 * @param array<int,array<string,mixed>>                                                                                                          $rows  Matcher::rows().
	 * @param array{blocker:string,manage_stock:bool,currency:string,synced_at:int,stock_sync:bool,chosen:int,ruled:int,template:int,ai_ready:bool,content?:array{images:int,odd:int,wide:int,text:int,poor:int,wait:int,total:int},style?:array<string,int>|null,late?:array<string,int>} $state How the website is
	 *        set up; content = ContentCompare::totals(); style = StyleWatch::todo(), null = no style is looked after; late = StyleWatch::late().
	 * @return array<int,array{level:string,label:string,text:string,fix:string}> fix names what to open: settings, wc,
	 *         products, stock, ai, standard, prices, content, watch, a group of Matcher::GROUPS, or ''.
	 */
	public static function check( array $rows, array $state, int $now ): array {
		$n      = self::count( $rows );
		$groups = Matcher::counts( $rows );
		$out    = [];
		$add    = static function ( string $level, string $label, string $text, string $fix = '' ) use ( &$out ): void {
			$out[] = [
				'level' => $level,
				'label' => $label,
				'text'  => $text,
				'fix'   => $fix,
			];
		};

		$add( '' === $state['blocker'] ? self::OK : self::BAD, 'Kết nối Shopee', '' === $state['blocker'] ? 'Đang kết nối.' : $state['blocker'], '' === $state['blocker'] ? '' : 'settings' );
		if ( $state['synced_at'] < $now - 2 * DAY_IN_SECONDS ) {
			$add( self::WARN, 'Danh sách sản phẩm Shopee', $state['synced_at'] ? 'Lần quét toàn bộ gần nhất đã quá 2 ngày.' : 'Chưa quét toàn bộ lần nào, bảng so sánh có thể thiếu.', 'products' );
		} else {
			$add( self::OK, 'Danh sách sản phẩm Shopee', 'Mới quét toàn bộ trong 2 ngày qua.' );
		}
		$add( $state['manage_stock'] ? self::OK : self::BAD, 'Woo quản lý kho', $state['manage_stock'] ? 'Đang bật.' : 'WooCommerce đang tắt quản lý kho, không đồng bộ tồn được. Bật ở WooCommerce → Cài đặt → Sản phẩm → Tồn kho.', $state['manage_stock'] ? '' : 'wc' );
		if ( 'VND' !== $state['currency'] ) {
			$add( self::BAD, 'Tiền tệ', 'Website dùng ' . $state['currency'] . ', giá đưa lên Shopee sẽ sai.', 'wc' );
		}

		$add( $n['shopee_no_sku'] ? self::BAD : self::OK, 'SKU trên Shopee', $n['shopee_no_sku'] ? $n['shopee_no_sku'] . ' phân loại chưa có SKU riêng.' : 'Mọi phân loại đều có SKU riêng.', $n['shopee_no_sku'] ? 'issues' : '' );
		$add( $n['woo_no_sku'] ? self::BAD : self::OK, 'SKU trên Woo', $n['woo_no_sku'] ? $n['woo_no_sku'] . ' sản phẩm hoặc biến thể chưa có SKU.' : 'Mọi sản phẩm và biến thể đều có SKU.', $n['woo_no_sku'] ? 'issues' : '' );
		$add( $n['duplicates'] ? self::BAD : self::OK, 'SKU trùng', $n['duplicates'] ? $n['duplicates'] . ' dòng có SKU dùng cho nhiều sản phẩm.' : 'Không có SKU trùng.', $n['duplicates'] ? 'issues' : '' );
		$add( $n['unmanaged'] ? self::WARN : self::OK, 'Tồn kho Woo', $n['unmanaged'] ? $n['unmanaged'] . ' sản phẩm hoặc biến thể chưa bật quản lý số lượng, không đồng bộ được tồn.' : 'Mọi sản phẩm và biến thể đều quản lý số lượng.', $n['unmanaged'] ? 'issues' : '' );

		foreach ( [
			Matcher::SHOPEE  => ' sản phẩm chỉ có trên Shopee.',
			Matcher::WOO     => ' sản phẩm chỉ có trên Woo.',
			Matcher::PARTIAL => ' sản phẩm thiếu phân loại ở một bên, hoặc SKU phân loại chưa khớp.',
		] as $group => $text ) {
			if ( $groups[ $group ] ) {
				$add( self::WARN, Matcher::GROUPS[ $group ], $groups[ $group ] . $text, $group );
			}
		}
		if ( $n['linked'] && $groups[ Matcher::LINKED ] === count( $rows ) ) {
			$add( self::OK, 'Danh mục hai sàn', 'Cả ' . count( $rows ) . ' sản phẩm đều khớp.' );
		}

		$prices = array_count_values( array_column( PriceCheck::table( $rows ), 'state' ) );
		$low    = $prices[ PriceCheck::LOW ] ?? 0;
		if ( $prices ) {
			$add( $low ? self::WARN : self::OK, 'Giá bán trên Shopee', $low ? $low . ' phân loại đang bán thấp hơn giá theo tiêu chuẩn.' : 'Không có phân loại nào bán thấp hơn giá theo tiêu chuẩn.', $low ? 'prices' : '' );
		}

		$content = $state['content'] ?? null;
		if ( $content && $content['total'] ) {
			$found = array_filter(
				[
					$content['images'] ? $content['images'] . ' sản phẩm có bộ ảnh hai bên khác nhau' : '',
					$content['odd'] ? $content['odd'] . ' sản phẩm có thể ghép nhầm SKU vì hai bên không chung ảnh nào' : '',
					$content['wide'] ? $content['wide'] . ' bài Shopee bán nhiều loại hơn sản phẩm website ghép với nó' : '',
					$content['text'] ? $content['text'] . ' sản phẩm có mô tả hai bên khác nhau' : '',
					$content['poor'] ? $content['poor'] . ' sản phẩm có ảnh Shopee dưới ' . Picture::GOOD_SIDE . ' px' : '',
					$content['wait'] ? $content['wait'] . ' sản phẩm đang chờ so ảnh' : '',
				]
			);
			$add( $found ? self::WARN : self::OK, 'Ảnh và bài hai sàn', $found ? ucfirst( implode( '; ', $found ) ) . '.' : 'Ảnh và mô tả của ' . $content['total'] . ' sản phẩm đã thống nhất.', $found ? 'content' : '' );
		}

		if ( array_key_exists( 'style', $state ) ) {
			$left = array_sum( (array) $state['style'] );
			if ( null === $state['style'] ) {
				$add( self::WARN, 'Mẫu trang trí', 'Chưa chọn mẫu để theo dõi, nên sản phẩm mới chưa theo mẫu thì không có ai báo.', 'watch' );
			} else {
				$add( $left ? self::WARN : self::OK, 'Mẫu trang trí', $left ? 'Trên Shopee còn ' . (int) ( $state['style']['shopee'] ?? 0 ) . ', trên website còn ' . (int) ( $state['style']['woo'] ?? 0 ) . ' sản phẩm chưa theo mẫu đã chọn.' : 'Mọi sản phẩm đổi được đều theo mẫu đã chọn.', $left ? 'watch' : '' );
			}
		}

		if ( array_sum( $state['late'] ?? [] ) ) {
			$add( self::WARN, 'Bản vẽ của mẫu', 'Mẫu trong Kho mẫu đã được vẽ lại. Trên Shopee còn ' . (int) ( $state['late']['shopee'] ?? 0 ) . ', trên website còn ' . (int) ( $state['late']['woo'] ?? 0 ) . ' sản phẩm đăng ảnh theo bản vẽ cũ.', 'renew' );
		}

		if ( ! $state['stock_sync'] ) {
			$add( self::WARN, 'Đồng bộ tồn kho', 'Đang tắt: bán ở sàn này thì sàn kia không tự trừ.', 'stock' );
		} elseif ( $state['chosen'] < $n['linked'] ) {
			$add( self::WARN, 'Đồng bộ tồn kho', 'Đang bật cho ' . $state['chosen'] . ' trên ' . $n['linked'] . ' SKU khớp.', 'stock' );
		} else {
			$add( self::OK, 'Đồng bộ tồn kho', 'Đang bật cho mọi SKU khớp.' );
		}
		if ( $state['ruled'] ) {
			$add( self::OK, 'SKU được phép lệch', $state['ruled'] . ' SKU có quy tắc tồn riêng.', 'stock' );
		}
		$add( $state['template'] ? self::OK : self::WARN, 'Sản phẩm mẫu trên website', $state['template'] ? 'Đã chọn sản phẩm mẫu #' . $state['template'] . '.' : 'Chưa chọn, plugin tự lấy sản phẩm giống nhất làm mẫu.', $state['template'] ? '' : 'standard' );
		$add( $state['ai_ready'] ? self::OK : self::WARN, 'AI', $state['ai_ready'] ? 'Đã cấu hình và đang bật.' : 'Chưa dùng được: bản nháp soạn theo mẫu cố định, phải tự viết thêm.', $state['ai_ready'] ? '' : 'ai' );
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Matcher::rows().
	 * @return array{shopee_no_sku:int,woo_no_sku:int,duplicates:int,unmanaged:int,linked:int}
	 */
	private static function count( array $rows ): array {
		$out  = [
			'shopee_no_sku' => 0,
			'woo_no_sku'    => 0,
			'duplicates'    => 0,
			'unmanaged'     => 0,
			'linked'        => 0,
		];
		$seen = [];
		foreach ( $rows as $row ) {
			$out['shopee_no_sku'] += $row['item'] ? Matcher::without_sku( $row['item'] ) : 0;
			if ( $row['item'] && $row['product'] ) {
				$out['linked'] += count( $row['item']['units'] ) - count( $row['missing_woo'] );
			}
			if ( in_array( Matcher::DUPLICATE, array_column( $row['issues'], 'code' ), true ) ) {
				++$out['duplicates'];
			}
			if ( ! $row['product'] || isset( $seen[ $row['product']['id'] ] ) ) {
				continue;
			}
			$seen[ $row['product']['id'] ] = true;
			foreach ( $row['product']['units'] as $unit ) {
				if ( '' === $unit['sku'] ) {
					++$out['woo_no_sku'];
				}
				if ( null === $unit['stock'] ) {
					++$out['unmanaged'];
				}
			}
		}
		return $out;
	}
}
