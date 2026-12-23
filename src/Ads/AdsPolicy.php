<?php
/**
 * Rules of Shopee and of the tax office that decide what an ad costs and which settings can work, read on the official
 * pages on the day in CHECKED, each with its page and with what it means for the shop today. The AI gets them with the
 * dossier, so it does not have to guess them; a newer page the research finds goes before them.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class AdsPolicy {

	/** Ngày đối chiếu gần nhất với trang chính thức. Đọc lại các trang thì sửa ngày này. */
	const CHECKED = '2026-12-23';

	/** Quá chừng này ngày chưa đối chiếu lại thì trang nhắc xem trang nguồn. */
	const OLD = 120;

	/** Shopee hoàn tiền khi ROAS không đạt chỉ với chiến dịch có từ chừng này đơn quảng cáo mỗi tuần. */
	const REFUND_ORDERS = 25;

	/** Tiền đơn bị hủy từ chừng này phần thì cách tính tiền theo đơn hoàn tất có lợi hơn hẳn. */
	const CANCELLED = 0.1;

	/** Khóa => tên, quy định, ngày áp dụng ('' = đã có từ trước), trang chính thức. */
	const RULES = [
		'rule_charge'   => [
			'GMV Max tính tiền theo lượt hiển thị',
			'Chiến dịch GMV Max trả tiền cho mỗi lượt hiển thị, không phải mỗi lượt bấm; chiến dịch đặt giá thủ công vẫn trả theo lượt bấm. Một lượt được tính khi ít nhất 50% ảnh hiện trên màn hình; cùng một món ở cùng vị trí trong 24 giờ chỉ tính một lần.',
			'2026-05-29',
			'https://ads.shopee.vn/learn/faq/396/2283',
		],
		'rule_target'   => [
			'Bảy ngày đầu và mức ROAS mục tiêu cao nhất',
			'Bảy ngày đầu máy đang học, không chỉnh chiến dịch. ROAS mục tiêu không nên cao hơn quá 25% so với mức cao nhất Shopee gợi ý: cao hơn nữa thì quảng cáo gần như không hiện.',
			'',
			'https://banhang.shopee.vn/edu/article/26970',
		],
		'rule_change'   => [
			'Mỗi lần đổi ROAS mục tiêu tối đa 20%',
			'Mỗi lần chỉ nên tăng hoặc giảm ROAS mục tiêu trong 20% và tránh đổi liên tục, vì mỗi lần đổi là máy phải học lại.',
			'',
			'https://ads.shopee.vn/learn/faq/398/1824',
		],
		'rule_refund'   => [
			'Bảo vệ ROAS: khi nào Shopee hoàn tiền',
			'Hết mỗi tuần Shopee hoàn một phần tiền quảng cáo nếu ROAS thực tế chỉ đạt 80% mục tiêu trở xuống (70% khi bật Đẩy Nhanh hoặc Tối ưu Giá thầu Ngày Sale). Điều kiện: chiến dịch có từ 25 đơn quảng cáo trong tuần, đổi ROAS mục tiêu dưới 2 lần và bật tắt dưới 2 lần trong tuần đó.',
			'2026-09-14',
			'https://ads.shopee.vn/learn/terms-and-conditions/2019',
		],
		'rule_sale_bid' => [
			'Tối ưu Giá thầu Ngày Sale',
			'Khi bật, vào các ngày sale lớn Shopee tự hạ ROAS mục tiêu tới 30% và tự tăng ngân sách, hết ngày sale thì trả lại mức cũ.',
			'',
			'https://ads.shopee.vn/learn/faq/398/2082',
		],
		'rule_tax'      => [
			'Thuế GTGT trên tiền nạp quảng cáo',
			'Shopee cộng 8% thuế GTGT vào tiền nạp quảng cáo tới hết ngày 31/12/2026. Từ 01/01/2027 là 10%, trừ khi Nhà nước gia hạn mức giảm.',
			'',
			'https://banhang.shopee.vn/edu/article/25329',
		],
		'rule_net'      => [
			'GMV Max chỉ trả tiền cho đơn hoàn tất, đang thử theo lời mời',
			'Đợt thử từ 02/11 tới 16/11/2026 chỉ tính tiền khi đơn giao thành công: phí bằng giá trị món chia cho ROAS mục tiêu, cộng thuế. Shopee mời từng shop, chưa mở cho mọi người.',
			'2026-11-02',
			'https://ads.shopee.vn/learn/terms-and-conditions/2377',
		],
	];

	/**
	 * The rules with what each means for this shop (pure).
	 *
	 * @param array<string,mixed> $dossier account, shop, campaigns, products of AdsDossier.
	 * @return array<string,mixed> "checked" and one row per rule: name, rule, for_shop, from, url.
	 */
	public static function section( array $dossier ): array {
		$out = [ 'checked' => self::CHECKED ];
		foreach ( self::RULES as $key => [ $name, $rule, $from, $url ] ) {
			$out[ $key ] = array_filter(
				[
					'name'     => $name,
					'rule'     => $rule,
					'for_shop' => self::for_shop( $key, $dossier ),
					'from'     => $from,
					'url'      => $url,
				]
			);
		}
		return $out;
	}

	/**
	 * The pages of the rules: sources an answer may cite besides those the search found.
	 *
	 * @return array<string,string> url => title.
	 */
	public static function urls(): array {
		$out = [];
		foreach ( self::RULES as [ $name, , , $url ] ) {
			$out[ $url ] = 'Shopee: ' . $name;
		}
		return $out;
	}

	/** Has nobody read the official pages again for too long? */
	public static function is_old( string $today ): bool {
		return AdsMetrics::between( self::CHECKED, $today ) > self::OLD;
	}

	/**
	 * What a rule means with the shop's numbers of today, '' = nothing to add.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 */
	private static function for_shop( string $key, array $dossier ): string {
		$shop = (array) ( $dossier['shop'] ?? [] );
		$live = array_filter(
			(array) ( $dossier['campaigns'] ?? [] ),
			static function ( array $campaign ): bool {
				return 'ongoing' === ( $campaign['status'] ?? '' );
			}
		);
		switch ( $key ) {
			case 'rule_charge':
				$ctr = $shop['d28']['ctr'] ?? $shop['d90']['ctr'] ?? null;
				return null === $ctr ? '' : ( isset( $shop['d28']['ctr'] ) ? '28' : '90' ) . ' ngày qua cứ 100 lượt xem có ' . AdsEvidence::show( (float) $ctr ) . ' lượt bấm. Khách lướt qua không bấm vẫn mất tiền, nên ảnh bìa và tên món quyết định tiền tốn cho mỗi đơn.';
			case 'rule_target':
				return self::targets( $live, (array) ( $dossier['products'] ?? [] ) );
			case 'rule_change':
				$often = [];
				foreach ( $live as $campaign ) {
					if ( (int) ( $campaign['trial_changes'] ?? 0 ) > 1 ) {
						$often[] = self::name( $campaign ) . ' đã đổi ' . (int) $campaign['trial_changes'] . ' lần trong ' . (int) ( $campaign['trial_days'] ?? 0 ) . ' ngày';
					}
				}
				return $often ? implode( '; ', $often ) . ': máy chưa kịp học xong đã phải học lại.' : '';
			case 'rule_refund':
				return self::refund( $live );
			case 'rule_sale_bid':
				if ( ! isset( $dossier['account']['auto_raise_on_sale_days'] ) ) {
					return '';
				}
				return ( $dossier['account']['auto_raise_on_sale_days'] ? 'Shopee báo tính năng tự tăng ngày sale đang bật. ' : 'Shopee báo tính năng tự tăng ngày sale đang tắt. ' ) . 'Chỉ nên bật khi ROAS thực tế cao gần gấp rưỡi mức hòa vốn: mục tiêu đặt sát hòa vốn mà bị hạ 30% thì ngày sale càng ra đơn càng lỗ.';
			case 'rule_tax':
				return isset( $shop['ads_tax_percent'] )
					? 'Mức hòa vốn và lãi lỗ trên trang đã cộng ' . (int) $shop['ads_tax_percent'] . '% thuế này.'
					: 'Mức hòa vốn và lãi lỗ trên trang chưa cộng thuế này. Shop không được khấu trừ thuế đầu vào thì chọn mức thuế ở Shopee Sync → Quảng cáo → tab Giá vốn.';
			case 'rule_net':
				$lost = isset( $shop['kept_share'] ) ? 1 - (float) $shop['kept_share'] : 0.0;
				return $lost >= self::CANCELLED ? 'Shop có ' . (int) round( $lost * 100 ) . '% tiền đơn bị hủy, nên cách tính này có lợi hơn cách đang dùng. Shopee mời ở đợt sau thì nên tham gia.' : '';
		}
		return '';
	}

	/**
	 * Running campaigns with a target Shopee can hardly serve.
	 *
	 * @param array<int,array<string,mixed>> $live     Running campaigns.
	 * @param array<int,array<string,mixed>> $products Products.
	 */
	private static function targets( array $live, array $products ): string {
		$over = [];
		$lost = false;
		$seen = 0;
		foreach ( $live as $campaign ) {
			$high   = AdsFit::reach( (array) ( $products[ (int) ( $campaign['item_id'] ?? 0 ) ] ?? [] ) );
			$target = (float) ( $campaign['roas_target'] ?? 0 );
			if ( $high <= 0 || $target <= 0 ) {
				continue;
			}
			++$seen;
			if ( $target > $high * AdsFit::TOO_HIGH ) {
				$over[] = self::name( $campaign ) . ' đặt ' . AdsEvidence::show( $target ) . ', Shopee gợi ý cao nhất ' . AdsEvidence::show( $high );
				$lost   = $lost || (float) ( $campaign['break_even_roas'] ?? $campaign['break_even_roas_at_least'] ?? 0 ) > $high * AdsFit::TOO_HIGH;
			}
		}
		if ( $over ) {
			return 'Cao hơn mức quảng cáo còn hiện được: ' . implode( '; ', $over ) . '.' . ( $lost ? ' Mức hòa vốn của món đã vượt tầm đó thì đổi ROAS mục tiêu không cứu được: phải sửa giá bán, giá vốn, đơn hủy hoặc trang bán, chưa sửa được thì nghỉ quảng cáo món đó.' : '' );
		}
		return $seen > 0 ? 'Chiến dịch đang chạy không có mức nào vượt quá.' : '';
	}

	/**
	 * Can the shop count on the refund?
	 *
	 * @param array<int,array<string,mixed>> $live Running campaigns.
	 */
	private static function refund( array $live ): string {
		$best = null;
		foreach ( $live as $campaign ) {
			if ( isset( $campaign['roas_target'] ) && ( null === $best || (int) ( $campaign['d7']['orders'] ?? 0 ) > (int) ( $best['d7']['orders'] ?? 0 ) ) ) {
				$best = $campaign;
			}
		}
		if ( null === $best ) {
			return '';
		}
		$orders = (int) ( $best['d7']['orders'] ?? 0 );
		return $orders >= self::REFUND_ORDERS
			? self::name( $best ) . ' có ' . $orders . ' đơn trong 7 ngày qua, đủ số đơn: mỗi tuần đổi ROAS mục tiêu không quá một lần để không mất khoản hoàn.'
			: ( $orders > 0 ? 'Chiến dịch nhiều đơn nhất 7 ngày qua chỉ có ' . $orders . ' đơn' : '7 ngày qua các chiến dịch đang chạy chưa có đơn nào' ) . ', chưa đủ điều kiện. Quảng cáo lỗ thì shop tự chịu, đừng trông vào khoản hoàn.';
	}

	/**
	 * @param array<string,mixed> $campaign Campaign.
	 */
	private static function name( array $campaign ): string {
		return '"' . mb_strimwidth( (string) ( $campaign['name'] ?? '' ), 0, 45, '…' ) . '"';
	}
}
