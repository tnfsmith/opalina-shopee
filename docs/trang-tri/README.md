# Nguồn thiết kế các mẫu trang trí

**Bộ 9 Ảnh mới:** đọc [quy tắc ảnh sản phẩm](QUY-TAC-ANH-SAN-PHAM.md) và [chuẩn đã duyệt T75](CHUAN-BO-9-ANH.md) trước khi dựng, chạy [kiem-bo.py](kiem-bo.py) trước khi trình. Bóng phải bám đúng món; kiểm ở cỡ điện thoại và cỡ thật. Hướng dẫn xuất khung bên dưới mô tả công cụ hiện hành, không có nghĩa plugin đã áp dụng T75.

Kế hoạch, tiến độ và quyết định: [`../PLAN-TRANG-TRI.md`](../PLAN-TRANG-TRI.md). Thư mục này không vào file zip phát hành. Khung mà plugin dùng nằm ở `assets/frames/`, được xuất ra từ đây.

| Tệp | Là gì |
|---|---|
| `logo.js` | Logo chuẩn vẽ bằng nét, đo từ ảnh logo chủ shop gửi 2026-12-24 |
| `frames.js` | Bản vẽ của năm mẫu `vong`, `lua`, `dem`, `xuan`, `trang`, mỗi mẫu năm loại ảnh: `cover`, `photo`, `trio`, `shop`, `wide`. Đơn vị: 1200 = cạnh ảnh vuông. Mẫu thứ sáu `tach` (Nền Trắng Tách Nền) dùng chung khung với `trang`, khai báo trong `pack.py`. Mẫu thứ bảy `chin` (Bộ 9 Ảnh) có loại ảnh riêng: `cover`, `view`, `close`, `angles`, `pair`, `spec`, `size`, `chain`, `gift`, `care` |
| `jobs.json`, `render.py`, `cut.php` | Vẽ ảnh mẫu trên ảnh sản phẩm thật, cắt thành từng JPG trong `out/` để xem |
| `export.py`, `overlay.php` | Xuất khung nền trong suốt cho plugin: 2000 px cạnh ảnh vuông, WebP không mất nét; bản `-s` để xem trước |
| `slots.js`, `pack.py` | Xuất vị trí ảnh, chữ, biểu tượng thành `assets/frames/frames.json`. Tên mẫu, dịp dùng và lời banner nằm trong `pack.py` |
| `img/qua.webp`, `qua-moi.webp`, `qua3d/` | Ảnh gói quà của mẫu `chin` và cảnh 3D để dựng lại nó. Hai bản: không có GRA (bạc trơn, đá quý, ngọc trai) và có giấy, thẻ GRA (Moissanite) |
| `img/giay-gra.webp`, `img/the-gra.webp` | Giấy và thẻ GRA từ ảnh chủ shop gửi 2026-12-25. Đã làm mờ mã QR, địa chỉ web và số giấy. Không đưa bản chưa làm mờ vào git |
| `img/doji-bia.webp`, `doji-trong.webp` | Phiếu kiểm định DOJILAB từ ảnh chủ shop gửi 2026-12-26, bìa và trang trong. Số phiếu, ngày và phần ghi riêng từng món đã che. Không đưa bản chưa che vào git |
| `img/vom.webp` | Khung vòm và hộp nhẫn ngọc trai, đã thu nhỏ 18% |
| `bia3d/` | Ảnh bìa gian hàng: năm cảnh 3D và tám bộ kiểu phẳng, xuất thành `assets/frames/bia/` |
| `img/hop-ngoc-trai.webp` | Hộp nhung mở có nhẫn ngọc trai, tách nền từ ảnh chủ shop chụp 2026-12-25. Nằm trong ô vòm bên phải ảnh gói quà |
| `img/the-cam-on.webp`, `img/the-bao-hanh.webp` | Thiệp cảm ơn (đã cắt bỏ dòng số điện thoại) và thẻ bảo hành thật |
| `img/wordmark.png` | Chữ OPALINA của website (thư viện ảnh #1223) |
| `mau-da/` | Đo và sửa màu viên đá của ảnh tách nền theo ảnh chuẩn, lời dặn cho Codex. Cách dùng: [mục 24 của kế hoạch](../PLAN-TRANG-TRI.md) |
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
   Chỉ vẽ lại một tấm của mẫu `chin` thì tăng `v` riêng của tấm đó (xem các dòng `kinds['gift'].update`): chỉ tấm đó phải ghép lại. Chỉ bản của một dòng hàng đổi thì tăng `v` trong `for` của dòng đó.
   Tăng `v` ở đâu thì ghi luôn `at` (ngày giờ vẽ lại) và `note` (một câu nói đã đổi gì) ở đó. Trang **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu** dùng chúng để chỉ ra bài còn đăng bản cũ.
4. Bộ ảnh cất trên R2 tự được ghép lại theo số `v` mới ở lần cất sau.
5. Riêng mẫu `chin`: `python -X utf8 export.py chin`, `php overlay.php ../../assets/frames chin0 chin1 chin2 chin3 chin4 chin5 icons`, `git checkout ../../assets/frames/dem/icons.webp ../../assets/frames/xuan/icons.webp`, rồi `pack.py` như trên. Chỉ sửa ảnh gói quà và bảo hành thì `chin2 chin3 chin4`: mỗi ảnh có ba bản theo dòng hàng, nằm ở cả ba tấm. `composer test` báo lỗi nếu còn bản gói quà nào chưa xuất lại. Tấm "Chọn mẫu bạn thích" (`mix`, 2 đến 6 ô) và bản `pha` của gói quà, bảo hành (bài bán cả Moissanite và đá quý) nằm ở `chin4 chin5`: `export.py chin4 chin5`. `overlay.php` cần `-d memory_limit=900M` khi chạy nhiều tấm.
6. Chạy `composer test`, mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho mẫu** xem lại.

**Dựng lại ảnh gói quà** (trong thư mục `qua3d/`, cần card đồ họa, khoảng 3 phút)

1. Sửa cảnh ở `canh.glsl` (hình khối, vị trí, màu) hoặc `dung.html` (chữ thêu, ánh sáng).
   Rồi chạy `python va.py`: nó báo vật nào đâm vào nhau hoặc che nhau. Báo có va chạm thì sửa tiếp, đừng dựng.
2. Xem nhanh: `python dung.py "dung.html?w=700&spp=60&giay=30&sang=.48&ten=thu" 90`. Thêm `&khung=x,y,w,h` (phần của ảnh, từ 0 đến 1) để chỉ dựng một góc.
3. Bản cuối: `python dung.py "dung.html?w=2000&spp=640&giay=170&sang=.48&ten=qua" 260`, kết quả ở `ra/qua.png`.
4. Lưu đủ hai bản `../img/qua.webp`, `qua-moi.webp` (chất lượng 94), rồi xuất lại mẫu `chin` như trên và xem đủ ba khung `gift`, `gift-the`, `gift-moi`.

**Dựng lại ảnh bìa gian hàng** (trong thư mục `bia3d/`, cần card đồ họa, mỗi ảnh khoảng một phút rưỡi, dựng hết 120 ảnh cảnh mất khoảng một tiếng rưỡi)

Mỗi bộ có ba ảnh: `lua`, `lua-2`, `lua-3`. Mỗi ảnh có bốn kiểu: ngang, vuông, ảnh bìa, đứng.

| Tệp | Là gì |
|---|---|
| `canh.json` | Mười cảnh: năm cảnh gốc `lua`, `ngoc`, `tet`, `hong`, `dem` và năm cảnh đổi màu `bien`, `da`, `mai`, `oai`, `khuya`. Mỗi cảnh ghi màu, đèn, bệ, hoa, ngọc, món nào đứng ở đâu. Cảnh ghi `goc` thì lấy phần còn thiếu của cảnh đó. Khóa `b2`, `b3` là cách bày của ảnh thứ hai, thứ ba. Khóa `vuong`, `bia`, `the` bên trong chỉ dùng cho kiểu ảnh đó |
| `canh.glsl`, `dung.html` | Phần dựng hình: lụa, đá, vàng, ngọc trai, hoa. Món hàng là ảnh tách nền thật, có bóng đổ |
| `mon.py` | Cắt sát ảnh tách nền của món hàng vào `mon/`, ghi rộng cao vào `mon/mon.json`. Thư mục này không vào git |
| `hong.py` | Nắn màu dây chuyền ngọc trai xuyên tâm bạc hồng (ảnh 2124–2126) theo ảnh chụp nền trắng 2127. Ảnh chụp trên website bị ngả vàng vì đèn. `mon.py` tự gọi |
| `lo.py` | Dựng nhiều ảnh nối nhau. Ảnh đã có thì bỏ qua, nên dừng giữa chừng chạy lại vẫn tiếp được |
| `bia.js` | Tên, dịp dùng, lời đặt sẵn, chỗ đặt logo và chữ. `THU` là thứ tự các bộ trên trang quản trị |
| `bia.py` | `xem`: ghép thử có chữ. `xuat`: xuất vào `assets/frames/bia/`. `to`: ghép mọi ảnh của một bộ phẳng lên một tờ để xem nhanh |

1. `python mon.py <thư mục ảnh tách nền trong suốt>`.
2. Xem nhanh: `python lo.py xem tet-2 tet-3`, kết quả ở `qua3d/ra/thu-….png`. Chỉ làm vài kiểu thì đặt `KIEU="vuong bia"` (`ngang`, `vuong`, `bia`, `the`).
3. Bản cuối: `python lo.py ban tet-2 tet-3`. Dựng lại ảnh đã có thì đặt `LAI=1`. Kết quả ở `qua3d/ra/bia-<ảnh>.png`, có thêm `-vuong`, `-bia`, `-the`. Chạy hai lượt cùng lúc là vừa sức máy.
4. `python bia.py xem`, xem lại, rồi `python bia.py xuat`, rồi `pack.py` như trên.

**Bộ ảnh bìa kiểu phẳng** (không cần card đồ họa, cả 12 bộ khoảng năm phút)

| Tệp | Là gì |
|---|---|
| `phang.js` | Ảnh thứ nhất của tám bộ `suong`, `than`, `su`, `phan`, `reu`, `vang`, `luoi`, `giay`: màu nền, món hàng, nhãn, chữ, logo của từng kiểu ảnh. Cách ghi nằm ở đầu tệp. Nhãn muốn có màu riêng từng món thì thêm `mau`, xem bộ `suong` |
| `bo.js` | Ảnh thứ hai, thứ ba của tám bộ đó, và bốn bộ đổi màu `cham`, `lam`, `kem`, `tim`. Bộ đổi màu ghi `goc` (bộ gốc), màu mới và `doi` (đổi món nào sang món nào). Nhãn tự đi theo món |
| `soi.py` | Tìm chỗ chữ, nhãn, logo, món hàng đè nhau hoặc sát mép; ở ảnh bìa shop thì xem món có nằm dưới nút của Shopee không, nền có đủ đậm cho chữ trắng không, chữ trong nhãn màu có dễ đọc không |

1. Sửa `phang.js` hoặc `bo.js`. Thêm món mới thì chạy lại `python mon.py <thư mục ảnh tách nền trong suốt>`.
2. `python soi.py <bộ>` tới khi in ra **Đạt**.
3. `python bia.py xem <bộ>`, xem ảnh trong `../exp/`, rồi `python bia.py xuat <bộ>`, rồi `pack.py` như trên. Chỉ làm một kiểu ảnh thì đặt biến `KIEU=shop`.
4. Thêm bộ mới thì thêm tên vào `THU` trong `bia.js`. Quên thì lệnh báo ngay.
5. Mọi tên bộ, số ảnh, cỡ tệp có bài kiểm tra trong `tests/Unit/StyleWatchTest.php`.

Phông chữ: Work Sans và Lora trong `assets/fonts/`, giấy phép OFL, có đủ dấu tiếng Việt.
