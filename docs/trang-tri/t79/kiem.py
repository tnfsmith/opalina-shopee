"""python -B -X utf8 docs/trang-tri/t79/kiem.py 1530 [--dong-goi]

Kiểm một bộ 9 ảnh trên máy: khổ, dung lượng, trùng, mép trắng, màu đá, thước. Thêm --dong-goi để ghi ZIP 01–09.
Tự động không đánh giá được vẻ đẹp của bóng và chấu, vẫn phải xem bằng mắt ở 390 px và 100%.
"""
import json
import sys
from hashlib import sha256
from pathlib import Path
from runpy import run_path
from zipfile import ZIP_STORED, ZipFile

from PIL import Image

GOC = Path(__file__).resolve().parent
do = run_path(str(GOC.parent / 'mau-da' / 'do.py'))['do']
CHUAN = {'CIT': (39, 140), 'MSG': (141, 47), 'AME': (279, 63), 'GAR': (8, 40), 'TPZ': (196, 127), 'PER': (70, 138)}


def vien(im, cuoi=400):
    """Khung viên đá: cột, hàng có nhiều điểm đậm màu. Bạc và chữ nâu không đủ đậm."""
    s = im.convert('HSV').getchannel('S').point(lambda v: 255 if v > 115 else 0).resize((500, 500), Image.BOX)
    p = s.load()
    cot = [x for x in range(500) if sum(p[x, y] > 128 for y in range(80, cuoi)) > 6]
    hang = [y for y in range(80, cuoi) if sum(p[x, y] > 128 for x in range(500)) > 6]
    return [v * 4 for v in (cot[0], hang[0], cot[-1] + 1, hang[-1] + 1)]


def mep(im, y, trang):
    """Mép trái, mép phải viên đá trên một hàng. Đá trắng không có màu nên dò theo độ sáng so với nền."""
    d = []
    for x in range(500, 1500):
        p = im.getpixel((x, y))
        if (min(p) < 215) if trang else (max(p) - min(p) > 60):
            d.append(x)
    return d[0], d[-1]


def long_da(mon, i):
    """Phần giữa viên đá trên tấm 03 hoặc 04, tính từ vị trí trong mon.json."""
    a, b, y = mon['vien']
    if i == 3:
        x0, y0, rong = mon['cho']['3'][:3]
        s = rong / 1024
        x, y = x0 + (a + b) / 2 * s, y0 + y * s
    else:
        s = mon['rong'] / (b - a)
        x, y = 1000, mon['tren'] + (y - mon['cat'][1]) * s
    r = (b - a) * s * .33
    return [round(v) for v in (x - r, y - r, x + r, y + r)]


def main():
    ma, loi, da_co = sys.argv[1], [], {}
    mon = json.loads((GOC / 'mon.json').read_text('utf8'))
    mon = {**mon['kieu'][mon['mon'][ma]['kieu']], **mon['mon'][ma]}
    bo = GOC / 'duyet' / ma
    for i in range(1, 10):
        tep = bo / f'{i:02}.jpg'
        du_lieu = tep.read_bytes()
        bam = sha256(du_lieu).hexdigest()
        if bam in da_co:
            loi.append(f'{tep.name} trùng {da_co[bam]}')
        da_co[bam] = tep.name
        im = Image.open(tep)
        im.load()
        ghi = f'{tep.name} {len(du_lieu):>8} byte'
        if im.size != (2000, 2000) or im.format != 'JPEG' or len(du_lieu) >= 2_000_000:
            loi.append(f'{tep.name} sai khổ, sai loại hoặc quá nặng')
        if i in (1, 3, 4, 5, 6, 7):
            vien_anh = [im.getpixel(d) for k in range(0, 2000, 5) for d in ((k, 0), (k, 1999), (0, k), (1999, k))]
            if min(min(p) for p in vien_anh) < 250:
                loi.append(f'{tep.name} mép ảnh không trắng')
        if i not in (8, 9) and mon['loai'] in CHUAN:
            khung = mon['deo'] if i == 2 else vien(im, 320 if i == 4 else 400)
            k = do(str(tep) + '@' + ','.join(map(str, khung)))
            goc, sang = CHUAN[mon['loai']]
            lech = (k['goc'] - goc + 180) % 360 - 180
            ghi += f'  đá {khung}  {k["goc"]:.0f}° (chuẩn {goc}°), sáng {k["sang"]} (chuẩn {sang})'
            if abs(lech) > 10 or abs(k['sang'] - sang) > 40:
                loi.append(f'{tep.name} màu đá phải xem lại')
        if i in (2, 3, 4) and mon['loai'] == 'MSW':
            khung = mon['deo'] if i == 2 else long_da(mon, i)
            t = im.crop(khung).resize((60, 60), Image.BOX)
            r, g, b = (sum(k.histogram()[v] * v for v in range(256)) / 3600 for k in t.split())
            ghi += f'  đá trắng, lệch màu {max(r, g, b) - min(r, g, b):.1f} mức'
            if i != 2 and max(r, g, b) - min(r, g, b) > 6:
                loi.append(f'{tep.name} đá trắng bị ám màu')
        if i == 4:
            s = mon['rong'] / (mon['vien'][1] - mon['vien'][0])
            y = round(mon['tren'] + (mon['vien'][2] - mon['cat'][1]) * s)
            # Đá trắng thì dò trên bộ khác cùng khuôn, cùng vị trí.
            m = Image.open(GOC / 'duyet' / mon['thuoc'] / tep.name).convert('RGB') if 'thuoc' in mon else im
            # Mặt dây một viên có chấu nằm đúng hàng giữa, nên đo cả khung viên đá thay cho một hàng.
            d = vien(m, 320)[::2] if mon['kieu'] == 'PP' else mep(m, y, False)
            vach = [1000 - mon['rong'] / 2, 1000 + mon['rong'] / 2]
            ghi += f'  thước {vach[0]:.0f}–{vach[1]:.0f}, đá {d[0]}–{d[1]}'
            sai = 8
            if abs(d[0] - vach[0]) > sai or abs(d[1] - vach[1]) > sai:
                loi.append('04.jpg thước lệch mép đá')
        print(ghi)
    if loi:
        sys.exit('Chưa đạt: ' + '; '.join(loi))
    if '--dong-goi' in sys.argv:
        with ZipFile(GOC / f'Opalina-{ma}-T79.zip', 'w', ZIP_STORED) as z:
            for i in range(1, 10):
                z.write(bo / f'{i:02}.jpg', f'{i:02}.jpg')
        print('Đã đóng gói 01–09')
    print('Đạt')


main()
