"""python -B -X utf8 docs/trang-tri/t79/rut-khoen.py <tấm 1|3|5|6|7> <ảnh vào> <ảnh ra> [tỷ lệ, mặc định 0.1]

Rút ngắn thanh khoen của mặt dây một viên, tính trên khuôn 1024 × 1536 (tấm 05: 1536 × 1024) của T79.
Chỉ đoạn thẳng giữa thanh khoen co lại dọc theo trục. Vòng đầu khoen giữ nguyên hình, dời xuống. Viên đá, chấu, ổ, bóng chân không đổi.
"""
import math
import sys

from PIL import Image, ImageDraw

# Mỗi tấm: chân khoen (tâm chấu trên), đầu khoen, đoạn được co tính theo phần chiều dài khoen.
KHOEN = {
    '1': ((530, 755), (463, 188), .20, .75),
    '3': ((512, 760), (512, 100), .24, .70),
    '5': ((765, 475), (1356, 120), .20, .68),
    '6': ((505, 755), (505, 90), .20, .72),
    '7': ((580, 700), (651, 55), .21, .73),
}

tam, vao, ra = sys.argv[1:4]
ty = float(sys.argv[4]) if len(sys.argv) > 4 else .1
(x0, y0), (x1, y1), a, b = KHOEN[tam]
dai = math.hypot(x1 - x0, y1 - y0)
ux, uy = (x1 - x0) / dai, (y1 - y0) / dai
t0, t1, d = a * dai, b * dai, ty * dai
im = Image.open(vao).convert('RGB')


def doi(k, c):
    """Điểm ở vị trí s trên trục của ảnh mới lấy từ vị trí k*s + c của ảnh cũ."""
    k -= 1
    goc = c - k * (x0 * ux + y0 * uy)
    he = (1 + k * ux * ux, k * ux * uy, goc * ux, k * ux * uy, 1 + k * uy * uy, goc * uy)
    return im.transform(im.size, Image.AFFINE, he, Image.BICUBIC, fillcolor='white')


def nua(s):
    """Mặt nạ phần ảnh mới nằm ngoài vị trí s, về phía đầu khoen."""
    m = Image.new('L', (im.width * 2, im.height * 2), 0)
    px, py, r = (x0 + ux * s) * 2, (y0 + uy * s) * 2, 9000
    ImageDraw.Draw(m).polygon([(px - uy * r, py + ux * r), (px + uy * r, py - ux * r), (px + uy * r + ux * r, py - ux * r + uy * r), (px - uy * r + ux * r, py + ux * r + uy * r)], fill=255)
    return m.resize(im.size, Image.BOX)


k = (t1 - t0) / (t1 - t0 - d)
moi = Image.composite(doi(k, t0 - k * t0), im, nua(t0))
moi = Image.composite(doi(1, d), moi, nua(t1 - d))
moi.save(ra, optimize=True)
