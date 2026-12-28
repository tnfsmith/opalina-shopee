# Đổi màu viên đá trong một ảnh tách nền cho khớp ảnh chuẩn. Ngoài vùng đá, từng điểm ảnh giữ nguyên.
#   python -X utf8 ghep.py cat  viec-1486.json <thư mục ảnh> <thư mục làm việc>   cắt sát từng viên để gửi Codex
#   python -X utf8 ghep.py ghep viec-1486.json <thư mục ảnh> <thư mục làm việc>   ghép viên đã tô lại, khớp màu, lưu tệp `ra`
# Giữa hai bước: đưa <viên>/target.png và colour.png cho Codex với lời dặn trong loi-dan.txt, lưu kết quả thành <viên>.png.
import json
import os
import sys

from PIL import Image, ImageChops, ImageDraw, ImageFilter

K = 1024  # cạnh khung làm việc của một viên


def trang(im):
    im = im.convert('RGBA')
    nen = Image.new('RGBA', im.size, (255, 255, 255, 255))
    nen.alpha_composite(im)
    return nen.convert('RGB')


def dem(cap):
    """Số điểm theo từng mức của ba màu, cộng dồn các cặp (ảnh, vùng)."""
    h = [[0] * 256 for _ in range(3)]
    for c, m in cap:
        x = c.histogram(m)
        for i in range(3):
            for j in range(256):
                h[i][j] += x[i * 256 + j]
    return h


def khop(a, b):
    """Bảng đổi từng mức của a sang b, làm trơn để không vỡ sắc độ."""
    def don(h):
        t, s, o = sum(h), 0, []
        for x in h:
            s += x
            o.append(s / t)
        return o
    a, b, o, j = don(a), don(b), [], 0
    for i in range(256):
        while j < 255 and b[j] < a[i]:
            j += 1
        o.append(j)
    return [sum(o[max(0, min(255, i + k))] for k in range(-6, 7)) / 13 for i in range(256)]


def ve(d, h, mau):
    """Một hình: bốn số là khung bầu dục, danh sách điểm là đa giác."""
    if len(h) == 4 and not isinstance(h[0], list):
        d.ellipse(h, fill=mau)
    else:
        d.polygon([tuple(p) for p in h], fill=mau)


def kin(q):
    """Lấp các lỗ nằm trọn trong vùng đá, như mặt đá phản sáng trắng."""
    n = Image.new('L', (q.width + 2, q.height + 2), 0)
    n.paste(q.point(lambda v: 255 if v > 128 else 0), (1, 1))
    ImageDraw.floodfill(n, (0, 0), 128)
    return ImageChops.lighter(q, n.crop((1, 1, q.width + 1, q.height + 1)).point(lambda v: 255 if v == 0 else 0))


def lech(t, n, da):
    """Codex đẩy lệch khung bao nhiêu điểm: dò trên phần bạc, ngoài vùng đá."""
    bac = Image.new('L', (K, K), 255)
    ve(ImageDraw.Draw(bac), da, 0)
    bac = bac.filter(ImageFilter.MinFilter(31)).resize((256, 256)).resize((512, 512))
    t, n, tot = t.convert('L').resize((512, 512)), n.convert('L').resize((512, 512)), None
    for dx in range(-5, 6):
        for dy in range(-5, 6):
            h = ImageChops.difference(t, ImageChops.offset(n, dx, dy)).histogram(bac)
            e = sum(j * c for j, c in enumerate(h)) / sum(h)
            if tot is None or e < tot[0]:
                tot = (e, dx * 2, dy * 2)
    return tot


def mau(viec, thu):
    """Các viên trong ảnh chuẩn, vùng đá trừ chấu. `viec` là tệp việc, hoặc một loại đá trong mau-chuan.json."""
    r = trang(Image.open(os.path.join(thu, viec['chuan'])))
    o = []
    for v in viec['mau']:
        c = r.crop(v['khung']).resize((900, 900), Image.LANCZOS)
        m = Image.new('L', c.size, 0)
        d = ImageDraw.Draw(m)
        d.ellipse(v['da'], fill=255)
        for b in v['chau']:
            d.rectangle(b, fill=0)
        o.append((c, m))
    return o


