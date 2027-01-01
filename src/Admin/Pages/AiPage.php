<?php
/**
 * Connection to the shop's own AI gateway.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsMarket;
use Opalina\ShopeeSync\Ads\AdsResearch;
use Opalina\ShopeeSync\Ai\AiBudget;
use Opalina\ShopeeSync\Ai\AiCheck;
use Opalina\ShopeeSync\Ai\AiClient;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\AiPrompts;
use Opalina\ShopeeSync\Ai\TavilyKeys;
use Opalina\ShopeeSync\Ai\TavilyResearch;
use Opalina\ShopeeSync\Ai\WebTools;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AiPage extends BasePage {

	const SLUG = 'opl-shopee-ai';

	public function render(): void {
		$this->guard( Caps::MANAGE );
		Html::page_start( 'Shopee – Cấu hình AI' );
		$config = $this->plugin->ai();
		$ready  = $config->ready();
		$models = AiConfig::models();
		$in_cfg = AiConfig::key_in_config();
		$stored = '' !== $config->key();

		Html::form_start( 'opl_shopee_ai_settings' );
		echo '<div class="opl-card' . ( $ready ? ' opl-card--active' : '' ) . '"><h2>Kết nối AI ' . wp_kses_post( Html::badge( $ready ? 'Đang bật' : 'Chưa dùng được', $ready ? 'ok' : 'muted' ) ) . '</h2>';
		echo '<button type="submit" name="save" value="1" class="screen-reader-text" tabindex="-1">Lưu</button>'; // Bấm Enter trong ô nhập thì chỉ lưu, không trúng nút Xóa khóa.
		echo '<table class="form-table"><tbody>';
		echo '<tr><th scope="row">Dùng AI</th><td><label><input type="checkbox" name="ai_enabled" value="1"' . checked( $config->enabled(), true, false ) . '> Bật các nút AI ở trang Ghép 2 sàn</label></td></tr>';
		echo '<tr><th scope="row"><label for="opl-ai-url">Địa chỉ</label></th><td><input type="url" class="regular-text code" id="opl-ai-url" name="ai_url" value="' . esc_attr( $config->url() ) . '"><p class="description">Cổng kiểu OpenAI, kết thúc bằng <code>/v1</code>. Mặc định là 9Router của shop. Địa chỉ ngoài Internet phải là https.</p></td></tr>';
		echo '<tr><th scope="row">Mạng LAN</th><td><label><input type="checkbox" name="ai_lan" value="1"' . checked( $config->lan_allowed(), true, false ) . '> Cho phép gọi trong mạng LAN bằng http hoặc https</label><p class="description">Dùng khi website và cổng AI cùng máy chủ hoặc cùng mạng, ví dụ <code>http://192.168.1.201:20128/v1</code>: nhanh hơn và không đi ra Internet. Chỉ nhận IP nội bộ (192.168.x.x, 10.x.x.x, 172.16–31.x.x, 127.x.x.x) và tên máy nội bộ. Với https trong LAN, plugin chấp nhận chứng chỉ tự ký.</p></td></tr>';
		echo '<tr><th scope="row"><label for="opl-ai-key">Khóa API</label></th><td>';
		if ( $in_cfg ) {
			echo '<p>Đang dùng khóa khai báo trong <code>wp-config.php</code> (<code>OPL_SHOPEE_AI_KEY</code>).</p>';
		} else {
			echo '<input type="password" class="regular-text code" id="opl-ai-key" name="ai_key" autocomplete="new-password" placeholder="' . esc_attr( $stored ? 'Đã lưu, để trống nếu không đổi' : 'Dán khóa vào đây' ) . '">';
			echo '<p class="description">9Router: mở trang quản lý 9Router → API keys → tạo khóa, dán vào đây. Khóa được mã hóa khi lưu và không hiện lại. Đổi địa chỉ (kể cả giữa tên miền và IP LAN) thì phải nhập lại khóa. Cổng trong LAN không đòi khóa thì để trống.</p>';
		}
		echo '</td></tr><tr><th scope="row"><label for="opl-ai-model">Model</label></th><td><input type="text" class="regular-text code" id="opl-ai-model" name="ai_model" list="opl-ai-models" value="' . esc_attr( $config->model() ) . '"><datalist id="opl-ai-models">';
		foreach ( $models as $model => $limits ) {
			echo '<option value="' . esc_attr( (string) $model ) . '">' . esc_html( $limits['context'] > 0 ? 'context ' . AiBudget::short( $limits['context'] ) : '' ) . '</option>';
		}
		echo '</datalist> ' . self::shortcut( AiCheck::TEXT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcut() tự mã hóa.
		echo '<p class="description">Viết bài, rà soát, phân tích quảng cáo và xem ảnh. ' . ( $models ? 'Bấm vào ô để chọn trong ' . count( $models ) . ' model của cổng. Nên chọn model viết tiếng Việt tốt.' : 'Nhập khóa rồi test phần Kết nối để tải danh sách model.' ) . '</p></td></tr>';
		self::limits( $config, $models[ $config->model() ] ?? null );
		self::image_rows( $config );
		$this->web_rows( $config );
		echo '</tbody></table><p>';
		submit_button( 'Lưu', 'primary', 'save', false );
		if ( $stored && ! $in_cfg ) {
			echo ' ';
			submit_button( 'Xóa khóa', 'delete', 'forget', false, [ 'onclick' => "return confirm('Xóa khóa AI đã lưu và tắt AI?');" ] );
		}
		echo '</p></div>';
		self::tests();
		echo '</form>';

		self::prompts();
		echo '<div class="opl-card"><h2>An toàn dữ liệu</h2>';
		echo '<p>AI viết chữ và đề xuất SKU. Giá, tồn kho và ảnh luôn lấy từ dữ liệu thật. SKU đề xuất được kiểm tra trùng, và mọi bài AI viết đều dừng ở bản nháp để người duyệt. Plugin chỉ gửi nội dung sản phẩm, <strong>không gửi đơn hàng hay thông tin người mua</strong>.</p>';
		echo '<p class="opl-muted">Hermes agent cũng dùng được nếu mở API server: điền địa chỉ, khóa và model <code>hermes-agent</code> vào ô trên. Với việc viết bài, 9Router phù hợp hơn vì gọi thẳng model, nhanh và không kèm công cụ điều khiển máy.</p></div>';
		Html::page_end();
	}

	/** Button next to a field: runs its test below and goes there. */
	private static function shortcut( string $part ): string {
		return '<button type="button" class="button button-small opl-ai" data-opl-ai-go="' . esc_attr( $part ) . '" aria-label="' . esc_attr( 'Test ' . AiCheck::PARTS[ $part ][0] ) . '">Test</button>';
	}

	/** The model that makes pictures, and how much detail it is asked for. */
	private static function image_rows( AiConfig $config ): void {
		echo '<tr><th scope="row"><label for="opl-ai-image-model">Model vẽ ảnh</label></th><td><input type="text" class="regular-text code" id="opl-ai-image-model" name="ai_image_model" list="opl-ai-image-models" value="' . esc_attr( $config->image_model() ) . '"><datalist id="opl-ai-image-models">';
		$names = array_unique( array_merge( [ AiConfig::IMAGE_MODEL ], AiConfig::image_models() ) );
		foreach ( $names as $name ) {
			echo '<option value="' . esc_attr( $name ) . '"></option>';
		}
		echo '</datalist> ' . self::shortcut( AiCheck::IMAGE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcut() tự mã hóa.
		echo '<p class="description">Dùng ở Shopee Sync → Ghép 2 sàn → tab Trang trí → AI dựng bộ ảnh, chung địa chỉ và khóa với model ở trên. Nên dùng <code>' . esc_html( AiConfig::IMAGE_MODEL ) . '</code>: bản nhiều chi tiết nhất của GPT Image 2.6, giữ món hàng ổn định hơn giữa các góc. Bản Flare nhỏ hơn, nhanh hơn.</p></td></tr>';
		echo '<tr><th scope="row"><label for="opl-ai-image-quality">Chất lượng ảnh</label></th><td><select id="opl-ai-image-quality" name="ai_image_quality">';
		foreach ( AiConfig::QUALITIES as $value => $name ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $config->image_quality(), $value, false ) . '>' . esc_html( $name . ' (' . $value . ')' . ( AiConfig::QUALITY === $value ? ' – nên dùng' : '' ) . ' – chờ tối đa ' . round( AiClient::DRAWING[ $value ] / 60 ) . ' phút' ) . '</option>';
		}
		echo '</select><p class="description">Model nối bằng tài khoản ChatGPT (tên bắt đầu bằng cx/) hiện tự chọn mức, không theo ô này. Để Cao: 9Router gọi thẳng cổng ảnh của model. Rất cao và Tối đa phải đi vòng qua một model chữ. Nút Test cho biết mức đã chọn có tác dụng hay không. Đổi model hoặc chất lượng thì phải vẽ thử lại một món đã duyệt.</p></td></tr>';
	}

	/** One test for each thing the AI does, alone or in a group. They use the values on the page, saved or not. */
	private static function tests(): void {
		echo '<div class="opl-card" id="opl-ai-tests"><h2>Kiểm tra</h2><p>Test phần nào thì chỉ phần đó chạy, với các giá trị đang điền trên trang, chưa cần lưu. Lưu không tự chạy test.</p>';
		foreach ( AiCheck::GROUPS as $group => [ $title, $parts ] ) {
			echo '<section class="opl-ai-group"><h3>' . esc_html( $title ) . ' <button type="button" class="button button-small" data-opl-ai-group="' . esc_attr( implode( ',', $parts ) ) . '">Test cả nhóm</button></h3>';
			foreach ( $parts as $part ) {
				[ $name, $note ] = AiCheck::PARTS[ $part ];
				$last            = AiCheck::last( $part );
				echo '<div class="opl-ai-part" data-opl-ai-part="' . esc_attr( $part ) . '"' . ( $last['pending'] ? ' data-opl-ai-pending' : '' ) . '><div class="opl-ai-part__head"><button type="button" class="button opl-ai" data-opl-ai-run aria-label="' . esc_attr( 'Test ' . $name ) . '">Test</button><div><strong>' . esc_html( $name ) . '</strong><br><span class="opl-muted">' . esc_html( $note ) . '</span></div></div>';
				echo '<div class="opl-ai-result" role="status"' . ( $last['rows'] ? '' : ' hidden' ) . '>';
				if ( $last['rows'] ) {
					echo '<div class="opl-ai-result__when">Lần test gần nhất: ' . esc_html( Time::format( $last['at'], 'H:i d/m/Y' ) ) . '</div>';
				}
				foreach ( $last['rows'] as $row ) {
					echo '<div class="opl-ai-result__row is-' . esc_attr( $row['tone'] ) . '"><strong>' . esc_html( $row['label'] ) . '</strong>' . esc_html( $row['text'] ) . '</div>';
				}
				if ( '' !== $last['picture'] ) {
					echo '<img class="opl-ai-result__picture" alt="Ảnh model vừa vẽ thử" src="data:image/jpeg;base64,' . esc_attr( $last['picture'] ) . '">';
				}
				echo '</div></div>';
			}
			echo '</section>';
		}
		echo '</div>';
	}

	/**
	 * Market search through 9Router, and the research of each week through Tavily.
	 */
	private function web_rows( AiConfig $config ): void {
		$search = AdsMarket::provider( $this->plugin->settings()->get( 'ai_search' ) );
		$tools  = WebTools::known( $config, time(), true );
		$names  = $tools && '' === $tools['error'] ? $tools['search'] : [];
		echo '<tr><th scope="row"><label for="opl-ai-search">Tra cứu thị trường</label></th><td><input type="text" class="regular-text code" id="opl-ai-search" name="ai_search" list="opl-ai-searches" value="' . esc_attr( $search ) . '" placeholder="Để trống là tắt"><datalist id="opl-ai-searches">';
		foreach ( $names ? array_combine( $names, $names ) : array_diff_key( AdsMarket::PROVIDERS, [ '' => '' ] ) as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '">' . esc_html( (string) $label ) . '</option>';
		}
		echo '</datalist> ' . self::shortcut( AiCheck::SEARCH ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcut() tự mã hóa.
		if ( ! $tools ) {
			$seen = 'Chưa dò được công cụ của 9Router: bấm Test ở bên cạnh.';
		} elseif ( '' !== $tools['error'] ) {
			$seen = 'Không dò được công cụ của 9Router (' . $tools['error'] . ').';
		} else {
			$seen = ( $names ? '9Router đang có công cụ tìm kiếm: ' . implode( ', ', $names ) : '9Router chưa bật công cụ tìm kiếm nào' ) . ( $tools['fetch'] ? '; công cụ đọc trang: ' . implode( ', ', $tools['fetch'] ) : '' ) . ' (dò lúc ' . Time::format( $tools['at'], 'H:i d/m/Y' ) . ').';
			if ( '' !== $search && ! in_array( $search, $names, true ) ) {
				$seen .= ' Công cụ "' . $search . '" chưa có trong 9Router nên câu tìm sẽ lỗi.';
			}
		}
		echo '<p class="description"><strong>' . esc_html( $seen ) . '</strong></p>';
		echo '<p class="description">Khi AI phân tích quảng cáo, plugin tìm trên web qua công cụ tìm kiếm của 9Router (<code>/v1/search</code>): giá các món tương tự trên Shopee và sàn khác, quy định quảng cáo và phí sàn mới, xu hướng trang sức năm nay và năm sau, các dịp sale và tặng quà sắp tới. Thêm công cụ ở trang quản lý 9Router → Media Providers → Web Fetch &amp; Search (Tavily có 1.000 credit miễn phí mỗi tháng), rồi chọn tên ở ô này, kể cả tên combo. Câu tìm chỉ có tên sản phẩm của shop và từ khóa thị trường, không có gì về đơn hàng hay người mua. Mỗi ngày tìm một lần, tối đa 13 câu, dùng lại cho cả agent.</p></td></tr>';

		$level  = $config->research();
		$in_cfg = AiConfig::tavily_in_config();
		$keys   = $config->tavily_ids();
		echo '<tr><th scope="row"><label for="opl-ai-research">Nghiên cứu nâng cao</label></th><td><select id="opl-ai-research" name="ai_research">';
		foreach ( TavilyResearch::LEVELS as $value => $label ) {
			$cost = TavilyResearch::CREDITS[ $value ] ?? null;
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $level, $value, false ) . '>' . esc_html( $label . ( $cost ? ' – ' . $cost[0] . '–' . $cost[1] . ' credit mỗi lần' : '' ) ) . '</option>';
		}
		echo '</select><p class="description">Tìm kiếm chỉ lấy vài đoạn trích. Nghiên cứu nâng cao gửi Tavily Research một câu hỏi: Tavily tự tìm, đọc nhiều trang rồi viết báo cáo có nguồn, và AI đọc báo cáo cùng hồ sơ quảng cáo. 9Router chưa có phần này nên plugin gọi thẳng <code>api.tavily.com</code>. Mức pro đọc rộng hơn, chậm hơn, tốn credit hơn mức mini. Câu hỏi chỉ có tên sản phẩm, dòng hàng, giá đang bán, các dịp và quy định của Shopee; không có tên shop, đơn hàng hay người mua.</p>';
		$this->pace( $config, $level, $keys );

		echo '<h4 class="opl-tavily__title">Khóa Tavily ' . self::shortcut( AiCheck::TAVILY ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcut() tự mã hóa.
		if ( $in_cfg ) {
			echo '<p>Đang dùng ' . count( $keys ) . ' khóa Tavily khai báo trong <code>wp-config.php</code> (<code>OPL_SHOPEE_TAVILY_KEY</code>, nhiều khóa cách nhau bằng dấu phẩy).</p>';
		}
		$this->tavily_keys( $config, $keys, ! $in_cfg );
		if ( ! $in_cfg ) {
			echo '<p><label for="opl-tavily-key">' . ( $keys ? 'Thêm khóa Tavily' : 'Khóa Tavily' ) . '</label><br><input type="password" class="regular-text code" id="opl-tavily-key" name="tavily_key" autocomplete="new-password" placeholder="tvly-…"></p>';
			echo '<p class="description">Lấy ở app.tavily.com → API Keys (bắt đầu bằng <code>tvly-</code>). Dán được nhiều khóa một lần, cách nhau bằng dấu phẩy hoặc dấu cách; tối đa ' . (int) TavilyKeys::MAX . ' khóa. Khóa được mã hóa khi lưu, không hiện lại (chỉ hiện 4 ký tự cuối để phân biệt) và chỉ được gửi tới api.tavily.com.</p>';
		}
		$mode = $config->tavily_rotate();
		echo '<fieldset class="opl-tavily__mode"><legend><strong>Khi có nhiều khóa</strong></legend>';
		foreach ( TavilyKeys::MODES as $value => $label ) {
			echo '<label><input type="radio" name="ai_tavily_rotate" value="' . esc_attr( $value ) . '"' . checked( $mode, $value, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		echo '</fieldset><p class="description">Cách nào cũng vậy: khóa nào Tavily từ chối (hết credit, gọi quá dày, khóa sai) thì plugin tự chuyển sang khóa kế tiếp ngay trong lần đó. Credit chỉ cộng dồn khi các khóa thuộc các tài khoản Tavily khác nhau: nhiều khóa của cùng một tài khoản dùng chung 1.000 credit của tài khoản đó.</p>';
		if ( $keys && ! $in_cfg ) {
			echo '<p>';
			submit_button( 'Xóa mọi khóa Tavily', 'delete', 'forget_tavily', false, [ 'onclick' => "return confirm('Xóa mọi khóa Tavily đã lưu và tắt nghiên cứu nâng cao?');" ] );
			echo '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * How many researches a week, what each asks, and what that takes of the credits.
	 *
	 * @param array<string,string> $keys Id => last four characters.
	 */
	private function pace( AiConfig $config, string $level, array $keys ): void {
		$times = $config->research_times();
		$state = AdsResearch::state( $this->plugin );
		echo '<p class="opl-tavily__pace"><label for="opl-ai-research-times"><strong>Số lần nghiên cứu mỗi tuần</strong></label><br><select id="opl-ai-research-times" name="ai_research_times">';
		foreach ( AdsResearch::PLANS as $value => $topics ) {
			$names = [];
			foreach ( $topics as $topic ) {
				$names[] = mb_strtolower( mb_substr( AdsResearch::TOPICS[ $topic ][0], 0, 1 ) ) . mb_substr( AdsResearch::TOPICS[ $topic ][0], 1 );
			}
			echo '<option value="' . (int) $value . '"' . selected( $times, $value, false ) . '>' . esc_html( $value . ' lần mỗi tuần: ' . implode( '; ', $names ) ) . '</option>';
		}
		echo '</select></p><p class="description">Chọn 2 hoặc 3 lần thì mỗi lần hỏi một chủ đề, thay phiên nhau, nên mỗi chủ đề được đọc kỹ hơn và không dồn dữ liệu vào một lúc. Hai lần luôn cách nhau: 3 lần mỗi tuần thì cách ít nhất ' . (int) AdsResearch::gap( 3 ) . ' ngày, 2 lần thì ' . (int) AdsResearch::gap( 2 ) . ' ngày; không bao giờ chạy hai ngày liền. Tới ngày thì lần phân tích quảng cáo kế tiếp sẽ nghiên cứu trước rồi mới phân tích. Chủ đề chính sách đọc ưu tiên trang của Shopee và cơ quan nhà nước.</p>';
		if ( '' === $level ) {
			return;
		}
		$total = TavilyKeys::total( array_keys( $keys ) );
		$lines = [];
		foreach ( array_keys( AdsResearch::PLANS ) as $value ) {
			$lines[] = $value . ' lần mỗi tuần khoảng ' . Money::number( AdsResearch::pace( $state, $level, $value )['month'] );
		}
		$pace = AdsResearch::pace( $state, $level, $times );
		$have = $total['known'] > 0 ? $total['limit'] : 0;
		echo '<p class="description"><strong>Credit mỗi tháng ở mức ' . esc_html( $level ) . ':</strong> ' . esc_html( implode( '; ', $lines ) . '. ' . ( $pace['known'] ? 'Tính theo các báo cáo gần đây của shop, trung bình ' . Money::number( $pace['each'] ) . ' credit một báo cáo.' : 'Chưa có báo cáo nào ở mức này nên tạm tính ' . Money::number( $pace['each'] ) . ' credit một báo cáo.' ) ) . '</p>';
		if ( $have > 0 && $pace['month'] > $have ) {
			echo '<p class="opl-bad">' . esc_html( 'Các khóa đang có cộng lại ' . Money::number( $have ) . ' credit mỗi tháng, chưa đủ cho ' . $times . ' lần mỗi tuần (cần khoảng ' . Money::number( $pace['month'] ) . '). Hết credit thì plugin dừng nghiên cứu tới tháng sau, phân tích vẫn chạy với báo cáo cũ. Thêm khóa của tài khoản Tavily khác, nâng gói Tavily, hoặc giảm số lần.' ) . '</p>';
		} elseif ( $have > 0 ) {
			echo '<p class="description">' . esc_html( 'Các khóa đang có cộng lại ' . Money::number( $have ) . ' credit mỗi tháng, đủ cho mức đang chọn.' ) . '</p>';
		}
	}

	/**
	 * The keys kept, with the credits Tavily last reported for each.
	 *
	 * @param array<string,string> $keys   Id => last four characters.
	 * @param bool                 $remove Show a button to remove each key.
	 */
	private function tavily_keys( AiConfig $config, array $keys, bool $remove ): void {
		if ( ! $keys ) {
			return;
		}
		$state = TavilyKeys::state();
		$ran   = AdsResearch::state( $this->plugin );
		echo '<table class="widefat striped opl-tavily"><thead><tr><th>Khóa</th><th>Credit tháng này</th><th>Lần gần nhất</th>' . ( $remove ? '<th></th>' : '' ) . '</tr></thead><tbody>';
		$i = 0;
		foreach ( $keys as $id => $tail ) {
			$usage = (array) ( $state['usage'][ $id ] ?? [] );
			$left  = TavilyKeys::left( $usage );
			$last  = AdsResearch::last_run( $ran, $id );
			$tags  = [];
			if ( count( $keys ) > 1 && ( $state['current'] ?? '' ) === $id ) {
				$tags[] = Html::badge( 'Đang dùng', 'info' );
			}
			if ( null !== $left && $left <= 0 ) {
				$tags[] = Html::badge( 'Hết credit', 'bad' );
			}
			echo '<tr><td><strong>Khóa ' . (int) ( ++$i ) . '</strong> <code>' . esc_html( $tail ) . '</code> ' . wp_kses_post( implode( ' ', $tags ) ) . '</td><td>';
			if ( null !== $left ) {
				echo esc_html( 'Đã dùng ' . Money::number( (int) $usage['used'] ) . '/' . Money::number( (int) $usage['limit'] ) . ', còn ' . Money::number( $left ) . ( '' !== (string) ( $usage['plan'] ?? '' ) ? ' · gói ' . $usage['plan'] : '' ) );
				echo '<br><span class="opl-muted">' . esc_html( 'Tavily báo lúc ' . Time::format( (int) $usage['at'], 'H:i d/m/Y' ) . self::lag( $usage, $last ) ) . '</span>';
			} else {
				echo '<span class="opl-muted">Chưa đọc: bấm Test khóa Tavily.</span>';
			}
			echo '</td><td>';
			if ( ! empty( $usage['error'] ) && ! empty( $usage['error_at'] ) ) {
				echo '<span class="opl-bad">' . esc_html( 'Bị từ chối lúc ' . Time::format( (int) $usage['error_at'], 'H:i d/m/Y' ) . ': ' . (string) $usage['error'] ) . '</span>';
			} elseif ( $last ) {
				echo esc_html( 'Viết báo cáo ' . Time::format( $last['at'], 'd/m/Y' ) . ( $last['credits'] > 0 ? ', ' . $last['credits'] . ' credit' : '' ) );
			} else {
				echo '—';
			}
			echo '</td>';
			if ( $remove ) {
				echo '<td><button type="submit" class="button-link opl-bad" name="forget_tavily_key" value="' . esc_attr( $id ) . '" onclick="return confirm(\'' . esc_js( 'Xóa khóa Tavily ' . $tail . '?' ) . '\');">Xóa</button></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		$total = TavilyKeys::total( array_keys( $keys ) );
		if ( count( $keys ) > 1 && $total['known'] > 0 ) {
			echo '<p class="description">' . esc_html( 'Cộng ' . $total['known'] . ' khóa đã đọc được: đã dùng ' . Money::number( $total['used'] ) . '/' . Money::number( $total['limit'] ) . ' credit, còn ' . Money::number( max( 0, $total['limit'] - $total['used'] ) ) . '.' ) . '</p>';
		}
	}

	/**
	 * Tavily often counts a research a few minutes after it ends.
	 *
	 * @param array<string,mixed> $usage Credits of the key.
	 * @param array<string,mixed> $last  AdsResearch::last_run() with this key.
	 */
	public static function lag( array $usage, array $last ): string {
		$fresh = ! empty( $last['at'] ) && (int) $usage['at'] - (int) $last['at'] < 900 && (int) $usage['at'] >= (int) $last['at'];
		return $fresh && (int) ( $usage['used'] ?? 0 ) < (int) ( $last['credits'] ?? 0 ) ? ' (có thể chưa cộng báo cáo vừa xong; lần đọc sau sẽ đúng)' : '';
	}

	/**
	 * Context and reasoning level.
	 *
	 * @param array{context:int,output:int}|null $limits Limits of the saved model, null = not known.
	 */
	private static function limits( AiConfig $config, ?array $limits ): void {
		$own = $limits && $limits['context'] > 0 ? ' – đang là ' . AiBudget::short( $limits['context'] ) : '';
		echo '<tr><th scope="row"><label for="opl-ai-context">Context</label></th><td><select id="opl-ai-context" name="ai_context">';
		foreach ( AiBudget::CONTEXTS as $tokens ) {
			$label = 0 === $tokens ? 'Tự động theo model' . $own . ' (nên dùng)' : AiBudget::short( $tokens ) . ' token' . ( 32000 === $tokens ? ' – model nhỏ, chạy tại chỗ' : '' );
			echo '<option value="' . (int) $tokens . '"' . selected( $config->context(), $tokens, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">Tổng độ dài của một lần hỏi: dữ liệu sản phẩm và bài mẫu gửi đi, phần suy luận, và bài viết trả về. Từ 64K trở lên là đủ cho một bài sản phẩm đầy đủ; context lớn hơn thì AI được đọc bài mẫu dài hơn. Chọn cao hơn khả năng của model thì plugin tự lấy mức của model.</p></td></tr>';
		echo '<tr><th scope="row"><label for="opl-ai-reasoning">Mức suy luận</label></th><td><select id="opl-ai-reasoning" name="ai_reasoning">';
		foreach ( AiCheck::LEVEL_NAMES as $level => $name ) {
			$seconds = AiBudget::LEVELS[ $level ][ AiBudget::SECONDS ];
			$label   = $name . ( AiBudget::AUTO === $level ? ' – mặc định' : ' (' . $level . ')' ) . ' – chờ tối đa ' . round( $seconds / 60 ) . ' phút';
			echo '<option value="' . esc_attr( $level ) . '"' . selected( $config->reasoning(), $level, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">Model nghĩ kỹ đến đâu trước khi viết. "Tự động" để model tự quyết và hợp với đa số bài. Mức cao viết chậm hơn, tốn token hơn, có ích khi bài khó hoặc khi rà soát. Model không có mức đã chọn thì 9Router tự lấy mức gần nhất; cổng từ chối thì plugin hỏi lại không kèm mức suy luận.</p></td></tr>';
	}

	/** When the AI is asked, what it gets, what may change; and the instructions, editable. */
	private static function prompts(): void {
		$rules = ShopeeStandard::shape(
			0,
			[
				'name' => '',
				'leaf' => true,
			],
			[],
			[],
			[
				'brands'    => [],
				'mandatory' => false,
			],
			[]
		);
		$open  = isset( $_GET['prompt'] ) ? sanitize_key( wp_unslash( $_GET['prompt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ mở sẵn một mục.
		echo '<div class="opl-card" id="opl-prompts"><h2 class="opl-ai">Nút nào dùng AI, AI được dặn gì</h2><table class="widefat striped"><thead><tr><th>Chức năng</th><th>Khi nào chạy</th><th>Gửi cho AI</th><th>AI được đổi gì</th></tr></thead><tbody>';
		foreach ( AiPrompts::info() as $key => $info ) {
			if ( AiPrompts::RULES !== $key ) {
				echo '<tr><td><strong>' . esc_html( $info['title'] ) . '</strong></td><td>' . esc_html( $info['when'] ) . '</td><td>' . esc_html( $info['sends'] ) . '</td><td>' . esc_html( $info['changes'] ) . '</td></tr>';
			}
		}
		echo '</tbody></table><p class="opl-muted">Các nút "Thêm phân loại vào Woo", "Xem và sửa SKU", "Ghép với sản phẩm có sẵn" và "Tạo sản phẩm" không dùng AI.</p>';
		echo '<h3>Sửa lời dặn</h3><p>Mỗi lần hỏi, AI nhận <strong>Quy tắc chung</strong> cùng lời dặn của chức năng đó. Sửa xong bấm Lưu là dùng ngay cho lần hỏi sau. Bản gốc của plugin luôn được giữ, bấm "Về mặc định" để lấy lại.</p>';
		foreach ( AiPrompts::info() as $key => $info ) {
			self::prompt( $key, $info['title'], AiPrompts::locked( $key, $rules ), $key === $open );
		}
		echo '</div>';
	}

	private static function prompt( string $key, string $title, string $locked, bool $open ): void {
		$edited = AiPrompts::is_edited( $key );
		echo '<details class="opl-prompt" id="opl-prompt-' . esc_attr( $key ) . '"' . ( $open ? ' open' : '' ) . '><summary><strong>' . esc_html( $title ) . '</strong> ' . wp_kses_post( Html::badge( $edited ? 'Đã sửa' : 'Bản gốc', $edited ? 'info' : 'muted' ) ) . '</summary>';
		if ( AiPrompts::is_outdated( $key ) ) {
			echo '<div class="notice notice-info inline"><p>Bản gốc của plugin đã được cải tiến sau khi bạn sửa. Xem bản gốc bên dưới để chép phần mới, hoặc bấm "Về mặc định".</p></div>';
		}
		Html::form_start( 'opl_shopee_ai_prompt' );
		echo '<input type="hidden" name="key" value="' . esc_attr( $key ) . '"><p><textarea class="large-text" rows="22" name="text" data-opl-count="' . (int) AiPrompts::MAX_LENGTH . '" aria-label="' . esc_attr( 'Lời dặn: ' . $title ) . '">' . esc_textarea( AiPrompts::text( $key ) ) . '</textarea></p>';
		echo '<p><button type="submit" class="button button-primary" name="go" value="save">Lưu lời dặn</button> ';
		if ( $edited ) {
			echo '<button type="submit" class="button" name="go" value="reset" onclick="return confirm(\'Bỏ bản đã sửa và dùng lại bản gốc của plugin?\');">Về mặc định</button>';
		}
		echo '</p></form>';
		if ( $edited ) {
			echo '<details><summary>Xem bản gốc của plugin</summary><pre class="opl-raw">' . esc_html( AiPrompts::default_text( $key ) ) . '</pre></details>';
		}
		echo '<details><summary>Phần plugin luôn gửi kèm, không sửa được</summary><pre class="opl-raw">' . esc_html( $locked ) . '</pre><p class="opl-muted">Phần này để plugin đọc được câu trả lời và giữ đúng giới hạn của Shopee (thay đổi theo ngành hàng).</p></details></details>';
	}
}
