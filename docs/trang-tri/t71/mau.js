// Kích thước theo khung vuông 2.000 px của T69.
const {id,stone,gra}=product;
const name=id==='1544'?nameC:'Nhẫn '+stone.replace(/(^| )\p{L}/gu,s=>s.toUpperCase())+' 7 Li';

function place(src,x,y,w,h){
	const scale=Math.min(w/src.width,h/src.height);
	const width=src.width*scale,height=src.height*scale;
	c.drawImage(src,x-width/2,y-height/2,width,height);
}

function single(headingText,draw,sub=name){
	start();
	heading(headingText,sub);
	draw();
	end();
}

// Khung phóng đại chỉ lấy phần ổ đá. Bên trái vẫn giữ nguyên cả vòng.
function macro(){
	const [x,y,r]={
		1520:[.554,.205,.193],1521:[.50,.185,.196],
		1522:[.55,.196,.195],1523:[.566,.207,.196],1524:[.521,.188,.182]
	}[id];
	const a=img.main, size=a.width;
	place(img.angle,575,1140,1450,1450);
	c.save();
	c.beginPath();c.arc(1485,1020,395,0,2*Math.PI);
	c.clip();
	c.drawImage(a,(x-r)*size,(y-r)*size,2*r*size,2*r*size,1090,625,790,790);
	c.restore();
	c.beginPath();c.arc(1485,1020,398,0,2*Math.PI);
	c.lineWidth=4;c.strokeStyle='#cfb183';c.stroke();
	label('Đá chủ 7 li',1485,1550,795,73,'italic 600 Lora',brown);
}

function ringSet(){
	start();
	place(img.main,1000,1060,1450,1450);
	// Nền trắng của ảnh T70 không được phủ lên biểu trưng.
	logo();rules(255,319);
	title(name,1844);end();
	single('Cận cảnh viên đá',macro);
	single('Nhiều góc nhìn',()=>{
		place(img.alt,635,1140,1240,1430);
		place(img.angle,1510,810,795,803);
		line(1175,1210,1845,1210,'#ddc59e',3);
		place(img.main,1510,1570,714,710);
	});
	spec(name,stone,()=>place(img.main,1000,830,940,940));
	gift(gra);
	single('Góc nghiêng',()=>place(img.alt,1000,1155,1630,1620));
	single('Ổ đá và thân nhẫn',()=>place(img.angle,1000,1150,1550,1520));
	single('Gợi ý phối cùng',()=>place(img.set,1000,1145,1500,1500),
		'Nhẫn bán riêng, không kèm dây chuyền và bông tai.');
}

function studs(){
	cover(img.front,nameC,'pair');
	single('Cận cảnh viên đá',()=>place(trim(img.close),1000,1085,1770,1400));
	angles();spec();gift();
	single('Góc nghiêng',()=>place(img.angle,1000,1140,1650,1560));
	single('Chốt và thân bông tai',()=>jewel(img.side,160,480,1680,1240,
		[[0,.71,1,.49,.26],[.71,1,.748,.86,.16]],.14));
	single('Góc nhìn từ trên',()=>jewel(img.back,145,490,1710,1240,
		[[0,.5,1,.25,.21],[.5,1,.996,.75,.21]],.14));
}

async function draw(){
	await loadSources();
	if(id==='1544') studs();
	else ringSet();
	care(stone,gra);
	const grid=canvas(1194,1194);
	grid.fillStyle='#e7e2dc';
	grid.fillRect(0,0,1194,1194);
	for(const [i,url] of frames.entries()){
		const im=new Image();
		await new Promise((resolve,reject)=>{
			im.onload=resolve;
			im.onerror=()=>reject(Error('Không đọc được tấm '+(i+1)));
			im.src=url;
		});
		if(im.width!==W||im.height!==W) throw Error('Sai kích thước tấm '+(i+1));
		grid.drawImage(im,i%3*402,Math.floor(i/3)*402,390,390);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.95)};
}
draw().then(output).catch(e=>output({error:e.message}));
