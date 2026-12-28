# Bàn giao: sửa màu đá 28 ảnh nhẫn và mặt dây

Người giao: Claude Code, 2026-12-28. Người nhận: Codex. Đọc [`AGENTS.md`](../AGENTS.md) và [`PLAN-TRANG-TRI.md`](PLAN-TRANG-TRI.md) mục 24 trước, rồi làm theo tệp này.

**Trạng thái: chưa tô viên nào, chưa tải lên ảnh nào.** Đã có sẵn: tệp việc của 28 ảnh, khung của 44 viên đá, ảnh cắt sẵn từng viên, vùng màu chuẩn của bốn loại đá, lời dặn cho từng nhóm.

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

| Ảnh | Món | Viên đá hiện nay | Website | Shopee |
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

**Nhóm D: đã khớp. 1 ảnh: 1505** (mặt dây 3 cánh, xanh lá, #1535, #1537). Đo khớp, nhìn cũng gần đúng. Xem lại cạnh ảnh chuẩn sau khi làm xong 2144: hai ảnh cùng một món nên phải cùng màu. Lệch nhau rõ thì tô luôn 1505 với lời dặn của nhóm mặt dây.

Tổng cộng 41 viên cần tô, ba viên giữ nguyên: `1505a`, `2166mat4`, `2168gar`.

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
