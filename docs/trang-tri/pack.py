# Gom vị trí chữ, ảnh, biểu tượng + tên mẫu → assets/frames/frames.json. Chạy: python pack.py <thư mục assets/frames>
import json,subprocess,sys
from datetime import datetime,timedelta,timezone
j=json.load(open('exp/slots.json',encoding='utf8'))['out']
SIZE={'cover':(1200,1200),'photo':(1200,1200),'trio':(1200,1200),'shop':(1200,518),'wide':(1200,600)}
META={
 'vong':['Vòng Ngọc','Quanh năm, mẫu riêng của thương hiệu','Chiếc vòng và viên ngọc của logo ôm lấy món trang sức, nền giấy sáng, nhiều khoảng trống.',['Tôn vinh nét đẹp','nguyên bản','Ngọc trai biển, đá quý, bạc S925']],
 'lua':['Lụa Ngà','Quanh năm, 8/3, 20/10','Tà lụa ngà và viền vàng, ba cam kết xếp dọc bên phải ảnh.',['Tinh hoa ngọc trai','nghệ thuật chế tác','Ngọc trai biển, đá quý, bạc S925']],
 'dem':['Đêm Ngọc','Ngày đôi 9.9–12.12, Noel, năm mới','Nền xanh đêm, khung vòm viền vàng, cam kết nằm ngang phía dưới.',['Lấp lánh đêm hội','trao gửi yêu thương','Nhẫn, bông tai, mặt dây Moissanite']],
 'xuan':['Xuân Son','Tết, Valentine','Nền đỏ Garnet, mai vàng ở góc, khung vòm.',['Lộc xuân trao tay','ngọc sáng cả năm','Trang sức Garnet thiên nhiên, bạc S925']],
 'trang':['Nền Trắng','Quanh năm, khi cần thấy rõ sản phẩm nhất','Trang trắng, logo phía trên, món hàng to và rõ, chữ đen. Ảnh sản phẩm nền trắng được đặt trọn và liền với trang.',['Sáng trong','từng đường nét','Ngọc trai biển, đá quý, bạc S925']],
}
r=lambda v:(int(v) if float(v).is_integer() else round(v,2)) if isinstance(v,(int,float)) else v
out={'v':2,'styles':{}}
# Vẽ lại tấm nào thì tăng v của tấm đó, ghi ngày giờ vẽ (at) và một câu nói đã đổi gì (note). Trang Trang trí → Cập nhật mẫu dựa vào đây để tìm bài còn đăng bản cũ.
at=lambda *d:int(datetime(*d,tzinfo=timezone(timedelta(hours=7))).timestamp())
for s,(name,when,about,banner) in META.items():
    kinds={}
    for k,(w,h) in SIZE.items():
        o=j[s][k]
        kinds[k]={'w':w,'h':h,'photos':[{a:r(b) for a,b in p.items()} for p in o['photos']],'texts':[{a:r(b) for a,b in t.items()} for t in o['texts']],'icons':[{a:r(b) for a,b in i.items() if a!='c'} for i in o['icons']]}
    if s=='trang':
        for k in kinds: kinds[k]['white']=1 # ảnh nền trắng: đặt trọn, không cắt
    if s=='vong':
        for k in ('cover','trio','shop','wide'): kinds[k].update(v=2,at=at(2026,12,26,0,10)) # ô tròn: từ 0.39.0 món hàng nằm trọn trong vòng, không mất góc
        kinds['cover']['note']='Món hàng nằm trọn trong vòng tròn, không mất góc. Ảnh ghép của mẫu này cũng vậy.'
    if s=='lua': kinds['cover']['photos'][0]['safe']=[15,170,880,955] # chỗ logo và cột cam kết không che: trái, trên, rộng, cao trong ô ảnh; chỉ dùng cho ảnh đặt trọn
    out['styles'][s]={'name':name,'when':when,'about':about,'banner':banner,'kinds':kinds}
# Nền Trắng Tách Nền: đúng khung của Nền Trắng, chỉ khác là dùng ảnh đã tách nền.
out['styles']['tach']={'name':'Nền Trắng Tách Nền','when':'Quanh năm, ảnh sạch như chụp trong studio','about':'Cùng bố cục với Nền Trắng nhưng dùng ảnh đã tách nền: món hàng nằm trên nền trắng trơn, không còn cảnh chụp. Ảnh người mẫu và ảnh có chữ giữ nguyên nền.','banner':['Tinh khôi','từng chi tiết','Ngọc trai biển, đá quý, bạc S925'],'like':'trang','cut':1}
# Bộ 9 Ảnh: mỗi ảnh một việc, ảnh nền trắng đặt trọn. close dùng chung khung với view; ảnh bìa shop và banner dùng của Nền Trắng.
kinds={}
for k,o in j['chin'].items():
    kinds[k]={'w':1200,'h':1200,'photos':[{a:r(b) for a,b in p.items()} for p in o['photos']],'texts':[{a:r(b) for a,b in t.items()} for t in o['texts']],'icons':[{a:r(b) for a,b in i.items() if a!='c'} for i in o['icons']],'white':1}
