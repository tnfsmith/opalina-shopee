"""python -B -X utf8 docs/trang-tri/t78/diu-anh.py <ảnh> <ảnh ra> <phần giữ lại> <x0,y0,x1,y1>...

Làm dịu màu đá hắt lên bạc ở ngoài các viên đá (mỗi viên một khung), để bạc không giống tráng men. Độ sáng giữ nguyên.
"""
import sys

from PIL import Image, ImageDraw, ImageFilter

im = Image.open(sys.argv[1]).convert('RGB')
m = Image.new('L', im.size, 255)
for k in sys.argv[4:]:
    ImageDraw.Draw(m).ellipse([int(v) for v in k.split(',')], fill=0)
xam = im.convert('L').convert('RGB')
Image.composite(Image.blend(xam, im, float(sys.argv[3])), im, m.filter(ImageFilter.GaussianBlur(1))).save(sys.argv[2], optimize=True)
