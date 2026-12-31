// T80. Dây chuyền theo chuẩn T75. Ảnh nguồn đã có bóng, không đổ thêm bóng lần nữa.
// Vị trí từng tấm nằm trong mon.json. Dây chạy ra mép: tan dần (tan) hoặc chạy hẳn ra ngoài khung.
const {name,rows,size,cho,ngoc,cat,rong,tren}=product;

// x, y, w: góc trái trên và bề ngang. tan: số px mờ dần ở [trên, phải, dưới, trái].
function place(im,{x,y,w,tan=[0,0,0,0]}){
	const h=w*im.height/im.width;
	c.drawImage(im,x,y,w,h);
	const canh=[[x,y,x,y+tan[0]],[x+w,y,x+w-tan[1],y],[x,y+h,x,y+h-tan[2]],[x,y,x+tan[3],y]];
	for(const [i,q] of canh.entries()){
		if(!tan[i])continue;
		const g=c.createLinearGradient(...q);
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
	const [dong1,dong2]=name.split(' | ');
	if(!dong2)title(name,1820);
	else for(const [str,y] of [[dong1,1720],[dong2,1835]])label(str,1000,y,1760,82,'italic 600 Lora',brown,'center',62);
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
	if(ngoc){
		// Cắt từ ảnh đã dựng. Viên ngọc rộng đúng bằng thước, tâm ngọc ở giữa tấm. ngoc: mép trái, mép phải.
		const [x0,y0,w,h]=cat, s=rong/(ngoc[1]-ngoc[0]), left=1000-((ngoc[0]+ngoc[1])/2-x0)*s;
		const k=canvas(w,h);
		k.drawImage(img['n'+product.tu],-x0,-y0);
		place(k.canvas,{x:left,y:tren,w:w*s,tan:product.tan4});
		const l=1000-rong/2, r=1000+rong/2, y=1170;
		line(l,y-30,l,y+30,gold,4);line(r,y-30,r,y+30,gold,4);
		const half=label(size,1000,y,rong-120,85,'700 Lora',brown)/2+30;
		line(l,y,1000-half,y,gold,3);line(1000+half,y,r,y,gold,3);
	} else {
		// Dây trơn không có viên chủ: đặt cả hai dây, không vẽ thước.
		place(img['n'+product.tu],product.dat);
	}
	logo(false);
	for(const [i,[key,value]] of rows.entries()){
		const x=i%2?1060:115, yy=i<2?1430:1742;
		line(x,yy-95,x+825,yy-95,'#c4a36e',3);
		row(key,x,yy+24,62,'600 Jakarta',brown,45);
		row(value,x,yy+130,75,'700 Lora',ink,58);
	}
	end();
}

// Dây trơn: chỉ thẻ bảo hành. Không có giấy kiểm định, không nhắc chất liệu.
function care(){
	start();
	logo(false);
	const pic=img.card, w=1180;
	c.save();c.translate(1000,390);c.rotate(-.045);c.shadowColor='#39230030';c.shadowBlur=30;c.shadowOffsetY=16;
	c.drawImage(pic,-w/2,0,w,w*pic.height/pic.width);c.restore();
	line(112,1300,1888,1300,'#cfb183',3);
	label('Bảo hành lỗi chế tác 12 tháng',1000,1480,1770,96,'700 Lora',ink);
	label('Làm sạch và đánh bóng miễn phí trọn đời',1000,1640,1750,72,'550 Jakarta');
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
