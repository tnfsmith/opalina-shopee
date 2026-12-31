// T83. Bảng size nhẫn. Số đo lấy đúng từ tấm bảng size đang đăng trên hai sàn.
const SIZE=[[8,48,'15,3'],[9,49,'15,6'],[10,50,'15,9'],[11,51,'16,2'],[12,52,'16,5'],[13,53,'16,9'],[14,54,'17,2'],[15,55,'17,5'],[16,56,'17,8'],[17,57,'18,1']];
const CACH=[['Quấn chỉ quanh gốc ngón tay,','đo chiều dài: đó là chu vi.'],['Đo vào cuối ngày,','lúc ngón tay to nhất.'],['Ở giữa hai size','thì chọn size lớn hơn.']];

// Đặt chữ theo đường chân, để số có dấu phẩy và chữ có dấu vẫn thẳng hàng.
function chu(str,x,chan,limit,size,face,color=ink,align='center',min=34){
	c.font=face.replace(/(Lora|Jakarta)$/,size+'px $1');
	const m=c.measureText(str.normalize('NFC'));
	return label(str,x,chan+(m.actualBoundingBoxDescent-m.actualBoundingBoxAscent)/2,limit,size,face,color,align,min);
}

function sizes(){
	start();
	logo(false);
	label('Bảng size nhẫn',115,205,1300,104,'700 Lora',ink,'left');
	const cot=[245,600,985], tren=345, cao=140;
	for(const [i,str] of ['Size','Chu vi','Đường kính'].entries())chu(str,cot[i],tren+56,360,54,'700 Jakarta',brown);
	chu('mm, lòng nhẫn',cot[1],tren+114,340,38,'500 Jakarta',brown);
	chu('mm, lòng nhẫn',cot[2],tren+114,340,38,'500 Jakarta',brown);
	for(const [i,hang] of SIZE.entries()){
		const y=tren+cao*(i+1);
		line(115,y,1185,y,'#c4a36e',i?2:4);
		for(const [k,so] of hang.entries())chu(String(so),cot[k],y+cao/2+24,300,k?62:70,k?'500 Jakarta':'700 Lora',ink);
	}
	line(115,tren+cao*11,1185,tren+cao*11,'#c4a36e',4);
	const im=img.n5, s=700/im.width;
	c.drawImage(im,1235,400,700,im.height*s);
	label('Cách đo tại nhà',1290,1190,600,64,'700 Lora',brown,'left');
	for(const [i,dong] of CACH.entries()){
		const y=1330+i*200;
		c.beginPath();c.arc(1318,y,30,0,7);c.lineWidth=4;c.strokeStyle=gold;c.stroke();
		label(String(i+1),1318,y+2,50,40,'700 Jakarta',brown);
		for(const [k,str] of dong.entries())chu(str,1370,y+14+k*60,520,40,'500 Jakarta',ink,'left');
	}
	end();
}
async function draw(){
	await loadSources();
	sizes();
	return {frames,audit,grid:c.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
