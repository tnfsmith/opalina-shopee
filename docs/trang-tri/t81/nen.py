"""python -B -X utf8 docs/trang-tri/t81/nen.py <ảnh Codex> <ảnh ra> [--ngoc=x,y,r;x,y,r] [--sac=232,221,209]

Làm nền trắng tuyệt đối, đưa bạc về xám trung tính và đưa mọi viên ngọc về cùng một sắc.
--ngoc: tâm và bán kính từng viên ngọc trên ảnh gốc. --sac: sắc ngọc muốn có; độ sáng lấy theo chính ảnh.
Hình, vệt bóng, ánh xà cừ giữ nguyên.
"""
import math
import sys

from PIL import Image, ImageChops, ImageDraw, ImageFilter

THAP, CAO = 243, 251
co = {a.split('=')[0]: a.split('=')[1] for a in sys.argv[3:]}
ngoc = [tuple(map(float, v.split(','))) for v in co.get('--ngoc', '').split(';') if v]
sac = list(map(float, co.get('--sac', '232,221,209').split(',')))
im = Image.open(sys.argv[1]).convert('RGB')


def vung(tron, ti=1.0, mem=0.0):
    m = Image.new('L', (im.width * 2, im.height * 2), 0)
    for x, y, r in tron:
        r *= ti
        ImageDraw.Draw(m).ellipse([2 * v for v in (x - r, y - r, x + r, y + r)], fill=255)
    m = m.resize(im.size, Image.BOX)
    return m.filter(ImageFilter.GaussianBlur(mem)) if mem else m


def tb(anh, m):
    kq = []
    for k in anh.split():
        h = k.histogram(m)
        kq.append(sum(v * n for v, n in enumerate(h)) / max(1, sum(h)))
    return kq


def cong(tu, den):
    """Đường cong giữ nguyên đen và trắng, kéo phần giữa từ màu này sang màu kia."""
    bang = []
    for a, b in zip(tu, den):
        g = math.log(b / 255) / math.log(a / 255)
        bang += [round(255 * (v / 255) ** g) for v in range(256)]
    return bang


# 1. Bạc: các điểm xám đậm vừa, ngoài viên ngọc và ngoài phần đen của xà cừ.
sang = im.convert('L').point(lambda v: 255 if 70 < v < 185 else 0)
bac = ImageChops.multiply(sang, ImageChops.invert(vung(ngoc, 1.04)))
kl = tb(im, bac)
im = im.point(cong(kl, [sum(kl) / 3] * 3))
# Phần đen của xà cừ và vệt tối trên bạc: khử màu hẳn, để cân bạc không làm đen ngả xanh.
toi = im.convert('L').point(lambda v: 255 if v < 110 else max(0, 255 - (v - 110) * 6))
im = Image.composite(im.convert('L').convert('RGB'), im, ImageChops.multiply(toi, ImageChops.invert(vung(ngoc, 1.02))))

# 2. Ngọc: từng viên về cùng một sắc. Nắp bạc trong vòng tròn không có màu nên không bị đổi.
for v in ngoc:
    m = vung([v], .8)
    dang = tb(im, m)
    dich = [min(253, s * sum(dang) / sum(sac)) for s in sac]
    mau = im.convert('HSV').getchannel('S').filter(ImageFilter.GaussianBlur(1.2)).point(lambda s: max(0, min(255, (s - 5) * 28)))
    # Nửa sắc riêng, nửa sắc chung: bớt đốm cam giữa viên mà vẫn còn ánh ngọc.
    xam = im.convert('L')
    sang_tb = sum(dang) / 3
    deu = Image.merge('RGB', [xam.point(cong([sang_tb], [d])) for d in dich])
    doi = Image.blend(im.point(cong(dang, dich)), deu, .5)
    im = Image.composite(doi, im, ImageChops.multiply(vung([v], 1.01, max(1, v[2] * .012)), mau))
    print('  ngọc', [round(k) for k in dang], '→', [round(k) for k in tb(im, m)])

# 3. Nền gần trắng thành trắng.
im = im.point([v if v <= THAP else min(255, round(THAP + (v - THAP) * (255 - THAP) / (CAO - THAP))) for v in range(256)] * 3)
goc = [im.getpixel(p) for p in ((2, 2), (im.width - 3, 2), (2, im.height - 3), (im.width - 3, im.height - 3))]
print(sys.argv[2], im.size, 'bạc', [round(k) for k in kl], 'góc', goc)
im.save(sys.argv[2], optimize=True)
