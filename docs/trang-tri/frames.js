/* Khung trang trí Opalina: mỗi mẫu là một hàm trả về SVG. Đơn vị: 1200 = cạnh ảnh vuông. */
const GOLD='<linearGradient id="gold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8f6630"/><stop offset=".22" stop-color="#d8b26a"/><stop offset=".45" stop-color="#fbeec4"/><stop offset=".62" stop-color="#d0a259"/><stop offset="1" stop-color="#8a5f2b"/></linearGradient>'
+'<linearGradient id="goldv" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f6e3b0"/><stop offset=".5" stop-color="#d3a860"/><stop offset="1" stop-color="#a87a3b"/></linearGradient>'
+'<linearGradient id="goldd" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#7d5a2c"/><stop offset=".5" stop-color="#a98147"/><stop offset="1" stop-color="#7d5a2c"/></linearGradient>'
+'<radialGradient id="pearl" cx=".66" cy=".3" r=".82"><stop offset="0" stop-color="#fff"/><stop offset=".16" stop-color="#fffaf2"/><stop offset=".42" stop-color="#e6c9a3"/><stop offset=".6" stop-color="#c99f6d"/><stop offset=".8" stop-color="#e2c6a2"/><stop offset="1" stop-color="#f7ead8"/></radialGradient>'
+'<radialGradient id="pearlw" cx=".64" cy=".3" r=".85"><stop offset="0" stop-color="#fff"/><stop offset=".25" stop-color="#fdf8f0"/><stop offset=".55" stop-color="#e8dccb"/><stop offset=".74" stop-color="#cdbba4"/><stop offset=".9" stop-color="#eadfce"/><stop offset="1" stop-color="#fbf5ea"/></radialGradient>'
+'<filter id="sh" x="-30%" y="-30%" width="160%" height="160%"><feDropShadow dx="0" dy="5" stdDeviation="9" flood-color="#1c130a" flood-opacity=".32"/></filter>'
+'<filter id="shs" x="-40%" y="-40%" width="180%" height="180%"><feDropShadow dx="0" dy="2" stdDeviation="3" flood-color="#1c130a" flood-opacity=".4"/></filter>';
/* Vải: mặt cong tính bằng số thực rồi chiếu sáng, nên nếp mịn, không gợn vân */
const CLOTH={silk:{c:['#c9ac82','#e9d6b6','#f9f0e0','#fffefb'],k:.8,g:1.9,f:[1.150,.82,2.300],s:26},velvet:{c:['#030814','#0a1731','#152c55','#5a7db8'],k:1,g:2.300,f:[.9,1.050,2.050],s:18},satin:{c:['#30040b','#650b16','#941520','#e2776a'],k:1,g:2.300,f:[1.050,.9,2.150],s:20}};
const cache={};
function clothURL(id,w,h){const key=id+w+h;if(cache[key])return cache[key];const q=CLOTH[id],W=w>>1,H=h>>1,cv=document.createElement('canvas');cv.width=W;cv.height=H;const g=cv.getContext('2d'),im=g.createImageData(W,H),[A,B,C]=q.f;
 const f=(x,y)=>{const u=x/300,v=y/300;const a=u*A+.62*Math.sin(v*1.310+u*.55+.4)+.22*Math.sin(v*3.070-u*1.200+1.900),b=v*B+.48*Math.sin(u*1.120-v*.4+2.200);return .62*Math.sin((a+b*.72)*C+.6)+.27*Math.sin((a*1.700-b*.9)*C*1.230+2.100)+.11*Math.sin((a*2.900+b*1.600)*C*1.100+.7)};
 const col=q.c.map(c=>[1,3,5].map(n=>parseInt(c.slice(n,n+2),16)));const e=.75;let sd=7;const rnd=()=>(sd=(sd*16807)%2147483647)/2147483647-.5;
 for(let y=0,n=0;y<H;y++)for(let x=0;x<W;x++,n+=4){const nx=(f(x+e,y)-f(x-e,y))/(2*e)*100,ny=(f(x,y+e)-f(x,y-e))/(2*e)*100,G=q.g,l=Math.hypot(nx*G,ny*G,1.200);let d=(-nx*G*.42-ny*G*.56+1.200*.71)/l;const sp=Math.pow(Math.max(0,d),q.s);let s=Math.max(0,Math.min(1,.5+.5*d));s=(1-q.k)*.62+q.k*s;let z=s*2.050;let a=Math.min(1,Math.floor(z)),m=z-a;m=Math.max(0,Math.min(1,m));for(let c=0;c<3;c++){let vv=col[a][c]+(col[a+1][c]-col[a][c])*m;vv+=(col[3][c]-vv)*sp*.62;im.data[n+c]=vv+rnd()*1.600}im.data[n+3]=255}
 g.putImageData(im,0,0);return cache[key]=cv.toDataURL('image/png')}
const cloth=(id,w,h)=>`<image href="${clothURL(id,w,h)}" width="${w}" height="${h}" preserveAspectRatio="none"/>`;
let uid=0;
/* Logo chuẩn: vòng chữ O có viên ngọc, dưới là chữ OPALINA, đúng tỷ lệ bản gốc (logo.js). cx = tâm, y = đỉnh, w = bề rộng chữ.
   Mặc định màu đậm cho nền sáng; tone 'light' cho nền xanh đêm và đỏ. bare = chỉ có chữ */
const WM=1361; // bề rộng ảnh chữ, tính theo đơn vị của logo
function word(x,y,w,fill){const m='wm'+(++uid);return `<mask id="${m}"><image href="img/wordmark.png" x="${x}" y="${y}" width="${w}" height="${w*189/1367}"/></mask><rect x="${x}" y="${y}" width="${w}" height="${w*189/1367}" fill="${fill}" mask="url(#${m})"/>`}
function logo(cx,y,w,fill='#7a6640',o={}){const k=w/WM;if(o.bare)return word(cx-w/2,y,w,fill);return `<g transform="translate(${cx} ${y}) scale(${k}) translate(-1236 -343)">${ring(1263.2,780.6,259.4,{tone:o.tone})}${leaf(o.tone)}${gem(o.tone)}</g>`+word(cx-w/2,y+(1116-343)*k,w,fill)}
/* Ảnh sản phẩm lấp đầy khung: fx, fy = tâm món hàng trong ảnh (0–1), z = phóng */
const PH={'RG-MSW-7':[1707,2560,.5,.515,1],'RG-MSW-7-2':[1707,2560,.52,.5,1],'RG-MSW-7-3':[1707,2560,.55,.5,1],'RG-MSW-7-4':[1707,2560,.5,.62,1],'RG-GAR-7-2':[1707,2560,.5,.5,1],'RG-GAR-7-4':[2560,1707,.56,.5,1],'PC-GAR-6':[1707,2560,.5,.6,1],'PC-GAR-6-2':[1707,2560,.52,.53,1],'PC-GAR-6-3':[1707,2560,.5,.5,1],'PC-CIT-6':[1707,2560,.52,.54,1],'NK-PRL-1':[1707,2560,.49,.5,1],'NK-PRL-1-5':[1707,2560,.52,.52,1],'NK-PRL-2':[1707,2560,.6,.6,1],'NK-PRL-2-3':[1707,2560,.52,.52,1],'E4-MSW-4-2':[1707,2560,.5,.52,1],'PC-AME-6':[1707,2560,.5,.55,1],'NK-PRL-1-3':[1707,2560,.5,.55,1],'NK-PRL-1-2':[1707,2560,.5,.5,1],'E3-GAR-4-5':[1707,2560,.5,.55,1],'RG-ALL':[2560,1706,.5,.5,1],
 /* w = món đã tách nền, đặt trọn trên nền trắng */ c1485:[1864,2014,.5,.5,1,1],c2177:[1417,2064,.5,.5,1,1],c2179:[1981,2086,.5,.5,1,1],c2180:[993,1893,.5,.5,1,1],g1485:[1600,2400,.5,.5,1],g2177:[1600,2400,.5,.5,1],g2178:[1600,2400,.5,.5,1],g2179:[1600,2400,.5,.55,1],g2180:[1600,2400,.5,.5,1]};
