// T77. Nhẫn theo chuẩn T75. Ảnh nguồn đã có bóng, không đổ thêm bóng lần nữa.
// Vị trí từng tấm và vùng đo viên đá nằm trong mon.json, dựng món khác thì đo lại.
const {name,rows,size,cho,vien}=product;

// Ảnh nguồn nền trắng tuyệt đối, đặt vừa khung, giữ tỷ lệ.
function place(im,[x,y,w,h]){
	const s=Math.min(w/im.width,h/im.height), left=x+(w-s*im.width)/2, top=y+(h-s*im.height)/2;
	c.drawImage(im,left,top,s*im.width,s*im.height);
	return {s,left,top};
}

function cover(){
	start();
	place(img.n1,cho[1]);
	logo();rules(255,319);
	title(name,1820);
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
	const p=place(img.n3,cho[4]);
	logo(false);
	// Thước đặt phía trên, hai vạch dóng xuống đúng mép viên đá, không tính chấu.
	const l=p.left+vien[0]*p.s, r=p.left+vien[1]*p.s, mid=p.top+vien[2]*p.s, y=cho.thuoc;
	for(const x of [l,r]){
		line(x,y-30,x,y+30,gold,4);
		c.save();c.setLineDash([9,11]);line(x,y+44,x,mid-26,'#c4a36e',3);c.restore();
	}
	const half=label(size,(l+r)/2,y,r-l-120,76,'700 Lora',brown)/2+26;
	line(l,y,(l+r)/2-half,y,gold,3);line((l+r)/2+half,y,r,y,gold,3);
	for(const [i,[key,value]] of rows.entries()){
		const x=i%2?1060:115, yy=i<2?1430:1742;
		line(x,yy-95,x+825,yy-95,'#c4a36e',3);
		row(key,x,yy+24,62,'600 Jakarta',brown,45);
		row(value,x,yy+130,75,'700 Lora',ink,58);
	}
	end();
}

async function draw(){
	await loadSources();
	const grid=canvas(1344,1344);
	grid.fillStyle='#e7e2dc';
	grid.fillRect(0,0,1344,1344);
	for(let i=1;i<=9;i++){
		if([2,8,9].includes(i))frames.push(files[i]);
		else if(i===1)cover();
		else if(i===4)specs();
		else single(i);
		grid.drawImage([2,8,9].includes(i)?img[i]:c.canvas,(i-1)%3*452,Math.floor((i-1)/3)*452,440,440);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
