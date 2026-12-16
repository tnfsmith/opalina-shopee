<?php
/**
 * Comparison of every Shopee model with its Woo product: what the sync would write, what keeps it from writing.
 * Reads the synced tables only, so it is safe to show before anything is switched on.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Stock;

defined( 'ABSPATH' ) || exit;

final class StockList {

	const FILTERS = [
		'on'      => 'Đang chọn đồng bộ',
		'off'     => 'Chưa chọn (khớp SKU)',
		'diff'    => 'Lệch tồn',
		'rule'    => 'Có quy tắc riêng',
		'error'   => 'Đang lỗi',
		'problem' => 'Không đồng bộ được',
	];

	/** @var StockRepository */
	private $repo;

	/** @var WooStock */
	private $woo;

	public function __construct( ?StockRepository $repo = null, ?WooStock $woo = null ) {
		$this->repo = $repo ?? new StockRepository();
		$this->woo  = $woo ?? new WooStock();
	}

	/**
	 * @return array<int,array<string,mixed>> Rows of StockRepository::catalog() plus: key ("item:model"), on (bool),
	 *                                        woo_id, woo_qty (?int), problem (text, '' = can be synced), shopee (?int),
	 *                                        target (?int, null also when the SKU may differ), differs (bool),
	 *                                        rule (array{mode:string,value:int}).
	 */
	public function rows( int $shop_id, int $buffer ): array {
		$rows  = $this->repo->catalog( $shop_id );
		$found = $this->woo->find( array_column( $rows, 'sku' ) );
		foreach ( $rows as &$row ) {
			$match   = $found[ WooStock::key( (string) $row['sku'] ) ];
			$known   = StockSync::known_stock( $row );
			$problem = '' !== $match['problem'] ? WooStock::PROBLEMS[ $match['problem'] ] : '';
			if ( '' === $problem && ! in_array( (string) $row['item_status'], StockPlan::WRITABLE_STATUSES, true ) ) {
				$problem = 'Sản phẩm đang bị khóa hoặc chờ duyệt trên Shopee.';
			}
			$rule           = StockRule::of( $row );
			$free           = StockRule::FREE === $rule['mode'];
			$plan           = StockPlan::decide( $match['qty'], $buffer, $known, $rule );
			$row['rule']    = $rule;
			$row['key']     = $row['item_id'] . ':' . $row['model_id'];
			$row['on']      = null !== $row['sync_id'];
			$row['woo_id']  = $match['woo_id'];
			$row['woo_qty'] = '' === $match['problem'] ? $match['qty'] : null;
			$row['problem'] = $problem;
			$row['shopee']  = $known['seller'];
			$row['target']  = '' === $problem && ! $free ? $plan['stock'] : null;
			$row['differs'] = '' === $problem && ! $free && null !== $known['seller'] && $plan['stock'] !== $known['seller'];
		}
		unset( $row );
		return $rows;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows rows().
	 * @return array<int,array<string,mixed>>
	 */
	public static function filter( array $rows, string $filter, string $search = '' ): array {
		$search = WooStock::key( $search );
		return array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $filter, $search ): bool {
					if ( '' !== $search && false === strpos( WooStock::key( $row['item_name'] . ' ' . $row['model_name'] . ' ' . $row['sku'] . ' ' . $row['item_id'] ), $search ) ) {
						return false;
					}
					switch ( $filter ) {
						case 'on':
							return $row['on'];
						case 'off':
							return ! $row['on'] && '' === $row['problem'];
						case 'diff':
							return $row['differs'];
						case 'rule':
							return StockRule::SHARED !== $row['rule']['mode'];
						case 'error':
							return $row['on'] && (int) $row['attempts'] > 0;
						case 'problem':
							return '' !== $row['problem'];
					}
					return true;
				}
			)
		);
	}
}
