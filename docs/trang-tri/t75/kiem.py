"""Kiểm tra bộ duyệt T75 tại chỗ, không ghi tệp hoặc gửi ảnh."""
from argparse import ArgumentParser
from hashlib import sha256
from pathlib import Path
from runpy import run_path
from zipfile import ZipFile

from PIL import Image, ImageChops

ROOT = Path(__file__).resolve().parent
OUT = ROOT / 'duyet'
OLD = ROOT.parent / 't74' / 'duyet'
RENDER = ROOT / 'local' / 'kiem-lai'
measure = run_path(str(ROOT.parent / 'mau-da' / 'do.py'))['do']
# Hộp đo theo tọa độ trên JPEG 2.000 px, chỉ lấy vùng đá.
stones = {
    1: [(558, 985, 943, 1362), (1077, 935, 1454, 1304)],
    3: [(372, 863, 898, 1380), (1100, 856, 1635, 1382)],
    4: [(710, 430, 1290, 1000)],
    5: [(849, 1220, 1149, 1534), (1180, 980, 1536, 1280)],
    6: [(314, 453, 852, 865), (1120, 453, 1680, 865)],
    7: [(1298, 835, 1780, 1400)],
}


def check(ok, message):
    if not ok:
        raise ValueError(message)


def verify(local):
    hashes = set()
    for i in range(1, 10):
        if i == 2 and not local:
            continue
        name = f'{i:02}.jpg'
        path = OUT / name
        data = path.read_bytes()
        digest = sha256(data).digest()
        check(digest not in hashes and len(data) < 2_000_000, name)
        hashes.add(digest)
        with Image.open(path) as im:
            im.load()
            check(im.size == (2000, 2000) and im.format == 'JPEG', name)
            if i == 4:
                # Đo ở ngang tâm viên, so với hai vạch thước 710 và 1290.
                xs = [x for x in range(500, 1500) if im.getpixel((x, 720))[0] - im.getpixel((x, 720))[2] > 50]
                check(xs and abs(min(xs) - 710) <= 8 and abs(max(xs) - 1290) <= 8, 'Lệch thước')
            if i in stones:
                with Image.open(ROOT.parent / 't73' / 'duyet' / name) as base:
                    # JPEG nén lại có sai số nhỏ. Bảo vệ logo, tên và bảng thông số.
                    regions = [(0, 0, 2000, 350), (0, 1690, 2000, 2000)] if i == 1 else [(1620, 0, 2000, 250)]
                    if i == 4:
                        regions.append((0, 1100, 2000, 2000))
                    for box in regions:
                        diff = ImageChops.difference(im.crop(box), base.crop(box))
                        check(max(v for _, v in diff.getextrema()) < 30, 'Kiểm lại chữ, thước hoặc logo: ' + name)
        for box in stones.get(i, []):
            m = measure(str(path) + '@' + ','.join(map(str, box)))
            check(m and abs(m['goc'] - 39) <= 10 and abs(m['sang'] - 140) <= 40, 'Kiểm màu: ' + name)
            print(name, box, round(m['goc'], 1), m['sang'])
        if local:
            check((data == (OLD / name).read_bytes()) == (i in (2, 8, 9)), 'Sai phạm vi: ' + name)
            check(data == (RENDER / name).read_bytes(), 'Khác bản dựng lại: ' + name)
    if local:
        check((OUT / 'tong-quan.jpg').read_bytes() == (RENDER / 'tong-quan.jpg').read_bytes(), 'Sai bảng duyệt')
        with ZipFile(ROOT / 'Opalina-1544-T75.zip') as z:
            check(sorted(z.namelist()) == [f'{i:02}.jpg' for i in range(1, 10)], 'Sai danh sách ZIP')
            for name in z.namelist():
                check(z.read(name) == (OUT / name).read_bytes(), 'Sai tệp ZIP: ' + name)
    print('Đạt:', len(hashes), 'JPEG khác nhau.')


if __name__ == '__main__':
    parser = ArgumentParser()
    parser.add_argument('--local', action='store_true', help='Kiểm thêm ảnh đeo, bộ T74, bản dựng lại và ZIP trên máy chủ shop')
    verify(parser.parse_args().local)
