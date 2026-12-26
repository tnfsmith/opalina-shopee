# Cắt sát các ảnh tách nền dùng trong cảnh → mon/<id>.webp và mon/mon.json (tỉ lệ rộng/cao). Chạy: python mon.py <thư mục ảnh tách nền trong suốt>
import glob,json,os,re,subprocess,sys
from hong import MAU,VANG,nan
from PIL import Image
here=os.path.dirname(os.path.abspath(__file__)); src=sys.argv[1]; os.makedirs(here+'/mon',exist_ok=True); J=here+'/mon/mon.json'
ids={m['id'] for c in json.load(open(here+'/canh.json',encoding='utf8')).values() if isinstance(c,dict) for m in c.get('mon',[])}|{int(i) for i in re.findall(r'\b(\d{4})\b',open(here+'/canh.json',encoding='utf8').read())}
ids|=set(json.loads(subprocess.run(['node','-e',"const f=require('fs'),p=require('./phang.js').PHANG;console.log(JSON.stringify([...Object.values(p).flatMap(c=>['wide','square','shop','card'].flatMap(k=>c[k].m.map(m=>m[0]))),...(f.readFileSync('bo.js','utf8').match(/(?<![#\\d])[1-3]\\d{3}(?=[,:}\\]])/g)||[]).map(Number)]))"],capture_output=True,check=True,cwd=here).stdout))
ids={i for i in ids if glob.glob(f'{src}/{i}.png')+glob.glob(f'{src}/{i}-*.png')} # các số khác trong bo.js là tọa độ
mo=lambda i:Image.open((glob.glob(f'{src}/{i}.png')+glob.glob(f'{src}/{i}-*.png'))[0]).convert('RGBA')
out={int(k):v for k,v in json.load(open(J)).items()} if os.path.exists(J) else {}
for i in sorted(ids):
    if i in out and os.path.exists(f'{here}/mon/{i}.webp'): continue
    im=mo(i); im=nan(im,mo(MAU)) if i in VANG else im; b=im.getchannel('A').point(lambda v:255 if v>24 else 0).getbbox(); im=im.crop(b)
    out[i]=round(im.width/im.height,4); s=1400/max(im.size)
    if s<1: im=im.resize((round(im.width*s),round(im.height*s)),Image.LANCZOS)
    im.save(f'{here}/mon/{i}.webp',quality=95,exact=True)
json.dump(out,open(J,'w')); print(out)
