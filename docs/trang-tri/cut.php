<?php
// Cắt ảnh lớn do render.py chụp thành từng ảnh JPG trong out/, kèm out/_sheet.jpg để xem cả bộ.
ini_set('memory_limit','2000M');
$o = __DIR__.'/out/';
$b = imagecreatefrompng($o.'_all.png');
foreach (json_decode(file_get_contents($o.'_pos.json')) as [$n,$x,$y,$w,$h]){
	$i=imagecrop($b,['x'=>$x,'y'=>$y,'width'=>$w,'height'=>$h]);
	imagejpeg($i,$o.$n.'.jpg',92);
	unset($i);
}
$k=.5;
$s=imagescale($b,(int)(imagesx($b)*$k),-1,IMG_BICUBIC);
imagejpeg($s,$o.'_sheet.jpg',88);
