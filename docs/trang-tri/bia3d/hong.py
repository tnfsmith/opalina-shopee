# Nắn màu dây chuyền xuyên tâm bạc hồng (OPL-NK-PRL-2). Ảnh 2124, 2125, 2126 chụp trên nền cát vàng nên dây và ngọc ám vàng, nhìn như vàng kim.
# Ảnh 1507 chụp cùng món trên nền trắng, cho màu thật. Với từng độ sáng, kéo sắc màu của dây và của viên ngọc về đúng ảnh 1507; độ sáng giữ nguyên.
# mon.py tự gọi. Chạy riêng để so: python hong.py <thư mục ảnh tách nền> <tệp .jpg ghi ra>
import math,sys
from PIL import Image,ImageChops,ImageDraw,ImageFilter
MAU,VANG=1507,(2124,2125,2126)
lin=lambda x:x/12.92 if x<=.04045 else ((x+.055)/1.055)**2.4
s=lambda x:min(1,12.92*x if x<=.0031308 else 1.055*x**(1/2.4)-.055) if x>0 else 0
cb=lambda x:math.copysign(abs(x)**(1/3),x)
def lab(r,g,b): # OKLab
    r,g,b=lin(r),lin(g),lin(b); l=cb(.4122214708*r+.5363325363*g+.0514459929*b);m=cb(.2119034982*r+.6806995451*g+.1073969566*b);z=cb(.0883024619*r+.2817188376*g+.6299787005*b)
    return .2104542553*l+.793617785*m-.0040720468*z,1.9779984951*l-2.428592205*m+.4505937099*z,.0259040371*l+.7827717662*m-.808675766*z
def rgb(L,a,b):
    l=(L+.3963377774*a+.2158037573*b)**3;m=(L-.1055613458*a-.0638541728*b)**3;z=(L-.0894841775*a-1.291485548*b)**3
    return s(4.0767416621*l-3.3077115913*m+.2309699292*z),s(-1.2684380046*l+2.6097574011*m-.3413193965*z),s(-.0041960863*l-.7034186147*m+1.707614701*z)
def vien(im): # tâm và bán kính viên ngọc: đoạn liền dài nhất ở nửa dưới
    k=im.getchannel('A').copy(); k.thumbnail((500,500)); p=k.load(); best=(0,0,0)
    for y in range(k.height//2,k.height):
        c=0
        for x in range(k.width):
            c=c+1 if p[x,y]>200 else 0
            if c>best[0]: best=(c,x-c//2,y)
    f=im.width/k.width; return best[0]/2*f,best[1]*f,best[2]*f
def sac(im): # sắc trung bình theo độ sáng của dây (0) và ngọc (1)
    R,cx,cy=vien(im); k=im.copy(); k.thumbnail((600,600)); f=im.width/k.width; p=k.load(); T=[{},{}]
    for y in range(k.height):
        for x in range(k.width):
            q=p[x,y]; r=math.hypot(x*f-cx,y*f-cy)/R
            if q[3]>249 and not .9<r<1.15: L,a,b=lab(*[v/255 for v in q[:3]]); t=T[r<1].setdefault(min(9,int(L*10)),[0,0,0]); t[0]+=1; t[1]+=a; t[2]+=b
    return [{i:(v[1]/v[0],v[2]/v[0]) for i,v in t.items() if v[0]>100} for t in T]
def bang(cu,moi): # bảng đổi màu của một vùng
    ti={i:[moi[i][j]/max(cu[i][j],.004) for j in (0,1)] for i in cu if i in moi}; k=sorted(ti)
    def he(L):
        x=min(max(L*10-.5,k[0]),k[-1]); a=max(i for i in k if i<=x); b=min(i for i in k if i>=x); u=(x-a)/(b-a) if b>a else 0; return [ti[a][j]*(1-u)+ti[b][j]*u for j in (0,1)]
    def doi(r,g,b):
        L,A,B=lab(r,g,b); h=he(L); return rgb(L,A*min(h[0],1.5),B*min(h[1],1.5))
    from PIL import ImageFilter as F
    return F.Color3DLUT.generate(33,doi)
def nan(im,mau):
    im=im.convert('RGBA'); cu,moi=sac(im),sac(mau.convert('RGBA')); R,cx,cy=vien(im); m=Image.new('L',im.size); ImageDraw.Draw(m).ellipse([cx-R*1.02,cy-R*1.02,cx+R*1.02,cy+R*1.02],fill=255); m=m.filter(ImageFilter.GaussianBlur(R*.03)); c=im.convert('RGB')
    out=Image.composite(c.filter(bang(cu[1],moi[1])),c.filter(bang(cu[0],moi[0])),m); out.putalpha(im.getchannel('A')); return out
if __name__=='__main__':
    import glob
    mo=lambda i:Image.open((glob.glob(f'{sys.argv[1]}/{i}.png')+glob.glob(f'{sys.argv[1]}/{i}-*.png'))[0]); ref=mo(MAU); o=Image.new('RGB',(2100,1000),'#e7d3c9')
    for n,i in enumerate((MAU,)+VANG):
        for y,a in enumerate((mo(i).convert('RGBA'),nan(mo(i),ref) if i!=MAU else mo(i).convert('RGBA'))): a=a.crop(a.getchannel('A').point(lambda v:255 if v>24 else 0).getbbox()); a.thumbnail((500,480)); o.paste(a,(n*525+10,10+y*500),a)
    o.save(sys.argv[2],quality=93)
