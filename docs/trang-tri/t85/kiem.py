"""python -B -X utf8 docs/trang-tri/t85/kiem.py <mã> <thư mục chứa 01.jpg…09.jpg> [thư mục ra]

Kiểm chín tấm trước khi tải lên trang Bộ ảnh đã duyệt: khổ, loại, dung lượng, tấm trùng.
Có thư mục ra thì chép thành <mã>-01.jpg … <mã>-09.jpg, đúng tên trang đó cần. Tấm 10 (bảng size) có thì chép theo.
"""
import sys
from hashlib import sha256
from pathlib import Path

from PIL import Image

ma, bo = sys.argv[1], Path(sys.argv[2])
ra = Path(sys.argv[3]) if len(sys.argv) > 3 else None
da_co, loi, tep_ra = {}, [], []
for i in range(1, 11):
    tep = bo / f'{i:02}.jpg'
    if not tep.exists():
        if i < 10:
            loi.append(f'thiếu tấm {i:02}')
        continue
    du_lieu = tep.read_bytes()
    bam = sha256(du_lieu).hexdigest()
    if bam in da_co:
        loi.append(f'tấm {i:02} trùng tấm {da_co[bam]:02}')
    da_co[bam] = i
    with Image.open(tep) as im:
        im.load()
        if im.format != 'JPEG' or im.size[0] != im.size[1] or not 1200 <= im.size[0] <= 2000 or len(du_lieu) >= 2_000_000:
            loi.append(f'tấm {i:02} sai loại, sai khổ hoặc quá nặng')
    tep_ra.append((f'{ma}-{i:02}.jpg', du_lieu))
if loi:
    sys.exit(f'{ma} chưa đạt: ' + '; '.join(loi))
if ra:
    ra.mkdir(parents=True, exist_ok=True)
    for ten, du_lieu in tep_ra:
        (ra / ten).write_bytes(du_lieu)
print(f'{ma} đạt, {len(tep_ra)} tấm, {sum(len(d) for _, d in tep_ra) / 1e6:.1f} MB')
