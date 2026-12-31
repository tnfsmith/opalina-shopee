"""python -B -X utf8 docs/trang-tri/t87/xo-day.py <mã mặt dây> [mã khác …]

Xỏ mặt dây đã duyệt (T79, tấm 03) vào dây mắc xích 1 li đã duyệt (T80, #2740, tấm 03).
Mắt dây cắt từ ảnh dây của bộ T80, nối thành sợi rồi uốn theo đường võng, đi sau thanh khoen. Mặt dây không đổi một điểm ảnh nào.
Cỡ dây tính theo cỡ đá: dây 1 mm, đá đúng số li của món. Ra nguon/<mã>-day.jpg, khổ 2000 × 1640, nền trắng.
"""
import json
import math
import sys
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw, ImageFilter

O = Path(__file__).resolve().parent
KHO = json.loads((O / '../t79/mon.json').read_text('utf8'))
# Tâm mắt dây, tâm hai khoen nối hai bên nó, trên ảnh 1536 × 1024. Dây dày 1 mm ứng với 98 px.
TAM, TRAI, PHAI, DAY = (272, 488), (176, 455), (369, 521), 98
# Đáy đường võng (y trên ảnh nguồn mặt dây), góc ở mép khoen và góc khi đã lên cao, tính bằng độ.
KIEU = {'PC': (300, 520, 8, 60), 'PF': (290, 520, 8, 60), 'PFN': (290, 520, 8, 60), 'PP': (292, 700, 14, 60)}
CAO, NEN = 1640, 'white'


def soi_day(cd, dai):
    """Sợi dây thẳng nằm ngang, phóng gấp đôi cỡ sẽ dùng. Bắt đầu từ giữa một mắt dây."""
    im = Image.open(O / '../t80/nguon/2740/n3.png').convert('RGB')
    goc = math.degrees(math.atan2(PHAI[1] - TRAI[1], PHAI[0] - TRAI[0]))
    nhip = math.hypot(PHAI[0] - TRAI[0], PHAI[1] - TRAI[1])
    gx, gy = (TRAI[0] + PHAI[0]) / 2, (TRAI[1] + PHAI[1]) / 2
    im = im.rotate(goc, Image.BICUBIC, center=(gx, gy), fillcolor=NEN)
    don = im.crop((round(gx - nhip / 2), round(gy) - 72, round(gx + nhip / 2), round(gy) + 72))
    # Bóng mềm có sẵn dưới dây được giữ, chỉ cho tan hết trước mép cắt.
    tan = Image.new('L', don.size, 0)
    for y in range(don.height):
        tan.paste(min(255, min(y, don.height - 1 - y) * 14), (0, y, don.width, y + 1))
    don = Image.composite(don, Image.new('RGB', don.size, NEN), tan)
    don = don.resize((round(nhip * cd * 2), round(144 * cd * 2)), Image.LANCZOS)
    day = Image.new('RGB', (dai * 2 + don.width * 2, don.height), NEN)
    for x in range(-(don.width // 2), day.width, don.width):
        day.paste(don, (x, 0))
    return day


def uon(day, cac):
    """Uốn sợi dây theo đường võng, bên trái soi gương bên phải."""
    tong = {}
    p, gua = day.load(), day.height / 2
    for i in range(len(cac) * 2):
        x, y, g = cac[i // 2]
        ux, uy = math.cos(g), -math.sin(g)
        x, y = x + (i % 2) * .5 * ux, y + (i % 2) * .5 * uy
        for j in range(day.height):
            n = (j + .5 - gua) / 2
            q = (int(x - n * uy), int(y + n * ux))
            r = p[i, j]
            t = tong.get(q)
            if t is None:
                tong[q] = [r[0], r[1], r[2], 1]
            else:
                t[0] += r[0]
                t[1] += r[1]
                t[2] += r[2]
                t[3] += 1
    ra = Image.new('RGB', (2000, CAO), NEN)
    v = ra.load()
    for (x, y), (r, g, b, k) in tong.items():
        if 1000 <= x < 2000 and 0 <= y < CAO:
            v[x, y] = v[1999 - x, y] = (r // k, g // k, b // k)
    return ra


def duong(x0, y0, g0, g1, cong, dai):
    """Các điểm cách đều 1 px trên nửa phải của đường dây, kèm góc dốc."""
    x, y, o = x0, y0, []
    for s in range(dai):
        g = math.radians(g0 * min(1, s / 60) + (g1 - g0) * (1 - math.exp(-max(0, s - 60) / cong)))
        o.append((x, y, g))
        x, y = x + math.cos(g), y - math.sin(g)
    return o


def lam(ma, co=None):
    """co: số li khác với món gốc, ví dụ 1547:4 là mặt dây xanh lá bản 4 li."""
    mon = KHO['mon'][ma]
    k = KHO['kieu'][mon['kieu']]
    li = float(co or mon['size'].split()[0])
    y_vong, than, g0, g1 = KIEU[mon['kieu']]
    mat = Image.open(O / f'../t79/nguon/{ma}/n3.png').convert('RGB')
    x_da = (k['vien'][0] + k['vien'][1]) / 2
    px_mm = (k['vien'][1] - k['vien'][0]) / li
    cx, cy0, cw, ch = k['cat']
    # Mặt dây cao 1290 px tính cả khoen, chân bóng ở sát đáy khung.
    ty = 1330 / ch
    dx, dy = 1000 - x_da * ty, CAO - 10 - (cy0 + ch) * ty
    lop = mat.transform((2000, CAO), Image.AFFINE, (1 / ty, 0, -dx / ty, 0, 1 / ty, -dy / ty), Image.BICUBIC, fillcolor=NEN)

    cac = [q for q in duong(1000, y_vong * ty + dy, g0, g1, 260, 2600) if q[1] > -120]
    day = uon(soi_day(px_mm * ty / DAY, len(cac)), cac)

    # Phần khoen che dây: từ mép trái tới mép phải của khoen ở từng hàng.
    che = Image.new('L', lop.size, 0)
    ve, p = ImageDraw.Draw(che), lop.convert('L').load()
    for y in range(int(dy + 80 * ty), int(than * ty + dy)):
        if y < 0:
            continue
        xs = [x for x in range(700, 1300) if p[x, y] < 238]
        if xs:
            ve.line((xs[0], y, xs[-1], y), fill=255)
    che = che.filter(ImageFilter.GaussianBlur(1))
    # Dây tối dần khi luồn vào sau khoen. Nền trắng quanh dây không bị tối theo.
    toi = che.filter(ImageFilter.GaussianBlur(16)).point(lambda v: 255 - v * 90 // 255)
    co_day = day.convert('L').point(lambda v: 255 if v < 246 else 0).filter(ImageFilter.GaussianBlur(1))
    day = Image.composite(ImageChops.multiply(day, Image.merge('RGB', [toi] * 3)), day, co_day)
    ra = Image.composite(lop, ImageChops.multiply(day, lop), che)
    ra.save(O / f'nguon/{ma}{"-" + co if co else ""}-day.jpg', quality=95, subsampling=0)
    print(ma, 'dây dày', round(px_mm * ty), 'px')


for ma in sys.argv[1:]:
    lam(*ma.split(':'))