def main():
    lenh, tep, thu, lam = sys.argv[1:5]
    viec = json.load(open(tep, encoding='utf8'))
    goc = Image.open(os.path.join(thu, viec['anh'])).convert('RGBA')
    cu, vien = trang(goc), {k: (tuple(v['khung']), v['da'], v) for k, v in viec['vien'].items()}
    kho = json.load(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'mau-chuan.json'), encoding='utf8'))
    loai = {v.get('loai') for _, _, v in vien.values()}  # viên ghi `loai` thì lấy màu ở mau-chuan.json
    chuan = {x: mau(kho[x] if x else viec, thu) for x in loai}

    if lenh == 'cat':
        for k, (khung, _, v) in vien.items():
            hai = chuan[v.get('loai')]
            to = Image.new('RGB', (728 * len(hai) - 8, 720), 'white')
            for i, (c, _) in enumerate(hai):
                to.paste(c.resize((720, 720), Image.LANCZOS), (728 * i, 0))
            os.makedirs(os.path.join(lam, k), exist_ok=True)
            cu.crop(khung).resize((K, K), Image.LANCZOS).save(os.path.join(lam, k, 'target.png'))
            to.save(os.path.join(lam, k, 'colour.png'))
        return

    hc, moi, vung = {x: dem(c) for x, c in chuan.items()}, cu.copy(), Image.new('L', goc.size, 0)
    chua = [k for k in vien if not os.path.exists(os.path.join(lam, k + '.png'))]
    if len(chua) == len(vien):
        sys.exit('Chưa có viên nào tô lại, không lưu.')
    if chua:
        print('Giữ nguyên, chưa có ảnh tô lại:', ', '.join(chua))
    for k, (khung, da, v) in vien.items():
        if k in chua:
            continue
        t = cu.crop(khung).resize((K, K), Image.LANCZOS)
        n = trang(Image.open(os.path.join(lam, k + '.png'))).resize((K, K), Image.LANCZOS)
        e, dx, dy = lech(t, n, da)
        print(f'{k}: Codex lệch khung {dx},{dy} điểm, phần bạc khác {e:.1f}')
        n = ImageChops.offset(n, dx, dy)
        # Vùng đá: điểm có màu ở ảnh cũ hoặc ảnh mới, nằm trong đa giác, đã lấp lỗ.
        o = Image.new('L', (K, K), 0)
        ve(ImageDraw.Draw(o), da, 255)
        dam = [i.convert('HSV').getchannel('S') for i in (n, t)]
        q = ImageChops.multiply(ImageChops.lighter(*[s.point(lambda v: 255 if v > 38 else 0) for s in dam]), o)
        q = q.resize((512, 512)).filter(ImageFilter.MaxFilter(15)).filter(ImageFilter.MinFilter(15)).filter(ImageFilter.MedianFilter(5))
        q = q.resize((K, K), Image.BILINEAR)
        for h in v.get('them', []):  # mặt đá trắng chạm chấu, phải chỉ tay
            ve(ImageDraw.Draw(q), h, 255)
        for h in v.get('bo', []):  # chấu bị ánh màu đá
            ve(ImageDraw.Draw(q), h, 0)
        q = ImageChops.multiply(kin(q) if v.get('kin') else q, o)
        hn, bang = dem([(n, q.point(lambda v: 255 if v > 128 else 0))]), []
        for i in range(3):
            d = khop(hn[i], hc[v.get('loai')][i])
            bang += [round(j + (d[j] - j) * v.get('do_khop', viec['do_khop'])) for j in range(256)]
        # Điểm gần như không màu (bạc, bóng chấu) giữ nguyên, nếu không mép chấu bị ám cam.
        s = n.convert('HSV').getchannel('S').point(lambda v: max(0, min(255, round((v - 40) * 255 / 70))))
        n = Image.composite(n.point(bang), n, s)
        c = khung[2] - khung[0]
        m = q.filter(ImageFilter.GaussianBlur(3)).resize((c, c), Image.LANCZOS)
        moi.paste(n.resize((c, c), Image.LANCZOS), khung[:2], m)
        vung.paste(m, khung[:2])
    kq = goc.copy()
    kq.paste(moi.convert('RGBA'), (0, 0), vung.point(lambda v: 255 if v else 0))
    kq.putalpha(goc.getchannel('A'))
    khac = ImageChops.multiply(ImageChops.difference(goc.convert('RGB'), kq.convert('RGB')).convert('L'), vung.point(lambda v: 0 if v else 255))
    if khac.getbbox():
        sys.exit('Có điểm ngoài vùng đá bị đổi, không lưu.')
    kq.save(os.path.join(lam, viec['ra']), optimize=True)
    print('Đã lưu', viec['ra'], '– ngoài vùng đá không đổi điểm nào')


main()
