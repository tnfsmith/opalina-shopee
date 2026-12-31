"""python -B -X utf8 docs/trang-tri/t82/nen.py <ảnh Codex> <ảnh ra> [--ngoc=x,y,r;x,y,r] [--sac=232,221,209] [--vang=196,150,74]

Làm nền trắng tuyệt đối, đưa bạc về xám trung tính và đưa mọi viên ngọc về cùng một sắc.
--ngoc: tâm và bán kính từng viên ngọc trên ảnh gốc. --sac: sắc ngọc muốn có; độ sáng lấy theo chính ảnh.
--vang: sắc viên ngọc soi lên lòng vỏ bạc. Phần này không bị kéo hẳn về xám.
Hình, vệt bóng, ánh xà cừ giữ nguyên.
"""
import math
import sys

from PIL import Image, ImageChops, ImageDraw, ImageFilter

THAP, CAO = 243, 251
co = {a.split('=')[0]: a.split('=')[1] for a in sys.argv[3:]}
ngoc = [tuple(map(float, v.split(','))) for v in co.get('--ngoc', '').split(';') if v]
vang = [float(v) for v in co.get('--vang', '').split(',') if v]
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


# 1. Bạc: các điểm xám đậm vừa, ngoài viên ngọc và ngoài phần soi màu ngọc.
# Ảnh có phần đó thì tách theo độ đậm màu, mép chuyển mềm.
do_mau = im.convert('HSV').getchannel('S').filter(ImageFilter.GaussianBlur(1))
la_bac = do_mau.point(lambda s: max(0, min(255, (75 - s) * 7))) if vang else Image.new('L', im.size, 255)
sang = im.convert('L').point(lambda v: 255 if 70 < v < 185 else 0)
bac = ImageChops.multiply(ImageChops.multiply(sang, ImageChops.invert(vung(ngoc, 1.04))), la_bac.point(lambda v: 255 if v > 200 else 0))
kl = tb(im, bac)
im = Image.composite(im.point(cong(kl, [sum(kl) / 3] * 3)), im, la_bac)
# Vệt tối trên bạc: khử màu hẳn, để cân bạc không làm đen ngả xanh.
toi = im.convert('L').point(lambda v: 255 if v < 110 else max(0, 255 - (v - 110) * 6))
im = Image.composite(im.convert('L').convert('RGB'), im, ImageChops.multiply(ImageChops.multiply(toi, la_bac), ImageChops.invert(vung(ngoc, 1.02))))
# Bạc và bóng còn ngả xanh sau khi cân: kéo thêm về xám.
im = Image.composite(Image.blend(im, im.convert('L').convert('RGB'), .6), im, ImageChops.multiply(la_bac, ImageChops.invert(vung(ngoc, 1.02))))
if vang:
    long_vang = ImageChops.multiply(ImageChops.invert(la_bac), ImageChops.invert(vung(ngoc, 1.0, 1.5)))
    dang = tb(im, long_vang)
    # Lòng vỏ là bạc soi màu viên ngọc, không phải mạ vàng: bớt một phần màu cho ra ánh bạc.
    soi = im.point(cong(dang, vang))
    im = Image.composite(Image.blend(soi, soi.convert('L').convert('RGB'), .3), im, long_vang)
    print('  lòng vỏ', [round(k) for k in dang], '→', [round(k) for k in tb(im, long_vang)])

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
