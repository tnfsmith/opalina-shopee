# Ghép logo lên cảnh đã dựng → ảnh bìa cho plugin. Chạy: python bia.py xem [dịp…] (có chữ, để xem) | python bia.py xuat (ghi vào assets/frames/bia)
import json,os,subprocess,sys,time
from PIL import Image
here=os.path.dirname(os.path.abspath(__file__)).replace('\\','/'); K=os.path.dirname(here); O=K+'/exp'; os.makedirs(O,exist_ok=True)
E='C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'; HEAD=open(K+'/render.py',encoding='utf8').read().split("HEAD='")[1].split("'\n")[0]
xuat=sys.argv[1]=='xuat'; ds=sys.argv[2:] or ['lua','ngoc','tet','hong','dem']; CO={'wide':(1200,600,2000/1200),'square':(1200,1200,2000/1200),'shop':(1200,518,1),'card':(720,1108,1)}
def chup(id,k):
    w,h,s=CO[k]; p=f'{K}/_bia-{id}-{k}.html'; out=f'{O}/bia-{id}-{k}.png'
    open(p,'w',encoding='utf8').write(HEAD+f"""</script><script src="bia3d/bia.js"></script><script>Promise.all(['400','600'].flatMap(w=>[document.fonts.load(w+' 20px "Work Sans"','ếa'),document.fonts.load(w+' 20px Lora','ếa')])).then(()=>document.body.innerHTML=bia('{id}','{k}',{0 if xuat else 1}))</script>""")
    if os.path.exists(out): os.remove(out)
    P=subprocess.Popen([E,'--headless=new','--disable-gpu','--no-first-run','--hide-scrollbars','--allow-file-access-from-files','--virtual-time-budget=6000',f'--user-data-dir={K}/prof',f'--force-device-scale-factor={s}',f'--window-size={w},{h}',f'--screenshot={out}',f'file:///{p}'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    t=time.time(); last=-1
    while time.time()-t<40:
        n=os.path.getsize(out) if os.path.exists(out) else 0
        if n and n==last: break
        last=n; time.sleep(.4)
    subprocess.run(['taskkill','/T','/F','/PID',str(P.pid)],capture_output=True); os.remove(p); return out
for id in ds:
    for k in CO:
        im=Image.open(chup(id,k)).convert('RGB')
        if xuat:
            d=f'{K}/../../assets/frames/bia'; os.makedirs(d,exist_ok=True); im.save(f'{d}/{id}-{k}.webp',quality=93,method=6); im.resize((g:=360 if k=='card' else 600,round(g*im.height/im.width)),Image.LANCZOS).save(f'{d}/{id}-{k}-s.webp',quality=82,method=6); print(id,k,im.size,os.path.getsize(f'{d}/{id}-{k}.webp')//1024,'K',flush=True)
