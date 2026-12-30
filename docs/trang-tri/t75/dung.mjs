// Dựng riêng để đối chiếu, không ghi đè bộ chờ duyệt hay tệp ZIP.
import { fileURLToPath } from 'node:url';
import { existsSync } from 'node:fs';
import { render } from '../t69/dung.mjs';

process.chdir(fileURLToPath(new URL('.',import.meta.url)));
const files={};
// T74 giữ nguyên 01, 03–07 và 09 của T73. Chỉ tấm 02 cần ảnh riêng trên máy.
for(let i=1;i<=9;i++)files[i]='../t73/duyet/0'+i+'.jpg';
files[2]='../t74/duyet/02.jpg';
files[8]='duyet/08.jpg';
if(!existsSync(files[2]))throw Error('Thiếu ảnh đeo T74 trên máy chủ shop. Không thay bằng ảnh minh họa T73.');
for(const i of [1,3,5,6,7])files['nu'+i]='local/nu'+i+'.png';
render(files,'local/kiem-lai',{id:'1544'});
