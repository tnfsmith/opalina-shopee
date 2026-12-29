// Bộ duyệt #1544. Tọa độ quy về cạnh 2.000 px, chữ đo theo vùng mực thực.
const W=2000, brown='#674221', ink='#28231f', gold='#ac8347';
const canvas=(w=W,h=W)=>{
	const el=document.createElement('canvas');
	el.width=w; el.height=h;
	const ctx=el.getContext('2d',{willReadFrequently:true});
	ctx.imageSmoothingQuality='high';
	return ctx;
};
const img={}, audit=[], frames=[];
let c;
function line(x,y,x2,y2,color=gold,width=3){
	c.strokeStyle=color; c.lineWidth=width;
	c.beginPath(); c.moveTo(x,y); c.lineTo(x2,y2); c.stroke();
}
function trim(src){
	const a=canvas(src.width,src.height);
	a.drawImage(src,0,0);
	const {width:w,height:h}=src, data=a.getImageData(0,0,w,h).data;
	let l=w,r=0,t=h,b=0;
	for(let i=0;i<w*h;i++) if(data[i*4+3]>32 && Math.min(data[i*4],data[i*4+1],data[i*4+2])<238){
		const x=i%w,y=Math.floor(i/w);
		l=Math.min(l,x); r=Math.max(r,x); t=Math.min(t,y); b=Math.max(b,y);
	}
	if(r<l || b<t)throw Error('Ảnh không có sản phẩm');
	const box=canvas(r-l+1,b-t+1);
	box.drawImage(src,-l,-t);
	return box.canvas;
}
function label(str,x,y,limit,size,face='600 Jakarta',color=ink,align='center',min=45){
	str=str.normalize('NFC');
	let m;
	do {
		c.font=face.replace(/(Lora|Jakarta)$/,size+'px $1');
		m=c.measureText(str);
		if(m.actualBoundingBoxLeft+m.actualBoundingBoxRight<=limit) break;
		if(--size<min) throw Error('Không đủ chỗ: '+str);
	} while(true);
	const w=m.actualBoundingBoxLeft+m.actualBoundingBoxRight;
	const left=align==='center'?x-w/2:x;
	const top=y-(m.actualBoundingBoxAscent+m.actualBoundingBoxDescent)/2;
	const right=left+w,bottom=2*y-top;
	if(left<80||right>W-80||top<70||bottom>W-70) throw Error('Chạm mép: '+str);
	const page=frames.length+1;
	for(const a of audit) if(a.page===page && left<a.right && right>a.left && top<a.bottom+8 && bottom>a.top-8)
		throw Error('Chồng chữ: '+str+' / '+a.str);
	audit.push({page,str,left,right,top,bottom,size,face});
	c.fillStyle=color;
	c.fillText(str,left+m.actualBoundingBoxLeft,top+m.actualBoundingBoxAscent);
	return w;
}
function rules(gap,cy){
	for(const dir of [-1,1]){
		const a=1000+dir*gap, b=1000+dir*894;
		if(gap>827)continue;
		const gr=c.createLinearGradient(a,cy,b,cy);
		gr.addColorStop(0,'#94692b'); gr.addColorStop(.58,'#c9a568'); gr.addColorStop(1,'#f6ecd8');
		line(a,cy,b,cy,gr,4);
	}
}
function title(name,cy){
	// Cân hai dòng, giữ cả từ cuối và số đo.
	name=name.normalize('NFC').trim().replace(/\s+/g,' ');
	const face='italic 600 Lora';
	const length=s=>{c.font='italic 600 86px Lora';return c.measureText(s).width};
	const parts=name.split(' ');
	if(length(name)<=1740){
		const width=label(name,1000,cy,1590,88,face,brown,'center',67);
		rules(width/2+41,cy+3);
		return;
	}
	const options=[];
	for(let i=2;i<parts.length-1;i++){
		if(/^\d/.test(parts[i-1]) || /^(Li|mm|cm)$/i.test(parts[i]))continue;
		const a=parts.slice(0,i).join(' '), b=parts.slice(i).join(' ');
		options.push({a,b,w:Math.max(length(a),length(b))});
	}
	const best=options.sort((a,b)=>a.w-b.w)[0];
	if(!best)throw Error('Cần xem riêng: '+name);
	const sz=Math.min(82,Math.floor(86*1730/best.w));
	if(sz<62)throw Error('Tên quá dài, cần duyệt bản rút gọn');
	label(best.a,1000,cy-100,1760,sz,face,brown,'center',62);
	label(best.b,1000,cy+15,1760,sz,face,brown,'center',62);
}
function start(){
	c=canvas();c.fillStyle='#fff';c.fillRect(0,0,W,W);
}
function end(){
	for(const q of [.97,.95,.93,.91,.89]){
		const data=c.canvas.toDataURL('image/jpeg',q);
		if(data.length<2640000){frames.push(data);return;}
	}
	throw Error('Ảnh quá nặng');
}
function logo(center=true){
	// Lấy nguyên biểu trưng và chữ trên khung chuẩn, không gõ lại.
	const w=center?408:258;
	c.drawImage(img.cover,826,30,348,248,center?1000-w/2:1650,center?67:62,w,w*248/348);
}
function heading(main,sub){
	logo(false);
	label(main,110,137,1450,92,'700 Lora',brown,'left',73);
	label(sub,110,253,1490,62,'550 Jakarta',ink,'left',56);
	line(110,326,1890,326,'#cfb183',3);
}
function ellipse(x,y,rx,ry,alpha){
	c.save();c.translate(x,y);c.scale(rx,ry);
	const s=c.createRadialGradient(0,0,0,0,0,1);
	s.addColorStop(0,'rgba(66,45,22,'+alpha+')');s.addColorStop(.45,'rgba(82,60,41,'+(alpha*.54)+')');s.addColorStop(1,'rgba(90,68,51,0)');
	c.fillStyle=s;c.fillRect(-1,-1,2,2);c.restore();
}
function crisp(item){
	// Chỉ tăng nhẹ tương phản ở cạnh bên trong món. Bỏ qua rìa trong suốt.
	const a=canvas(item.width,item.height);
	a.drawImage(item,0,0);
	const pixels=a.getImageData(0,0,item.width,item.height), p=pixels.data;
	const original=p.slice(), stride=item.width*4;
	for(let y=1;y<item.height-1;y++)for(let x=1;x<item.width-1;x++){
		const i=y*stride+x*4;
		if(Math.min(p[i+3],p[i-1],p[i+7],p[i-stride+3],p[i+stride+3])<250)continue;
		const edge=j=>4*original[j]-original[j-4]-original[j+4]-original[j-stride]-original[j+stride];
		const delta=Math.round((edge(i)+2*edge(i+1)+edge(i+2))*.025);
		const change=Math.max(-6,-Math.min(p[i],p[i+1],p[i+2]),Math.min(6,255-Math.max(p[i],p[i+1],p[i+2]),delta));
		for(let k=0;k<3;k++)p[i+k]+=change;
	}
	a.putImageData(pixels,0,0);
	return a.canvas;
}
function jewel(src,x,y,w,h,feet=[],reflection=.32){
	const item=trim(src), scale=Math.min(w/item.width,h/item.height);
	const width=item.width*scale,height=item.height*scale;
	const left=x+(w-width)/2,top=y+(h-height)/2;
	// Bóng từng chiếc theo điểm chạm đã đo; không lật cả đôi quanh một đường chung.
	for(const [from,to,base,center,spread] of feet){
		const ground=top+height*base, xx=left+width*center;
		const sx=Math.round(from*item.width), sw=Math.round((to-from)*item.width);
		if(reflection){
			const a=canvas(Math.ceil(width),Math.ceil(height*.46));
			a.save();a.translate(0,height*base*.75);a.scale(1,-.75);
			a.drawImage(item,sx,0,sw,item.height,from*width,0,sw*scale,height);a.restore();
			a.globalCompositeOperation='destination-in';
			const fade=a.createLinearGradient(0,0,0,height*reflection);
			fade.addColorStop(0,'rgba(0,0,0,.26)');fade.addColorStop(.44,'rgba(0,0,0,.105)');fade.addColorStop(1,'rgba(0,0,0,0)');
			a.fillStyle=fade;a.fillRect(0,0,width,height);
			c.save();c.filter='blur('+Math.max(1,width*.0016)+'px)';c.drawImage(a.canvas,left,ground);c.restore();
		}
		ellipse(xx-width*.048,ground-height*.035,width*spread,height*.115,.18);
		ellipse(xx,ground-height*.004,width*spread*.66,height*.038,.31);
	}
	// Ảnh T68 có nền trắng đặc. Dùng mặt nạ riêng cho bóng, không in cả ô trắng lên bóng.
	if(src===img.ring || src===img.pendant){
		const a=canvas(Math.ceil(width),Math.ceil(height));
		a.drawImage(item,0,0,width,height);
		const pixels=a.getImageData(0,0,a.canvas.width,a.canvas.height);
		const p=pixels.data, shadow=a.createImageData(pixels.width,pixels.height);
		for(let i=0;i<p.length;i+=4){
			const depth=255-Math.min(p[i],p[i+1],p[i+2]);
			shadow.data[i+3]=Math.min(100,depth*2);
			shadow.data[i]=65;shadow.data[i+1]=48;shadow.data[i+2]=29;
			// Chỉ bỏ trắng sát nền. Giữ nguyên các điểm có màu.
			if(depth<5)p[i+3]=Math.round(depth*255/5);
		}
		a.putImageData(shadow,0,0);
		c.save(); c.filter='blur(18px)';c.globalAlpha=.52;
		c.drawImage(a.canvas,left+12,top+21);c.restore();
		a.putImageData(pixels,0,0);
		c.drawImage(a.canvas,Math.round(left),Math.round(top));
	}else{
		c.drawImage(crisp(item),left,top,width,height);
	}
}
const nameC='Bông Tai Nụ Citrine Thiên Nhiên 4 Li';
const feet=[[0,.5,1,.325,.282],[.5,1,.934,.72,.285]];
function cover(src,name,type){
	start();logo();rules(255,319);
	if(type==='pair')jewel(src,90,417,1820,1040,feet);
	if(type==='ring')jewel(src,120,430,1760,1190,[[0,1,.995,.72,.49]],false);
	if(type==='chain')jewel(src,100,457,1800,1130);
	title(name,1844);end();
}
function realPhoto(k,main,sub){
	start();
	// Không thay màu, lấy nguyên phần chụp của khung cũ, không dùng chữ cũ.
	c.drawImage(img[k],0,0,2000,1682,0,0,2000,1682);
	c.drawImage(img.view,1510,1740,460,190,1510,1740,460,190);
	line(102,1748,102,1921,gold,5);
	label(main,150,1792,1350,77,'700 Lora',brown,'left');
	label(sub,150,1886,1340,61,'550 Jakarta',ink,'left',56);
	end();
}
function angles(){
	start();heading('Nhiều góc nhìn',nameC);
	jewel(img.front,295,390,1410,720,feet,.18);
	line(1000,1280,1000,1870,'#ddc59e',3);
	jewel(img.side,120,1270,745,586,[[0,.71,1,.49,.26],[.71,1,.748,.86,.16]],false);
	jewel(img.back,1145,1270,735,586,[[0,.5,1,.25,.21],[.5,1,.996,.75,.21]],false);
	end();
}
function spec(){
	start();heading('Thông số sản phẩm',nameC);
	jewel(img.front,115,409,1770,820,feet,.16);
	const rows=[['Đá chủ','Citrine thiên nhiên'],['Đường kính đá','4 li (4 mm)'],['Chất liệu','Bạc S925 xi bạch kim'],['Giác cắt','Tròn (Round Cut)']];
	for(const [k,[key,value]] of rows.entries()){
		const x= k%2?1065:120, y=k<2?1452:1755;
		line(x,y-79,x+812,y-79,'#cfb183',3);
		label(key,x,y,810,60,'650 Jakarta',brown,'left');
		label(value,x,y+104,812,73,'700 Lora',ink,'left',58);
	}
	end();
}
function gift(){
	start();heading('Gói quà Opalina','Hộp quà, giỏ xách, thẻ bảo hành và thiệp cảm ơn');
	// Cảnh thật trong kho mẫu, không có GRA cho Citrine.
	c.drawImage(img.gift,0,201,2000,1648,200,362,1600,1318.4);
	label('Nhẫn ngọc trai trong hộp chỉ để minh họa.',1000,1773,1770,62,'550 Jakarta',ink);
	label('Phiếu DOJILAB theo yêu cầu, khách trả phí.',1000,1874,1770,62,'650 Jakarta',brown);
	end();
}
function care(){
	start();heading('Bảo hành và kiểm định','Citrine thiên nhiên • Không kèm thẻ GRA');
	function card(pic,cx,y,width,rad){
		c.save();c.translate(cx,y);c.rotate(rad);c.shadowColor='#39230036';c.shadowBlur=29;c.shadowOffsetY=16;
		c.drawImage(pic,-width/2,0,width,width*pic.height/pic.width);c.restore();
	}
	card(img.card,547,505,832,-.058);
	card(img.page,1620,425,365,.046);
	card(img.cert,1265,456,359,-.07);
	label('Thẻ bảo hành',550,1227,790,60,'700 Lora',brown);
	label('Phiếu DOJILAB minh họa',1455,1227,855,60,'700 Lora',brown);
	line(110,1338,1890,1338,'#cfb183',3);
	label('Bảo hành 12 tháng',1000,1455,1750,78,'700 Lora',ink);
	label('Làm sạch và đánh bóng miễn phí trọn đời.',1000,1560,1750,62,'550 Jakarta');
	label('Kiểm định DOJILAB theo yêu cầu',1000,1733,1750,70,'700 Lora',brown);
	label('Khách trả phí kiểm định. Vui lòng nhắn shop trước khi đặt.',1000,1851,1770,61,'600 Jakarta');
	end();
}
async function overview(){
	const grid=canvas(1194,1194), compare=canvas(1312,650);
	for(const a of [grid,compare]){
		a.fillStyle='#e7e2dc';
		a.fillRect(0,0,a.canvas.width,a.canvas.height);
	}
	compare.drawImage(img[1],0,0,650,650);
	await Promise.all(frames.map(async (url,i)=>{
		const im=new Image();
		await new Promise((resolve,reject)=>{
			im.onload=resolve; im.onerror=()=>reject(Error('Không đọc được tấm '+(i+1))); im.src=url;
		});
		if(im.width!==W || im.height!==W)throw Error('Sai kích thước tấm '+(i+1));
		if(i<9)grid.drawImage(im,(i%3)*402,Math.floor(i/3)*402,390,390);
		if(i===0)compare.drawImage(im,662,0,650,650);
	}));
	return {grid:grid.canvas.toDataURL('image/jpeg',.95),compare:compare.canvas.toDataURL('image/jpeg',.96)};
}
async function draw(){
	await Promise.all(Object.entries(files).map(async ([key,url])=>{
		const im=new Image();
		await new Promise((resolve,reject)=>{
			im.onload=resolve;im.onerror=()=>reject(Error('Không đọc được '+key));im.src=url;
		});
		if(/^\d+$/.test(key) && (im.width!==W||im.height!==W))throw Error('Ảnh cũ sai kích thước: '+key);
		img[key]=im;
	}));
	for(const face of document.fonts)await face.load();
	await document.fonts.ready;
	if([...document.fonts].length!==4)throw Error('Thiếu phông chữ');
	cover(img.front,nameC,'pair');
	realPhoto(2,'Cận cảnh viên đá',nameC);
	angles();spec();gift();
	realPhoto(6,'Hình thật sản phẩm','Citrine thiên nhiên • Sắc vàng mật ong');
	realPhoto(7,'Hình thật sản phẩm','Bông tai nụ • Bạc S925 xi bạch kim');
	realPhoto(8,'Hình thật sản phẩm','Góc nhìn từ trên • Viên chủ 4 li');
	care();
	cover(img.ring,'Nhẫn Amethyst Thiên Nhiên 7 Li','ring');
	cover(img.pendant,'Mặt Dây 3 Cánh Hoa Moissanite Xanh Lá 4 Li','chain');
	const stress=[];
	for(const name of [
		'Bông Tai Nụ 4 Cánh Hoa Mini Citrine Thiên Nhiên 4 Li',
		'Mặt Dây 4 Cánh Hoa Citrine Thiên Nhiên 6 Li',
		'Nhẫn Moissanite Trắng 7 Li',
		'Bông Tai Nụ Citrine Thiên Nhiên 4 Li'.normalize('NFD')
	]){
		start();
		const first=audit.length;
		title(name,1844);
		const rows=audit.splice(first);
		if(rows.map(a=>a.str).join(' ')!==name.normalize('NFC'))throw Error('Mất chữ: '+name);
		stress.push(rows);
	}
	return {frames,audit,stress,...await overview()};
}
function output(result){
	const pre=document.createElement('pre');pre.id='result';pre.textContent=JSON.stringify(result);
	document.body.replaceChildren(pre);
}
draw().then(output).catch(e=>output({error:e.message}));
