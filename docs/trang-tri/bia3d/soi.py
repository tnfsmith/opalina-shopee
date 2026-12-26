# Soi ảnh bìa kiểu phẳng: chữ, nhãn, logo và món hàng có đè nhau hay ra ngoài mép không. Chạy: python soi.py [bộ…]. Không in gì thêm là đạt.
import json,os,subprocess,sys
from PIL import Image,ImageChops,ImageDraw,ImageFilter,ImageFont
here=os.path.dirname(os.path.abspath(__file__)).replace('\\','/'); F=here+'/../../../assets/fonts/'
J=json.loads(subprocess.run(['node','-e',"(b=>{const o={};for(const i in b.PHANG)for(const k in b.COP)o[i+' '+k]={mau:b.PHANG[i].mau,...b.PHANG[i][k],co:b.COP[k],chu:b.chuPhang(i,k),banner:b.PHANG[i].banner,nen:b.PHANG[i][k].nen||b.PHANG[i].nen};console.log(JSON.stringify(o))})(require('./bo.js'))"],capture_output=True,check=True,cwd=here).stdout.decode('utf8'))
A={}; bad=0; TREO=set(json.loads(open(here+'/bo.js',encoding='utf8').read().split('const TREO=')[1].split(';')[0]))
def alpha(i):
    if i not in A: A[i]=Image.open(f'{here}/mon/{i}.webp').getchannel('A')
    return A[i]
def sang(mau):
    v=[int(mau[i:i+2],16)/255 for i in (1,3,5)]; return sum(a*(u/12.92 if u<=.04045 else ((u+.055)/1.055)**2.4) for a,u in zip((.2126,.7152,.0722),v))+.05
def ro(a,b): x,y=sorted((sang(a),sang(b))); return y/x # độ tương phản, chữ nhỏ cần từ 4,5
font=lambda t:ImageFont.truetype(F+{'sans':'WorkSans-Regular','sans-bold':'WorkSans-Bold','serif':'Lora-Regular','serif-bold':'Lora-Bold'}[t['f']]+'.ttf',t['s'])
for name,o in J.items():
    if sys.argv[1:] and name.split()[0].split('-')[0] not in sys.argv[1:]: continue
    w,h,_=o['co']; mon=[]; ra=[]
    for i,(m,x,y,z,*g) in enumerate(o['m']):
        a=alpha(m); a=a.resize((max(1,round(z*a.width/a.height)),z)).rotate(-(g[0] if g else 0),expand=True)
        c=Image.new('L',(w,h)); c.paste(a,(round(x-a.width/2),round(y-a.height/2)))
        if o.get('o'): b=o['o'][i]; k=Image.new('L',(w,h)); k.paste(c.crop((b[0],b[1],b[0]+b[2],b[1]+b[3])),(b[0],b[1])); c=k
        c=c.point(lambda v:255 if v>60 else 0); mon.append((f'món {m}',c)); b=c.getbbox()
        if not o.get('o') and (b[0]<8 or b[2]>w-8 or b[3]>h-8): ra.append(f'món {m} sát mép {b}')
        if b[1]>0 and not o.get('o') and a.height/a.width>.95 and y-z/2>0 and m in TREO and name.split()[0].split('-')[0] not in ('vang','tim'): ra.append(f'dây {m} lơ lửng, đỉnh ở {round(y-z/2)}')
    hop=[]
    if name.endswith(' shop'): # chữ trắng của Shopee phải đọc được
        for mau in {o['nen'],*(b[4] for b in o.get('o',[]))}:
            if ro('#ffffff',mau)<4.5: ra.append(f"nền {mau} sáng quá, chữ trắng của Shopee khó đọc ({ro('#ffffff',mau):.1f})")
    for i,(vien,chu,nen) in enumerate(o.get('mau',[]) if o.get('p') else []): # nhãn có màu riêng
        if ro(chu,nen)<4.5: ra.append(f'nhãn {i+1}: chữ {chu} trên nền {nen} khó đọc ({ro(chu,nen):.1f})')
        if ro(vien,o['nen'])<2: ra.append(f"nhãn {i+1}: viền {vien} chìm vào nền ({ro(vien,o['nen']):.1f})")
    for q,c in mon if name.endswith(' shop') else []: # chỗ Shopee đặt hai nút và tên shop trên điện thoại
        for cho,b in (('nút Theo dõi, Chat',(906,262,1162,427)),('tên shop',(240,300,590,420))):
            if c.crop(b).getbbox(): ra.append(f'{q} nằm dưới {cho}')
    for t in o['chu']:
        v=o['banner'][{'h1':0,'h2':1,'sub':2,'goc':3}[t['k']] if t['k'] in ('h1','h2','sub','goc') else 3+int(t['k'][1:])]
        if not v: continue
        f=font(t); d=f.getlength(v); x=t['x']-{'start':0,'middle':d/2,'end':d}[t['a']]; b=f.getbbox(v,anchor='ls'); hop.append((t['k']+' '+v,(x,t['y']+b[1],x+d,t['y']+b[3])))
        if d>t['w']: ra.append(f"{t['k']} dài {round(d)} > {t['w']}")
    for n,x,y,a,b,d,*_ in o.get('p',[]):
        if d in ('o','b'): hop.append((f'khung {n}',(x-a/2,y-b/2,x+a/2,y+b/2)))
    if o.get('l'): x,y,a=o['l']; hop.append(('logo',(x-a/2,y,x+a/2,y+a*.13)))
    for i,(n,b) in enumerate(hop):
        if b[0]<20 or b[1]<14 or b[2]>w-20 or b[3]>h-12: ra.append(f'{n} sát mép {[round(v) for v in b]}')
        k=Image.new('L',(w,h)); ImageDraw.Draw(k).rectangle([b[0]-6,b[1]-6,b[2]+6,b[3]+6],fill=255)
        for q,c in mon:
            z=ImageChops.multiply(k,c).histogram()[255]
            if z: ra.append(f'{n} đè {q} ({z})')
        for n2,b2 in hop[i+1:]:
            if n2=='khung '+n[1:n.index(' ')]: continue
            if min(b[2],b2[2])>max(b[0],b2[0]) and min(b[3],b2[3])>max(b[1],b2[1]): ra.append(f'{n} đè {n2}')
    for i,(q,c) in enumerate(mon):
        for q2,c2 in mon[i+1:]:
            z=ImageChops.multiply(c.filter(ImageFilter.MaxFilter(7)),c2).histogram()[255]
            if z: ra.append(f'{q} chạm {q2} ({z})')
    bad+=len(ra)
    for r in ra: print(name,'·',r)
print('Đạt' if not bad else f'{bad} chỗ')
sys.exit(bool(bad))
