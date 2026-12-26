#version 300 es
precision highp float; precision highp int; precision highp sampler3D;
uniform vec2 uRes; uniform int uFrame; uniform int uMode;
uniform sampler3D uN; uniform sampler2D uFront,uRib,uStk,uC1,uC2,uG1,uG2,uVom; uniform int uDong; uniform float uSang; /* uDong: 0 = giấy và thẻ GRA, 1 = chỉ thẻ GRA, 2 = không có GRA */
out vec4 O;
#define PI 3.14159265
uint sd; float rnd(){ sd=sd*747796405u+2891336453u; uint w=((sd>>((sd>>28u)+4u))^sd)*277803737u; w=(w>>22u)^w; return float(w)/4294967296.; }
mat2 R(float a){ float c=cos(a),s=sin(a); return mat2(c,-s,s,c); }
float box(vec3 p,vec3 b,float r){ vec3 q=abs(p)-b+r; return length(max(q,0.))+min(max(q.x,max(q.y,q.z)),0.)-r; }
float rect(vec2 p,vec2 b,float r){ vec2 q=abs(p)-b+r; return length(max(q,0.))+min(max(q.x,q.y),0.)-r; }
float ext(float d,float h,float r){ vec2 w=vec2(d+r,h+r); return min(max(w.x,w.y),0.)+length(max(w,0.))-r; }
float smin(float a,float b,float k){ float h=max(k-abs(a-b),0.)/k; return min(a,b)-h*h*k*.25; }
float ell(vec2 p,vec2 r){ float f=length(p/r),g=length(p/(r*r)); return f*(f-1.)/max(g,1e-4); }
/* vị trí từng món (cm). Đổi số nào ở đây thì chạy va.py: hai món đâm vào nhau là lỗi */
vec3 toFelt(vec3 p){ p-=vec3(-25.2,0,-10.2); p.xz=R(-.30)*p.xz; return p; }
vec3 toRed(vec3 p){ p-=vec3(-24.5,0,15.2); p.xz=R(.36)*p.xz; return p; }
vec3 toLong(vec3 p){ p-=vec3(-21.5,0,26.2); p.xz=R(-.20)*p.xz; return p; }
vec3 toSq(vec3 p){ p-=vec3(-11.5,0,26.4); p.xz=R(.16)*p.xz; return p; }
vec3 toGift(vec3 p){ p-=vec3(-12.5,0,15.2); p.xz=R(.34)*p.xz; return p; }
const vec3 LONG=vec3(5.1,4.6,3.6), SQ=vec3(3.6,4.2,3.6);
float zf(float y){ return mix(4.1,3.2,clamp(y/18.,0.,1.)); }
float handle(vec3 p,float top,float lean){
  float ax=abs(p.x),y=p.y,s=smoothstep(16.6,20.2,y);
  float xl=5.7-1.2*smoothstep(17.,top,y), u=y>top?length(vec2(ax,y-top))-4.5:ax-xl;
  float zc=y<18.?zf(y)+.27:zf(18.)+.27+(1.-exp(-(y-18.)*.35))*.35-lean*(y-18.);
  vec2 h=mix(vec2(1.72,.13),vec2(.66,.60),s); float r=mix(.09,.58,s);
  vec2 q=abs(vec2(u,p.z-zc))-h+r; float d=length(max(q,0.))+min(max(q.x,q.y),0.)-r;
  return max(d,12.3-y)*.86;
}
float felt(vec3 p){
  float b=box(p-vec3(0,15.8,0),vec3(11.8,16.4,6.),0.); if(b>1.5) return b;
  float y=p.y,az=abs(p.z),ax=abs(p.x),t=clamp(y/18.,0.,1.),z0=zf(y)+.16*sin(t*PI)*cos(clamp(p.x/11.,-1.,1.)*PI*.5);
  float d=box(vec3(p.x,y-9.,az-z0),vec3(11.,9.,.15),.07);
  float xg=10.35-(.35+1.9*t*t)*(1.-clamp(az/z0,0.,1.));
  d=min(d,max(max(abs(ax-xg)-.13,az-z0),max(y-17.95,.05-y))*.8);
  d=min(d,box(p-vec3(0,.35,0),vec3(10.4,.16,4.),.05));
  vec2 a=vec2(zf(12.3)+.28,12.3),e=vec2(zf(18.)+.28,18.)-a,q=vec2(p.z,y)-a; float k=length(q-e*clamp(dot(q,e)/dot(e,e),0.,1.));
  if(y>18.) k=min(k,abs(ell(vec2(p.z,y-18.),vec2(zf(18.)+.28,1.5))));
  d=min(d,ext(ax-1.72,k-.13,.06));
  d=min(d,min(handle(p,26.2,.03),handle(vec3(p.x+.5,y+.4,-p.z),25.8,-.05)));
  return d*.92;
}
float rz(float y){ return mix(2.95,2.55,clamp(y/10.6,0.,1.)); }
vec3 ropeQ(vec3 p,float lean,out float s){
  float ax=abs(p.x),y=p.y,u; if(y>13.1){ vec2 q=vec2(ax,y-13.1); u=length(q)-2.45; s=13.1+atan(q.y,q.x)*2.45; } else { u=ax-(2.95-.5*smoothstep(9.,13.1,y)); s=y; }
  float zc=rz(y)-.35+.68*smoothstep(8.85,9.45,y)-lean*max(y-9.5,0.); return vec3(u,p.z-zc,max(8.9-y,0.));
}
float rope(vec3 p,float lean){
  float s; vec3 q=ropeQ(p,lean,s); float l=length(q); if(l>.7) return l-.36;
  float f=atan(q.y,q.x)*3.,b=max(sin(f+s*8.5),sin(f-s*8.5+1.57)); return max((l-.265-.03*b)*.7,rz(p.y)-.02-p.z);
}
float red(vec3 p){
  float b=box(p-vec3(0,8.,0),vec3(5.9,8.2,3.9),0.); if(b>1.) return b;
  float y=p.y,az=abs(p.z),ax=abs(p.x),z0=rz(y);
  float d=box(vec3(p.x,y-5.3,az-z0),vec3(5.5,5.3,.045),.02);
  float xg=5.46-1.15*smoothstep(1.5,10.6,y)*(1.-clamp(az/z0,0.,1.));
  d=min(d,max(max(abs(ax-xg)-.045,az-z0),max(y-10.58,.02-y))*.8);
  d=min(d,box(p-vec3(0,.1,0),vec3(5.4,.06,2.9),.02));
  return d*.95;
}
float vel(vec3 p,vec3 b,float r){
  float g=box(p-vec3(0,b.y*.5,0),vec3(b.x+.15,b.y*.5+.3,b.z+.15),.3); if(g>1.) return g;
  float H=b.y,d=rect(p.xz,b.xz,r),y=p.y;
  float a=ext(d+.09,abs(y-(H-.3)*.5)-(H-.3)*.5,.06); float sm=(y-H*.54)/.10; a+=.05*exp(-sm*sm);
  float t=length(vec2(d+.23,y-H+.27))-.27, m=length(vec2(d+.16,y-.2))-.18;
  vec2 w0=clamp(p.xz/(b.xz-.6),-1.,1.); float dm=.24*(1.-w0.x*w0.x)*(1.-w0.y*w0.y), c=ext(d+.60,y-H-.01-dm,.24);
  return min(smin(min(a,m),t,.06),c)*.9;
}
/* hộp quà đỏ và nơ: trả về khoảng cách và chất liệu */
const vec2 KN=vec2(.7,.9);
vec3 bowQ(vec3 p,float a){ p-=vec3(KN.x,3.6,KN.y); p.xz=R(a)*p.xz; return p; }
vec3 loopQ(vec3 p,float a,float k){ p=bowQ(p,a); p.y-=.12; p.yz=R(k)*p.yz; return p; }
float loopD(vec3 p,float a,float k){ p=loopQ(p,a,k); float hw=mix(.17,.50,smoothstep(-.1,1.15,p.x)); vec2 q=p.xy-vec2(1.46,.60); q=R(.10)*q; return max(abs(ell(q,vec2(1.48,.52)))-.028,abs(p.z)-hw)*.75; }
float tailD(vec3 p,float a,float l){ p=bowQ(p,a); float hw=mix(.2,.47,smoothstep(0.,1.2,p.x)),v=.04+.42*sin(clamp(p.x/l,0.,1.)*PI)*(1.-.35*p.x/l); return max(max(abs(p.y-v)-.028,abs(p.z)-hw),max(p.x-l+.42*(1.-abs(p.z)/.47),-p.x))*.72; }
vec2 gift(vec3 p){
  float b=box(p-vec3(0,2.7,0),vec3(4.1,2.75,4.2),0.); if(b>1.) return vec2(b,6.);
  float d=min(box(p-vec3(0,2.6,0),vec3(3.8,.9,3.9),.05),box(p-vec3(0,.95,0),vec3(3.7,.95,3.8),.05));
  float c=max(box(p-vec3(0,1.76,0),vec3(3.835,1.775,3.935),.06),min(abs(p.z-KN.y),abs(p.x-KN.x))-.475);
  c=min(c,min(loopD(p,PI-.18,-.72),loopD(p,.18,.72))); c=min(c,min(tailD(p,4.05,3.3),tailD(p,5.45,3.2)));
  vec3 q=p-vec3(KN.x,3.98,KN.y); c=min(c,(length(q/vec3(.46,.36,.42))-1.)*.3);
  return c<d?vec2(c,7.):vec2(d,6.);
}
/* thẻ, giấy: đứng trên sàn, ngả ra sau, tựa vào món đằng sau */
vec3 the(vec3 p,vec3 o,float xoay,float nga,float cao){ p-=o; p.xz=R(xoay)*p.xz; p.yz=R(-nga)*p.yz; return p-vec3(0,cao+.02,0); }
const vec2 H1=vec2(4.3,5.67),H2=vec2(5.4,3.32),HG=vec2(5.0,7.05),HT=vec2(5.6,3.52);
vec3 toC1(vec3 p){ return the(p,vec3(-10.9,0,4.6),.12,.22,H1.y); }
vec3 toC2(vec3 p){ return the(p,vec3(-1.0,0,32.0),.08,.34,H2.y); }
vec3 toG1(vec3 p){ return the(p,vec3(18.0,0,28.4),.14,.36,HG.y); }
vec3 toG2(vec3 p){ return the(p,uDong==1?vec3(12.0,0,31.6):vec3(11.0,0,31.6),uDong==1?.10:-.10,.34,HT.y); }
/* khung vòm có hộp thật: một tấm trong suốt song song với máy ảnh, chân chạm sàn. Tính bằng đơn vị của ảnh 1200 */
const vec4 VOM=vec4(536,166,640,779.5); const float VZ=25.;
const vec3 TA=vec3(-1.2,8.,0.),RO=TA+vec3(8.5,73.1,121.4);
float fold(vec2 q){ float a=q.x*.235+q.y*.15+1.3*sin(q.y*.085+.6)+.8*sin(q.x*.09-q.y*.05+1.); return .85*sin(a)+.30*sin(a*2.1+q.y*.07+1.7)+.07*sin(a*4.3-q.x*.11); }
float back(vec3 p){
  if(p.y>3.&&p.z>-11.) return min(p.y-1.5,p.z+15.5)*.8;
  float w=p.z+19.-1.5*fold(vec2(p.x+p.y*.25,p.y))*smoothstep(-2.,14.,p.y);
  float far=smoothstep(26.,40.,length((p.xz-vec2(-14.,14.))*.92));
  float f=p.y-.55*far*(fold(vec2(p.z*1.1+4.,p.x*.8))+.55); return smin(w,f,9.)*.8;
}
vec2 U(vec2 a,vec2 b){ return a.x<b.x?a:b; }
vec2 map(vec3 p){
  vec2 r=vec2(back(p),0.);
  r=U(r,vec2(felt(toFelt(p)),1.));
  vec3 q=toRed(p); r=U(r,vec2(red(q),4.));
  float g=box(q-vec3(0,12.2,0),vec3(3.4,3.7,3.9),0.); r=U(r,vec2(g>1.?g:min(rope(q,.03),rope(vec3(q.x+.2,q.y+.3,-q.z),-.05)),5.));
  float v=min(vel(toLong(p),LONG,1.05),vel(toSq(p),SQ,1.)); r=U(r,vec2(v,2.));
  r=U(r,gift(toGift(p)));
  r=U(r,vec2(box(toC1(p),vec3(H1,.03),.012),8.)); r=U(r,vec2(box(toC2(p),vec3(H2,.03),.012),9.));
  if(uDong==0) r=U(r,vec2(box(toG1(p),vec3(HG,.02),.01),10.)); if(uDong<2){ vec3 q=toG2(p); r=U(r,vec2(ext(rect(q.xy,HT,.42),abs(q.z)-.035,.02),11.)); }
  return r;
}
vec3 nor(vec3 p,float e){ vec3 n=vec3(0); for(int i=min(uFrame,0);i<4;i++){ vec3 k=.5773*(2.*vec3((((i+3)>>1)&1),((i>>1)&1),(i&1))-1.); n+=k*map(p+k*e).x; } return normalize(n); }
/* ánh sáng: đèn mềm lớn bên trái phía trước, tấm hắt bên phải, trần sáng dịu */
const vec3 KEY=normalize(vec3(-.62,.74,.50)); const float KC=.945; const vec3 KL=vec3(1.,.96,.90)*17.;
vec3 env(vec3 d,bool k){
  vec3 c=mix(vec3(.50,.47,.44),vec3(.98,.97,.96),smoothstep(-.1,.9,d.y))*.56;
  c+=vec3(1.,.93,.86)*.85*smoothstep(.55,.95,dot(d,normalize(vec3(.88,.28,.42))));
  c+=vec3(.95,.97,1.)*.9*smoothstep(.75,.97,dot(d,normalize(vec3(-.1,.55,.83))));
  if(k) c+=KL*smoothstep(KC-.01,KC+.01,dot(d,KEY)); return c;
}
void basis(vec3 n,out vec3 a,out vec3 b){ a=normalize(abs(n.y)<.9?cross(n,vec3(0,1,0)):cross(n,vec3(1,0,0))); b=cross(n,a); }
vec3 cone(vec3 n,float c){ float u=rnd(),f=rnd()*2.*PI,z=mix(1.,c,u),s=sqrt(max(0.,1.-z*z)); vec3 a,b; basis(n,a,b); return normalize(a*cos(f)*s+b*sin(f)*s+n*z); }
vec3 hemi(vec3 n){ float u=rnd(),f=rnd()*2.*PI,s=sqrt(u); vec3 a,b; basis(n,a,b); return normalize(a*cos(f)*s+b*sin(f)*s+n*sqrt(1.-u)); }
vec4 N(vec3 p){ return textureLod(uN,p/64.,0.); }
vec3 L(vec3 c){ return pow(c,vec3(2.2)); }
vec3 bump(vec3 n,vec3 p,float k,float a){ vec4 c=N(p*k); vec3 g=vec3(c.x,c.y,c.z)-.5; vec4 e=N(p*k*2.3+7.); g+=.6*(e.xyz-.5); return normalize(n+a*(g-n*dot(g,n))); }
void mat(float id,vec3 p,vec3 rd,inout vec3 n,out vec3 al,out float sp,out float ro,out vec3 sc){
  sp=.03; ro=.5; sc=vec3(1); al=vec3(.5); float nv=clamp(1.+dot(n,rd),0.,1.);
  if(id<.5){ al=L(vec3(.965,.944,.919)); n=bump(n,p,9.,.035); sp=.10+.35*pow(nv,3.); ro=.33; sc=vec3(1.,.985,.95); }
  else if(id<1.5){ vec3 q=toFelt(p); al=L(vec3(.848,.778,.712)); vec4 a=N(q*vec3(7.,7.,7.)),b=N(q*17.+3.),c=N(q*.8);
    al*=.88+.08*a.w+.17*b.w+.05*c.x; vec3 n0=n; n=bump(n,q,10.,.30); sp=0.; al=mix(al,al*1.18+.03,pow(nv,3.));
    vec3 ln=n0; ln.xz=R(-.30)*ln.xz; if(ln.z>.6&&q.y<18.&&q.y>0.){ vec2 uv=vec2(q.x/22.+.5,q.y/18.),e=vec2(1.2/2816.,0); vec4 t=textureLod(uFront,uv,0.);
      vec2 g=vec2(textureLod(uFront,uv+e.xy,0.).b-textureLod(uFront,uv-e.xy,0.).b,textureLod(uFront,uv+e.yx*1.22,0.).b-textureLod(uFront,uv-e.yx*1.22,0.).b);
      vec3 m=normalize(vec3(-g*5.,1.)); vec3 th=normalize(vec3(-g*7.,1.)); bool gold=t.g>.5;
      if(gold){ float s=q.y*66.+q.x*18.; th=normalize(th+vec3(.05*cos(s),.24*cos(s),0.)+.26*(N(q*vec3(20.,34.,20.)).xyz-.5)); m=th; al=L(vec3(.63,.485,.265)); sp=.55; ro=.42; sc=L(vec3(.90,.72,.44)); }
      else { al*=mix(1.,.50,t.a); al*=mix(vec3(1),vec3(.42,.36,.30),t.r*.85); m=normalize(m+(n-n0)*.8); }
      m.xz=R(.30)*m.xz; n=normalize(m); } }
  else if(id<2.5){ vec3 q=p; vec4 c=N(p*.55+11.),b=N(p*15.); al=L(vec3(.880,.800,.738)); float e=pow(nv,2.2); al*=.80+.26*c.x+.16*b.w; float k=(p.y-.54*(p.x<-16.?LONG.y:SQ.y))/.04; al*=1.-.62*exp(-k*k); al=mix(al,min(al*1.38+.05,vec3(.93)),e); n=bump(n,p,13.,.16); sp=0.; }
  else if(id<4.5){ vec3 q=toRed(p); al=L(vec3(.70,.075,.115)); vec4 b=N(q*12.); al*=.95+.10*b.w; vec3 ln=n; ln.xz=R(.36)*ln.xz; n=bump(n,q,14.,.05); sp=.035+.5*pow(nv,5.); ro=.42;
    vec2 u=(q.xy-vec2(0,5.45))/1.95; if(ln.z>.8&&q.z>0.&&dot(u,u)<1.){ float e=length(u); al=min(L(textureLod(uStk,u*.5+.5,0.).rgb*vec3(1.03,1.02,.985)),vec3(.95)); if(e>.985) al*=.7; n=normalize(mix(n,p-p+vec3(sin(-.36+.72),0.,cos(.36)),.0)); sp=.05; ro=.25; } }
  else if(id<5.5){ al=L(vec3(.80,.10,.12)); n=bump(n,p,20.,.25); sp=.03; ro=.5; }
  else if(id<6.5){ vec3 q=toGift(p); float w=sin((q.x+q.z*.9+q.y)*44.+2.2*N(q*9.).x*4.)*.5+.5; vec4 c=N(q*3.),b=N(q*18.); float k=smoothstep(.2,.85,w*.45+.5*b.x+.30*(c.y-.5));
    al=mix(L(vec3(.62,.085,.20)),L(vec3(.80,.24,.36)),k); n=bump(n,q,16.,.16); sp=.10; ro=.34; sc=vec3(1.,.82,.86); }
  else if(id<7.5){ vec3 q=toGift(p); float s,w; vec3 e; float best=1e9; float ds; bool in1=false;
    ds=abs(loopD(q,PI-.18,-.72)); if(ds<best){best=ds;e=loopQ(q,PI-.18,-.72);in1=ell(R(.10)*(e.xy-vec2(1.46,.60)),vec2(1.48,.52))<0.;s=atan(e.y-.60,e.x-1.46)*1.1+3.;w=e.z;}
    ds=abs(loopD(q,.18,.72)); if(ds<best){best=ds;e=loopQ(q,.18,.72);in1=ell(R(.10)*(e.xy-vec2(1.46,.60)),vec2(1.48,.52))<0.;s=atan(e.y-.60,e.x-1.46)*1.1+7.;w=e.z;}
    ds=abs(tailD(q,4.05,3.3)); if(ds<best){best=ds;e=bowQ(q,4.05);s=e.x+.3;w=-e.z;in1=false;}
    ds=abs(tailD(q,5.45,3.2)); if(ds<best){best=ds;e=bowQ(q,5.45);s=e.x+4.1;w=-e.z;in1=false;}
    if(best>.012){ in1=false; if(abs(q.z-KN.y)<.476&&(abs(q.x-KN.x)>.476||abs(q.z)>3.9)){ s=q.x+(abs(q.x)>3.8?sign(q.x)*(3.5-q.y):0.); w=KN.y-q.z; } else { s=q.z+(abs(q.z)>3.9?sign(q.z)*(3.5-q.y):0.); w=q.x-KN.x; }
      vec3 k=(q-vec3(KN.x,3.98,KN.y))/vec3(.46,.36,.42); if(dot(k,k)<1.12&&q.y>3.62){ w=9.; } }
    al=L(vec3(.50,.045,.135)); if(in1) al*=.8; float t=w>5.||in1?0.:textureLod(uRib,vec2(s/9.,w/.95+.5),0.).r; al=mix(al,vec3(.86,.82,.80),t); n=bump(n,q,22.,.07); n=normalize(n+vec3(0,.04*sin((s+w)*60.),0)); sp=.10+.3*pow(nv,4.); ro=.32; sc=vec3(1.,.86,.88); }
  else if(id<8.5){ vec3 q=toC1(p); al=vec3(.88,.86,.82); if(q.z>0.) al=L(textureLod(uC1,q.xy/H1*.5+.5,0.).rgb)*1.12; al=min(al,vec3(.95)); sp=.04; ro=.3; }
  else if(id<9.5){ vec3 q=toC2(p); al=vec3(.88,.86,.82); if(q.z>0.) al=L(textureLod(uC2,q.xy/H2*.5+.5,0.).rgb)*1.12; al=min(al,vec3(.95)); sp=.04; ro=.3; }
  else if(id<10.5){ vec3 q=toG1(p); al=vec3(.9); if(q.z>0.) al=L(textureLod(uG1,q.xy/HG*.5+.5,0.).rgb)*.93; al=min(al,vec3(.93)); sp=.02; ro=.45; }
  else { vec3 q=toG2(p); al=vec3(.02); if(q.z>0.) al=L(textureLod(uG2,q.xy/HT*.5+.5,0.).rgb)*1.05; sp=.045; ro=.12; }
}
void main(){
  sd=uint(gl_FragCoord.x)*1973u+uint(gl_FragCoord.y)*9277u+uint(uFrame)*26699u+1u; rnd(); rnd();
  vec2 uv=(gl_FragCoord.xy+vec2(rnd()+rnd(),rnd()+rnd())*.75-.75-.5*uRes)/uRes.x;
  vec3 ro=RO,f=normalize(TA-ro),r=normalize(cross(f,vec3(0,1,0))),u=cross(r,f);
  vec3 rd=normalize(f*1.98+r*uv.x+u*uv.y);
  { float fd=dot(vec3(0,8.,5.)-ro,f); vec3 fp=ro+rd*(fd/dot(rd,f)); float a=rnd()*2.*PI,q=sqrt(rnd())*.34; ro+=(r*cos(a)+u*sin(a))*q; rd=normalize(fp-ro); }
  vec3 T=vec3(1),C=vec3(0),pend=vec3(0),nro=ro,nrd=rd; bool sh=false,spec=true; int bn=0;
  for(int it=min(uFrame,0);it<9;it++){
    float t=it==0?70.:.0,far=sh?90.:230.; vec2 h=vec2(0); bool hit=false;
    for(int i=min(uFrame,0);i<220;i++){ vec3 q=ro+rd*t; h=map(q); if(h.x<.0012+t*.000012){hit=true;break;} t+=h.x; if(t>far||(q.y>40.&&rd.y>0.)) break; }
    { float D=dot(vec3(0,0,VZ)-RO,f),b=(D-dot(ro-RO,f))/dot(rd,f); /* tấm khung vòm */
      if(b>.05&&b<(hit?t:far)){ vec3 w=ro+rd*b-RO; vec2 s=vec2(dot(w,r),-dot(w,u))/D*1.98*1200.+600.; vec2 e=(s-VOM.xy)/VOM.zw;
        if(e.x>0.&&e.x<1.&&e.y>0.&&e.y<1.){ vec4 c=textureLod(uVom,vec2(e.x,1.-e.y),0.); if(c.a>rnd()){
          if(sh){ ro=nro; rd=nrd; sh=false; if(bn>3) break; continue; }
          vec3 l=L(c.rgb); if(uMode==1){ C=vec3(.5,.9,.5); break; } if(uMode==2){ C=l; break; } C+=T*l/uSang*(bn==0?1.:.8); break; } } } }
    if(sh){ if(!hit) C+=pend; ro=nro; rd=nrd; sh=false; if(bn>3) break; continue; }
    if(!hit){ C+=T*env(rd,spec); break; }
    vec3 p=ro+rd*t,n=nor(p,h.y>4.5&&h.y<5.5?.012:.006),g=n,al,sc; float sp,rg; if(dot(n,rd)>0.) n=g=-n;
    mat(h.y,p,rd,n,al,sp,rg,sc); if(dot(n,rd)>-.02) n=g;
    if(uMode==1){ C=n*.5+.5; break; } if(uMode==2){ C=al; break; }
    bn++; float F=sp+(1.-sp)*.25*pow(clamp(1.+dot(n,rd),0.,1.),5.)*step(.001,sp),ps=sp>0.?clamp(max(F,.25),0.,.75):0.;
    vec3 o=p+g*.006;
    if(rnd()<ps){ vec3 d=reflect(rd,n); d=normalize(d+rg*rg*1.6*(cone(d,-1.))*pow(rnd(),.5)); if(dot(d,g)<=0.) d=reflect(d,g); T*=sc*F/ps; ro=o; rd=d; spec=true; }
    else { T*=al*(1.-F)/(1.-ps); vec3 l=cone(KEY,KC); float c=dot(n,l); nro=o; nrd=hemi(n); if(dot(nrd,g)<=0.) nrd=reflect(nrd,g); spec=false;
      if(c>0.&&dot(g,l)>0.){ pend=T*KL*c*2.*(1.-KC); ro=o; rd=l; sh=true; } else { ro=nro; rd=nrd; if(bn>3) break; } }
    if(!sh&&bn>4) break;
  }
  C=min(C,vec3(12.)); if(any(isnan(C))||any(isinf(C))) C=vec3(0); O=vec4(C,1);
}
