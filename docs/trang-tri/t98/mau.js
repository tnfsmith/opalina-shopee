// T98. Tấm 09 có GRA cho dây chuyền và lắc tay Moissanite: cùng ảnh thẻ, cùng cách đặt, cùng chữ với T79, chỉ đổi tên loại món.
function care(mon){
	function card(pic,cx,y,width,rad){
		c.save();c.translate(cx,y);c.rotate(rad);c.shadowColor='#39230030';c.shadowBlur=27;c.shadowOffsetY=14;
		c.drawImage(pic,-width/2,0,width,width*pic.height/pic.width);c.restore();
	}
	start();
	logo(false);
	card(img.card,541,418,831,-.054);
	card(img.page,1595,316,470,.054);
	card(img.cert,1345,622,560,-.068);
	for(const [str,x] of [['Thẻ bảo hành',534],['Giấy và thẻ GRA minh họa',1430]]){
		c.font='700 64px Lora';
		const m=c.measureText(str.normalize('NFC'));
		label(str,x,1141+(m.actualBoundingBoxDescent-m.actualBoundingBoxAscent)/2,890,64,'700 Lora',brown);
	}
	line(112,1230,1888,1230,'#cfb183',3);
	label('Bảo hành lỗi chế tác 12 tháng',1000,1382,1770,88,'700 Lora',ink);
	label('Làm sạch và đánh bóng miễn phí trọn đời',1000,1515,1750,67,'550 Jakarta');
	label('Kiểm định GRA',1000,1720,1750,75,'700 Lora',brown);
	label('Giấy và thẻ GRA đi kèm '+mon+' Moissanite.',1000,1850,1780,61,'550 Jakarta');
	end();
}

async function draw(){
	await loadSources();
	const grid=canvas(1344,452);
	grid.fillStyle='#e7e2dc';
	grid.fillRect(0,0,1344,452);
	for(const [i,mon] of product.mon.entries()){
		care(mon);
		grid.drawImage(c.canvas,i*452,0,440,440);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
