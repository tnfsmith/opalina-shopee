# Một tiến trình Edge vẽ mọi ảnh vào một trang lớn (mỗi ảnh một iframe), rồi cắt ra. Không mở nhiều Edge cùng lúc.
import json,os,subprocess,sys,time
K=os.path.dirname(os.path.abspath(__file__)).replace('\\','/'); O=K+'/out'; os.makedirs(O,exist_ok=True)
E='C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'
J=json.load(open(K+'/jobs.json',encoding='utf8')); pick=sys.argv[1:]
L=[(n,j) for n,j in J.items() if not pick or any(p in n for p in pick)]
HEAD='<!doctype html><meta charset=utf-8><style>@font-face{font-family:Lora;src:url(../../assets/fonts/Lora-Regular.ttf);font-weight:400}@font-face{font-family:Lora;src:url(../../assets/fonts/Lora-Bold.ttf);font-weight:600}@font-face{font-family:"Work Sans";src:url(../../assets/fonts/WorkSans-Regular.ttf);font-weight:400}@font-face{font-family:"Work Sans";src:url(../../assets/fonts/WorkSans-Bold.ttf);font-weight:600}*{margin:0}svg{display:block}body{overflow:hidden}</style><body><script src=logo.js></script><script src=frames.js></script><script>'
C=3; x=y=0; row=0; pos=[]; out=''
for i,(n,j) in enumerate(L):
    w,h={'shop':(1200,518),'wide':(1200,600)}.get(j['k'],(1200,1200))
    if i%C==0 and i: y+=row; row=0
    x=(i%C)*1200; row=max(row,h); pos.append((n,x,y,w,h))
    open(f"{K}/_{n}.html",'w',encoding='utf8').write(HEAD+f"Promise.all(['400','600'].flatMap(w=>[document.fonts.load(w+' 20px \"Work Sans\"','ếa'),document.fonts.load(w+' 20px Lora','ếa')])).then(()=>document.body.innerHTML=STYLES['{j['s']}']['{j['k']}']({json.dumps(j.get('p',[]))},{json.dumps(j.get('l','moi'))},{json.dumps(j.get('o',{}),ensure_ascii=False)}))</script>")
    out+=f'<iframe src="_{n}.html" style="position:absolute;border:0;left:{x}px;top:{y}px;width:{w}px;height:{h}px"></iframe>'
W=1200*min(C,len(L)); H=y+row
open(K+'/_all.html','w',encoding='utf8').write('<!doctype html><style>body{margin:0}</style>'+out)
big=O+'/_all.png'
if os.path.exists(big): os.remove(big)
t=time.time()
P=subprocess.Popen([E,'--headless=new','--disable-gpu','--no-first-run','--hide-scrollbars','--allow-file-access-from-files','--virtual-time-budget=6000',f'--user-data-dir={K}/prof',f'--window-size={W},{H}',f'--screenshot={big}',f'file:///{K}/_all.html'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
last=-1
while time.time()-t<70:
    s=os.path.getsize(big) if os.path.exists(big) else 0
    if s and s==last: break
    last=s; time.sleep(.7)
subprocess.run(['taskkill','/T','/F','/PID',str(P.pid)],capture_output=True)
json.dump(pos,open(O+'/_pos.json','w')); print(W,H,last,round(time.time()-t,1),'s')
