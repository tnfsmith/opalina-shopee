// Danh sách ảnh phân loại của T87. Mỗi dòng một ảnh: mã tệp, cách bày, hai dòng chữ.
import { readFileSync } from 'node:fs';
const kho=JSON.parse(readFileSync(new URL('../t79/mon.json',import.meta.url),'utf8')).mon;
const ten={MSW:'Moissanite trắng',MSG:'Moissanite xanh lá',GAR:'Garnet thiên nhiên',AME:'Amethyst thiên nhiên',CIT:'Citrine thiên nhiên',TPZ:'Topaz thiên nhiên',PER:'Peridot thiên nhiên'};
const nhom={};
const them=(n,ma,o)=>(nhom[n]??=[]).push({ma,...o});

// Mặt dây 3 cánh, 4 cánh hoa: mặt dây lẻ, kèm dây (Shopee tách độ dài ở nhóm phân loại thứ hai), kèm dây 42 cm, kèm dây 45 cm.
for(const ma of ['1530','1531','1532','1533','1534','1535','1536','1537','1538','1555']){
	const da=ten[kho[ma].loai], li=parseInt(kho[ma].size), n=kho[ma].kieu==='PC'?'bon-canh':'ba-canh';
	them(n,'mat-'+ma,{bay:'mat',tu:ma,chu:['Mặt dây',da+', '+li+' li']});
	if(kho[ma].gra)them(n,'day-'+ma,{bay:'day',tu:ma,chu:['Mặt + dây',da+', '+li+' li']});
	for(const cm of [42,45])them(n,'day'+cm+'-'+ma,{bay:'day',tu:ma,chu:['Mặt + dây '+cm+' cm',da+', '+li+' li']});
}
// Mặt dây một viên. Moissanite có 4 li và 5 li.
for(const [ma,li] of [['1548',5],['1548',4],['1547',5],['1547',4],['3653',4],['3657',4],['3661',4],['3665',4]]){
	const da=ten[kho[ma].loai], duoi=ma+(ma<'2000'?'-'+li:'');
	them('mot-vien','mat-'+duoi,{bay:'mat',tu:ma,co:li,chu:['Mặt dây '+li+' li',da]});
	them('mot-vien','day-'+duoi,{bay:'day',tu:ma+(ma<'2000'&&li===4?'-4':''),co:li,chu:['Mặt '+li+' li + dây',da]});
}
// Dây bán riêng.
for(const [k,loai] of [['mx','Dây mắc xích'],['cb','Dây chấm bi']])for(const cm of ['',42,45])
	them('day-tron','day-'+k+(cm&&'-'+cm),{bay:k,chu:[loai+(cm&&' '+cm+' cm'),'Bạc S925, cỡ 1 li']});
// Bông tai nụ tròn: một đôi hoặc một chiếc.
for(const [ma,loai,cac] of [['1546','MSW',[4,5]],['1545','MSG',[4,5]],['1543','AME',[4]],['1544','CIT',[4]],['1542','GAR',[4]],['1541','TPZ',[4]]])
	for(const li of cac)for(const k of ['doi','chiec'])
		them('nu-tron',k+'-'+ma+'-'+li,{bay:k,tu:ma,co:li,chu:['1 '+(k==='doi'?'đôi':'chiếc')+', '+li+' li',ten[loai]]});
// Bông tai nụ 4 cánh hoa mini: bài Shopee 42687255000 chọn theo loại đá, bán theo đôi.
for(const [ma,loai] of [['1526','MSW'],['1525','MSG'],['1527','GAR'],['1529','AME'],['1528','CIT'],['3671','PER']])
	them('nu-canh-hoa','doi-'+ma,{bay:'doi',tu:ma,co:5,chu:[ten[loai].replace(' thiên nhiên',''),'1 đôi, 4 li']});
export default nhom;
if(process.argv[1]?.endsWith('danh-sach.mjs'))console.log(Object.entries(nhom).map(([k,v])=>k+' '+v.length).join('\n'),'\n'+Object.values(nhom).flat().length);
