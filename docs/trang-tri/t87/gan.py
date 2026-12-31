"""python -B -X utf8 docs/trang-tri/t87/gan.py <thư mục ra-soat-t87>

Gán từng phân loại của hai sàn với một ảnh, từ bản đọc ngày 31/12/2026. Ghi gan.json, kèm mã ảnh cũ để quay lại.
"bia-<mã>" là tấm 01 trong bộ đã duyệt của món đó. Phân loại nào không gán được thì dừng, không đoán.
"""
import json
import re
import sys
from collections import Counter
from pathlib import Path

O, R = Path(__file__).resolve().parent, Path(sys.argv[1])
co = {d['ma'] for d in json.loads((O / 'duyet/danh-sach.json').read_text('utf8'))}
DON = {'50213280233': 'bia-1520', '50263321906': 'bia-1521', '41232265724': 'bia-1522', '53363312635': 'bia-1523', '57313320395': 'bia-1524',
       '29295212966': 'bia-1525', '53963320880': 'bia-1526', '55263313534': 'bia-1527', '53113314088': 'bia-1529',
       '44613329718': 'bia-1544', '44863611130': 'bia-1542', '50663600835': 'bia-1543',
       '53372630126': 'bia-2859', '56763551116': 'bia-1540', '57713551008': 'bia-1539'}
MAT = {'40682354426': '1533', '47813341874': '1555', '55213528319': '1531', '45716406951': '1532', '51663537608': '1530', '57513540992': '1534'}
HAI = {'51313538626': ('1535', '1537'), '45613575647': ('1535', '1537'), '52613543244': ('1536', '1538'), '57913555765': ('1536', '1538')}
NU = {'trắng': '1546', 'xanh lá': '1545', 'amethyst': '1543', 'citrine': '1544', 'garnet': '1542', 'topaz': '1541'}
VIEN = {'trắng': '1548', 'xanh lá': '1547', 'amethyst': '3661', 'citrine': '3657', 'garnet': '3653', 'topaz': '3665'}
HOA = {'trắng': '1526', 'xanh lá': '1525', 'garnet': '1527', 'amethyst': '1529', 'citrine': '1528', 'peridot': '3671'}


def da(t, bang):
    k = [v for n, v in bang.items() if n in t]
    assert len(k) == 1, t
    return k[0]


def shopee(bai, ten):
    t = ten.lower()
    if bai in DON:
        return DON[bai]
    if bai in MAT:
        cm = re.search(r'(42|45) ?cm', t)
        return (f'day{cm[1]}-' if cm else 'mat-') + MAT[bai]
    if bai in HAI:
        return ('day-' if 'dây' in t.replace('mặt dây', '') else 'mat-') + HAI[bai]['xanh' in t]
    if bai == '52016440909':
        return 'day-mx' if 'mắc xích' in t else 'day-cb'
    if bai == '42687255000':
        return 'doi-' + da(t, HOA)
    if bai in ('54863586985', '51713596207', '52713595728'):
        return ('chiec-' if 'chiếc' in t else 'doi-') + da(t, NU) + '-' + re.search(r'(4|5) ?li', t)[1]
    if bai in ('45163612220', '45763616738'):
        if t.startswith('dây mắc xích'):
            return 'day-mx-42'
        ma, li = da(t, VIEN), re.search(r'(4|5) ?li', t)[1]
        return ('day-' if 'dây' in t else 'mat-') + ma + ('-' + li if ma < '2000' else '')
    raise SystemExit('Chưa gán: ' + bai + ' ' + ten)


def web(cha, ten):
    t = ten.lower().replace('phân loại: ', '')
    if cha == '2740':
        return ('day-mx-' if 'mắc xích' in t else 'day-cb-') + re.search(r'(42|45)', t)[1]
    if cha in NU.values():
        k = re.match(r'1 (đôi|chiếc) (4|5) li', t)
        return f"{'doi' if k[1] == 'đôi' else 'chiec'}-{cha}-{k[2]}"
    if t == 'dây':
        return 'day-mx'
    if cha in VIEN.values():
        return ('day-' if 'combo' in t else 'mat-') + cha + ('-' + re.search(r'(4|5) li', t)[1] if cha < '2000' else '')
    cm = re.search(r'(42|45) ?cm', t)
    return (f'day{cm[1]}-' if cm else 'mat-') + cha


ra = {'shopee': {}, 'website': {}}
for dong in (R / 'phan-loai-shopee.txt').read_text('utf8').splitlines():
    if dong.strip():
        bai, _, cac = dong.split('|', 2)
        ra['shopee'][bai] = [{'ten': k.rsplit('=', 1)[0], 'anh': shopee(bai, k.rsplit('=', 1)[0]), 'cu': k.rsplit('=', 1)[1] if k.rsplit('=', 1)[1].startswith('sg-') else 'vn-11134207-81ztc-' + k.rsplit('=', 1)[1]} for k in cac.split(';')]
MON = {'2740', *NU.values(), *VIEN.values(), '1530', '1531', '1532', '1533', '1534', '1535', '1536', '1537', '1538', '1555'}
for v in sorted(json.loads((R / 'website.json').read_text('utf8'))['v'], key=lambda v: (v['parent'], v['id'])):
    if str(v['parent']) in MON:
        cha = str(v['parent'])
        ra['website'].setdefault(cha, []).append({'id': v['id'], 'sku': v['sku'], 'ten': v['variation'].replace('Phân loại: ', ''), 'anh': web(cha, v['variation']), 'cu': v['images'][0]['id']})
dung = Counter(x['anh'] for s in ra.values() for c in s.values() for x in c)
thieu = [a for a in dung if a not in co and not a.startswith('bia-')]
assert not thieu, thieu
dong = lambda s: ',\n'.join(f'\t\t"{b}": [\n' + ',\n'.join('\t\t\t' + json.dumps(x, ensure_ascii=False) for x in c) + '\n\t\t]' for b, c in s.items())
(O / 'gan.json').write_text('{\n\t"shopee": {\n' + dong(ra['shopee']) + '\n\t},\n\t"website": {\n' + dong(ra['website']) + '\n\t}\n}\n', 'utf8', newline='\n')
# Tệp plugin 0.48.0 đọc: tên phân loại đầy đủ như trên Shopee ("Size 9–17" là chín phân loại), mã biến thể trên website.
def mo(ten):
    k = re.fullmatch(r'Size (\d+)–(\d+)', ten)
    return [f'Size {i}' for i in range(int(k[1]), int(k[2]) + 1)] if k else [ten]


chu = {d['ma']: ', '.join(d['chu']) for d in json.loads((O / 'duyet/danh-sach.json').read_text('utf8'))}
phan = {
    'shopee': {b: {t: x['anh'] for x in c for t in mo(x['ten'])} for b, c in ra['shopee'].items()},
    'website': {b: {str(x['id']): x['anh'] for x in c} for b, c in ra['website'].items()},
    'alt': {a: chu[a] for a in sorted(dung) if a in chu},
}
(O / 'phan-cong.json').write_text(json.dumps(phan, ensure_ascii=False, indent='\t') + '\n', 'utf8', newline='\n')
print('phan-cong.json:', sum(map(len, phan['shopee'].values())), 'phân loại Shopee,', sum(map(len, phan['website'].values())), 'biến thể website,', len(phan['alt']), 'ảnh')
for s, c in ra.items():
    print(s, len(c), 'bài hoặc sản phẩm,', sum(map(len, c.values())), 'phân loại')
print('ảnh chưa dùng:', sorted(co - set(dung)) or 'không')
