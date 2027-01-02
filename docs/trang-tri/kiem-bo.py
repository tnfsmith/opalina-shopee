"""Kiểm một Bộ 9 Ảnh bất kỳ trước khi trình chủ shop, không cần biết AI nào làm ảnh.

python -B -X utf8 docs/trang-tri/kiem-bo.py <thư mục ảnh> [--ma 1544] [--da CIT] [--ra <thư mục ra>]

Ảnh tên 01.jpg … 09.jpg, hoặc <mã>-01.jpg … khi có --ma. --da là mã đá trong chuan-9-anh.json.
--ra chép bộ đạt thành <mã>-01.jpg …, đúng tên trang Bộ ảnh đã duyệt cần. Tấm 10 (bảng size) có thì chép theo.

Máy không chấm được: bóng có tự nhiên không, bạc có thật không, số chấu, dáng món, tấm 02 và 08. Các việc đó phải xem bằng mắt.
"""
import argparse
import json
import sys
from hashlib import sha256
from pathlib import Path

from PIL import Image

GOC = Path(__file__).resolve().parent
CHUAN = json.loads((GOC / 'chuan-9-anh.json').read_text(encoding='utf8'))
sys.path.insert(0, str(GOC / 'mau-da'))
from do import do  # noqa: E402


def lech_logo(im, cho):
    """Khác logo gốc bao nhiêu, thang 0–255."""
    x, y, rong, cao = CHUAN['logo'][cho]['khung']
    nho = (56, round(56 * cao / rong))
    with Image.open(GOC.parents[1] / CHUAN['logo'][cho]['tep']) as mau:
        a = mau.convert('L').resize(nho, Image.BOX).tobytes()
    b = im.crop((x, y, x + rong, y + cao)).convert('L').resize(nho, Image.BOX).tobytes()
    return sum(abs(i - j) for i, j in zip(a, b)) / len(a)


def vien_trang(im):
    """Phần viền ảnh có màu trắng, 0–1."""
    n = im.resize((100, 100), Image.BOX)
    diem = [n.getpixel(p) for i in range(100) for p in ((i, 0), (i, 99), (0, i), (99, i))]
    return sum(min(d) >= CHUAN['nen_trang']['sang_tu'] for d in diem) / len(diem)


def do_dam(im):
    """Độ đậm của viên đá ở tấm 03, 0–1. Bạc phản màu đá thì nhạt dưới 0,35 nên không tính."""
    n = im.copy()
    n.paste((255, 255, 255), (1600, 0, 2000, 300))  # logo
    hsv = n.resize((600, 600), Image.LANCZOS).convert('HSV').tobytes()
    dam = sorted(s / 255 for s in hsv[1::3] if s >= 0.35 * 255)
    return dam[len(dam) // 2] if dam else 0


def kiem(tep_cua, da=''):
    """Danh sách lỗi của bộ ảnh; rỗng là đạt phần máy đo được."""
    loi, da_co, anh = [], {}, CHUAN['anh']
    for so, tam in CHUAN['tam'].items():
        so, tep = int(so), tep_cua(int(so))
        if not tep.exists():
            loi.append(f'thiếu tấm {so:02} ({tam["viec"]})')
            continue
        du_lieu = tep.read_bytes()
        bam = sha256(du_lieu).hexdigest()
        if bam in da_co:
            loi.append(f'tấm {so:02} trùng tấm {da_co[bam]:02}')
        da_co[bam] = so
        if len(du_lieu) >= anh['nang_toi_da']:
            loi.append(f'tấm {so:02} nặng {len(du_lieu) / 1e6:.2f} MB, phải dưới {anh["nang_toi_da"] / 1e6:.0f} MB')
        with Image.open(tep) as im:
            if im.format != anh['loai'] or im.size != (anh['canh'],) * 2:
                loi.append(f'tấm {so:02} là {im.format} {im.width} × {im.height}, phải là {anh["loai"]} {anh["canh"]} × {anh["canh"]}')
                continue
            im = im.convert('RGB')
        if tam['logo'] and lech_logo(im, tam['logo']) > CHUAN['logo']['lech_toi_da']:
            loi.append(f'tấm {so:02} thiếu logo Opalina, logo lệch chỗ hoặc không phải logo gốc')
        if tam['nen_trang'] and vien_trang(im) < CHUAN['nen_trang']['vien_trang_it_nhat']:
            loi.append(f'tấm {so:02} nền chưa trắng')
        mau = CHUAN['da'].get(da) if so == 3 else None
        if mau and mau['goc'] is not None:
            k = do(str(tep))
            if not k:
                loi.append(f'tấm 03 không thấy màu {mau["ten"]}')
                continue
            goc = (k['goc'] - mau['goc'] + 180) % 360 - 180
            if abs(goc) > CHUAN['da']['lech_goc']:
                loi.append(f'tấm 03 màu đá lệch {goc:+.0f}° so với {mau["ten"]} chuẩn')
            if not mau['sang'][0] <= k['sang'] <= mau['sang'][1]:
                loi.append(f'tấm 03 đá {"tối" if k["sang"] < mau["sang"][0] else "sáng"} hơn {mau["ten"]} chuẩn')
            if do_dam(im) < mau['dam']:
                loi.append(f'tấm 03 đá nhạt hơn {mau["ten"]} chuẩn')
    return loi


if __name__ == '__main__':
    p = argparse.ArgumentParser()
    p.add_argument('thu_muc', type=Path)
    p.add_argument('--ma', default='')
    p.add_argument('--da', default='', choices=['', *(k for k, v in CHUAN['da'].items() if isinstance(v, dict))])
    p.add_argument('--ra', type=Path)
    c = p.parse_args()

    def tep_cua(so):
        ten = c.thu_muc / f'{so:02}.jpg'
        return ten if ten.exists() or not c.ma else c.thu_muc / f'{c.ma}-{so:02}.jpg'

    loi = kiem(tep_cua, c.da)
    if loi:
        sys.exit(f'{c.ma or c.thu_muc.name} chưa đạt:\n- ' + '\n- '.join(loi))
    if c.ra:
        if not c.ma:
            sys.exit('Cần --ma để đặt tên tệp.')
        c.ra.mkdir(parents=True, exist_ok=True)
        for so in range(1, 11):
            if tep_cua(so).exists():
                (c.ra / f'{c.ma}-{so:02}.jpg').write_bytes(tep_cua(so).read_bytes())
    print(f'{c.ma or c.thu_muc.name}: đạt phần máy đo. Còn phải xem bằng mắt: bóng, bạc, số chấu, dáng món, tấm 02, tấm 08'
          + ('.' if c.da and CHUAN['da'][c.da]['goc'] is not None else ', màu đá.'))
