// Giữ nguyên ảnh chụp ngoài vùng bông tai. Tọa độ theo ảnh gốc 3.362 × 5.043.
function worn(){
	if(img.model.width!==3362||img.model.height!==5043||img.stud.width!==1254||img.stud.height!==1254)
		throw Error('Sai ảnh mẫu hoặc chi tiết bông tai');
	const scale=W/2700;
	c.save();
	c.scale(scale,scale);
	c.translate(-425,-850);
	c.drawImage(img.model,0,0);
	// Đường kính đá trên mẫu khoảng 156 px. Trên chi tiết mới là 202 px.
	const patch=canvas(500,500),ratio=156/202;
	patch.drawImage(img.stud,250-622*ratio,250-590*ratio,1254*ratio,1254*ratio);
	const fade=patch.createRadialGradient(250,250,155,250,250,245);
	fade.addColorStop(0,'#fff');
	fade.addColorStop(1,'#fff0');
	patch.globalCompositeOperation='destination-in';
	patch.fillStyle=fade;
	patch.fillRect(0,0,500,500);
	c.drawImage(patch.canvas,1942-250,2904-250);
	c.restore();
}

async function draw(){
	await loadSources();
	const grid=canvas(1344,1344);
	grid.fillStyle='#e7e2dc';
	grid.fillRect(0,0,1344,1344);
	for(let i=1;i<=9;i++){
		let photo=img[i];
		if(i===2||i===8){
			start();
			if(i===2)worn();
			else c.drawImage(img.box,0,0,W,W);
			end();
			photo=c.canvas;
		}else frames.push(files[i]);
		grid.drawImage(photo,(i-1)%3*452,Math.floor((i-1)/3)*452,440,440);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
