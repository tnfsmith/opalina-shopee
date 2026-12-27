// Vị trí ảnh, chữ, biểu tượng của từng khung → exp/slots.json. Chạy: node slots.js
const fs=require('fs'),vm=require('vm');
const ctx2d=new Proxy({},{get:(o,k)=>k==='createImageData'?(w,h)=>({data:new Uint8ClampedArray(w*h*4)}):k==='createConicGradient'||k==='createLinearGradient'||k==='createRadialGradient'?()=>({addColorStop(){}}):()=>{},set:()=>true});
const c={document:{createElement:()=>({getContext:()=>ctx2d,toDataURL:()=>''})},Math,JSON,console};
vm.createContext(c);
vm.runInContext(fs.readFileSync(__dirname+'/logo.js','utf8')+'\n'+fs.readFileSync(__dirname+'/frames.js','utf8')+`
;const out={};for(const s in STYLES){out[s]={};for(const k of s==='chin'?['cover','view','pair','angles','spec','size','chain','gift','care','gift-moi','gift-the','care-moi','care-the','mix','gift-pha','care-pha','chain-50','mix-3','mix-4','mix-5','mix-6']:['cover','photo','trio','shop','wide'])out[s][k]=frame(s,k,'#fff').slot}
const icons={};for(const s of ['lua','dem','xuan','chin'])icons[s]=(out[s].care||out[s].cover).icons.map(i=>i.c)[0];
globalThis.R={out,icons,lines:LINES}`,c);
fs.writeFileSync(__dirname+'/exp/slots.json',JSON.stringify(c.R,null,1));
