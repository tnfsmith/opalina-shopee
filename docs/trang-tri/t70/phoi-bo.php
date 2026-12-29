<?php
// Dựng lại 5 ảnh phối bộ trên máy, dùng các nhẫn đã phục dựng và các món gốc.
namespace Opalina\ShopeeSync;

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) || ! is_dir( $argv[1] ) ) {
	exit( "Cần đường dẫn tới kho opalina-anh-nen-trang.\n" );
}
$root = $argv[1];
$dest = __DIR__ . '/duyet';

// Mã ảnh bộ, mã nhẫn, ô nhẫn trên ảnh gốc, vùng lấy từ ảnh nhẫn, vị trí đặt và cạnh.
// Tọa độ ô, vị trí và cạnh tính trên khung 1.000. Vùng lấy tính bằng px ở ảnh nhẫn.
$sets = [
	2128 => [ 2159, [ 0, 480, 410, 999 ], [ 200, 0, 1040, 1254 ], 82, 475, 510 ],
	2162 => [ 2161, [ 0, 408, 430, 999 ], [ 165, 0, 985, 1254 ], 60, 390, 578 ],
	2166 => [ 2165, [ 0, 420, 370, 999 ], [ 235, 0, 1010, 1254 ], 51, 403, 520 ],
	2172 => [ 2173, [ 0, 410, 403, 999 ], [ 242, 0, 945, 1254 ], 48, 356, 620 ],
	2179 => [ 2177, [ 0, 430, 340, 999 ], [ 234, 0, 1005, 1254 ], 32, 420, 492 ],
];

foreach ( $sets as $id => $spec ) {
	[ $ring, $slot, $crop, $left, $top, $side ] = $spec;
	$src = in_array( $id, [ 2128, 2166, 2172 ], true ) ? 'nhan-mat-day-sua-mau-da/da-duyet' : 'tach-nen/png-trong-suot';
	$files = glob( "$root/$src/$id-*.png" );
	if ( 1 !== count( $files ) ) {
		throw new \RuntimeException( "Cần đúng một ảnh nguồn cho $id" );
	}
	$set = imagecreatefrompng( $files[0] );
	$photo = imagecreatefrompng( "$dest/$ring.png" );
	if ( 2400 !== imagesx( $set ) || 2400 !== imagesy( $set ) || 1254 !== imagesx( $photo ) || 1254 !== imagesy( $photo ) ) {
		throw new \RuntimeException( "Sai cỡ ảnh $id hoặc $ring" );
	}

	$px = static function ( $x ) {
		return (int) round( $x * 2.4 );
	};
	$canvas = imagecreatetruecolor( 2400, 2400 );
	imagefill( $canvas, 0, 0, 0xffffff );
	imagecopy( $canvas, $set, 0, 0, 0, 0, 2400, 2400 );
	[ $x1, $y1, $x2, $y2 ] = array_map( $px, $slot );
	imagefilledrectangle( $canvas, $x1, $y1, $x2, $y2, 0xffffff );
	// Mặt dây trắng nằm sát vai nhẫn, nên ô phía dưới rộng hơn.
	if ( 2179 === $id ) {
		imagefilledrectangle( $canvas, 0, $px( 675 ), $px( 410 ), $y2, 0xffffff );
	}

	[ $sx, $sy, $end_x, $end_y ] = $crop;
	$sw = $end_x - $sx;
	$sh = $end_y - $sy;
	$w = (int) round( $px( $side ) * $sw / $sh );
	$h = $px( $side );
	$x = $px( $left );
	$y = $px( $top );
	// Không để ô nhẫn đè lên dây, mặt dây hay bông tai.
	for ( $j = $y; $j < $y + $h; ++$j ) {
		for ( $i = $x; $i < $x + $w; ++$i ) {
			$rgb = imagecolorat( $canvas, $i, $j );
			if ( min( $rgb >> 16, ( $rgb >> 8 ) & 255, $rgb & 255 ) < 244 ) {
				throw new \RuntimeException( "$id chạm món khác ở $i, $j" );
			}
		}
	}
	imagecopyresampled( $canvas, $photo, $x, $y, $sx, $sy, $w, $h, $sw, $sh );
	if ( ! imagepng( $canvas, "$dest/$id.png", 7 ) ) {
		throw new \RuntimeException( "Không ghi được ảnh $id" );
	}
	echo "$id dùng nhẫn $ring.\n";
	unset( $canvas, $set, $photo );
}
