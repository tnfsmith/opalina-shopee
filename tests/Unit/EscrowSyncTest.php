<?php
/**
 * How a failed escrow batch counts toward the attempts (issue #7).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\EscrowSync;
use PHPUnit\Framework\TestCase;

final class EscrowSyncTest extends TestCase {

	public function test_failure_kind(): void {
		// Lỗi tạm thời: giới hạn tốc độ, 5xx, mạng, Shopee bận.
		$this->assertSame( EscrowSync::TRANSIENT, EscrowSync::failure_kind( new ApiException( 'error_too_many_request', 'Too many requests' ) ) );
		$this->assertSame( EscrowSync::TRANSIENT, EscrowSync::failure_kind( new ApiException( '', '', '', 429 ) ) );
		$this->assertSame( EscrowSync::TRANSIENT, EscrowSync::failure_kind( new ApiException( '', 'Bad gateway', '', 502 ) ) );
		$this->assertSame( EscrowSync::TRANSIENT, EscrowSync::failure_kind( new ApiException( 'payment.error_busy', 'Busy' ) ) );
		$this->assertSame( EscrowSync::TRANSIENT, EscrowSync::failure_kind( new ApiException( 'transport', 'cURL error 28' ) ) );
		$this->assertSame( EscrowSync::TRANSIENT, EscrowSync::failure_kind( new SyncException( 'Hết thời gian chờ', true ) ) );

		// Lỗi bền: thiếu quyền API, tham số sai, lỗi khác.
		$this->assertSame( EscrowSync::LASTING, EscrowSync::failure_kind( new ApiException( 'error_permission', 'No permission' ) ) );
		$this->assertSame( EscrowSync::LASTING, EscrowSync::failure_kind( new ApiException( 'error_param', 'Wrong parameters' ) ) );
		$this->assertSame( EscrowSync::LASTING, EscrowSync::failure_kind( new SyncException( 'Lỗi CSDL' ) ) );
		$this->assertSame( EscrowSync::LASTING, EscrowSync::failure_kind( new \RuntimeException( 'x' ) ) );

		// Lỗi token: không tính, vì đồng bộ đơn cũng dừng và sổ vẫn chờ.
		$this->assertSame( '', EscrowSync::failure_kind( new ApiException( 'error_auth', 'Invalid access_token' ) ) );
		$this->assertSame( '', EscrowSync::failure_kind( new ApiException( 'invalid_access_token', '' ) ) );
	}
}