function photo(name,x,y,w,h,clip,o={}){if(MODE){SLOT.photos.push({x,y,w,h,...(o.round?{round:1}:{})});const id='c'+(++uid);return `<clipPath id="${id}">${clip||`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${o.r??0}"/>`}</clipPath><rect x="${x-2}" y="${y-2}" width="${w+4}" height="${h+4}" fill="${MODE}" clip-path="url(#${id})"/>`}let [iw,ih,fx,fy,z,whole]=PH[name];if(whole){const s=.96*Math.min(w/iw,h/ih),W=iw*s,H=ih*s,id='c'+(++uid);return `<clipPath id="${id}">${clip||`<rect x="${x}" y="${y}" width="${w}" height="${h}"/>`}</clipPath><g clip-path="url(#${id})"><rect x="${x}" y="${y}" width="${w}" height="${h}" fill="#fff"/><image href="img/${name}.jpg" x="${x+(w-W)/2}" y="${y+(h-H)/2}" width="${W}" height="${H}"/></g>`}fx=o.fx??fx;fy=o.fy??fy;z=o.z??z;const s=Math.max(w/iw,h/ih)*z,W=iw*s,H=ih*s;let X=x+w/2-fx*W,Y=y+h/2-fy*H;X=Math.min(x,Math.max(x+w-W,X));Y=Math.min(y,Math.max(y+h-H,Y));
 const id='c'+(++uid);return `<clipPath id="${id}">${clip||`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${o.r??0}"/>`}</clipPath><g clip-path="url(#${id})"><image href="img/${name}.jpg" x="${X}" y="${Y}" width="${W}" height="${H}" preserveAspectRatio="none"/></g>`}
/* MODE: null = bản xem mẫu; '#fff' hoặc '#000' = bản xuất cho plugin (ô ảnh tô một màu, chữ và biểu tượng không vẽ mà ghi vào SLOT) */
let MODE=null,SLOT=null;
const T=(x,y,s,t,o={})=>{if(MODE&&o.k){SLOT.texts.push({k:o.k,x,y,s,a:o.a||'middle',c:o.c||'#342c25',f:(o.f==='Lora'?'serif':'sans')+((o.w||600)>500?'-bold':''),w:o.mw||0});return ''}return `<text x="${x}" y="${y}" font-size="${s}" text-anchor="${o.a||'middle'}" fill="${o.c||'#342c25'}" font-family="${o.f||'Work Sans'}" font-weight="${o.w||600}" letter-spacing="${o.ls??0}" ${o.x||''}>${t}</text>`};
const IC={ // 48×48, nét vàng
 gem:'<path d="M12 9h24l8 11-20 21L4 20z"/><path d="M4 20h40M12 9l6 11 6-11 6 11 6-11M18 20l6 21 6-21"/>',
 shield:'<path d="M24 4l16 6v12c0 11-7 18-16 22C15 40 8 33 8 22V10z"/><path d="M16 23l6 6 11-12"/>',
 shine:'<path d="M20 8c1.500 9 4 11.500 13 13-9 1.500-11.500 4-13 13-1.500-9-4-11.500-13-13 9-1.500 11.500-4 13-13z"/><path d="M36 28c.8 4.500 2 5.700 6.500 6.500-4.500.8-5.700 2-6.500 6.500-.8-4.500-2-5.700-6.500-6.500 4.500-.8 5.700-2 6.500-6.500zM37 5c.5 3 1.300 3.800 4.500 4.500-3.200.6-4 1.400-4.500 4.500-.5-3.100-1.300-3.900-4.500-4.500 3.200-.7 4-1.500 4.500-4.500z"/>',
 cert:'<path d="M9 5h30v28H27M9 5v28h6"/><path d="M15 13h18M15 20h12"/><circle cx="21" cy="32" r="6"/><path d="M17.500 37l-2 8 5.500-3 5.500 3-2-8"/>',
 pearl:'<circle cx="24" cy="18" r="10"/><path d="M28 13a5 5 0 0 1 2 4M4 26c4 10 11 15 20 15s16-5 20-15c-5 4-9 3-12 1M4 26c5 4 9 3 12 1"/>',
 gift:'<path d="M6 18h36v8H6zM9 26h30v16H9zM24 18v24"/><path d="M24 18c-3-9-13-12-13-5 0 4 7 5 13 5zM24 18c3-9 13-12 13-5 0 4-7 5-13 5z"/>'};
const icon=(n,x,y,s,c='url(#gold)',sw=2.200)=>{if(MODE&&SLOT.keyed){SLOT.icons.push({x,y,s,c});return ''}return `<g transform="translate(${x-s/2} ${y-s/2}) scale(${s/48})" fill="none" stroke="${c}" stroke-width="${sw}" stroke-linecap="round" stroke-linejoin="round">${IC[n]}</g>`};
const LINES={moi:[['gem','Bạc S925','cao cấp'],['cert','Moissanite','kiểm định GRA'],['shield','Bảo hành','12 tháng']],da:[['gem','Đá quý','thiên nhiên'],['cert','Kiểm định','theo yêu cầu'],['shield','Bảo hành','12 tháng']],ngoc:[['pearl','Ngọc trai','nước mặn'],['gem','Bạc S925','cao cấp'],['shield','Bảo hành','12 tháng']],chung:[['gem','Bạc S925','cao cấp'],['shine','Làm sạch','trọn đời'],['shield','Bảo hành','12 tháng']],pha:[['gem','Bạc S925','cao cấp'],['cert','Kiểm định','theo từng loại đá'],['shield','Bảo hành','12 tháng']]};
const star=(x,y,r,c='#fff4d2',o=1)=>`<path transform="translate(${x} ${y}) scale(${r/20})" opacity="${o}" fill="${c}" d="M0-20C1.200-4 4-1.200 20 0 4 1.200 1.200 4 0 20-1.200 4-4 1.200-20 0-4-1.200-1.200-4 0-20z"/>`;
/* Hoa mai dát vàng */
function flower(x,y,s,r=0,o={}){const pet='<path d="M0,-6 C-20,-18 -26,-44 -9,-56 C-5,-59 -2,-57 0,-53 C2,-57 5,-59 9,-56 C26,-44 20,-18 0,-6Z"/>';let g='';for(let i=0;i<5;i++)g+=`<g transform="rotate(${i*72})"><g fill="url(#pet)" stroke="#b67d2c" stroke-width="1.100">${pet}</g><path d="M0,-12 C-2,-24 -2,-34 0,-46" stroke="#c98f35" stroke-width="1.200" fill="none" opacity=".7"/></g>`;let st='';for(let i=0;i<12;i++){const a=i*30*Math.PI/180,l=i%2?21:15;st+=`<path d="M0,0L${(l*Math.cos(a)).toFixed(1)},${(l*Math.sin(a)).toFixed(1)}" stroke="#9c5a1d" stroke-width="1.300"/><circle cx="${(l*Math.cos(a)).toFixed(1)}" cy="${(l*Math.sin(a)).toFixed(1)}" r="2.500" fill="#a4481c"/>`}
 return `<g transform="translate(${x} ${y}) rotate(${r}) scale(${s})" ${o.flat?'':'filter="url(#shs)"'}>${g}${st}<circle r="4" fill="#c9762b"/></g>`}
const bud=(x,y,s,r)=>`<g transform="translate(${x} ${y}) rotate(${r}) scale(${s})"><path d="M0,0C-13,-9 -12,-27 0,-34C12,-27 13,-9 0,0Z" fill="url(#pet)" stroke="#b67d2c"/><path d="M0,2C-8,-3 -9,-10 -8,-14C-4,-11 -2,-9 0,-4C2,-9 4,-11 8,-14C9,-10 8,-3 0,2Z" fill="#7b3d1c"/></g>`;
const PET='<radialGradient id="pet" cx=".5" cy=".9" r="1"><stop offset="0" stop-color="#f3b23c"/><stop offset=".45" stop-color="#ffd873"/><stop offset="1" stop-color="#fff0bb"/></radialGradient>';
const twig=(d,w)=>`<path d="${d}" fill="none" stroke="#4d1c12" stroke-width="${w+2}" stroke-linecap="round"/><path d="${d}" fill="none" stroke="#9a5b33" stroke-width="${w*.55}" stroke-linecap="round" transform="translate(-1 -1.500)"/>`;
/* Cành mai góc phải trên, gốc ở (0,0) và vươn sang trái, xuống dưới */
function branch(x,y,s,r=0,flip=1){return `<g transform="translate(${x} ${y}) rotate(${r}) scale(${s*flip} ${s})"><g filter="url(#shs)">${twig('M20,-20C-60,20 -120,20 -190,58C-240,86 -290,82 -345,112',9)}${twig('M-96,16C-120,64 -124,104 -150,146',6)}${twig('M-190,58C-226,40 -262,36 -300,14',5)}${twig('M-20,4C-14,70 -34,120 -24,186',6)}${twig('M-245,86C-262,118 -266,140 -290,160',4)}</g>${bud(-345,112,.8,-60)}${bud(-300,14,.7,-80)}${bud(-290,160,.72,-140)}${bud(-24,190,.75,180)}${bud(-160,160,.7,200)}${flower(-60,24,.86,12)}${flower(-186,52,1.050,-20)}${flower(-26,112,.72,40)}${flower(-128,108,.66,5)}${flower(-262,88,.62,30)}</g>`}
const svg=(w,h,b)=>`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" width="${w}" height="${h}"><defs>${GOLD}${PET}</defs>${b}</svg>`;

/* ───────────── MẪU 1 · LỤA NGÀ ───────────── */
const LUA={
 cover(p,line,o){const x=30,y=30,w=1140,h=1140,r=44;
  const tab='M330,-10 H870 C834,0 828,34 816,92 C800,166 762,196 700,196 H500 C438,196 400,166 384,92 C372,34 366,0 330,-10Z';
  const cap=LINES[line].map(([i,a,b],n)=>{const cy=446+n*196;return `<circle cx="1056" cy="${cy}" r="47" fill="#fffaf0" stroke="url(#gold)" stroke-width="3"/><circle cx="1056" cy="${cy}" r="40" fill="none" stroke="#c9a063" stroke-width="1" opacity=".7"/>${icon(i,1056,cy,48,'#94693a',2.300)}${T(1056,cy+78,25,a,{c:'#3a2c1e',w:700,k:'a'+n,mw:200})}${T(1056,cy+106,22.500,b,{c:'#5d4329',w:500,k:'b'+n,mw:200})}`}).join('');
  return svg(1200,1200,cloth('silk',1200,1200)+photo(p[0],x,y,w,h,null,{r,...o})
  +`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="none" stroke="url(#gold)" stroke-width="5"/>`
  +`<g filter="url(#sh)"><clipPath id="tabc"><path d="${tab}"/></clipPath><g clip-path="url(#tabc)">${cloth('silk',1200,1200)}</g></g><path d="${tab}" fill="none" stroke="url(#gold)" stroke-width="4"/>`+logo(600,14,238)
  +`<g filter="url(#sh)"><rect x="938" y="356" width="236" height="636" rx="112" fill="#fdf7ea" fill-opacity=".93"/></g><rect x="947" y="365" width="218" height="618" rx="103" fill="none" stroke="url(#gold)" stroke-width="2.500"/>`+cap)},
 photo(p,line,o){return svg(1200,1200,cloth('silk',1200,1200)+photo(p[0],24,24,1152,1152,null,{r:36,...o})+`<rect x="24" y="24" width="1152" height="1152" rx="36" fill="none" stroke="url(#gold)" stroke-width="4"/>`
  +`<g filter="url(#sh)"><path d="M404,1210 C440,1196 446,1160 462,1130 C474,1108 492,1100 520,1100 H680 C708,1100 726,1108 738,1130 C754,1160 760,1196 796,1210Z" fill="#fbf4e6"/></g><path d="M404,1210 C440,1196 446,1160 462,1130 C474,1108 492,1100 520,1100 H680 C708,1100 726,1108 738,1130 C754,1160 760,1196 796,1210Z" fill="none" stroke="url(#gold)" stroke-width="3.500"/>`+logo(600,1128,218,'#7a6640',{bare:1}))},
 trio(p,line,o){const f=(n,x,y,w,h,q)=>photo(p[n],x,y,w,h,null,{r:30,...q})+`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="30" fill="none" stroke="url(#gold)" stroke-width="4.500"/>`;
  return svg(1200,1200,cloth('silk',1200,1200)+logo(600,12,214)
  +`<g filter="url(#sh)"><rect y="170" width="1200" height="92" fill="#16294a"/></g><path d="M0,170H1200M0,262H1200" stroke="url(#gold)" stroke-width="4"/>`+T(600,234,50,o.name,{f:'Lora',w:600,c:'#f6dfa8',k:'name',mw:1080})
  +f(0,28,290,680,746,o.q0)+f(1,732,290,440,361,o.q1)+f(2,732,675,440,361,o.q2)
  +LINES[line].map(([i,a,b],n)=>{const x=74+n*380;return `<circle cx="${x+40}" cy="1118" r="42" fill="#fffaf0" stroke="url(#gold)" stroke-width="3"/>${icon(i,x+40,1118,44,'#94693a',2.300)}${T(x+100,1110,27,a,{a:'start',c:'#3a2c1e',w:700,k:'a'+n,mw:260})}${T(x+100,1143,24,b,{a:'start',c:'#6a4f33',w:500,k:'b'+n,mw:260})}`}).join(''))},
};
/* ───────────── MẪU 2 · ĐÊM NGỌC ───────────── */
const DEM={
 win:'M44,232 C44,200 60,188 92,184 C270,162 420,142 600,142 C780,142 930,162 1108,184 C1140,188 1156,200 1156,232 V934 C1156,960 1144,972 1116,976 C930,1002 790,1012 600,1012 C410,1012 270,1002 84,976 C56,972 44,960 44,934Z',
 dust(seed,n,w,h,skip){let s=seed,o='';const r=()=>(s=(s*16807)%2147483647)/2147483647;for(let i=0;i<n;i++){const x=r()*w,y=r()*h,q=r();if(skip&&skip(x,y))continue;o+=q>.86?star(x,y,7+r()*13,'#ffe9b8',.5+r()*.5):`<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="${(.8+r()*2).toFixed(1)}" fill="#f7dfa6" opacity="${(.25+r()*.6).toFixed(2)}"/>`}return o},
 cover(p,line,o){return svg(1200,1200,cloth('velvet',1200,1200)+this.dust(77,110,1200,1200,(x,y)=>(x>380&&x<820&&y<120)||(y>1030&&y<1170&&x>60&&x<1140))+photo(p[0],44,142,1112,870,`<path d="${this.win}"/>`,o)
  +`<path d="${this.win}" fill="none" stroke="url(#gold)" stroke-width="5.500"/><path d="${this.win}" fill="none" stroke="#f3d99a" stroke-width="1.300" opacity=".75" transform="translate(600 577) scale(.976 .970) translate(-600 -577)"/>`
  +logo(600,7,168,'url(#goldv)',{tone:'light'})
  +LINES[line].map(([i,a,b],n)=>{const x=82+n*372;return `<circle cx="${x+42}" cy="1102" r="42" fill="#0d1a33" fill-opacity=".6" stroke="url(#gold)" stroke-width="3"/>${icon(i,x+42,1102,44,'#f3d699',2.300)}${T(x+102,1094,28,a,{a:'start',c:'#fbe9bf',w:600,k:'a'+n,mw:235})}${T(x+102,1128,25,b,{a:'start',c:'#d9c79f',w:400,k:'b'+n,mw:235})}`}).join('')
  +`<path d="M432,1062V1142M804,1062V1142" stroke="#d3a860" stroke-width="1.500" opacity=".7"/>`+star(1118,200,34)+star(1084,240,13)+star(78,952,26)+star(112,926,11))},
 photo(p,line,o){return svg(1200,1200,cloth('velvet',1200,1200)+photo(p[0],28,28,1144,1144,null,{r:30,...o})+`<rect x="28" y="28" width="1144" height="1144" rx="30" fill="none" stroke="url(#gold)" stroke-width="4.500"/><rect x="42" y="42" width="1116" height="1116" rx="20" fill="none" stroke="#f3d99a" stroke-width="1.500" opacity=".8"/>`
  +`<g filter="url(#sh)"><path d="M392,-10 H808 C786,2 782,24 770,52 C758,80 738,92 706,92 H494 C462,92 442,80 430,52 C418,24 414,2 392,-10Z" fill="#14264a"/></g><path d="M392,-10 H808 C786,2 782,24 770,52 C758,80 738,92 706,92 H494 C462,92 442,80 430,52 C418,24 414,2 392,-10Z" fill="none" stroke="url(#gold)" stroke-width="3.500"/>`+logo(600,32,226,'url(#goldv)',{bare:1})+star(1128,1128,26)+star(1100,1148,10)+star(72,1140,16))},
 trio(p,line,o){const f=(n,x,y,w,h,q)=>photo(p[n],x,y,w,h,null,{r:22,...q})+`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="22" fill="none" stroke="url(#gold)" stroke-width="4.500"/>`;
  return svg(1200,1200,cloth('velvet',1200,1200)+this.dust(31,110,1200,1200,(x,y)=>(y<240)||(y>1040&&y<1170&&x>60&&x<1140))+logo(600,14,200,'url(#goldv)',{tone:'light'})+T(600,222,52,o.name,{f:'Lora',w:600,c:'#f8e2ad',k:'name',mw:1080})
  +f(0,488,262,680,776,o.q0)+f(1,32,262,436,378,o.q1)+f(2,32,660,436,378,o.q2)+star(1140,284,28)+star(1112,316,11)
  +LINES[line].map(([i,a,b],n)=>{const x=82+n*372;return `<circle cx="${x+40}" cy="1112" r="40" fill="#0d1a33" fill-opacity=".6" stroke="url(#gold)" stroke-width="3"/>${icon(i,x+40,1112,42,'#f3d699',2.300)}${T(x+98,1104,27,a,{a:'start',c:'#fbe9bf',w:600,k:'a'+n,mw:250})}${T(x+98,1137,24,b,{a:'start',c:'#d9c79f',w:400,k:'b'+n,mw:250})}`}).join(''))},
};
/* ───────────── MẪU 3 · XUÂN SON ───────────── */
const XUAN={
 arch:(x,y,w,h,r)=>`M${x},${y+h-r} V${y+w*.36} C${x},${y+w*.12} ${x+w*.2},${y} ${x+w/2},${y} C${x+w*.8},${y} ${x+w},${y+w*.12} ${x+w},${y+w*.36} V${y+h-r} Q${x+w},${y+h} ${x+w-r},${y+h} H${x+r} Q${x},${y+h} ${x},${y+h-r}Z`,
 cover(p,line,o){const a=this.arch(70,56,1060,930,34);return svg(1200,1200,cloth('satin',1200,1200)+photo(p[0],70,56,1060,930,`<path d="${a}"/>`,o)+`<path d="${a}" fill="none" stroke="url(#gold)" stroke-width="6"/><path d="${this.arch(54,40,1092,962,44)}" fill="none" stroke="#f3cf86" stroke-width="1.600" opacity=".85"/>`
  +branch(1200,20,1.020,4)+`<g transform="translate(0 0)">${twig('M-10,940C40,930 70,960 120,948',7)}${twig('M-10,860C24,872 40,900 74,900',5)}${flower(40,934,.92,18)}${flower(112,968,.6,-8)}${flower(36,846,.56,30)}${bud(150,942,.7,70)}</g>`
  +logo(232,1016,240,'url(#goldv)',{tone:'light'})+`<path d="M436,1036V1160" stroke="#f0cd88" stroke-width="1.600" opacity=".75"/>`
  +LINES[line].map(([i,q,b],n)=>{const x=[452,672,946][n];return icon(i,x+24,1098,52,'#f8dc9d',2.400)+T(x+62,1092,26,q,{a:'start',c:'#ffeec6',w:600,k:'a'+n,mw:[146,200,176][n]})+T(x+62,1126,23.500,b,{a:'start',c:'#f3d3a0',w:400,k:'b'+n,mw:[146,200,176][n]})}).join(''))},
 photo(p,line,o){return svg(1200,1200,cloth('satin',1200,1200)+photo(p[0],28,28,1144,1144,null,{r:34,...o})+`<rect x="28" y="28" width="1144" height="1144" rx="34" fill="none" stroke="url(#gold)" stroke-width="5"/>`+branch(1206,8,.62,2)
  +`<g filter="url(#sh)"><path d="M404,1210 C440,1196 446,1160 462,1130 C474,1108 492,1100 520,1100 H680 C708,1100 726,1108 738,1130 C754,1160 760,1196 796,1210Z" fill="#8c1822"/></g><path d="M404,1210 C440,1196 446,1160 462,1130 C474,1108 492,1100 520,1100 H680 C708,1100 726,1108 738,1130 C754,1160 760,1196 796,1210Z" fill="none" stroke="url(#gold)" stroke-width="3.500"/>`+logo(600,1130,218,'url(#goldv)',{bare:1}))},
 trio(p,line,o){const A=(n,x,y,w,h,q)=>{const a=this.arch(x,y,w,h,22);return photo(p[n],x,y,w,h,`<path d="${a}"/>`,q)+`<path d="${a}" fill="none" stroke="url(#gold)" stroke-width="5"/>`};
  return svg(1200,1200,cloth('satin',1200,1200)+logo(600,16,212,'url(#goldv)',{tone:'light'})+T(600,236,52,o.name,{f:'Lora',w:600,c:'#ffe3a6',k:'name',mw:700})+A(0,300,276,600,760,o.q0)+A(1,34,420,244,616,o.q1)+A(2,922,420,244,616,o.q2)+branch(1206,10,.8,4)+branch(-6,10,.8,-4,-1)
  +LINES[line].map(([i,a,b],n)=>{const x=82+n*372;return `<circle cx="${x+40}" cy="1116" r="40" fill="#6d0f19" fill-opacity=".6" stroke="url(#gold)" stroke-width="3"/>${icon(i,x+40,1116,42,'#f8dc9d',2.300)}${T(x+98,1108,27,a,{a:'start',c:'#ffeec6',w:600,k:'a'+n,mw:250})}${T(x+98,1141,24,b,{a:'start',c:'#f3d3a0',w:400,k:'b'+n,mw:250})}`}).join(''))},
};
/* Dải ảnh ngang: vải bên trái, ảnh sản phẩm bên phải, hòa dần vào nhau */
function wide(c,w,h,ph,px,o,deco){const m='m'+(++uid),a=px/w;return cloth(c,w,h)+`<defs><linearGradient id="g${m}" x1="0" x2="1"><stop offset="${a}"/><stop offset="${a+.04}" stop-color="#222"/><stop offset="${a+.14}" stop-color="#999"/><stop offset="${a+.26}" stop-color="#fff"/></linearGradient><mask id="${m}"><rect width="${w}" height="${h}" fill="url(#g${m})"/></mask></defs><g mask="url(#${m})">${photo(ph,px,0,w-px,h,null,o)}</g>`+(deco||'')}
const rim=(w,h)=>`<rect x="14" y="14" width="${w-28}" height="${h-28}" rx="22" fill="none" stroke="url(#gold)" stroke-width="3"/>`;
const say=(y,a,b,c,s)=>T(326,y,52,a,{f:'Lora',w:600,c,k:'h1',mw:540})+T(326,y+62,52,b,{f:'Lora',w:600,c,k:'h2',mw:540})+`<path d="M226,${y+94}H426" stroke="url(#gold)" stroke-width="3"/>`+T(326,y+140,25,s,{c,w:500,k:'sub',mw:540});
LUA.shop=()=>svg(1200,518,wide('silk',1200,518,'RG-MSW-7-4',330,{fy:.665}));
LUA.wide=()=>svg(1200,600,wide('silk',1200,600,'NK-PRL-1-5',520,{fy:.53})+rim(1200,600)+logo(326,52,268)+say(312,'Tinh hoa ngọc trai','nghệ thuật chế tác','#4a3420','Ngọc trai biển, đá quý, bạc S925'));
DEM.shop=()=>svg(1200,518,wide('velvet',1200,518,'RG-MSW-7',330,{fy:.47})+DEM.dust(9,90,620,518)+star(560,70,26)+star(604,108,11));
DEM.wide=()=>svg(1200,600,wide('velvet',1200,600,'RG-MSW-7',520,{fy:.49})+DEM.dust(9,90,1200,600,(x,y)=>x>60&&(x<610||y>70))+rim(1200,600)+logo(326,52,268,'url(#goldv)',{tone:'light'})+say(312,'Lấp lánh đêm hội','trao gửi yêu thương','#fbe6b6','Nhẫn, bông tai, mặt dây Moissanite')+star(1150,60,30)+star(1112,96,12));
XUAN.shop=()=>svg(1200,518,wide('satin',1200,518,'RG-GAR-7-2',330,{fy:.455})+branch(1206,0,.9,2));
XUAN.wide=()=>svg(1200,600,wide('satin',1200,600,'PC-GAR-6-2',520,{fy:.53})+rim(1200,600)+branch(1206,0,.86,2)+logo(326,52,268,'url(#goldv)',{tone:'light'})+say(312,'Lộc xuân trao tay','ngọc sáng cả năm','#ffe2a4','Trang sức Garnet thiên nhiên, bạc S925'));

/* ───────────── MẪU 4 · VÒNG NGỌC ─────────────
   Khung chính là chiếc nhẫn của logo: nét thanh nét đậm, viên ngọc trong chiếc lá đậu trên vòng. Nền là giấy trắng dập nổi
   có bóng nắng xiên, như ảnh logo gốc. Mỗi ảnh chỉ có một điểm nhấn, còn lại để trống. */
const paperCache={};
function paperURL(w,h){const key=w+'x'+h;if(paperCache[key])return paperCache[key];const cv=document.createElement('canvas');cv.width=w;cv.height=h;const g=cv.getContext('2d'),im=g.createImageData(w,h);
 const H=(a,b)=>{let n=Math.imul(a,374761393)+Math.imul(b,668265263)|0;n=Math.imul(n^n>>>13,1274126177);return((n^n>>>16)>>>0)/4294967295},vn=(x,r)=>{const i=Math.floor(x),f=x-i,u=f*f*(3-2*f);return H(i,r)*(1-u)+H(i+1,r)*u};
 const sm=(a,b,x)=>{x=Math.max(0,Math.min(1,(x-a)/(b-a)));return x*x*(3-2*x)},P=8;
 for(let y=0,n=0;y<h;y++)for(let x=0;x<w;x++,n+=4){const r=Math.floor(y/P),ph=(y%P)/P+(vn(x/13,r)-.5)*.34,l=Math.cos(ph*2*Math.PI)*(.55+1.500*vn(x/9+31,r+999))+(H(x,y+7)-.5)*2.200;
  // bóng nắng xiên: một dải ở góc phải trên, một mảng ở góc trái dưới
  const d1=(x-w)*.62+(y)*.79+w*.0,k1=sm(-330,-170,d1-150)*(1-sm(-40,130,d1-150)),d2=x*.80-(y-h)*.60*-1,k2=1-sm(60,330,x*.86+(h-y)*.42),s=1-.115*k1-.105*k2;
  im.data[n]=(247+l)*s;im.data[n+1]=(245+l)*s;im.data[n+2]=(241+l)*(s*.996+.004);im.data[n+3]=255}
 g.putImageData(im,0,0);return paperCache[key]=cv.toDataURL('image/png')}
const paper=(w,h)=>`<image href="${paperURL(w,h)}" width="${w}" height="${h}"/>`;
/* Ngọc và lá đặt lên vòng ở góc th (độ), k = cỡ, turn = độ xoay của lá. Viên ngọc giữ thẳng để vệt sáng luôn ở trên */
function crown(cx,cy,r,th,k,turn,t){const q=th*Math.PI/180,x=cx+r*Math.cos(q),y=cy+r*Math.sin(q),b=turn*Math.PI/180,bx=1236,by=530,gx=(1249-bx)*k,gy=(433-by)*k,px=x+gx*Math.cos(b)-gy*Math.sin(b),py=y+gx*Math.sin(b)+gy*Math.cos(b);
 return `<g filter="url(#sh)"><g transform="translate(${px} ${py}) scale(${k}) translate(-1249 -433)">${pearl()}</g><g transform="translate(${x} ${y}) rotate(${turn}) scale(${k}) translate(${-bx} ${-by})">${leaf('fine')}</g></g>`}
const VONG={
 gold:'#7a6640',ink:'#5c4d31',
 win(cx,cy,r,a,b,t){return `<path d="${ringPath(cx,cy,r,a,b,t).inn}"/>`},
 /* Ảnh trong vòng, rồi vòng vàng có bóng đổ nhẹ và mép giấy sáng như dập nổi */
 loop(p,cx,cy,r,o={}){const a=o.a??.936,b=o.b??.984,t=o.t??-36;return photo(p,cx-r*.985,cy-r*.985,r*1.970,r*1.970,this.win(cx,cy,r,a+.02,b+.012,t),{round:1,...(o.q||{})})+`<circle cx="${cx+1.500}" cy="${cy+2.500}" r="${r+1}" fill="none" stroke="#fff" stroke-width="4" opacity=".9"/>`+ring(cx,cy,r,{a,b,tilt:t,turn:o.turn??-23,tone:'fine',rim:Math.max(1,r/360),x:'filter="url(#shr)"'})},
 cover(p,line,o){const L=LINES[line],cx=600,cy=606,r=548;return svg(1200,1200,SHR+paper(1200,1200)+this.loop(p[0],cx,cy,r,{q:o})+crown(cx,cy,r-10,-134,.74,-20)
  +word(48,1118,262,this.gold)+T(1152,1112,25,L[0][1]+' '+L[0][2],{a:'end',c:this.ink,w:400,k:'l0',mw:330})+T(1152,1146,25,L[1][1]+' '+L[1][2],{a:'end',c:this.ink,w:400,k:'l1',mw:400}))},
 photo(p,line,o){return svg(1200,1200,SHR+paper(1200,1200)+`<rect x="43" y="43" width="1114" height="1034" fill="#fff" filter="url(#shr)"/>`+photo(p[0],46,46,1108,1028,null,o)+`<rect x="30" y="30" width="1140" height="1060" fill="none" stroke="#a08a5e" stroke-width="1.800"/>`+word(600-118,1128,236,this.gold)+`<path d="M46,1144H440M760,1144H1154" stroke="#a08a5e" stroke-width="1.500" opacity=".8"/>`)},
 trio(p,line,o){const L=LINES[line];return svg(1200,1200,SHR+paper(1200,1200)+`<path d="M640,140C760,60 900,70 990,128M1078,452C1104,500 1098,540 1070,566" fill="none" stroke="#b3985f" stroke-width="2.500"/>`
  +this.loop(p[0],440,480,394,{q:o.q0})+crown(440,480,386,-134,.56,-20)+this.loop(p[1],1000,292,172,{q:o.q1,t:-60,turn:-47})+this.loop(p[2],974,734,192,{q:o.q2,t:20,turn:33})
  +T(48,1010,54,o.name,{a:'start',f:'Lora',w:400,c:'#3f3522',k:'name',mw:1104})+`<path d="M48,1050H1152" stroke="#a08a5e" stroke-width="1.500" opacity=".8"/>`+word(48,1106,262,this.gold)+T(1152,1100,25,L[0][1]+' '+L[0][2],{a:'end',c:this.ink,w:400,k:'l0',mw:700})+T(1152,1134,25,L[1][1]+' '+L[1][2],{a:'end',c:this.ink,w:400,k:'l1',mw:700}))},
};
const SHR='<defs><filter id="shr" x="-10%" y="-10%" width="120%" height="120%"><feDropShadow dx="0" dy="5" stdDeviation="8" flood-color="#2b2214" flood-opacity=".3"/></filter></defs>';
VONG.shop=()=>svg(1200,518,SHR+paper(1200,518)+VONG.loop('RG-MSW-7-2',905,259,236,{q:{fy:.5}})+crown(905,259,231,-134,.34,-20));
VONG.wide=()=>svg(1200,600,SHR+paper(1200,600)+VONG.loop('NK-PRL-1-5',880,300,268,{q:{fy:.52}})+crown(880,300,263,-134,.38,-20)+logo(330,84,330,VONG.gold)+T(330,408,40,'Tôn vinh nét đẹp',{f:'Lora',w:400,c:'#3f3522',k:'h1',mw:500})+T(330,460,40,'nguyên bản',{f:'Lora',w:400,c:'#3f3522',k:'h2',mw:500})+T(330,520,23,'Ngọc trai biển, đá quý, bạc S925',{c:VONG.ink,w:400,k:'sub',mw:500}));
/* ───────────── MẪU 5 · NỀN TRẮNG ─────────────
   Trang trắng, logo phía trên, món hàng to và rõ, chữ đen. Không viền: ảnh sản phẩm nền trắng thì liền với trang. */
const TRANG={
 ink:'#141414',soft:'#333333',
 page:(w,h)=>`<rect width="${w}" height="${h}" fill="#fff"/>`,
 all:l=>LINES[l].map(([,a,b])=>a+' '+b).join(' · '),
 cover(p,line,o){return svg(1200,1200,this.page(1200,1200)+logo(600,22,204,this.ink)+photo(p[0],48,190,1104,790,null,o)
  +T(600,1068,52,o.name,{f:'Lora',w:600,c:this.ink,k:'name',mw:1104})+T(600,1128,27,this.all(line),{c:this.soft,w:400,k:'all',mw:1104}))},
 photo(p,line,o){return svg(1200,1200,this.page(1200,1200)+logo(600,34,232,this.ink,{bare:1})+photo(p[0],48,100,1104,1052,null,o))},
 trio(p,line,o){return svg(1200,1200,this.page(1200,1200)+logo(600,20,178,this.ink)+T(600,212,46,o.name,{f:'Lora',w:600,c:this.ink,k:'name',mw:1104})
  +photo(p[0],48,246,640,812,null,o.q0)+photo(p[1],704,246,448,398,null,o.q1)+photo(p[2],704,660,448,398,null,o.q2)+T(600,1128,27,this.all(line),{c:this.soft,w:400,k:'all',mw:1104}))},
};
TRANG.shop=()=>svg(1200,518,TRANG.page(1200,518)+photo('RG-MSW-7-2',540,0,660,518,null,{fy:.47}));
TRANG.wide=()=>svg(1200,600,TRANG.page(1200,600)+photo('PC-GAR-6',600,40,560,520,null,{fy:.6})+logo(310,66,300,TRANG.ink)+T(310,380,46,'Sáng trong',{f:'Lora',w:600,c:TRANG.ink,k:'h1',mw:500})+T(310,438,46,'từng đường nét',{f:'Lora',w:600,c:TRANG.ink,k:'h2',mw:500})+T(310,500,24,'Ngọc trai biển, đá quý, bạc S925',{c:TRANG.soft,w:400,k:'sub',mw:500}));
/* ───────────── MẪU 7 · BỘ 9 ẢNH ─────────────
   Mỗi ảnh nói một điều: ảnh bìa, đeo thật, cận viên đá, nhiều góc, thông số, bảng size, gói quà, cam kết. Nền trắng, chữ đen. */
const CHIN={
 ink:'#141414',soft:'#4a4540',gold:'#a67c3d',line:'#d9c6a1',
 page:(w=1200,h=1200)=>`<rect width="${w}" height="${h}" fill="#fff"/>`,
 head(t,s,o={}){return T(60,96,54,t,{a:'start',f:'Lora',w:600,c:this.ink})+T(60,142,27,s,{a:'start',w:400,c:this.soft,mw:820,...o})+logo(1062,26,150,this.ink)+(o.bare?'':`<rect x="60" y="172" width="1080" height="2" fill="${this.line}"/>`)},
 item:(f,x,y,w,ratio,rot=0)=>{const h=w*ratio;return `<g transform="rotate(${rot} ${x+w/2} ${y+h/2})" filter="url(#lift)"><image href="img/${f}.webp" x="${x}" y="${y}" width="${w}" height="${h}"/></g>`},
 lift:'<filter id="lift" x="-30%" y="-30%" width="160%" height="160%"><feDropShadow dx="0" dy="3" stdDeviation="3" flood-color="#4a3416" flood-opacity=".28"/><feDropShadow dx="0" dy="18" stdDeviation="20" flood-color="#4a3416" flood-opacity=".3"/></filter>',
 medal(p,cx,cy,r,o){return `<circle cx="${cx}" cy="${cy}" r="${r+15}" fill="#fff" filter="url(#lift)"/>`+photo(p,cx-r,cy-r,2*r,2*r,`<circle cx="${cx}" cy="${cy}" r="${r}"/>`,{round:1,...o})+`<circle cx="${cx}" cy="${cy}" r="${r+7}" fill="none" stroke="url(#gold)" stroke-width="7"/>`},
 silk(y,h){return `<svg x="0" y="${y}" width="1200" height="${h}" viewBox="0 0 1200 ${h}">${cloth('silk',1200,h)}<rect width="1200" height="${h}" fill="#fffaf0" opacity=".28"/></svg>`},
 cover(p,line,o){return svg(1200,1200,this.page()+logo(600,26,190,this.ink)+photo(p[0],70,178,1060,866,null,o)+T(600,1126,54,o.name,{f:'Lora',w:600,c:this.ink,k:'name',mw:1080}))},
 view(p,line,o){return svg(1200,1200,this.page()+photo(p[0],0,0,1200,1010,null,o)+`<rect x="60" y="1048" width="4" height="108" fill="url(#goldv)"/>`
  +T(88,1092,46,o.t,{a:'start',f:'Lora',w:600,c:this.ink,k:'t',mw:800})+T(88,1144,28,o.s,{a:'start',w:400,c:this.soft,k:'s',mw:800})+logo(1056,1080,170,this.ink,{bare:1}))},
 pair(p,line,o){return svg(1200,1200,this.page()+this.head('Nhiều góc nhìn',o.name,{k:'name'})+photo(p[0],60,204,528,936,null,o.q0)+photo(p[1],612,204,528,936,null,o.q1))},
 angles(p,line,o){return svg(1200,1200,this.page()+this.head('Nhiều góc nhìn',o.name,{k:'name'})+photo(p[0],60,204,640,936,null,o.q0)+photo(p[1],724,204,416,456,null,o.q1)+photo(p[2],724,684,416,456,null,o.q2))},
 /* Các mẫu để chọn: mỗi món một ô bằng nhau, tên màu hoặc loại đá ở dưới. Một khung dùng chung cho 2 đến 6 món: cả phần dưới tiêu đề để trống, chỗ đặt ảnh theo số món. */
 cells(n){const rows=n<3?[n]:n<5?[2,n-2]:[3,n-3],H=(936-24*(rows.length-1))/rows.length,out=[];rows.forEach((c,r)=>{const m=Math.max(...rows),w=(1080-24*(m-1))/m,x0=60+(1080-c*w-24*(c-1))/2;for(let i=0;i<c;i++)out.push([x0+i*(w+24),204+r*(H+24),w,H-(rows.length>1?66:80)])});return out},
 mix(p,n,o){const C=this.cells(n),s=n<3?38:n<5?32:27;return svg(1200,1200,this.page()+this.head('Chọn mẫu bạn thích',o.name,{k:'name'})+(MODE?`<rect y="188" width="1200" height="1012" fill="${MODE}"/>`:'')+C.map(([x,y,w,h],i)=>photo(p[i]||p[0],x,y,w,h,null,(o.q||[])[i])+T(x+w/2,y+h+(n<3?56:46),s,(o.m||[])[i],{f:'Lora',w:600,c:this.ink,k:'m'+i,mw:w})).join(''))},
 spec(p,line,o){const R=o.rows||[];return svg(1200,1200,this.page()+this.head('Thông số sản phẩm',o.name,{k:'name'})+photo(p[0],60,204,500,936,null,o)+`<rect x="604" y="236" width="2" height="872" fill="${this.line}"/>`
  +[0,1,2,3,4].map(i=>{const y=272+i*178;return T(650,y,25,(R[i]||[])[0],{a:'start',w:600,c:'#8a6630',k:'n'+i,mw:490})+T(650,y+54,38,(R[i]||[])[1],{a:'start',f:'Lora',w:600,c:this.ink,k:'v'+i,mw:490})}).join(''))},
 sizes:[[8,48,'15,3'],[9,49,'15,6'],[10,50,'15,9'],[11,51,'16,2'],[12,52,'16,5'],[13,53,'16,9'],[14,54,'17,2'],[15,55,'17,5'],[16,56,'17,8'],[17,57,'18,1']],
 size(p,line,o){const y0=204,rh=85,X=[60,270,480],W=640;return svg(1200,1200,this.page()+this.head('Bảng size nhẫn','Opalina đo và tư vấn size miễn phí qua chat')
  +`<rect x="60" y="${y0}" width="${W}" height="86" fill="#141414"/>`+[['Size',140],['Chu vi',335],['Đường kính',560]].map(([t,x],i)=>T(x,y0+(i?40:54),i?26:30,t,{c:'#fff',w:600})+(i?T(x,y0+68,20,'mm, trong lòng nhẫn',{c:'#e8d9b8',w:400}):'')).join('')
  +this.sizes.map((r,i)=>{const y=y0+86+i*rh;return `<rect x="60" y="${y}" width="${W}" height="${rh}" fill="${i%2?'#fff':'#faf5ea'}"/>`+T(140,y+55,37,r[0],{c:this.ink,f:'Lora',w:600})+T(335,y+54,33,r[1],{c:this.ink,w:400})+T(560,y+54,33,r[2],{c:this.ink,w:400})}).join('')
  +`<rect x="60" y="${y0}" width="${W}" height="${86+10*rh}" fill="none" stroke="${this.line}" stroke-width="2"/>`
  +photo(p[0],730,204,410,560,null,o)
  +T(740,828,32,'Cách đo tại nhà',{a:'start',f:'Lora',w:600,c:this.ink})+[['Quấn chỉ quanh gốc ngón tay,','đo chiều dài: đó là chu vi.'],['Đo vào cuối ngày, lúc ngón','tay to nhất.'],['Ở giữa hai size thì chọn','size lớn hơn.']].map((t,i)=>{const y=890+i*92;return `<circle cx="757" cy="${y+6}" r="17" fill="none" stroke="${this.gold}" stroke-width="2"/>`+T(757,y+14,21,i+1,{c:'#8a6630'})+t.map((q,n)=>T(792,y+n*33,24,q,{a:'start',w:400,c:this.soft})).join('')}).join(''))},
 /* Cổ và vai vẽ nét. Bán hai độ dài dây thì vẽ hai, bán thêm dây 50 cm (chain-50) thì vẽ ba */
 chain(p,line,o){const N='#cdb99a',ba=line==='50',D=(d,w=4,e='')=>`<path d="${d}" stroke-width="${w}"${e}/>`,
   day=ba?[['M226,418C248,516 300,566 350,566C400,566 452,516 474,418',566,'M392,549L560,596',610],['M212,444C234,572 296,650 350,650C404,650 466,572 488,444',650,'M396,632L560,690',704],['M200,462C222,628 292,740 350,740C408,740 478,628 500,462',740,'M400,720L560,784',798]]
    :[['M226,418C248,530 300,592 350,592C400,592 452,530 474,418',592,'M392,574L560,640',652],['M212,444C236,600 296,690 350,690C404,690 464,600 488,444',690,'M396,672L560,752',766]],
   loi=[['42 cm','Sát cổ, trẻ trung, hợp áo cổ trễ.'],['45 cm','Chạm hõm cổ, dễ phối nhất.'],['50 cm','Buông dưới xương quai xanh, hợp áo kín cổ.']].slice(0,day.length),y0=ba?904:914,b=ba?102:118;
  return svg(1200,1200,this.page()+this.head('Độ dài dây','Chọn theo cổ áo và dáng cổ')
  +`<g fill="none" stroke="${N}" stroke-linecap="round">`+D('M238,214C236,300 246,372 222,428C196,486 116,508 62,548')+D('M462,214C464,300 454,372 478,428C504,486 584,508 638,548')+D('M222,560C262,574 306,590 334,612M478,560C438,574 394,590 366,612',3,' opacity=".8"')+'</g>'
  +day.map(([d])=>`<path d="${d}" fill="none" stroke="url(#gold)" stroke-width="6"/>`).join('')
  +day.map(([,y])=>`<circle cx="350" cy="${y+13}" r="11" fill="url(#pearlw)" stroke="#a67c3d"/>`).join('')
  +`<g stroke="${this.gold}" stroke-width="2"><path d="${day.map(x=>x[2]).join('')}" stroke-dasharray="3 7"/></g>`+day.map((x,i)=>T(576,x[3],40,loi[i][0],{a:'start',f:'Lora',w:600,c:this.ink})).join('')
  +`<rect x="60" y="846" width="640" height="2" fill="${this.line}"/>`+loi.map(([a,t],i)=>T(60,y0+i*b,ba?36:38,a,{a:'start',f:'Lora',w:600,c:this.ink})+T(60,y0+(ba?39:42)+i*b,ba?26:27,t,{a:'start',w:400,c:this.soft})).join('')
  +photo(p[0],740,204,400,936,null,o))},
 /* Hộp thật đang mở, bật ra khỏi khung vòm viền vàng: nắp nằm trong khung, thân hộp trùm qua mép dưới. Là một tấm trong suốt, cảnh 3D (qua3d/) dựng nó như một món đồ. */
 vom(){const A='M436,1006V560A370,370 0 0 1 1176,560V1006A24,24 0 0 1 1152,1030H460A24,24 0 0 1 436,1006Z';
  return `<svg xmlns="http://www.w3.org/2000/svg" width="780" height="950" viewBox="410 170 780 950"><defs>${GOLD}<radialGradient id="niche" cx=".5" cy=".4" r=".8"><stop offset="0" stop-color="#fffaf0"/><stop offset="1" stop-color="#e3cda9"/></radialGradient><clipPath id="niche-lid"><path d="${A}"/><rect y="700" width="1200" height="500"/></clipPath></defs>`
  +`<path d="${A}" fill="#fff" stroke="#fff" stroke-width="20"/><path d="${A}" fill="url(#niche)" stroke="url(#gold)" stroke-width="6"/><g clip-path="url(#niche-lid)"><image href="img/hop-ngoc-trai.webp" x="228" y="125" width="952" height="980"/></g></svg>`},
 /* Cả tấm là cảnh 3D: giỏ, hộp, khung vòm và các thẻ dựng nghiêng. Chỉ Moissanite có giấy và thẻ GRA trong cảnh. Đá quý và ngọc trai dùng cảnh không có GRA, dòng chữ nhắc phiếu kiểm định theo yêu cầu. */
 gift(p,line='moi'){const f=line==='moi'?'qua-moi':'qua',b='Hộp quà  ·  Giỏ xách  ·  Thẻ bảo hành  ·  Thiệp cảm ơn',w={moi:'Hộp quà  ·  Giỏ xách  ·  Thẻ bảo hành  ·  Giấy và thẻ kiểm định GRA'},s={pha:'Moissanite kèm giấy, thẻ GRA. Đá quý có phiếu DOJILAB theo yêu cầu, khách trả phí. Nhẫn trong hộp là ảnh minh họa',moi:'Mỗi món Moissanite đều kèm kiểm định GRA. Nhẫn ngọc trai trong hộp là ảnh minh họa cách gói',da:'Phiếu kiểm định DOJILAB làm theo yêu cầu, khách trả phí. Nhẫn ngọc trai trong hộp là ảnh minh họa cách gói'};s.ngoc=s.da;
  return svg(1200,1200,`<linearGradient id="veil" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".86"/><stop offset=".6" stop-color="#fff" stop-opacity=".62"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>`
  +`<image href="img/${f}.webp" width="1200" height="1200"/><rect width="1200" height="230" fill="url(#veil)"/>`+this.head('Gói quà Opalina','Sẵn sàng trao tay, không cần gói thêm',{bare:1})
  +`<rect y="1106" width="1200" height="94" fill="#fff" opacity=".93"/>`+T(600,1148,28,w[line]||b,{c:this.ink,w:600})+T(600,1182,20,s[line]||'Nhẫn ngọc trai trong hộp là ảnh minh họa cách gói',{c:this.soft,w:400}))},
 /* Bốn bản: thẻ bảo hành luôn có. Moissanite (gra) bày giấy và thẻ GRA, đá quý và ngọc trai (doji) bày phiếu DOJILAB, bài bán cả hai (hai) bày cả hai, hàng khác không có giấy kiểm định nào.
    Hai bản có giấy kiểm định ghi rõ hai loại khác nhau ở đâu; ô viền vàng là loại của món này. Bốn lời cam kết đứng cùng một chỗ ở cả bốn bản. */
 proof(x,on,tag,t,a,b){const w=528,y=742,h=182;return `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="14" fill="${on?'#fdf6e6':'#fff'}" stroke="${on?this.gold:'#d5d0c8'}" stroke-width="${on?4:2}"/><rect x="${x+24}" y="${y-20}" width="${on?304:166}" height="40" rx="20" fill="${on?'#8a6630':'#77716a'}"/>`+T(x+24+(on?152:83),y+8,21,tag,{c:'#fff',w:600})
  +T(x+28,y+72,34,t,{a:'start',f:'Lora',w:600,c:on?this.ink:'#5c564f'})+T(x+28,y+113,26,a,{a:'start',w:400,c:on?this.ink:'#5c564f'})+T(x+28,y+150,26,b,{a:'start',w:on?600:400,c:on?this.ink:'#5c564f'})},
 care(p,line,o){const kind={moi:'gra',da:'doji',ngoc:'doji',pha:'hai'}[line],note={hai:'Moissanite kèm GRA, đá quý có phiếu DOJILAB theo yêu cầu',gra:'Thẻ bảo hành, giấy và thẻ kiểm định GRA có sẵn trong hộp',doji:'Thẻ bảo hành có sẵn, phiếu kiểm định DOJILAB làm theo yêu cầu'}[kind]||'Thẻ bảo hành có sẵn trong mỗi hộp',H=kind?528:752;
  const G=[205,468,732,995],lines=[...LINES[line],['shine','Làm sạch','đánh bóng trọn đời']];
  return svg(1200,1200,this.lift+this.page()+this.silk(172,H)+this.head('Bảo hành và cam kết',note,{mw:860})
  +(kind==='gra'?this.item('giay-gra',624,200,330,1411/1000,3)+this.item('the-bao-hanh',44,208,540,798/1300,-3)+this.item('the-gra',300,472,350,746/1190,2)+this.medal(p[0],1050,452,118,o)
    +this.proof(60,1,'MÓN NÀY CÓ SẴN','Giấy và thẻ GRA','Dành cho Moissanite xanh và trắng.','Nằm sẵn trong hộp khi giao.')+this.proof(612,0,'DÒNG KHÁC','Phiếu kiểm định DOJILAB','Dành cho đá quý và ngọc trai.','Chỉ làm khi khách yêu cầu.')
   :kind==='doji'?`<svg x="0" y="172" width="1200" height="${H}" viewBox="0 172 1200 ${H}">`+this.item('doji-trong',862,190,304,1576/820,2)+this.item('doji-bia',560,202,304,1536/820,-2)+'</svg>'+this.item('the-bao-hanh',36,204,500,798/1300,-3)+this.medal(p[0],286,574,108,o)
    +`<rect x="640" y="652" width="500" height="36" rx="18" fill="#fff" opacity=".94"/>`+T(890,677,20,'Phiếu mẫu, phần ghi riêng từng món đã che',{c:this.soft,w:400})
    +this.proof(60,1,'MÓN NÀY, THEO YÊU CẦU','Phiếu kiểm định DOJILAB','Làm theo yêu cầu, khách trả phí.','Cần thì nhắn shop trước khi đặt.')+this.proof(612,0,'DÒNG KHÁC','Thẻ GRA','Chỉ dành cho Moissanite.','Món này không kèm thẻ GRA.')
   :kind==='hai'?`<svg x="0" y="172" width="1200" height="${H}" viewBox="0 172 1200 ${H}">`+this.item('doji-bia',868,204,288,1536/820,2)+this.item('giay-gra',560,202,300,1411/1000,-2)+'</svg>'+this.item('the-bao-hanh',36,204,490,798/1300,-3)+this.item('the-gra',470,520,300,746/1190,2)+this.medal(p[0],270,574,108,o)
    +this.proof(60,1,'MOISSANITE, CÓ SẴN','Giấy và thẻ GRA','Dành cho Moissanite xanh và trắng.','Nằm sẵn trong hộp khi giao.')+this.proof(612,1,'ĐÁ QUÝ, THEO YÊU CẦU','Phiếu kiểm định DOJILAB','Làm theo yêu cầu, khách trả phí.','Cần thì nhắn shop trước khi đặt.')
   :this.item('the-bao-hanh',56,236,720,798/1300,-3)+this.medal(p[0],914,672,206,o))
  +lines.map((l,i)=>{const x=G[i];return `<circle cx="${x}" cy="1006" r="46" fill="#fdf9f0" stroke="${this.line}" stroke-width="2"/>`+icon(l[0],x,1006,50,this.gold,2)+T(x,1096,31,l[1],{f:'Lora',w:600,c:this.ink,k:'a'+i,mw:252})+T(x,1134,25,l[2],{w:400,c:this.soft,k:'b'+i,mw:252})}).join(''))},
};
CHIN.close=CHIN.view;
CHIN.shop=TRANG.shop;CHIN.wide=TRANG.wide;
const STYLES={vong:VONG,lua:LUA,dem:DEM,xuan:XUAN,trang:TRANG,chin:CHIN};

/* Bản xuất cho plugin (gift-moi, gift-the, gift-pha, care-moi, care-the, care-pha là bản riêng theo dòng hàng; chain-50 là bản có thêm dây 50 cm; mix-3 là chỗ đặt ảnh khi có ba món): SVG của khung và chỗ đặt ảnh, chữ, biểu tượng */
function frame(style,kind,fill){MODE=fill;SLOT={photos:[],texts:[],icons:[],keyed:1};const [k,b]=kind.split('-'),s=STYLES[style],svg=s[k](['RG-MSW-7','RG-MSW-7','RG-MSW-7'],kind in s&&k!=='mix'?(k==='gift'||k==='care'?'chung':'moi'):k==='mix'?+(b||2):{moi:'moi',the:'da',pha:'pha'}[b]||b,{name:'x'});const out={svg,slot:SLOT};delete out.slot.keyed;MODE=null;SLOT=null;return out}
