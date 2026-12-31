// node docs/trang-tri/t87/dung.mjs <nhóm>   (xem các nhóm: node docs/trang-tri/t87/danh-sach.mjs)
// Ảnh nhỏ cho từng phân loại. Dùng lại ảnh đã duyệt ở T75, T78, T79, T80. Không gọi website, Shopee hay R2.
import { readFileSync, renameSync, mkdirSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';
import nhom from './danh-sach.mjs';

process.chdir(fileURLToPath(new URL('.',import.meta.url)));
const ten=process.argv[2], cac=nhom[ten];
if(!cac)throw Error('Chọn một nhóm: '+Object.keys(nhom).join(', '));
const mat=JSON.parse(readFileSync('../t79/mon.json','utf8')), tai=JSON.parse(readFileSync('../t78/mon.json','utf8'));
// #1544 dựng ở T75, cùng khuôn và cùng vị trí viên đá với #1542.
tai.mon['1544']=tai.mon['1542'];
const nguon={
	mat:m=>'../t79/nguon/'+m+'/n3.png', day:m=>'nguon/'+m+'-day.jpg',
	mx:()=>'../t80/nguon/2740/n3.png', cb:()=>'../t80/nguon/2740/n5.png',
	doi:m=>(m==='1544'?'../t85/nguon/':'../t78/nguon/')+m+'/n3.png'
};
nguon.chiec=nguon.doi;
// Mỗi lượt tám ảnh để trình duyệt không quá tải.
mkdirSync('duyet',{recursive:true});
for(let i=0;i<cac.length;i+=8){
	const luot=cac.slice(i,i+8).map(o=>{
		const tep=nguon[o.bay](o.tu), k=o.bay==='mat'?mat.kieu[mat.mon[o.tu].kieu]:o.bay==='chiec'?{...tai.kieu[tai.mon[o.tu].kieu],...tai.mon[o.tu]}:{};
		return {...o,tep,vien:k.vien,cat:k.cat};
	});
	const files={cover:'../../../assets/frames/chin/cover.webp'};
	for(const o of luot)files[o.tep]=o.tep;
	const tam='local/'+ten+'-'+i;
	render(files,tam,{so:luot.length,luot});
	luot.forEach((o,j)=>renameSync(tam+'/'+String(j+1).padStart(2,'0')+'.jpg','duyet/'+o.ma+'.jpg'));
}
writeFileSync('duyet/danh-sach.json',JSON.stringify(Object.values(nhom).flat().map(o=>({ma:o.ma,chu:o.chu})),null,'\t').replace(/\n\t\t+/g,' ').replace(/\n\t\}/g,' }')+'\n');
