<?php
/**
 * REST response carrying a file download (served raw, not as JSON).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Rest;

use Opalina\ShopeeSync\Support\Download;

defined( 'ABSPATH' ) || exit;

final class FileResponse extends \WP_REST_Response {

	/** @var string */
	public $filename;

	/** @var string */
	public $content;

	/** @var string */
	public $mime;

	public function __construct( string $filename, string $content, string $mime ) {
		parent::__construct( null, 200 );
		$this->filename = $filename;
		$this->content  = $content;
		$this->mime     = $mime;
	}

	/**
	 * Hooked on rest_pre_serve_request: print the file instead of JSON.
	 *
	 * @param bool  $served Whether the request has been served.
	 * @param mixed $result Response.
	 */
	public static function serve( $served, $result ): bool {
		if ( ! $result instanceof self || headers_sent() ) {
			return (bool) $served;
		}
		$name = preg_replace( '/[^A-Za-z0-9._-]/', '-', $result->filename );
		Download::clean_buffers();
		header( 'Content-Type: ' . $result->mime );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $result->content ) );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $result->content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nội dung file nhị phân.
		return true;
	}
}
