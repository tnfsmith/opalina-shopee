// Mẫu thử duy nhất cho #1544, không cập nhật bộ đã bàn giao.
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

if(!process.argv[2])throw Error('Cần thư mục ảnh Opalina');
const root=resolve(process.argv[2],'bong-tai-lam-lai');
process.chdir(fileURLToPath(new URL('.',import.meta.url)));
render({
	cover:'../../../assets/frames/chin/cover.webp',
	front:join(root,'2091-E3-CIT-4-tach-nen.png'),
	side:join(root,'dot-2-da-duyet/1512-OPL-E3-CIT-2.png'),
	back:join(root,'dot-2-da-duyet/2090-OPL-E3-CIT-3.png'),
	close:'../t71/nguon/e6.png',
	angle:'../t71/nguon/e2.png',
	model:'local/nguon/deo.png',
	box:'local/nguon/qua.png',
	card:'../img/the-bao-hanh.webp',
	cert:'../img/doji-bia.webp',
	page:'../img/doji-trong.webp'
},'duyet',{id:'1544'});
