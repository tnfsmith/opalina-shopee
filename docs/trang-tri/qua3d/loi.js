const goi=async(u,b)=>{for(let k=0;k<8;k++)try{const r=await fetch(u,{method:'POST',body:b});if(r.ok)return}catch(e){await new Promise(r=>setTimeout(r,250))}};
const say=s=>goi('/log',String(s)),finish=()=>goi('/done','1');
window.onerror=(m,u,l)=>say('LOI '+m+' '+l).then(finish);
window.onunhandledrejection=e=>say('LOI '+(e.reason&&e.reason.stack||e.reason)).then(finish);
const sendCanvas=(c,n)=>new Promise(r=>c.toBlob(b=>goi('/'+n,b).then(r)));
