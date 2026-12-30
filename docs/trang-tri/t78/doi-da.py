"""python -B -X utf8 docs/trang-tri/t78/doi-da.py <ảnh khuôn> <loại đá> <ảnh ra> <thư mục opalina-anh-nen-trang> [--mau ảnh] [--mau-vung mặt nạ] [--vung mặt nạ] [--dam 1.15]

Đổi viên đá trong một góc đã duyệt sang loại đá khác, làm ngay trên máy, không gọi AI.
Mặt cắt, chấu, bạc, bóng giữ nguyên. Mỗi mức sáng của viên đá nhận màu có cùng thứ hạng sáng ở viên đá chuẩn.
Viên chuẩn lấy từ mau-da/mau-chuan.json, hoặc từ một ảnh đã đạt (--mau).
--vung chỉ rõ viên đá khi quanh đá là da người. --dam nhân độ đậm màu, dùng khi mặt đá bị nhạt.
"""
import argparse
import json
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw, ImageFilter


def dac(im, nguong=70):
    """Vùng viên đá: điểm đậm màu, nối liền, lấp lỗ."""
    n = im.convert('HSV').getchannel('S').point(lambda v: 255 if v > nguong else 0)
    n = n.filter(ImageFilter.MedianFilter(5)).filter(ImageFilter.MaxFilter(9)).filter(ImageFilter.MinFilter(9))
    k = Image.new('L', (n.width + 2, n.height + 2), 0)
    k.paste(n, (1, 1))
    ImageDraw.floodfill(k, (0, 0), 128)
    return ImageChops.lighter(n, k.crop((1, 1, n.width + 1, n.height + 1)).point(lambda v: 255 if v == 0 else 0))


def bang_mau(cap):
    """Với mỗi mức sáng: số điểm và màu trung bình của đá chuẩn, làm trơn."""
    dem, tong = [0] * 256, [[0] * 256 for _ in range(3)]
    for im, m in cap:
        im, m = im.resize((300, 300)), m.resize((300, 300))
        for p, l, k in zip(im.get_flattened_data(), im.convert('L').get_flattened_data(), m.get_flattened_data()):
            if k > 128:
                dem[l] += 1
                for i in range(3):
                    tong[i][l] += p[i]
    mau = []
    for i in range(3):
        o = []
        for v in range(256):
            r = 6
            while not sum(dem[max(0, v - r):v + r + 1]):
                r += 6
            a, b = max(0, v - r), v + r + 1
            o.append(sum(tong[i][a:b]) / sum(dem[a:b]))
        mau.append(o)
    return dem, mau


def hang(h):
    t, s, o = sum(h), 0, []
    for x in h:
        s += x
        o.append(s / t)
    return o


def main():
    a = argparse.ArgumentParser()
    for k in ('khuon', 'loai', 'ra', 'thu'):
        a.add_argument(k)
    for k in ('--mau', '--mau-vung', '--vung'):
        a.add_argument(k)
    a.add_argument('--dam', type=float, default=1)
    t = a.parse_args()
    loai = t.loai
    im = Image.open(t.khuon).convert('RGB')
    if t.mau:
        c = Image.open(t.mau).convert('RGB')
        cap = [(c, Image.open(t.mau_vung).convert('L').resize(c.size) if t.mau_vung else dac(c))]
    else:
        v = json.loads((Path(__file__).resolve().parent.parent / 'mau-da' / 'mau-chuan.json').read_text('utf8'))[loai]
        r = Image.open(Path(t.thu) / v['chuan']).convert('RGBA')
        n = Image.new('RGBA', r.size, 'white')
        n.alpha_composite(r)
        cap = []
        for x in v['mau']:
            c = n.convert('RGB').crop(x['khung']).resize((900, 900), Image.LANCZOS)
            m = Image.new('L', c.size, 0)
            d = ImageDraw.Draw(m)
            d.ellipse(x['da'], fill=255)
            for b in x['chau']:
                d.rectangle(b, fill=0)
            cap.append((c, m))
    vung = Image.open(t.vung).convert('L').resize(im.size) if t.vung else dac(im)
    sang, dam = im.convert('L'), im.convert('HSV').getchannel('S')
    dem, mau = bang_mau(cap)
    for v in range(256):
        tb = sum(mau[i][v] for i in range(3)) / 3
        for i in range(3):
            mau[i][v] = max(0, min(255, tb + (mau[i][v] - tb) * t.dam))
    a, b, doi, j = hang(sang.histogram(vung)), hang(dem), [], 0
    for v in range(256):
        while j < 255 and b[j] < a[v]:
            j += 1
        doi.append(j)
    doi = [sum(doi[max(0, min(255, v + k))] for k in range(-8, 9)) / 17 for v in range(256)]
    moi = Image.merge('RGB', [sang.point([round(mau[i][round(doi[v])]) for v in range(256)]) for i in range(3)])
    if t.vung:
        Image.composite(moi, im, vung.filter(ImageFilter.GaussianBlur(1.2))).save(t.ra, optimize=True)
        return
    # Chỗ nhạt màu: ánh đá hắt xuống nền, mép mặt đá trắng. Chỉ đổi góc màu, giữ độ sáng.
    tb = [sum(mau[i][v] * dem[v] for v in range(256)) / sum(dem) for i in range(3)]
    goc = Image.new('RGB', (1, 1), tuple(round(x) for x in tb)).convert('HSV').getpixel((0, 0))
    h, s, val = im.convert('HSV').split()
    he = .12 if loai == 'MSW' else 1
    nhat = Image.merge('HSV', (h.point(lambda _: goc[0]), s.point(lambda x: round(x * he)), val)).convert('RGB')
    nhat = Image.composite(nhat, im, dam.point(lambda x: max(0, min(255, (x - 1) * 64))))
    # Điểm gần đen có độ đậm màu thất thường, vẫn là mặt đá nên đổi hết.
    w = ImageChops.lighter(dam.point(lambda x: max(0, min(255, round((x - 30) * 255 / 60)))), val.point(lambda x: max(0, min(255, (95 - x) * 8))))
    w = ImageChops.multiply(w, vung.filter(ImageFilter.GaussianBlur(1.2)))
    Image.composite(moi, nhat, w).save(t.ra, optimize=True)


if __name__ != 'mo_dun':
    main()
