# Dựng nhiều cảnh nối nhau, mỗi lúc một cảnh cho máy không quá tải. Ảnh nào đã có thì bỏ qua, nên dừng giữa chừng chạy lại vẫn tiếp được.
# python lo.py xem lua-2 lua-3 (nhanh, để xem: ra/thu-…) | python lo.py ban <cảnh…> (bản cuối: ra/bia-…; không ghi cảnh là làm hết). Đặt KIEU="the bia" để chỉ làm vài kiểu, LAI=1 để dựng lại ảnh đã có.
import json,os,subprocess,sys,time
here=os.path.dirname(os.path.abspath(__file__)).replace('\\','/'); Q=here+'/../qua3d'
ban=sys.argv[1]=='ban'; J=json.load(open(here+'/canh.json',encoding='utf8')); ds=sys.argv[2:] or [n+b for b in ('','-2','-3') for n in J]
CO={'ngang':(2200,900),'vuong':(2000,700),'bia':(1800,900),'the':(1080,480)}; t0=time.time()
for ten in ds:
    canh,_,bo=ten.partition('-')
    for kieu in os.environ.get('KIEU','').split() or CO:
        ra=('bia-' if ban else 'thu-')+ten+('' if kieu=='ngang' else '-'+kieu); f=f'{Q}/ra/{ra}.png'
        if ban and os.path.exists(f) and not os.environ.get('LAI'): continue
        w=CO[kieu][0 if ban else 1]; u=f'../bia3d/dung.html?canh={canh}&kieu={kieu}&w={w}&ten={ra}'+(f'&bo={bo}' if bo else '')+('&spp=200&giay=75' if ban else '&spp=36&giay=9')
        for lan in (1,2):
            o=subprocess.run([sys.executable,'-X','utf8',Q+'/dung.py',u,'170' if ban else '45'],capture_output=True,encoding='utf8',errors='replace').stdout.strip().split('\n')
            if 'HET GIO' not in o[-1] and os.path.exists(f): break
        print(round(time.time()-t0),ra,' | '.join(o)[-170:],flush=True)
