# Nguồn thiết kế các mẫu trang trí

Kế hoạch, tiến độ và quyết định: [`../PLAN-TRANG-TRI.md`](../PLAN-TRANG-TRI.md). Thư mục này không vào file zip phát hành. Khung mà plugin dùng nằm ở `assets/frames/`, được xuất ra từ đây.

| Tệp | Là gì |
|---|---|
| `logo.js` | Logo chuẩn vẽ bằng nét, đo từ ảnh logo chủ shop gửi 2026-12-24 |
| `frames.js` | Bản vẽ của năm mẫu `vong`, `lua`, `dem`, `xuan`, `trang`, mỗi mẫu năm loại ảnh: `cover`, `photo`, `trio`, `shop`, `wide`. Đơn vị: 1200 = cạnh ảnh vuông. Mẫu thứ sáu `tach` (Nền Trắng Tách Nền) dùng chung khung với `trang`, khai báo trong `pack.py` |
| `jobs.json`, `render.py`, `cut.php` | Vẽ ảnh mẫu trên ảnh sản phẩm thật, cắt thành từng JPG trong `out/` để xem |
| `export.py`, `overlay.php` | Xuất khung nền trong suốt cho plugin: 2000 px cạnh ảnh vuông, WebP không mất nét; bản `-s` để xem trước |
| `slots.js`, `pack.py` | Xuất vị trí ảnh, chữ, biểu tượng thành `assets/frames/frames.json`. Tên mẫu, dịp dùng và lời banner nằm trong `pack.py` |
| `img/wordmark.png` | Chữ OPALINA của website (thư viện ảnh #1223) |
| `xem-mau/` | Trang chủ shop dùng để duyệt bốn mẫu đầu. Mở `index.html` bằng trình duyệt. Mẫu `trang` xem ở Kho mẫu của plugin |

Cần: Windows có Microsoft Edge, Python, Node, PHP có GD. Edge chạy ẩn, mỗi lần một tiến trình.

**Vẽ thử một mẫu**

1. Chép ảnh gốc từ thư viện website vào `img/`, bỏ `OPL-` ở đầu và `-scaled` ở cuối: `OPL-RG-MSW-7-2-scaled.jpg` → `RG-MSW-7-2.jpg`. Tên và tâm món hàng trong ảnh nằm ở hằng `PH` của `frames.js`. Ảnh JPG trong `img/` không đưa vào git.
2. `python -X utf8 render.py` (thêm `vong`, `cover`… để chỉ vẽ một phần), rồi `php cut.php`.

**Đưa bản vẽ mới vào plugin** (chạy trong thư mục này)

1. `python -X utf8 export.py` (tự chạy cả `slots.js`)
2. `php overlay.php ../../assets/frames vong lua dem xuan trang shop wide icons`
   Chỉ thêm hoặc sửa một mẫu: `python -X utf8 export.py trang`, rồi `php overlay.php ../../assets/frames trang shop wide`. Các mẫu khác giữ nguyên tệp.
3. Sửa mẫu có sẵn thì tăng số `v` trong `pack.py` (thêm mẫu mới thì không cần), rồi chạy `python -X utf8 pack.py ../../assets/frames`. Số `v` mới làm plugin coi ảnh đã đóng khung trước đó là bản cũ, cần đổi lại.
4. Bộ ảnh cất trên R2 tự được ghép lại theo số `v` mới ở lần cất sau.
5. Chạy `composer test`, mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho mẫu** xem lại.

Phông chữ: Work Sans và Lora trong `assets/fonts/`, giấy phép OFL, có đủ dấu tiếng Việt.
