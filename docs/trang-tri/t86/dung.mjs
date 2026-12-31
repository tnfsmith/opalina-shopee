// node docs/trang-tri/t86/dung.mjs 51313538626
// Bộ 9 Ảnh cho bài Shopee bán nhiều loại đá của cùng một kiểu mặt dây. Dùng lại ảnh đã duyệt ở T79, T80. Không gọi website, Shopee hay R2.
import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

process.chdir(fileURLToPath(new URL('.',import.meta.url)));
const id=process.argv[2], bai=JSON.parse(readFileSync('mon.json','utf8'))[id];
if(!bai)throw Error('Chưa có bài này trong mon.json');
const kho=JSON.parse(readFileSync('../t79/mon.json','utf8'));
const nguon=(ma,i)=>'../t79/nguon/'+ma+'/n'+i+'.png';
const da=ma=>kho.mon[ma].name.split(' | ').pop().replace('Mặt Dây ','').replace(/ \d Li$/,'');
const sau=bai.san.length>2;
const files={
	cover:'../../../assets/frames/chin/cover.webp',
	2:'../t79/local/'+bai.dau+'/deo.jpg',
	// Chỉ có Moissanite thì dùng tấm 08, 09 có GRA. Có cả đá thiên nhiên thì dùng tấm hai cột của T85.
	8:sau?'../t75/duyet/08.jpg':'../t77/duyet/1520/08.jpg',
	9:sau?'../t85/duyet/54863586985/09.jpg':'../t79/duyet/'+bai.dau+'/09.jpg',
	n1:nguon(bai.dau,1),
	day:'../t80/nguon/2740/n3.png'
};
if(!existsSync(files[2]))throw Error('Thiếu ảnh đeo '+files[2]+'. Tệp này chỉ có trên máy chủ shop.');
for(const i of [5,6])files['n'+i]=nguon(bai.goc[i],i);
for(const ma of bai.san)files['m'+ma]=nguon(ma,3);
const o=ma=>({ma,ten:da(ma),...kho.kieu[kho.mon[ma].kieu]});
const co=ma=>ma==='1547'||ma==='1548'?'4 hoặc 5 li':'4 li';
render(files,'duyet/'+id,{...bai,dau:o(bai.dau),san:bai.san.map(ma=>({...o(ma),co:sau?co(ma):''})),
	goc:Object.fromEntries([5,6].map(i=>[i,o(bai.goc[i])]))});
