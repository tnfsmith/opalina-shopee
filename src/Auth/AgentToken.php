<?php
/**
 * API key for an AI agent such as Hermes. It can read the ads numbers and hand in proposals at /agent/mcp; it cannot
 * change an ad, and it cannot read orders or accounting files.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Auth;

defined( 'ABSPATH' ) || exit;

final class AgentToken extends ApiKey {

	const OPTION = 'opl_shopee_agent_token';
	const PREFIX = 'oplagent_';
}
