# Đo màu đá của ảnh tách nền, để thấy ngay ảnh nào lệch màu so với ảnh chuẩn cùng loại đá.
#   python -X utf8 do.py <ảnh chuẩn> <ảnh cần xem> [ảnh cần xem …]
# Chỉ tính điểm có màu (độ đậm trên 0,2), nên bạc, bóng sáng trắng và nền không ảnh hưởng.
# Ảnh có hộp nhung, da tay hay nhiều loại đá thì phải chỉ đúng viên: <ảnh>@x0,y0,x1,y1 là khung bầu dục quanh viên đá.
#   python -X utf8 do.py --viec <tệp việc> <thư mục ảnh> [ảnh mới]   đo từng viên trong tệp việc, so với ảnh chuẩn của loại đá đó
# Đá không màu (Moissanite trắng) thì đừng dùng: gần như không có điểm nào để tính.
import json
import math
import os
import sys

from PIL import Image, ImageChops, ImageDraw

LECH_GOC, LECH_SANG = 10, 40  # quá mức này thì phải xem lại bằng mắt


def do(tep):
    tep, _, o = tep.partition('@')
    im = Image.open(tep).convert('RGBA')
    if o:
        o = [int(v) for v in o.split(',')]
        im = im.crop(o)
        m = Image.new('L', im.size, 0)
        ImageDraw.Draw(m).ellipse([0, 0, im.width - 1, im.height - 1], fill=255)
        im.putalpha(ImageChops.multiply(im.getchannel('A'), m))
    im.thumbnail((900, 900), Image.LANCZOS)
    hsv, xam, mo = im.convert('RGB').convert('HSV').tobytes(), im.convert('L').tobytes(), im.getchannel('A').tobytes()
    x = y = dam = 0.0
    sang = []
    for i, a in enumerate(mo):
        s = hsv[3 * i + 1]
        if a < 250 or s < 51:
            continue
        g, v = hsv[3 * i] / 255 * 2 * math.pi, hsv[3 * i + 2]
        x += math.cos(g) * s * v
        y += math.sin(g) * s * v
        dam += s / 255
        sang.append(xam[i])
    if len(sang) < 200:
        return None
    sang.sort()
    n = len(sang)
    return {'goc': math.degrees(math.atan2(y, x)) % 360, 'dam': dam / n, 'sang': sang[n // 2], 'toi': sang[n // 10]}


def xem(k, chuan):
    """Chỗ lệch quá mức so với ảnh chuẩn, để trống là khớp."""
    goc = (k['goc'] - chuan['goc'] + 180) % 360 - 180
    return ', '.join(c for c, d in ((f'góc màu lệch {goc:+.0f}°', abs(goc) > LECH_GOC), (f'sáng lệch {k["sang"] - chuan["sang"]:+d}', abs(k['sang'] - chuan['sang']) > LECH_SANG)) if d)


def dong(ten, k, loi):
    print(f'{ten[:34]:34s} {k["goc"]:6.0f}° {k["dam"]:6.2f} {k["sang"]:8d} {k["toi"]:11d}   {loi}')


def cac_vien(tep, thu, moi):
    """Từng viên trong một tệp việc của ghep.py."""
    viec = json.load(open(tep, encoding='utf8'))
    kho = json.load(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'mau-chuan.json'), encoding='utf8'))
    anh = moi or os.path.join(thu, viec['anh'])
    for ten, v in viec['vien'].items():
        c, x, y = (v['khung'][2] - v['khung'][0]) / 1024, v['khung'][0], v['khung'][1]
        da = v['da'] if not isinstance(v['da'][0], list) else [f(p[i] for p in v['da']) for f in (min, max) for i in (0, 1)]
        k = do(anh + '@' + ','.join(str(round(d * c + (y if i % 2 else x))) for i, d in enumerate(da)))
        if not k:
            print(f'{ten:34s} không đủ điểm có màu')
            continue
        loi = xem(k, do(os.path.join(thu, kho[v['loai']]['chuan'] if 'loai' in v else viec['chuan'])))
        dong(f'{ten} ({v.get("loai", "chuẩn")})', k, 'XEM LẠI: ' + loi if loi else 'khớp')


if __name__ == '__main__':
    if len(sys.argv) < 2:
        sys.exit('python -X utf8 do.py <ảnh chuẩn> <ảnh cần xem> …')
    print(f'{"ảnh":34s} góc màu   đậm   sáng giữa   phần tối')
    if sys.argv[1] == '--viec':
        cac_vien(sys.argv[2], sys.argv[3], sys.argv[4] if len(sys.argv) > 4 else '')
        sys.exit()
    chuan = do(sys.argv[1])
    for t in sys.argv[1:]:
        k = do(t)
        if not k:
            print(f'{os.path.basename(t)[:34]:34s} không đủ điểm có màu')
            continue
        loi = xem(k, chuan)
        dong(os.path.basename(t), k, 'XEM LẠI: ' + loi if loi else ('chuẩn' if t == sys.argv[1] else 'khớp'))
