"""python -B -X utf8 docs/trang-tri/t80/kiem.py 1539 [--dong-goi]

Kiểm một bộ 9 ảnh trên máy: khổ, dung lượng, trùng, nền trắng, sắc bạc, sắc ngọc, thước. Thêm --dong-goi để ghi ZIP 01–09.
Dây chuyền chạy ra mép ảnh nên không bắt mép phải trắng hết như mặt dây. Vẫn phải xem bằng mắt ở 390 px và 100%.
"""
import json
import sys
from hashlib import sha256
from pathlib import Path
from zipfile import ZIP_STORED, ZipFile

from PIL import Image

GOC = Path(__file__).resolve().parent


def mep_ngoc(im, y, rong):
    """Mép trái, mép phải viên ngọc trên một hàng: chỗ sáng tối đổi nhanh nhất quanh vạch thước."""
    def sang(x):
        return sum(im.getpixel((x, y)))
    a, b = round(1000 - rong / 2), round(1000 + rong / 2)
    trai = max(range(a - 30, a + 30), key=lambda x: sang(x) - sang(x + 3)) + 1
    phai = max(range(b - 30, b + 30), key=lambda x: sang(x + 3) - sang(x)) + 1
    return trai, phai


def main():
    ma, loi, da_co = sys.argv[1], [], {}
    mon = json.loads((GOC / 'mon.json').read_text('utf8'))[ma]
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
            # Phần lớn khung phải trắng tuyệt đối. Nền xám nhạt còn sót sẽ kéo tỷ lệ này xuống.
            nho = im.convert('L').resize((400, 400), Image.BOX)
            h = nho.histogram()
            trang, lem = sum(h[254:]) / 1600, sum(h[247:254]) / 1600
            ghi += f'  trắng {trang:.0f}%, gần trắng {lem:.0f}%'
            if trang < 40 or lem > 15:
                loi.append(f'{tep.name} nền chưa trắng')
            # Bỏ dải logo và chữ. Dây bạc: điểm kim loại không ám màu. Dây hồng: đỏ hơn lục, lục hơn lam.
            toi = [p for p in im.resize((250, 250), Image.BOX).crop((0, 48, 250, 170)).getdata() if max(p) < 190]
            if toi:
                r, g, b = (sum(p[k] for p in toi) / len(toi) for k in range(3))
                ghi += f'  kim loại {r:.0f} {g:.0f} {b:.0f}'
                if 'sắc hồng' in mon['rows'][1][1] and not r > g + 25:
                    loi.append(f'{tep.name} bạc hồng nhạt màu')
                if ma in ('1539', '2740') and max(r, g, b) - min(r, g, b) > 14:
                    loi.append(f'{tep.name} bạc ám màu')
        if i == 4 and 'ngoc' in mon:
            s = mon['rong'] / (mon['ngoc'][1] - mon['ngoc'][0])
            y = round(mon['tren'] + (mon['hang'] - mon['cat'][1]) * s)
            d = mep_ngoc(im, y, mon['rong'])
            vach = [1000 - mon['rong'] / 2, 1000 + mon['rong'] / 2]
            ghi += f'  thước {vach[0]:.0f}–{vach[1]:.0f}, ngọc {d[0]}–{d[1]}'
            if abs(d[0] - vach[0]) > 8 or abs(d[1] - vach[1]) > 8:
                loi.append('04.jpg thước lệch mép ngọc')
        print(ghi)
    if loi:
        sys.exit('Chưa đạt: ' + '; '.join(loi))
    if '--dong-goi' in sys.argv:
        with ZipFile(GOC / f'Opalina-{ma}-T80.zip', 'w', ZIP_STORED) as z:
            for i in range(1, 10):
                z.write(bo / f'{i:02}.jpg', f'{i:02}.jpg')
        print('Đã đóng gói 01–09')
    print('Đạt')


main()
