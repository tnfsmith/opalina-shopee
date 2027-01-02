# Bàn giao dự án Opalina Shopee Sync

Dành cho Claude (hoặc người) nhận việc mà không thấy cuộc trao đổi cũ. Cập nhật 2027-01-01, buổi tối, giờ Việt Nam.

**Lời dán cho Claude mới:** [`PROMPT-CLAUDE-TIEP-THEO.md`](PROMPT-CLAUDE-TIEP-THEO.md).

Đọc theo thứ tự: [`AGENTS.md`](../AGENTS.md) (luật), tệp này (đang ở đâu, việc gì chờ), rồi tài liệu của đúng phần sắp sửa (mục 3). Repo này **công khai**: tệp này không ghi khóa, email, đường dẫn máy hay số liệu kinh doanh. Chủ shop giữ thư mục bàn giao riêng cho những thứ đó.

## 1. Đang ở đâu

| Phần | Trạng thái |
|---|---|
| Plugin | 0.50.0 đã phát hành ngày 2027-01-01 (PR #104). Chủ shop đã cập nhật website tối cùng ngày. Đã đối chiếu ba tệp giao diện trên website với bản phát hành: khớp. Trang quản trị ghi v0.50.0. 0.50.1 (PR #107) phát hành và chạy cùng ngày, sửa lỗi không vẽ thử được món đã có bài Shopee. 0.51.0 (PR #108) phát hành cùng ngày, website đã chạy, đã kiểm: trang Cấu hình AI test riêng từng phần, model vẽ ảnh Sunburst, chọn chất lượng |
| Nhánh `main` | Không còn PR mã nào mở. Issue còn mở: #10 (báo cáo kế toán), chờ chủ shop cho đóng |
| Ảnh website | 43 trên 43 sản phẩm đang dùng Bộ 9 Ảnh đã duyệt và được khóa (kiểm ngày 2027-01-01) |
| Ảnh Shopee | 31 trên 32 bài đã có Bộ 9 Ảnh và ảnh từng phân loại. Còn bài 45763616738, Shopee đang duyệt |
| Kho R2 | 51 bộ ảnh đã duyệt (464 ảnh), 78 ảnh phân loại |
| SKU | 192 trên 192 phân loại Shopee đúng chuẩn lúc sửa ngày 2026-12-26 |
| Giá | Tính từ giá gốc website, bốn mức cộng đều 0 % |
| Đồng bộ tồn liên tục | Đang **tắt**. Tồn đã san bằng một lần ngày 2026-12-27 |
| Bot Telegram, content.opalina.vn | Ở repo riêng, có tài liệu bàn giao riêng. Bài Facebook dùng Bộ 9 Ảnh từ 17:20 ngày 2027-01-01 |

0.51.1, 0.52.0, 0.53.0 đã phát hành ngày 2027-01-01, 0.53.1, 0.53.2, 0.53.3, 0.54.0, 0.54.1 phát hành ngày 2027-01-02. Mọi việc còn lại nằm ở mục 2.

## 2. Việc còn lại

### 2.1 Làm đầu tiên: chủ shop xem ba món vẽ thử #1544, #1521, #1530

Trang: **Shopee Sync → Ghép 2 sàn → tab Trang trí → AI dựng bộ ảnh**. Mỗi tấm tốn một lượt vẽ.

1. Lần đầu (Flare, 2027-01-01) không đạt: tấm 01, 05, 06, 07 có ba hạt bạc thừa trên viên đá. Chủ shop đã nhận cỡ chấu của tấm 03 và cho vẽ lại bốn tấm kia bằng model mới.
2. Bốn tấm đã vẽ lại hai lượt bằng Sunburst, vẫn kém T75 vì plugin bắt AI vẽ mới. Từ 0.52.0 plugin chỉnh ngay trên ảnh chụp như T75.
3. Vẽ bằng 0.52.0 và 0.53.0: dáng đã đúng hàng thật. 0.53.1 sửa nốt dấu khắc méo, tấm 06 nhỏ, tấm 07 trùng góc. Năm tấm vẽ bằng 0.53.1 và 0.53.2 đã đạt khi nhìn, đã trình ngày 2027-01-02. **Chỉ chủ shop bấm Đạt.**
4. Nhẫn #1521 và mặt dây #1530 đã vẽ thử ngày 2027-01-02, không đổi ảnh đang bán.
5. **Chủ shop chỉ ra chấu thật là lá dẹp, ảnh lại vẽ chấm tròn.** 0.54.0 bắt khai báo cấu tạo trước khi vẽ. #1544 và #1521 đã vẽ lại, chấu đúng hàng thật: xem `so-sanh-0-54-0.jpg` trong thư mục `ve-thu-ai-<mã>` của kho ảnh gốc. #1530 chờ chủ shop khai kiểu chấu.
6. **Sáu đôi bông tai nụ đang bán (T75, T78) cũng vẽ chấu tròn**, hàng thật là lá dẹp. Chủ shop chưa nói có làm lại không. Không tự đổi.
7. Kết quả từng lần và cách 9Router gọi model ảnh: [`PLAN-TRANG-TRI.md`](PLAN-TRANG-TRI.md) mục 29.

### 2.2 Theo dõi lần đầu

- Sản phẩm mới đầu tiên đi trọn luồng: bot lưu nháp → dựng Bộ 9 Ảnh → duyệt → công khai. Chưa món nào đi qua.
- Bài Facebook thật đầu tiên của một sản phẩm đã có bộ ảnh.

### 2.3 Chờ tới ngày, và chờ chủ shop cho làm

| Việc | Từ khi nào | Cần gì |
|---|---|---|
| Thêm combo dây 42 và 45 cm cho 57513540992, 51663537608, 45716406951 | 2027-01-01, khi Combo khuyến mãi của shop đã hết | Chủ shop gật. Giá combo = giá mặt dây + 399.000 đ. Làm ở trang Thêm, bớt phân loại, xem [`PLAN.md`](PLAN.md) mục 10 |
| Gỡ lựa chọn "50cm" ở 51313538626, 45613575647, 52613543244, 57913555765 (16 phân loại) | Sau 2027-01-10, khi Giảm giá sâu đã hết | **Không lấy lại được.** Hỏi riêng một lần ngay trước khi gỡ |
| Bài 45763616738 | Khi Shopee duyệt xong | Đổi 17 ảnh phân loại (bảng gán sẵn ở [T87](trang-tri/t87/README.md)), dựng và trình Bộ 9 Ảnh, san bằng tồn |

### 2.4 Chủ shop tự làm

- Sửa giá 17 phân loại (10 SKU) còn lệch ở Kênh Người Bán. Plugin bị cấm sửa giá món đang bán.
- Đưa banner lên Shopee (22 bộ đã có sẵn trong plugin).

### 2.5 Câu hỏi chủ shop chưa trả lời

Không hỏi dồn. Hỏi khi việc đang làm đụng tới.

- Có đặt tồn 16 phân loại "50cm" về 0 trong lúc chờ gỡ không.
- 12 tên Shopee bỏ chữ "Kèm Kiểm Định": đã soạn, chủ shop muốn tự đọc kỹ. **Chưa duyệt thì không đổi tên nào.**
- Có cộng thêm phần trăm vào giá Shopee không. Đã khuyên giữ 0 %.
- Tồn thấp trên Shopee có phải số đếm thật không. Có bật đồng bộ tồn liên tục không.
- Bài đang ẩn 44613329718 giữ hay bỏ.
- Topaz #1541, #1553: bài viết ghi trong suốt, ảnh lại xanh biển. Màu Topaz chuẩn cũng chưa chốt.
- Bông tai Peridot #3671 có đĩa tròn phía sau không.
- Ảnh 2119 (dây bướm) và 2160 (nhẫn bốn chấu) thuộc món nào.
- Mặt dây #3223, #3248 chưa có ảnh dây riêng.
- Bốn mặt dây một viên 4 li và #1540 đang dùng ảnh bối cảnh ở tấm 02. Chủ shop chưa nói gì.
- Sáu sản phẩm chỉ có trên website: có đăng Shopee không.
- Dòng "50 cm" trong bảng cỡ dây của giao diện website.
- Giá vốn của năm sản phẩm ngọc trai. Thuế của tiền quảng cáo: shop là hộ kinh doanh hay công ty.
- Có nối kho R2 thứ hai để dự phòng không.

## 3. Sửa phần nào thì đọc gì

| Phần | Tài liệu | Mã nguồn |
|---|---|---|
| Kiến trúc, bảng dữ liệu, lịch chạy | [`PLAN.md`](PLAN.md) mục 4 | `src/Sync`, `src/Db` |
| API Shopee | [`API-SHOPEE.md`](API-SHOPEE.md) | `src/Api/Client.php` có danh sách được phép ghi |
| Cài đặt, cách dùng từng trang | [`SETUP.md`](SETUP.md) | `src/Admin` |
| Ghép hai sàn, đồng bộ nội dung | [`SETUP.md`](SETUP.md) mục 17 | `src/Catalog` |
| Tồn kho | [`PLAN.md`](PLAN.md) mục 4.6, 9 | `src/Stock` |
| Giá, thêm bớt phân loại | [`PLAN.md`](PLAN.md) mục 10, 11 | `src/Catalog` |
| SKU | [`SKU.md`](SKU.md) | `src/Catalog/SkuGuide.php` |
| **Ảnh sản phẩm** | [`QUY-TAC-ANH-SAN-PHAM.md`](trang-tri/QUY-TAC-ANH-SAN-PHAM.md), [`CHUAN-BO-9-ANH.md`](trang-tri/CHUAN-BO-9-ANH.md) | `docs/trang-tri/kiem-bo.py` |
| Trang trí ảnh trong plugin | [`PLAN-TRANG-TRI.md`](PLAN-TRANG-TRI.md): 24 màu đá, 26 bộ đã duyệt, 27 ảnh phân loại, 28 khóa chuẩn, 29 AI dựng bộ | `src/Catalog/Decor` |
| AI | [`SETUP.md`](SETUP.md) mục 18 | `src/Ai` |
| Quảng cáo | [`PLAN-QUANG-CAO.md`](PLAN-QUANG-CAO.md), [`SETUP.md`](SETUP.md) mục 19 | `src/Ads` |
| Báo cáo, sổ kế toán, bot đọc số | [`SETUP.md`](SETUP.md) mục 10, 11; [`N8N-ZALO-EMAIL.md`](N8N-ZALO-EMAIL.md) | `src/Reports`, `src/Rest` |

Mỗi lần đổi ảnh trên hai sàn đều có README ghi kết quả, mã ảnh và cách quay lại: `docs/trang-tri/t83` đến `t87`.

## 4. Chủ shop muốn làm việc thế nào

- Trả lời tiếng Việt, xưng em, gọi anh. Ngắn, kết quả trước, không thuật ngữ.
- Chỉ một tab nào thì ghi đủ đường menu, vì nhiều trang cùng có tab Tổng quan.
- Xem kỹ một lượt rồi sửa hết trong một bản. Không nối chuỗi bản vá nhỏ.
- Cần đăng nhập thì nói ngắn gọn cần đăng nhập gì, chủ shop tự làm.
- Tự kiểm trên website thật sau khi cập nhật. Báo rõ đã kiểm gì, chưa kiểm gì.
- Bài viết phải đọc ra giọng người bán trang sức, không ra giọng máy.
- Ảnh: chấu mảnh, đá tròn, bạc sáng thật, bóng mềm, đúng y hàng thật. Chín tấm phải nhìn cùng một bộ. Khi chủ shop nói "ảnh 1 đến 5" trên bảng tổng hợp thì đó là tấm 01, 03, 05, 06, 07.
- Dùng ảnh tách nền thật làm gốc cho AI đánh bóng. Đừng để AI tự nghĩ dáng.
- App Shopee là app dùng nội bộ. Đừng nhắc chủ shop sửa phần giới thiệu app.

## 5. Việc nào phải hỏi

Luật đầy đủ ở [`AGENTS.md`](../AGENTS.md) mục 3. Tóm tắt:

- **Claude Code được tự gộp PR và phát hành plugin** khi CI xanh (chủ shop cho phép ngày 2027-01-01).
- **Hỏi từng lần:** ghi bất cứ gì lên Shopee hoặc website (ảnh, tên, mô tả, tồn, phân loại), xóa bất cứ gì, gọi AI vẽ tốn lượt.
- **Duyệt hình chưa phải duyệt đăng.** Đồng ý đăng món này không phải đồng ý đăng món khác.
- **Không làm, kể cả khi tiện:** sửa giá đang bán, sửa đơn hàng, xóa sản phẩm, dừng hay xóa chiến dịch, xóa tệp trong R2, mở kho R2 ra công khai.
- **Không đưa vào AI, web hay tài liệu:** đơn hàng, tên người mua, khóa, token.
- Gộp vào `main` một phiên bản mới là website nhận được bản đó. Chưa được đồng ý thì tiêu đề trong `CHANGELOG.md` ghi `– chờ phát hành`. Tài liệu không đổi số phiên bản thì không sinh bản mới.

## 6. Làm một việc từ đầu tới cuối

1. `git fetch`, tạo nhánh từ `origin/main`. Xem PR đang mở để không làm trùng.
2. Ghi tên agent và ngày vào bảng việc của tài liệu kế hoạch.
3. Sửa mã, kiểm thử, tài liệu, `CHANGELOG.md` trong cùng nhánh. Luồng ghi mới phải có smoke test ở `tests/smoke/`.
4. Chạy `composer test`, `composer phpcs`, `composer phpstan`. Smoke test với WordPress thật chỉ chạy trên CI.
5. Mở PR, chờ CI xanh, tự rà soát. Claude Code được tự gộp và phát hành; agent khác phải hỏi chủ shop.
6. Gộp, chờ bản mới ra ở trang Releases, rồi cập nhật plugin trên website.
7. Kiểm trên website thật, rồi sửa bảng ở `AGENTS.md` mục 2 và mục 1, 2 của tệp này.

## 7. Bẫy đã gặp

- **Sau khi ghi ảnh, plugin vẫn báo bài cần đổi:** Shopee trả dữ liệu cũ. Bấm **Cập nhật ngay** ở **Shopee Sync → Sản phẩm**, đừng ghi lại. Muốn chắc thì xem trên Kênh Người Bán.
- **Khuyến mãi khóa bài:** đang chạy thì không thêm được phân loại, sắp chạy thì không gỡ được.
- **Đừng sửa SKU bằng nút Cập nhật ở Kênh Người Bán:** nút đó lưu lại cả bài.
- **Bài Shopee bán nhiều sản phẩm:** đừng đổi cách chọn sản phẩm chính, bộ ảnh sẽ phải ghép lại. Lưu thứ tự ảnh ở trang của chính bài đó.
- **Đổi ảnh sản phẩm trên website** thì đổi luôn ảnh biến thể, nếu không khách chọn size sẽ thấy ảnh cũ.
- **Shopee chặn mô tả quá 18 hashtag.**
- **Bài kiểm thử quảng cáo dùng ngày hôm nay** nên có ngày trượt dù mã không đổi. Tìm nguyên nhân, đừng chỉ chạy lại.
- **`number_format_i18n` chỉ ra kiểu Việt Nam trên trang của plugin.** Tác vụ nền dùng `Money::number`, `Money::bytes`.
- **PHP 7.4 xếp thứ tự khác PHP 8** khi hai mục bằng nhau: ghi rõ cách xếp.
- **Trang quản trị mới phải bấm thử trên trình duyệt thật,** không chỉ xem trang tĩnh từ CI.
- **Lỗi AI hay gặp khi vẽ món hàng:** thừa hoặc thiếu chấu, bạc che mép đá, vẽ vạch khắc giả, hai tấm gần trùng góc, màu đá theo ảnh chụp bị ám vàng. Đếm chấu và so màu chuẩn từng tấm.
- **Cập nhật plugin trên website thì mở trang cập nhật thật**, đừng gọi ngầm bằng mã. Ngày 2027-01-02 gọi ngầm làm plugin bị tắt hai phút. Xong thì xem ngay plugin còn bật không.
- **Chấu dẹp nhìn thẳng giống chấm tròn.** AI và người đều dễ nhầm. Xem ảnh chụp nghiêng trước khi chọn kiểu chấu.
- **Không vẽ lại chữ khắc, không sửa nội dung giấy kiểm định.**

## 8. Chuyển sang tài khoản Claude khác

Plugin, website, bot không phụ thuộc tài khoản Claude, vẫn chạy trong lúc chuyển. Khóa nằm trong WordPress và các dịch vụ, không phải nhập lại.

1. Dùng lại đúng máy đang có thì chỉ cần đăng nhập tài khoản Claude mới, mở thư mục dự án, dán lời bàn giao.
2. Dùng máy khác thì cần thêm: quyền vào GitHub, PHP 7.4 trở lên và Composer, Node, Python, trình duyệt đã đăng nhập quản trị opalina.vn và Kênh Người Bán, công cụ tạo ảnh Codex nếu làm ảnh, và bản chép thư mục ảnh gốc của chủ shop.
3. Không chuyển được: lịch sử chat. Phần cần dùng đã có trong `docs/` và thư mục bàn giao riêng.
