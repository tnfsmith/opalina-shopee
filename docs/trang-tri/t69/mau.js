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
	await loadSources();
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
draw().then(output).catch(e=>output({error:e.message}));
