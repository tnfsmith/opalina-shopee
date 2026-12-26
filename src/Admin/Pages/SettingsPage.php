<?php
/**
 * App credentials, shop connection, sync settings, data removal.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Api\Environment;
use Opalina\ShopeeSync\Auth\BotToken;
use Opalina\ShopeeSync\Auth\CredentialStore;
use Opalina\ShopeeSync\Auth\OAuthController;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\ShopLimits;
use Opalina\ShopeeSync\Db\ShopRepository;
use Opalina\ShopeeSync\Db\WaybillRepository;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Push\PushController;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Updater\GitHubUpdater;

defined( 'ABSPATH' ) || exit;

final class SettingsPage extends BasePage {

	const SLUG = 'opl-shopee-settings';

	const SYNC   = 'sync';
	const R2     = 'r2';
	const BOT    = 'bot';
	const SYSTEM = 'system';

	const TABS = [
		''           => 'Kết nối Shopee',
		self::SYNC   => 'Đồng bộ và giới hạn',
		self::R2     => 'Kho ảnh R2',
		self::BOT    => 'API cho bot',
		self::SYSTEM => 'Cập nhật và dữ liệu',
	];

	public static function tab_url( string $tab ): string {
		return Html::url( self::SLUG, '' === $tab ? [] : [ 'tab' => $tab ] );
	}

	public function render(): void {
		$this->guard( Caps::MANAGE );
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc.
		$tab = isset( self::TABS[ $tab ] ) ? $tab : '';
		Html::page_start( 'Shopee – Cài đặt' );
		echo '<nav class="nav-tab-wrapper opl-tabs">';
		foreach ( self::TABS as $slug => $label ) {
			echo '<a class="nav-tab' . ( $slug === $tab ? ' nav-tab-active" aria-current="page' : '' ) . '" href="' . esc_url( self::tab_url( $slug ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( Plugin::legacy_active() ) {
			echo '<div class="notice notice-error inline"><p>Snippet cũ "Opalina Shopee Reports" đang bật. Hãy tắt snippet trước khi kết nối hoặc đồng bộ.</p></div>';
		}
		switch ( $tab ) {
			case self::SYNC:
				$this->settings_form();
				break;
			case self::R2:
				( new StoresSettings() )->render();
				break;
			case self::BOT:
				$this->bot_section();
				break;
			case self::SYSTEM:
				$this->update_section();
				$this->danger_zone();
				break;
			default:
				$this->console_values();
				echo '<div class="opl-grid">';
				foreach ( Environment::ENVS as $env ) {
					$this->environment( $env );
				}
				echo '</div>';
		}
		Html::page_end();
	}

	private function console_values(): void {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		echo '<div class="opl-card"><h2>Khai báo trong Shopee Open Platform Console</h2>';
		Html::kv(
			[
				'Redirect URL Domain'            => '<code>' . esc_html( ( is_ssl() ? 'https://' : 'http://' ) . $host ) . '</code>',
				'Callback (tự dùng khi kết nối)' => '<code>' . esc_html( OAuthController::callback_url() ) . '</code>',
				'Push Callback URL'              => '<code>' . esc_html( PushController::url() ) . '</code> <span class="opl-muted">(bật: Order Status Push, Order TrackingNo Push, Shop Deauthorization, Open API Authorization Expiry)</span>',
			]
		);
		echo '</div>';
	}

	private function environment( string $env ): void {
		$creds     = $this->plugin->credentials()->get( $env );
		$active    = $this->plugin->settings()->active_env() === $env;
		$const_id  = null !== CredentialStore::constant( $env, 'PARTNER_ID' );
		$const_key = null !== CredentialStore::constant( $env, 'PARTNER_KEY' ) && null !== CredentialStore::constant( $env, 'PUSH_KEY' );

		echo '<div class="opl-card' . ( $active ? ' opl-card--active' : '' ) . '"><h2>' . esc_html( Environment::label( $env ) ) . ( $active ? ' ' . Html::badge( 'Đang dùng', 'ok' ) : '' ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		Html::form_start( 'opl_shopee_save_credentials' );
		echo '<input type="hidden" name="env" value="' . esc_attr( $env ) . '">';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="opl-pid-' . esc_attr( $env ) . '">Partner ID</label></th><td>';
		if ( $const_id ) {
			echo '<code>' . esc_html( (string) $creds['partner_id'] ) . '</code> <span class="opl-muted">(khai báo trong wp-config.php)</span>';
		} else {
			echo '<input type="text" inputmode="numeric" class="regular-text" id="opl-pid-' . esc_attr( $env ) . '" name="partner_id" value="' . esc_attr( $creds['partner_id'] ? (string) $creds['partner_id'] : '' ) . '" autocomplete="off">';
		}
		echo '</td></tr><tr><th scope="row"><label for="opl-pkey-' . esc_attr( $env ) . '">Partner Key</label></th><td>';
		if ( $const_key ) {
			echo '<span class="opl-muted">Khai báo trong wp-config.php</span>';
		} else {
			echo '<input type="password" class="regular-text" id="opl-pkey-' . esc_attr( $env ) . '" name="partner_key" value="" autocomplete="new-password" placeholder="' . esc_attr( '' !== $creds['partner_key'] ? '•••••••• (đã lưu – để trống nếu không đổi)' : 'Dán Partner Key' ) . '">';
			echo '<p class="description">Được mã hóa AES-256-GCM trước khi lưu. Không gửi khóa này qua email/chat.</p>';
		}
		echo '</td></tr><tr><th scope="row"><label for="opl-push-' . esc_attr( $env ) . '">Push Partner Key</label></th><td>';
		if ( null !== CredentialStore::constant( $env, 'PUSH_KEY' ) ) {
			echo '<span class="opl-muted">Khai báo trong wp-config.php</span>';
		} else {
			echo '<input type="password" class="regular-text" id="opl-push-' . esc_attr( $env ) . '" name="push_key" value="" autocomplete="new-password" placeholder="' . esc_attr( '' !== $creds['push_key'] ? '•••••••• (đã lưu – để trống nếu không đổi)' : 'Dán Push Partner Key' ) . '">';
			echo '<p class="description">Console → Push Mechanism → <strong>' . esc_html( 'live' === $env ? 'Live' : 'Test' ) . ' Push Partner Key</strong>. Khóa này khác Partner Key; Shopee dùng nó để ký tin push. Thiếu thì plugin không nhận push, nhưng vẫn lấy đủ dữ liệu theo chu kỳ.</p>';
		}
		echo '</td></tr></tbody></table>';
		if ( ! ( $const_id && $const_key ) ) {
			submit_button( 'Lưu thông tin ứng dụng', 'secondary', '', false );
		}
		echo '</form>';

		echo '<h3>Kết nối shop</h3>';
		if ( CredentialStore::is_connected( $creds ) ) {
			$rows = [
				'Shop ID'              => esc_html( (string) $creds['shop_id'] ),
				'Kết nối lúc'          => Html::date( $creds['connected_at'] ),
				'Access token hết hạn' => Html::date( $creds['expires_at'] ) . ' <span class="opl-muted">(tự làm mới)</span>',
			];
			if ( '' !== $creds['auth_error'] ) {
				$rows['Lỗi'] = '<span class="opl-bad">' . esc_html( $creds['auth_error'] ) . '</span>';
			}
			$shop = ( new ShopRepository() )->get( (int) $creds['shop_id'] );
			if ( $shop ) {
				$rows['Tên shop']         = esc_html( (string) $shop['shop_name'] ) . ' <span class="opl-muted">(' . esc_html( (string) $shop['region'] ) . ', ' . esc_html( (string) $shop['status'] ) . ')</span>';
				$rows['Ủy quyền hết hạn'] = Html::date( $shop['expire_time'], 'd/m/Y' );
			}
			Html::kv( $rows );
		} else {
			echo '<p class="opl-muted">Chưa kết nối.</p>';
		}
		if ( CredentialStore::has_partner( $creds ) ) {
			echo '<div class="opl-actions">';
			Html::form_start( 'opl_shopee_connect', 'opl-inline' );
			echo '<input type="hidden" name="env" value="' . esc_attr( $env ) . '">';
			submit_button( CredentialStore::is_connected( $creds ) ? 'Kết nối lại / gia hạn' : 'Kết nối shop qua Shopee', 'primary', '', false );
			echo '</form> ';
			if ( CredentialStore::is_connected( $creds ) ) {
				Html::form_start( 'opl_shopee_disconnect', 'opl-inline' );
				echo '<input type="hidden" name="env" value="' . esc_attr( $env ) . '">';
				submit_button( 'Ngắt kết nối', 'delete', '', false, [ 'onclick' => "return confirm('Ngắt kết nối shop? Dữ liệu đã đồng bộ vẫn được giữ.');" ] );
				echo '</form>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	private function settings_form(): void {
		$s = $this->plugin->settings()->all();
		echo '<div class="opl-card"><h2>Đồng bộ</h2>';
		Html::form_start( 'opl_shopee_save_settings' );
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">Môi trường dùng để đồng bộ</th><td><select name="settings[active_env]">';
		foreach ( Environment::ENVS as $env ) {
			echo '<option value="' . esc_attr( $env ) . '"' . selected( $s['active_env'], $env, false ) . '>' . esc_html( Environment::label( $env ) ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row">Tạm dừng</th><td><label><input type="checkbox" name="settings[sync_paused]" value="1"' . checked( $s['sync_paused'], true, false ) . '> Tạm dừng mọi đồng bộ nền</label></td></tr>';

		foreach ( [
			'orders_interval'   => 'Chu kỳ đơn hàng',
			'escrow_interval'   => 'Chu kỳ số liệu thanh toán',
			'products_interval' => 'Chu kỳ sản phẩm',
			'returns_interval'  => 'Chu kỳ trả hàng',
		] as $key => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><select name="settings[' . esc_attr( $key ) . ']">';
			foreach ( Settings::INTERVALS as $minutes ) {
				$text = $minutes >= 60 ? ( $minutes / 60 ) . ' giờ' : $minutes . ' phút';
				echo '<option value="' . esc_attr( (string) $minutes ) . '"' . selected( (int) $s[ $key ], $minutes, false ) . '>' . esc_html( $text ) . '</option>';
			}
			echo '</select></td></tr>';
		}

		echo '<tr><th scope="row"><label for="opl-email">Email cảnh báo</label></th><td><input type="email" class="regular-text" id="opl-email" name="settings[notify_email]" value="' . esc_attr( (string) $s['notify_email'] ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '"><p class="description">Nhận email khi mất kết nối, sắp hết hạn ủy quyền hoặc tác vụ lỗi liên tục (tối đa 1 email/ngày cho mỗi loại).</p></td></tr>';

		echo '<tr><th scope="row"><label for="opl-retention">Lưu thông tin người mua</label></th><td><input type="number" min="0" max="120" class="small-text" id="opl-retention" name="settings[buyer_retention_months]" value="' . esc_attr( (string) $s['buyer_retention_months'] ) . '"> tháng <p class="description">0 = lưu vô thời hạn. Khi đặt số tháng, tên/SĐT/địa chỉ/lời nhắn của đơn cũ hơn sẽ tự xóa (số liệu bán hàng vẫn giữ).</p></td></tr>';

		echo '<tr><th scope="row">Phiếu in đơn hàng</th><td><label><input type="checkbox" name="settings[waybills]" value="1"' . checked( $s['waybills'], true, false ) . '> Tự lấy phiếu gửi hàng (PDF) của đơn Shopee về website</label><p class="description">Chỉ lấy được phiếu của đơn đã bấm "Chuẩn bị hàng" trên Shopee, trong ' . (int) WaybillRepository::DAYS . ' ngày gần nhất. Việc này chỉ in lại phiếu, không đổi trạng thái đơn hay vận chuyển. Phiếu có tên, số điện thoại, địa chỉ người nhận nên được mã hóa khi lưu, tự xóa sau ' . (int) WaybillRepository::DAYS . ' ngày, và chỉ người được xem thông tin người mua mới tải được. Tải ở Shopee Sync → Đơn hàng, cột Phiếu in.</p></td></tr>';

		echo '<tr><th scope="row"><label for="opl-log">Giữ nhật ký</label></th><td><input type="number" min="1" max="365" class="small-text" id="opl-log" name="settings[log_retention_days]" value="' . esc_attr( (string) $s['log_retention_days'] ) . '"> ngày</td></tr>';

		echo '<tr><th scope="row">Khi xóa plugin</th><td><label><input type="checkbox" name="settings[delete_data_on_uninstall]" value="1"' . checked( $s['delete_data_on_uninstall'], true, false ) . '> Xóa toàn bộ bảng dữ liệu và cấu hình</label></td></tr>';

		echo '</tbody></table>';
		self::limits( $s );
		submit_button( 'Lưu cài đặt' );
		echo '</form></div>';
	}

	/**
	 * Most pictures and characters of a listing, for both kinds of shop.
	 *
	 * @param array<string,mixed> $s Settings.
	 */
	private static function limits( array $s ): void {
		echo '<h2 id="opl-limits">Giới hạn đăng bài</h2><p>Khi soạn, đồng bộ hoặc trang trí, plugin không bao giờ gửi lên Shopee nhiều ảnh hay nhiều chữ hơn mức này. Ngành hàng nào Shopee cho ít hơn thì lấy số của Shopee.</p>';
		echo '<table class="widefat striped opl-limits"><thead><tr><th>Loại shop đang dùng</th><th>Số ảnh tối đa mỗi sản phẩm</th><th>Số ký tự mô tả tối đa</th></tr></thead><tbody>';
		foreach ( ShopLimits::KINDS as $kind => $label ) {
			echo '<tr><td><label><input type="radio" name="settings[shop_kind]" value="' . esc_attr( $kind ) . '"' . checked( $s['shop_kind'], $kind, false ) . '> <strong>' . esc_html( $label ) . '</strong></label></td>';
			foreach ( [
				'images'      => [ 'ảnh', 'Số ảnh tối đa' ],
				'description' => [ 'ký tự', 'Số ký tự mô tả tối đa' ],
			] as $what => $words ) {
				$field         = $kind . '_' . $what;
				$value         = (int) $s[ $field ];
				[ $min, $max ] = ShopLimits::RANGE[ $what ];
				echo '<td><input type="number" min="' . (int) $min . '" max="' . (int) $max . '" class="small-text" name="settings[' . esc_attr( $field ) . ']" value="' . (int) $value . '" aria-label="' . esc_attr( $words[1] . ' của ' . $label ) . '"> ' . esc_html( $words[0] ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private function bot_section(): void {
		$info = BotToken::info();
		$base = rest_url( 'opalina-shopee/v1/bot' );
		echo '<div class="opl-card"><h2>API cho bot (Telegram, n8n)</h2>';
		echo '<p>Bot dùng một khóa API riêng, chỉ đọc được báo cáo kế toán và báo cáo tổng hợp (không đọc được dữ liệu khác của website). Gửi khóa trong header <code>X-Opl-Token</code>. Hướng dẫn: <code>docs/TELEGRAM-BOT.md</code> (bot Telegram) và <code>docs/N8N-ZALO-EMAIL.md</code> (n8n gửi nhóm Zalo, email tùy chọn) trong repo.</p>';
		$used = $info && $info['last_used'] ? Html::date( $info['last_used'] ) : 'chưa dùng';
		Html::kv(
			[
				'Khóa hiện tại'           => $info ? '<code>' . esc_html( $info['hint'] ) . '</code> · tạo lúc ' . Html::date( $info['created_at'] ) . ' · dùng gần nhất: ' . $used : 'Chưa tạo',
				'Trạng thái sổ'           => '<code>GET ' . esc_html( $base . '/status' ) . '</code>',
				'Báo cáo kế toán (JSON)'  => '<code>GET ' . esc_html( $base . '/accounting?date=YYYY-MM-DD' ) . '</code>',
				'File Excel kế toán'      => '<code>GET ' . esc_html( $base . '/accounting/file?date=YYYY-MM-DD' ) . '</code>',
				'Các ngày đã chốt'        => '<code>GET ' . esc_html( $base . '/accounting/days?from=YYYY-MM-DD&to=YYYY-MM-DD' ) . '</code>',
				'Tổng hợp (JSON / Excel)' => '<code>GET ' . esc_html( $base . '/summary?from=…&to=…' ) . '</code> · <code>' . esc_html( '/summary/file?from=…&to=…' ) . '</code>',
			]
		);
		echo '<div class="opl-actions">';
		Html::form_start( 'opl_shopee_bot_token', 'opl-inline' );
		echo '<input type="hidden" name="op" value="create">';
		submit_button( $info ? 'Tạo lại khóa (khóa cũ hết hiệu lực)' : 'Tạo khóa API', $info ? 'secondary' : 'primary', 'submit', false );
		echo '</form>';
		if ( $info ) {
			Html::form_start( 'opl_shopee_bot_token', 'opl-inline' );
			echo '<input type="hidden" name="op" value="revoke">';
			submit_button( 'Thu hồi khóa', 'delete', 'submit', false );
			echo '</form>';
		}
		echo '</div>';
		Html::form_start( 'opl_shopee_bot_settings', 'opl-actions' );
		echo '<label><input type="checkbox" name="bot_include_buyer" value="1"' . checked( (bool) $this->plugin->settings()->get( 'bot_include_buyer' ), true, false ) . '> File Excel gửi qua bot kèm tên đăng nhập, tên, SĐT, địa chỉ người nhận</label> ';
		submit_button( 'Lưu', 'secondary', 'submit', false );
		echo '<p class="description">Chỉ bật nếu nhóm Telegram nhận file là nhóm nội bộ của kế toán. Shopee thường đã che bớt các thông tin này.</p></form>';
		$this->close_webhook_form( null !== $info );
		echo '</div>';
	}

	private function close_webhook_form( bool $has_token ): void {
		$url      = (string) $this->plugin->settings()->get( 'close_webhook_url' );
		$on_close = (bool) $this->plugin->settings()->get( 'close_webhook_on_close' );
		echo '<h3>Báo n8n khi chốt sổ</h3>';
		echo '<p>Khi bật, mỗi lần sổ kế toán chốt xong ngày mới, website gửi một tin báo (chỉ gồm các ngày vừa chốt, không có số liệu đơn hàng) tới địa chỉ Webhook của n8n. n8n dùng khóa API bot ở trên để lấy file của lần xuất và gửi cho kế toán. Tin báo ký bằng header <code>X-Opl-Signature</code> (HMAC-SHA256, khóa ký là SHA-256 của khóa API bot).</p>';
		Html::form_start( 'opl_shopee_bot_settings', 'opl-actions' );
		echo '<input type="hidden" name="op" value="webhook">';
		echo '<label>Địa chỉ Webhook (https): <input type="url" name="close_webhook_url" class="regular-text code" placeholder="https://n8n.example.com/webhook/…" value="' . esc_attr( $url ) . '"></label>';
		echo '<p><label><input type="checkbox" name="close_webhook_on_close" value="1"' . checked( $on_close, true, false ) . '> Gửi ngay khi chốt sổ</label></p>';
		echo '<p class="description">Sổ thường chốt sau nửa đêm (ví dụ 1 giờ sáng). Bật thì n8n nhận tin và gửi file cho kế toán ngay lúc đó. Tắt thì địa chỉ vẫn được giữ, website không báo gì, và n8n gửi các ngày đã chốt theo lịch của nó (luồng mẫu: 8:15 và 11:15).</p>';
		submit_button( 'Lưu', 'secondary', 'submit', false );
		echo ' ';
		submit_button( 'Lưu và gửi thử', 'secondary', 'send_test', false );
		echo '<p class="description">Gửi thử luôn gọi n8n, kể cả khi tắt. n8n chạy thật thì sẽ gửi luôn các ngày đã chốt chưa gửi.</p>';
		if ( ! $has_token ) {
			echo '<p class="description">Cần tạo khóa API bot trước thì tin báo mới được gửi.</p>';
		}
		echo '</form>';
	}

	private function update_section(): void {
		$status = GitHubUpdater::status();
		$newer  = $status && '' !== $status['version'] && version_compare( $status['version'], OPL_SHOPEE_VERSION, '>' );
		$latest = 'chưa kiểm tra';
		if ( $status ) {
			$latest = '' !== $status['error'] ? '<span class="opl-bad">' . esc_html( $status['error'] ) . '</span>' : esc_html( $status['version'] ) . ' ' . ( $newer ? Html::badge( 'Có bản mới', 'warn' ) : Html::badge( 'Đang dùng bản mới nhất', 'ok' ) );
		}
		echo '<div class="opl-card"><h2>Cập nhật plugin</h2>';
		Html::kv(
			[
				'Bản đang chạy'               => esc_html( OPL_SHOPEE_VERSION ),
				'Bản mới nhất trên GitHub'    => $latest,
				'Khóa GitHub (wp-config.php)' => GitHubUpdater::has_token() ? 'Đã khai báo' : '<span class="opl-bad">Chưa khai báo OPL_SHOPEE_GITHUB_TOKEN</span>',
				'Kiểm tra gần nhất'           => $status ? Html::date( $status['checked_at'], 'd/m/Y H:i:s' ) : 'chưa có',
			]
		);
		if ( $status && '' !== $status['error'] ) {
			self::key_steps( $status['cause'] );
		}
		Html::form_start( 'opl_shopee_check_update', 'opl-actions' );
		submit_button( 'Kiểm tra bản mới', 'secondary', 'check', false );
		if ( $newer && current_user_can( 'update_plugins' ) ) {
			$file = plugin_basename( OPL_SHOPEE_FILE );
			$url  = wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $file ) ), 'upgrade-plugin_' . $file );
			echo ' <a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html( 'Cập nhật lên ' . $status['version'] ) . '</a>';
		}
		echo '</form><p class="opl-muted">Có bản mới thì WordPress báo ở Bảng tin → Cập nhật và trang Plugin, bấm một lần là tự tải và cài, không cần tải file về. Dữ liệu và cài đặt được giữ nguyên.</p></div>';
	}

	/**
	 * How to repair the GitHub key, step by step.
	 *
	 * @param string $cause GitHubUpdater::CAUSE_*.
	 */
	private static function key_steps( string $cause ): void {
		$owner = (string) strtok( GitHubUpdater::REPO, '/' );
		$repo  = substr( GitHubUpdater::REPO, strlen( $owner ) + 1 );
		$open  = 'Đăng nhập GitHub bằng tài khoản <strong>' . esc_html( $owner ) . '</strong>, mở <a href="https://github.com/settings/personal-access-tokens" target="_blank" rel="noopener">Settings → Developer settings → Fine-grained tokens</a>';
		$pick  = '<strong>Repository access</strong>: chọn <em>Only select repositories</em>, rồi chọn <code>' . esc_html( $repo ) . '</code> (mặc định của GitHub là <em>Public repositories</em>, không đọc được kho riêng tư).';
		$right = '<strong>Permissions → Repository permissions → Contents</strong>: chọn <em>Read-only</em>.';
		$paste = 'Dán khóa vào <code>wp-config.php</code>: <code>define( \'OPL_SHOPEE_GITHUB_TOKEN\', \'github_pat_…\' );</code>, phía trên dòng "That\'s all, stop editing".';
		$check = 'Quay lại đây bấm <strong>Kiểm tra bản mới</strong>.';
		switch ( $cause ) {
			case GitHubUpdater::CAUSE_REPO:
			case GitHubUpdater::CAUSE_CONTENTS:
				$steps = [ $open . ', bấm vào tên khóa đang dùng, bấm <strong>Edit</strong>.', $pick, $right, 'Bấm <strong>Update</strong>. Khóa giữ nguyên nên không phải sửa <code>wp-config.php</code>.', $check ];
				break;
			case GitHubUpdater::CAUSE_ACCOUNT:
			case GitHubUpdater::CAUSE_BAD_KEY:
			case GitHubUpdater::CAUSE_NO_KEY:
				$steps = [ $open . ', bấm <strong>Generate new token</strong>.', '<strong>Resource owner</strong>: <code>' . esc_html( $owner ) . '</code>. Đặt ngày hết hạn xa (tối đa 1 năm).', $pick, $right, 'Bấm <strong>Generate token</strong>, chép khóa. ' . $paste, $check ];
				break;
			default:
				return;
		}
		echo '<div class="opl-steps"><strong>Cách sửa</strong><ol>';
		foreach ( $steps as $step ) {
			echo '<li>' . wp_kses_post( $step ) . '</li>';
		}
		echo '</ol></div>';
	}

	private function danger_zone(): void {
		echo '<div class="opl-card opl-card--danger"><h2>Xóa dữ liệu đã đồng bộ</h2><p>Xóa toàn bộ đơn hàng, sản phẩm, số liệu thanh toán và trả hàng đã lưu (không ảnh hưởng gì trên Shopee hay WooCommerce). Nếu shop còn kết nối, dữ liệu sẽ được tải lại từ đầu.</p>';
		Html::form_start( 'opl_shopee_purge' );
		echo '<label>Gõ <code>XOA</code> để xác nhận: <input type="text" name="confirm" class="small-text" autocomplete="off"></label> ';
		submit_button( 'Xóa dữ liệu', 'delete', '', false );
		echo '</form></div>';
	}
}
