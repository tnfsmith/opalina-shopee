/* Ảnh bìa và banner gian hàng: cảnh 3D (ra/bia-<dịp>[-2|-3].png, bia-<dịp>[-2|-3]-vuong|bia|the.png) + logo + nét vàng. Chữ để plugin viết, chỗ đặt chữ nằm ở CHO.
   Mỗi dịp có ba ảnh cho từng loại: banner là lời của ảnh thứ nhất, LOI là lời của ảnh thứ hai và thứ ba. Bày món nào: canh.json.
   wide = banner 2:1, square = banner 1:1, shop = ảnh bìa (Shopee đè tên shop, ô tìm kiếm, nút bấm lên nên không chữ, không logo), card = banner ở tab Sản phẩm. */
const COVERS={
 lua:{name:'Khoảnh Khắc Lụa',when:'Quanh năm',months:[4,5,8],about:'Lụa champagne, bệ đá travertine, hoa trắng. Bày nhẫn, bông tai, mặt dây đá màu và dây chuyền ngọc trai.',banner:['Khoảnh khắc','tỏa sáng','Đá quý, Moissanite, bạc S925'],ink:'#573817',soft:'#6a4f33',veil:'#fff3dc',tone:'',fill:'#7a6640',toi:'#3a2208'},
 ngoc:{name:'Ngọc Trai',when:'Quanh năm, khi muốn đẩy dòng ngọc trai',months:[],about:'Lụa ngà, bia đá trắng, dây chuyền ngọc trai bạc trắng và bạc hồng, dây bướm, mặt dây vỏ ốc, lắc tay.',banner:['Dịu dàng','ngọc trai','Dây chuyền ngọc trai Opalina'],ink:'#463b32',soft:'#5f544a',veil:'#ffffff',tone:'',fill:'#7a6640',toi:'#2c251e'},
 tet:{name:'Xuân Phú Quý',when:'Tết',months:[1,2],about:'Lụa đỏ, trăng vàng, mai vàng, ngọc vàng. Bày Garnet, Citrine và ngọc trai bạc hồng.',banner:['Lộc xuân','trao tay','Garnet và Citrine, bạc S925'],ink:'#ffe7ae',soft:'#ffeccb',veil:'#4a0207',tone:'light',fill:'#f8dc9d',toi:'#3a0003'},
 hong:{name:'Ngày Của Nàng',when:'Valentine, 8/3, 20/10',months:[3,10],about:'Lụa hồng phấn, hoa hồng nhạt, cổng vòm đá. Bày Moissanite, Amethyst, Garnet và ngọc trai.',banner:['Dành riêng','cho nàng','Quà trang sức bạc S925'],ink:'#74293a',soft:'#7b4450',veil:'#fff0ec',tone:'',fill:'#8d5a4a',toi:'#3f131c'},
 dem:{name:'Đêm Lễ Hội',when:'Ngày đôi 9.9–12.12, Noel, năm mới',months:[9,11,12],about:'Lụa xanh ngọc lục, vòng vàng, quả cầu vàng. Bày Moissanite, Citrine, Topaz và ngọc trai.',banner:['Lấp lánh','đêm hội','Moissanite, đá quý, bạc S925'],ink:'#f9e4ae',soft:'#efe9d6',veil:'#01130e',tone:'light',fill:'#f3d699',toi:'#00100b'},
 bien:{name:'Lụa Biển Xanh',when:'Quanh năm, mùa hè',months:[6,7],about:'Cảnh của Khoảnh Khắc Lụa với lụa xanh nước biển, hoa trắng. Bày Moissanite, Topaz, Amethyst và ngọc trai.',banner:['Mát như','gió biển','Moissanite, Topaz, bạc S925'],ink:'#17394a',soft:'#2e5364',veil:'#f0f9fc',tone:'',fill:'#3b6a80',toi:'#0c2836'},
 da:{name:'Ngọc Trai Đêm',when:'Quanh năm, khi muốn đẩy dòng ngọc trai',months:[],about:'Cảnh của Ngọc Trai với lụa xám đêm, bia đá sẫm. Viên ngọc nổi hẳn lên.',banner:['Ngọc sáng','trong đêm','Dây chuyền ngọc trai Opalina'],ink:'#f3e6cd',soft:'#e6dfd3',veil:'#0b0e15',tone:'light',fill:'#f0d9a8',toi:'#090b11'},
 mai:{name:'Xuân Phú Quý Vàng',when:'Tết',months:[],about:'Cảnh của Xuân Phú Quý với lụa vàng, hoa đào. Bày Citrine, Garnet và ngọc trai.',banner:['Xuân vàng','đầy nhà','Citrine và Garnet, bạc S925'],ink:'#6e1010',soft:'#6f2a12',veil:'#fff0c4',tone:'',fill:'#8d1f16',toi:'#3d1c00'},
 oai:{name:'Ngày Của Nàng Tím',when:'Valentine, 8/3, 20/10',months:[],about:'Cảnh của Ngày Của Nàng với lụa tím oải hương, hoa tím nhạt. Bày Amethyst, Moissanite và ngọc trai.',banner:['Tím dịu','cho nàng','Amethyst, Moissanite, bạc S925'],ink:'#42235f',soft:'#5b4273',veil:'#faf4ff',tone:'',fill:'#6a4b8c',toi:'#22112f'},
 khuya:{name:'Đêm Lễ Hội Xanh Thẳm',when:'Ngày đôi 9.9–12.12, Noel, năm mới',months:[],about:'Cảnh của Đêm Lễ Hội với lụa xanh đêm. Bày Moissanite, Amethyst, Citrine và ngọc trai.',banner:['Đêm sâu','đá sáng','Moissanite, đá quý, bạc S925'],ink:'#f5e6bd',soft:'#e8ebf3',veil:'#030a1c',tone:'light',fill:'#f3d699',toi:'#030818'},
};
const LOI={
 lua:[['Một sáng','nhẹ nhàng','Ngọc trai và Citrine, bạc S925'],['Món nhỏ','mỗi ngày','Nhẫn, bông tai, mặt dây bạc S925']],
 ngoc:[['Vỏ ốc','giữ ngọc','Mặt dây, lắc tay ngọc trai biển'],['Bạc hồng','ôm viên ngọc','Dây chuyền bạc S925 sắc hồng']],
 tet:[['Đỏ thắm','đầu năm','Garnet, Citrine và ngọc trai'],['Quà Tết','cho cả nhà','Nhẫn, mặt dây, bông tai bạc S925']],
 hong:[['Tím và trắng','cho ngày vui','Ngọc trai, Amethyst, Moissanite'],['Có hoa rồi','thêm món này','Garnet, Citrine, Amethyst']],
 dem:[['Xuống phố','đêm cuối năm','Moissanite xanh, Topaz, ngọc trai'],['Hộp quà','mở lúc khuya','Nhẫn, mặt dây, bông tai bạc S925']],
 bien:[['Áo trắng','thêm chút xanh','Moissanite, Topaz và ngọc trai'],['Hẹn nhau','chiều nay','Nhẫn, mặt dây, bông tai bạc S925']],
 da:[['Cánh bướm','và vỏ ốc','Lắc tay, mặt dây ngọc trai biển'],['Váy đen','ngọc trắng','Dây chuyền ngọc trai, bạc S925']],
 mai:[['Đào đã nở','quà đã gói','Garnet, Citrine và ngọc trai'],['Mùng một','đeo gì đẹp?','Nhẫn, mặt dây, bông tai bạc S925']],
 oai:[['Nàng hợp','màu tím','Amethyst và ngọc trai, bạc S925'],['Hoa sẽ tàn','quà ở lại','Nhẫn, mặt dây, bông tai bạc S925']],
 khuya:[['Trời đầy sao','mình hẹn nhau','Ngọc trai, Citrine, Moissanite'],['Pháo hoa','trên tay','Moissanite xanh và Garnet']],
};
for(const id in LOI)LOI[id].forEach((b,i)=>COVERS[id+'-'+(i+2)]={...COVERS[id],banner:b});
const NET=(x,y,w,c,giua)=>{const m=giua?x:x+w/2,a=m-w/2,b=m+w/2;return `<g fill="${c}"><path d="M${a},${y}L${m-26},${y-1.1}Q${m-10},${y-1} ${m},${y+9}Q${m+10},${y-1} ${m+26},${y-1.1}L${b},${y}L${m+26},${y+1.1}Q${m+9},${y+2} ${m},${y+13}Q${m-9},${y+2} ${m-26},${y+1.1}Z"/><path d="M${m},${y-13}Q${m+2},${y-2} ${m+9},${y}Q${m+2},${y+2} ${m},${y+9}Q${m-2},${y+2} ${m-9},${y}Q${m-2},${y-2} ${m},${y-13}Z"/><circle cx="${a}" cy="${y}" r="2.6"/><circle cx="${b}" cy="${y}" r="2.6"/></g>`};
const CHO={
 wide:{w:1200,h:600,anh:'',logo:[142,46,150],net:[64,350,300],texts:[['h1',64,232,68,'serif-bold',430,'start'],['h2',64,310,68,'serif-bold',385,'start'],['sub',64,398,23,'sans',390,'start']]},
 square:{w:1200,h:1200,anh:'-vuong',logo:[172,56,184],net:[74,414,400],texts:[['h1',74,286,86,'serif-bold',640,'start'],['h2',74,380,86,'serif-bold',560,'start'],['sub',74,470,30,'sans',460,'start']]},
 shop:{w:1200,h:518,anh:'-bia',texts:[]},
 card:{w:720,h:1108,anh:'-the',logo:[360,30,128],net:[360,276,300,1],texts:[['h1',360,190,62,'serif-bold',640,'middle'],['h2',360,254,62,'serif-bold',640,'middle'],['sub',360,320,27,'sans',620,'middle']]},
};
function bia(id,k,chu){const c=COVERS[id],o=CHO[k],g=c.tone?'#e6c07a':'#b98a45',dung=k==='card',X=dung?'x2="0" y2="1"':'x2="1" y2="0"',m=c.tone?[.62,.4]:[.55,.34];
 let s=`<svg xmlns="http://www.w3.org/2000/svg" width="${o.w}" height="${o.h}" viewBox="0 0 ${o.w} ${o.h}"><defs>${GOLD}<linearGradient id="v" x1="0" y1="0" ${X}><stop offset="0" stop-color="${c.veil}" stop-opacity="${m[0]}"/><stop offset=".5" stop-color="${c.veil}" stop-opacity="${m[1]}"/><stop offset="1" stop-color="${c.veil}" stop-opacity="0"/></linearGradient><linearGradient id="t" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="${c.toi}" stop-opacity=".5"/><stop offset=".42" stop-color="${c.toi}" stop-opacity=".4"/><stop offset=".64" stop-color="${c.toi}" stop-opacity="0"/></linearGradient><linearGradient id="f" x1="0" y1="0" x2="0" y2="1"><stop offset="${k==='square'?.22:.68}" stop-color="#fff"/><stop offset="${k==='square'?.44:.9}" stop-color="#fff" stop-opacity="0"/></linearGradient><mask id="m"><rect width="${o.w}" height="${o.h}" fill="url(#f)"/></mask></defs><image href="qua3d/ra/bia-${id}${o.anh}.png" width="${o.w}" height="${o.h}"/>`;
 if(k==='shop')s+=`<rect width="1200" height="518" fill="url(#t)"/>`;
 else{s+=dung?`<rect width="720" height="420" fill="url(#v)"/>`:`<rect width="${k==='square'?1000:600}" height="${o.h}" fill="url(#v)" mask="url(#m)"/>`;s+=logo(...o.logo,c.fill,{tone:c.tone})+NET(...o.net.slice(0,3),g,o.net[3])}
 if(chu)for(const [key,x,y,z,f,w,a] of o.texts)s+=`<text x="${x}" y="${y}" font-size="${z}" text-anchor="${a}" fill="${key==='sub'?c.soft:c.ink}" font-family="${f[1]==='e'?'Lora':'Work Sans'}" font-weight="${/bold/.test(f)?600:400}">${c.banner[{h1:0,h2:1,sub:2}[key]]}</text>`;
 return s+'</svg>'}
