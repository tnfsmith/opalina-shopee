# Quy tắc ảnh sản phẩm Opalina

Viết cho mọi người và mọi AI làm ảnh cho Opalina: Claude, Codex, Gemini, bot Telegram, content.opalina.vn, hay công cụ sau này. Đổi AI thì ảnh vẫn phải ra như nhau.

**Một câu:** ảnh bán hàng trên website và Shopee là Bộ 9 Ảnh đúng [chuẩn T75](CHUAN-BO-9-ANH.md), đã được chủ shop duyệt. Không có ngoại lệ theo AI, theo nguồn ảnh hay theo người gửi.

## 1. AI chỉ làm phần món hàng

Ảnh lệch khi đổi AI là vì để AI vẽ cả tấm. Nên chia việc cố định:

| Phần | Ai làm | Vì sao |
|---|---|---|
| Ảnh món hàng tách nền, các góc, bóng mềm | AI tạo ảnh, từ ảnh chụp thật của đúng món | Phần duy nhất cần AI |
| Logo, nền, vị trí, cỡ món | Mã dựng ảnh, dùng khung ở `assets/frames/chin/` | AI vẽ logo luôn sai nét |
| Tên, thông số, thước đo | Mã dựng ảnh, phông Lora và Plus Jakarta Sans | AI viết tiếng Việt hay mất dấu |
| Gói quà, bảo hành, kiểm định | Tấm dùng chung đã duyệt, chọn theo dòng hàng | Cam kết không được đổi theo món |
| Đạt hay không | Máy đo trước, chủ shop duyệt sau | AI không tự chấm ảnh của mình |

**Luật quan trọng nhất: chỉnh ảnh chụp, không vẽ món mới.** Ngày 2027-01-01 vẽ thử #1544 tám tấm kiểu "vẽ món này theo góc của món kia" đều sai: thừa hạt bạc, ổ đá thành vành kín, thanh ổ thẳng đơ, đá như tranh. Bộ T75 đúng vì sửa ngay trên ảnh chụp. Từ 0.52.0 plugin làm đúng như vậy, mọi công cụ khác cũng phải theo:

1. Mỗi góc lấy **một ảnh chụp thật** làm gốc, giữ nguyên góc máy, dáng, chấu, ổ đá, chốt. AI chỉ bỏ nền, đánh bóng bạc, chỉnh màu đá, thêm bóng mềm.
2. Gửi ảnh gốc **cắt sát món hàng** từ tệp gốc, cạnh từ 1.400 px. Không gửi cả khung cảnh thu nhỏ.
3. **Ghi cấu tạo ra chữ trước khi vẽ:** số chấu, cỡ chấu, ổ đá hở hay kín, chốt, móc, đá tấm. Số đếm trên hàng thật luôn thắng điều AI đoán.
4. Góc chưa chụp mới vẽ thêm, làm sau cùng, theo ảnh chụp và tấm đã chỉnh.
5. Một AI khác so từng tấm với ảnh chụp. Sai cấu tạo thì chưa trình.
6. **Sai một chỗ thì sửa đúng chỗ đó trên tấm vừa vẽ**, nói rõ chiếc trái hay phải, bỏ gì, giữ gì. Đừng vẽ lại cả tấm: #1544 vẽ lại ba lần vẫn thừa đúng một trụ.
7. **Đầu chấu** chừng nửa bề rộng trên ảnh chụp: chấm bạc tròn, nhỏ, sát mép đá. Số chấu và vị trí giữ nguyên.
8. **Không vẽ chữ, số, dấu khắc trên bạc.** Ảnh chụp có dấu thì để trơn, vì AI luôn vẽ ra chữ giả.
9. Phần không thể thấy từ góc đó thì không được hiện. Nụ nhìn chính diện không thấy trụ.
10. **Cạnh dài của món chiếm ít nhất 76 % khung.** Tấm nhìn gần của bông tai chỉ có một chiếc, không lặp lại góc đã có.
11. **Chỉ sửa lỗi làm khách nhận món khác ảnh:** sai số chấu, đá, trụ; sai kiểu ổ đá; thừa, thiếu, gãy bộ phận; có dấu khắc. Bộ phận trông ngắn vì góc nhìn hay ánh bạc đều không phải lỗi. Sửa nhiều lần làm ảnh mờ dần.
12. **Đá phải đủ đậm như các bộ đã duyệt,** không chỉ đúng sắc. Ảnh chụp dưới đèn hay làm đá nhạt và AI giữ luôn. Nhạt thì chỉ tô lại viên đá theo ảnh màu chuẩn. Mức ít nhất từng loại đá là số `dam` trong [`chuan-9-anh.json`](chuan-9-anh.json).

