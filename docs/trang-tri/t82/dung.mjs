// node docs/trang-tri/t82/dung.mjs 3239
// Dựng tại máy theo chuẩn T75. Không gọi website, Shopee hay R2.
import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

process.chdir(fileURLToPath(new URL('.',import.meta.url)));
const id=process.argv[2], mon=JSON.parse(readFileSync('mon.json','utf8'))[id];
if(!mon)throw Error('Chưa có mã này trong mon.json');
const files={
	cover:'../../../assets/frames/chin/cover.webp',
	2:'local/'+id+'/deo.jpg',
	8:'../t75/duyet/08.jpg',
	9:'../t75/duyet/09.jpg'
};
if(!existsSync(files[2]))throw Error('Thiếu ảnh đeo '+files[2]+'. Tệp này chỉ có trên máy chủ shop, không thay bằng ảnh khác mã.');
for(const i of [1,3,5,6,7])files['n'+i]='nguon/'+id+'/n'+i+'.png';
render(files,'duyet/'+id,mon);
