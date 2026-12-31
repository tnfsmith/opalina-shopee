"""python -B -X utf8 docs/trang-tri/t82/kiem.py 3239 [--dong-goi]

Kiểm một bộ 9 ảnh trên máy: khổ, dung lượng, trùng, nền trắng, sắc bạc, thước. Thêm --dong-goi để ghi ZIP 01–09.
Dây chạy ra mép ảnh nên không bắt mép phải trắng hết. Lòng vỏ soi màu ngọc không tính là bạc ám màu. Vẫn phải xem bằng mắt ở 390 px và 100%.
"""
import json
import math
import sys
from hashlib import sha256
from pathlib import Path
from zipfile import ZIP_STORED, ZipFile

from PIL import Image

GOC = Path(__file__).resolve().parent


def mep_ngoc(im, y, rong, dau):
    """Mép trái, mép phải viên ngọc trên một hàng: chỗ sáng tối đổi nhanh nhất quanh vạch thước.
    dau = -1 khi viên ngọc nằm trong lòng vỏ, tức là ngọc sáng hơn chung quanh."""
    def sang(x):
        return sum(im.getpixel((x, y)))
    a, b = round(1000 - rong / 2), round(1000 + rong / 2)
    trai = max(range(a - 30, a + 30), key=lambda x: dau * (sang(x) - sang(x + 3))) + 1
    phai = max(range(b - 30, b + 30), key=lambda x: dau * (sang(x + 3) - sang(x))) + 1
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
            # Bỏ dải logo và chữ. Điểm kim loại không được ám màu.
            toi = [p for p in im.resize((250, 250), Image.BOX).crop((0, 48, 250, 170)).getdata() if max(p) < 190 and not (mon.get('trong_vo') and max(p) - min(p) >= 28)]
            if toi:
                r, g, b = (sum(p[k] for p in toi) / len(toi) for k in range(3))
                ghi += f'  kim loại {r:.0f} {g:.0f} {b:.0f}'
                if max(r, g, b) - min(r, g, b) > 14:
                    loi.append(f'{tep.name} bạc ám màu')
        if i == 4:
            s = mon['rong'] / (mon['ngoc'][1] - mon['ngoc'][0])
            y = round(mon['tren'] + (mon['hang'] - mon['cat'][1]) * s)
            # Đo ở hàng không vướng nắp bạc, rồi so với bề rộng viên tròn đúng bằng thước ở chính hàng đó.
            nua = math.sqrt((mon['rong'] / 2) ** 2 - ((mon['hang'] - mon['giua']) * s) ** 2)
            d = mep_ngoc(im, y, 2 * nua, -1 if mon.get('trong_vo') else 1)
            vach = [1000 - nua, 1000 + nua]
            ghi += f'  ngọc phải ở {vach[0]:.0f}–{vach[1]:.0f}, đo được {d[0]}–{d[1]}'
            if abs(d[0] - vach[0]) > 8 or abs(d[1] - vach[1]) > 8:
                loi.append('04.jpg thước lệch mép ngọc')
        print(ghi)
    if loi:
        sys.exit('Chưa đạt: ' + '; '.join(loi))
    if '--dong-goi' in sys.argv:
        with ZipFile(GOC / f'Opalina-{ma}-T82.zip', 'w', ZIP_STORED) as z:
            for i in range(1, 10):
                z.write(bo / f'{i:02}.jpg', f'{i:02}.jpg')
        print('Đã đóng gói 01–09')
    print('Đạt')


main()
