// Đặt ảnh vào vùng sản phẩm của T74. Giữ tỷ lệ và chừa phần logo, chữ, thước.
const areas={
	1:[100,366,1800,1290],
	3:[30,330,1940,1370],
	5:[120,255,1760,1680],
	6:[92,274,1816,1490],
	7:[40,316,1920,1350]
};

// Làm mờ phần tiếp giáp giữa lề ảnh và nền trắng của mẫu.
function margins(x,y,w,h,pad){
	for(const [dx,dy] of [[1,0],[-1,0],[0,1],[0,-1]]){
		const a=dx<0?x+w:x,b=dy<0?y+h:y;
		const g=c.createLinearGradient(a,b,a+pad*dx,b+pad*dy);
		g.addColorStop(0,'#fff');g.addColorStop(1,'#fff0');
		c.fillStyle=g;
		c.fillRect(x,y,w,h);
	}
}

function place(i){
	start();
	c.drawImage(img[i],0,0);
	if(i===4){
		// Chiếc bên phải tấm 03. Đá rộng 420 px, tâm ngang 1.029 px.
		const s=580/420;
		if(img.nu3.width!==1492||img.nu3.height!==1054)throw Error('Cần đo lại viên đá');
		c.fillRect(415,0,1180,1090);
		c.drawImage(img.nu3,740,140,752,730,1000-289*s,70,752*s,730*s);
		margins(1000-289*s,70,752*s,730*s,46);
	}else{
		const [x,y,w,h]=areas[i], im=img['nu'+i];
		const s=Math.min(w/im.width,h/im.height);
		c.fillRect(x,y,w,h);
		c.drawImage(im,x+(w-s*im.width)/2,y+(h-s*im.height)/2,s*im.width,s*im.height);
		margins(x,y,w,h,68);
	}
	end();
}

async function draw(){
	await loadSources();
	const grid=canvas(1344,1344);
	grid.fillStyle='#e7e2dc';
	grid.fillRect(0,0,1344,1344);
	for(let i=1;i<=9;i++){
		const keep=[2,8,9].includes(i);
		if(keep)frames.push(files[i]);
		else place(i);
		grid.drawImage(keep?img[i]:c.canvas,(i-1)%3*452,Math.floor((i-1)/3)*452,440,440);
	}
	return {frames,audit,grid:grid.canvas.toDataURL('image/jpeg',.96)};
}
draw().then(output).catch(e=>output({error:e.message}));
