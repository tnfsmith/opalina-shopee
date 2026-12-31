// T86. Bài Shopee bán nhiều loại đá cùng một kiểu mặt dây: bìa, đeo, bảng chọn đá, thông số, hai góc của hai loại đá, có dây hay không, gói quà, bảo hành.
const {name,size,day,dau,san,goc}=product, sau=san.length>2;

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
	place(img.n1,dau.cho[1]);
	logo();rules(255,319);
	const [tren,duoi]=name.split(' | ');
	if(!duoi)label(name,1000,1778,1760,82,'italic 600 Lora',brown,'center',62);
	else for(const [str,y] of [[tren,1720],[duoi,1835]])label(str,1000,y,1760,82,'italic 600 Lora',brown,'center',62);
	end();
}

// Một mặt dây cao đúng "cao", tâm viên đá ở x. Cắt từ tấm 03 của món đó, lấy trọn khoen.
function one(im,{vien,cat},cao,x,tren){
	const [x0,y0,w,h]=cat, s=cao/h, left=x-((vien[0]+vien[1])/2-x0)*s;
	c.drawImage(im,x0,y0,w,h,left,tren,w*s,h*s);
	fade(left,tren,w*s,h*s,30);
}

// Chữ canh giữa, đứng trên đường chân cho trước, dù có dấu hay không.
function foot(str,x,chan,limit,size,face,color){
	c.font=face.replace(/(Lora|Jakarta)$/,size+'px $1');
	const m=c.measureText(str.normalize('NFC'));
	label(str,x,chan+(m.actualBoundingBoxDescent-m.actualBoundingBoxAscent)/2,limit,size,face,color,'center',size);
}

// Mọi loại đá, cùng cỡ, cùng góc, để khách chọn.
function choose(){
	start();
	logo(false);
	label(sau?'Sáu loại đá để chọn':'Hai màu đá để chọn',110,205,1450,92,'700 Lora',brown,'left',73);
	for(const [i,mon] of san.entries()){
		const x=sau?[370,1000,1630][i%3]:[520,1480][i], y=sau?(i<3?350:1180):400;
		one(img['m'+mon.ma],mon,sau?520:1180,x,y);
		const [loai,...con]=mon.ten.split(' ');
		foot(loai,x,sau?y+595:1700,560,sau?66:80,'700 Lora',ink);
		foot(con.join(' ')+(mon.co?', '+mon.co:''),x,sau?y+676:1805,610,sau?50:68,'550 Jakarta',brown);
	}
	if(sau)line(112,1105,1888,1105,'#e3d3b6',3);
	else line(1000,470,1000,1805,'#e3d3b6',3);
	end();
}

// Mỗi góc một loại đá, có tên để khách không nhầm.
function single(i){
	start();
	const [x,y,w,h]=goc[i].cho[i], s=.88;
	place(img['n'+i],[x+w*(1-s)/2,y+h*(1-s)/2-80,w*s,h*s]);
	logo(false);
	label(goc[i].ten,1000,1862,1700,72,'italic 600 Lora',brown,'center',60);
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
	const {vien,cat,rong,tren}=dau, [x0,y0,w,h]=cat, s=rong/(vien[1]-vien[0]), left=1000-((vien[0]+vien[1])/2-x0)*s;
	c.drawImage(img['m'+dau.ma],x0,y0,w,h,left,tren,w*s,h*s);
	fade(left,tren,w*s,h*s,40);
	logo(false);
	const l=1000-rong/2, r=1000+rong/2, y=1170;
	line(l,y-30,l,y+30,gold,4);line(r,y-30,r,y+30,gold,4);
	line(l,y,r,y,gold,3);
	label(size,1000,y+82,700,85,'700 Lora',brown);
	const rows=sau?[['Đá chủ','Sáu loại để chọn'],['Chất liệu','Bạc S925 xi bạch kim'],['Giác cắt','Tròn'],['Kiểu ổ','4 chấu']]
		:[['Đá chủ','Moissanite, hai màu'],['Chất liệu','Bạc S925 xi bạch kim'],['Giác cắt','Tròn'],['Đá viền','CZ']];
	for(const [i,[key,value]] of rows.entries()){
		const x=i%2?1060:115, yy=i<2?1430:1742;
		line(x,yy-95,x+825,yy-95,'#c4a36e',3);
		row(key,x,yy+24,62,'600 Jakarta',brown,45);
		row(value,x,yy+130,75,'700 Lora',ink,58);
	}
	end();
}

// Bài bán cả mặt dây lẻ và mặt dây kèm dây: nói rõ để khách chọn đúng phân loại.
function chain(){
	start();
	place(img.day,[-250,190,2500,img.day.height/img.day.width*2500]);
	logo(false);
	label('Mua lẻ hoặc kèm dây',110,205,1450,92,'700 Lora',brown,'left',73);
	label('Dây mắc xích 1 li, hình phóng to',110,325,1450,60,'550 Jakarta',ink,'left',50);
	line(112,1360,1888,1360,'#cfb183',3);
	line(1000,1430,1000,1800,'#e3d3b6',3);
	for(const [x,a,b] of [[540,'Mặt dây','Chưa kèm dây'],[1460,'Mặt + dây',day]]){
		foot(a,x,1580,800,84,'700 Lora',ink);
		foot(b,x,1720,860,56,'550 Jakarta',brown);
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
		else if(i===7)chain();
		else single(i);
		grid.drawImage(files[i]?img[i]:c.canvas,(i-1)%3*452,Math.floor((i-1)/3)*452,440,440);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
