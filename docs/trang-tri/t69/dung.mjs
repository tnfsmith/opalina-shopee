// Dựng mẫu ngoại tuyến. Không đọc tài khoản, không kết nối hai sàn.
import { readFileSync as read, writeFileSync as write, mkdirSync, mkdtempSync, rmSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { join, resolve } from 'node:path';
import { tmpdir } from 'node:os';
import { createHash } from 'node:crypto';

if (process.argv[1] && resolve(process.argv[1])===fileURLToPath(import.meta.url)) {
	if (!process.argv[2]) throw Error('Cần đường dẫn thư mục opalina-anh-nen-trang');
	const root = resolve(process.argv[2]);
	process.chdir(fileURLToPath(new URL('.', import.meta.url)));
	const files = {
		cover: '../../../assets/frames/chin/cover.webp',
		view: '../../../assets/frames/chin/view.webp',
		gift: '../img/qua.webp',
		card: '../img/the-bao-hanh.webp',
		cert: '../img/doji-bia.webp',
		page: '../img/doji-trong.webp',
		front: join(root,'bong-tai-lam-lai/2091-E3-CIT-4-tach-nen.png'),
		side: join(root,'bong-tai-lam-lai/dot-2-da-duyet/1512-OPL-E3-CIT-2.png'),
		back: join(root,'bong-tai-lam-lai/dot-2-da-duyet/2090-OPL-E3-CIT-3.png'),
		ring: join(root,'nhan-mat-day-sua-mau-da/da-duyet/2156-OPL-RG-AME-7-3.png'),
		pendant: join(root,'nhan-mat-day-sua-mau-da/da-duyet/2144-OPL-PF-MSG-4-3.png')
	};
	for (const i of [1,2,6,7,8]) files[i] = 'local/cu-'+i+'.jpg';
	render(files,'duyet');
}

export function render(files,out,product=null){
	const edge = process.env.EDGE_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
	const fonts = [
		['Lora','../../../assets/fonts/Lora-Regular.ttf','400','normal'],
		['Lora','../../../assets/fonts/Lora-Bold.ttf','700','normal'],
		['Lora','../t69/local/Lora-Italic.ttf','400 700','italic','22d8d8854b53807aa664ca34f2031a9ed57a1d0dea296b8b96cdd3aad937a2b3'],
		['Jakarta','../t69/local/Jakarta.ttf','200 800','normal','89b3fb38aa0d275d7a731d0d817a4f1622b316b4d7fbdedcf02ee9099ff68bc8']
	];
	const css = fonts.map(([family,file,weight,style,sha])=>{
		const data=read(file);
		if (sha && createHash('sha256').update(data).digest('hex')!==sha) throw Error('Sai tệp '+file);
		return '@font-face{font-family:'+family+';font-style:'+style+';font-weight:'+weight+';src:url(data:font/ttf;base64,'+data.toString('base64')+')}';
	}).join('');
	const images = Object.fromEntries(Object.entries(files).map(([k,f])=>[k,'data:image/'+f.split('.').pop().replace('jpg','jpeg')+';base64,'+read(f).toString('base64')]));
	const html='<!doctype html><meta charset=utf-8><style>'+css+'</style><body><script>const files='+JSON.stringify(images)+';\n'+'const product='+JSON.stringify(product)+';\n'+read('../t69/mau-chung.js','utf8')+'\n'+read('mau.js','utf8')+'</script>';
	mkdirSync(out,{recursive:true});
	const profile=mkdtempSync(join(tmpdir(),'opalina-t69-'));
	let run;
	try {
		const page=join(profile,'render.html');
		write(page,html);
		run=spawnSync(edge,['--headless=new','--disable-gpu','--no-first-run','--disable-extensions','--disable-background-networking','--user-data-dir='+profile,'--virtual-time-budget=20000','--dump-dom',pathToFileURL(page).href],{windowsHide:true,maxBuffer:100*1024*1024,encoding:'utf8',timeout:110000});
	} finally {
		rmSync(profile,{recursive:true,force:true,maxRetries:5});
	}
	if (run.error) throw run.error;
	if (run.status!==0) throw Error('Trình duyệt dừng với mã '+run.status);
	const result=run.stdout.match(/<pre id="result">([^<]+)<\/pre>/);
	if(!result) throw Error('Trình duyệt không trả ảnh. Kiểm tra EDGE_PATH và bộ nhớ.');
	const data=JSON.parse(result[1]);
	if(data.error) throw Error(data.error);
	if(data.frames.length!==(product?product.so||9:11) || (!product && data.stress.length!==4)) throw Error('Thiếu tấm hoặc thiếu tên thử');
	const outputs=data.frames.map((frame,i)=>[String(i+1).padStart(2,'0'),frame]);
	outputs.push(['tong-quan',data.grid]);
	if(!product) outputs.push(['so-sanh',data.compare]);
	const checked=outputs.map(([name,f])=>{
		if(!f.startsWith('data:image/jpeg;base64,'))throw Error('Sai định dạng '+name);
		const bytes=Buffer.from(f.split(',')[1],'base64');
		if(bytes.length>=2000000) throw Error('Vượt 2 MB: '+name);
		return [name,bytes];
	});
	for(const [name,bytes] of checked){
		write(out+'/'+name+'.jpg',bytes);
		console.log(name,bytes.length);
	}
	write(out+'/kiem-tra.json',JSON.stringify(data.audit,null,2));
	if(!product) write(out+'/thu-ten-dai.json',JSON.stringify(data.stress,null,2));
	console.log(data.audit.length+' khối chữ đã kiểm');
}
