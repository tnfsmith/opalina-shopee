# python -B -X utf8 docs/trang-tri/t77/nen.py <ảnh Codex> <ảnh ra> [số độ xoay màu đá]
# Đưa nền gần trắng về trắng tuyệt đối để không hiện ô vuông quanh món hàng. Giữ nguyên bóng và bạc dưới mức 238.
import sys

from PIL import Image

THAP, CAO = 238, 251

im = Image.open(sys.argv[1]).convert('RGB')
bang = [v if v <= THAP else min(255, round(THAP + (v - THAP) * (255 - THAP) / (CAO - THAP))) for v in range(256)]
im = im.point(bang * 3)
# Bạc hơi ám hồng, ám vàng thì đưa về xám trung tính. Điểm có màu đá (độ đậm trên 60) giữ nguyên.
nhat = im.convert('HSV').getchannel('S').point(lambda v: 255 if v < 26 else max(0, round((60 - v) * 255 / 34)))
im = Image.composite(im.convert('L').convert('RGB'), im, nhat)
# Viên đá lệch góc màu so với ảnh chuẩn thì xoay lại vài độ, chỉ ở điểm có màu.
if len(sys.argv) > 3:
    h, s, v = im.convert('HSV').split()
    xoay = round(float(sys.argv[3]) * 256 / 360)
    moi = Image.merge('HSV', (h.point([(k + xoay) % 256 for k in range(256)]), s, v)).convert('RGB')
    im = Image.composite(moi, im, s.point([max(0, min(255, round((k - 40) * 255 / 40))) for k in range(256)]))
# Mép ảnh phải trắng hẳn, bóng không được chạm mép.
w, h = im.size
mep = [im.getpixel((x, y)) for x in range(w) for y in (0, h - 1)] + [im.getpixel((x, y)) for y in range(h) for x in (0, w - 1)]
xau = [p for p in mep if min(p) < 253]
print(sys.argv[2], im.size, 'mép chưa trắng:', len(xau))
im.save(sys.argv[2], optimize=True)
