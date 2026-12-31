// node docs/trang-tri/t83/dung.mjs
// Dựng tấm bảng size nhẫn #1521 theo kiểu T75. Không gọi website, Shopee hay R2.
import { copyFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

process.chdir(fileURLToPath(new URL('.',import.meta.url)));
render({
	cover:'../../../assets/frames/chin/cover.webp',
	n5:'../t77/nguon/1521/n5.png'
},'local/bang-size',{so:1});
copyFileSync('local/bang-size/01.jpg','bang-size.jpg');
