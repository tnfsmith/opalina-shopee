# Nguồn thiết kế ba mẫu trang trí

Kế hoạch, tiến độ và quyết định: [`../PLAN-TRANG-TRI.md`](../PLAN-TRANG-TRI.md). Thư mục này không vào file zip phát hành.

| Tệp | Là gì |
|---|---|
| `frames.js` | Bản vẽ của mọi mẫu, mỗi mẫu một đối tượng (`LUA`, `DEM`, `XUAN`), mỗi loại ảnh một hàm trả về SVG: `cover`, `photo`, `trio`, `shop`, `wide`. Đơn vị: 1200 = cạnh ảnh vuông |
| `jobs.json` | Danh sách ảnh cần vẽ: mẫu, loại, ảnh sản phẩm, dòng hàng |
| `render.py`, `cut.php` | Vẽ bằng Microsoft Edge chạy ẩn (một tiến trình, khoảng 10 giây), rồi cắt thành từng JPG trong `out/`. Cần PHP có GD |
| `img/wordmark.png` | Chữ OPALINA của website (thư viện ảnh #1223) |
| `xem-mau/` | Trang chủ shop dùng để duyệt. Mở `index.html` bằng trình duyệt |

Vẽ lại:

1. Chép ảnh gốc từ thư viện website vào `img/`, bỏ `OPL-` ở đầu và `-scaled` ở cuối: `OPL-RG-MSW-7-2-scaled.jpg` → `RG-MSW-7-2.jpg`. Tên và tâm món hàng trong ảnh nằm ở hằng `PH` của `frames.js`. Ảnh JPG trong `img/` không đưa vào git.
2. `python -X utf8 render.py` (thêm `lua`, `cover`… để chỉ vẽ một phần), rồi `php cut.php`.

Phông chữ lấy từ Google Fonts lúc vẽ: Lora và Be Vietnam Pro, cả hai theo giấy phép OFL, có đủ dấu tiếng Việt.
