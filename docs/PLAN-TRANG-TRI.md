# Kế hoạch: trang trí ảnh sản phẩm và gian hàng

Cập nhật: 2026-12-24 · Bản dự kiến: 0.31.0 · Nhánh: `feat/0.31.0-trang-tri` · Trạng thái: **chờ chủ shop duyệt mẫu, chưa viết mã plugin**

Luật chung cho mọi agent: [`../AGENTS.md`](../AGENTS.md). Nguồn thiết kế: [`trang-tri/`](trang-tri/README.md).

## 1. Chủ shop yêu cầu gì (2026-12-24)

1. Ở **Shopee Sync → Ghép 2 sàn**, thêm phần trang trí: lấy ảnh trên opalina.vn, ghép khung thương hiệu, đưa lên Shopee, đúng sản phẩm tương ứng hai bên.
2. Có sẵn mẫu để đổi qua lại khi cần làm mới, dùng chung cho website và Shopee. Khoảng 3 mẫu cho các dịp, theo phong cách Opalina.
3. Có kho lưu mẫu để dùng cho các dịp.
4. Khai báo được giới hạn của shop thường và shop Mall: số ảnh tối đa, số ký tự mô tả tối đa. Shop đang là **Mall: 9 ảnh, 5.000 ký tự mỗi sản phẩm**. Khi đồng bộ không được lỗi vì quá ảnh hay quá chữ.
5. Thiết kế ít nhất 3 mẫu, **duyệt xong mới viết hoàn chỉnh**.
6. Ghi đủ thông tin vào repo để agent khác đọc được tiến độ và phối hợp.

Ảnh đang có trên sàn: liên kết từng ảnh nằm trong file **Xuất bảng giá** có đánh dấu **Nâng cao** (Shopee Sync → Tổng quan, Shopee Sync → Sản phẩm), và trong bảng `opl_shopee_items`.

## 2. Đã kiểm chứng