kinds['close']={**kinds['view'],'file':'chin/view'}
kinds['gift'].update(v=5,at=at(2026,12,26,14,0),note='Hộp, giỏ, thẻ và giấy xếp lại cho rõ. Từ 0.41.0, ảnh của đá quý và ngọc trai không còn thẻ GRA. Từ 0.41.1, ảnh ghi rõ phiếu kiểm định DOJILAB do khách trả phí.')
kinds['care'].update(v=4,at=at(2026,12,26,17,0),note='Moissanite có giấy và thẻ GRA trong ảnh, đá quý và ngọc trai có phiếu kiểm định DOJILAB theo yêu cầu. Ảnh ghi rõ hai loại khác nhau ở đâu. Từ 0.41.1, ảnh của đá quý và ngọc trai ghi thêm phí làm phiếu do khách trả.')
# Gói quà và bảo hành có bản riêng theo dòng hàng: Moissanite có giấy và thẻ GRA (moi), đá quý và ngọc trai có phiếu kiểm định DOJILAB theo yêu cầu (the).
for k in ('gift','care'):
    b={m:{'file':f'chin/{k}-{m}',**({'photos':kinds[f'{k}-{m}']['photos']} if kinds[f'{k}-{m}']['photos']!=kinds[k]['photos'] else {})} for m in ('moi','the','pha')}
    for m in b:
        assert all(kinds[f'{k}-{m}'][x]==kinds[k][x] for x in ('texts','icons')); del kinds[f'{k}-{m}']
    b['the'].update(v={'gift':7,'care':5}[k],at=at(2026,12,26,17,10)) # chỉ bản này vẽ lại, bản Moissanite và bạc trơn không phải làm lại
    kinds[k]['for']={'moi':b['moi'],'da':b['the'],'ngoc':b['the'],'pha':b['pha']}
# Độ dài dây: bán thêm dây 50 cm thì có bản vẽ ba độ dài.
assert kinds['chain-50']==kinds['chain']; del kinds['chain-50']
kinds['chain'].update(note='Bài bán thêm dây 50 cm có hình đủ ba độ dài 42, 45 và 50 cm.')
kinds['chain']['for']={'50':{'file':'chin/chain-50','v':2,'at':at(2026,12,27,14,30)}}
# Các mẫu để chọn: một bản vẽ, chỗ đặt ảnh và tên theo số món trong tấm.
kinds['mix'].update(file='chin/mix')
kinds['mix']['for']={n:{'photos':(kinds.pop(f'mix-{n}') if n!='2' else kinds['mix'])['photos'],'texts':[]} for n in '23456'}
for n in '23456': kinds['mix']['for'][n]['texts']=[{a:r(b) for a,b in t.items()} for t in j['chin']['mix'+('' if n=='2' else '-'+n)]['texts']]
for k in ('shop','wide'): kinds[k]={**out['styles']['trang']['kinds'][k],'file':'trang/'+k}
out['styles']['chin']={'name':'Bộ 9 Ảnh','when':'Quanh năm, khi muốn một bộ ảnh trả lời đủ câu khách hay hỏi','about':'Mỗi ảnh một việc: ảnh bìa, đeo thật, cận viên đá, nhiều góc, phối bộ, thông số, bảng size hoặc độ dài dây, gói quà, bảo hành. Thiếu ảnh nào thì bỏ ô đó.','banner':['Trang sức Opalina','chọn kỹ từng món','Ngọc trai biển, đá quý, bạc S925'],'kinds':kinds,'nine':1,'cut':1}
# Ảnh bìa gian hàng theo dịp: cảnh dựng sẵn, plugin chỉ viết chữ. Lời và chỗ đặt chữ nằm trong bia3d/bia.js.
out['covers']=json.loads(subprocess.run(['node','bia3d/bia.js'],capture_output=True,check=True).stdout.decode('utf8'))
for c in out['covers'].values():
    for m in [c,*c['more']]: # ba ảnh mỗi bộ
        for k in m['kinds'].values(): k['texts']=[{a:r(b) for a,b in t.items()} for t in k['texts']]
json.dump(out,open(sys.argv[1]+'/frames.json','w',encoding='utf8',newline='\n'),ensure_ascii=False,separators=(',',':'))
print(len(json.dumps(out)))
