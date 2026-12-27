<?php
/**
 * The reasons behind an advice (pure functions). The AI does not write numbers as proof: it points at them
 * ("campaigns.123.d28.roas") and the plugin looks them up, so the owner always sees the real number. Numbers in the
 * text of the advice are compared with the data as well.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class AdsEvidence {

	const MAX = 8;

	/** Phần của hồ sơ, hoặc kỳ số liệu => cách gọi. */
	const PLACES = [
		'shop'                  => 'Cả shop',
		'account'               => 'Tài khoản quảng cáo',
		'limits'                => 'Hạn mức',
		'months'                => 'Tháng',
		'weekdays'              => 'Theo thứ trong tuần',
		'sale_days'             => 'Theo ngày sale của sàn',
		'hours'                 => 'Khung giờ',
		'lines'                 => 'Dòng hàng',
		'd7'                    => '7 ngày qua',
		'd28'                   => '28 ngày qua',
		'closed14'              => '14 ngày đã chốt số',
		'd90'                   => '90 ngày qua',
		'all'                   => 'từ đầu',
		'ads_28'                => 'quảng cáo 28 ngày',
		'ads_90'                => 'quảng cáo 90 ngày',
		'ads_all'               => 'quảng cáo từ đầu',
		'ads_old'               => 'quảng cáo trước đó (từ tệp)',
		'inside'                => 'trong chương trình của Shopee',
		'outside'               => 'ngoài chương trình',
		'weeks'                 => 'tuần từ',
		'shopee_roas'           => 'ROAS Shopee gợi ý',
		'shopee_budget'         => 'ngân sách Shopee gợi ý',
		'cancellations_90d'     => 'Đơn bị hủy 90 ngày',
		'repeat_cancellers'     => 'Tài khoản đặt rồi hủy liên tục',
		'suspected_fake_orders' => 'Đơn nghi đặt để phá',
		'promotions'            => 'Khuyến mãi',
		'gift_days'             => 'Dịp tặng quà',
		'listing'               => 'Trang bán trên Shopee',
		'lifetime'              => 'cả đời chiến dịch',
		'first_4_weeks'         => '4 tuần đầu',
		'last_4_weeks'          => '4 tuần gần nhất',
		'best_week'             => 'tuần tốt nhất',
		'worst_week'            => 'tuần tệ nhất',
		'other_days'            => 'ngày thường',
		'phases'                => 'giai đoạn',
		'market'                => 'Thị trường',
		'prices'                => 'giá món tương tự trên web',
		'trends'                => 'xu hướng',
		'now'                   => 'năm nay',
		'next_year'             => 'năm sau',
		'research'              => 'báo cáo nghiên cứu',
		'facts'                 => 'điều đã rút ra từ nguồn',
		'price'                 => 'giá món tương tự',
		'benchmark'             => 'mức trung bình 90 ngày',
		'check'                 => 'plugin tính',
		'no_orders'             => 'từ sau đơn gần nhất hoặc lần đổi ROAS gần nhất',
		'plan'                  => 'cài đặt plugin tính',
		'search'                => 'khách tìm trên Shopee',
		'keywords'              => 'từ khóa',
		'coverage'              => 'Khoảng ngày có số liệu',
		'flagships'             => 'Sản phẩm chủ lực',
		'changes'               => 'lần đổi cài đặt',
		'points'                => 'lý do chấm điểm',
		'advice'                => 'Đề xuất đã quyết định',
		'before'                => '7 ngày trước đó',
		'after'                 => '7 ngày sau đó',
		'old'                   => 'trước khi đổi',
		'new'                   => 'sau khi đổi',
		'demand'                => 'nhu cầu',
		'occasions'             => 'dịp mua',
		'audience'              => 'nhóm khách',
		'checked'               => 'plugin đối chiếu',
		'sources'               => 'nguồn trên web',
		'san_pham_cua_shop'     => 'sản phẩm của shop',
		'policy'                => 'chính sách và tin tức',
		'shopee_rules'          => 'Quy định của Shopee',
		'rule_charge'           => 'cách tính tiền',
		'rule_target'           => 'bảy ngày đầu và mức ROAS mục tiêu',
		'rule_change'           => 'mức đổi mỗi lần',
		'rule_refund'           => 'bảo vệ ROAS',
		'rule_sale_bid'         => 'tối ưu giá thầu ngày sale',
		'rule_tax'              => 'thuế trên tiền nạp',
		'rule_net'              => 'trả tiền theo đơn hoàn tất',
	];

	/** Phần mà mỗi khóa bên trong là ngày, tháng, giờ hay tên gọi, không phải khóa của plugin. */
	const FREE = [ 'months', 'weekdays', 'sale_days', 'hours', 'lines', 'weeks', 'trends' ];

	/** Các kỳ số liệu quảng cáo: ở đó "orders" là đơn từ quảng cáo, ngoài đó chỉ là số đơn. */
	const AD_PERIODS = [ 'd7', 'd28', 'closed14', 'd90', 'since', 'all', 'ads_28', 'ads_90', 'ads_all', 'ads_old', 'weeks', 'inside', 'outside', 'lifetime', 'phases' ];

	/** Tên của một con số khi không nằm trong kỳ số liệu quảng cáo. */
	const PLAIN_NAMES = [
		'orders'  => [ 'số đơn', '' ],
		'revenue' => [ 'giá trị', '₫' ],
		'sales'   => [ 'doanh số', '₫' ],
	];

	/** Không cần nói ra. */
	const SILENT = [ 'campaigns', 'products', 'events', 'effect', 'fit' ];

	/** Những gì gọi tên được một dòng trong danh sách. */
	const ROW_NAMES = [ 'name', 'reason', 'word', 'title', 'who', 'line', 'started', 'day' ];

	/** Tên của một con số => [ tên cho người đọc, đơn vị ]. */
	const NAMES = [
		'spent'                      => [ 'đã tiêu', '₫' ],
		'sales'                      => [ 'doanh số quảng cáo', '₫' ],
		'orders'                     => [ 'đơn từ quảng cáo', '' ],
		'roas'                       => [ 'ROAS', '' ],
		'roas_same_product'          => [ 'ROAS riêng sản phẩm này', '' ],
		'cost_per_order'             => [ 'tiền mỗi đơn', '₫' ],
		'views'                      => [ 'lượt xem', '' ],
		'clicks'                     => [ 'lượt bấm', '' ],
		'ctr'                        => [ 'CTR', '%' ],
		'order_rate'                 => [ 'tỷ lệ mua', '%' ],
		'cost_per_1000_views'        => [ 'tiền mỗi 1.000 lượt xem', '₫' ],
		'profit'                     => [ 'lãi sau quảng cáo', '₫' ],
		'budget'                     => [ 'ngân sách mỗi ngày', '₫' ],
		'roas_target'                => [ 'ROAS mục tiêu', '' ],
		'break_even_roas'            => [ 'ROAS hòa vốn', '' ],
		'target_roas'                => [ 'ROAS nên đạt', '' ],
		'days_since_change'          => [ 'số ngày từ lần đổi gần nhất', '' ],
		'new_settings_days'          => [ 'số ngày chạy với cài đặt mới', '' ],
		'restarted_days'             => [ 'số ngày từ lúc chạy lại', '' ],
		'trial_days'                 => [ 'số ngày từ lần đầu đổi cài đặt', '' ],
		'trial_changes'              => [ 'số lần đổi cài đặt', '' ],
		'settings_since'             => [ 'cài đặt hiện nay chạy từ ngày', '' ],
		'changed_at_rest'            => [ 'đổi cài đặt lúc tạm dừng', '' ],
		'd7_budget'                  => [ 'ngân sách 7 ngày qua cộng lại', '₫' ],
		'shop_orders'                => [ 'đơn cả shop', '' ],
		'shop_revenue'               => [ 'doanh số cả shop', '₫' ],
		'ads_percent_of_revenue'     => [ 'tiền quảng cáo trên doanh số', '%' ],
		'order_value'                => [ 'giá trị một đơn', '₫' ],
		'balance'                    => [ 'số dư', '₫' ],
		'days_left'                  => [ 'số ngày còn chạy được', '' ],
		'spent_this_month'           => [ 'đã tiêu tháng này', '₫' ],
		'daily_budget_of_all_ads'    => [ 'tổng ngân sách mỗi ngày', '₫' ],
		'stock'                      => [ 'tồn kho', '' ],
		'sold_28'                    => [ 'đã bán 28 ngày', '' ],
		'sold_90'                    => [ 'đã bán 90 ngày', '' ],
		'sold_365'                   => [ 'đã bán 365 ngày', '' ],
		'revenue_365'                => [ 'doanh số 365 ngày', '₫' ],
		'price_min'                  => [ 'giá thấp nhất', '₫' ],
		'price_max'                  => [ 'giá cao nhất', '₫' ],
		'rating'                     => [ 'điểm đánh giá', '' ],
		'reviews'                    => [ 'số đánh giá', '' ],
		'score'                      => [ 'điểm nên chạy (trên 100)', '' ],
		'ads_roas'                   => [ 'ROAS', '' ],
		'ads_spent'                  => [ 'đã tiêu', '₫' ],
		'ads_sales'                  => [ 'doanh số quảng cáo', '₫' ],
		'ads_orders'                 => [ 'đơn từ quảng cáo', '' ],
		'orders_per_day'             => [ 'đơn mỗi ngày', '' ],
		'orders_without_ads_per_day' => [ 'đơn tự nhiên mỗi ngày', '' ],
		'shop_orders_per_day'        => [ 'đơn cả shop mỗi ngày', '' ],
		'ads_orders_per_day'         => [ 'đơn quảng cáo mỗi ngày', '' ],
		'spent_per_day'              => [ 'tiêu mỗi ngày', '₫' ],
		'days'                       => [ 'số ngày', '' ],
		'budget_min'                 => [ 'ngân sách thấp nhất mỗi chiến dịch', '₫' ],
		'budget_max'                 => [ 'ngân sách cao nhất mỗi chiến dịch', '₫' ],
		'day_cap'                    => [ 'trần chi mỗi ngày', '₫' ],
		'month_cap'                  => [ 'trần chi mỗi tháng', '₫' ],
		'profit_unknown'             => [ 'chưa tính được lãi vì', '' ],
		'low'                        => [ 'mức thấp', '' ],
		'mid'                        => [ 'mức vừa', '' ],
		'high'                       => [ 'mức cao', '' ],
		'min'                        => [ 'thấp nhất', '₫' ],
		'suggested'                  => [ 'nên dùng', '₫' ],
		'max'                        => [ 'cao nhất', '₫' ],
		'accounts'                   => [ 'số tài khoản', '' ],
		'bursts'                     => [ 'số lần đặt dồn trong vài phút', '' ],
		'cod'                        => [ 'số đơn COD', '' ],
		'days_with_spend'            => [ 'số ngày có tiêu tiền', '' ],
		'weeks_run'                  => [ 'số tuần đã chạy', '' ],
		'revenue'                    => [ 'giá trị', '₫' ],
		'reason'                     => [ 'lý do', '' ],
		'kept_share'                 => [ 'phần tiền đơn không bị hủy', '' ],
		'kept_share_by_orders'       => [ 'phần số đơn không bị hủy', '' ],
		'paid_out_share'             => [ 'phần Shopee trả về trên giá bán', '' ],
		'break_even_roas_at_least'   => [ 'ROAS hòa vốn thấp nhất có thể (kể cả giá vốn bằng 0)', '' ],
		'goods_share'                => [ 'phần giá vốn trên giá bán', '' ],
		'packing_share'              => [ 'phần đóng gói trên giá bán', '' ],
		'margin'                     => [ 'phần lãi trên giá bán', '' ],
		'ads_tax_percent'            => [ 'thuế GTGT trên tiền nạp quảng cáo', '%' ],
		'loses_without_ads'          => [ 'lỗ kể cả không quảng cáo', '' ],
		'auto_raise_on_sale_days'    => [ 'Shopee tự tăng ngân sách ngày sale', '' ],
		'auto_top_up'                => [ 'tự nạp tiền', '' ],
		'shop_wide_gmv_max'          => [ 'GMV Max toàn shop', '' ],
		'first_day'                  => [ 'ngày đầu chạy', '' ],
		'last_day'                   => [ 'ngày cuối có số', '' ],
		'learning_days'              => [ 'số ngày học của Shopee', '' ],
		'max_change_percent'         => [ 'mức đổi tối đa mỗi lần (%)', '' ],
		'likes'                      => [ 'lượt thích', '' ],
		'item_count'                 => [ 'số sản phẩm', '' ],
		'status'                     => [ 'trạng thái', '' ],
		'images'                     => [ 'số ảnh', '' ],
		'has_video'                  => [ 'có video', '' ],
		'title_length'               => [ 'độ dài tên (ký tự)', '' ],
		'description_length'         => [ 'độ dài mô tả (ký tự)', '' ],
		'conversion'                 => [ 'tỷ lệ mua trên lượt xem', '%' ],
		'shop_conversion'            => [ 'tỷ lệ mua trung bình của shop', '%' ],
		'price_median'               => [ 'giá giữa của đối thủ', '₫' ],
		'attributes'                 => [ 'số thuộc tính', '' ],
		'day'                        => [ 'ngày', '' ],
		'from'                       => [ 'từ ngày', '' ],
		'start_date'                 => [ 'ngày bắt đầu', '' ],
		'end_date'                   => [ 'ngày kết thúc', '' ],
		'to'                         => [ 'đến ngày', '' ],
		'units'                      => [ 'số món', '' ],
		'median'                     => [ 'giá ở giữa', '₫' ],
		'count'                      => [ 'số giá tìm được', '' ],
		'data'                       => [ 'số liệu', '' ],
		'basis'                      => [ 'kỳ dùng để kết luận', '' ],
		'result'                     => [ 'kết luận', '' ],
		'result_text'                => [ 'kết luận', '' ],
		'error_percent'              => [ 'sai số của ROAS', '%' ],
		'back_per_100'               => [ 'thu về trên mỗi 100 ₫ quảng cáo (dưới 100 là lỗ)', '₫' ],
		'cost_per_order_allowed'     => [ 'tiền quảng cáo tối đa cho một đơn để không lỗ', '₫' ],
		'cost_per_click'             => [ 'tiền mỗi lượt bấm', '₫' ],
		'cost_per_click_allowed'     => [ 'tiền tối đa mỗi lượt bấm để không lỗ', '₫' ],
		'order_rate_needed'          => [ 'tỷ lệ mua cần có để hòa vốn', '%' ],
		'budget_used_percent'        => [ 'phần ngân sách tiêu được tuần qua', '%' ],
		'same_product_percent'       => [ 'phần doanh số là của chính món này', '%' ],
		'cancel_percent'             => [ 'phần tiền đơn bị hủy', '%' ],
		'roas_safe'                  => [ 'ROAS mục tiêu an toàn', '' ],
		'roas_next'                  => [ 'ROAS mục tiêu nên đặt lần này', '' ],
		'budget_next'                => [ 'ngân sách nên đặt lần này', '₫' ],
		'target_low'                 => [ 'ROAS mục tiêu thấp hơn mức hòa vốn', '' ],
		'target_text'                => [ 'ROAS mục tiêu', '' ],
		'likely_loss'                => [ 'nghiêng về lỗ', '' ],
		'hold'                       => [ 'chưa thêm tiền vì', '' ],
		'unfit'                      => [ 'chưa quảng cáo được vì', '' ],
		'burnt'                      => [ 'tạm dừng khi đã tới mốc dừng khẩn', '' ],
		'weak_point'                 => [ 'chỗ yếu nhất', '' ],
		'trend'                      => [ 'chiều hướng', '' ],
		'ads_order_value'            => [ 'giá trị một đơn từ quảng cáo', '₫' ],
		'price_sold'                 => [ 'giá bán thực tế trung bình', '₫' ],
		'price_now'                  => [ 'giá đang bán của các phân loại đã bán được', '₫' ],
		'days_on_shopee'             => [ 'số ngày đã đăng trên Shopee', '' ],
		'room_per_day'               => [ 'còn được thêm ngân sách mỗi ngày', '₫' ],
		'shopee_budget_min'          => [ 'ngân sách thấp nhất Shopee nhận', '₫' ],
		'can'                        => [ 'plugin xét', '' ],
		'roas_break_even'            => [ 'ROAS hòa vốn', '' ],
		'roas_suggest'               => [ 'ROAS mục tiêu nên đặt', '' ],
		'budget_suggest'             => [ 'ngân sách nên đặt mỗi ngày', '₫' ],
		'stop_spend'                 => [ 'tiêu tới mức này mà chưa có đơn thì dừng', '₫' ],
		'stop_from'                  => [ 'mốc dừng khẩn tính từ ngày', '' ],
		'stop_spent'                 => [ 'đã tiêu từ ngày đó mà chưa có đơn', '₫' ],
		'stop_hit'                   => [ 'đã tới mốc dừng khẩn', '' ],
		'stop_cancelled'             => [ 'đơn từ ngày đó đều bị hủy nên không tính', '' ],
		'cancelled_orders'           => [ 'đơn Shopee ghi nhưng đã bị hủy', '' ],
		'cancelled_sales'            => [ 'doanh số của các đơn đều bị hủy', '₫' ],
		'cancelled'                  => [ 'đơn đều bị hủy nên không tính', '' ],
		'cost_by_list_price'         => [ 'giá vốn so theo giá đang bán', '' ],
		'test_cost'                  => [ 'tiền chạy thử 14 ngày', '₫' ],
		'orders_needed'              => [ 'số đơn cần có sau 14 ngày để hòa vốn', '' ],
		'roas_expected'              => [ 'ROAS dự kiến', '' ],
		'expected_from'              => [ 'dự kiến theo', '' ],
		'searches'                   => [ 'lượt tìm trên Shopee 30 ngày', '' ],
		'quality'                    => [ 'điểm hợp với sản phẩm', '' ],
		'bid'                        => [ 'giá thầu Shopee gợi ý', '₫' ],
		'common'                     => [ 'giá phổ biến', '₫' ],
		'shop_percent'               => [ 'giá shop so với giá phổ biến', '%' ],
		'ad_type'                    => [ 'loại quảng cáo', '' ],
		'ads_only_from'              => [ 'tháng này chỉ có số quảng cáo từ ngày', '' ],
		'best_options'               => [ 'phân loại bán chạy trong 365 ngày', '' ],
		'bidding'                    => [ 'cách đặt giá', '' ],
		'by'                         => [ 'người hủy', '' ],
		'by_shopee'                  => [ 'do Shopee tổ chức', '' ],
		'campaign_id'                => [ 'chiến dịch', '' ],
		'campaigns'                  => [ 'chiến dịch', '' ],
		'closed_to'                  => [ 'Shopee đã chốt số tới ngày', '' ],
		'confidence'                 => [ 'độ tin cậy', '' ],
		'date'                       => [ 'ngày lập hồ sơ', '' ],
		'decision'                   => [ 'quyết định', '' ],
		'action'                     => [ 'loại đề xuất', '' ],
		'title'                      => [ 'việc', '' ],
		'final'                      => [ 'Shopee đã chốt số', '' ],
		'flagship'                   => [ 'là sản phẩm chủ lực', '' ],
		'from_file'                  => [ 'số lấy từ tệp chủ shop nhập', '' ],
		'item_id'                    => [ 'sản phẩm', '' ],
		'items'                      => [ 'sản phẩm', '' ],
		'product'                    => [ 'sản phẩm', '' ],
		'products'                   => [ 'số sản phẩm', '' ],
		'kind'                       => [ 'loại hàng', '' ],
		'line'                       => [ 'dòng hàng', '' ],
		'learning'                   => [ 'Shopee đang học', '' ],
		'same_settings'              => [ 'chạy lại với đúng cài đặt cũ', '' ],
		'name'                       => [ 'tên', '' ],
		'old'                        => [ 'trước khi đổi', '' ],
		'new'                        => [ 'sau khi đổi', '' ],
		'what'                       => [ 'đã đổi', '' ],
		'on_sale'                    => [ 'còn đăng bán', '' ],
		'listing_state'              => [ 'tình trạng bài đăng', '' ],
		'placement'                  => [ 'vị trí hiện quảng cáo', '' ],
		'shopee_tags'                => [ 'nhãn Shopee gắn', '' ],
		'state'                      => [ 'tình trạng', '' ],
		'fits'                       => [ 'hợp với', '' ],
		'started'                    => [ 'đổi lúc bắt đầu', '' ],
		'week'                       => [ 'tuần từ', '' ],
		'promotions'                 => [ 'khuyến mãi', '' ],
		'problems'                   => [ 'trang bán còn thiếu', '' ],
		'description_start'          => [ 'đoạn đầu của mô tả', '' ],
		'word'                       => [ 'từ khóa', '' ],
		'not_in_title'               => [ 'từ khóa chưa có trong tên', '' ],
		'reasons'                    => [ 'plugin xét, vì', '' ],
		'missing'                    => [ 'còn thiếu', '' ],
		'signals'                    => [ 'so với trung bình của shop', '' ],
		'verdicts'                   => [ 'nhận định được chọn', '' ],
		'review_from'                => [ 'ngày sớm nhất có đủ số để xem lại', '' ],
		'roas_is_floor'              => [ 'mức hòa vốn mới là mức thấp nhất, vì chưa có giá vốn', '' ],
		'roas_min'                   => [ 'ROAS mục tiêu thấp nhất chủ shop cho đặt', '' ],
		'roas_max'                   => [ 'ROAS mục tiêu cao nhất chủ shop cho đặt', '' ],
		'test_days'                  => [ 'số ngày chạy thử', '' ],
		'compare'                    => [ 'so với món tương tự', '' ],
		'rivals'                     => [ 'shop khác đang làm', '' ],
		'buyers'                     => [ 'người mua món này', '' ],
		'words'                      => [ 'từ người mua dùng khi tìm', '' ],
		'now'                        => [ 'năm nay', '' ],
		'next_year'                  => [ 'năm sau', '' ],
		'buy'                        => [ 'người ta hay mua', '' ],
		'start'                      => [ 'nên bắt đầu', '' ],
		'who'                        => [ 'nhóm khách', '' ],
		'why'                        => [ 'mua vì', '' ],
		'worry'                      => [ 'lo điều gì', '' ],
		'look'                       => [ 'xem gì trước khi mua', '' ],
		'shop'                       => [ 'giá của shop', '₫' ],
		'doubt'                      => [ 'giá này chưa chắc, vì', '' ],
		'conflicts'                  => [ 'nguồn nói khác nhau', '' ],
		'unknown'                    => [ 'chưa tìm thấy trên web', '' ],
		'kept'                       => [ 'số ý có nguồn', '' ],
		'dropped'                    => [ 'số ý bị bỏ vì thiếu nguồn', '' ],
		'searched'                   => [ 'ngày tra cứu', '' ],
		'provider'                   => [ 'công cụ tra cứu', '' ],
		'note'                       => [ 'ghi chú', '' ],
		'query'                      => [ 'câu tìm', '' ],
		'answer'                     => [ 'tóm tắt của công cụ tìm', '' ],
		'snippet'                    => [ 'đoạn trích', '' ],
		'published'                  => [ 'ngày đăng', '' ],
		'url'                        => [ 'địa chỉ', '' ],
		'n'                          => [ 'số thứ tự nguồn', '' ],
		'sources'                    => [ 'nguồn', '' ],
		'competitor_prices'          => [ 'giá đối thủ', '' ],
		'trends_now'                 => [ 'xu hướng năm nay', '' ],
		'trends_next_year'           => [ 'dự báo năm sau', '' ],
		'events'                     => [ 'các dịp sắp tới', '' ],
		'report'                     => [ 'báo cáo', '' ],
		'ads_rules'                  => [ 'quy định quảng cáo', '' ],
		'fees'                       => [ 'phí sàn và thuế', '' ],
		'news'                       => [ 'tin tức', '' ],
		'rule'                       => [ 'quy định', '' ],
		'for_shop'                   => [ 'với shop này', '' ],
		'means'                      => [ 'ảnh hưởng', '' ],
		'do'                         => [ 'nên làm', '' ],
		'official'                   => [ 'lấy từ trang chính thức', '' ],
	];

	/** Giá trị là khóa của plugin => chữ cho người đọc. */
	const WORDS = [
		'run'          => 'chạy được',
		'fix'          => 'sửa trước đã',
		'wait'         => 'chưa nên',
		'skip'         => 'không chạy',
		'running'      => 'đang chạy',
		'paused'       => 'đang tạm dừng',
		'ongoing'      => 'đang chạy',
		'ended'        => 'đã kết thúc',
		'closed'       => 'đã đóng',
		'deleted'      => 'đã xóa',
		'scheduled'    => 'chờ chạy',
		'upcoming'     => 'sắp tới',
		'buyer'        => 'người mua',
		'seller'       => 'shop',
		'system'       => 'hệ thống Shopee',
		'unknown'      => 'không rõ',
		'gmv_max_auto' => 'GMV Max, Shopee tự đặt',
		'gmv_max_roas' => 'GMV Max theo ROAS mục tiêu',
		'auto'         => 'tự động',
		'manual'       => 'đặt bằng tay',
		'search'       => 'tìm kiếm',
		'discovery'    => 'khám phá',
		'all'          => 'tìm kiếm và khám phá',
		'high'         => 'cao',
		'mid'          => 'vừa',
		'low'          => 'thấp',
		'pause'        => 'tạm dừng',
		'resume'       => 'bật lại',
		'budget'       => 'đổi ngân sách',
		'roas'         => 'đổi ROAS mục tiêu',
		'create'       => 'mở chiến dịch',
		'note'         => 'việc ngoài quảng cáo',
		'applied'      => 'đã áp dụng',
		'dismissed'    => 'đã bỏ qua',
		'done'         => 'đã tự làm',
		'undone'       => 'đã trả về số cũ',
		'failed'       => 'không áp dụng được',
		'more'         => 'thêm tiền',
		'keep'         => 'giữ nguyên',
		'stop'         => 'tạm dừng',
		'again'        => 'bật lại',
		'off'          => 'để nghỉ',
		'best selling' => 'bán chạy',
		'best ROI'     => 'dễ có lãi',
		'top search'   => 'được tìm nhiều',
	];

	/** Số ngày của các kỳ số liệu: không phải con số AI tự bịa. */
	const PERIODS = [ 45, 60, 90, 120, 180, 365 ];

	/** Số nhỏ hơn chừng này thường là số ngày, số bước, không phải số liệu. */
	const SMALL = 31;

	/** Lệch chừng này phần vẫn coi là cùng một số đã làm tròn. */
	const CLOSE = 0.02;

	/**
	 * A value in the dossier.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @param string              $path    "campaigns.123.d28.roas".
	 * @return int|float|string|bool|null null = there is none.
	 */
	public static function at( array $dossier, string $path ) {
		$at = $dossier;
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $at ) || ! array_key_exists( $key, $at ) ) {
				return null;
			}
			$at = $at[ $key ];
		}
		return is_scalar( $at ) ? $at : null;
	}

	/**
	 * Look up what an advice points at; what does not exist is left out.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @param mixed               $paths   List of paths from the AI.
	 * @param int[]               $own     Campaign and product the advice is about: their names need no repeating.
	 * @return array<int,array{path:string,text:string}>
	 */
	public static function collect( array $dossier, $paths, array $own = [] ): array {
		$out = [];
		foreach ( is_array( $paths ) ? $paths : [] as $path ) {
			$path = is_array( $path ) ? ( $path['path'] ?? '' ) : $path;
			$path = is_string( $path ) ? trim( $path ) : '';
			if ( '' === $path || strlen( $path ) > 200 || isset( $out[ $path ] ) || count( $out ) >= self::MAX || null === self::at( $dossier, $path ) ) {
				continue;
			}
			$out[ $path ] = [
				'path' => $path,
				'text' => self::explain( $dossier, $path, $own ),
			];
		}
		return array_values( $out );
	}

	/**
	 * "campaigns.123.d28.roas" → "Chiến dịch "Bông tai" · 28 ngày qua · ROAS: 0,59".
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @param int[]               $own     Campaigns and products whose names are left out.
	 */
	public static function explain( array $dossier, string $path, array $own = [] ): string {
		$keys  = explode( '.', $path );
		$last  = (string) array_pop( $keys );
		$item  = ctype_digit( $last ) && $keys; // Một mục trong danh sách: gọi bằng tên danh sách.
		$index = $item ? (int) $last : 0;
		$last  = $item ? (string) array_pop( $keys ) : $last;
		$value = self::at( $dossier, $path );
		$out   = [];
		$above = '';
		if ( $item && ctype_digit( $last ) && 'points' === end( $keys ) ) { // Lý do chấm điểm là cặp [ điểm, lý do ].
			array_pop( $keys );
			$last = 1 === $index ? 'why' : 'point';
		}
		foreach ( $keys as $i => $key ) {
			$here = implode( '.', array_slice( $keys, 0, $i + 1 ) );
			if ( ctype_digit( (string) $key ) && ! in_array( $above, [ 'campaigns', 'products', 'effect' ], true ) ) {
				$label = self::row_name( $dossier, $here );
				if ( '' !== $label ) {
					$out[] = $label;
				}
				$above = $key;
				continue;
			}
			if ( in_array( $above, [ 'campaigns', 'products', 'effect' ], true ) ) {
				if ( in_array( (int) $key, $own, true ) ) {
					$above = $key;
					continue;
				}
				// Dòng của "market.products" không có tên: lấy tên sản phẩm cùng mã.
				$name  = self::at( $dossier, $here . '.name' ) ?? self::at( $dossier, ( 'campaigns' === $above ? 'campaigns.' : 'products.' ) . $key . '.name' );
				$out[] = ( 'campaigns' === $above ? 'Chiến dịch' : 'Sản phẩm' ) . ( null !== $name && '' !== (string) $name ? ' "' . mb_strimwidth( (string) $name, 0, 60, '…' ) . '"' : '' );
			} elseif ( ! in_array( $key, self::SILENT, true ) ) {
				$out[] = in_array( $above, self::FREE, true ) ? ( 'trends' === $above ? self::PLACES[ $key ] ?? $key : self::date( $key ) ) : self::PLACES[ $key ] ?? self::NAMES[ $key ][0] ?? self::date( $key );
			}
			$above = $key;
		}
		[ $name, $unit ] = self::label( $last, $keys );
		if ( 'what' === $last && is_string( $value ) && isset( self::NAMES[ $value ] ) ) {
			$text = self::NAMES[ $value ][0];
		} elseif ( is_numeric( $value ) && in_array( $last, [ 'campaigns', 'campaign_id', 'items', 'item_id' ], true ) ) {
			$text = '"' . mb_strimwidth( (string) ( self::at( $dossier, ( 0 === strpos( $last, 'campaign' ) ? 'campaigns.' : 'products.' ) . $value . '.name' ) ?? $value ), 0, 60, '…' ) . '"';
		} elseif ( in_array( $last, [ 'old', 'new' ], true ) && 'budget' === self::at( $dossier, implode( '.', $keys ) . '.what' ) ) {
			$text = self::show( $value, '₫' );
		} else {
			$text = self::show( $value, $unit );
		}
		$text = implode( ' · ', array_merge( $out, [ $name . ': ' . $text ] ) );
		return mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	/**
	 * Name and unit of a number.
	 *
	 * @param string[] $above Keys above it.
	 * @return array{0:string,1:string}
	 */
	private static function label( string $key, array $above ): array {
		if ( 'point' === $key ) {
			return [ 'cộng trừ điểm', '' ];
		}
		if ( 'why' === $key && in_array( 'fit', $above, true ) ) {
			return [ 'lý do chấm điểm', '' ];
		}
		if ( 'by' === $key && in_array( 'research', $above, true ) ) {
			return [ 'người viết', '' ];
		}
		if ( in_array( $key, [ 'low', 'high' ], true ) && in_array( 'price', $above, true ) ) {
			return [ self::NAMES[ $key ][0], '₫' ]; // Giá món tương tự, không phải ROAS.
		}
		$ads = (bool) array_intersect( $above, self::AD_PERIODS );
		return ( $ads ? null : self::PLAIN_NAMES[ $key ] ?? null ) ?? self::NAMES[ $key ] ?? [ self::PLACES[ $key ] ?? str_replace( '_', ' ', $key ), '' ];
	}

	/**
	 * What to call a row of a list: by what it says, not by its number.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 * @param string              $path    Path of the row.
	 * @return string '' = nothing to call it by.
	 */
	private static function row_name( array $dossier, string $path ): string {
		$day  = self::at( $dossier, $path . '.day' );
		$what = self::at( $dossier, $path . '.what' );
		if ( is_string( $what ) && is_string( $day ) ) {
			return ( self::NAMES[ $what ][0] ?? $what ) . ', ngày ' . self::date( $day );
		}
		foreach ( self::ROW_NAMES as $key ) {
			$value = self::at( $dossier, $path . '.' . $key );
			if ( null !== $value && '' !== (string) $value ) {
				return ( 'reason' === $key ? 'lý do ' : '' ) . '"' . mb_strimwidth( self::date( (string) $value ), 0, 60, '…' ) . '"' . ( 'title' === $key && is_string( $day ) ? ', ngày ' . self::date( $day ) : '' );
			}
		}
		return '';
	}

	/** Has this key of the dossier a name for the reader? */
	public static function is_named( string $key ): bool {
		return ctype_digit( $key ) || isset( self::NAMES[ $key ] ) || isset( self::PLACES[ $key ] ) || in_array( $key, self::SILENT, true );
	}

	/**
	 * @param int|float|string|bool|null $value Value.
	 */
	public static function show( $value, string $unit = '' ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'có' : 'không';
		}
		if ( null === $value ) {
			return '—';
		}
		if ( is_string( $value ) ) {
			return self::WORDS[ $value ] ?? self::date( $value );
		}
		if ( '%' === $unit && round( $value, 2 ) === round( $value, 1 ) ) {
			return Money::number( $value, floor( (float) $value ) === (float) $value ? 0 : 1 ) . '%'; // "27,4%", không phải "27,40%".
		}
		return Money::number( $value ) . ( '₫' === $unit ? ' ₫' : $unit );
	}

	/**
	 * "2027-02-06" → "06/02/2027", "2026-11" → "11/2026"; anything else as it is.
	 */
	public static function date( string $text ): string {
		if ( 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $text, $m ) ) {
			return $m[3] . '/' . $m[2] . '/' . $m[1];
		}
		if ( 1 === preg_match( '/^(\d{4})-(\d{2})$/D', $text, $m ) ) {
			return $m[2] . '/' . $m[1];
		}
		return $text;
	}

	/**
	 * Numbers in a text that are nowhere in the data.
	 *
	 * @param array<string,mixed>  $dossier AdsDossier::build().
	 * @param array<int,int|float> $more    Other numbers the text may use, such as the new budget.
	 * @return string[] As they are written.
	 */
	public static function unknown_numbers( string $text, array $dossier, array $more = [] ): array {
		$known = $more;
		array_walk_recursive(
			$dossier,
			static function ( $value ) use ( &$known ): void {
				if ( is_int( $value ) || is_float( $value ) ) {
					$known[] = $value;
				}
			}
		);
		$known = array_values( array_unique( array_map( 'abs', array_map( 'floatval', $known ) ) ) );
		sort( $known );
		$text = (string) preg_replace( '#\d{1,4}[/-]\d{1,2}(?:[/-]\d{1,4})?|\b\d{1,2}\.\d{1,2}\b(?=\s*(?:\d|[,.;)]|$))#u', ' ', $text ); // Ngày tháng, "12.12".
		$out  = [];
		$text = (string) preg_replace( '/(?<![\d.,])\d{1,3}\s?%/u', ' ', $text ); // Phần trăm tròn thường là AI tự tính từ hai số có thật.
		preg_match_all( '/(\d[\d.,]*\d|\d)\s*(triệu|tr\b|nghìn|ngàn|k\b)?/iu', $text, $found, PREG_SET_ORDER );
		foreach ( $found as $m ) {
			$value = AdsImport::number( $m[1] );
			$scale = mb_strtolower( $m[2] ?? '' );
			$value = in_array( $scale, [ 'triệu', 'tr' ], true ) ? (float) str_replace( ',', '.', $m[1] ) * 1000000 : ( '' !== $scale ? $value * 1000 : $value );
			$whole = floor( $value ) === $value;
			if ( ( $whole && $value <= self::SMALL ) || ( $whole && '' === $scale && ( ( $value >= 2020 && $value <= 2040 ) || in_array( (int) $value, self::PERIODS, true ) ) ) || self::near( $known, $value ) ) {
				continue;
			}
			$out[] = trim( $m[0] );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param float[] $known Sorted.
	 */
	private static function near( array $known, float $value ): bool {
		$low  = 0;
		$high = count( $known ) - 1;
		while ( $low < $high ) {
			$middle = intdiv( $low + $high, 2 );
			if ( $known[ $middle ] < $value ) {
				$low = $middle + 1;
			} else {
				$high = $middle;
			}
		}
		foreach ( [ $low - 1, $low ] as $i ) {
			if ( isset( $known[ $i ] ) && abs( $known[ $i ] - $value ) <= max( 0.05, self::CLOSE * $value ) ) {
				return true;
			}
		}
		return false;
	}
}
