<?php
/**
 * Connection to the shop's own AI gateway.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsMarket;
use Opalina\ShopeeSync\Ai\AiBudget;
use Opalina\ShopeeSync\Ai\AiCheck;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\AiPrompts;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;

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

		echo '<div class="opl-card' . ( $ready ? ' opl-card--active' : '' ) . '"><h2>Kết nối AI ' . wp_kses_post( Html::badge( $ready ? 'Đang bật' : 'Chưa dùng được', $ready ? 'ok' : 'muted' ) ) . '</h2>';
		Html::form_start( 'opl_shopee_ai_settings' );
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
		echo '</datalist> <button type="button" class="button opl-ai" data-opl-ai-test="opl-ai-result">Test model</button>';
		echo '<p class="description">' . ( $models ? 'Bấm vào ô để chọn trong ' . count( $models ) . ' model của cổng. Nên chọn model viết tiếng Việt tốt.' : 'Nhập khóa rồi bấm "Test model" để tải danh sách model.' ) . ' "Test model" thử đúng các giá trị đang điền trên trang này, chưa cần lưu.</p><div id="opl-ai-result" class="opl-ai-result" role="status" hidden></div></td></tr>';
		self::limits( $config, $models[ $config->model() ] ?? null );
		$search = AdsMarket::provider( $this->plugin->settings()->get( 'ai_search' ) );
		echo '<tr><th scope="row"><label for="opl-ai-search">Tra cứu thị trường</label></th><td><input type="text" class="regular-text code" id="opl-ai-search" name="ai_search" list="opl-ai-searches" value="' . esc_attr( $search ) . '" placeholder="Để trống là tắt"><datalist id="opl-ai-searches">';
		foreach ( AdsMarket::PROVIDERS as $value => $label ) {
			if ( '' !== $value ) {
				echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
			}
		}
		echo '</datalist><p class="description">Khi AI phân tích quảng cáo, plugin tìm trên web qua công cụ tìm kiếm của 9Router (<code>/v1/search</code>): giá các món tương tự trên Shopee và sàn khác, xu hướng trang sức năm nay và năm sau, các dịp sale và tặng quà sắp tới. Nhập tên công cụ đã bật trong 9Router → Media Providers → Web Fetch &amp; Search, ví dụ <code>tavily</code>, <code>exa</code>, <code>tinyfish</code>, <code>searxng</code>, hoặc tên combo. Câu tìm chỉ có tên sản phẩm của shop và từ khóa thị trường, không có gì về đơn hàng hay người mua. Mỗi ngày tìm một lần, tối đa 11 câu, dùng lại cho cả agent.</p></td></tr>';
		echo '</tbody></table><p>';
		submit_button( 'Lưu và kiểm tra', 'primary', 'test', false );
		echo ' ';
		submit_button( 'Chỉ lưu', 'secondary', 'save', false );
		if ( $stored && ! $in_cfg ) {
			echo ' ';
			submit_button( 'Xóa khóa', 'delete', 'forget', false, [ 'onclick' => "return confirm('Xóa khóa AI đã lưu và tắt AI?');" ] );
		}
		echo '</p></form></div>';

		self::prompts();
		echo '<div class="opl-card"><h2>An toàn dữ liệu</h2>';
		echo '<p>AI viết chữ và đề xuất SKU. Giá, tồn kho và ảnh luôn lấy từ dữ liệu thật. SKU đề xuất được kiểm tra trùng, và mọi bài AI viết đều dừng ở bản nháp để người duyệt. Plugin chỉ gửi nội dung sản phẩm, <strong>không gửi đơn hàng hay thông tin người mua</strong>.</p>';
		echo '<p class="opl-muted">Hermes agent cũng dùng được nếu mở API server: điền địa chỉ, khóa và model <code>hermes-agent</code> vào ô trên. Với việc viết bài, 9Router phù hợp hơn vì gọi thẳng model, nhanh và không kèm công cụ điều khiển máy.</p></div>';
		Html::page_end();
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