**Chụp đủ bốn góc** thì gần như không phải vẽ thêm: nghiêng, mặt bên thấy ổ đá, chính diện, cận cảnh một chiếc. Nét, sáng, thấy trọn món, không để bóng gương.

## 2. Các bước khi có sản phẩm mới

1. **Ảnh gốc.** Chụp chính diện, nghiêng, mặt sau, cận chấu, ảnh đeo. Gửi qua bot Telegram hoặc content.opalina.vn như cũ. Đây là ảnh để dựng, chưa phải ảnh bán hàng.
2. **Thông tin.** Loại đá, số li, số chấu, chất liệu, SKU. Thiếu thì hỏi, không đoán theo ảnh.
3. **Lưu nháp.** Bấm **Lưu nháp WP** ở bot. Sản phẩm có đủ chữ, giá, phân loại, khách chưa thấy.
4. **Dựng chín tấm** theo mục 1 và [chuẩn T75](CHUAN-BO-9-ANH.md). Lấy bộ cùng dòng đã duyệt làm khuôn: nhẫn [T77](t77/README.md), bông tai [T78](t78/README.md), mặt dây [T79](t79/README.md), dây chuyền [T80](t80/README.md), lắc tay [T81](t81/README.md), ngọc trai [T82](t82/README.md).
   **Từ 0.50.0 làm ngay trong plugin:** **Shopee Sync → Ghép 2 sàn → tab Trang trí → AI dựng bộ ảnh**. Trang đó làm luôn các bước 4 tới 7. Dựng bằng công cụ khác thì theo bước 5 tới 7.
5. **Máy kiểm:** `python -B -X utf8 docs/trang-tri/kiem-bo.py <thư mục> --ma <mã> --da <mã đá> --ra <thư mục ra>`. Chưa đạt thì sửa, không trình.
6. **Chủ shop duyệt bằng mắt**, đặt cạnh T75, xem ở cỡ điện thoại và cỡ thật.
7. **Tải bộ đã duyệt lên** ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Bộ ảnh đã duyệt**. Plugin kiểm lại từng tấm rồi cất vào kho R2.
8. **Đổi ảnh website** ngay ở trang đó, rồi bấm **Đăng lên web** ở bot để công khai.
9. **Tạo bài Shopee** ở **Shopee Sync → Ghép 2 sàn → tab Bản nháp**. Bài lấy đúng chín ảnh này.
10. **Ảnh từng phân loại** ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh phân loại**.

## 3. Ba lớp chặn

| Lớp | Chặn gì | Ở đâu |
|---|---|---|
| Trước khi trình | Sai khổ, quá nặng, thiếu tấm, trùng tấm, sai logo, nền chưa trắng, màu đá lệch | `kiem-bo.py`, số đo ở [`chuan-9-anh.json`](chuan-9-anh.json) |
| Khi tải lên | Sai khổ, quá nặng, sai logo, nền chưa trắng | Plugin từ 0.49.0, `PhotoStandard.php` |
| Khi đăng | Bot hoặc công cụ ngoài thay ảnh của sản phẩm đã có bộ duyệt; công khai sản phẩm chưa có bộ | Plugin từ 0.49.0, `PhotoGuard.php` |