/* Danh sách cho plugin: mỗi bộ một mục, more = ảnh thứ hai và thứ ba, mỗi ảnh có lời và chỗ đặt chữ riêng. node bia.js ten: chỉ in tên các ảnh, cảnh 3D trước, kiểu phẳng sau */
if(typeof module!=='undefined'){const {PHANG,COP,chuPhang}=require('./bo.js'),out={};
 const canh=id=>Object.fromEntries(Object.entries(CHO).map(([k,o])=>[k,{w:o.w,h:o.h,file:`bia/${id}-${k}`,photos:[],texts:o.texts.map(([key,x,y,s,f,w,a])=>({k:key,x,y,s,a,c:key==='sub'?COVERS[id].soft:COVERS[id].ink,f,w})),icons:[]}]));
 const phg=id=>Object.fromEntries(Object.entries(COP).map(([k,[w,h]])=>[k,{w,h,file:`bia/${id}-${k}`,photos:[],texts:chuPhang(id,k),icons:[]}]));
 const THU='lua bien ngoc da tet mai hong oai dem khuya suong than cham su lam phan kem reu vang tim luoi giay'.split(' '), // thứ tự trên trang: bộ đổi màu đứng ngay sau bộ gốc của nó
  goc=o=>THU.filter(i=>o[i]),bo=(o,ve,id)=>['','-2','-3'].map(b=>({banner:o[id+b].banner,kinds:ve(id+b)}));
 for(const [o,ve,flat] of [[COVERS,canh,0],[PHANG,phg,1]])for(const id of goc(o)){const c=o[id],[a,...more]=bo(o,ve,id);out[id]={name:c.name,when:c.when,months:c.months||[],about:c.about,...a,...(flat?{flat:1}:{}),more}}
 for(const o of [COVERS,PHANG])for(const i in o)if(!THU.includes(i.split('-')[0]))throw Error('Thiếu trong THU: '+i);
 if(process.argv[2]==='ten')process.stdout.write(JSON.stringify([COVERS,PHANG].map(o=>goc(o).flatMap(i=>['','-2','-3'].map(b=>i+b)))));else process.stdout.write(JSON.stringify(out))}
