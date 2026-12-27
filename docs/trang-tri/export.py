# Xuất khung cho plugin: chụp mỗi khung trên nền trắng và nền đen vào exp/, rồi overlay.php tính phần trong suốt.
# Chỉ xuất vài mẫu: python export.py trang
import json,os,subprocess,sys,time
K=os.path.dirname(os.path.abspath(__file__)).replace('\\','/'); O=K+'/exp'; os.makedirs(O,exist_ok=True)
E='C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'
HEAD=open(K+'/render.py',encoding='utf8').read().split("HEAD='")[1].split("'\n")[0]
SIZE={'cover':(1200,1200),'photo':(1200,1200),'trio':(1200,1200),'shop':(1200,518),'wide':(1200,600)}
NINE=['cover','view','pair','angles','spec','size','chain','gift','care','gift-moi','gift-the','care-moi','care-the','mix','gift-pha','care-pha','chain-50'] # các ảnh của Bộ 9 Ảnh, gift và care có bản riêng theo dòng hàng, chain có bản thêm dây 50 cm
SIZE.update({k:(1200,1200) for k in NINE})
WAIT="""Promise.all(['400','600'].flatMap(w=>[document.fonts.load(w+' 20px "Work Sans"','ếa'),document.fonts.load(w+' 20px Lora','ếa')])).then(()=>"""
def edge(args,out=None):
    P=subprocess.Popen([E,'--headless=new','--disable-gpu','--no-first-run','--hide-scrollbars','--allow-file-access-from-files','--virtual-time-budget=9000',f'--user-data-dir={K}/prof',*args],stdout=subprocess.PIPE if out is None else subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    if out is None:
        t=P.communicate(timeout=60)[0].decode('utf8'); return t
    t=time.time(); last=-1
    while time.time()-t<80:
        s=os.path.getsize(out) if os.path.exists(out) else 0
        if s and s==last: break
        last=s; time.sleep(.6)
    subprocess.run(['taskkill','/T','/F','/PID',str(P.pid)],capture_output=True); return last
def sheet(name,cells,cols,scale):
    body='';pos=[];x=y=n=row=0
    for i,(s,k,f) in enumerate(cells):
        w,h=SIZE[k]
        if i and i%cols==0: y+=row; x=0
        row=h; p=f'_x_{s}_{k}_{f[1]}.html'
        open(f'{K}/{p}','w',encoding='utf8').write(HEAD+WAIT+f"document.body.innerHTML=frame('{s}','{k}','{f}').svg)</script>")
        body+=f'<iframe src="{p}" style="position:absolute;border:0;left:{x}px;top:{y}px;width:{w}px;height:{h}px"></iframe>'
        pos.append([s,k,f[1],round(x*scale),round(y*scale),round(w*scale),round(h*scale)]); x+=w
    open(f'{K}/_x_{name}.html','w').write('<!doctype html><style>body{margin:0;background:#fff}</style>'+body)
    out=f'{O}/{name}.png'
    if os.path.exists(out): os.remove(out)
    W=max(p[3]+p[5] for p in pos); H=max(p[4]+p[6] for p in pos)
    r=edge([f'--force-device-scale-factor={scale}',f'--window-size={round(W/scale)},{round(H/scale)}',f'--screenshot={out}',f'file:///{K}/_x_{name}.html'],out)
    json.dump(pos,open(f'{O}/{name}.json','w')); print(name,W,H,r)
ST=['vong','lua','dem','xuan','trang','chin']; ST=[s for s in ST if s in sys.argv] or ST; t=time.time()
for s in ST if 'nhanh' not in sys.argv else []: 
    if s=='chin': [sheet(f'chin{n}',[(s,k,f) for f in ('#fff','#000') for k in NINE[n*3:n*3+3]],len(NINE[n*3:n*3+3]),5/3) for n in range(6) if 'chin%d'%n in sys.argv or not any(a.startswith('chin') and a!='chin' for a in sys.argv)]
    else: sheet(s,[(s,k,f) for f in ('#fff','#000') for k in ('cover','photo','trio')],3,5/3)
if 'nhanh' not in sys.argv and ST!=['chin']: sheet('shop',[(s,'shop',f) for s in ST if s!='chin' for f in ('#fff','#000')],2,1)
if 'nhanh' not in sys.argv and ST!=['chin']: sheet('wide',[(s,'wide',f) for s in ST if s!='chin' for f in ('#fff','#000')],2,1.6)
subprocess.run(['node',K+'/slots.js'],check=True)
# biểu tượng
IC=['gem','cert','shield','pearl','shine','gift']; cols={'lua':'#94693a','dem':'#f3d699','xuan':'#f8dc9d','chin':'#a67c3d'}; open(K+'/_icons.html','w').write('<!doctype html><style>*{margin:0}body{overflow:hidden}svg{display:block}</style><body><script src=logo.js></script><script src=frames.js></script><script>const C='+json.dumps(cols)+',N='+json.dumps(IC)+';document.body.innerHTML=["#fff","#000"].map(b=>Object.keys(C).map(s=>`<svg width="${N.length*96}" height="96" style="background:${b}">`+N.map((n,i)=>icon(n,48+i*96,48,88,C[s],2.300)).join("")+"</svg>").join("")).join("")</script>')
out=O+'/icons.png'
if os.path.exists(out): os.remove(out)
print('icons',edge([f'--window-size={len(IC)*96},{96*2*len(cols)}',f'--screenshot={out}',f'file:///{K}/_icons.html'],out)); print(round(time.time()-t,1),'s')
