<?php
/**
 * The standard for finished pictures is measured: the approved pictures pass, and pictures without the logo in its place or
 * without a white page do not, whoever made them.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\PhotoStandard;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class PhotoStandardTest extends TestCase {

	protected function setUp(): void {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'Cần GD.' );
		}
	}

	private static function approved( int $slot ): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/trang-tri/t75/duyet/' . ReadySet::number( $slot ) . '.jpg' );
	}

	/** @param resource $picture Picture. */
	private static function jpg( $picture ): string {
		ob_start();
		imagejpeg( $picture, null, 92 );
		return (string) ob_get_clean();
	}

	private function refused( string $bytes, int $slot, string $why ): void {
		try {
			PhotoStandard::check( $bytes, $slot );
			$this->fail( $why );
		} catch ( SyncException $e ) {
			$this->assertStringContainsString( $why, $e->getMessage() );
		}
	}

	public function test_the_standard_set_passes(): void {
		// Tấm 02 có ảnh người đeo nên không nằm trong kho mã; ở đó plugin chỉ đo cỡ ảnh.
		foreach ( [ 1, 3, 4, 5, 6, 7, 8, 9 ] as $slot ) {
			PhotoStandard::check( self::approved( $slot ), $slot );
			$this->addToAssertionCount( 1 );
		}
		PhotoStandard::check( self::jpg( imagecreatetruecolor( 2000, 2000 ) ), 2 );
		PhotoStandard::check( 'bảng size, chỉ cho website', 10 );
	}

	public function test_what_is_not_of_the_standard_is_refused(): void {
		$this->refused( self::approved( 3 ), 1, 'giữa phía trên' );
		$this->refused( self::approved( 1 ), 3, 'góc trên bên phải' );
		$white = imagecreatetruecolor( 2000, 2000 );
		imagefill( $white, 0, 0, 0xFFFFFF );
		$this->refused( self::jpg( $white ), 5, 'logo Opalina' );
		$moved = imagecreatetruecolor( 2000, 2000 );
		imagefill( $moved, 0, 0, 0xFFFFFF );
		imagecopy( $moved, imagecreatefromstring( self::approved( 3 ) ), 0, 0, 40, 0, 1960, 2000 );
		$this->refused( self::jpg( $moved ), 3, 'lệch chỗ' );
		$grey = imagecreatefromstring( self::approved( 3 ) );
		imagefilledrectangle( $grey, 0, 1000, 1999, 1999, 0xE8DCC8 );
		imagefilledrectangle( $grey, 0, 0, 200, 1999, 0xE8DCC8 );
		$this->refused( self::jpg( $grey ), 3, 'nền trắng' );
		$small = imagescale( imagecreatefromstring( self::approved( 3 ) ), 1200, 1200 );
		$this->refused( self::jpg( $small ), 3, '2000 × 2000' );
		$this->refused( self::jpg( $small ), 2, '2000 × 2000' );
	}

	public function test_it_is_asked_for_until_the_owner_says_otherwise(): void {
		$row = [
			'skip' => '',
			'only' => '',
			'held' => '',
		];
		$this->assertTrue( ( new DecorConfig() )->strict() );
		$this->assertStringContainsString( 'chưa theo chuẩn', DecorRows::why_not( $row, 'both', false ) );
		( new DecorConfig() )->save_strict( false );
		$this->assertSame( '', DecorRows::why_not( $row, 'both', false ) );
		unset( $GLOBALS['opl_test_options'][ DecorConfig::OPTION ] );
	}
}
