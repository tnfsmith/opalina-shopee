<?php
/**
 * API key for the reporting bot (e.g. a Telegram bot on Cloudflare Workers). It can only read the /bot/* report
 * endpoints.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Auth;

defined( 'ABSPATH' ) || exit;

final class BotToken extends ApiKey {

	const OPTION = 'opl_shopee_bot_token';
	const PREFIX = 'oplbot_';
}