| Điều | Kết quả | Nguồn |
|---|---|---|
| API trang trí gian hàng (ảnh bìa, banner) | **Không có.** Đã dò 473 API v2. `v2.shop.update_profile` chỉ đổi tên, logo, mô tả shop | [Danh sách API](https://open.shopee.com/opservice/api/v1/doc/module/?version=2) |
| Ảnh sản phẩm | Ghi được bằng `update_item`, plugin đã có từ 0.29.0 | `Client::content_write()` |
| Giới hạn ảnh, chữ theo ngành | `get_item_limit` trả `item_image_count_limit`, `item_description_length_limit`, `item_name_length_limit` | [API](https://open.shopee.com/opservice/api/v1/doc/api/?version=2&api_name=v2.product.get_item_limit) |
| Shop có phải Mall không | `get_shop_info` không có trường nói shop là Mall, nên phải khai báo tay | [API](https://open.shopee.com/opservice/api/v1/doc/api/?version=2&api_name=v2.shop.get_shop_info) |
| Ảnh bìa shop | 1200 × 518 px, tối đa 2 MB, JPG hoặc PNG, dùng cho cả di động và máy tính | Trang Trang Trí Shop, ảnh chụp của chủ shop |
| Phần ảnh bìa bị che trên di động | Ô tìm kiếm, ảnh đại diện, tên shop, nút Theo dõi và Chat che gần kín | Như trên |
| Đang khuyến mãi | Shopee có thể từ chối sửa ảnh (`error_cannt_edit_image_in_promotion`) | Tài liệu `v2.product.update_item` |

**Quy định ảnh của Shopee** ([điều khoản đăng bán](https://help.shopee.vn/portal/4/article/77246)):

- Không đưa thông tin giới thiệu shop, liên hệ, thanh toán vào ảnh. Vì vậy khung **không ghi địa chỉ website, số điện thoại**.
- Mỗi sản phẩm phải có ít nhất một ảnh thật, sản phẩm chiếm từ 40% ảnh. Vì vậy luôn **giữ ít nhất một ảnh không khung**.
- Chữ trên nền ảnh là tiếng Việt. Không dùng "Official Store".
- Tên món trên ảnh phải khớp tên bài đăng.

**Chưa kiểm chứng**

- Mức 5.000 ký tự của Mall là do chủ shop cho biết. Chưa thấy trong tài liệu công khai, chưa đối chiếu với số `get_item_limit` trả cho từng ngành của shop.
- Mức 3.000 ký tự của shop thường là số plugin đang dùng khi Shopee không trả lời. Cũng chưa thấy trong tài liệu.
- Kích thước banner quay vòng: các nguồn ghi khác nhau. 1200 × 600 là đề xuất, phải thử trên trang Trang Trí Shop.

## 3. Ba mẫu đang chờ duyệt

Xem: mở `docs/trang-tri/xem-mau/index.html`.

| Mẫu | Mã | Dịp | Bố cục ảnh đại diện | Màu chính |
|---|---|---|---|---|
| Lụa Ngà | `lua` | Quanh năm, 8/3, 20/10 | Ảnh gần tràn viền, tà lụa ôm logo phía trên, thẻ cam kết bên phải | Ngà `#f9f0e0`, vàng `#d8b26a`, nâu `#3a2c1e` |
| Đêm Ngọc | `dem` | Ngày đôi 9.9–12.12, Noel, năm mới | Khung cong, logo trên, cam kết nằm ngang dưới | Xanh đêm `#152c55`, vàng `#d3a860` |
| Xuân Son | `xuan` | Tết, Valentine | Khung vòm, mai vàng ở góc, logo và cam kết ở dưới | Đỏ Garnet `#941520`, vàng `#ffe2a4` |

Mỗi mẫu có năm loại ảnh:

| Loại | Mã | Cỡ | Đưa đi đâu |
|---|---|---|---|
| Ảnh đại diện | `cover` | 1:1 | Ảnh đầu của sản phẩm |
| Ảnh chi tiết | `photo` | 1:1 | Các ảnh sau |
| Ảnh ghép ba góc | `trio` | 1:1 | Tùy chọn, có tên món |
| Ảnh bìa shop | `shop` | 1200 × 518 | Trang Trí Shop, không đặt chữ |
| Banner | `wide` | 1200 × 600 | Banner quay vòng, đầu trang website |

**Cam kết theo dòng hàng**, đúng lời trên trang chủ website:

| Dòng | Ba câu |
|---|---|
| Moissanite | Bạc S925 cao cấp · Moissanite kiểm định GRA · Bảo hành 12 tháng |
| Đá thiên nhiên | Đá quý thiên nhiên · Làm sạch trọn đời · Bảo hành 12 tháng |
| Ngọc trai | Ngọc trai nước mặn · Bạc S925 cao cấp · Bảo hành 12 tháng |

Không dùng "Đổi trả 7 ngày" trên Shopee: chính sách trả hàng ở đó theo quy định của sàn.

## 4. Người quản trị sẽ thấy gì

Tab mới **Trang trí** trong **Shopee Sync → Ghép 2 sàn**, có bốn phần:

1. **Kho mẫu.** Ba mẫu có sẵn và mẫu tự tải lên (PNG có vùng trong suốt để đặt ảnh). Xem thử trên ảnh của shop, đổi tên, ghi dịp dùng, cất đi. Sửa được câu cam kết, thay được logo.
2. **Áp dụng cho sản phẩm.** Danh sách sản phẩm có ở cả hai sàn, 20 dòng mỗi trang, có ID và liên kết như các tab khác. Chọn mẫu → xem trước từng sản phẩm, kéo lại tâm ảnh nếu cần → chọn Shopee, website hoặc cả hai → bấm áp dụng.
3. **Ảnh bìa và banner.** Tạo ảnh đúng cỡ, dưới 2 MB, có nút tải về và nút mở thẳng trang Trang Trí Shop bản di động, bản máy tính. Bước tải lên Shopee phải làm bằng tay vì không có API.
4. **Đang dùng gì.** Sản phẩm nào đang ở mẫu nào, từ ngày nào. Có nút về ảnh gốc.

**Shopee Sync → Cài đặt**, phần mới **Giới hạn đăng bài**: loại shop (thường, Mall), số ảnh tối đa, số ký tự mô tả tối đa. Chọn loại thì điền sẵn số, sửa được.

## 5. Luật bắt buộc

1. **Ảnh gốc không bao giờ bị sửa hay ghi đè.** Ảnh có khung là tệp mới trong thư viện, nhớ ảnh gốc, mẫu, phiên bản mẫu, tâm ảnh. Đã có đúng tổ hợp đó thì dùng lại, không tạo thêm.
2. **Đổi mẫu luôn ghép từ ảnh gốc**, không chồng khung lên khung. Ảnh chỉ có bản đã đóng khung cũ (ảnh cũ trên Shopee) thì báo, không ghép.
3. **Giới hạn thực = số nhỏ hơn** giữa số khai báo và số Shopee trả về cho ngành hàng. Shopee không trả lời thì dùng số khai báo.
4. **Kiểm hai lần:** lúc xem trước và ngay trước khi gửi. Quá giới hạn thì không gửi và nói rõ thừa bao nhiêu.
   - Ảnh thừa: giữ theo thứ tự, luôn giữ ít nhất một ảnh không khung, phần còn lại chỉ nằm trên website.
   - Mô tả thừa: cắt ở cuối câu, cho xem trước phần bị bỏ. Không cắt giữa chừng.
5. **Ghi lên Shopee đi theo luồng 0.29.0:** xem trước, bấm, đọc lại, ghi nhật ký, khôi phục được. Không có lịch tự đổi ảnh.
6. Bị từ chối vì đang khuyến mãi thì giữ nguyên ảnh cũ và ghi rõ, không thử lại liên tục.
7. So ảnh hai sàn (`PictureMatch`) phải coi ảnh có khung và ảnh gốc của nó là một, nhờ thông tin đã nhớ ở luật 1.

## 6. Cách làm

- **Khung là ảnh dựng sẵn, ghép bằng GD trên máy chủ.** Mỗi mẫu và loại gồm: nền JPG, lớp phủ PNG trong suốt, và `frame.json` ghi vị trí ảnh, chữ, biểu tượng. Vẽ một lần từ `docs/trang-tri/frames.js` ở cạnh 1500 px. Máy chủ không cần trình duyệt.
- **Chữ thay đổi theo sản phẩm** (cam kết, tên món) vẽ bằng `imagettftext` với phông Be Vietnam Pro và Lora (giấy phép OFL) đặt trong plugin.
- **Kết quả** JPG 1500 × 1500, dưới 2 MB, qua `Picture::for_shopee()` như mọi ảnh khác. Bài đang dùng 3:4 thì chưa áp khung ở bản này.
- **Bộ nhớ:** kiểm bằng `Picture::need_memory()` trước khi ghép.

## 7. Dữ liệu

| Nơi lưu | Khóa | Nội dung |
|---|---|---|
| Tệp trong plugin | `assets/frames/<mẫu>/` | Ba mẫu có sẵn |
| Ảnh trong thư viện | `_opl_deco` | `source`, `style`, `kind`, `version`, `focus` của ảnh đã ghép |
| Ảnh trong thư viện | `_opl_deco_style` | Mẫu tự tải lên: tên, dịp, vùng đặt ảnh |
| Tùy chọn | `opl_shopee_decor` | Câu cam kết theo dòng hàng, logo, mẫu đang dùng cho gian hàng |
| Cài đặt | `shop_kind`, `max_images`, `max_description` | Giới hạn khai báo |

Không thêm bảng, `Schema::VERSION` giữ nguyên 11.

## 8. Bảng việc

Trạng thái: ⬜ chưa làm · 🔵 đang làm · ✅ xong · ⛔ chờ. **Mọi việc viết mã đều chờ T1.** T2 không phụ thuộc mẫu nên làm đầu tiên.

| # | Việc | Tệp chính | Xong khi | Người làm | Trạng thái |
|---|---|---|---|---|---|
| T0 | Khảo sát API, quy định, ảnh hiện có; thiết kế ba mẫu | `docs/trang-tri/` | Có đủ 15 ảnh mẫu trên ảnh thật | Claude Code, 2026-12-24 | ✅ |
| T1 | Chủ shop duyệt mẫu, chốt logo và câu cam kết | Mục 9, 10 | Có quyết định ghi ở mục 9 | Chủ shop | ⛔ |
| T2 | Giới hạn shop thường, Mall | `Support/Settings.php`, `Admin/Pages/SettingsPage.php`, `Catalog/ShopeeStandard.php` (`limits()`), `Ai/AiPrompts.php` (đang khóa cứng 3000), `Ads/ListingAudit.php` (đang ghi cứng 9 ảnh) | Mọi chỗ lấy số từ một nơi; có test số nhỏ hơn thắng, quá thì không gửi | | ⛔ |
| T3 | Xuất nền, lớp phủ, `frame.json` từ bản vẽ; thêm phông | `assets/frames/`, `docs/trang-tri/` | Zip tăng dưới 4 MB | | ⛔ |
| T4 | Ghép ảnh | `src/Catalog/Decor/Frame.php`, `Composer.php` | Test cỡ, vị trí, dấu tiếng Việt; so mắt với `xem-mau/` | | ⛔ |
| T5 | Kho mẫu, mẫu tự tải lên | `src/Catalog/Decor/Library.php`, `Admin/Pages/CatalogDecor.php` | Tải PNG lên, tự nhận vùng trong suốt | | ⛔ |
| T6 | Áp dụng cho sản phẩm hai sàn, về ảnh gốc | `ContentSync.php`, `SyncWriter.php`, `ContentCompare.php`, `Admin/ContentActions.php` | Smoke test: áp, đổi mẫu, về gốc, quá ảnh, đang khuyến mãi | | ⛔ |
| T7 | Ảnh bìa, banner, nút tải về | `CatalogDecor.php` | Đúng cỡ, dưới 2 MB | | ⛔ |
| T8 | Tài liệu, CHANGELOG, chạy thử một món bán chậm trên shop thật | `docs/SETUP.md`, `CHANGELOG.md` | Chủ shop xác nhận trên Shopee | | ⛔ |

T3 và T4 đụng cùng `frame.json`: thống nhất định dạng trước. T6 đụng phần đồng bộ ảnh đang chạy thật: một người làm từ đầu tới cuối.

## 9. Quyết định

| Ngày | Quyết định | Ai |
|---|---|---|
| 2026-12-24 | Duyệt mẫu trước, viết mã sau | Chủ shop |
| 2026-12-24 | Shop là Mall: 9 ảnh, 5.000 ký tự | Chủ shop |

## 10. Câu hỏi còn mở

1. Duyệt cả ba mẫu, hay chỉnh gì?
2. Logo chuẩn là bản nào? Website dùng chữ OPALINA dáng rộng, ảnh đại diện Shopee dùng viên ngọc trên sóng với kiểu chữ khác. Mẫu đang ghép viên ngọc trên sóng (vẽ lại) với chữ của website.
3. Có phải mọi món Moissanite đều kèm giấy GRA? Website ghi "cung cấp theo yêu cầu".
4. Có cho bấm một lần để áp dụng cho nhiều sản phẩm đã xem trước không? Luật hiện nay là bấm từng sản phẩm. Đề xuất: có, chỉ với sản phẩm đã đánh dấu sau khi xem ảnh.

## 11. Nhật ký

- **2026-12-24, Claude Code:** xong T0. Chưa sửa mã plugin, chưa ghi gì lên Shopee hay website.
