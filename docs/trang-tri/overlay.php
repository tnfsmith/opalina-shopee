<?php
// Từ ảnh chụp trên nền trắng và nền đen → khung nền trong suốt cho plugin. Chạy: php overlay.php <thư mục assets/frames> <tên tấm…>
$out = $argv[1]; $in = __DIR__ . '/exp/';
function px($im,$x,$y){$c=imagecolorat($im,$x,$y);return [($c>>16)&255,($c>>8)&255,$c&255];}
function alpha($im,$wx,$wy,$bx,$by,$w,$h){
	$o=imagecreatetruecolor($w,$h); imagealphablending($o,false); imagesavealpha($o,true);
	for($y=0;$y<$h;$y++)for($x=0;$x<$w;$x++){
		$p=imagecolorat($im,$wx+$x,$wy+$y); $q=imagecolorat($im,$bx+$x,$by+$y);
		if($p===$q){imagesetpixel($o,$x,$y,$p&0xFFFFFF);continue;}
		$wr=($p>>16)&255;$wg=($p>>8)&255;$wb=$p&255;$br=($q>>16)&255;$bg=($q>>8)&255;$bb=$q&255;
		$a=255-max(0,(($wr-$br)+($wg-$bg)+($wb-$bb))/3);
		if($a<1.5){imagesetpixel($o,$x,$y,(127<<24)|0x808080);continue;}
		$f=255/$a; $r=min(255,(int)round($br*$f));$g=min(255,(int)round($bg*$f));$b=min(255,(int)round($bb*$f));
		imagesetpixel($o,$x,$y,((127-(int)round($a*127/255))<<24)|($r<<16)|($g<<8)|$b);
	}
	return $o;
}
function save($im,$file,$q,$to=0){
	if($to){$w=imagesx($im);$h=imagesy($im);$s=imagecreatetruecolor($to,(int)round($h*$to/$w));imagealphablending($s,false);imagesavealpha($s,true);imagecopyresampled($s,$im,0,0,0,0,$to,(int)round($h*$to/$w),$w,$h);$im=$s;}
	@mkdir(dirname($file),0777,true); imagewebp($im,$file,$q); echo basename(dirname($file)),'/',basename($file),' ',round(filesize($file)/1024),"K\n";
}
foreach(array_slice($argv,2) as $name){
	if('icons'===$name){
		$im=imagecreatefrompng($in.'icons.png');
		$all=['lua','dem','xuan','chin']; foreach($all as $i=>$s) save(alpha($im,0,$i*96,0,($i+count($all))*96,576,96),"$out/$s/icons.webp",IMG_WEBP_LOSSLESS);
		continue;
	}
	$im=imagecreatefrompng($in.$name.'.png'); $by=[];
	foreach(json_decode(file_get_contents($in.$name.'.json'),true) as [$s,$k,$f,$x,$y,$w,$h]) $by["$s/$k"][$f]=[$x,$y,$w,$h];
	foreach($by as $key=>$b){
		[$x,$y,$w,$h]=$b['f']; $o=alpha($im,$x,$y,$b['0'][0],$b['0'][1],$w,$h);
		save($o,"$out/$key.webp",['gift'=>96,'care'=>90][explode('-',basename($key))[0]]??IMG_WEBP_LOSSLESS); /* hai khung có ảnh chụp hộp, túi, thẻ: nén nhẹ cho gọn */ save($o,"$out/$key-s.webp",80,480);
	}
}
