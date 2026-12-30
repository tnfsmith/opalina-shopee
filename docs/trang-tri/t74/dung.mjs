// Dựng duy nhất bản trình duyệt #1544. Ảnh mẫu ở trên máy chủ shop.
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

process.chdir(fileURLToPath(new URL('.',import.meta.url)));
const files={model:'local/model.jpg',stud:'local/citrine.png',box:'../img/qua.webp'};
for(const i of [1,3,4,5,6,7,9])files[i]='../t73/duyet/0'+i+'.jpg';
render(files,'duyet',{id:'1544'});
