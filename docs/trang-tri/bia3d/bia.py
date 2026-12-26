# Ghép logo lên cảnh đã dựng, hoặc vẽ kiểu phẳng (phang.js) → ảnh bìa cho plugin. Chạy: python bia.py xem [dịp…] (có chữ, để xem) | python bia.py xuat (ghi vào assets/frames/bia) | python bia.py to <bộ phẳng…> (mọi ảnh của các bộ lên một tờ, exp/to-<bộ>.png)
import json,os,subprocess,sys,time
from concurrent.futures import ThreadPoolExecutor
from PIL import Image
here=os.path.dirname(os.path.abspath(__file__)).replace('\\','/'); K=os.path.dirname(here); O=K+'/exp'; os.makedirs(O,exist_ok=True)
E='C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'; HEAD=open(K+'/render.py',encoding='utf8').read().split("HEAD='")[1].split("'\n")[0]
xuat=sys.argv[1]=='xuat'; P3,PH=json.loads(subprocess.run(['node','bia.js','ten'],capture_output=True,check=True,cwd=here).stdout); NUT='<script src="bia3d/phang.js"></script><script src="bia3d/bo.js"></script>'; ds=sys.argv[2:] or P3+PH; CO={'wide':(1200,600,2000/1200),'square':(1200,1200,2000/1200),'shop':(1200,518,1),'card':(720,1108,1)}
def chup(id,k):
    w,h,s=CO[k]; p=f'{K}/_bia-{id}-{k}.html'; out=f'{O}/bia-{id}-{k}.png'
    open(p,'w',encoding='utf8').write(HEAD+f"""</script>{NUT if id in PH else '<script src="bia3d/bia.js"></script>'}<script>Promise.all([{"fetch('bia3d/mon/mon.json').then(r=>r.json())," if id in PH else ''}...['400','600'].flatMap(w=>[document.fonts.load(w+' 20px "Work Sans"','ếa'),document.fonts.load(w+' 20px Lora','ếa')])]).then(T=>document.body.innerHTML={f"(dungBo(T[0]),phang('{id}','{k}',{0 if xuat else 1},T[0]))" if id in PH else f"bia('{id}','{k}',{0 if xuat else 1})"})</script>""")
    if os.path.exists(out): os.remove(out)
    P=subprocess.Popen([E,'--headless=new','--disable-gpu','--no-first-run','--hide-scrollbars','--allow-file-access-from-files','--virtual-time-budget=6000',f'--user-data-dir={K}/prof/{id}',f'--force-device-scale-factor={s}',f'--window-size={w},{h}',f'--screenshot={out}',f'file:///{p}'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    t=time.time(); last=-1
    while time.time()-t<40:
        n=os.path.getsize(out) if os.path.exists(out) else 0
        if n and n==last: break
        last=n; time.sleep(.4)
    subprocess.run(['taskkill','/T','/F','/PID',str(P.pid)],capture_output=True); os.remove(p); return out
def lam(id):
    for k in os.environ.get('KIEU','').split() or CO: # KIEU=shop thì chỉ làm ảnh bìa
        im=Image.open(chup(id,k)).convert('RGB'); assert max(b-a for a,b in im.getextrema())>40,f'{id} {k}: ảnh trống'
        if xuat:
            d=f'{K}/../../assets/frames/bia'; os.makedirs(d,exist_ok=True); im.save(f'{d}/{id}-{k}.webp',quality=93,method=6); im.resize((g:=360 if k=='card' else 600,round(g*im.height/im.width)),Image.LANCZOS).save(f'{d}/{id}-{k}-s.webp',quality=82,method=6); print(id,k,im.size,os.path.getsize(f'{d}/{id}-{k}.webp')//1024,'K',flush=True)
if sys.argv[1]=='to': # mọi ảnh của vài bộ phẳng lên một tờ, một lần chụp
    for n in sys.argv[2:]:
        ks=[i for i in PH if i.split('-')[0]==n]; p=f'{K}/_to-{n}.html'; out=f'{O}/to-{n}.png'; T=json.load(open(here+'/mon/mon.json'))
        open(p,'w',encoding='utf8').write(HEAD+f"</script>{NUT}<style>body{{width:2010px}}svg{{display:inline-block!important;height:440px;width:auto;margin:0 5px 5px 0}}</style><script>const T={json.dumps(T)};dungBo(T);document.body.innerHTML={json.dumps(ks)}.map(i=>['wide','square','card'].map(k=>phang(i,k,1,T).replaceAll('b-'+k,'b-'+i+k).replaceAll('o-'+k,'o-'+i+k)).join('')).join('')+'<br>'+{json.dumps(ks)}.map(i=>phang(i,'shop',1,T).replaceAll('b-shop','b-'+i+'shop').replaceAll('o-shop','o-'+i+'shop').replace('<svg','<svg style=\"height:285px\"')).join('')</script>")
        subprocess.run([E,'--headless=new','--disable-gpu','--no-first-run','--hide-scrollbars','--allow-file-access-from-files','--virtual-time-budget=9000',f'--user-data-dir={K}/prof/to-{n}','--window-size=2010,1640',f'--screenshot={out}',f'file:///{p}'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=60); os.remove(p); print(out)
    sys.exit()
with ThreadPoolExecutor(3) as x: list(x.map(lam,ds))
