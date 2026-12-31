// T87. Ảnh nhỏ cho từng phân loại: món to, nền trắng, hai dòng chữ nói đúng thứ khách đang chọn.
function fade(x,y,w,h,pad){
	for(const [dx,dy] of [[1,0],[-1,0],[0,1],[0,-1]]){
		const a=dx<0?x+w:x, b=dy<0?y+h:y, g=c.createLinearGradient(a,b,a+pad*dx,b+pad*dy);
		g.addColorStop(0,'#fff');g.addColorStop(1,'#fff0');
		c.fillStyle=g;
		c.fillRect(x-1,y-1,w+2,h+2);
	}
}
// Đặt vừa khung, giữ tỷ lệ, mép ảnh nguồn tan vào nền.
function place(im,[x,y,w,h],tan=40){
	const s=Math.min(w/im.width,h/im.height), left=x+(w-s*im.width)/2, top=y+(h-s*im.height)/2;
	c.drawImage(im,left,top,s*im.width,s*im.height);
	if(tan)fade(left,top,s*im.width,s*im.height,tan);
}
// Chữ đứng trên đường chân cho trước, dù có dấu hay không.
function foot(str,chan,size,face,color,min){
	c.font=face.replace(/(Lora|Jakarta)$/,size+'px $1');
	let m=c.measureText(str.normalize('NFC')), n=size;
	while(m.width>1780&&--n>=min){c.font=face.replace(/(Lora|Jakarta)$/,n+'px $1');m=c.measureText(str.normalize('NFC'));}
	label(str,1000,chan+(m.actualBoundingBoxDescent-m.actualBoundingBoxAscent)/2,1780,n,face,color,'center',min);
}
// Khung bao phần có hình, bỏ qua bóng nhạt.
function muc(im){
	const a=canvas(im.width,im.height);
	a.drawImage(im,0,0);
	const d=a.getImageData(0,0,im.width,im.height).data;
	let l=im.width,t=im.height,r=0,b=0;
	for(let i=0;i<d.length;i+=4)if(Math.min(d[i],d[i+1],d[i+2])<175){
		const x=i/4%im.width, y=Math.floor(i/4/im.width);
		l=Math.min(l,x);r=Math.max(r,x);t=Math.min(t,y);b=Math.max(b,y);
	}
	return [l,t,r,b];
}
function draw1(o){
	start();
	const im=img[o.tep];
	if(o.bay==='day')c.drawImage(im,0,-85);
	else if(o.bay==='mat'){
		const [x0,y0,w,h]=o.cat, cao=o.co===4?1270:1420, s=cao/h, left=1000-((o.vien[0]+o.vien[1])/2-x0)*s, tren=1540-cao;
		c.drawImage(im,x0,y0,w,h,left,tren,w*s,h*s);
		fade(left,tren,w*s,h*s,30);
	}else if(o.bay==='doi'){
		// Canh giữa theo chính đôi bông, không theo khung ảnh nguồn.
		const [l,t,r,b]=muc(im), s=(o.co===4?1500:1720)/(r-l), left=1000-(l+r)/2*s, tren=870-(t+b)/2*s;
		c.drawImage(im,left,tren,im.width*s,im.height*s);
		fade(left,tren,im.width*s,im.height*s,40);
	}else if(o.bay==='chiec'){
		const [x0,y0,w,h]=o.cat, s=(o.co===4?1200:1400)/w;
		c.drawImage(im,x0,y0,w,h,1000-w*s/2,860-h*s/2,w*s,h*s);
		fade(1000-w*s/2,860-h*s/2,w*s,h*s,30);
	}else if(o.bay==='mx')place(im,[-250,70,2500,2500*im.height/im.width],0);
	else place(im,[0,150,2000,2000*im.height/im.width],90);
	logo(false);
	foot(o.chu[0],1738,160,'700 Lora',brown,120);
	foot(o.chu[1],1896,90,'550 Jakarta',ink,76);
	end();
}
async function draw(){
	await loadSources();
	const grid=canvas(400,400);
	for(const o of product.luot)draw1(o);
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.9)};
}
draw().then(output).catch(e=>output({error:e.message}));
