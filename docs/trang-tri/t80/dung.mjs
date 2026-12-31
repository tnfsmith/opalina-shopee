// node docs/trang-tri/t80/dung.mjs 1539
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
	8:'../t75/duyet/08.jpg'
};
// Ngọc trai dùng tấm 09 đã duyệt ở T75. Dây trơn không có kiểm định, chỉ có thẻ bảo hành.
if(mon.tron)files.card='../img/the-bao-hanh.webp';
else files[9]='../t75/duyet/09.jpg';
if(!existsSync(files[2]))throw Error('Thiếu ảnh đeo '+files[2]+'. Tệp này chỉ có trên máy chủ shop, không thay bằng ảnh khác mã.');
for(const i of [1,3,5,6,7])files['n'+i]='nguon/'+id+'/n'+i+'.png';
render(files,'duyet/'+id,mon);
