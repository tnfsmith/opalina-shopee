// Dựng tại máy, không gọi website hoặc Shopee.
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { render } from '../t69/dung.mjs';

if (!process.argv[2]) throw Error('Cần đường dẫn kho ảnh Opalina');
const root=resolve(process.argv[2],'bong-tai-lam-lai');
process.chdir(fileURLToPath(new URL('.',import.meta.url)));
const catalog={
	1544:['Citrine thiên nhiên'],
	1520:['Moissanite xanh lá',1481,2173],
	1521:['Citrine thiên nhiên',1482,2161],
	1522:['Amethyst thiên nhiên',1483,2159],
	1523:['Garnet thiên nhiên',1484,2165],
	1524:['Moissanite trắng',1485,2177]
};
for(const [id,[stone,main,alt]] of Object.entries(catalog)){
	const gra=stone.startsWith('Moissanite');
	const files={
		cover:'../../../assets/frames/chin/cover.webp',
		card:'../img/the-bao-hanh.webp',
		gift:gra?'../img/qua-moi.webp':'../img/qua.webp',
		cert:gra?'../img/giay-gra.webp':'../img/doji-bia.webp',
		page:gra?'../img/the-gra.webp':'../img/doji-trong.webp'
	};
	if(main){
		files.main='../t70/duyet/'+main+'.png';
		files.alt='../t70/duyet/'+alt+'.png';
		files.angle='nguon/g'+id+'.png';
		files.set='nguon/b'+id+'.png';
	}else{
		files.front=join(root,'2091-E3-CIT-4-tach-nen.png');
		files.side=join(root,'dot-2-da-duyet/1512-OPL-E3-CIT-2.png');
		files.back=join(root,'dot-2-da-duyet/2090-OPL-E3-CIT-3.png');
		files.close='nguon/e6.png';
		files.angle='nguon/e2.png';
	}
	console.log('Mẫu',id);
	render(files,'duyet/'+id,{id,stone,gra});
}
