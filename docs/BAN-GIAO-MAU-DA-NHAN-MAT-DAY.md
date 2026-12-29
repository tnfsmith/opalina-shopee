# Bàn giao: sửa màu đá 28 ảnh nhẫn và mặt dây

Người giao: Claude Code, 2026-12-28. Người nhận: Codex. Đọc [`AGENTS.md`](../AGENTS.md) và [`PLAN-TRANG-TRI.md`](PLAN-TRANG-TRI.md) mục 24 trước, rồi làm theo tệp này.

**T68 đã xong ngày 2026-12-29.** Chủ shop đã duyệt 1481, 1483 và 2165. Đã sửa 42 viên trên 28 ảnh, lưu đủ 28 PNG trong `da-duyet/` và cập nhật 28 ảnh nguồn trong R2. Không bỏ qua ảnh nào. Ảnh 1505 được sửa thêm vì nhìn nhạt và xám hơn 2144 của cùng món.

**Bàn giao cho phiên sau:** Không tải ảnh, dựng kho hay bấm Cập nhật lại. [PR #85](https://github.com/tnfsmith/opalina-shopee/pull/85) ghi nhận kết quả, tệp việc và ảnh đối chiếu. Chủ shop quyết định gộp. Không đổi mã hay phiên bản plugin. Các mục 3–8 bên dưới là quy trình đã dùng, không phải danh sách chờ làm.

| Nhóm | Ảnh nguồn trên R2 | Kết quả đang đăng |
|---|---:|---|
| A và 1505 | 17 | Đã ghi đủ 14 dòng xem trước, gồm 11 bài Shopee và 9 sản phẩm website. Không có dòng nào báo lỗi. |
| B | 5 | Cập nhật mẫu báo 0 trên cả hai sàn. Ảnh mới đã có trong kho. |
| C | 6 | Cập nhật mẫu báo 0 trên cả hai sàn. Ảnh mới đã có trong kho. |

**Shopee Sync → Ghép 2 sàn → tab Bản nháp** báo “Đã ghi” đủ 14/14 dòng, không có lỗi khuyến mãi. Một dòng có thể ghi cho cả hai sàn. **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu** báo 0 bài Shopee và 0 sản phẩm website cần cập nhật.

Đã xem ảnh 11 bài trong Kênh Người Bán. Đã đối chiếu danh sách ảnh trước và sau qua WooCommerce Store API: 28 tấm mới đúng vị trí trên 9 sản phẩm, cả 28 tệp trả về HTTP 200. Cả 12 sản phẩm website giữ nguyên số ảnh. Bảng dưới ghi riêng kết quả từng sàn, không phải số ảnh nguồn.

| Món | Website: mã sản phẩm (số tấm thay) | Shopee: mã bài đã thay ảnh |
|---|---|---|
| Nhẫn Moissanite xanh lá | #1520 (5) | 50213280233 |
| Nhẫn Amethyst | #1522 (5) | 41232265724 |
| Nhẫn Garnet | #1523 (1) | 53363312635 |
| Mặt dây 3 cánh Amethyst | #1533 (1) | 40682354426 |
| Mặt dây 4 cánh Amethyst | #1534 (1) | 57513540992 |
| Mặt dây 3 cánh xanh lá | #1537 (5) | 51313538626, 45613575647 |
| Mặt dây 4 cánh xanh lá | #1538 (5) | 52613543244, 57913555765 |
| Mặt dây 5 li xanh lá | #1547 (4) | 45163612220 |
| Mặt dây 3 cánh Garnet | #1555 (1) | 47813341874 |

Không cần ghi lên website cho #1521, #1535, #1536 hoặc lên Shopee cho bài Citrine 50263321906: không có tấm cần thay trong bộ đang đăng. Nhóm B và C chỉ thay ảnh nguồn trong kho.

Sáu ảnh hộp nhung được chuyển sang JPG bằng cách nén của plugin, giữ kích thước đã duyệt. Mỗi JPG dưới 0,9 MB. Bản PNG vẫn ở `da-duyet/`.

**Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho ảnh R2:** ảnh chụp chủ shop cung cấp xác nhận **Đủ 2.415/2.415 ảnh ghép lúc 13:52 ngày 29/12/2026**, đủ 7 mẫu, 3,3 GB, tấm lớn nhất 1,9 MB. Bốn tấm Nền Trắng Tách Nền còn thiếu ở lần đếm 2.411 đã xong. Kho có 3.273 ảnh, gồm 2.415 ảnh đang dùng và 858 ảnh của cách ghép cũ được giữ lại.

**Kiểm thử khi kết phiên:** PHP 8.3.37, bật GD và PDO SQLite cho lần chạy này. `composer test` qua đủ 590 bài, 77.969 phép kiểm, không bỏ qua bài nào. `composer phpcs` và `composer phpstan` đều qua trên 242 tệp. Không cài thêm thư viện vào plugin.

### Kiểm tra ảnh đã duyệt

Đã kiểm lại 28 ảnh đúng tên, đúng kích thước và không đổi điểm ảnh ngoài khung ghép. Trong 42 viên đã sửa, 40 viên đo khớp, hai viên được kiểm thêm bằng mắt như ghi dưới bảng. Hai lần sửa riêng sau góp ý của chủ shop dùng [tệp việc lượt hai](trang-tri/mau-da/nhan-mat-day/sua-mau-lan-2/): bỏ chấm đỏ trên 1481 và sửa sáu chấu của 2165, giữ bề mặt bạc thật dưới chân đá. Không dùng bản hộc đá bóng của 2165.

![28 ảnh so trước và sau với màu chuẩn, mỗi ảnh nhiều đá trích một viên](trang-tri/mau-da/nhan-mat-day/truoc-sau-nhan-mat-day.webp)

| Ảnh | Góc màu sau sửa | Độ đậm | Sáng giữa |
|---|---:|---:|---:|
| 1481 | 149° | 0,69 | 42 |
| 1483 | 274° | 0,58 | 74 |
| 1505 | 138° | 0,72 | 44 |
| 1506 | 150° | 0,67 | 43 |
| 1515 | 143° | 0,71 | 51 |
| 2127 | 275° | 0,61 | 75 |
| 2135 | 148° | 0,69 | 43 |
| 2139 | 273° | 0,60 | 71 |
| 2142 | 6° | 0,83 | 37 |
| 2144 | 146° | 0,68 | 45 |
| 2147 | 141° | 0,67 | 47 |
| 2149 | 147° | 0,66 | 46 |
| 2156 | 271° | 0,59 | 58 |
| 2159 | 270° | 0,64 | 71 |
| 2165 | 7° | 0,84 | 41 |
| 2173 | 149° | 0,71 | 60 |
| 2176 | 150° | 0,68 | 44 |

Cả 17 viên đo bằng `do.py --viec` đều báo khớp. Đã soi cạnh ảnh chuẩn và kiểm mép chấu sau khi ghép.

| Ảnh | Viên đá | Góc màu sau sửa | Độ đậm | Sáng giữa |
|---|---|---:|---:|---:|
| 2134 | Mặt 4 cánh | 144° | 0,68 | 48 |
| 2134 | Mặt 3 cánh | 148° | 0,60 | 47 |
| 2172 | Nhẫn | 153° | 0,72 | 51 |
| 2172 | Mặt 4 cánh | 149° | 0,66 | 45 |
| 2172 | Mặt 3 cánh | 146° | 0,64 | 45 |
| 2172 | Bông tai 1 | 149° | 0,68 | 50 |
| 2172 | Bông tai 2 | 149° | 0,70 | 48 |
| 2128 | Nhẫn | 273° | 0,67 | 57 |
| 2128 | Mặt 4 cánh | 275° | 0,65 | 71 |
| 2128 | Mặt 3 cánh | 272° | 0,65 | 63 |
| 2128 | Bông tai 1 | 275° | 0,61 | 66 |
| 2128 | Bông tai 2 | 277° | 0,62 | 67 |
| 2166 | Nhẫn | 6° | 0,81 | 39 |
| 2166 | Mặt 3 cánh | 5° | 0,84 | 34 |
| 2166 | Bông tai 1 | 7° | 0,84 | 37 |
| 2166 | Bông tai 2 | 7° | 0,83 | 42 |
| 2168 | Citrine | 38° | 0,80 | 131 |
| 2168 | Moissanite xanh lá | 153° | 0,70 | 49 |
| 2168 | Amethyst | 275° | 0,61 | 70 |
| 2175 | Nhẫn trong hộp | 145° | 0,67 | 52 |
| 2157 | Nhẫn trong hộp | 273° | 0,59 | 90 |
| 2158 | Nhẫn trong hộp | 279° | 0,61 | 79 |
| 2167 | Nhẫn trong hộp | 7° | 0,84 | 34 |
| 2170 | Nhẫn trong hộp | 6° | 0,84 | 33 |
| 2163 | Nhẫn trong hộp | 38° | 0,73 | 156 |

Nhẫn 2172 và Moissanite xanh lá 2168 lệch góc màu khoảng 12–13°. Đã xem lại cạnh ảnh chuẩn và thấy cùng màu. Giữ nguyên mặt 4 cánh trong 2166, Garnet và Moissanite trắng trong 2168.

## 1. Kết quả cần có

Đá trong ảnh nhẫn và mặt dây cùng màu với ảnh bông tai đã chỉnh. Chỉ viên đá đổi màu. Bạc, chấu, đá trắng viền, dây, hộp nhung, bố cục giữ nguyên từng điểm ảnh. Ảnh mới có trên website và Shopee.

Màu chuẩn do chủ shop chốt ngày 2026-12-28, **không so với ảnh chụp gốc** vì ảnh chụp bị ám màu:

| Loại | Đá | Ảnh chuẩn | Góc màu | Độ đậm | Sáng giữa |
|---|---|---|---|---|---|
| MSG | Moissanite xanh lá | 2098 | 141° | 0,72 | 47 |
| AME | Amethyst (tím) | 2087 | 279° | 0,63 | 63 |
| GAR | Garnet (đỏ) | 2094 | 8° | 0,86 | 40 |
| CIT | Citrine (vàng) | 2091 | 39° | 0,76 | 140 |

![44 viên đá trước khi sửa, cạnh ảnh chuẩn](trang-tri/mau-da/nhan-mat-day/44-vien-truoc-khi-sua.webp)

## 2. Tệp nằm ở đâu

| Thứ | Chỗ |
|---|---|
| Ảnh đang dùng, **lấy bản này làm gốc** | `D:/AI services & Customers/opalina-anh-nen-trang/tach-nen/jpg/`. Đã đối chiếu dung lượng: đúng là bản đang nằm trong kho R2 |
| Ảnh chuẩn | `D:/AI services & Customers/opalina-anh-nen-trang/bong-tai-lam-lai/`, đuôi `-tach-nen.png` |
| Tệp việc từng ảnh | [`docs/trang-tri/mau-da/nhan-mat-day/viec-<mã ảnh>.json`](trang-tri/mau-da/nhan-mat-day/) |
| Lời dặn tô đá | [`docs/trang-tri/mau-da/nhan-mat-day/loi-dan.txt`](trang-tri/mau-da/nhan-mat-day/loi-dan.txt) |
| Công cụ ghép và đo | [`docs/trang-tri/mau-da/ghep.py`](trang-tri/mau-da/ghep.py), [`do.py`](trang-tri/mau-da/do.py), [`mau-chuan.json`](trang-tri/mau-da/mau-chuan.json) |
| Chỗ làm việc | `D:/AI services & Customers/opalina-anh-nen-trang/nhan-mat-day-sua-mau-da/`. Thư mục `vien/` đã có `target.png` và `colour.png` của 44 viên. Ghi tiến độ vào `TIEN-DO.md` |

Hai ảnh 1481 và 1483 dùng bản `-v2.jpg`. **Đừng lấy** ảnh trong `tach-nen/png-trong-suot/`: hai ảnh này ở đó là bản cũ, còn phông trắng cuộn phía sau.

Python cần thư viện Pillow. Máy này có sẵn ở bản Python 3.14; đừng cài thêm gì khi chưa hỏi.

## 3. 28 ảnh, chia bốn nhóm

Số đo dưới đây chỉ tính viên đá. Bảng cũ đo cả ảnh nên tính nhầm màu hộp nhung và bạc.

**Nhóm A: một viên, nền trắng. 16 ảnh, làm trước.**

| Ảnh | Món | Viên đá trước khi sửa | Website | Shopee |
|---|---|---|---|---|
| 1481 | Nhẫn Moissanite xanh lá | ngả vàng 26° | #1520 | 50213280233 |
| 2173 | Nhẫn Moissanite xanh lá | ngả vàng 55°, sáng hơn 61 | #1520 | 50213280233 |
| 2176 | Nhẫn Moissanite xanh lá | ngả vàng 30°, sáng hơn 41 | #1520 | 50213280233 |
| 1506 | Mặt dây 4 cánh, xanh lá | ngả xanh dương 16° | #1536, #1538 | 52613543244, 57913555765 |
| 2135 | Mặt dây 4 cánh, xanh lá | ngả vàng 46°, sáng hơn 64 | #1536, #1538 | 52613543244, 57913555765 |
| 2144 | Mặt dây 3 cánh, xanh lá | ngả vàng 60°, sáng hơn 58 | #1535, #1537 | 51313538626, 45613575647 |
| 1515 | Mặt dây 5 li, xanh lá | ngả vàng 55°, sáng hơn 77 | #1547 | 45163612220 |
| 2147 | Mặt dây 5 li, xanh lá | ngả vàng 41° | #1547 | 45163612220 |
| 2149 | Mặt dây 5 li, xanh lá | ngả vàng 60°, sáng hơn 52 | #1547 | 45163612220 |
| 1483 | Nhẫn Amethyst | ngả hồng 13° | #1522 | 41232265724 |
| 2156 | Nhẫn Amethyst | ngả hồng 45°, có mặt đá ám vàng | #1522 | 41232265724 |
| 2159 | Nhẫn Amethyst | ngả hồng 37° | #1522 | 41232265724 |
| 2127 | Mặt dây 4 cánh Amethyst | ngả hồng 18°, giữa viên có mảng xám | #1534 | 57513540992 |
| 2139 | Mặt dây 3 cánh Amethyst | ngả hồng 30° | #1533 | 40682354426 |
| 2142 | Mặt dây 3 cánh Garnet | sáng hơn 59 | #1555 | 47813341874 |
| 2165 | Nhẫn Garnet | sáng hơn 44 | #1523 | 53363312635 |

**Nhóm B: nhiều viên trong một ảnh. 5 ảnh, làm sau nhóm A.**

| Ảnh | Các viên | Lưu ý | Website | Shopee |
|---|---|---|---|---|
| 2134 | 2134mat4, 2134mat3 | Hai mặt dây xanh lá | #1536, #1538 | 52613543244, 57913555765 |
| 2172 | 2172nhan, mat4, mat3, tai1, tai2 | Cả bộ xanh lá | #1520 | 50213280233 |
| 2128 | 2128nhan, mat4, mat3, tai1, tai2 | Cả bộ Amethyst | #1534 | 57513540992 |
| 2166 | 2166nhan, mat3, tai1, tai2 | Cả bộ Garnet. Viên `2166mat4` đã khớp, giữ nguyên | #1523 | 53363312635 |
| 2168 | 2168cit, 2168msg, 2168ame | **Năm nhẫn, năm loại đá**, mỗi viên một màu chuẩn. `2168cit` đo thì khớp nhưng nhìn nhạt, nửa viên xám, nên vẫn tô. `2168gar` giữ nguyên. Viên Moissanite trắng không đụng tới | #1523 | 53363312635 |

**Nhóm C: nhẫn trong hộp nhung be. 6 ảnh, khó nhất, làm cuối.** 2175 (xanh lá, #1520, 50213280233), 2157 và 2158 (Amethyst, #1522, 41232265724), 2167 và 2170 (Garnet, #1523, 53363312635), 2163 (Citrine, #1521, 50263321906).

- Nhung và bạc trong ảnh này có màu hồng be, công cụ dễ tưởng là đá. Phải sửa `da` thành đường nhiều điểm đi sát viên đá, và thêm `bo` che từng chấu.
- Viên đá chỉ rộng khoảng 130 đến 220 điểm, nên xem ở cỡ thật, đừng phóng quá to rồi chê mờ.
- 2167 và 2170 đo thì khớp, nhưng nhìn tối và ngả nâu hơn ảnh chuẩn. Vẫn tô, và chấm bằng mắt.

**Nhóm D: 1 ảnh 1505** (mặt dây 3 cánh, xanh lá, #1535, #1537). Bản gốc đo khớp nhưng nhìn nhạt và xám rõ khi đặt cạnh ảnh chuẩn và ảnh 2144 đã sửa. Đã tô cùng nhóm A, khoanh sát mép viên và giữ ba chấu. Các bài Shopee tương ứng nằm ở dòng 2144.

Tổng cộng 42 viên cần tô. Hai viên giữ nguyên là `2166mat4` và `2168gar`.

## 4. Cách làm một ảnh

Lệnh chạy ở thư mục gốc của repo, bằng Git Bash.

```bash
G="D:/AI services & Customers/opalina-anh-nen-trang"
L="$G/nhan-mat-day-sua-mau-da/vien"
M=docs/trang-tri/mau-da
```

1. **Tô từng viên.** Mỗi lần một viên: đưa `$L/<viên>/target.png` và `$L/<viên>/colour.png` cho bộ tạo ảnh, kèm lời dặn đã ghép trong `loi-dan.txt`. Lưu kết quả thành `$L/<viên>.png`. Lần tạo trước mất 40 giây đến 2 phút mỗi viên; chạy tối đa hai viên một lúc.
2. **Xem viên vừa tô cạnh `target.png`.** Đủ số chấu, đúng dáng, không thêm chữ, không thêm đá, khung không xê dịch. Sai thì tô lại, tối đa ba lần, vẫn sai thì ghi lại và bỏ qua.
3. **Ghép vào ảnh:** `python -X utf8 $M/ghep.py ghep $M/nhan-mat-day/viec-1481.json "$G" "$L"`
   - Công cụ tự dò khung lệch, kéo màu về gần ảnh chuẩn, chỉ dán trong vùng đá và không lưu nếu có điểm nào ngoài vùng đá bị đổi.
   - Viên nào chưa có ảnh tô lại thì giữ nguyên và báo tên. Xem dòng đó để không sót viên.
   - "Codex lệch khung" quá 6 điểm, hay "phần bạc khác" quá 12, thì tô lại viên đó.
4. **Đo:** `python -X utf8 $M/do.py --viec $M/nhan-mat-day/viec-1481.json "$G" "$L/1481-OPL-RG-MSG-7.png"`. Nên báo **khớp**. Đừng đo cả ảnh, vì bạc và hộp nhung làm sai số.
   - Số đo chỉ để lọc, mắt mới quyết định. Đặt viên đá cạnh `colour.png` ở cùng cỡ mà xem.
   - Góc màu lệch tới 15° mà nhìn cùng màu thì vẫn đạt. Ảnh 2100 đang đăng có một viên lệch 12°.
   - Báo khớp mà nhìn nhạt, xám hay nâu thì chưa đạt.
5. **Phóng to xem mép.** Chấu còn sáng bạc, không ám màu đá. Không có viền sáng quanh viên. Mặt phản sáng trắng không bị cắt ngang.
6. Chưa đạt thì sửa tệp việc rồi ghép lại, không cần tô lại:

| Thấy gì | Sửa gì |
|---|---|
| Còn mảng màu cũ sát mép | Nới `da`, hoặc thêm vùng đó vào `them` |
| Chấu bị ám màu | Thêm hình che chấu vào `bo` |
| Màu quá gắt, ngả nâu | Giảm `do_khop` của viên đó xuống 0,3 |
| Màu còn nhạt | Tăng `do_khop` lên 0,6. Đừng quá 0,7 |

`da`, `them`, `bo` tính trong khung 1024 của viên. Bốn số là khung bầu dục, danh sách điểm là đa giác. `them` và `bo` là danh sách nhiều hình.

7. Chép ảnh đạt vào `nhan-mat-day-sua-mau-da/da-duyet/`, đánh dấu vào `TIEN-DO.md`.

Bộ tạo ảnh hết lượt thì dừng ở đó, ghi giờ mở lại, đừng đổi tài khoản, đừng mua thêm lượt.

## 5. Đưa lên website và Shopee

Dùng Chrome của chủ shop, đã đăng nhập sẵn. Mở thẻ mới, không đụng các thẻ đang mở. Gặp màn hình đăng nhập thì báo chủ shop, không tự nhập mật khẩu.

1. **Trước khi tải ảnh đầu tiên,** mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu**. Cả hai ô "cần cập nhật" phải là 0. Khác 0 thì ghi lại các dòng đó, không bấm cập nhật chúng.
2. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền**, mục "Tải ảnh đã tách nền lên", chọn tệp. Tên tệp phải bắt đầu bằng mã ảnh, giữ nguyên tên công cụ đã đặt.
   - Mỗi lượt khoảng 4 ảnh. Mỗi ảnh mất 10 đến 20 giây.
   - **Chờ dòng "Đang tải … trên …" biến mất và trang tự tải lại rồi mới chuyển trang.** Chuyển sớm là mất ảnh cuối.
   - Tải xong, xem dung lượng bên cạnh mã ảnh đã đổi chưa. Chưa đổi thì tải lại.
   - Plugin tự đổi PNG thành JPG nền trắng. Bản cũ còn trên máy trong `tach-nen/jpg/`, cần quay lại thì tải bản đó lên.
3. Mở lại **Cập nhật mẫu**, xem trước từng dòng: tấm cũ bên trái, tấm mới bên phải. Chỉ được có các sản phẩm ở mục 3. Đúng thì bấm "Cập nhật cả … sản phẩm", ghi vào "Shopee và website".
4. Chờ xong, mở **Shopee Sync → Ghép 2 sàn → tab Bản nháp**. Mỗi dòng phải ghi "Đã ghi". Trang Cập nhật mẫu trở về 0.
5. **Xem ảnh thật:** website ở `https://opalina.vn/wp-json/wc/store/v1/products/<mã sản phẩm>`, Shopee ở Kênh Người Bán. Đừng mở trang sản phẩm trên shopee.vn vì có bước xác minh.
6. Vài phút sau, **Kho ảnh R2** phải ghi "Đủ".

Đưa lên theo từng nhóm A, B, C. Xong và xem xong nhóm trước rồi mới tới nhóm sau.

Nhiều ảnh trong 28 ảnh không nằm trong bộ đang đăng, nên không có dòng nào ở Cập nhật mẫu cũng là bình thường. Ảnh đó vẫn cần có trong kho.

Ảnh có nhãn "Hình thật sản phẩm" và "Cận cảnh viên đá" là ảnh chụp, giữ nguyên.

**Bài đang chạy khuyến mãi:** 45716406951, 57513540992, 51663537608 (Combo, tới 01/01/2027); 51313538626, 45613575647, 52613543244, 57913555765 (Giảm giá sâu, tới 10/01/2027). Shopee từ chối đổi ảnh bài nào thì ghi lại rồi bỏ qua. Không rút sản phẩm khỏi khuyến mãi.

## 6. Không được làm

- Không đổi thứ tự ảnh, không chọn lại ảnh đại diện, không đổi mẫu. Bài bán nhiều sản phẩm dùng chung cài đặt này, đổi một chỗ là mất ảnh chỗ khác.
- Không sửa giá, tồn, tên, mô tả, SKU, phân loại, đơn hàng, quảng cáo, khuyến mãi.
- Không xóa ảnh nào, trên máy, trong Thư viện, trong kho R2 hay trên Shopee.
- Không vẽ lại chữ, số, dấu bạc, giấy kiểm định.
- Không đưa đường dẫn tạm của kho R2, khóa, token hay thông tin người mua vào nhật ký, commit hay lời trả lời.
- Không đẩy thẳng lên `main`, không tự gộp PR, không ra phiên bản mới.

## 7. Lúc nào phải dừng để hỏi chủ shop

- Trang quản trị bắt đăng nhập, hay không mở được Chrome.
- Cập nhật mẫu hiện sản phẩm không có trong mục 3.
- Cùng một ảnh tô lại ba lần vẫn sai dáng hoặc sai số chấu.
- Shopee báo lỗi khác với lỗi khuyến mãi.

Không mở được trình duyệt thì vẫn làm xong mục 4, để ảnh trong `da-duyet/`, rồi báo chủ shop các bước còn lại ở mục 5.

## 8. Xong thì ghi lại

1. Tạo nhánh từ `origin/main`, ví dụ `docs/mau-da-nhan-mat-day`.
2. Cập nhật tệp này: trạng thái, bảng số đo sau khi sửa, ảnh nào bỏ qua và vì sao. Lưu lại các tệp việc đã chỉnh.
3. Đổi T68 trong [`PLAN-TRANG-TRI.md`](PLAN-TRANG-TRI.md) và dòng tương ứng trong [`AGENTS.md`](../AGENTS.md).
4. Thêm một tấm ảnh trước và sau vào `docs/trang-tri/mau-da/nhan-mat-day/`, định dạng webp, dưới 500 KB.
5. Mở PR vào `main`, chờ chủ shop gộp.

## 9. Để ý, nhưng không nằm trong việc này

- Citrine 2161 nhạt và sáng sát ngưỡng (hơn chuẩn 39 mức, ngưỡng là 40). Hỏi chủ shop trước khi sửa.
- Topaz xanh dương: chủ shop chưa chốt ảnh chuẩn.
