// node docs/trang-tri/t84/dung.mjs
// Dựng bảng size cho bốn nhẫn #1520, #1522, #1523, #1524 bằng đúng mẫu của T83. Không gọi website, Shopee hay R2.
import { copyFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

process.chdir(fileURLToPath(new URL('../t83/',import.meta.url)));
for(const ma of [1520,1522,1523,1524]){
	render({
		cover:'../../../assets/frames/chin/cover.webp',
		n5:`../t77/nguon/${ma}/n5.png`
	},`../t84/local/bang-size-${ma}`,{so:1});
	copyFileSync(`../t84/local/bang-size-${ma}/01.jpg`,`../t84/bang-size-${ma}.jpg`);
}
