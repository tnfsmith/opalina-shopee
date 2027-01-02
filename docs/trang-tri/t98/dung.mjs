// node docs/trang-tri/t98/dung.mjs
// Dựng hai tấm 09 có GRA mà plugin mang theo. Tấm thứ ba (mặt dây) chỉ để so với tấm đã duyệt ở T79.
import { copyFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

process.chdir(fileURLToPath(new URL('.',import.meta.url)));
render({
	cover:'../../../assets/frames/chin/cover.webp',
	card:'../img/the-bao-hanh.webp',
	page:'../img/giay-gra.webp',
	cert:'../img/the-gra.webp'
},'duyet',{so:3,mon:['dây chuyền','lắc tay','mặt dây']});
copyFileSync('duyet/01.jpg','../../../assets/chuan/09-gra-day-chuyen.jpg');
copyFileSync('duyet/02.jpg','../../../assets/chuan/09-gra-lac-tay.jpg');
