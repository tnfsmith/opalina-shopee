"""python -B -X utf8 docs/trang-tri/t87/tong-quan.py

Kiểm 78 ảnh (khổ 2000 × 2000, dưới 2 MB, không trùng) rồi xếp thành các tấm tổng quan theo nhóm."""
import hashlib
import json
from pathlib import Path

from PIL import Image

O = Path(__file__).resolve().parent
ds = json.loads((O / 'duyet/danh-sach.json').read_text('utf8'))
da, loi = {}, []
for d in ds:
    t = O / f"duyet/{d['ma']}.jpg"
    b = t.read_bytes()
    with Image.open(t) as im:
        if im.size != (2000, 2000) or im.format != 'JPEG' or len(b) >= 2_000_000:
            loi.append(d['ma'])
    k = hashlib.md5(b).hexdigest()
    if k in da:
        loi.append(d['ma'] + ' trùng ' + da[k])
    da[k] = d['ma']
print(len(ds), 'ảnh,', 'lỗi: ' + ', '.join(loi) if loi else 'đạt')
NHOM = {'mat-day-hoa': [d for d in ds if d['ma'].split('-')[1] in ('1530', '1531', '1532', '1533', '1534', '1535', '1536', '1537', '1538', '1555')]}
con = [d for d in ds if d not in NHOM['mat-day-hoa']]
NHOM['mot-vien-va-day'] = [d for d in con if d['ma'][:3] in ('mat', 'day')]
NHOM['bong-tai'] = [d for d in con if d['ma'][:3] not in ('mat', 'day')]
for ten, cac in NHOM.items():
    cot = 6 if len(cac) > 24 else 4 if ten == 'bong-tai' else 5
    e = 330
    S = Image.new('RGB', (cot * (e + 10) + 10, -(-len(cac) // cot) * (e + 10) + 10), '#d9d2c8')
    for i, d in enumerate(cac):
        with Image.open(O / f"duyet/{d['ma']}.jpg") as im:
            S.paste(im.resize((e, e), Image.LANCZOS), (10 + i % cot * (e + 10), 10 + i // cot * (e + 10)))
    S.save(O / f'{ten}.jpg', quality=90)
    print(ten, len(cac), S.size)
