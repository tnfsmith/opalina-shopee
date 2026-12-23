<?php
/**
 * The VAT Shopee adds when ads credit is bought: 1.000 of credit costs 1.080 at 8%. Shopee's ads reports count credit,
 * so for a seller who cannot deduct that VAT an ad costs more than the report says, and breaks even later.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Costs;

defined( 'ABSPATH' ) || exit;

final class AdsTax {

	const AUTO = 'auto';
	const NONE = 'none';

	/** Cách tính => lời cho chủ shop. */
	const MODES = [
		self::AUTO => 'Tự động (nên dùng)',
		'8'        => 'Tính 8%',
		'10'       => 'Tính 10%',
		self::NONE => 'Không tính: shop được khấu trừ thuế này',
	];

	/** Ngày bắt đầu => phần trăm. Mức giảm còn 8% theo Nghị quyết 204/2025/QH15 hết hạn ngày 31/12/2026. */
	const RATES = [
		'2027-01-01' => 10,
		''           => 8,
	];

	/**
	 * @param mixed $value Value.
	 */
	public static function mode( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		return isset( self::MODES[ $value ] ) ? $value : self::AUTO;
	}

	/** Percent Shopee adds on this day. */
	public static function rate( string $day ): int {
		foreach ( self::RATES as $from => $percent ) {
			if ( $day >= (string) $from ) {
				return $percent;
			}
		}
		return 0;
	}

	/**
	 * Percent to count on top of the ads money.
	 *
	 * @param string $mode     One of MODES.
	 * @param bool   $withheld Shopee withholds tax from the payouts, as it does for household and individual sellers, who
	 *                         cannot deduct VAT.
	 * @param string $day      Y-m-d.
	 */
	public static function percent( string $mode, bool $withheld, string $day ): int {
		if ( self::AUTO === $mode ) {
			return $withheld ? self::rate( $day ) : 0;
		}
		return self::NONE === $mode ? 0 : (int) $mode;
	}
}
