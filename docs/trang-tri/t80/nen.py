# python -B -X utf8 docs/trang-tri/t80/nen.py <ảnh Codex> <ảnh ra> [--lat] [--dam] [--bac=x,y,r]
# Đưa nền gần trắng về trắng tuyệt đối. Khác t77/nen.py: không khử màu, vì ngọc trai và bạc hồng có màu nhạt phải giữ.
# --dam: tăng tương phản cho dây bạc trơn, để không chìm vào nền trắng. Trắng giữ nguyên trắng.
# --bac: dây bạc hơi ngả vàng thì đưa về xám trung tính, chừa viên ngọc có tâm x, y và bán kính r trên ảnh gốc.
# --lat: lật ngang, chỉ dùng cho dây xuyên tâm vì hai bên giống hệt nhau.
import sys

from PIL import Image, ImageDraw, ImageFilter, ImageOps

THAP, CAO = 243, 251

im = Image.open(sys.argv[1]).convert('RGB')
for a in sys.argv:
    if a.startswith('--bac='):
        x, y, r = map(float, a[6:].split(','))
        m = Image.new('L', im.size, 215)
        ImageDraw.Draw(m).ellipse((x - r, y - r, x + r, y + r), fill=0)
        im = Image.composite(im.convert('L').convert('RGB'), im, m.filter(ImageFilter.GaussianBlur(2)))
if '--lat' in sys.argv:
    im = ImageOps.mirror(im)
im = im.point([v if v <= THAP else min(255, round(THAP + (v - THAP) * (255 - THAP) / (CAO - THAP))) for v in range(256)] * 3)
if '--dam' in sys.argv:
    im = im.point([round(255 * (v / 255) ** 1.55) for v in range(256)] * 3)
goc = [im.getpixel(p) for p in ((2, 2), (im.width - 3, 2), (2, im.height - 3), (im.width - 3, im.height - 3))]
print(sys.argv[2], im.size, 'bốn góc', goc)
im.save(sys.argv[2], optimize=True)
