# Kiểm tra cảnh gói quà: không món nào đâm vào món nào. Đọc chỗ đặt thẳng từ canh.glsl, thử từng cặp hộp bao xoay nghiêng.
# python va.py  → "không món nào chạm nhau" hoặc tên từng cặp bị đâm, thoát với mã 1
import re,sys,os
from math import sin,cos
s=open(os.path.join(os.path.dirname(os.path.abspath(__file__)),'canh.glsl'),encoding='utf8').read()
num=lambda t:[float(x) for x in t.split(',')]
def place(name):
    m=re.search(r'vec3 '+name+r'\(vec3 p\)\{ p-=vec3\(([^)]*)\); p\.xz=R\(([^)]*)\)',s); return num(m[1]),float(m[2])
size=lambda n:num(re.search(r'\b'+n+r'=vec[23]\(([^)]*)\)',s)[1])
def dot(a,b): return sum(x*y for x,y in zip(a,b))
def cross(a,b): return [a[1]*b[2]-a[2]*b[1],a[2]*b[0]-a[0]*b[2],a[0]*b[1]-a[1]*b[0]]
def turn(v,a,n=0.):
    # ngược với toC1…: ngả quanh trục ngang rồi xoay quanh trục đứng
    x,y,z=v; y,z=y*cos(n)-z*sin(n),y*sin(n)+z*cos(n); return [x*cos(a)+z*sin(a),y,-x*sin(a)+z*cos(a)]
def obb(o,a,n,c,h):
    m=turn(c,a,n); return [o[i]+m[i] for i in range(3)],[turn(v,a,n) for v in ([1,0,0],[0,1,0],[0,0,1])],h
def hop(name,c,h): o,a=place(name); return obb(o,a,0.,c,h)
def the(o,a,n,h): return obb(o,a,-n,[0,h[1]+.02,0],[h[0],h[1],.03])
def card(name,h,line=None):
    b=re.search(r'vec3 '+name+r'\(vec3 p\)\{ return the\(p,(.*?),H\w\.y\)',s)[1]
    if '?' in b:
        v=re.findall(r'vec3\(([^)]*)\)',b); t=re.search(r'\),uDong==1\?([-.\d]+):([-.\d]+),([-.\d]+)$',b); i=0 if line==1 else 1; return the(num(v[i]),float(t[i+1]),float(t[3]),h)
    m=re.match(r'vec3\(([^)]*)\),([-.\d]+),([-.\d]+)$',b); return the(num(m[1]),float(m[2]),float(m[3]),h)
def gap(a,b):
    # khoảng hở lớn nhất trên mọi trục tách: âm là đâm vào nhau
    ax=a[1]+b[1]+[cross(u,v) for u in a[1] for v in b[1]]; d=[y-x for x,y in zip(a[0],b[0])]; best=-1e9
    for l in ax:
        n=dot(l,l)**.5
        if n<1e-6: continue
        l=[x/n for x in l]; best=max(best,abs(dot(d,l))-sum(h*abs(dot(u,l)) for u,h in zip(a[1],a[2]))-sum(h*abs(dot(u,l)) for u,h in zip(b[1],b[2])))
    return best
L,Q=size('LONG'),size('SQ'); up=lambda h:([0,h[1]/2,0],[h[0]+.05,h[1]/2,h[2]+.05])
base={'giỏ nỉ':hop('toFelt',[0,9,0],[11,9,4.15]),'túi đỏ':hop('toRed',[0,5.3,0],[5.5,5.3,3.0]),'hộp dài':hop('toLong',*up(L)),'hộp vuông':hop('toSq',*up(Q)),'hộp quà đỏ':hop('toGift',[0,1.9,0],[3.85,1.9,3.95]),
 'thẻ cảm ơn':card('toC1',size('H1')),'thẻ bảo hành':card('toC2',size('H2'))}
bad=0
for line,ten in ((0,'giấy và thẻ GRA'),(1,'chỉ thẻ GRA'),(2,'không GRA')):
    it=dict(base)
    if line==0: it['giấy GRA']=card('toG1',size('HG'))
    if line<2: it['thẻ GRA']=card('toG2',size('HT'),line)
    k=list(it); g=sorted((gap(it[a],it[b]),a,b) for i,a in enumerate(k) for b in k[i+1:])
    for d,a,b in g:
        if d<0: bad+=1; print(f'{ten}: {a} đâm vào {b} {-d:.2f} cm')
    print(f'{ten}: {len(g)} cặp, gần nhau nhất {g[0][1]} – {g[0][2]} hở {g[0][0]:.2f} cm')
print('CÓ LỖI' if bad else 'không món nào chạm nhau'); sys.exit(bad>0)
