#version 300 es
precision highp float; precision highp int; precision highp sampler3D; precision highp sampler2DArray;
/* Phim trường ảnh bìa gian hàng: lụa, bệ đá, vòm, ngọc trai, hoa. Món hàng là ảnh tách nền thật, dựng thành tấm trong suốt nên có bóng đổ và phản chiếu. Bày gì, ở đâu, màu gì: canh.json */
uniform vec2 uRes; uniform int uFrame,uMode; uniform float uSang;
uniform sampler3D uN; uniform sampler2DArray uMon;
uniform int nB,nN,nH,nM; uniform vec4 uB[12],uBx[12],uNg[40],uHo[8],uHx[8],uMo[12],uMx[12];
uniform vec3 uRO,uTA; uniform vec4 uMay; /* tiêu cự, khẩu độ, điểm nét z, lệch ngang */
uniform vec3 uAm,uVai,uVai2,uDa,uDa2,uHoa,uHoa2,uNgoc,uDen,uTroi; uniform vec4 uVp; /* độ gồ sàn, độ gồ phông, độ bóng, tông */
uniform vec4 uKh; /* hướng đèn xyz, độ gắt */ uniform vec4 uLa; /* bóng lá: đậm, cỡ, lệch x, lệch y */
out vec4 O;
#define PI 3.14159265
uint sd; float rnd(){ sd=sd*747796405u+2891336453u; uint w=((sd>>((sd>>28u)+4u))^sd)*277803737u; w=(w>>22u)^w; return float(w)/4294967296.; }
mat2 R(float a){ float c=cos(a),s=sin(a); return mat2(c,-s,s,c); }
float ext(float d,float h,float r){ vec2 w=vec2(d+r,h+r); return min(max(w.x,w.y),0.)+length(max(w,0.))-r; }
float rect(vec2 p,vec2 b,float r){ vec2 q=abs(p)-b+r; return length(max(q,0.))+min(max(q.x,q.y),0.)-r; }
float ell(vec2 p,vec2 r){ float f=length(p/r),g=length(p/(r*r)); return f*(f-1.)/max(g,1e-4); }
float smin(float a,float b,float k){ float h=max(k-abs(a-b),0.)/k; return min(a,b)-h*h*k*.25; }
vec4 N(vec3 p){ return textureLod(uN,p/64.,0.); }
/* lụa: nếp lớn chảy chéo, nếp nhỏ men theo nếp lớn */
float song(float a){ float s=sin(a*.5); return sqrt(s*s+.012); }
float nep(vec2 q){
  q+=vec2(2.6*sin(q.y*.10+.7),2.0*sin(q.x*.08-.4)); float a=q.x*.30+q.y*.22+1.3*sin(q.y*.09+.6)+.8*sin(q.x*.11-q.y*.06+1.);
  return 1.15*song(a)+.42*song(a*2.13+1.2*sin(q.y*.13)+1.7)*(.6+.4*sin(q.x*.07+q.y*.11))+.10*sin(a*4.3-q.x*.12)-.75;
}
float vai(vec3 p){
  float e=smoothstep(7.,13.,length((p.xz-vec2(uMay.w+1.5,.5))*vec2(.62,.92)));
  float f=p.y-uVp.x*(nep(p.xz*vec2(.95,1.5)+vec2(3.,1.))+.3)*(.06+.94*e);
  if(p.y>9.&&p.z>-14.) return min(p.y-3.*uVp.x,p.z+20.)*.7;
  float w=p.z+24.-uVp.y*nep(vec2(p.x*.8+p.y*.40,p.y*.42+7.));
  return smin(f,w,10.)*.60;
}
/* bệ: loại 0 tròn, 1 khối, 2 vòm có lỗ */
float be(int i,vec3 p){
  vec4 b=uB[i],x=uBx[i]; p-=vec3(b.x,x.x,b.y); float t=x.y;
  float so=0.; if(uVp.w<1.5&&abs(p.x)<b.z+1.&&p.y<b.w+1.){ vec3 q=p+float(i)*7.; so=.06*(N(q*2.1).x-.5)+.022*smoothstep(.56,.98,N(q*vec3(1.6,3.2,1.6)+3.).y)+.018*smoothstep(.62,.95,N(q*vec3(4.,8.,4.)).z); }
  if(t<.5) return ext(length(p.xz)-b.z+so,abs(p.y-b.w*.5)-b.w*.5,.10);
  p.xz=R(x.w)*p.xz;
  if(t>4.5) return length(vec2(length(p.xy-vec2(0.,b.w))-b.z,p.z))-x.z; /* 5: vòng vàng */
  if(t>3.5) return ext(length(p.xy-vec2(0.,b.w))-b.z,abs(p.z)-x.z,.10); /* 4: đĩa vàng như trăng rằm */
  if(t<1.5) return ext(rect(p.xz,vec2(b.z,x.z),.12)+so,abs(p.y-b.w*.5)-b.w*.5,.10);
  /* vòm: b.z = nửa bề rộng ngoài, b.w = cao, x.z = nửa bề dày */
  float yc=b.w-b.z,o=p.y>yc?length(vec2(p.x,p.y-yc))-b.z:max(abs(p.x)-b.z,-p.y);
  float ri=b.z*.70,i2=p.y>yc?length(vec2(p.x,p.y-yc))-ri:max(abs(p.x)-ri,1.2-p.y); 
  if(t<2.5) return ext(max(o,-i2),abs(p.z)-x.z,.10);
  return ext(o,abs(p.z)-x.z,.10); /* 3: tấm vòm đặc làm phông */
}
/* hoa: trục +y, bán kính 1. Mỗi cánh nghiêng quanh gân giữa nên mép này đè lên mép kia. kiểu 0 = năm cánh tròn (mai, đào), 1 = cánh lụa lớn hai lớp */
vec2 canhhoa(vec3 p,float n,float xoay,float cum,float mo,float rong,float dai){
  float r=length(p.xz),a=atan(p.z,p.x)+xoay,s=2.*PI/n,k0=floor(a/s); vec2 o=vec2(9.,0.);
  for(int j=0;j<2;j++){ float k=k0+float(j),b=a-k*s; vec2 q=vec2(cos(b),sin(b))*r; if(q.x<0.) continue; float h=fract(sin(mod(k,n)*12.98+xoay*7.)*43758.5),x=q.x/dai;
    float w=rong*pow(max(x,0.),.75)*sqrt(max(1.-pow(min(x,1.),5.),0.))*(1.+.05*sin(x*9.+h*6.))+.004; float v=q.y/max(w,.05);
    float y=mo*pow(max(x,0.),1.5)*(.85+.3*h)+cum*v*v*w+.16*q.y*(.6+x)+(.045*sin(v*4.+h*6.3)+.012*sin(v*9.+h*20.))*smoothstep(.45,1.,x)*step(.45,rong)+.0016*sin(b*46.+3.*sin(x*4.+h*9.))+.0010*sin(b*97.);
    float d=max(abs(p.y-y)-.010,max(abs(q.y)-w,q.x-dai*(1.+.015*sin(v*6.+h*9.)))); if(d<o.x) o=vec2(d,x); }
  return vec2(o.x*.5,o.y);
}
vec2 hoa(vec3 p,float kieu){
  float b=length(p-vec3(0,.2,0))-1.22; if(b>.2) return vec2(b,4.); vec2 h,g;
  if(kieu>1.5){ float v=p.z/.8,y=.42*p.x*p.x+.34*v*v+.10*sin(p.x*4.+kieu*5.)*v+.05*sin(v*6.); return vec2(max(abs(p.y-y)-.016,(length(vec2(p.x+.12*v*v,v))-.92)*.8)*.55,4.+.9*clamp(.62+.4*p.x,0.,.99)); } /* 2: cánh hoa rơi */
  if(kieu<.5) h=canhhoa(p,5.,.3,.22,.20,.52,1.);
  else { h=canhhoa(p,6.,.2,.16,.42,.56,1.05); g=canhhoa(p-vec3(0,.05,0),5.,.9,.24,.62,.48,.78); if(g.x<h.x) h=g; }
  vec2 o=vec2(h.x,4.+clamp(h.y,0.,.99)*.9);
  float r=length(p.xz),a=atan(p.z,p.x),s=2.*PI/13.; if(r<.5){ float k=floor(a/s+.5); a-=k*s; vec3 q=vec3(cos(a)*r,p.y,sin(a)*r); float l=.16+.10*fract(k*.618),H=.30+.13*fract(k*.38+.2);
  float nh=min(length(q-vec3(l,H,0.))-.028,length(p-vec3(0.,.07,0.))-.075); vec3 ba=vec3(l,H,0.); nh=min(nh,length(q-ba*clamp(dot(q,ba)/dot(ba,ba),0.,1.))-.007);
  if(nh<o.x) o=vec2(nh*.8,3.); } return o;
}
vec3 toHoa(int i,vec3 p){ p-=uHo[i].xyz; p.xz=R(uHx[i].x)*p.xz; p.yz=R(uHx[i].y)*p.yz; return p/uHo[i].w; }
vec2 U(vec2 a,vec2 b){ return a.x<b.x?a:b; }
vec2 map(vec3 p){
  vec2 r=vec2(vai(p),0.);
  for(int i=0;i<nB;i++) r=U(r,vec2(be(i,p),uBx[i].y>3.5?3.4:1.));
  for(int i=0;i<nN;i++){ vec4 g=uNg[i]; r=U(r,vec2(length(p-g.xyz)-abs(g.w),g.w>0.?2.:3.)); }
  for(int i=0;i<nH;i++){ float s=uHo[i].w; if(length(p-uHo[i].xyz)-1.5*s>r.x) continue; vec2 h=hoa(toHoa(i,p),uHx[i].z); h.x*=s; r=U(r,h); }
  return r;
}
vec3 nor(vec3 p,float e){ vec3 n=vec3(0); for(int i=min(uFrame,0);i<4;i++){ vec3 k=.5773*(2.*vec3((((i+3)>>1)&1),((i>>1)&1),(i&1))-1.); n+=k*map(p+k*e).x; } return normalize(n); }
const float KC=.985;
/* bóng lá cọ hắt lên phông: hai cành, mỗi cành chín lá, nhòe theo cỡ đèn */
float la(vec3 p,vec3 l){
  if(uLa.x<=0.) return 1.; vec3 a=normalize(cross(l,vec3(0,1,0))),b=cross(a,l); vec3 w=p+l*34.; vec2 q=vec2(dot(w,a),dot(w,b))/uLa.y-uLa.zw; float d=1e3;
  for(int c=0;c<2;c++){ vec2 g=R(c==0?.55:-.35)*(q-vec2(c==0?0.:7.5,c==0?0.:-1.5)); d=min(d,max(abs(g.y-.02*g.x*g.x)-.07,abs(g.x)-6.));
    for(int i=0;i<9;i++){ float x=-5.2+float(i)*1.25,sg=(i&1)==0?1.:-1.; for(int m=0;m<2;m++){ vec2 e=g-vec2(x+.5*float(m),.02*x*x); e.y*=m==0?1.:-1.; e=R(-.95+.04*float(i))*e; d=min(d,ell(e-vec2(1.75,0.),vec2(1.75,.27+.02*sg))); } } }
  return 1.-uLa.x*smoothstep(.06,-.06,d);
}
vec3 env(vec3 d,bool k){
  vec3 K=normalize(uKh.xyz); vec3 c=mix(uTroi*.55,uTroi,smoothstep(-.2,.9,d.y));
  c+=uDen*.10*smoothstep(.45,.95,dot(d,normalize(vec3(-K.x,.35,.5)))); /* tấm hắt */
  c+=uDen*1.7*smoothstep(.72,.95,dot(d,normalize(vec3(K.x*.8,.8,.55)))); /* hộp đèn lớn phía trước */
  if(k) c+=uDen*uKh.w*.9*smoothstep(KC-.004,KC+.004,dot(d,K)); return c;
}
void basis(vec3 n,out vec3 a,out vec3 b){ a=normalize(abs(n.y)<.9?cross(n,vec3(0,1,0)):cross(n,vec3(1,0,0))); b=cross(n,a); }
vec3 cone(vec3 n,float c){ float u=rnd(),f=rnd()*2.*PI,z=mix(1.,c,u),s=sqrt(max(0.,1.-z*z)); vec3 a,b; basis(n,a,b); return normalize(a*cos(f)*s+b*sin(f)*s+n*z); }
vec3 hemi(vec3 n){ float u=rnd(),f=rnd()*2.*PI,s=sqrt(u); vec3 a,b; basis(n,a,b); return normalize(a*cos(f)*s+b*sin(f)*s+n*sqrt(1.-u)); }
vec3 bump(vec3 n,vec3 p,float k,float a){ vec3 g=N(p*k).xyz-.5; g+=.6*(N(p*k*2.3+7.).xyz-.5); return normalize(n+a*(g-n*dot(g,n))); }
void mat(float id,vec3 p,vec3 rd,inout vec3 n,out vec3 al,out float sp,out float ro,out vec3 sc){
  sp=.03; ro=.5; sc=vec3(1); float nv=clamp(1.+dot(n,rd),0.,1.);
  if(id<.5){ /* lụa */ float m=smoothstep(.0,.9,nv); al=mix(uVai,uVai2,m*.55); n=bump(n,p,7.,.030); sp=uVp.z*(.6+.4*pow(nv,2.)); ro=.46; sc=mix(uVai2,vec3(1),.05+.20*smoothstep(.0,.35,uVai2.g)); }
  else if(id<1.5){ /* đá: vân ngang, lỗ rỗ, cạnh sờn */ vec3 q=p; float v=N(vec3(q.x*.7,q.y*5.+1.6*N(q*.9).x,q.z*.7)).x,v2=N(q*3.1+5.).y,h=N(vec3(q.x*4.2,q.y*9.,q.z*4.2)+3.).z,h2=N(q*11.).w;
    al=mix(uDa,uDa2,uVp.w<1.5?clamp(v*.75+v2*.45-.25,0.,1.):.12*v2); float ro2=smoothstep(.70,.90,h*.72+h2*.30); al*=mix(vec3(1),vec3(.80,.72,.62),(abs(n.y)<.7?1.:.4)*ro2*(uVp.w<1.5?1.:.1));
    n=bump(n,p,8.,uVp.w<1.5?.11:.015); if(abs(n.y)<.7&&uVp.w<1.5) n=normalize(n+.22*ro2*vec3(0,.6,0)); sp=uVp.w<1.5?.03:.05+.4*pow(nv,4.); ro=uVp.w<1.5?.55:.10;
    if(uVp.w>1.5){ vec3 w=q*vec3(.30,.42,.30); w.x+=w.y*.8; float g=abs(N(w+.35*N(q*.5+9.).xyz).x-.5),k=N(q*.4+20.).y; al=mix(mix(al,uDa2,.75*smoothstep(.35,.75,k)),al,smoothstep(.0,.035+.05*k,g)); } }
  else if(id<2.5){ /* ngọc trai */ al=uNgoc*mix(1.,.60,pow(nv,1.3)); al*=mix(vec3(1.),vec3(1.05,.93,.96),smoothstep(.1,.7,nv)); al=mix(al,al*vec3(.95,1.,1.05),.5+.5*sin(n.y*3.+n.x*2.)); sp=.20+.35*pow(nv,3.); ro=.17; }
  else if(id<3.5){ /* vàng */ al=vec3(.40,.26,.09); sp=.80; ro=.22; sc=vec3(1.,.80,.46); n=bump(n,p,14.,.03);
    if(id>3.2){ al=vec3(1.10,.66,.17); sp=.55; ro=.28; sc=vec3(1.,.86,.52);
      for(int i=0;i<nB;i++) if(uBx[i].y>3.5&&uBx[i].y<4.5&&abs(n.z)>.6){ /* đĩa vàng chải tròn: ánh sáng xòe như mặt đồng hồ, có hai đường chỉ gần mép */
        vec2 q=p.xy-vec2(uB[i].x,uB[i].w+uBx[i].x); float r=length(q),k=r/uB[i].z; vec2 e=q/max(r,.01);
        n=normalize(n+vec3(e,0.)*((rnd()+rnd()-1.)*.95+(N(vec3(r*7.,3.,1.)).x-.5)*.10)); al*=.94+.12*N(vec3(r*16.,7.,2.)).y; float c=min(abs(k-.915),abs(k-.945)); al*=mix(.45,1.,smoothstep(.002,.006,c)); sp*=mix(.5,1.,smoothstep(.002,.006,c)); } } }
  else { /* cánh hoa */ float u=(id-4.)/.9; al=mix(uHoa2,uHoa,smoothstep(.05,.55,u)); n=bump(n,p,9.,.05); sp=.02+.06*pow(nv,3.); ro=.55; }
}
/* món hàng: tấm song song với máy ảnh, neo ở đáy. uMo = x,y đáy,z,cao; uMx = rộng, lớp ảnh, nghiêng, sáng */
bool mon(vec3 ro,vec3 rd,float far,vec3 r,vec3 u,vec3 f,out float tb,out vec4 col){
  tb=far; bool ok=false; float dn=dot(rd,f); if(abs(dn)<1e-3) return false;
  for(int i=0;i<nM;i++){ vec4 m=uMo[i],x=uMx[i]; float t=dot(m.xyz-ro,f)/dn; if(t<.02||t>=tb) continue; vec3 w=ro+rd*t-m.xyz; vec2 q=R(x.z)*vec2(dot(w,r),dot(w,u)); vec2 e=vec2(q.x/x.x+.5,q.y/m.w); if(e.x<=0.||e.x>=1.||e.y<=0.||e.y>=1.) continue;
    vec4 c=textureLod(uMon,vec3(e,x.y),0.); if(c.a>rnd()){ tb=t; col=vec4(min(c.rgb/c.a,1.),x.w); ok=true; } }
  return ok;
}
vec3 L(vec3 c){ return pow(c,vec3(2.2)); }
void main(){
  sd=uint(gl_FragCoord.x)*1973u+uint(gl_FragCoord.y)*9277u+uint(uFrame)*26699u+1u; rnd(); rnd();
  vec2 uv=(gl_FragCoord.xy+vec2(rnd()+rnd(),rnd()+rnd())*.75-.75-.5*uRes)/uRes.x;
  vec3 ro=uRO,f=normalize(uTA-ro),r=normalize(cross(f,vec3(0,1,0))),u=cross(r,f),K=normalize(uKh.xyz);
  vec3 rd=normalize(f*uMay.x+r*uv.x+u*uv.y);
  { float fd=dot(vec3(uTA.xy,uMay.z)-ro,f); vec3 fp=ro+rd*(fd/dot(rd,f)); float a=rnd()*2.*PI,q=sqrt(rnd())*uMay.y; ro+=(r*cos(a)+u*sin(a))*q; rd=normalize(fp-ro); }
  vec3 T=vec3(1),C=vec3(0),pend=vec3(0),nro=ro,nrd=rd; bool sh=false,spec=true; int bn=0;
  for(int it=min(uFrame,0);it<9;it++){
    float t=0.,far=sh?70.:170.; vec2 h=vec2(0); bool hit=false;
    bool het=true; for(int i=min(uFrame,0);i<280;i++){ vec3 q=ro+rd*t; h=map(q); if(h.x<.0012+t*.00003){hit=true;het=false;break;} t+=h.x; if(t>far||(q.y>46.&&rd.y>0.)){het=false;break;} }
    if(het&&!sh&&h.x<.25) hit=true; /* tia lướt sát mép nếp lụa hết bước trước khi chạm: coi như đã chạm, không thì lộ nền xám */
    float tb; vec4 mc; if(mon(ro,rd,hit?t:far,r,u,f,tb,mc)){
      if(sh){ ro=nro; rd=nrd; sh=false; if(bn>3) break; continue; }
      vec3 l=L(mc.rgb)*uAm; if(uMode==1){ C=vec3(.5,.9,.5); break; } if(uMode==2){ C=l; break; } C+=T*l*mc.w/uSang*(bn==0?1.:.75); break; }
    if(sh){ if(!hit) C+=pend; ro=nro; rd=nrd; sh=false; if(bn>3) break; continue; }
    if(!hit){ C+=T*env(rd,spec); break; }
    vec3 p=ro+rd*t,n=nor(p,h.y>3.9?.004:h.y>.5&&h.y<1.5?.03:.008),g=n,al,sc; float sp,rg; if(dot(n,rd)>0.) n=g=-n;
    mat(h.y,p,rd,n,al,sp,rg,sc); if(dot(n,rd)>-.02) n=g;
    if(uMode==1){ C=n*.5+.5; break; } if(uMode==2){ C=al; break; }
    bn++; float F=sp+(1.-sp)*.25*pow(clamp(1.+dot(n,rd),0.,1.),5.),ps=clamp(max(F,.25),0.,.8);
    vec3 o=p+g*.006; if(h.y>3.9) F*=.6;
    if(rnd()<ps){ vec3 d=reflect(rd,n); d=normalize(d+rg*rg*1.6*(cone(d,-1.))*pow(rnd(),.5)); if(dot(d,g)<=0.) d=reflect(d,g); T*=sc*F/ps; ro=o; rd=d; spec=h.y>.5&&h.y<3.9; }
    else { T*=al*(1.-F)/(1.-ps); vec3 l=cone(K,KC); float c=dot(n,l); nro=o; nrd=hemi(n); if(dot(nrd,g)<=0.) nrd=reflect(nrd,g); spec=false;
      if(h.y>3.9&&rnd()<.42){ nrd=reflect(nrd,g); nro=p-g*.14; } /* cánh hoa mỏng, ánh sáng xuyên qua */
      if(h.y>3.9){ if(c<0.){ c=-c*.75; o=p-g*.14; } else c=mix(c,1.,.15); }
      float m=c>0.&&(h.y>3.9||dot(g,l)>0.)?la(p,l):0.;
      if(m>0.){ pend=T*uDen*uKh.w*c*m*2.*(1.-KC); ro=o; rd=l; sh=true; } else { ro=nro; rd=nrd; if(bn>3) break; } }
    if(!sh&&bn>4) break;
  }
  C=min(C,vec3(10.)); if(any(isnan(C))||any(isinf(C))) C=vec3(0); O=vec4(C,1);
}
