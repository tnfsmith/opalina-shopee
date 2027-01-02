<?php
/**
 * The AI draws the nine pictures of new products: what it is told, what it is sent, and what the machine refuses.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ai\AiClient;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\ImageCheck;
use Opalina\ShopeeSync\Ai\PieceReader;
use Opalina\ShopeeSync\Ai\SetMaker;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\MakePhoto;
use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\PhotoStandard;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Support\PhotoException;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class SetMakerTest extends TestCase {

	protected function setUp(): void {
		ini_set( 'memory_limit', '512M' ); // Mỗi lượt mở cùng lúc vài ảnh lớn.
	}

	private static function approved( int $slot ): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/trang-tri/t75/duyet/' . ReadySet::number( $slot ) . '.jpg' );
	}

	/** @param resource $picture Picture. */
	private static function png( $picture ): string {
		ob_start();
		imagepng( $picture );
		return (string) ob_get_clean();
	}

	public function test_names_say_type_stone_and_size(): void {
		foreach ( [
			'Nhẫn Moissanite Xanh Lá 7 Li – Bạc S925'       => [ MakePlan::RING, 'MSG', '7 mm' ],
			'Bông Tai Nụ Citrine Thiên Nhiên 4 Li'          => [ MakePlan::EARRING, 'CIT', '4 mm' ],
			'Mặt Dây 4 Cánh Hoa Garnet Thiên Nhiên 6 Li'    => [ MakePlan::PENDANT, 'GAR', '6 mm' ],
			'Dây Chuyền Xuyên Tâm Ngọc Trai Biển 8 Li'      => [ MakePlan::CHAIN, 'PRL', '8 mm' ],
			'Lắc Tay Cỏ Bốn Lá Ngọc Trai Biển 8 Li'         => [ MakePlan::BRACELET, 'PRL', '8 mm' ],
		] as $name => $want ) {
			$this->assertSame( $want, [ MakePlan::type( $name ), MakePlan::stone( $name ), MakePlan::size( $name ) ], $name );
		}
		$this->assertSame( MakePlan::form( 'Nhẫn Citrine Thiên Nhiên 7 Li' ), MakePlan::form( 'Nhẫn Moissanite Xanh Lá 7 Li' ), 'Cùng dáng, chỉ khác đá.' );
		$this->assertNotSame( MakePlan::form( 'Mặt Dây 4 Cánh Hoa Garnet 6 Li' ), MakePlan::form( 'Mặt Dây 3 Cánh Hoa Garnet 6 Li' ) );
	}

	public function test_papers_follow_the_stone(): void {
		$this->assertSame( [ 'gra', 'gra', 'dojilab', 'dojilab', '' ], array_map( [ MakePlan::class, 'paper' ], [ 'MSW', 'MSG', 'GAR', 'PRL', MakePlan::PLAIN ] ) );
		$models = [
			1 => [ 'type' => MakePlan::RING, 'code' => 'MSW' ],
			2 => [ 'type' => MakePlan::EARRING, 'code' => 'CIT' ],
			3 => [ 'type' => MakePlan::EARRING, 'code' => 'MSG' ],
		];
		$from = static function ( string $type, string $code, string $name = '' ) use ( $models ): array {
			return array_values( MakeStore::shared( $models, $type, $code, $name ) );
		};
		$this->assertSame( [ [ 3, 3 ], [ 1, 1 ], [ 2, 2 ], [] ], [ $from( MakePlan::EARRING, 'MSW' ), $from( MakePlan::RING, 'MSG' ), $from( MakePlan::RING, 'AME' ), $from( MakePlan::PENDANT, 'MSW' ) ], 'GRA phải đúng loại trang sức, DOJILAB dùng chung.' );
		$this->assertSame( [ [ 1, '09-gra-day-chuyen.jpg' ], [ 1, '09-gra-lac-tay.jpg' ] ], [ $from( MakePlan::CHAIN, 'MSW' ), $from( MakePlan::BRACELET, 'MSG' ) ], 'Dây chuyền, lắc tay Moissanite dùng tấm 09 dựng sẵn trong plugin.' );
		$this->assertSame( [], array_values( MakeStore::shared( [ 2 => $models[2] ], MakePlan::CHAIN, 'MSW', '' ) ), 'Chưa có tấm gói quà GRA thì chưa đủ.' );
		$this->assertSame( [ 'dojilab', '', '', '', 'dojilab' ], [ MakePlan::paper( MakePlan::OTHER, 'Nhẫn Ruby 6 Li – Bạc S925' ), MakePlan::paper( MakePlan::OTHER, 'Nhẫn Ruby Nhân Tạo 6 Li' ), MakePlan::paper( MakePlan::OTHER, 'Nhẫn Đá Hồng 6 Li' ), MakePlan::paper( 'TPZ', 'Mặt Dây Topaz Nhân Tạo' ), MakePlan::paper( 'GAR', 'Mặt Dây Garnet – Bạc S925 Viền Đá CZ' ) ], 'Không hứa phiếu DOJILAB cho đá nhân tạo.' );
	}

	public function test_the_pictures_the_plugin_brings_are_up_to_standard(): void {
		foreach ( MakePlan::GRA as $file ) {
			$bytes = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/chuan/' . $file );
			$this->assertSame( [ 2000, 2000, IMAGETYPE_JPEG ], array_slice( (array) getimagesizefromstring( $bytes ), 0, 3 ), $file );
			$this->assertLessThan( 2000000, strlen( $bytes ) );
			PhotoStandard::check( $bytes, 9 );
		}
	}

	public function test_every_line_has_its_frames(): void {
		$models = [];
		foreach ( [
			1548 => 'Mặt Dây Moissanite Trắng 5 Li',
			1535 => 'Mặt Dây 3 Cánh Hoa Moissanite Trắng 4 Li',
			1530 => 'Mặt Dây 4 Cánh Hoa Garnet Thiên Nhiên 6 Li',
			3223 => 'Mặt Dây Vỏ Ốc Ngọc Trai Biển 8 Li',
			1540 => 'Dây Chuyền Xuyên Tâm Ngọc Trai Biển 8 Li',
			1539 => 'Dây Chuyền Xuyên Tâm Ngọc Trai Biển 8 Li',
			2740 => 'Dây Chuyền Mắc Xích & Dây Chuyền Chấm Bi',
			1520 => 'Nhẫn Moissanite Xanh Lá 7 Li',
			1521 => 'Nhẫn Citrine Thiên Nhiên 7 Li',
		] as $id => $name ) {
			$models[ $id ] = [ 'name' => $name, 'type' => MakePlan::type( $name ), 'code' => MakePlan::stone( $name ), 'form' => MakePlan::form( $name ), 'size' => MakePlan::size( $name ) ];
		}
		$first = static function ( string $name ) use ( $models ): int {
			return MakeStore::near( $models, $name )['peers'][0];
		};
		$this->assertSame(
			[ 3223, 1530, 1535, 1539, 2740, 1521, 1521 ],
			array_map( $first, [ 'Mặt Dây Giọt Nước Ngọc Trai Biển 9 Li', 'Mặt Dây 5 Cánh Hoa Ruby 6 Li', 'Mặt Dây 3 Cánh Hoa Topaz 4 Li', 'Dây Chuyền Ngọc Trai Biển 7 Li', 'Dây Chuyền Mắt Xoắn 2 Li', 'Nhẫn Ngọc Trai 8 Li', 'Nhẫn Garnet 7 Li' ] )
		);
		foreach ( MakePlan::LINES as $type => $groups ) {
			$this->assertArrayHasKey( $type, MakePlan::TYPES );
			$this->assertSame( [], array_diff( array_keys( $groups ), array_keys( MakePlan::GROUPS ) ) );
		}
	}

	public function test_the_table_fits_pearls_and_plain_silver(): void {
		$this->assertSame( [ [ 'Ngọc chủ', 'Ngọc trai biển' ], [ 'Chất liệu', '' ], [ 'Kiểu dáng', '' ], [ 'Nguồn gốc', 'Nuôi cấy nước mặn' ] ], MakePlan::rows( MakePlan::PENDANT, 'PRL', 'Mặt Dây Hoa Ngọc Trai Biển 8 Li', [], [] ) );
		$this->assertSame( [ 'Nguồn gốc', '' ], MakePlan::rows( MakePlan::EARRING, 'PRL', 'Bông Tai Ngọc Trai 7 Li', [], [] )[3], 'Tên không ghi ngọc trai biển thì để trống.' );
		$this->assertSame( [ [ 'Kiểu dáng', '' ], [ 'Cỡ nhẫn', '' ], [ 'Chất liệu', '' ], [ 'Kiểu đai', 'Mặt ngoài phẳng' ] ], MakePlan::rows( MakePlan::RING, MakePlan::PLAIN, 'Nhẫn Trơn Bạc S925', [], [], '', [ 'band' => 'phang' ] ) );
		$this->assertSame( 'Kiểu dây', MakePlan::rows( MakePlan::CHAIN, MakePlan::PLAIN, 'Dây Chuyền Mắc Xích', [], [] )[0][0] );
	}

	public function test_the_table_leaves_unknown_things_empty(): void {
		$rows = MakePlan::rows( MakePlan::RING, 'CIT', 'Nhẫn Citrine Thiên Nhiên 7 Li', [ [ 'name' => 'Chất liệu', 'values' => [ 'Bạc S925 xi bạch kim' ] ] ], [ 'Size 8', 'Size 12', 'Size 17' ] );
		$this->assertSame( [ [ 'Đá chủ', 'Citrine thiên nhiên' ], [ 'Cỡ nhẫn', 'Size 8 đến 17' ], [ 'Chất liệu', 'Bạc S925 xi bạch kim' ], [ 'Giác cắt', '' ] ], $rows );
		$this->assertSame( [ 3, 5, 7, 3 ], [ MakePlan::ruled( MakePlan::RING, 'CIT' ), MakePlan::ruled( MakePlan::BRACELET, 'PRL' ), MakePlan::ruled( MakePlan::CHAIN, MakePlan::PLAIN ), MakePlan::ruled( MakePlan::RING, MakePlan::PLAIN ) ] );
	}

	public function test_what_the_ai_is_told(): void {
		$job  = [ 'type' => MakePlan::RING, 'same' => false, 'code' => 'CIT', 'stone' => '', 'build' => '6 chấu' ];
		$sent = [ 'photos' => 2, 'made' => true, 'frame' => true, 'colour' => true ];
		$text = MakePlan::words( $job, 6, $sent, 'the prongs were too thick' );
		foreach ( [ '6 chấu', 'Picture 3', 'Picture 4', 'the prongs were too thick', 'No text, no logo' ] as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		$same = MakePlan::words( [ 'same' => true ] + $job, 3, [ 'photos' => 0, 'made' => false ] + $sent );
		$this->assertStringContainsString( 'Change ONLY the material of the main stone', $same );
		foreach ( [ $text, $same ] as $one ) {
			$this->assertStringNotContainsStringIgnoringCase( 'opalina', $one );
		}
	}

	public function test_the_clutch_is_not_part_of_the_setting(): void {
		$sent = [ 'photos' => 2, 'made' => false, 'frame' => true, 'colour' => true ];
		$job  = [ 'type' => MakePlan::EARRING, 'same' => false, 'code' => 'CIT', 'stone' => '', 'build' => '' ];
		$this->assertStringContainsString( 'never beads, balls or extra prongs', MakePlan::words( $job, 3, $sent ) );
		$this->assertStringNotContainsString( 'clutch', MakePlan::words( [ 'type' => MakePlan::RING ] + $job, 3, $sent ) );
		$rows = MakePlan::rows( MakePlan::EARRING, 'CIT', 'Bông Tai Nụ Citrine 4 Li', [], [], '4 chấu tròn nhỏ giữ mỗi viên, không có đá tấm, chốt cánh bướm' );
		$this->assertSame( [ 'Kiểu chốt', 'Cánh bướm' ], $rows[1], 'Đã đếm trên hàng thật thì điền sẵn.' );
	}

	public function test_a_mix_of_models_says_nothing_about_one(): void {
		$job = [ 'model' => 'x/cu', 'made' => [ 3 => [ 'file' => 'a' ], 1 => [ 'file' => 'b' ] ] ];
		$this->assertSame( [], MakeStore::mixed( $job ), 'Bộ vẽ trước 0.51.0 không ghi model từng tấm.' );
		$job = MakeStore::drawn_by( $job, AiConfig::IMAGE_MODEL, 'max' );
		$this->assertSame( [ AiConfig::IMAGE_MODEL, 'max', 'x/cu', [ 1, 3 ] ], [ $job['model'], $job['quality'], $job['made'][3]['model'], MakeStore::mixed( $job ) ] );
		$job['made'] = [ 1 => [ 'model' => AiConfig::IMAGE_MODEL, 'quality' => 'max' ], 3 => [ 'model' => AiConfig::IMAGE_MODEL, 'quality' => 'high' ] ];
		$this->assertSame( [ 3 ], MakeStore::mixed( $job ), 'Khác chất lượng cũng là khác.' );
	}

	public function test_a_photo_is_retouched_and_not_drawn_anew(): void {
		$job  = [ 'type' => MakePlan::EARRING, 'same' => false, 'code' => 'CIT', 'stone' => '', 'build' => '', 'facts' => [ 'Four prongs form an open V.' ] ];
		$sent = [ 'photos' => 3, 'base' => true, 'made' => false, 'frame' => true, 'colour' => true ];
		$text = MakePlan::words( $job, 1, $sent );
		foreach ( [ 'RETOUCH THIS PHOTOGRAPH', 'Picture 4 is an approved', 'Picture 5 shows', 'same camera angle', '- Four prongs form an open V.' ] as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		$this->assertStringNotContainsString( MakePlan::ANGLES[ MakePlan::EARRING ][1], $text, 'Góc là góc của ảnh chụp, không phải của khuôn.' );
		$new = MakePlan::words( $job, 3, [ 'base' => false ] + $sent );
		$this->assertStringContainsString( MakePlan::ANGLES[ MakePlan::EARRING ][3], $new );
		$this->assertStringNotContainsString( 'RETOUCH', $new );
		$this->assertSame( [ 1, 5, 3, 6, 7 ], SetMaker::order( [ 5, 1 ] ), 'Góc có ảnh chụp làm trước.' );
	}

	public function test_one_place_is_corrected_and_the_rest_stays(): void {
		$text = MakePlan::correction( [ 'type' => MakePlan::EARRING, 'build' => '4 chấu', 'facts' => [ 'One post.' ] ], 2, 'Remove the second post of the left stud.' );
		foreach ( [ 'CORRECT ONLY THIS: Remove the second post', 'next 2 pictures are photographs', 'Everything else stays exactly', '- One post.', '4 chấu', 'No text, no logo' ] as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		$this->assertStringContainsString( 'Picture 2 is a photograph', MakePlan::correction( [ 'type' => MakePlan::RING, 'build' => '', 'facts' => [] ], 1, 'x' ) );
	}

	public function test_the_photos_are_cut_close(): void {
		foreach ( [
			[ [ 0.2, 0.4, 0.7, 0.6 ], [ 240, 1680, 2560, 2560 ] ],
			[ [ 0.0, 0.0, 0.2, 0.1 ], [ 0, 0, 1024, 1024 ] ],
			[ [ 0.0, 0.0, 1.0, 1.0 ], [ 0, 0, 4000, 6000 ] ],
		] as [ $box, $want ] ) {
			[ $left, $top, $width, $height ] = CutStore::window( 4000, 6000, $box );
			$this->assertEqualsWithDelta( [ $want[2], $want[3] ], [ $width, $height ], 1 );
			$this->assertTrue( $left >= 0 && $top >= 0 && $left + $width <= 4000 && $top + $height <= 6000, 'Không cắt ra ngoài ảnh.' );
			$this->assertTrue( $left <= $box[0] * 4000 && $left + $width >= $box[2] * 4000 && $top <= $box[1] * 6000 && $top + $height >= $box[3] * 6000, 'Còn trọn khung.' );
		}
	}

	public function test_the_closer_look_shows_one_of_a_pair(): void {
		$this->assertSame( [ 352, 1056, 896, 2688 ], CutStore::tight( 4000, 6000, [ 0.1, 0.2, 0.3, 0.6 ] ) );
		$this->assertSame( [ 0, 0, 4000, 6000 ], CutStore::tight( 4000, 6000, [ 0.0, 0.0, 1.0, 1.0 ] ) );
		$read = static function ( array $box, bool $pair ): array {
			return PieceReader::learnt( (string) json_encode( [ 'facts' => [ 'Four prongs.' ], 'photos' => [ [ 'n' => 1, 'box' => [ 10, 20, 90, 60 ] ] ], 'pictures' => [ '7' => [ 'n' => 1, 'box' => $box ] ] ] ), [ 21 ], $pair )['base'];
		};
		$this->assertSame( [], $read( [ 12, 20, 88, 60 ], true ), 'Cả đôi thì trùng góc với tấm khác.' );
		$this->assertArrayHasKey( 7, $read( [ 12, 20, 45, 60 ], true ) );
		$this->assertArrayHasKey( 7, $read( [ 12, 20, 88, 60 ], false ) );
		$job = [ 'type' => MakePlan::EARRING, 'build' => '', 'facts' => [ 'Four prongs.' ] ];
		$this->assertStringContainsString( 'exactly ONE earring', PieceReader::trial( [ 'slot' => 7 ] + $job, 1, true ) );
		$this->assertStringNotContainsString( 'exactly ONE earring', PieceReader::trial( [ 'slot' => 5 ] + $job, 1, true ) );
		$this->assertStringNotContainsString( 'exactly ONE earring', PieceReader::trial( [ 'slot' => 7, 'type' => MakePlan::RING ] + $job, 1, true ) );
	}

	/** Khuôn dẹt của mẫu khác không được làm món cao hơn bị nhỏ đi (#1544 theo khuôn #1525). */
	public function test_the_piece_fills_the_frame(): void {
		[ $left, $top, $side ] = MakePhoto::place( [ 0.1, 0.1, 0.9, 0.78 ], [ 0.06, 0.34, 0.94, 0.64 ], 6 );
		$this->assertEqualsWithDelta( 1520, 0.8 * $side, 1 );
		$this->assertTrue( $left + 0.1 * $side >= 80 && $top + 0.1 * $side >= 300 && $left + 0.9 * $side <= 1920 && $top + 0.78 * $side <= 1920 );
		$same = MakePhoto::place( [ 0.2, 0.15, 0.8, 0.85 ], [ 0.2, 0.15, 0.8, 0.85 ], 7 );
		$this->assertEqualsWithDelta( [ 0, 0, 2000 ], $same, 1, 'Cùng dáng với khuôn thì giữ nguyên cỡ.' );
	}

	public function test_what_the_ai_reads_from_the_photos(): void {
		$answer = [
			'facts'    => [ 'Four prongs.', '', 7 ],
			'said'     => [ 'Bốn chấu.' ],
			'photos'   => [ [ 'n' => 1, 'box' => [ 10, 20, 60, 50 ] ], [ 'n' => 2, 'box' => [ 0.1, 0.2, 0.6, 0.5 ] ], [ 'n' => 3, 'box' => null ], [ 'n' => 9, 'box' => [ 1, 2, 3, 4 ] ] ],
			'pictures' => [ '1' => [ 'n' => 1 ], '3' => [ 'n' => 3 ], '5' => [ 'n' => 2 ], '6' => [ 'n' => 1 ], '7' => [ 'n' => 2, 'box' => [ 10, 20, 40, 50 ] ] ],
		];
		$piece = PieceReader::learnt( (string) json_encode( $answer ), [ 21, 22, 23 ] );
		$this->assertSame( [ 'Four prongs.' ], $piece['facts'] );
		$this->assertSame( [ 21 => [ 0.1, 0.2, 0.6, 0.5 ], 22 => [ 0.1, 0.2, 0.6, 0.5 ], 23 => null ], $piece['box'] );
		$this->assertSame( [ 1 => [ 21, [ 0.1, 0.2, 0.6, 0.5 ] ], 5 => [ 22, [ 0.1, 0.2, 0.6, 0.5 ] ], 7 => [ 22, [ 0.1, 0.2, 0.4, 0.5 ] ] ], $piece['base'], 'Một ảnh chỉ làm một góc; ảnh không thấy trọn món thì bỏ.' );
		$job = [ 'photos' => [ 21, 22, 23 ], 'piece' => $piece ];
		$this->assertSame( [ 23, [ 0.0, 0.0, 1.0, 1.0 ] ], MakeStore::based( $job, 3, '23' )['piece']['base'][3] );
		$this->assertArrayNotHasKey( 1, MakeStore::based( $job, 1, 'new' )['piece']['base'] );
		$this->assertSame( [ $job, $job, $job ], [ MakeStore::based( $job, 1, '' ), MakeStore::based( $job, 1, '99' ), MakeStore::based( $job, 7, '22' ) ] );
		$this->expectException( SyncException::class );
		PieceReader::learnt( '{"facts":[]}', [ 21 ] );
	}

	public function test_the_second_pair_of_eyes(): void {
		$faults = PieceReader::judged( '{"faults":[{"kind":"count","said":"Năm chấu.","fix":"Four prongs."},{"kind":"small","said":"Hơi sáng."},{"kind":"extra"},{"kind":["count"],"said":"Hơi sáng."},"x",{"kind":"turned","said":"Quay ngược."}]}' );
		$this->assertSame( [ [ true, 'Năm chấu.', 'Four prongs.', false ], [ false, 'Hơi sáng.', '', false ], [ false, 'Hơi sáng.', '', false ], [ true, 'Quay ngược.', '', true ] ], array_map( 'array_values', $faults ) );
		$this->assertSame( [], PieceReader::judged( '{"faults":[]}' ) );
		$job = [ 'type' => MakePlan::EARRING, 'build' => '4 chấu', 'facts' => [ 'Four prongs.' ], 'slot' => 7 ];
		$this->assertStringContainsString( 'only one piece of a pair', PieceReader::trial( $job, 2, true ) );
		$this->assertStringNotContainsString( 'retouched from', PieceReader::trial( $job, 1, false ) );
		foreach ( [ PieceReader::study( $job, 3 ), PieceReader::trial( $job, 2, true ) ] as $text ) {
			$this->assertStringContainsString( '4 chấu', $text );
			$this->assertStringNotContainsStringIgnoringCase( 'opalina', $text );
		}
		$this->expectException( SyncException::class );
		PieceReader::judged( '{"ok":true}' );
	}

	public function test_people_are_never_sent(): void {
		$GLOBALS['opl_test_meta'] = [];
		foreach ( [ 1 => PhotoRole::WORN, 2 => PhotoRole::BOX, 3 => PhotoRole::ITEM ] as $photo => $role ) {
			PhotoRole::set( $photo, $role );
		}
		$this->assertSame( [ 3, 2 ], SetMaker::usable( [ 1, 2, 3, 4 ] ), 'Ảnh chưa ai xem cũng không gửi.' );
	}

	public function test_a_picture_is_asked_for_and_read(): void {
		$asked  = [];
		$client = static function ( string $answer ) use ( &$asked ): AiClient {
			return new AiClient(
				'https://ai.test/v1',
				'k',
				'm',
				static function ( $method, $url, $body ) use ( $answer, &$asked ) {
					$asked[] = [ $method, $url, json_decode( (string) $body, true ) ];
					return [ 200, $answer ];
				}
			);
		};
		$png = self::png( imagecreatetruecolor( 8, 8 ) );
		$this->assertSame( $png, $client( (string) json_encode( [ 'data' => [ [ 'b64_json' => base64_encode( $png ) ] ] ] ) )->draw( 'vẽ', [ 'a', 'b' ], AiConfig::IMAGE_MODEL ) );
		$this->assertSame( [ 'POST', 'https://ai.test/v1/images/generations?response_format=b64_json' ], array_slice( $asked[0], 0, 2 ) );
		$this->assertSame( [ AiConfig::IMAGE_MODEL, 'vẽ', [ 'data:image/jpeg;base64,YQ==', 'data:image/jpeg;base64,Yg==' ] ], [ $asked[0][2]['model'], $asked[0][2]['prompt'], $asked[0][2]['images'] ] );
		$this->assertSame( [ 'background', 'images', 'model', 'prompt', 'quality' ], self::sorted( array_keys( $asked[0][2] ) ), 'Gửi size, n hay output_format thì 9Router đi đường vòng.' );
		$this->assertSame( AiConfig::QUALITY, $asked[0][2]['quality'] );
		$client( (string) json_encode( [ 'data' => [ [ 'b64_json' => base64_encode( $png ) ] ] ] ) )->draw( 'vẽ', [ 'a' ], AiConfig::IMAGE_MODEL, 'max' );
		$client( (string) json_encode( [ 'data' => [ [ 'b64_json' => base64_encode( $png ) ] ] ] ) )->draw( 'vẽ', [ 'a' ], 'openai/gpt-image-2.6-sunburst', 'max' );
		$this->assertSame( [ 'original', '2048x2048', false ], [ $asked[1][2]['image_detail'], $asked[1][2]['size'], isset( $asked[2][2]['image_detail'] ) ], 'Đường vòng mới nhận cỡ ảnh và cách đọc ảnh mẫu.' );
		$asked = [];
		$this->assertSame( [ 'a/ve', 'b/ve' ], $client( '{"data":[{"id":"b/ve"},{"id":"a/ve"},{"id":"b/ve"}]}' )->image_models() );
		foreach ( [ '{"data":[]}', '{"data":[{"b64_json":"khong phai anh"}]}' ] as $answer ) {
			try {
				$client( $answer )->draw( 'vẽ', [ 'a' ], 'x/ve' );
				$this->fail( 'Không có ảnh thì phải báo.' );
			} catch ( SyncException $e ) {
				$this->assertTrue( $e->is_retryable() );
				$this->assertStringContainsString( 'x/ve không trả ảnh về', $e->getMessage() );
			}
		}
	}

	/**
	 * @param string[] $names Names.
	 * @return string[]
	 */
	private static function sorted( array $names ): array {
		sort( $names );
		return $names;
	}

	private static function gateway( int $status, string $answer, array &$asked = [] ): AiClient {
		return new AiClient(
			'https://ai.test/v1',
			'k',
			'm',
			static function ( $method, $url, $body, $key, $timeout ) use ( $status, $answer, &$asked ) {
				$asked[] = (array) json_decode( (string) $body, true ) + [ 'timeout' => $timeout ];
				return [ $status, $answer ];
			}
		);
	}

	public function test_the_quality_goes_along(): void {
		$png   = base64_encode( self::png( imagecreatetruecolor( 12, 8 ) ) );
		$asked = [];
		$ai    = self::gateway( 200, (string) json_encode( [ 'data' => [ [ 'b64_json' => $png ] ], 'usage' => [ 'input_tokens' => 900, 'output_tokens' => 6200 ] ] ), $asked );
		foreach ( array_keys( AiConfig::QUALITIES ) as $quality ) {
			$ai->draw( 'vẽ', [ 'a' ], AiConfig::IMAGE_MODEL, $quality );
			$this->assertSame( [ $quality, AiClient::DRAWING[ $quality ] ], [ end( $asked )['quality'], end( $asked )['timeout'] ] );
			$this->assertLessThan( SetMaker::LONGEST, AiClient::DRAWING[ $quality ], 'Chờ ảnh phải xong trước khi lượt chạy bị ngắt.' );
		}
		$this->assertSame( [ [ 12, 8 ], 900, 6200 ], [ $ai->drawn()['side'], $ai->drawn()['sent'], $ai->drawn()['received'] ] );
		$this->assertSame( [ 'high', 'high', 'max' ], [ AiConfig::quality( 'low' ), AiConfig::quality( null ), AiConfig::quality( 'max' ) ] );
	}

	public function test_no_picture_says_what_to_do(): void {
		$tried = static function ( int $status, string $message, string $quality ): array {
			try {
				self::gateway( $status, (string) json_encode( [ 'error' => [ 'message' => $message ] ] ) )->draw( 'vẽ', [], AiConfig::IMAGE_MODEL, $quality );
			} catch ( SyncException $e ) {
				return [ $e->getMessage(), $e->is_retryable() ];
			}
			return [ '', false ];
		};
		[ $quota, $again ] = $tried( 429, '[codex/gpt-image-2.6-sunburst] [429]: The usage limit has been reached (reset after 7m)', 'high' );
		$this->assertStringContainsString( 'Hết lượt vẽ ảnh', $quota );
		$this->assertFalse( $again, 'Hạn mức tính theo ngày, thử lại sau vài phút là vô ích.' );
		$this->assertStringContainsString( 'chọn "Cao"', $tried( 400, 'unsupported quality', 'max' )[0] );
		$this->assertStringNotContainsString( 'chọn "Cao"', $tried( 400, 'bad request', 'high' )[0] );
		$this->assertTrue( $tried( 503, 'busy', 'max' )[1] );
	}

	public function test_dropped_pictures_are_noticed(): void {
		foreach ( array_keys( ImageCheck::INKS ) as $ink ) {
			$other = 'tím' === $ink ? 'đỏ' : 'tím';
			$this->assertSame( [ true, false ], [ ImageCheck::told( ImageCheck::disc( $ink ), $ink ), ImageCheck::told( ImageCheck::disc( $other ), $ink ) ], $ink );
			$this->assertStringNotContainsStringIgnoringCase( $ink, ImageCheck::WORDS );
		}
		$this->assertDoesNotMatchRegularExpression( '/\b(?:red|green|blue|purple|violet)\b/i', ImageCheck::WORDS, 'Lời dặn không được lộ màu.' );
		$drawn = [ 'side' => [ 1254, 1254 ], 'seconds' => 90.0, 'sent' => 0, 'received' => 0 ];
		$this->assertSame( [ 'ok', 'ok', 'ok', 'ok' ], array_column( ImageCheck::rows( AiConfig::IMAGE_MODEL, 'high', $drawn, true, 'tím' ), 'tone' ) );
		$this->assertSame( [ 'ok', 'bad', 'warn', 'ok' ], array_column( ImageCheck::rows( AiConfig::IMAGE_MODEL, 'high', [ 'side' => [ 800, 800 ] ] + $drawn, false, 'tím' ), 'tone' ) );
		// Số đo thật ngày 2027-01-01 qua tài khoản ChatGPT: Vừa và Cao đều 515 token, Tối đa chỉ có token của model chữ.
		$rows = ImageCheck::rows( AiConfig::IMAGE_MODEL, 'high', [ 'received' => 515 ] + $drawn, true, 'tím' );
		$this->assertSame( 'warn', $rows[3]['tone'] );
		$this->assertStringContainsString( 'chưa có tác dụng: ảnh chỉ tốn 515 token', $rows[3]['text'] );
		$rows = ImageCheck::rows( AiConfig::IMAGE_MODEL, 'max', [ 'received' => 156 ] + $drawn, true, 'tím' );
		$this->assertStringContainsString( 'không đo được', $rows[3]['text'] );
		$this->assertStringNotContainsString( '156', $rows[3]['text'] );
	}

	public function test_an_approved_picture_passes_again(): void {
		foreach ( [ 1, 3, 5, 6, 7 ] as $slot ) {
			$frame = MakePhoto::frame( self::approved( $slot ), $slot );
			$made  = MakePhoto::finish( $frame, $frame, $slot, MakePlan::STONES['CIT'], false, false );
			$size  = getimagesizefromstring( $made['png'] );
			$this->assertSame( [ 2000, 2000, IMAGETYPE_PNG, [] ], [ $size[0], $size[1], $size[2], $made['warn'] ], 'Tấm ' . $slot );
			$this->assertEqualsWithDelta( MakePlan::STONES['CIT']['hue'], $made['hue'], MakePhoto::HUE_OK );
			$this->assertNotNull( $made['stone'] );
			$this->assertFalse( $made['pale'] );
			$page = imagecreatefromstring( $made['png'] );
			$this->assertSame( 0xFFFFFF, imagecolorat( $page, 1780, 100 ) & 0xFFFFFF, 'Chỗ logo để trống cho plugin đặt.' );
		}
	}

	/** Nhẫn #1521 ngày 2027-01-02: đúng sắc, đúng độ sáng mà vẫn nhạt hơn màu chuẩn. */
	public function test_a_pale_stone_is_seen_and_corrected(): void {
		$frame = MakePhoto::frame( self::approved( 3 ), 3 );
		$pale  = imagecreatefromstring( $frame );
		$side  = imagesx( $pale );
		for ( $y = 0; $y < $side; $y++ ) {
			for ( $x = 0; $x < $side; $x++ ) {
				$colour = imagecolorat( $pale, $x, $y );
				$parts  = [ ( $colour >> 16 ) & 255, ( $colour >> 8 ) & 255, $colour & 255 ];
				$most   = max( $parts );
				foreach ( $parts as $i => $part ) {
					$parts[ $i ] = (int) round( $most - 0.75 * ( $most - $part ) );
				}
				imagesetpixel( $pale, $x, $y, ( $parts[0] << 16 ) | ( $parts[1] << 8 ) | $parts[2] );
			}
		}
		$this->assertTrue( MakePhoto::finish( self::png( $pale ), $frame, 3, MakePlan::STONES['CIT'], false, false )['pale'] );
		$text = MakePlan::correction( [ 'type' => MakePlan::RING, 'build' => '', 'facts' => [] ], 1, MakePlan::PALE[1], true );
		$this->assertStringContainsString( 'The LAST picture shows a stone in exactly the right colour', $text );
		$this->assertStringNotContainsString( 'and its colour', $text );
	}

	public function test_wrong_pictures_are_drawn_again(): void {
		$frame = MakePhoto::frame( self::approved( 3 ), 3 );
		$white = imagecreatetruecolor( 1254, 1254 );
		imagefill( $white, 0, 0, 0xFFFFFF );
		$grey = imagecreatefromstring( $frame );
		imagefilter( $grey, IMG_FILTER_GRAYSCALE );
		$dark = imagecreatefromstring( $frame );
		imagefilter( $dark, IMG_FILTER_BRIGHTNESS, -60 );
		foreach ( [
			[ self::png( $white ), 'CIT', 'không thấy màu' ],
			[ self::png( $grey ), 'CIT', 'không thấy màu' ],
			[ $frame, 'GAR', 'màu đá lệch' ],
			[ self::png( $dark ), 'CIT', '' ],
			[ self::png( imagescale( $white, 600, 600 ) ), 'CIT', 'không vuông hoặc quá nhỏ' ],
		] as [ $bytes, $code, $why ] ) {
			try {
				MakePhoto::finish( $bytes, $frame, 3, MakePlan::STONES[ $code ], false, false );
				$this->fail( 'Phải vẽ lại: ' . $why );
			} catch ( PhotoException $e ) {
				$this->assertStringContainsString( $why, $e->getMessage() );
				$this->assertNotSame( '', $e->getPrevious() ? $e->getPrevious()->getMessage() : '', 'Có lời dặn cho lần vẽ sau.' );
			}
		}
	}
}
