// T79. Mặt dây theo chuẩn T75. Ảnh nguồn đã có bóng, không đổ thêm bóng lần nữa.
// Mỗi kiểu (PC bốn cánh, PF ba cánh, PP một viên) có một bộ vị trí trong mon.json. Dựng kiểu khác thì đo lại.
const {name,rows,size,cho,vien,cat,rong,tren}=product;

// Ảnh nguồn nền trắng tuyệt đối, đặt vừa khung, giữ tỷ lệ.
function place(im,[x,y,w,h]){
	const s=Math.min(w/im.width,h/im.height), left=x+(w-s*im.width)/2, top=y+(h-s*im.height)/2;
	c.drawImage(im,left,top,s*im.width,s*im.height);
	fade(left,top,s*im.width,s*im.height,40);
}

// Bóng phản chiếu chạm mép ảnh nguồn thì tan vào nền trắng, không hiện vạch cắt.
function fade(x,y,w,h,pad){
	for(const [dx,dy] of [[1,0],[-1,0],[0,1],[0,-1]]){
		const a=dx<0?x+w:x, b=dy<0?y+h:y, g=c.createLinearGradient(a,b,a+pad*dx,b+pad*dy);
		g.addColorStop(0,'#fff');g.addColorStop(1,'#fff0');
		c.fillStyle=g;
		c.fillRect(x-1,y-1,w+2,h+2);
	}
}

function cover(){
	start();
	place(img.n1,cho[1]);
	logo();rules(255,319);
	// Tên có dấu | thì xuống dòng đúng chỗ đó, để cả nhóm cùng kiểu có bìa giống nhau.
	const [tren,duoi]=name.split(' | ');
	if(!duoi)title(name,1820);
	else for(const [str,y] of [[tren,1720],[duoi,1835]])label(str,1000,y,1760,82,'italic 600 Lora',brown,'center',62);
	end();
}

function single(i){
	start();
	place(img['n'+i],cho[i]);
	logo(false);
	end();
}

// Chữ hai cột đứng trên cùng một đường chân, dù chữ nào có dấu trên, dấu dưới.
function row(str,x,chan,size,face,color,min){
	let m, n=size;
	do {
		c.font=face.replace(/(Lora|Jakarta)$/,n+'px $1');
		m=c.measureText(str.normalize('NFC'));
	} while(m.actualBoundingBoxLeft+m.actualBoundingBoxRight>822 && --n>=min);
	label(str,x,chan+(m.actualBoundingBoxDescent-m.actualBoundingBoxAscent)/2,822,n,face,color,'left',min);
}

function specs(){
	start();
	// Cắt từ tấm 03, lấy trọn cả khoen. Viên đá rộng đúng bằng thước, tâm đá ở giữa tấm.
	const [x0,y0,w,h]=cat, s=rong/(vien[1]-vien[0]), left=1000-((vien[0]+vien[1])/2-x0)*s;
	c.drawImage(img.n3,x0,y0,w,h,left,tren,w*s,h*s);
	fade(left,tren,w*s,h*s,40);
	logo(false);
	const l=1000-rong/2, r=1000+rong/2, y=1170;
	line(l,y-30,l,y+30,gold,4);line(r,y-30,r,y+30,gold,4);
	if(rong<380){ // Viên đá nhỏ so với cả mặt dây: số đo nằm dưới thước.
		line(l,y,r,y,gold,3);
		label(size,1000,y+82,600,85,'700 Lora',brown);
	} else {
		const half=label(size,1000,y,rong-120,85,'700 Lora',brown)/2+30;
		line(l,y,1000-half,y,gold,3);line(1000+half,y,r,y,gold,3);
	}
	for(const [i,[key,value]] of rows.entries()){
		const x=i%2?1060:115, yy=i<2?1430:1742;
		line(x,yy-95,x+825,yy-95,'#c4a36e',3);
		row(key,x,yy+24,62,'600 Jakarta',brown,45);
		row(value,x,yy+130,75,'700 Lora',ink,58);
	}
	end();
}

// Chỉ dùng cho Moissanite. Đá quý thiên nhiên giữ tấm 09 của T75.
function care(){
	function card(pic,cx,y,width,rad){
		c.save();c.translate(cx,y);c.rotate(rad);c.shadowColor='#39230030';c.shadowBlur=27;c.shadowOffsetY=14;
		c.drawImage(pic,-width/2,0,width,width*pic.height/pic.width);c.restore();
	}
	start();
	logo(false);
	card(img.card,541,418,831,-.054);
	card(img.page,1595,316,470,.054);
	card(img.cert,1345,622,560,-.068);
	// Hai chú thích đứng chung đường chân chữ.
	for(const [str,x] of [['Thẻ bảo hành',534],['Giấy và thẻ GRA minh họa',1430]]){
		c.font='700 64px Lora';
		const m=c.measureText(str.normalize('NFC'));
		label(str,x,1141+(m.actualBoundingBoxDescent-m.actualBoundingBoxAscent)/2,890,64,'700 Lora',brown);
	}
	line(112,1230,1888,1230,'#cfb183',3);
	label('Bảo hành lỗi chế tác 12 tháng',1000,1382,1770,88,'700 Lora',ink);
	label('Làm sạch và đánh bóng miễn phí trọn đời',1000,1515,1750,67,'550 Jakarta');
	label('Kiểm định GRA',1000,1720,1750,75,'700 Lora',brown);
	label('Giấy và thẻ GRA đi kèm mặt dây Moissanite.',1000,1850,1780,61,'550 Jakarta');
	end();
}

async function draw(){
	await loadSources();
	const grid=canvas(1344,1344);
	grid.fillStyle='#e7e2dc';
	grid.fillRect(0,0,1344,1344);
	for(let i=1;i<=9;i++){
		if(files[i])frames.push(files[i]);
		else if(i===1)cover();
		else if(i===4)specs();
		else if(i===9)care();
		else single(i);
		grid.drawImage(files[i]?img[i]:c.canvas,(i-1)%3*452,Math.floor((i-1)/3)*452,440,440);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
