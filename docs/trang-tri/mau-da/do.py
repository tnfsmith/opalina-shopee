# Đo màu đá của ảnh tách nền, để thấy ngay ảnh nào lệch màu so với ảnh chuẩn cùng loại đá.
#   python -X utf8 do.py <ảnh chuẩn> <ảnh cần xem> [ảnh cần xem …]
# Chỉ tính điểm có màu (độ đậm trên 0,2), nên bạc, bóng sáng trắng và nền không ảnh hưởng.
# Đá không màu (Moissanite trắng) thì đừng dùng: gần như không có điểm nào để tính.
import math
import os
import sys

from PIL import Image

LECH_GOC, LECH_SANG = 10, 40  # quá mức này thì phải xem lại bằng mắt


def do(tep):
    im = Image.open(tep).convert('RGBA')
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


if __name__ == '__main__':
    if len(sys.argv) < 2:
        sys.exit('python -X utf8 do.py <ảnh chuẩn> <ảnh cần xem> …')
    chuan = do(sys.argv[1])
    print(f'{"ảnh":34s} góc màu   đậm   sáng giữa   phần tối')
    for t in sys.argv[1:]:
        k = do(t)
        if not k:
            print(f'{os.path.basename(t)[:34]:34s} không đủ điểm có màu')
            continue
        goc = (k['goc'] - chuan['goc'] + 180) % 360 - 180
        loi = [c for c, d in ((f'góc màu lệch {goc:+.0f}°', abs(goc) > LECH_GOC), (f'sáng lệch {k["sang"] - chuan["sang"]:+d}', abs(k['sang'] - chuan['sang']) > LECH_SANG)) if d]
        print(f'{os.path.basename(t)[:34]:34s} {k["goc"]:6.0f}° {k["dam"]:6.2f} {k["sang"]:8d} {k["toi"]:11d}   {"XEM LẠI: " + ", ".join(loi) if loi else ("chuẩn" if t == sys.argv[1] else "khớp")}')
