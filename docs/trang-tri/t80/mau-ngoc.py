"""python -B -X utf8 docs/trang-tri/t80/mau-ngoc.py <ảnh vào> <ảnh ra> <x> <y> <bán kính> <đỏ> <lục> <lam> [sáng thêm, ví dụ 1.04]

Đưa màu viên ngọc về cùng một sắc cho cả bộ. Ba số cuối là sắc muốn có, độ sáng lấy theo chính ảnh đó.
Chỉ đổi sắc trong lòng viên ngọc, giữ ánh sáng, vệt bóng và hình. Dây và nền không đổi.
Không đưa ba số màu thì chỉ in màu đang có.
"""
import math
import sys

from PIL import Image, ImageChops, ImageDraw, ImageFilter

vao, ra = sys.argv[1:3]
x, y, r = map(float, sys.argv[3:6])
im = Image.open(vao).convert('RGB')


def tb(anh):
    m = Image.new('L', anh.size, 0)
    ImageDraw.Draw(m).ellipse((x - r * .8, y - r * .8, x + r * .8, y + r * .8), fill=255)
    return [sum(v * n for v, n in enumerate(k.histogram(m))) / sum(k.histogram(m)) for k in anh.split()]


co = tb(im)
print(vao.split('/')[-1], 'đang', [round(v) for v in co], end=' ')
if len(sys.argv) > 6:
    dich = list(map(float, sys.argv[6:9]))
    them = float(sys.argv[9]) if len(sys.argv) > 9 else 1
    dich = [min(253, v * sum(co) / sum(dich) * them) for v in dich]
    # Đường cong giữ nguyên hai đầu đen, trắng; chỉ kéo phần giữa về màu muốn có.
    bang = []
    for a, b in zip(co, dich):
        g = math.log(b / 255) / math.log(a / 255)
        bang += [round(255 * (v / 255) ** g) for v in range(256)]
    m = Image.new('L', (im.width * 2, im.height * 2), 0)
    ImageDraw.Draw(m).ellipse([2 * v for v in (x - r, y - r, x + r, y + r)], fill=255)
    m = m.resize(im.size, Image.BOX).filter(ImageFilter.GaussianBlur(max(1, r * .015)))
    # Dây nằm đè lên ngọc: điểm bạc hồng đậm màu thì giữ nguyên.
    dam = im.convert('HSV').getchannel('S').point(lambda v: 255 if v < 60 else max(0, 255 - (v - 60) * 12))
    im = Image.composite(im.point(bang), im, ImageChops.multiply(m, dam))
    print('thành', [round(v) for v in tb(im)])
    im.save(ra, optimize=True)
else:
    print()
