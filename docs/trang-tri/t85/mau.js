// T85. Bài Shopee bán sáu đôi cùng kiểu: bìa, đeo, bảng chọn đá, thông số, ba góc của ba loại đá khác, gói quà, bảo hành.
const {name,cho,rong,tren,dau,san,chu}=product;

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
	const [tren,duoi]=name.split(' | ');
	for(const [str,y] of [[tren,1720],[duoi,1835]])label(str,1000,y,1760,82,'italic 600 Lora',brown,'center',62);
	end();
}

// Một chiếc, viên đá rộng đúng "rong", tâm đá ở x.
function one(im,{vien,cat},rong,x,tren){
	const [x0,y0,w,h]=cat, s=rong/(vien[1]-vien[0]), left=x-((vien[0]+vien[1])/2-x0)*s;
	c.drawImage(im,x0,y0,w,h,left,tren,w*s,h*s);
	fade(left,tren,w*s,h*s,30);
	return h*s;
}

// Chữ canh giữa, đứng trên đường chân cho trước, dù có dấu hay không.
function foot(str,x,chan,limit,size,face,color){
	c.font=face.replace(/(Lora|Jakarta)$/,size+'px $1');
	const m=c.measureText(str.normalize('NFC'));
	label(str,x,chan+(m.actualBoundingBoxDescent-m.actualBoundingBoxAscent)/2,limit,size,face,color,'center',size);
}

// Sáu loại đá, cùng cỡ, cùng góc, để khách chọn.
function choose(){
	start();
	logo(false);
	label('Sáu loại đá để chọn',110,205,1450,92,'700 Lora',brown,'left',73);
	for(const [i,mon] of san.entries()){
		const x=[370,1000,1630][i%3], y=i<3?380:1180, to=product.kieu==='E3'?258:200;
		one(img['m'+mon.ma],mon,to,x,y);
		const [loai,...sau]=mon.ten.split(' ');
		foot(loai,x,y+590,560,66,'700 Lora',ink);
		foot(sau.join(' '),x,y+676,560,56,'550 Jakarta',brown);
	}
	line(112,1118,1888,1118,'#e3d3b6',3);
	end();
}

// Mỗi góc một loại đá khác, có tên để khách không nhầm.
function single(i){
	start();
	const [x,y,w,h]=cho[i], s=.9;
	place(img['n'+i],[x+w*(1-s)/2,y+h*(1-s)/2-70,w*s,h*s]);
	logo(false);
	label(chu[i],1000,1850,1700,72,'italic 600 Lora',brown,'center',60);
	end();
}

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
	one(img.n4,dau,rong,1000,tren);
	logo(false);
	const l=1000-rong/2, r=1000+rong/2, y=1170;
	line(l,y-30,l,y+30,gold,4);line(r,y-30,r,y+30,gold,4);
	const half=label('4 mm',1000,y,rong-120,85,'700 Lora',brown)/2+30;
	line(l,y,1000-half,y,gold,3);line(1000+half,y,r,y,gold,3);
	for(const [i,[key,value]] of [['Đá chủ','Sáu loại để chọn'],['Kiểu chốt','Cánh bướm'],['Chất liệu','Bạc S925 xi bạch kim'],['Giác cắt','Tròn']].entries()){
		const x=i%2?1060:115, yy=i<2?1430:1742;
		line(x,yy-95,x+825,yy-95,'#c4a36e',3);
		row(key,x,yy+24,62,'600 Jakarta',brown,45);
		row(value,x,yy+130,75,'700 Lora',ink,58);
	}
	end();
}

// GRA chỉ cho Moissanite, DOJILAB theo yêu cầu cho đá thiên nhiên: hai cột, không lẫn.
function care(){
	function card(pic,cx,y,width,rad){
		c.save();c.translate(cx,y);c.rotate(rad);c.shadowColor='#39230030';c.shadowBlur=27;c.shadowOffsetY=14;
		c.drawImage(pic,-width/2,0,width,width*pic.height/pic.width);c.restore();
	}
	start();
	logo(false);
	card(img.card,1000,235,700,-.04);
	label('Bảo hành lỗi chế tác 12 tháng',1000,860,1770,88,'700 Lora',ink);
	label('Làm sạch và đánh bóng miễn phí trọn đời',1000,985,1750,64,'550 Jakarta');
	line(112,1085,1888,1085,'#cfb183',3);
	line(1000,1135,1000,1880,'#e3d3b6',3);
	card(img.gra,540,1195,430,-.05);
	card(img.doji,1460,1135,190,.05);
	for(const [x,a,b,d] of [[540,'Moissanite','Kèm giấy và thẻ GRA','Hình thẻ chỉ minh họa'],[1460,'Đá thiên nhiên','Phiếu DOJILAB theo yêu cầu','Khách trả phí, nhắn shop trước']]){
		foot(a,x,1650,800,70,'700 Lora',brown);
		foot(b,x,1755,820,56,'600 Jakarta',ink);
		foot(d,x,1845,820,52,'550 Jakarta',ink);
	}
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
		else if(i===3)choose();
		else if(i===4)specs();
		else if(i===9)care();
		else single(i);
		grid.drawImage(files[i]?img[i]:c.canvas,(i-1)%3*452,Math.floor((i-1)/3)*452,440,440);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
