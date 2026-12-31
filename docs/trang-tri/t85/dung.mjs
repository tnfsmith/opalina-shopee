// node docs/trang-tri/t85/dung.mjs 54863586985
// Bộ 9 Ảnh cho bài Shopee bán sáu đôi. Dùng lại ảnh đã duyệt ở T75, T78. Không gọi website, Shopee hay R2.
import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

process.chdir(fileURLToPath(new URL('.',import.meta.url)));
const id=process.argv[2], bai=JSON.parse(readFileSync('mon.json','utf8'))[id];
if(!bai)throw Error('Chưa có bài này trong mon.json');
const kho=JSON.parse(readFileSync('../t78/mon.json','utf8')), kieu=kho.kieu[bai.kieu];
// #1544 dựng ở T75, cùng khuôn và cùng vị trí viên đá với #1542.
kho.mon['1544']={...kho.mon['1542'],name:'Citrine Thiên Nhiên'};
const nguon=(ma,i)=>ma==='1544'?'nguon/1544/n'+i+'.png':'../t78/nguon/'+ma+'/n'+i+'.png';
const da=ma=>ma==='1544'?'Citrine Thiên Nhiên':kho.mon[ma].name.split(' | ').pop().replace('Bông Tai Nụ ','').replace(' 4 Li','');
const files={
	cover:'../../../assets/frames/chin/cover.webp',
	2:'../t78/local/'+bai.dau+'/deo.jpg',
	8:'../t75/duyet/08.jpg',
	card:'../img/the-bao-hanh.webp',gra:'../img/the-gra.webp',doji:'../img/doji-bia.webp',
	n1:nguon(bai.dau,1),n4:nguon(bai.dau,3)
};
if(!existsSync(files[2]))throw Error('Thiếu ảnh đeo '+files[2]+'. Tệp này chỉ có trên máy chủ shop.');
for(const i of [5,6,7])files['n'+i]=nguon(bai.goc[i],i);
for(const ma of bai.san)files['m'+ma]=nguon(ma,3);
const o=ma=>({ma,ten:da(ma),vien:kho.mon[ma].vien||kieu.vien,cat:kho.mon[ma].cat||kieu.cat});
render(files,'duyet/'+id,{...kieu,...bai,dau:o(bai.dau),san:bai.san.map(o),chu:Object.fromEntries([5,6,7].map(i=>[i,da(bai.goc[i])]))});
