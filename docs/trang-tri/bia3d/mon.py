# Cắt sát các ảnh tách nền dùng trong cảnh → mon/<id>.webp và mon/mon.json (tỉ lệ rộng/cao). Chạy: python mon.py <thư mục ảnh tách nền trong suốt>
import glob,json,os,re,sys
from PIL import Image
here=os.path.dirname(os.path.abspath(__file__)); src=sys.argv[1]; os.makedirs(here+'/mon',exist_ok=True)
ids=sorted({m['id'] for c in json.load(open(here+'/canh.json',encoding='utf8')).values() if isinstance(c,dict) for m in c.get('mon',[])}); out={}
for i in ids:
    im=Image.open(glob.glob(f'{src}/{i}-*.png')[0]).convert('RGBA'); b=im.getchannel('A').point(lambda v:255 if v>24 else 0).getbbox(); im=im.crop(b)
    out[i]=round(im.width/im.height,4); s=1400/max(im.size)
    if s<1: im=im.resize((round(im.width*s),round(im.height*s)),Image.LANCZOS)
    im.save(f'{here}/mon/{i}.webp',quality=95,exact=True)
json.dump(out,open(here+'/mon/mon.json','w')); print(out)
