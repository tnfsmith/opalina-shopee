<?php
/**
 * Base exception of the plugin. Messages are safe to show to administrators
 * (they never contain tokens or keys).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

defined( 'ABSPATH' ) || exit;

class SyncException extends \RuntimeException {

	/** @var bool */
	private $retryable;

	public function __construct( string $message, bool $retryable = false, ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
		$this->retryable = $retryable;
	}

	public function is_retryable(): bool {
		return $this->retryable;
	}

	public function is_rate_limited(): bool {
		return false;
	}
}
