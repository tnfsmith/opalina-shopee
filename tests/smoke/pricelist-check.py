"""Checks the files pricelist.php wrote: real workbooks, the right sheets, every row as wide as its header.

    python3 tests/smoke/pricelist-check.py bang-gia.xlsx bang-gia-nang-cao.xlsx
"""
import re
import sys
import zipfile
import xml.etree.ElementTree as ET

NS = {'m': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
WANT = [['Bảng giá'], ['Bảng giá', 'Sản phẩm', 'Phân loại']]


def column(ref):
    n = 0
    for letter in re.sub(r'\d', '', ref):
        n = n * 26 + ord(letter) - 64
    return n


for path, want in zip(sys.argv[1:], WANT, strict=True):
    with zipfile.ZipFile(path) as book:
        assert book.testzip() is None, path
        names = [s.get('name') for s in ET.fromstring(book.read('xl/workbook.xml')).findall('m:sheets/m:sheet', NS)]
        assert names == want, (path, names)
        for i, name in enumerate(names, 1):
            rows = []
            for row in ET.fromstring(book.read(f'xl/worksheets/sheet{i}.xml')).findall('m:sheetData/m:row', NS):
                rows.append({column(c.get('r')): ''.join(c.itertext()) for c in row.findall('m:c', NS)})
            head = next(k for k, row in enumerate(rows) if 'ID sản phẩm' in row.values())
            data = rows[head + 1:]
            assert data, (path, name, 'không có dòng nào')
            assert all(max(row) <= max(rows[head]) for row in data if row), (path, name)
            print('ok ', path.rsplit('/', 1)[-1], '|', name, '|', len(rows[head]), 'cột |', len(data), 'dòng')
            if name == 'Sản phẩm':
                category = [k for k, title in rows[head].items() if title == 'Ngành hàng'][0]
                assert any(row.get(category) for row in data), 'Không có tên ngành hàng nào'
