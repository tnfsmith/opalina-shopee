// T73. Chỉ bìa, thông số và hậu mãi dùng chữ ngoài sản phẩm.
function frame(draw,brand=true){
	start();
	draw();
	if(brand)logo(false);
	end();
}

function front(){
	logo();
	rules(255,319);
	jewel(img.front,240,480,1520,950,feet,.28);
	title(nameC,1820);
}

function specs(){
	// Chỉ dùng một chiếc ở góc chính diện, canh thước theo đường kính viên đá.
	const a=canvas(530,520);
	a.drawImage(img.close,604,369,530,520,0,0,530,520);
	c.drawImage(a.canvas,593,154,954,936);
	const l=710,r=1290,y=1140;
	line(l,y-30,l,y+30,gold,4);line(r,y-30,r,y+30,gold,4);
	line(l,y,850,y,gold,3);line(1150,y,r,y,gold,3);
	label('4 mm',1000,y,270,85,'700 Lora',brown);
	const rows=[
		['Đá chủ','Citrine thiên nhiên'],['Kiểu chốt','Cánh bướm'],
		['Chất liệu','Bạc S925 xi bạch kim'],['Giác cắt','Tròn']
	];
	for(const [i,[key,value]] of rows.entries()){
		const x=i%2?1060:115,y=i<2?1430:1742;
		line(x,y-95,x+825,y-95,'#c4a36e',3);
		label(key,x,y,822,62,'600 Jakarta',brown,'left');
		label(value,x,y+104,822,75,'700 Lora',ink,'left',58);
	}
}

function post(){
	// Dùng nguyên một chiếc ở góc 1512, bao gồm chốt, thân và đầu nụ.
	const a=canvas(840,494);
	a.beginPath();
	a.moveTo(0,0);a.lineTo(747,0);a.lineTo(831,232);
	a.lineTo(840,244);a.lineTo(840,494);a.lineTo(0,494);a.closePath();
	a.clip();a.drawImage(img.side,0,-671);
	jewel(a.canvas,160,370,1680,1180,[[0,1,1,.746,.32],[0,1,.92,.472,.20]],.2);
}

function aftercare(){
	function card(pic,cx,y,width,rad){
		c.save();c.translate(cx,y);c.rotate(rad);c.shadowColor='#39230030';c.shadowBlur=27;c.shadowOffsetY=14;
		c.drawImage(pic,-width/2,0,width,width*pic.height/pic.width);c.restore();
	}
	card(img.card,541,418,831,-.054);
	card(img.page,1635,320,361,.054);
	card(img.cert,1273,351,353,-.068);
	label('Thẻ bảo hành',534,1116,816,64,'700 Lora',brown);
	label('Phiếu DOJILAB minh họa',1460,1116,863,64,'700 Lora',brown);
	line(112,1230,1888,1230,'#cfb183',3);
	label('Bảo hành lỗi chế tác 12 tháng',1000,1382,1770,88,'700 Lora',ink);
	label('Làm sạch và đánh bóng miễn phí trọn đời',1000,1515,1750,67,'550 Jakarta');
	label('Kiểm định DOJILAB theo yêu cầu',1000,1720,1750,75,'700 Lora',brown);
	label('Khách trả phí kiểm định. Vui lòng nhắn shop trước khi đặt.',1000,1850,1780,61,'550 Jakarta');
}

async function draw(){
	await loadSources();
	frame(front,false);
	frame(()=>c.drawImage(img.model,0,0,W,W),false);
	frame(()=>jewel(img.close,112,373,1776,1260));
	frame(specs);
	frame(()=>c.drawImage(img.angle,195,236,1610,1610));
	frame(()=>jewel(img.back,192,368,1616,1330,[[0,.5,1,.25,.21],[.5,1,.996,.75,.21]],.12));
	frame(post);
	frame(()=>c.drawImage(img.box,0,0,W,W),false);
	frame(aftercare);
	const grid=canvas(1344,1344);
	grid.fillStyle='#e7e2dc';
	grid.fillRect(0,0,1344,1344);
	for(const [i,url] of frames.entries()){
		const im=new Image();
		await new Promise((resolve,reject)=>{
			im.onload=resolve;im.onerror=()=>reject(Error('Lỗi ảnh '+(i+1)));im.src=url;
		});
		if(im.width!==W||im.height!==W)throw Error('Sai khổ ảnh '+(i+1));
		grid.drawImage(im,i%3*452,Math.floor(i/3)*452,440,440);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
