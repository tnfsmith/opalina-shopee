<?php
/**
 * Reading the latest GitHub release. The real download and install run in CI (job "WordPress + WooCommerce + MySQL").
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Support\Notifier;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Updater\GitHubUpdater;
use PHPUnit\Framework\TestCase;

final class GitHubUpdaterTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['opl_test_options'] = [];
		$GLOBALS['opl_test_http']    = [];
		$GLOBALS['opl_test_mail']    = [];
	}

	protected function tearDown(): void {
		$GLOBALS['opl_test_options'] = [];
		$GLOBALS['opl_test_http']    = [];
	}

	private function updater(): GitHubUpdater {
		return new GitHubUpdater( new Notifier( new Settings() ) );
	}

	private static function answer( int $code, array $body ): void {
		$GLOBALS['opl_test_get'] = [ $code, (string) json_encode( $body ) ];
	}

	public function test_latest_release_is_read_once_an_hour(): void {
		self::answer(
			200,
			[
				'tag_name' => 'v9.8.7',
				'body'     => 'Ghi chú',
				'assets'   => [
					[
						'name'                 => 'khac.zip',
						'browser_download_url' => 'https://example.com/khac.zip',
					],
					[
						'name'                 => GitHubUpdater::ASSET,
						'browser_download_url' => 'https://example.com/plugin.zip',
					],
				],
			]
		);
		$this->assertNull( GitHubUpdater::status() );
		$release = $this->updater()->release();
		$this->assertSame( '9.8.7', $release['version'] );
		$this->assertSame( 'https://example.com/plugin.zip', $release['package'] );
		$this->updater()->release();
		$this->assertCount( 1, $GLOBALS['opl_test_http'] );
		$this->assertSame( '9.8.7', GitHubUpdater::status()['version'] );
		$this->assertSame( '', GitHubUpdater::status()['error'] );
	}

	public function test_a_release_without_the_zip_is_not_offered(): void {
		self::answer(
			200,
			[
				'tag_name' => 'v9.8.7',
				'assets'   => [],
			]
		);
		$this->assertNull( $this->updater()->release() );
		$this->assertStringContainsString( GitHubUpdater::ASSET, GitHubUpdater::status()['error'] );
		$this->assertSame( '', GitHubUpdater::status()['version'] );
	}

	public function test_key_problems_are_explained(): void {
		self::answer( 404, [ 'message' => 'Not Found' ] );
		$this->assertNull( $this->updater()->release() );
		$this->assertStringContainsString( 'OPL_SHOPEE_GITHUB_TOKEN', GitHubUpdater::status()['error'] );

		$this->assertStringContainsString( 'hết hạn', GitHubUpdater::problem( 401, true ) );
		$this->assertStringContainsString( 'Contents: Read-only', GitHubUpdater::problem( 404, true ) );
		$this->assertStringContainsString( 'HTTP 502', GitHubUpdater::problem( 502, true ) );
	}

	/**
	 * GitHub says 404 for everything a key may not see: the plugin has to find the real reason.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_wrong_setting_of_the_key_is_named(): void {
		define( 'OPL_SHOPEE_GITHUB_TOKEN', 'github_pat_11ABCDEFG0123456789abcdefghijklmnop' );
		$GLOBALS['opl_test_options'] = [];
		$GLOBALS['opl_test_mail']    = [];
		$answers                     = [];
		$GLOBALS['opl_test_get']     = static function ( string $url ) use ( &$answers ): array {
			$path = (string) substr( $url, strlen( 'https://api.github.com' ) );
			return [ $answers[ $path ][0], (string) json_encode( $answers[ $path ][1] ?? [] ) ];
		};
		$releases = '/repos/' . GitHubUpdater::REPO . '/releases/latest';
		$repo     = '/repos/' . GitHubUpdater::REPO;
		$cases    = [
			GitHubUpdater::CAUSE_CONTENTS => [ [ 403 ], [ 200 ], [ 200, [ 'login' => 'tnfsmith' ] ], 'Contents' ],
			GitHubUpdater::CAUSE_REPO     => [ [ 404 ], [ 404 ], [ 200, [ 'login' => 'TNFSmith' ] ], 'chưa được chọn kho mã' ],
			GitHubUpdater::CAUSE_ACCOUNT  => [ [ 404 ], [ 404 ], [ 200, [ 'login' => 'nguoi-khac' ] ], 'nguoi-khac' ],
			GitHubUpdater::CAUSE_BAD_KEY  => [ [ 401 ], [ 401 ], [ 401 ], 'hết hạn' ],
		];
		foreach ( $cases as $cause => $case ) {
			$answers = [
				$releases => $case[0],
				$repo     => $case[1],
				'/user'   => $case[2],
			];
			$GLOBALS['opl_test_options'] = [];
			$this->assertNull( $this->updater()->release() );
			$this->assertSame( $cause, GitHubUpdater::status()['cause'] );
			$this->assertStringContainsString( $case[3], GitHubUpdater::status()['error'] );
		}
		$this->assertStringNotContainsString( 'github_pat_11', implode( ' ', $GLOBALS['opl_test_mail'] ) );
	}
}