Người làm trực tiếp trong WordPress hoặc Kênh Người Bán thì không bị chặn. Trang **Theo dõi mẫu** sẽ báo sản phẩm lệch.

**Máy không chấm được:** bóng có tự nhiên không, bạc có thật không, số chấu và dáng món có đúng không, nội dung tấm 02 và 08. Ví dụ bản thử T71 của #1544 qua được máy nhưng bóng chưa đạt, phải làm lại tới T75. Vì vậy bước 6 không bỏ được.

## 4. Lời dặn chung cho AI tạo ảnh

Dùng nguyên văn cho mọi model, kèm ảnh chụp thật của món và ảnh chuẩn màu cùng loại đá. Không đưa SKU, tên shop, thông tin khách.

> Edit the supplied photo of a piece of silver jewelry. Keep the piece exactly identical: same shape, proportions, number of stones, number, position and slimness of prongs, same bail, post or ring band. Do not add, remove or redesign any part. Stones are round brilliant cut with natural facets; match the stone colour of the second reference image, not the colour cast of the photo. Metal is bright polished sterling silver with real soft reflections, not chrome, not white plastic, not grey. Pure white background. One soft natural contact shadow under the points where the piece touches the surface, fading out smoothly; for a hanging piece, a faint soft shadow that follows its outline instead. No double shadow, no black halo, no floating, no mirror copy. No text, no logo, no watermark, no props, no hands, no sparkles.

Màu đá lấy theo ảnh chuẩn, không theo ảnh chụp: [mục 24](../PLAN-TRANG-TRI.md#24-ảnh-tách-nền-làm-lại-bằng-codex-giữ-đúng-màu-đá-2026-12-28).

## 5. Khi đổi sang AI khác

1. Cho AI mới làm lại một món đã có bộ duyệt: #1544 (bông tai), #1521 (nhẫn) hoặc #1530 (mặt dây). Dùng đúng lời dặn ở mục 4.
2. Chạy `kiem-bo.py`. Đặt cạnh bộ đã duyệt, so số chấu, màu đá, độ sáng bạc, bóng.
3. Trình chủ shop. Chủ shop đồng ý thì AI đó mới được làm món mới. Ghi ngày và tên model vào mục Quyết định của [kế hoạch](../PLAN-TRANG-TRI.md#9-quyết-định).
4. Trong plugin, model mới chưa vẽ thử đạt thì không dựng được sản phẩm mới.
5. Không đạt thì giữ AI cũ. Không hạ chuẩn, không nới số trong `chuan-9-anh.json` để ảnh lọt qua.

## 6. Các mẫu khác trong Kho mẫu

Xem ngày 2027-01-01. Chỉ bộ ảnh đã duyệt là đúng chuẩn.

| Mẫu | Theo chuẩn T75 chưa | Vì sao |
|---|---|---|
| Bộ 9 Ảnh, bộ đã duyệt | **Đạt** | 51 bộ, 459 ảnh, máy đo đạt cả |
| Bộ 9 Ảnh do plugin tự ghép | Chưa | Vẽ trước T75, không có bóng mềm |
| Nền Trắng Tách Nền | Chưa | Không có bóng, chữ nhỏ |
| Nền Trắng | Chưa | Dùng ảnh chụp gốc nền đá vàng |
| Vòng Ngọc, Lụa Ngà, Đêm Ngọc, Xuân Son | Chưa | Ảnh chụp gốc đặt trong khung |

Từ 0.49.0 sáu mẫu chưa theo chuẩn không dùng được cho ảnh sản phẩm, chỉ còn dùng làm ảnh bìa gian hàng. Muốn có mẫu theo dịp (Tết, Noel) thì dựng lại từ ảnh tách nền của bộ đã duyệt và trình duyệt như một chuẩn mới.
