<?php
/**
 * How the Shopee stock of one SKU follows the Woo stock (pure functions). Most SKUs use the shared rule (Woo minus the
 * units kept back for the whole shop); a few need their own: made to order, sold faster on one side, kept for the shop.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Stock;

defined( 'ABSPATH' ) || exit;

final class StockRule {

	const SHARED  = '';
	const KEEP    = 'keep';
	const MORE    = 'more';
	const PERCENT = 'percent';
	const FIXED   = 'fixed';
	const FREE    = 'free';

	const LABELS = [
		self::SHARED  => 'Theo số giữ lại chung',
		self::KEEP    => 'Giữ lại riêng N sản phẩm',
		self::MORE    => 'Hiện nhiều hơn Woo N sản phẩm',
		self::PERCENT => 'Chỉ hiện N% tồn Woo',
		self::FIXED   => 'Luôn hiện đúng N sản phẩm',
		self::FREE    => 'Cho lệch, plugin không sửa',
	];

	const MAX_VALUE = 99999;

	/**
	 * @return array{mode:string,value:int}
	 */
	public static function sanitize( string $mode, int $value ): array {
		$mode = isset( self::LABELS[ $mode ] ) ? $mode : self::SHARED;
		if ( self::SHARED === $mode || self::FREE === $mode ) {
			$value = 0;
		}
		return [
			'mode'  => $mode,
			'value' => max( 0, min( self::PERCENT === $mode ? 100 : self::MAX_VALUE, $value ) ),
		];
	}

	/**
	 * Rule of a database row (columns rule_mode, rule_value; null when the SKU has none).
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array{mode:string,value:int}
	 */
	public static function of( array $row ): array {
		return self::sanitize( (string) ( $row['rule_mode'] ?? '' ), (int) ( $row['rule_value'] ?? 0 ) );
	}

	/**
	 * Stock Shopee should show, before Shopee's own limits. null = leave Shopee alone.
	 *
	 * @param int                                 $woo    Woo quantity.
	 * @param int                                 $buffer Units kept back for every SKU without its own rule.
	 * @param array{mode:string,value:int} $rule   Rule.
	 */
	public static function want( int $woo, int $buffer, array $rule ): ?int {
		$woo = max( 0, $woo );
		switch ( $rule['mode'] ) {
			case self::FREE:
				return null;
			case self::KEEP:
				return max( 0, $woo - $rule['value'] );
			case self::MORE:
				return $woo + $rule['value'];
			case self::PERCENT:
				return (int) floor( $woo * $rule['value'] / 100 );
			case self::FIXED:
				return $rule['value'];
		}
		return max( 0, $woo - max( 0, $buffer ) );
	}

	/**
	 * @param array{mode:string,value:int} $rule Rule.
	 */
	public static function describe( array $rule ): string {
		switch ( $rule['mode'] ) {
			case self::FREE:
				return 'Cho lệch';
			case self::KEEP:
				return 'Giữ lại ' . $rule['value'];
			case self::MORE:
				return 'Woo + ' . $rule['value'];
			case self::PERCENT:
				return $rule['value'] . '% tồn Woo';
			case self::FIXED:
				return 'Luôn ' . $rule['value'];
		}
		return '';
	}
}
