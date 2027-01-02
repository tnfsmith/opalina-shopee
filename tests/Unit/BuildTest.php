<?php
/**
 * The construction of a piece, declared part by part: nothing is left for the AI to guess, and every order repeats it.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ai\PieceReader;
use Opalina\ShopeeSync\Catalog\Decor\Build;
use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use PHPUnit\Framework\TestCase;

final class BuildTest extends TestCase {

	/** Bông tai nụ #1544, xem trên ảnh chụp thật: bốn lá dẹp chụm một gốc, không phải chấm tròn. */
	const STUD = [
		'prong' => 'la',
		'count' => 4,
		'at'    => 'cheo',
		'head'  => 'chum',
		'cut'   => 'tron',
		'side'  => 'khong',
		'back'  => 'buom',
		'metal' => 'trang',
	];

	private static function job( array $more = [] ): array {
		return $more + [
			'type'  => MakePlan::EARRING,
			'same'  => false,
			'code'  => 'CIT',
			'stone' => '',
			'build' => '',
			'facts' => [ 'Two studs.' ],
			'parts' => self::STUD,
			'made'  => [],
		];
	}

	public function test_every_kind_of_piece_has_its_parts(): void {
		foreach ( array_keys( MakePlan::TYPES ) as $type ) {
			$fields = Build::fields( $type, 'CIT' );
			$this->assertSame( [], array_diff( $fields, array_keys( Build::PARTS ), [ 'count' ] ), $type );
			foreach ( [ 'prong', 'count', 'head', 'metal' ] as $field ) {
				$this->assertContains( $field, $fields );
			}
			$this->assertCount( count( $fields ), Build::missing( [], $fields, '' ), 'Chưa khai báo thì ô nào cũng thiếu.' );
			$this->assertNotContains( 'prong', Build::fields( $type, MakePlan::PLAIN ) );
		}
		foreach ( Build::PARTS as $field => [ $label, $kinds ] ) {
			$this->assertNotSame( '', $label );
			foreach ( $kinds as $key => [ $said, $words ] ) {
				$this->assertNotSame( Build::OTHER, $key );
				$this->assertMatchesRegularExpression( '/^[\x20-\x7EÉ]+$/u', $words, $field . ' ' . $key . ': lời cho AI viết tiếng Anh.' );
				$this->assertNotSame( '', $said );
			}
		}
	}

	public function test_nothing_is_left_to_guess(): void {
		$fields = Build::fields( MakePlan::EARRING, 'CIT' );
		$this->assertSame( [], Build::missing( self::STUD, $fields, '' ) );
		$this->assertSame( [ 'Kiểu chấu giữ đá chủ' ], Build::missing( array_diff_key( self::STUD, [ 'prong' => 1 ] ), $fields, 'bốn chấu' ), 'Ghi thêm không thay được ô chưa chọn.' );
		$rim = Build::clean( [ 'prong' => 'vien', 'head' => 'kin' ] + self::STUD, $fields );
		$this->assertSame( [ false, false, [] ], [ isset( $rim['count'] ), isset( $rim['at'] ), Build::missing( $rim, $fields, '' ) ], 'Viền kín thì không có số chấu.' );
		$other = [ 'prong' => Build::OTHER ] + self::STUD;
		$this->assertNotSame( [], Build::missing( $other, $fields, '' ), 'Chọn Khác thì phải tả.' );
		$this->assertSame( [], Build::missing( $other, $fields, 'chấu hình cánh hoa' ) );
		$this->assertSame( [ 'count' => 6 ], Build::clean( [ 'prong' => 'x', 'count' => '6', 'at' => [ 'cheo' ], 'band' => 'phang', 'head' => 7 ], $fields ), 'Chỉ nhận điều có trong danh sách của loại món đó.' );
		$this->assertSame( [], Build::clean( [ 'count' => 99 ], $fields ) );
		$this->assertSame( [], Build::clean( 'la', $fields ) );
	}

	public function test_the_owners_words_do_not_say_the_opposite(): void {
		$this->assertSame( [ 'ghi "chấu tròn" mà Kiểu chấu chọn "Lá dẹp"' ], Build::against( self::STUD, '4 Chấu tròn nhỏ giữ mỗi viên' ) );
		$this->assertSame( [ 'ghi "6 chấu" mà Số chấu chọn 4' ], Build::against( self::STUD, '6 chấu mảnh' ) );
		$this->assertSame( [ 'ghi "lá dẹp" mà Kiểu chấu chọn "Thanh tròn"' ], Build::against( [ 'prong' => 'tron' ] + self::STUD, 'dải lá dẹp' ) );
		foreach ( [ '', '4 chấu, chốt cánh bướm', 'chấu lá dẹp, đầu chấu nhỏ bo tròn', 'không phải chấu tròn', 'chấu lá dẹp, không phải chấu thanh tròn', 'đá nhỏ trên vai nhẫn giữ bằng 2 chấu hạt', '12 viên đá nhỏ quanh cổ tròn' ] as $note ) {
			$this->assertSame( [], Build::against( self::STUD, $note ), $note );
		}
		$this->assertSame( [], Build::against( [ 'prong' => Build::OTHER ] + self::STUD, 'chấu tròn có khía' ), 'Chọn Khác thì lời tả là khai báo.' );
	}

	public function test_a_flat_leaf_is_never_told_to_become_a_dot(): void {
		$sent = [ 'photos' => 2, 'base' => true, 'detail' => true, 'made' => false, 'frame' => true, 'colour' => true ];
		$leaf = MakePlan::words( self::job(), 1, $sent );
		foreach ( [ 'DECLARED BY THE SHOP', 'FLAT LEAF PRONGS', 'Exactly 4 prongs on EACH main stone', 'OPEN SETTING, ONE ROOT', 'NO small side stones', 'butterfly clutch', 'Picture 3 is an ENLARGED PART', 'Picture 4 is an approved', 'Picture 5 shows', 'never copy them' ] as $part ) {
			$this->assertStringContainsString( $part, $leaf );
		}
		foreach ( [ 'round silver dot', 'HALF the width', 'ROUND BAR PRONGS' ] as $part ) {
			$this->assertStringNotContainsString( $part, $leaf );
		}
		$bar = MakePlan::words( self::job( [ 'parts' => [ 'prong' => 'tron', 'head' => 'de' ] + self::STUD ] ), 1, $sent );
		$this->assertStringContainsString( 'ROUND BAR PRONGS', $bar );
		$this->assertStringNotContainsString( 'FLAT LEAF PRONGS', $bar );
		$none = MakePlan::words( self::job( [ 'parts' => [] ] ), 1, $sent );
		$this->assertStringNotContainsString( 'DECLARED', $none );
		$this->assertStringContainsString( 'a flat strip stays a flat strip', $none, 'Chưa khai báo thì giữ kiểu chấu của ảnh chụp.' );
	}

	public function test_every_order_repeats_the_declaration(): void {
		$job = self::job( [ 'build' => 'đầu chấu hơi vuông' ] );
		foreach ( [ PieceReader::study( $job, 3 ), PieceReader::trial( [ 'detail' => true ] + $job, 3, true ), MakePlan::correction( $job, 1, 'x', true, true ) ] as $text ) {
			$this->assertStringContainsString( 'FLAT LEAF PRONGS', $text );
			$this->assertStringContainsString( 'đầu chấu hơi vuông', $text );
		}
		$this->assertStringContainsString( 'Picture 3 is an ENLARGED PART', MakePlan::correction( $job, 1, 'x', true, true ) );
		$this->assertStringContainsString( 'Picture 3 is an enlarged part', PieceReader::trial( [ 'detail' => true ] + $job, 3, true ) );
		$this->assertStringContainsString( '"prong" = another KIND', PieceReader::trial( $job, 2, false ) );
		$this->assertTrue( PieceReader::judged( '{"faults":[{"kind":"prong","said":"Chấu tròn, món thật lá dẹp.","fix":"x"}]}' )[0]['bad'] );
	}

	public function test_the_reader_names_the_kinds(): void {
		$text = PieceReader::study( self::job( [ 'parts' => [] ] ), 2 );
		foreach ( [ '"prong" = one of: "la" FLAT LEAF', '"back" = one of', '"detail"', 'never guess' ] as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		$this->assertStringNotContainsString( '"bail" = one of', $text );
		$piece = PieceReader::learnt( '{"facts":["Two studs."],"parts":{"prong":"la","count":4,"head":null,"bail":"gap","at":"lung tung"},"detail":{"n":2,"box":[40,30,55,48]}}', [ 21, 22 ], true, Build::fields( MakePlan::EARRING, 'CIT' ) );
		$this->assertSame( [ 'prong' => 'la', 'count' => 4 ], $piece['parts'], 'Chỗ AI không chắc thì để trống cho người điền.' );
		$this->assertSame( [ 22, [ 0.4, 0.3, 0.55, 0.48 ] ], $piece['detail'] );
		$this->assertNull( PieceReader::learnt( '{"facts":["Two studs."],"detail":{"n":9,"box":[1,2,3,4]}}', [ 21 ] )['detail'] );
	}

	public function test_what_was_read_under_another_idea_is_read_again(): void {
		$job = self::job( [ 'state' => MakeStore::ASK, 'piece' => [ 'facts' => [ 'x' ], 'parts' => array_reverse( self::STUD ) ] ] );
		$this->assertArrayHasKey( 'piece', MakeStore::built( $job, self::STUD, '', false ), 'AI đọc đúng thì vẽ luôn.' );
		$this->assertArrayNotHasKey( 'piece', MakeStore::built( $job, [ 'prong' => 'tron' ] + self::STUD, '', false ) );
		$this->assertArrayNotHasKey( 'piece', MakeStore::built( $job, self::STUD, 'thêm một điều', false ) );
		$this->assertArrayNotHasKey( 'piece', MakeStore::built( [ 'made' => [ 1 => [ 'file' => 'a' ] ] ] + $job, self::STUD, '', false ) );
		$new = MakeStore::built( $job, self::STUD, '', false );
		$this->assertSame( [ MakeStore::DRAW, true, self::STUD, [] ], [ $new['state'], $new['sure'], $new['parts'], $new['made'] ] );
	}

	public function test_the_table_is_filled_from_the_declaration(): void {
		$rows = MakePlan::rows( MakePlan::EARRING, 'CIT', 'Bông Tai Nụ Citrine 4 Li', [], [], '', self::STUD );
		$this->assertSame( [ [ 'Kiểu chốt', 'Cánh bướm' ], [ 'Giác cắt', 'Tròn' ] ], [ $rows[1], $rows[3] ] );
		$this->assertSame( [ 'Đá viền', 'Không có' ], MakePlan::rows( MakePlan::PENDANT, 'CIT', 'Mặt Dây Citrine', [], [], '', [ 'side' => 'khong' ] )[3] );
	}

	public function test_the_closest_approved_set(): void {
		$models = [];
		foreach ( [ 5 => 'Nhẫn Citrine 7 Li', 6 => 'Bông Tai Nụ Peridot 5 Li', 7 => 'Bông Tai Nụ Garnet 4 Li', 8 => 'Bông Tai Nụ Citrine 4 Li' ] as $id => $name ) {
			$models[ $id ] = [ 'name' => $name, 'type' => MakePlan::type( $name ), 'code' => MakePlan::stone( $name ), 'form' => MakePlan::form( $name ), 'size' => MakePlan::size( $name ) ];
		}
		$this->assertSame( [ 'twins' => [ 7 ], 'peers' => [ 7, 8, 6 ] ], MakeStore::near( $models, 'Bông Tai Nụ Citrine 4 Li – Bạc S925' ) );
	}
}
