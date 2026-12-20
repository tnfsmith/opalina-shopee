<?php
/**
 * An error from Tavily with its HTTP status, so the caller can tell "this key has no credit left" (try the next key)
 * from "Tavily is down" (stop).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class TavilyException extends SyncException {

	/** Lỗi thuộc về khóa: khóa sai, gọi quá dày, hết credit. Có khóa khác thì thử khóa khác. */
	const KEY_ERRORS = [ 401, 403, 429, 432, 433 ];

	/** @var int */
	private $status;

	public function __construct( string $message, int $status, bool $retryable = false ) {
		parent::__construct( $message, $retryable );
		$this->status = $status;
	}

	public function status(): int {
		return $this->status;
	}

	/** Another key may work where this one did not. */
	public function is_key_error(): bool {
		return in_array( $this->status, self::KEY_ERRORS, true );
	}
}
