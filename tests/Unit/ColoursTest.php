<?php
/**
 * Photos with a wider range of colours look the same after they went through GD.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Colours;
use Opalina\ShopeeSync\Catalog\Picture;
use PHPUnit\Framework\TestCase;

final class ColoursTest extends TestCase {

	/** Ba màu gốc (XYZ, D50) đúng như trong hồ sơ của Apple và Adobe. */
	const P3    = [ [ 0.51512, 0.24120, -0.00105 ], [ 0.29198, 0.69225, 0.04189 ], [ 0.15710, 0.06657, 0.78407 ] ];
	const ADOBE = [ [ 0.60974, 0.31111, 0.01947 ], [ 0.20528, 0.62567, 0.06087 ], [ 0.14919, 0.06322, 0.74457 ] ];
	const SRGB  = [ [ 0.43607, 0.22249, 0.01392 ], [ 0.38515, 0.71687, 0.09708 ], [ 0.14307, 0.06061, 0.71410 ] ];

	protected function setUp(): void {
		if ( ! Picture::available() ) {
			$this->markTestSkipped( 'Cần GD.' );
		}
	}

	private static function fixed( float ...$values ): string {
		$out = '';
		foreach ( $values as $value ) {
			$out .= pack( 'N', (int) round( $value * 65536 ) & 0xFFFFFFFF );
		}
		return $out;
	}

	/** Đường cong của sRGB, Display P3 cũng dùng. */
	private static function para(): string {
		return "para\0\0\0\0\0\3\0\0" . self::fixed( 2.4, 1 / 1.055, 0.055 / 1.055, 1 / 12.92, 0.04045 );
	}

	/**
	 * @param array<int,float[]> $base Red, green, blue.
	 */
	private static function icc( array $base, string $curve ): string {
		$parts = [];
		foreach ( [ 'r', 'g', 'b' ] as $i => $channel ) {
			$parts[ $channel . 'XYZ' ] = "XYZ \0\0\0\0" . self::fixed( ...$base[ $i ] );
			$parts[ $channel . 'TRC' ] = $curve;
		}
		$at   = 132 + 12 * count( $parts );
		$list = pack( 'N', count( $parts ) );
		$data = '';
		foreach ( $parts as $name => $part ) {
			$list .= $name . pack( 'NN', $at + strlen( $data ), strlen( $part ) );
			$data .= str_pad( $part, 4 * (int) ceil( strlen( $part ) / 4 ), "\0" );
		}
		return str_pad( str_repeat( "\0", 12 ) . 'mntrRGB XYZ ', 128, "\0" ) . $list . $data;
	}

	/** Cắt hồ sơ làm nhiều phần như máy ảnh vẫn làm. */
	private static function with_profile( string $jpeg, string $icc ): string {
		$parts = str_split( $icc, 100 );
		$out   = '';
		foreach ( $parts as $i => $part ) {
			$out .= "\xFF\xE2" . pack( 'n', 16 + strlen( $part ) ) . "ICC_PROFILE\0" . chr( $i + 1 ) . chr( count( $parts ) ) . $part;
		}
		return substr( $jpeg, 0, 2 ) . $out . substr( $jpeg, 2 );
	}

	/**
	 * @param array<int,int[]> $colours Colours side by side.
	 * @return resource
	 */
	private static function stripes( array $colours, int $side = 20 ) {
		$picture = imagecreatetruecolor( $side * count( $colours ), $side );
		foreach ( $colours as $i => $colour ) {
			imagefilledrectangle( $picture, $i * $side, 0, ( $i + 1 ) * $side - 1, $side, imagecolorallocate( $picture, $colour[0], $colour[1], $colour[2] ) );
		}
		return $picture;
	}

	/** @param resource $picture Picture. */
	private static function jpeg( $picture ): string {
		ob_start();
		imagejpeg( $picture, null, 98 );
		return (string) ob_get_clean();
	}

	/**
	 * @param array<int,int[]> $wanted  Colours side by side.
	 * @param resource         $picture Picture.
	 */
	private function assertStripes( array $wanted, $picture, int $side, int $near, string $what ): void {
		foreach ( $wanted as $i => $colour ) {
			$found = imagecolorat( $picture, (int) ( ( $i + 0.5 ) * $side ), intdiv( imagesy( $picture ), 2 ) );
			foreach ( [ 16, 8, 0 ] as $n => $shift ) {
				$this->assertEqualsWithDelta( $colour[ $n ], $found >> $shift & 255, $near, $what . ' ' . implode( ',', $colour ) );
			}
		}
	}

	/** Số đúng tính riêng, theo ma trận của CSS Color 4. */
	public function test_wide_colours_become_srgb(): void {
		$plain = self::jpeg( self::stripes( [ [ 0, 0, 0 ] ] ) );
		foreach ( [
			'Display P3' => [ self::icc( self::P3, self::para() ), [ [ 180, 60, 70 ], [ 60, 140, 90 ], [ 128, 128, 128 ], [ 255, 0, 0 ], [ 230, 200, 160 ], [ 255, 255, 255 ] ], [ [ 196, 47, 66 ], [ 0, 142, 85 ], [ 128, 128, 128 ], [ 255, 0, 0 ], [ 236, 199, 154 ], [ 255, 255, 255 ] ] ],
			'Adobe RGB'  => [ self::icc( self::ADOBE, "curv\0\0\0\0\0\0\0\1\x02\x33" ), [ [ 150, 80, 90 ], [ 90, 140, 110 ], [ 200, 200, 200 ] ], [ [ 170, 79, 90 ], [ 53, 141, 109 ], [ 201, 201, 201 ] ] ],
		] as $what => [ $icc, $from, $to ] ) {
			$tables = Colours::of( self::with_profile( $plain, $icc ) );
			$this->assertNotNull( $tables, $what );
			$picture = self::stripes( $from );
			Colours::fix( $picture, $tables );
			$this->assertStripes( $to, $picture, 20, 2, $what );
		}
	}

	public function test_a_curve_given_as_points(): void {
		$points = '';
		for ( $i = 0; $i < 1024; $i++ ) {
			$points .= pack( 'n', (int) round( 65535 * ( $i / 1023 ) ** 2.2 ) );
		}
		$curve   = "curv\0\0\0\0" . pack( 'N', 1024 ) . $points;
		$picture = self::stripes( [ [ 200, 200, 200 ], [ 150, 80, 90 ] ] );
		Colours::fix( $picture, Colours::of( self::with_profile( self::jpeg( $picture ), self::icc( self::ADOBE, $curve ) ) ) );
		$this->assertStripes( [ [ 201, 201, 201 ], [ 170, 79, 90 ] ], $picture, 20, 2, 'bảng điểm' );
	}

	public function test_other_pictures_are_left_alone(): void {
		$jpeg = self::jpeg( self::stripes( [ [ 180, 60, 70 ] ] ) );
		$this->assertNull( Colours::of( $jpeg ), 'Không có hồ sơ màu.' );
		$this->assertNull( Colours::of( self::with_profile( $jpeg, self::icc( self::SRGB, self::para() ) ) ), 'Đã là sRGB.' );
		foreach ( [ '', 'para', "curv\0\0\0\0\0\0\xFF\xFF\0", "para\0\0\0\0\0\x09\0\0", "mft2\0\0\0\0" ] as $broken ) {
			$this->assertNull( Colours::of( self::with_profile( $jpeg, self::icc( self::P3, $broken ) ) ), 'Hồ sơ hỏng: ' . bin2hex( $broken ) );
		}
		$whole = self::with_profile( $jpeg, self::icc( self::P3, self::para() ) );
		foreach ( [ 0, 3, 40, 130, 200, 300 ] as $length ) {
			$this->assertNull( Colours::of( substr( $whole, 0, $length ) ), 'Tệp cụt.' );
		}
		$this->assertNull( Colours::of( 'không phải ảnh' ) );
	}

	public function test_png_and_webp_carry_profiles_too(): void {
		$icc  = self::icc( self::P3, self::para() );
		$data = "ten\0\0" . gzcompress( $icc );
		$png  = "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . 'IHDR' . str_repeat( "\0", 17 ) . pack( 'N', strlen( $data ) ) . 'iCCP' . $data . 'crc.' . pack( 'N', 0 ) . 'IDATcrc.' . str_repeat( "\0", 12 );
		$this->assertSame( $icc, Colours::profile( $png ) );
		$webp = 'RIFF' . pack( 'V', 999 ) . 'WEBPVP8X' . pack( 'V', 10 ) . str_repeat( "\0", 10 ) . 'ICCP' . pack( 'V', strlen( $icc ) ) . $icc . 'VP8 ';
		$this->assertSame( $icc, Colours::profile( $webp ) );
	}

	/** Ảnh thật đi trọn đường: thêm nền, đổi màu, nén. */
	public function test_a_picture_sent_to_shopee_keeps_its_colours(): void {
		$bytes    = self::with_profile( self::jpeg( self::stripes( [ [ 180, 60, 70 ], [ 60, 140, 90 ] ], 600 ) ), self::icc( self::P3, self::para() ) );
		[ $sent ] = Picture::fit( $bytes );
		$this->assertSame( '', Colours::profile( $sent ) );
		$this->assertStripes( [ [ 196, 47, 66 ], [ 0, 142, 85 ] ], imagecreatefromstring( $sent ), 600, 4, 'ảnh gửi đi' );
		$bytes    = self::with_profile( self::jpeg( self::stripes( [ [ 180, 60, 70 ] ], 600 ) ), self::icc( self::P3, self::para() ) );
		[ $sent ] = Picture::fit( $bytes );
		$this->assertStripes( [ [ 196, 47, 66 ] ], imagecreatefromstring( $sent ), 600, 4, 'ảnh đã vuông sẵn cũng được đổi màu' );
	}
}
