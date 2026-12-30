"""python -B -X utf8 docs/trang-tri/t78/thay-mat-da.py <khuôn> <ảnh có mặt đá đẹp> <ảnh ra> <ảnh nền> <nửa góc giữ chấu> <viên lấy>...

Đặt mặt đá sắc nét của một ảnh đã đạt vào đúng ổ đá của khuôn. Chấu, bạc, bóng của khuôn giữ nguyên.
<viên lấy>: với từng viên của khuôn tính từ trái, lấy viên thứ mấy (0, 1) của ảnh đẹp; dấu - là để nguyên viên đó.
<ảnh nền>: khuôn đã đổi màu bằng doi-da.py, để ánh đá hắt xuống nền đúng màu; vùng đá vẫn dò trên khuôn gốc.
<nửa góc giữ chấu>: 17 độ cho ảnh chính diện, 26 độ cho ảnh nghiêng.
"""
import sys
from pathlib import Path
from runpy import run_path

from PIL import Image, ImageChops, ImageDraw, ImageFilter

dac = run_path(str(Path(__file__).resolve().parent / 'doi-da.py'), run_name='mo_dun')['dac']


def vien(im):
    """Khung từng viên đá, từ trái sang."""
    m, o = dac(im), []
    nho = m.resize((m.width // 4, m.height // 4), Image.BOX).point(lambda v: 255 if v > 127 else 0)
    while nho.getextrema()[1] == 255:
        x = nho.tobytes().index(255)
        ImageDraw.floodfill(nho, (x % nho.width, x // nho.width), 100)
        k = nho.point(lambda v: 255 if v == 100 else 0)
        b = k.getbbox()
        nho = nho.point(lambda v: 0 if v == 100 else v)
        if b[2] - b[0] > 40 and b[3] - b[1] > 40:
            to = ImageChops.multiply(m, k.filter(ImageFilter.MaxFilter(5)).resize(m.size))
            o.append((to.getbbox(), to))
    return sorted(o, key=lambda v: v[0][0])


def giu_chau(im, kh, nua):
    """Bầu viên đá và phần chấu đè lên: vùng không màu ở bốn góc chéo, liền với bạc bên ngoài. Vệt sáng trong mặt đá không tính."""
    bau, goc = Image.new('L', im.size, 0), Image.new('L', im.size, 0)
    ImageDraw.Draw(bau).ellipse((kh[0], kh[1], kh[2] - 1, kh[3] - 1), fill=255)
    w, h, d = kh[2] - kh[0], kh[3] - kh[1], ImageDraw.Draw(goc)
    for g in (45, 135, 225, 315):
        d.pieslice((kh[0] - w // 4, kh[1] - h // 4, kh[2] + w // 4, kh[3] + h // 4), g - nua, g + nua, fill=255)
    d.ellipse((kh[0] + .16 * w, kh[1] + .16 * h, kh[2] - .16 * w, kh[3] - .16 * h), fill=0)
    nhat = im.convert('HSV').getchannel('S').point(lambda v: 255 if v < 62 else 0).filter(ImageFilter.MedianFilter(7))
    lien = ImageChops.lighter(ImageChops.multiply(nhat, goc), ImageChops.invert(bau))
    ImageDraw.floodfill(lien, (0, 0), 128)
    return bau, ImageChops.multiply(lien.point(lambda v: 255 if v == 128 else 0), bau).filter(ImageFilter.MaxFilter(3))


def main():
    khuon, dep, ra, nen, nua = sys.argv[1:6]
    im, ng = Image.open(khuon).convert('RGB'), Image.open(dep).convert('RGB')
    a, b = vien(im), vien(ng)
    print(ra, 'khuôn', [v[0] for v in a], 'đá đẹp', [v[0] for v in b])
    kq = Image.open(nen).convert('RGB')
    for (kh, vung), lay in zip(a, sys.argv[6:]):
        if lay == '-':
            continue
        x0, y0, x1, y1 = b[int(lay)][0]
        # Cắt vào trong một chút để mép đá mới không dính viền bạc của ảnh nguồn.
        r = (x1 - x0) * .012
        # Chấu của viên nguồn không được theo sang: lấp bằng mặt cắt của chính viên đó, xoay đi 40 độ.
        o = ng.crop((x0, y0, x1, y1))
        c = giu_chau(ng, (x0, y0, x1, y1), 26)[1].crop((x0, y0, x1, y1)).filter(ImageFilter.MaxFilter(9)).filter(ImageFilter.GaussianBlur(2))
        ng.paste(o.rotate(40, Image.BICUBIC), (x0, y0), c)
        q = ng.crop((round(x0 + r), round(y0 + r), round(x1 - r), round(y1 - r))).resize((kh[2] - kh[0], kh[3] - kh[1]), Image.LANCZOS)
        lop = kq.copy()
        lop.paste(q, kh[:2])
        bau, chau = giu_chau(im, kh, int(nua))
        m = ImageChops.multiply(ImageChops.multiply(vung, bau), ImageChops.invert(chau)).filter(ImageFilter.GaussianBlur(1))
        kq.paste(lop, (0, 0), m)
    kq.save(ra, optimize=True)


main()
