# Kế hoạch: trang trí ảnh sản phẩm và gian hàng

Cập nhật: 2026-12-26 · Bản: 0.31.0 (PR #52) đã phát hành · 0.32.0 (PR #53, kho ảnh R2, mục 12) đã phát hành, website đang chạy, kho thật đã nối · 0.33.0 (PR #54, ảnh nét nhất dưới 2 MB, mục 13) đã phát hành · 0.34.0 (PR #55, mẫu Nền Trắng, mục 14) đã phát hành, website đã chạy · 0.35.0 (PR #56, ảnh tách nền trên R2, mẫu Nền Trắng Tách Nền, mục 15) đã phát hành, website đã chạy · 0.35.1 (PR #57), 0.35.2 (PR #58, ảnh trùng, mục 15) đã phát hành, website đã chạy · 0.35.3 (PR #59, tìm lại tệp gốc, mục 13) đã phát hành, website đã chạy · 0.35.4 (PR #60, ảnh có chữ hoặc khung sẵn, mục 15) đã phát hành, website đã chạy, kho đủ sáu mẫu · 0.35.5 (PR #61, mỗi ảnh tách nền hiện một lần, mục 15) đã phát hành, website đã chạy · 0.36.0 (PR #62, Bộ 9 Ảnh, AI xem ảnh, Canva Pro, mục 16) đã phát hành, website đã chạy · 0.37.0 (PR #63, ảnh gói quà mới, mức dùng Canva, mục 17) đã phát hành, website đã chạy · 0.38.0 (cận cảnh trọn món, GRA theo dòng hàng, Theo dõi mẫu, ảnh bìa 3D, PR #64, mục 18) đã phát hành, website đã chạy · 0.39.0 (PR #65, ảnh bìa đúng khung Shopee, AI tự xem ảnh sau khi lên bản mới, mục 19) đã phát hành, website đã chạy · 0.39.1 (PR #67, mỗi sản phẩm website một dòng, mục 19) đã phát hành, website đã chạy · 0.40.0 (PR #69, nhiều kho R2, Bổ sung ảnh, ảnh bìa kiểu phẳng, ảnh gói quà xếp lại, mục 20) đã phát hành, website đã chạy · 0.40.1 (PR #70, ảnh gói quà có GRA, mã `#ID`, nhãn màu bộ Sương Sớm, mục 20) đã phát hành, website đã chạy · 0.41.0 (PR #71, Cập nhật mẫu, giấy kiểm định theo dòng hàng, mục 21) đã phát hành, website đã chạy · 0.41.1 (PR #72, phí phiếu DOJILAB, danh sách đúng ngay sau khi đổi ảnh, mục 21) đã phát hành, website đã chạy · 0.41.2 (PR #73, bài Shopee chỉ bán mặt dây không có tấm độ dài dây, mục 21) đã phát hành, website đã chạy · 0.42.0 (PR #74, SKU và tấm sẽ bỏ) đã phát hành, website đã chạy · 0.43.0 (PR #75, ba ảnh mỗi chỗ, 22 bộ ảnh bìa, tải cả bộ một tệp, mục 22) đã phát hành, website đã chạy · đã đổi thử một sản phẩm thật (T10)

Luật chung cho mọi agent: [`../AGENTS.md`](../AGENTS.md). Cách dùng: [`SETUP.md`](SETUP.md) mục 17.6. Nguồn thiết kế: [`trang-tri/`](trang-tri/README.md).

## 1. Chủ shop yêu cầu gì (2026-12-24)

1. Ở **Shopee Sync → Ghép 2 sàn**, thêm phần trang trí: lấy ảnh trên opalina.vn, ghép khung thương hiệu, đưa lên Shopee, đúng sản phẩm tương ứng hai bên.
2. Có sẵn mẫu để đổi qua lại khi cần làm mới, dùng chung cho website và Shopee, theo phong cách Opalina.
3. Có kho lưu mẫu để dùng cho các dịp.
4. Khai báo được giới hạn của shop thường và shop Mall: số ảnh, số ký tự mô tả. Shop đang là **Mall: 9 ảnh, 5.000 ký tự mỗi sản phẩm**. Khi đồng bộ không được lỗi vì quá ảnh hay quá chữ.
5. Duyệt mẫu xong mới viết hoàn chỉnh.
6. Ghi đủ thông tin vào repo để agent khác đọc được tiến độ và phối hợp.
7. Thêm một mẫu riêng cho Opalina, thật đặc biệt, tinh tế, đơn giản. Tổng cộng **bốn mẫu**.
8. Thêm mẫu ảnh bìa nền trắng: thấy rõ sản phẩm, chữ đen, logo phía trên (0.34.0). Tổng cộng **năm mẫu**.
9. Tách nền mọi ảnh sản phẩm trên website bằng Canva Pro, cất thành bộ riêng trên R2 để dùng lại cho website và Shopee; ảnh người mẫu đeo trang sức thì giữ nguyên. Thêm mẫu **Nền Trắng Tách Nền**, để riêng với Nền Trắng. Kho R2 phải có đủ bộ ảnh theo từng mẫu cho mọi sản phẩm (0.35.0). Tổng cộng **sáu mẫu**.
10. Bộ 9 ảnh, mỗi ảnh một việc, dùng ảnh người thật đeo đã có, làm được ngay bằng plugin, Canva Pro và LLM đang dùng, không cứng nhắc theo quy định Mall. Thêm ảnh gói quà theo bao bì thật (0.36.0). Tổng cộng **bảy mẫu**.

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

- Mức 5.000 ký tự của Mall là do chủ shop cho biết. Chưa thấy trong tài liệu công khai, chưa đối chiếu với số `get_item_limit` trả cho từng ngành của shop. Plugin luôn lấy số nhỏ hơn nên không gửi quá.
- Mức 3.000 ký tự của shop thường là số plugin dùng từ trước khi Shopee không trả lời.
- Kích thước từng chỗ trong Trang Trí Shop: xem bảng ở mục 19, đọc từ trang thật ngày 2026-12-25.
- **Chưa ghi thử lên shop thật.** Lần đầu nên đổi một sản phẩm bán chậm.

## 3. Bảy mẫu

Xem: mở `docs/trang-tri/xem-mau/index.html` (bốn mẫu đầu), hoặc **Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho mẫu** (đủ bảy).

| Mẫu | Mã | Dịp | Ảnh đại diện | Màu chính | Trạng thái |
|---|---|---|---|---|---|
| Vòng Ngọc | `vong` | Quanh năm, mẫu riêng của thương hiệu | Chiếc vòng và viên ngọc của logo ôm món hàng, nền giấy sáng, nhiều khoảng trống, hai dòng cam kết nhỏ | Trắng ngà, vàng champagne của logo | Đã duyệt |
| Lụa Ngà | `lua` | Quanh năm, 8/3, 20/10 | Ảnh gần tràn viền, tà lụa ôm logo phía trên, thẻ cam kết bên phải | Ngà, vàng, nâu | Đã duyệt |
| Đêm Ngọc | `dem` | Ngày đôi 9.9–12.12, Noel, năm mới | Khung cong, logo trên, cam kết nằm ngang dưới | Xanh đêm, vàng | Đã duyệt |
| Xuân Son | `xuan` | Tết, Valentine | Khung vòm, mai vàng ở góc, logo và cam kết ở dưới | Đỏ Garnet, vàng | Đã duyệt |
| Nền Trắng | `trang` | Quanh năm, khi cần thấy rõ sản phẩm nhất | Trang trắng, logo trên cùng, món hàng to, tên và cam kết chữ đen ở dưới. Ảnh nền trắng được đặt trọn (mục 14) | Trắng, đen | Làm theo yêu cầu của chủ shop |
| Nền Trắng Tách Nền | `tach` | Như Nền Trắng, khi muốn bỏ hẳn cảnh chụp | Như Nền Trắng, dùng ảnh đã tách nền trong kho R2 (mục 15) | Trắng, đen | Làm theo yêu cầu của chủ shop |
| Bộ 9 Ảnh | `chin` | Quanh năm, khi muốn bài kể đủ về món hàng | Nền trắng, logo trên giữa, món hàng, tên ngắn; không giá, không khuyến mãi (mục 16) | Trắng, đen, vàng | Đã duyệt |

Mỗi mẫu có năm loại ảnh:

| Loại | Mã | Cỡ xuất ra | Đưa đi đâu |
|---|---|---|---|
| Ảnh đại diện | `cover` | 2000 × 2000 | Ảnh đầu của sản phẩm |
| Ảnh ghép ba góc | `trio` | 2000 × 2000 | Vị trí thứ hai, tùy chọn, có tên món, cần từ 3 ảnh |
| Ảnh chi tiết | `photo` | 2000 × 2000 | Các ảnh sau, khung mỏng, tùy chọn |
| Ảnh bìa shop | `shop` | 1200 × 518 | Trang Trí Shop, không đặt chữ |
| Banner | `wide` | 1920 × 960 | Banner Trang Trí Shop, trang chủ website |

**Lời cam kết** (`DecorConfig::LINES`, sửa được ở phần Kho mẫu):

| Dòng | Mã | Ba câu |
|---|---|---|
| Moissanite (trắng, xanh lá) | `moi` | Bạc S925 cao cấp · Moissanite kiểm định GRA · Bảo hành 12 tháng |
| Đá quý thiên nhiên | `da` | Đá quý thiên nhiên · Kiểm định theo yêu cầu · Bảo hành 12 tháng |
| Ngọc trai nước mặn | `ngoc` | Ngọc trai nước mặn · Bạc S925 cao cấp · Bảo hành 12 tháng |
| Trang sức bạc khác | `chung` | Bạc S925 cao cấp · Làm sạch trọn đời · Bảo hành 12 tháng |

Plugin chọn dòng theo loại đá nhắc tới đầu tiên trong tên (`DecorPlan::line()`), và chỉ viết điều tên hoặc bài có nói. Không rõ chất liệu thì không viết gì. Không dùng "Đổi trả 7 ngày" trên Shopee: chính sách trả hàng ở đó theo quy định của sàn.

## 4. Người quản trị thấy gì

**Shopee Sync → Ghép 2 sàn → tab Trang trí**, bảy phần:

1. **Đổi ảnh sản phẩm.** Chọn mẫu, chọn ghi vào Shopee, website hay cả hai. Bảng cho thấy ảnh đang có và ảnh sau khi đổi của từng sản phẩm, 20 dòng mỗi trang, có ID và liên kết. Một nút đổi hết, một nút đổi các dòng đã đánh dấu, một nút đưa về ảnh trước khi trang trí. **Chỉnh ảnh** mở riêng một sản phẩm: chọn ảnh, thứ tự, canh ảnh trong khung, lời cam kết, tên ngắn.
2. **Kho mẫu.** Năm mẫu có sẵn, khung PNG tự tải lên (dùng cho ảnh đại diện), sửa lời cam kết.
3. **Ảnh bìa gian hàng.** Chọn mẫu và ảnh, canh, sửa lời, tải về, có liên kết mở trang Trang Trí Shop. Bước tải lên Shopee làm bằng tay vì không có API. Từ 0.38.0 có năm bộ làm sẵn theo dịp (mục 18), từ 0.39.0 đúng cỡ từng chỗ của Shopee (mục 19), từ 0.40.0 thêm tám bộ kiểu phẳng (mục 20).
4. **Kho ảnh R2** (0.32.0). Chọn mẫu muốn có sẵn, xem từng bộ. Chi tiết ở mục 12. Nối kho và chia ảnh giữa các kho nằm ở **Shopee Sync → Cài đặt → tab Kho ảnh R2** (0.40.0, mục 20).
5. **Ảnh tách nền** (0.35.0). Mỗi ảnh đang ở nhóm nào, tải lên, nhờ AI xem, nhờ Canva tách, duyệt. Chi tiết ở mục 15 và 16.
6. **Theo dõi mẫu** (0.38.0). Mẫu đang theo ở mỗi sàn, sản phẩm nào còn thiếu. Chi tiết ở mục 18.
7. **Bổ sung ảnh** (0.40.0). Sản phẩm nào thiếu ảnh gì cho Bộ 9 Ảnh, tên tệp cho từng ảnh, tải lên một lượt. Chi tiết ở mục 20.

**Shopee Sync → Cài đặt → tab Đồng bộ và giới hạn → Giới hạn đăng bài:** loại shop, số ảnh và số ký tự mô tả tối đa của từng loại.

## 5. Luật bắt buộc

1. **Ảnh gốc không bao giờ bị sửa hay ghi đè.** Đổi mẫu luôn ghép lại từ ảnh gốc, không chồng khung lên khung.
2. **Giới hạn thực = số nhỏ hơn** giữa số khai báo và số Shopee trả về cho ngành hàng (`ShopLimits::cap()`). Shopee không trả lời thì dùng số khai báo.
3. **Kiểm hai lần:** lúc xem trước (`DecorRows::plan()`) và ngay trước khi gửi (`SyncWriter::fitting()`).
   - Ảnh thừa: giữ theo thứ tự, ảnh cuối luôn là ảnh không khung, phần còn lại chỉ nằm trên website. Bảng ghi rõ bao nhiêu ảnh không đủ chỗ.
   - Mô tả thừa: bản soạn bỏ bớt từng đoạn ít quan trọng cho vừa. Quá mức lúc gửi thì không gửi và nói rõ dài bao nhiêu.
4. **Chỉ ghi khi người quản trị bấm**, theo luồng của 0.29.0: xem trước, bấm, đọc lại, ghi nhật ký, khôi phục được. Không có lịch tự đổi ảnh. Một lần bấm được đổi nhiều sản phẩm đã xem trước.
   Từ 0.38.0 Theo dõi mẫu quét theo lịch, nhưng chỉ đếm và báo.
5. Ảnh vừa bị sửa ở nơi khác thì không ghi đè. Bị từ chối vì đang khuyến mãi thì giữ nguyên ảnh cũ và ghi rõ.
6. Sản phẩm có SKU nghi ghép nhầm, một bài Shopee bán nhiều sản phẩm website, ảnh quá nhỏ, hoặc bài dùng ảnh dọc 3:4 thì **không đổi hàng loạt**, phải mở xem riêng. Chỉ ghi website thì các nghi vấn của bài Shopee không chặn (0.38.0).
7. Tab **Ảnh và bài đăng** phải coi ảnh có khung và ảnh gốc của nó là một (`DecorStore::recognise()`, `mark()`). Ảnh ghép ba góc và ảnh lặp là của riêng Shopee, không đưa sang website từ tab đó.

## 6. Mã nguồn

| Tệp | Việc |
|---|---|
| `assets/frames/<mẫu>/*.webp`, `frames.json` | Khung nền trong, bản lớn để ghép và bản `-s` để xem trước; vị trí ảnh, chữ, biểu tượng |
| `assets/fonts/` | Work Sans và Lora (giấy phép OFL) |
| `src/Catalog/Decor/Frames.php` | Đọc mẫu có sẵn và khung tự tải lên |
| `src/Catalog/Decor/Composer.php` | Ghép ảnh bằng GD và FreeType: ảnh ở dưới, khung ở trên, rồi biểu tượng và chữ |
| `src/Catalog/Decor/DecorPlan.php` | Luật xếp ảnh, chọn lời cam kết (hàm thuần) |
| `src/Catalog/Decor/DecorConfig.php` | Lời cam kết, lời banner, khung riêng, lựa chọn riêng từng sản phẩm |
| `src/Catalog/Decor/DecorStore.php` | Nhớ ảnh nào ghép từ ảnh gốc nào, bằng mẫu nào |
| `src/Catalog/Decor/DecorRows.php` | Danh sách sản phẩm hai sàn, bộ ảnh sau khi đổi |
| `src/Catalog/Decor/CutStore.php`, `src/Admin/Pages/DecorCuts.php` | Ảnh tách nền: kiểm tra, cất vào R2, dấu giữ nguyên nền, chép vào Thư viện; trang tải lên |
| `src/Catalog/Decor/NineSet.php`, `PhotoRole.php` | Bộ 9 Ảnh: ảnh nào làm việc gì; mỗi ảnh chụp là loại gì (0.36.0) |
| `src/Catalog/Decor/StyleWatch.php`, `src/Admin/Pages/DecorWatch.php` | Theo dõi mẫu: quét, đếm, bảng từng sản phẩm, bảng bảy bước khi có ảnh mới (0.38.0) |
| `src/Admin/Pages/DecorCovers.php`, `assets/frames/bia/` | 22 bộ ảnh bìa gian hàng làm sẵn, mỗi chỗ ba ảnh (0.38.0, 0.40.0, 0.43.0), cỡ tệp và yêu cầu của từng chỗ trên Shopee (0.39.0) |
| `src/Catalog/Decor/CoverPack.php` | Ghép cả bộ ảnh bìa thành một tệp zip: 18 ảnh JPG và một tệp ghi chú (0.43.0) |
| `src/Catalog/Decor/PhotoNeeds.php`, `src/Admin/Pages/DecorNeeds.php`, `src/Admin/NeedActions.php` | Bổ sung ảnh: thiếu ảnh nào, đọc tên tệp, kiểm ảnh, trang và các nút (0.40.0) |
| `src/Catalog/Decor/StoreFiles.php`, `Originals.php`, `src/Admin/Pages/StoresSettings.php`, `src/Admin/StoreActions.php` | Mọi tệp trong các kho R2: đếm, kiểm kê, chuyển kho, bản gốc; tab Kho ảnh R2 ở Cài đặt (0.40.0) |
| `src/Ai/PhotoReader.php` | Nhờ AI xem ảnh, thử trước xem model có thấy ảnh không |
| `src/Canva/` | Nối Canva Connect, tách nền, việc nền cho ảnh mới |
| `src/Catalog/ShopLimits.php` | Giới hạn khai báo và giới hạn Shopee trả về |
| `src/Admin/Pages/CatalogDecor.php`, `src/Admin/DecorActions.php` | Trang và các nút |
| `assets/decor.js`, `assets/decor.css` | Xem trước trong trình duyệt, cùng cách tính với `Composer.php`. Sửa một bên thì sửa cả bên kia |
| `src/Catalog/SyncWriter.php` | Ghi lên Shopee, website (dùng chung với đồng bộ ảnh, bài) |

Kết quả là JPG dưới 2 MB, cách nén ở mục 13. Đổi hình của một mẫu có sẵn thì vẽ lại theo [`trang-tri/README.md`](trang-tri/README.md) và tăng số `v` trong `pack.py`, để plugin biết ảnh cũ là của phiên bản cũ. Đổi cách ghép hay cách nén thì tăng `Composer::MADE`.

## 7. Dữ liệu

| Nơi lưu | Khóa | Nội dung |
|---|---|---|
| Bảng `opl_shopee_decor` (CSDL phiên bản 12) | `image_id`, `attachment_id` | Ảnh Shopee hoặc tệp website → `made_key`, mẫu, loại, các ảnh gốc |
| Bảng `opl_shopee_catalog_drafts` | hướng `DraftRepository::DECOR` | Mỗi lần đổi của một sản phẩm, bộ ảnh trước khi trang trí (`before`), bản để khôi phục |
| Meta sản phẩm | `_opl_shopee_decor` | Ảnh chọn, tâm và độ phóng, dòng cam kết, tên ngắn |
| Meta tệp Thư viện | `_opl_shopee_cut` | Ảnh tách nền của ảnh đó: đường dẫn trong kho, MD5, chỗ của món hàng; hoặc dấu giữ nguyên nền (0.35.0) |
| Meta tệp Thư viện | `_opl_shopee_words` | Tên tệp, khi ảnh đã là một tấm thiết kế có chữ, giá hoặc khung (0.35.4) |
| Meta sản phẩm | `_opl_shopee_more` | Ảnh bổ sung cho bộ ảnh, chưa hiện trên trang bán (0.40.0) |
| Meta tệp Thư viện | `_opl_shopee_kept` | Bản gốc của tệp này đang ở kho nào, đường dẫn, MD5 (0.40.0) |
| Tùy chọn | `opl_shopee_r2` | Các kho R2: khóa đã mã hóa, cách chia, mức đầy, lần kiểm kê gần nhất. Từ 0.40.0 giữ được nhiều kho |
| Tùy chọn | `opl_shopee_r2_move`, `opl_shopee_r2_originals` | Việc chuyển kho đang làm dở; bản gốc đã cất tới đâu (0.40.0) |
| Tùy chọn | `opl_shopee_canva` | Khóa và phiên của Canva, đã mã hóa (0.36.0) |
| Tùy chọn | `opl_shopee_photo_job` | Hôm nay đã tự tách bao nhiêu ảnh, hỏi AI bao nhiêu lần (0.36.0) |
| Tùy chọn | `opl_shopee_photo_job_seen` | Phiên bản plugin gần nhất mà AI đã xem xong mọi ảnh. Khác bản đang chạy thì tự xem lại (0.39.0) |
| Tùy chọn | `opl_shopee_style_watch` | Lần quét gần nhất, còn bao nhiêu sản phẩm chưa theo mẫu (0.38.0) |
| Tùy chọn | `opl_shopee_decor` | Lời cam kết, lời banner, khung riêng, mẫu đang theo ở mỗi sàn |
| Tùy chọn | `opl_shopee_limits` | Giới hạn Shopee trả về theo ngành, để dùng lại |
| Cài đặt | `shop_kind`, `mall_images`, `mall_description`, `normal_images`, `normal_description` | Giới hạn khai báo |

## 8. Bảng việc

Trạng thái: ⬜ chưa làm · 🔵 đang làm · ✅ xong · ⛔ chờ.

| # | Việc | Người làm | Trạng thái | Đã kiểm tra bằng |
|---|---|---|---|---|
| T0 | Khảo sát API, quy định, ảnh hiện có; ba mẫu đầu | Claude Code | ✅ `71d3f22` | Ảnh mẫu trên ảnh thật |
| T1 | Duyệt ba mẫu, logo, câu GRA, đổi hàng loạt | Chủ shop | ✅ 2026-12-24 | Mục 9 |
| T2 | Giới hạn shop thường, Mall | Claude Code | ✅ `09be1d9` | `ShopLimitsTest`, `tests/smoke/decor.php` |
| T3 | Vẽ lại theo logo chuẩn, mẫu Vòng Ngọc, xuất khung | Claude Code | ✅ `09be1d9`, `56ea558` | Xem mắt từng ảnh; khung 1,1 MB, phông 0,7 MB |
| T4 | Ghép ảnh trên máy chủ | Claude Code | ✅ `09be1d9` | `ComposerTest`, so với bản vẽ |
| T5 | Kho mẫu, khung tự tải lên | Claude Code | ✅ `09be1d9` | `tests/smoke/decor.php` |
| T6 | Đổi ảnh hai sàn, đổi hàng loạt, về ảnh trước khi trang trí, khôi phục | Claude Code | ✅ `56ea558` | `DecorPlanTest`, smoke test với WordPress thật và Shopee giả |
| T7 | Ảnh bìa, banner, tải về | Claude Code | ✅ `09be1d9` | Smoke test: đúng cỡ, dưới 2 MB |
| T8 | Xem giao diện máy tính và màn hình hẹp với ảnh thật của shop | Claude Code | ✅ | Trang do CI dựng, mở bằng Edge |
| T9 | Duyệt PR #52, có mẫu Vòng Ngọc, và phát hành 0.31.0 | Chủ shop | ✅ 2026-12-24 | Mục 9 |
| T10 | Cập nhật website, đổi thử một sản phẩm bán chậm trên shop thật, rồi đổi hết | Chủ shop, agent kiểm tra lại | 🔵 đã đổi thử 2026-12-25 | Mặt Dây 3 Cánh Hoa Garnet, mẫu Nền Trắng, Shopee và website hiện đúng. Phần còn lại chờ chủ shop |
| T12 | Kiểm tra 0.31.0 trên website thật (chỉ đọc) | Claude Code | ✅ 2026-12-24 | Mở đủ các trang, máy chủ thật ghép ảnh 1500 × 1500 đúng phông, không có thông báo lỗi |
| T13 | Kho ảnh R2, chọn giữ hay bỏ ảnh cũ chỉ có trên Shopee | Claude Code | ✅ mã, PR #53 | `R2Test` (chữ ký khớp tài liệu Amazon), `tests/smoke/decor.php` với kho giả; kho thật xem T16 |
| T14 | Tạo kho `opalina-trang-tri` trên tài khoản Cloudflare của Opalina | Claude Code | ✅ 2026-12-24 | Riêng tư, khu vực châu Á, còn trống. Không đụng tới kho `opalina-media` có sẵn |
| T15 | Sau khi website chạy 0.32.0: tạo khóa chỉ cho kho này, dán vào trang, cất bộ ảnh | Chủ shop | ✅ 2026-12-24 | Kho nối được lúc 18:04, cất xong 280 ảnh (71 MB) lúc 18:22, không lỗi |
| T16 | Kiểm tra 0.32.0 trên website thật (chỉ đọc), đo chất lượng ảnh | Claude Code | ✅ 2026-12-24 | Chạy đúng, không lỗi. Ảnh chưa nét nhất: số đo ở mục 13 |
| T17 | Ảnh nét nhất, dưới 2 MB (0.33.0, nhánh `feat/0.33.0-anh-net`) | Claude Code | ✅ PR #54 | `PictureTest`, `ColoursTest`, `ComposerTest`, `tests/smoke/decor.php`; ghép thử bốn ảnh thật của shop: 2000 × 2000, 0,8–1,1 MB |
| T18 | Sau khi website chạy 0.33.0: xem kho tự ghép lại, đo ảnh thật | Claude Code | ✅ 2026-12-25 | 360 ảnh, 377 MB, nặng nhất 1,8 MB |
| T19 | Mẫu Nền Trắng, nhận ra ảnh nền trắng (0.34.0, nhánh `feat/0.34.0-nen-trang`) | Claude Code | ✅ PR #55 | `PictureTest`, `ComposerTest`, `DecorPlanTest`, `tests/smoke/decor.php`; ghép thử ảnh thật có cảnh, ảnh nền gần trắng, ảnh PNG tách nền |
| T20 | Tách nền mọi ảnh sản phẩm trên website bằng Canva Pro | Claude Code | ✅ 2026-12-25 | 104 ảnh; plugin nhận ra cả 104 là nền trắng; xem mắt từng ảnh |
| T21 | Ảnh tách nền trên R2, mẫu `tach`, đủ bộ cho mọi sản phẩm (0.35.0, nhánh `feat/0.35.0-tach-nen`) | Claude Code | ✅ PR #56 | `CutStoreTest`, `DecorPlanTest`, `ComposerTest`, `tests/smoke/decor.php` |
| T22 | Website chạy 0.35.0: tải 104 ảnh lên kho, đánh dấu ảnh giữ nguyên nền | Claude Code | ✅ 2026-12-25 | 151 tệp ảnh sản phẩm: 119 có ảnh tách nền, 32 giữ nguyên nền, 0 chưa có |
| T23 | Ảnh trùng chỉ dùng một lần, trang không tự tải lại giữa chừng, nút cất chạy ngay (0.35.1, PR #57; 0.35.2, PR #58) | Claude Code | ✅ | `PictureTest`, `tests/smoke/decor.php`; so 184 ảnh gốc của 37 album thật: 11 tệp trùng ở 9 sản phẩm; thử `admin.js` trên Edge với trang mở chậm 9 giây |
| T25 | Tìm lại tệp gốc WordPress đã quên (0.35.3, nhánh `feat/0.35.3-anh-goc`) | Claude Code | ✅ PR #59 | `PictureTest`, `tests/smoke/decor.php`; trên website: đúng 11 tệp trùng ở 9 sản phẩm |
| T26 | Ảnh đã có chữ, giá hoặc khung: không lồng khung (0.35.4, nhánh `feat/0.35.4-anh-co-chu`) | Claude Code | ✅ PR #60 | `ComposerTest`, `tests/smoke/decor.php`; ghép thử ảnh thật của Dây Chuyền Đính Bướm bằng năm mẫu |
| T27 | Website chạy 0.35.4: đánh dấu ảnh có chữ của sáu sản phẩm, xem lại từng sản phẩm | Claude Code | ✅ 2026-12-25 | 13 ảnh có dấu; không sản phẩm nào còn lấy tấm có chữ làm ảnh đại diện |
| T28 | Mỗi ảnh tách nền chỉ hiện một lần trong một sản phẩm (0.35.5, nhánh `fix/anh-tach-nen-trung`) | Claude Code | ✅ PR #61 | `tests/smoke/decor.php`; quét mọi sản phẩm trên website: chỉ hai sản phẩm bị lặp |
| T29 | Mẫu Bộ 9 Ảnh, AI xem ảnh, nối Canva Pro (0.36.0, nhánh `feat/0.36.0-bo-9-anh`) | Claude Code | ✅ PR #62 | `NineSetTest`, `PhotoReaderTest`, `CanvaTest`, `tests/smoke/decor.php` với AI giả và Canva giả; ghép thử Nhẫn Moissanite Trắng 7 Li bằng mã của plugin. Canva thật chạy đủ vòng trên website 2026-12-25 |
| T30 | Ảnh gói quà dựng 3D theo bao bì thật | Claude Code | ✅ PR #62 | Xem mắt ở 2000 × 2000 |
| T31 | Tạo ứng dụng Canva, dán khóa vào plugin | Chủ shop | ✅ 2026-12-25 | Đọc trang Ảnh tách nền: đã nối |
| T32 | Đưa 19 ảnh chủ shop gửi vào Thư viện website và kho R2 | Claude Code | ✅ 2026-12-25 | Thư viện 3251–3269; nhật ký website báo đã cất ảnh tách nền 1485 (bản sạch hơn), 3260, 3264, 3266 |
| T33 | Sửa câu GRA trong 11 bài Moissanite trên Shopee | Claude Code | ✅ 2026-12-25 17:12 | Đọc lại 11 bản nháp: đã ghi mô tả, không lỗi, còn nút khôi phục |
| T34 | Ảnh gói quà mới, bỏ mức 20 ảnh mỗi ngày, Imagify chừa ảnh trang trí, hàng Website hiện đủ ảnh (0.37.0, nhánh `feat/0.37.0-goi-qua-ngoc-trai`) | Claude Code | ✅ PR #63 | `CanvaTest`, `NineSetTest`, `DecorPlanTest`, `tests/smoke/decor.php`; ghép thử Nhẫn Moissanite Trắng 7 Li bằng mã của plugin, xem ở 2000 × 2000 |
| T35 | Đổi lại ảnh của nhẫn #1524 để dùng ảnh gói quà mới | Claude Code | ✅ 2026-12-25 19:01 | Tải ảnh hai sàn về xem: Shopee 9 ảnh, chỉ ảnh 8 đổi; website 10 ảnh, thêm ảnh chiếc nhẫn trong hộp | |
| T36 | Cận cảnh trọn món, GRA theo dòng hàng, Theo dõi mẫu, làm rõ trang Ảnh tách nền, năm bộ ảnh bìa (0.38.0, nhánh `feat/0.38.0-can-canh-gra-anh-bia`) | Claude Code | ✅ PR #64 | `NineSetTest`, `PhotoReaderTest`, `StyleWatchTest`, `tests/smoke/decor.php`; ghép thử ảnh thật của 11 đôi bông tai; xem mắt ảnh gói quà, bảo hành, ảnh bìa |
| T37 | Sau khi website chạy 0.38.0: chờ AI xem lại ảnh, mở từng ảnh cận cảnh xem lại | Claude Code | ✅ 2026-12-25 23:40 | Mở từng ảnh cận cảnh của 38 sản phẩm: món nằm giữa, bông tai đủ đôi. Thấy sáu chỗ phải sửa, viết T38 |
| T38 | Ảnh bìa đúng khung Shopee, AI tự xem ảnh sau khi lên bản mới, khung tròn và ảnh góc nhìn không cắt món (0.39.0, nhánh `feat/0.39.0-banner-dung-khung-shopee`) | Claude Code | ✅ PR #65 | `ComposerTest`, `DecorPlanTest`, `CanvaTest`, `PictureTest`, `StyleWatchTest`, `tests/smoke/decor.php`; ghép ảnh bìa dưới lớp chữ và nút của Shopee để xem chỗ bị che; website thật: xem nhật ký ngày 2026-12-26 |
| T39 | Chọn mẫu theo dõi cho mỗi sàn | Chủ shop | ✅ 2026-12-26 | Bộ 9 Ảnh cho cả hai sàn |
| T40 | Sản phẩm website có hai bài Shopee chỉ hiện một dòng, chỉ ghi một lần (0.39.1, PR #67) | Claude Code | ✅ | `StyleWatchTest`, `tests/smoke/decor.php`; đã xem trên website thật |
| T41 | Ảnh gói quà xếp lại, có bước tự kiểm tra va chạm (0.40.0, nhánh `feat/0.40.0-bia-r2-bo-sung-anh`) | Claude Code | ✅ PR #69, sửa tiếp ở T46 | `qua3d/va.py` không báo va chạm; xem mắt ba bản vẽ gốc ở 2000 × 2000, nhưng không xem khung đã xuất nên sót hai bản |
| T42 | Nhiều kho R2, tab Cài đặt, kiểm kê, chuyển kho, bản gốc (0.40.0) | Claude Code | ✅ PR #69 | `R2Test`, `tests/smoke/decor.php` với hai kho giả lập. Kho thật: kiểm kê 2.140 tệp, không thiếu tệp nào. Chưa thử với kho thứ hai thật |
| T43 | Bộ 9 Ảnh tự đủ từ ảnh của sản phẩm, Bổ sung ảnh theo tên tệp, mã `#ID` trên ảnh (0.40.0) | Claude Code | ✅ PR #69 | `NineSetTest`, `PhotoNeedsTest`, `tests/smoke/decor.php` |
| T44 | Tám bộ ảnh bìa kiểu phẳng, sửa được nhãn từng món (0.40.0) | Claude Code | ✅ PR #69 | `bia3d/soi.py` đạt cả 32 ảnh, xem mắt từng bộ, `StyleWatchTest`, `tests/smoke/decor.php` |
| T46 | Xuất lại ảnh gói quà bản Moissanite và bản đá quý, ngọc trai; mã `#ID` không mất khi đổi thứ tự (0.40.1) | Claude Code | ✅ PR #70 | `ComposerTest` so sáu khung với ba bản vẽ gốc; xem mắt cả ba khung đã xuất |
| T47 | Bộ Sương Sớm: viền, chữ và nền nhãn theo màu từng loại đá (0.40.1) | Claude Code | ✅ PR #70 | `soi.py` kiểm độ đọc rõ, `StyleWatchTest`; xem mắt ba kiểu ảnh, có so ở cỡ điện thoại |
| T48 | Trang Cập nhật mẫu: tìm bài còn đăng bản vẽ cũ, xem trước từng cặp, cập nhật từng bài hoặc tất cả (0.41.0, nhánh `feat/0.41.0-cap-nhat-mau-kiem-dinh`) | Claude Code | ✅ PR #71 | `StyleWatchTest`, `NineSetTest`, `tests/smoke/decor.php` |
| T49 | Giấy kiểm định theo dòng hàng: GRA cho Moissanite, DOJILAB theo yêu cầu cho đá quý và ngọc trai; tấm bảo hành có hai ô so sánh (0.41.0) | Claude Code | ✅ PR #71 | `ComposerTest` so khung gói quà với bản vẽ gốc, `DecorPlanTest`; xem mắt cả ba bản đã xuất |
| T50 | Cập nhật ảnh các bài đã dùng Bộ 9 Ảnh sang bản vẽ mới | Claude Code, chủ shop duyệt | ✅ 2026-12-26 16:15 | Sáu sản phẩm, đủ và đúng tấm trên hai sàn, giá không đổi |
| T51 | Đổi bài Shopee mặt dây Garnet 47813341874 sang Bộ 9 Ảnh, gỡ áp phích ghi nhầm Moissanite | Claude Code, chủ shop duyệt | ✅ 2026-12-26 16:38 | Xem chín tấm trên Kênh Người Bán |
| T52 | Ghi phí phiếu DOJILAB vào ảnh; cất đúng bản vừa đọc sau khi ghi (0.41.1, nhánh `feat/0.41.1-phi-doji`) | Claude Code | ✅ PR #72 | `NineSetTest`, `ComposerTest`, `tests/smoke/decor.php` có ca Shopee trả bộ cũ rồi bộ mới; xem mắt hai khung đã xuất |
| T53 | Cập nhật ảnh bốn món đá quý đã dùng Bộ 9 Ảnh sang bản có ghi phí: mặt dây Garnet, nhẫn Amethyst, Garnet, Citrine | Claude Code, chủ shop duyệt | ✅ 2026-12-26 17:23 | Xem ảnh cỡ thật từng món, Cập nhật mẫu còn 0 bài cũ |
| T54 | Sửa tên 12 bài Shopee đá quý đang ghi "Kèm Kiểm Định" | Chủ shop | ⬜ | Chủ shop để xem xét sau, **chưa duyệt thì không ghi tên nào lên Shopee**. 12 tên đề xuất ở mục 21 |
| T55 | Trang Chỉnh ảnh: bỏ dấu "Dùng ảnh này" thì website cũng thôi dùng ảnh đó (0.41.2) | Claude Code | ✅ PR #73 | Thấy ở #1539: ảnh nhầm vẫn lọt vào bộ của website. `tests/smoke/decor.php` có ca bỏ dấu, đổi ảnh, quay về ảnh gốc, đánh dấu lại |
| T56 | Bài Shopee chỉ bán mặt dây không có tấm "Độ dài dây" (0.41.2) | Claude Code | ✅ PR #73 | `NineSetTest`, `tests/smoke/decor.php` |
| T58 | Đổi ảnh riêng website xong thì bài Shopee "Phải xem riêng" vẫn giữ nguyên chốt (0.41.2) | Claude Code | ✅ PR #73 | Thấy ở 51713596207, 51313538626, 52713595728 lúc website đang đổi ảnh hàng loạt. `ContentSyncTest`, `tests/smoke/decor.php` |
| T57 | Thay ảnh sáu bài mặt dây trên Shopee để bỏ tấm "Độ dài dây": 47813341874, 40682354426, 55213528319, 51663537608, 57513540992, 45716406951 | Claude Code, chủ shop duyệt | ✅ 2026-12-26 19:12 | Xem từng ảnh Shopee trả về: không còn tấm độ dài dây, mỗi bài đủ chín tấm |
| T59 | Trang Cập nhật mẫu ghi rõ tấm nào sẽ bỏ, và báo cả bài chỉ thừa một tấm chứ không có tấm mới (0.42.0) | Claude Code | ✅ PR #74 | `StyleWatchTest` |
| T60 | Dây chuyền ngọc trai xuyên tâm trong ảnh bìa: đúng màu bạc hồng, đúng tên (0.43.0, nhánh `feat/0.43.0-anh-bia`) | Claude Code | ✅ PR #75 | So màu với ảnh chụp nền trắng 2127; xem trên năm màu nền |
| T61 | Ba ảnh cho mỗi chỗ ở mọi bộ, bốn bộ phẳng và năm bộ cảnh đổi màu (0.43.0) | Claude Code | ✅ PR #75 | `bia3d/soi.py` đạt cả 144 ảnh phẳng, xem mắt đủ 264 ảnh, `StyleWatchTest` |
| T62 | Tải cả bộ một tệp zip, lời riêng cho từng ảnh (0.43.0) | Claude Code | ✅ PR #75 | Ghép thử zip của cả 22 bộ: đúng cỡ, dưới mức nặng của Shopee; `StyleWatchTest`, `tests/smoke/decor.php` |
| T63 | Bộ 9 Ảnh cho bài Shopee bán nhiều sản phẩm và bài ảnh khung 3:4: tấm `mix`, bản `pha` của gói quà và bảo hành (0.44.0) | Claude Code | ✅ PR #79 | `GroupSetTest`, `DecorPlanTest`, `tests/smoke/decor.php` |
| T64 | Tên chung ngắn cho bài bán nhiều loại đá; tab Trang trí ghi đúng sàn đã ghi; xem trước ảnh dọc hiện trọn (0.45.0, nhánh `feat/0.44.1-ten-chung-day-50`) | Claude Code | ✅ PR #80 | `NineSetTest`, `GroupSetTest`, `tests/smoke/decor.php` |
| T65 | Làm lại 36 ảnh tách nền của 13 đôi bông tai bằng Codex, thay trên hai sàn | Claude Code, chủ shop duyệt | ✅ 2026-12-28 18:45 | Soi từng ảnh cạnh ảnh gốc, đếm chấu; xem ảnh đang đăng của 13 sản phẩm website và 11 bài Shopee; kho R2 đủ 2.415 trên 2.415 ảnh. Cách làm ở mục 24 |
| T66 | Sửa màu đá của Bông Tai 4 Cánh Hoa Moissanite Xanh Lá (ảnh 1486) theo màu của Bông Tai Nụ Moissanite Xanh Lá (ảnh 2098) | Claude Code, chủ shop duyệt | ✅ 2026-12-28 20:02 | `mau-da/do.py`: từ lệch sáng 67 về khớp; ngoài vùng đá không đổi điểm ảnh nào; xem ảnh đang đăng của #1525, 29295212966 và 42687255000 |
| T67 | Sửa màu đá bốn ảnh bông tai còn lệch chuẩn: 1491, 2100, 1513, 2101 | Claude Code, chủ shop duyệt | ✅ 2026-12-28 20:30 | `mau-da/do.py`: cả bốn khớp chuẩn; ngoài vùng đá không đổi điểm ảnh nào; xem ảnh đang đăng của #1529, #1545, 53113314088 và 42687255000 |
| T69 | Bộ 9 Ảnh: thử bóng, độ nét và chữ tiếng Việt. Tệp: `docs/trang-tri/t69/`, kế hoạch này và `AGENTS.md` | Codex, 2026-12-29 | Xong [bộ duyệt](trang-tri/t69/README.md) `4104af6`, nay đối chiếu theo T75 | Đã xem 11 tấm, kiểm 36 khối chữ và 4 tên thử. Chưa áp dụng vào plugin, R2 hay hai sàn |
| T70 | Phục dựng phần vòng nhẫn bị khuyết. Tệp: `docs/trang-tri/t70/`, kế hoạch này và `AGENTS.md` | Codex, 2026-12-29 | Xong [16 ảnh duyệt](trang-tri/t70/README.md) `c8e5249` | Đã kiểm tra 20 vòng và màu đá. Giữ nguyên nguồn và ảnh đang bán |
| T71 | Tách nền, làm sáng và đổ bóng cho ảnh cận cảnh và các góc còn lại của T69 và T70. Tệp: `docs/trang-tri/t71/`, phần vẽ chung T69, kế hoạch này và `AGENTS.md` | Codex, 2026-12-29 | Xong [6 bộ duyệt](trang-tri/t71/README.md) `cefccde` | 54 tấm dưới 2 MB, 12 PNG mới. Chờ duyệt trước khi đăng |
| T72 | Kiểm tra ảnh đính kèm, sửa bìa Citrine #1521. Tệp: `docs/trang-tri/t70/`, `docs/trang-tri/t71/`, kế hoạch này và `AGENTS.md` | Codex, 2026-12-30 | Xong [bìa chính diện](trang-tri/t71/citrine-truoc-sau.jpg) `82d0b3a` | Đã kiểm vòng khép kín, sáu chấu và màu ở tấm 01–04 |
| T73 | Đề xuất một bộ 9 ảnh bông tai Citrine #1544 theo góp ý lần hai. Tệp: `docs/trang-tri/t73/` và kế hoạch này | Codex, 2026-12-30 | [Bản cũ](trang-tri/t73/README.md) `8d30a56` | Bố cục thử, không dùng lại ảnh đeo và hộp quà AI |
| T74 | Thay bông tai trên ảnh mẫu thật và dùng lại ảnh gói quà Opalina cho #1544. Tệp: `docs/trang-tri/t74/` và kế hoạch này | Codex, 2026-12-30 | Xong [bản duyệt lại](trang-tri/t74/README.md) `d5b1c37` | Chỉ sửa tấm 02 và 08 để duyệt |
| T75 | Thu gọn chấu ở các ảnh sản phẩm còn lại của bộ Citrine #1544. Tệp: `docs/trang-tri/t75/` và kế hoạch này | Codex, 2026-12-30 | [Đã duyệt làm chuẩn ngày 2026-12-30](trang-tri/t75/README.md) `cfc759e` | 9 ảnh và ZIP khớp, 6 ảnh đã sửa, giữ 02, 08, 09. Chưa đăng |
| T76 | Chốt chuẩn thiết kế T75 cho các Bộ 9 Ảnh tiếp theo. Tệp: `AGENTS.md`, kế hoạch này, `docs/trang-tri/CHUAN-BO-9-ANH.md`, `docs/trang-tri/README.md` và hướng dẫn T69, T71, T73–T75 | Codex, 2026-12-30 | Xong [quy cách chung](trang-tri/CHUAN-BO-9-ANH.md) `c283d5e` | Đã kiểm 9 JPEG, ZIP, liên kết, PHPUnit 590/590, PHPCS và PHPStan. Không đổi ảnh hoặc mã plugin |
| T77 | Dựng lại Bộ 9 Ảnh nhẫn theo chuẩn T75, bắt đầu bằng một bộ #1521 Citrine để chủ shop duyệt. Tệp: `docs/trang-tri/t77/`, kế hoạch này và `AGENTS.md` | Claude Code, 2026-12-30 | Xong [bộ #1521](trang-tri/t77/README.md), chủ shop duyệt 2026-12-30. Bốn bộ #1520, #1522, #1523, #1524 dựng xong và được duyệt cùng ngày | Kiểm 9 JPEG, ZIP, màu đá bảy tấm, thước. Không ghi lên website, Shopee, R2 |
| T78 | Dựng Bộ 9 Ảnh cho 12 đôi bông tai còn lại theo chuẩn T75: năm đôi nụ tròn #1541, #1542, #1543, #1545, #1546 và bảy đôi 4 cánh hoa #1525–#1529, #1553, #3671. Tệp: `docs/trang-tri/t78/`, kế hoạch này và `AGENTS.md` | Claude Code, 2026-12-30 | **Chủ shop duyệt đủ 12 đôi ngày 2026-12-30**, chưa duyệt đăng | [Bộ duyệt, nguồn ảnh, kết quả kiểm tra](trang-tri/t78/README.md). Mọi bộ qua `kiem.py`. Không ghi lên website, Shopee, R2 |
| T79 | Dựng Bộ 9 Ảnh cho 16 mặt dây đá theo chuẩn T75: #1530–#1538, #1547, #1548, #1555, #3653, #3657, #3661, #3665. Tệp: `docs/trang-tri/t79/`, thêm `--mot` vào `docs/trang-tri/t78/doi-da.py`, kế hoạch này và `AGENTS.md` | Claude Code, 2026-12-30 | **Chủ shop duyệt cả 16 bộ ngày 2026-12-31** | [Bộ duyệt, nguồn ảnh, kết quả kiểm tra](trang-tri/t79/README.md). 16 bộ qua `kiem.py`. Không ghi lên website, Shopee, R2 |
| T80 | Dựng Bộ 9 Ảnh cho bốn dây chuyền theo chuẩn T75: #1539, #1540 (xuyên tâm ngọc trai), #2859 (đính bướm), #2740 (mắc xích, chấm bi). Tệp: `docs/trang-tri/t80/`, kế hoạch này và `AGENTS.md` | Claude Code, 2026-12-31 | **Chủ shop duyệt cả bốn bộ ngày 2026-12-31** | [Bộ duyệt, nguồn ảnh, kết quả kiểm tra](trang-tri/t80/README.md). Bốn bộ qua `kiem.py`. Không ghi lên website, Shopee, R2 |
| T81 | Dựng Bộ 9 Ảnh cho ba lắc tay ngọc trai theo chuẩn T75: #3180 (cỏ bốn lá xà cừ đen), #3239 (cỏ bốn lá xà cừ trắng), #3233 (đính bướm). Tệp: `docs/trang-tri/t81/`, kế hoạch này và `AGENTS.md` | Claude Code, 2026-12-31 | **Chủ shop duyệt cả ba bộ ngày 2026-12-31** | [Bộ duyệt, nguồn ảnh, kết quả kiểm tra](trang-tri/t81/README.md). Ba bộ qua `kiem.py`. Không ghi lên website, Shopee, R2 |
| T82 | Dựng Bộ 9 Ảnh cho hai mặt dây ngọc trai theo chuẩn T75: #3223, #3248. Tệp: `docs/trang-tri/t82/`, kế hoạch này và `AGENTS.md` | Claude Code, 2026-12-31 | **Chủ shop duyệt cả hai bộ ngày 2026-12-31** | [Bộ duyệt, nguồn ảnh, kết quả kiểm tra](trang-tri/t82/README.md). Hai bộ qua `kiem.py`. Không ghi lên website, Shopee, R2 |
| T83 | Soạn bản xem trước đổi ảnh nhẫn #1521 trên hai sàn, thêm bảng size kiểu T75. Tệp: `docs/trang-tri/t83/`, một dòng ở `docs/trang-tri/t69/dung.mjs`, kế hoạch này và `AGENTS.md` | Claude Code, 2026-12-31 | ✅ **Đã đổi trên hai sàn 2026-12-31** | [Kết quả](trang-tri/t83/README.md). Đọc lại hai sàn: đủ ảnh, đúng thứ tự, chỉ ba câu đã duyệt đổi. Đã thay cả bảng size trên Shopee và ảnh 10 size trên website |
| T84 | Soạn bản xem trước đổi ảnh bốn nhẫn #1520, #1522, #1523, #1524 trên hai sàn, thêm bốn bảng size. Tệp: `docs/trang-tri/t84/`, kế hoạch này và `AGENTS.md` | Claude Code, 2026-12-31 | ✅ **Đã đổi trên hai sàn 2026-12-31** | [Kết quả](trang-tri/t84/README.md). Đọc lại hai sàn: đủ ảnh, đúng thứ tự, chỉ các câu đã duyệt đổi. Chưa ghi R2 |
| T85 | Bản 0.47.0: đưa các bộ ảnh đã duyệt vào Bộ 9 Ảnh, cất trên R2, một lần bấm đổi cả hai sàn; rồi đổi 13 đôi bông tai #1525–#1529, #1541–#1546, #1553, #3671. Tệp: `src/Catalog/Decor/`, `src/Admin/`, `src/Catalog/SyncWriter.php`, `assets/decor.*`, `tests/`, `docs/trang-tri/t85/`, tài liệu | Claude Code, 2026-12-31 | Xong 2026-12-31. 194 ảnh đã lên R2, 13 đôi đã đổi trên hai sàn | Mục 26 |
| T86 | Đưa các bộ T79–T82 lên R2 và đổi trên hai sàn; dựng năm bộ cho bài Shopee bán nhiều loại đá. Tệp: `docs/trang-tri/t86/`, tấm 04 của #2740 ở `docs/trang-tri/t80/`, tài liệu | Claude Code, 2026-12-31 | Xong 2026-12-31. 25 sản phẩm website, 15 bài Shopee | [Kết quả](trang-tri/t86/README.md) |
| T87 | Rà soát ảnh hai sàn và kho R2; dựng ảnh nhỏ cho từng phân loại. Tệp: `docs/trang-tri/t87/`, tài liệu | Claude Code, 2026-12-31 | Đã rà soát, đã dựng 78 ảnh, chủ shop duyệt 2026-12-31 | [Kết quả](trang-tri/t87/README.md) |
| T88 | Bản 0.48.0: cất ảnh phân loại trên R2, gán cho từng phân loại, một nút đổi cả hai sàn, khôi phục được; rồi đổi 32 bài Shopee và 23 sản phẩm website. Tệp: `src/Catalog/Option*.php`, `src/Catalog/Decor/OptionPhotos.php`, `src/Admin/Pages/DecorOptions.php`, `src/Admin/DecorActions.php`, `assets/decor.*`, `tests/`, tài liệu | Claude Code, 2026-12-31 | Đã phát hành, PR #99. Đã đổi 23 sản phẩm website và 31 bài Shopee trong đêm 2026-12-31, bài 45763616738 chờ Shopee duyệt | Mục 27 |
| T89 | Bản 0.50.1: trang AI dựng bộ ảnh mở được món đã có bài riêng trên Shopee. Tệp: `src/Catalog/Decor/DecorRows.php`, `src/Admin/Pages/DecorMake.php`, `src/Admin/MakeActions.php`, `tests/`, tài liệu | Claude Code, 2027-01-01 | Chủ shop đồng ý phát hành 2027-01-01, PR #107 | Mục 29 |
| T90 | Bản 0.51.0: trang Cấu hình AI test riêng từng phần, model vẽ ảnh Sunburst, chọn chất lượng; rồi vẽ lại bốn tấm #1544. Tệp: `src/Ai/`, `src/Admin/Pages/AiPage.php`, `src/Admin/Pages/DecorMake.php`, `src/Admin/CatalogActions.php`, `src/Admin/MakeActions.php`, `src/Catalog/Decor/Make*.php`, `src/Db/Schema.php`, `assets/`, `tests/`, tài liệu | Claude Code, 2027-01-01 | Đã phát hành 2027-01-01, PR #108, website đã chạy, đã kiểm. Bốn tấm #1544 đã vẽ lại hai lượt, chờ chủ shop xem | Mục 29 |
| T91 | Bản 0.51.1: test vẽ ảnh báo mức chất lượng có tác dụng hay không, lời dặn giữ đúng kiểu ổ đá. Tệp: `src/Ai/ImageCheck.php`, `src/Admin/Pages/AiPage.php`, `src/Admin/Pages/DecorMake.php`, `src/Catalog/Decor/MakePlan.php`, `tests/Unit/`, tài liệu | Claude Code, 2027-01-01 | Đã phát hành 2027-01-01, PR #109 | Mục 29 |
| T92 | Bản 0.52.0: AI dựng bộ ảnh bằng cách chỉnh ảnh chụp thật, đọc cấu tạo trước, so từng tấm với ảnh chụp; rồi vẽ lại #1544. Tệp: `src/Ai/PieceReader.php`, `src/Ai/SetMaker.php`, `src/Ai/AiClient.php`, `src/Catalog/Decor/Make*.php`, `src/Catalog/Decor/CutStore.php`, `src/Admin/MakeActions.php`, `src/Admin/Pages/DecorMake.php`, `tests/`, tài liệu | Claude Code, 2027-01-01 | Đã phát hành 2027-01-01, PR #110, website đã chạy | Mục 29 |
| T93 | Bản 0.53.0: sửa đúng chỗ sai trên tấm đã vẽ, đầu chấu nhỏ hơn, không chữ khắc giả; rồi vẽ lại #1544. Tệp như T92 | Claude Code, 2027-01-01 | Đã phát hành, PR #111, website đã chạy | Mục 29 |
| T94 | Bản 0.53.1: chỉ tự sửa lỗi cấu tạo, món chiếm đủ khung, tấm 07 một chiếc; rồi vẽ lại #1544. Tệp như T92 | Claude Code, 2027-01-02 | Đã phát hành, PR #112, website đã chạy | Mục 29 |
| T95 | Bản 0.53.2: tấm 04 không xén mép bạc, bông tai giữ hướng từng chiếc. Tệp như T92, thêm `assets/make.js` | Claude Code, 2027-01-02 | Đã phát hành, PR #113, website đã chạy. Năm tấm #1544 chờ chủ shop xem | Mục 29 |
| T96 | Vẽ thử nhẫn #1521, mặt dây #1530; bản 0.53.3: đo độ đậm của đá, nhạt thì tự tô lại. Tệp như T92, thêm `docs/trang-tri/chuan-9-anh.json`, `docs/trang-tri/kiem-bo.py` | Claude Code, 2027-01-02 | Đã phát hành. Chờ chủ shop xem ba món | Mục 29 |
| T97 | Bản 0.54.0: khai báo cấu tạo từng bộ phận trước khi AI vẽ, bot lưu nháp thì tự đọc ảnh. Tệp: `src/Catalog/Decor/Build.php`, `MakeAuto.php`, `MakePlan.php`, `MakeStore.php`, `src/Ai/PieceReader.php`, `SetMaker.php`, `src/Admin/MakeActions.php`, `src/Admin/Pages/DecorMake.php`, `tests/` | Claude Code, 2027-01-02 | Đã phát hành, PR #116. Vẽ lại #1544, #1521: chấu đúng lá dẹp. 0.54.1 sửa ba chỗ thấy khi vẽ. Chờ chủ shop xem |
| T68 | Sửa màu đá 28 ảnh nhẫn, mặt dây theo ảnh chuẩn, thay trên website và Shopee. [Bàn giao](BAN-GIAO-MAU-DA-NHAN-MAT-DAY.md) | Codex nhận 2026-12-29, chủ shop giao 2026-12-28 | Xong ngày 2026-12-29, `2cacfdb`, [PR #85](https://github.com/tnfsmith/opalina-shopee/pull/85) | Đủ 28 ảnh nguồn. Bản nháp: Đã ghi 14/14 dòng. Đã kiểm 11 bài Shopee và 9 sản phẩm website. Cập nhật mẫu 0/0. Kho R2 báo Đủ 2.415/2.415 lúc 13:52 |
| T45 | Đổi ảnh hàng loạt sang Bộ 9 Ảnh: 14 bài Shopee và 33 sản phẩm website còn lại | Claude Code, chủ shop duyệt | ✅ 2026-12-26 19:03 | 14 bài Shopee xong 18:23, đã xem từng ảnh đang đăng. 33 sản phẩm website xong 19:03, đã xem từng ảnh; tên, SKU, giá, tồn, mô tả không đổi. 10 bài Shopee "Phải xem riêng" để riêng vì SKU ghép nhầm hoặc còn màu chưa ghép |
| T24 | Cất đủ sáu mẫu cho mọi sản phẩm | Claude Code | ✅ 2026-12-25 12:32 | Đọc trang Kho ảnh R2: 1.425 trên 1.425 ảnh, 1,6 GB, nặng nhất 1,9 MB, không ô nào thiếu |
| T11 | Tải ảnh bìa và banner lên Trang Trí Shop | Chủ shop | ⬜ | Cỡ Shopee nhận đã ghi ở mục 19 |

## 9. Quyết định

| Ngày | Quyết định | Ai |
|---|---|---|
| 2026-12-24 | Duyệt mẫu trước, viết mã sau | Chủ shop |
| 2026-12-24 | Shop là Mall: 9 ảnh, 5.000 ký tự | Chủ shop |
| 2026-12-24 | Duyệt ba mẫu Lụa Ngà, Đêm Ngọc, Xuân Son | Chủ shop |
| 2026-12-24 | Logo chuẩn: vòng chữ O có viên ngọc và chữ OPALINA. Bản nét ở `trang-tri/logo.js` | Chủ shop |
| 2026-12-24 | Moissanite trắng và xanh lá có kèm GRA. Đá quý: kiểm định GRA theo yêu cầu | Chủ shop |
| 2026-12-24 | Được xem trước nhiều sản phẩm rồi bấm một lần để đổi hết | Chủ shop |
| 2026-12-24 | Thêm mẫu thứ tư, riêng cho Opalina | Chủ shop |
| 2026-12-24 | Duyệt PR #52 (gồm mẫu Vòng Ngọc) và phát hành 0.31.0 | Chủ shop |
| 2026-12-24 | Cất các bộ ảnh ghép sẵn trên Cloudflare R2, tài khoản Cloudflare của Opalina, khi cần thì kéo về đưa lên website và Shopee | Chủ shop |
| 2026-12-24 | Duyệt PR #53 và phát hành 0.32.0 | Chủ shop |
| 2026-12-24 | Ảnh ghép từ khung phải đạt chất lượng cao nhất, lên Shopee phải dưới 2 MB | Chủ shop |
| 2026-12-24 | Duyệt PR #54 và phát hành 0.33.0 | Chủ shop |
| 2026-12-24 | Thêm mẫu thứ năm: ảnh bìa nền trắng, thấy rõ sản phẩm, chữ đen, logo phía trên. Làm xong thì gộp và phát hành luôn | Chủ shop |
| 2026-12-25 | Tách nền mọi ảnh sản phẩm, trừ ảnh người mẫu; cất trên R2; thêm mẫu Nền Trắng Tách Nền; làm xong thì gộp, phát hành và cập nhật website, không cần hỏi lại | Chủ shop |
| 2026-12-25 | Làm 0.36.0, ghép thử Nhẫn Moissanite Trắng. Có ảnh người thật đeo thì dùng, không bắt mẫu nào cũng phải có. Không cứng nhắc theo quy định ảnh của Mall, chủ shop tự chịu trách nhiệm. Chỉ dùng plugin, Canva Pro, LLM đang có | Chủ shop |
| 2026-12-25 | Ảnh gói quà phải có đủ hộp đựng, bố trí sang trọng, giỏ xách không bị nhăn | Chủ shop |
| 2026-12-25 | Duyệt PR #62 và phát hành 0.36.0 | Chủ shop |
| 2026-12-25 | Ghi 11 mô tả Moissanite đã sửa câu GRA lên Shopee | Chủ shop |
| 2026-12-25 | Bỏ mức 20 ảnh mỗi ngày của Canva, tăng tới mức Canva cho phép. Ảnh gói quà dùng ảnh thật hộp mở có nhẫn ngọc trai, to và rõ, bỏ nền và viền thừa | Chủ shop |
| 2026-12-25 | Duyệt PR #63, phát hành 0.37.0, cập nhật website, đổi lại ảnh nhẫn #1524 trên hai sàn | Chủ shop |
| 2026-12-25 | Duyệt PR #64 và phát hành 0.38.0 | Chủ shop |
| 2026-12-25 | Xem yêu cầu ảnh trong Trang Trí Shop rồi sửa ảnh bìa, banner cho đúng. Gộp, phát hành 0.39.0, cập nhật website và kiểm tra lại, không cần hỏi thêm | Chủ shop |
| 2026-12-25 | Ảnh cận cảnh phải căn giữa, thấy trọn món hàng, bông tai đủ đôi. Ảnh gói quà: hộp ngọc trai nhỏ lại 15–20%, thêm giấy GRA, các thẻ dựng nghiêng. Moissanite có giấy và thẻ GRA; đá quý, ngọc trai có thẻ khi khách yêu cầu. Ảnh bìa gian hàng phải sang trọng, theo dịp, bày món thật | Chủ shop |
| 2026-12-25 | Đổi bốn nhẫn #1520–#1523 sang Bộ 9 Ảnh, khôi phục bản nét của bảy ảnh 3279–3285, cất Bộ 9 Ảnh vào kho R2 | Chủ shop |
| 2026-12-26 | Phần nối kho R2 nằm trong Cài đặt. Cho nối nhiều tài khoản R2, chọn cách cất: xoay vòng hoặc theo từng đợt có mốc thời gian, không để thất lạc ảnh và video | Chủ shop |
| 2026-12-26 | Ảnh gói quà: thẻ bảo hành nằm giữa hai cụm hộp, không che hộp trang sức; thiệp cảm ơn không che túi; cả cụm cách mép trái | Chủ shop |
| 2026-12-26 | Thiếu ảnh thì bổ sung từ website theo tên tệp có SKU, không dùng lại ảnh khung cũ trên Shopee làm mặc định | Chủ shop |
| 2026-12-26 | Thêm nhiều bộ ảnh bìa theo kiểu phẳng, tinh giản: một màu nền, chữ lớn, nhãn trong khung nét mảnh | Chủ shop |
| 2026-12-26 | Đổi ảnh hàng loạt sang Bộ 9 Ảnh: chưa quyết, hỏi lại ở phiên sau | Chủ shop |
| 2026-12-26 | Đồng ý gộp PR #69 và phát hành 0.40.0 | Chủ shop |
| 2026-12-26 | Nhãn của bộ Sương Sớm theo màu từng loại đá, không phá màu chung của banner. Xong thì gộp, phát hành, cập nhật website và tự kiểm tra, không cần hỏi lại | Chủ shop |
| 2026-12-26 | Thẻ và giấy GRA chỉ dành cho Moissanite trắng và xanh. Đá quý và ngọc trai: phiếu kiểm định DOJILAB theo yêu cầu. Ảnh phải ghi rõ để khách phân biệt. Thay cho câu GRA của đá quý chốt ngày 2026-12-24 | Chủ shop |
| 2026-12-26 | Có nơi theo dõi và cập nhật các bài đang dùng bản vẽ cũ của một mẫu. Xong thì gộp, phát hành 0.41.0, cập nhật website và tự kiểm tra | Chủ shop |
| 2026-12-26 | Phí làm phiếu kiểm định DOJILAB do khách trả | Chủ shop |
| 2026-12-26 | Đồng ý gộp PR #72, phát hành 0.41.1, cập nhật website và thay ảnh cho bốn món đá quý đang dùng Bộ 9 Ảnh | Chủ shop |
| 2026-12-26 | Cập nhật ảnh mới cho sáu sản phẩm đang dùng bản vẽ cũ; đổi bài mặt dây Garnet sang Bộ 9 Ảnh | Chủ shop |
| 2026-12-26 | Đồng ý bỏ tấm ảnh nhầm khỏi bộ của #1539, rồi đổi 14 bài Shopee và 33 sản phẩm website sang Bộ 9 Ảnh. Thay cho dòng "chưa quyết" ở trên. 10 bài "Phải xem riêng" để riêng | Chủ shop |
| 2026-12-26 | Đồng ý gộp PR #73, phát hành 0.41.2, kiểm tra các chỗ còn dang dở và bám sát | Chủ shop |
| 2026-12-26 | 12 tên đề xuất: ghi chú lại, chủ shop đọc kỹ rồi quyết sau, chưa đổi tên nào | Chủ shop |
| 2026-12-26 | Dây chuyền ngọc trai xuyên tâm là "Bạc hồng", không phải "Vàng kim". Mỗi bộ ảnh bìa ít nhất ba ảnh cho từng chỗ, phối nhiều loại trang sức. Thêm bốn bộ kiểu phẳng và năm bộ cảnh theo dịp là bản đổi màu của bộ đã có. Có tệp zip tải hết một bộ. Kiểm tra cỡ theo Shopee, rồi gộp và phát hành 0.43.0 luôn | Chủ shop |
| 2026-12-28 | Dùng bộ tạo ảnh trong tài khoản Codex của chủ shop để làm lại ảnh bông tai bị mất nét, cong, thiếu chi tiết; đưa lên website và Shopee theo Bộ 9 Ảnh, mọi ảnh phải nằm trong kho R2 | Chủ shop |
| 2026-12-28 | Bông tai 4 cánh hoa và bông tai nụ Moissanite xanh lá dùng cùng một loại đá, nên ảnh phải cùng một màu xanh. Màu chuẩn là bông tai nụ (ảnh 2098). Chỉ sửa viên đá, phần còn lại giữ nguyên | Chủ shop |
| 2026-12-28 | Màu chuẩn của đá lấy từ ảnh đã chỉnh sửa: trắng, xanh lá, vàng, tím, đỏ, xanh chuối (Peridot). Sản phẩm khác cứ áp màu chuẩn đó vào. Không so với ảnh chụp, vì ảnh chụp bị ám màu | Chủ shop |
| 2026-12-28 | Đồng ý gộp PR #83; sửa màu bốn ảnh 1491, 2100, 1513, 2101 theo ảnh chuẩn rồi thay lên website và Shopee | Chủ shop |
| 2026-12-28 | Gộp PR #84. Việc sửa màu đá 28 ảnh nhẫn, mặt dây giao cho Codex, kèm bàn giao trong repo | Chủ shop |
| 2026-12-29 | Duyệt 1481 sau khi bỏ chấm đỏ, 1483 giữ nguyên và 2165 sau khi sửa chấu, giữ bề mặt bạc thật sát chân đá. Chỉ thay ảnh đã xem trước trong phạm vi T68. Không đổi mẫu, thứ tự hay ảnh đại diện | Chủ shop |
| 2026-12-29 | T69 giữ logo Opalina hiện tại, thử tăng bóng, độ nét và sửa chữ cho Bộ 9 Ảnh. Gửi bộ mẫu để duyệt trước khi áp dụng hàng loạt | Chủ shop |
| 2026-12-29 | T70 phục dựng các vòng nhẫn bị mất, bo tròn và thu theo góc nhìn, bạc sáng bóng, rõ nét, có bóng đổ, không che khuất hoặc đen | Chủ shop |
| 2026-12-29 | T71 tách nền, làm bóng và thêm bóng đổ cho cả ảnh cận cảnh lẫn các góc sản phẩm còn lại theo mẫu mới | Chủ shop |
| 2026-12-30 | T72 sửa thân nhẫn Citrine cho tròn đầy và cân như các màu khác, ổ nhẫn thẳng và đủ sáu chấu | Chủ shop |
| 2026-12-30 | T73 chỉ đề xuất một mẫu cho chủ shop duyệt trước khi làm hàng loạt | Chủ shop |
| 2026-12-30 | T74 dùng ảnh mẫu thật do chủ shop gửi, chấu khi đeo chỉ như chấm nhỏ, giữ hộp quà cũ và trình duyệt lại một bộ | Chủ shop |
| 2026-12-30 | T75 thu nhỏ chấu giữ đá ở các tấm sản phẩm còn lại của mẫu Citrine | Chủ shop |
| 2026-12-30 | Duyệt [T75](trang-tri/t75/README.md) làm mẫu thiết kế thống nhất cho các Bộ 9 Ảnh tiếp theo. Sản phẩm phải có bóng tự nhiên, cao cấp. Căn riêng từng món, giữ logo và chữ rõ. Chưa cho phép đăng hàng loạt | Chủ shop |
| 2026-12-30 | Duyệt bộ nhẫn [#1521 của T77](trang-tri/t77/README.md), dựng tiếp #1520, #1522, #1523, #1524 theo cùng kiểu. Chưa cho phép đăng | Chủ shop |
| 2026-12-30 | Duyệt bốn bộ nhẫn #1520, #1522, #1523, #1524 của T77, dựng tiếp nhóm bông tai còn lại. Chưa cho phép đăng | Chủ shop |
| 2026-12-30 | Bảy đôi 4 cánh hoa của T78: viền mảnh hơn, viên đá tròn trọn vẹn như bông tai nụ, tấm 05 đổi thành đôi đứng thẳng trên chốt để không giống tấm 01 | Chủ shop |
| 2026-12-30 | 4 cánh hoa phải đúng ba ảnh chụp thật 1486, 1489, 2110: cánh dày, bốn chấu trụ, đá tròn đáy nhọn. Dựng một mẫu, duyệt rồi mới làm phần còn lại. Thay cho yêu cầu cánh mảnh ở dòng trên | Chủ shop |
| 2026-12-30 | Mẫu #1525: cánh bớt dày một chút, bốn chấu nhỏ hơn một chút cho thanh | Chủ shop |
| 2026-12-30 | Duyệt mẫu 4 cánh hoa #1525, dựng tiếp sáu đôi còn lại theo đúng mẫu này. Chưa phải duyệt đăng | Chủ shop |
| 2026-12-30 | Duyệt cả 11 đôi bông tai còn lại của T78, dựng tiếp nhóm mặt dây. Chưa phải duyệt đăng | Chủ shop |
| 2026-12-31 | Lòng vỏ ốc #3223 là bạc, không mạ vàng. Màu ngọc của #3223, #3248, #1540 và ba lắc tay đã giống viên thật. Dây chuyền #2740 là Bạc S925, khóa dây dựng đúng | Chủ shop |
| 2026-12-31 | Đồng ý đổi ảnh nhẫn #1521 trên website và Shopee theo bản xem trước T83, kèm ba câu nói về ảnh. Chỉ cho món này | Chủ shop |
| 2026-12-31 | Đồng ý thay ảnh bảng size cũ của bài Shopee 50263321906 và đổi ảnh 10 size nhẫn #1521 trên website sang ảnh bìa mới | Chủ shop |
| 2026-12-31 | Đồng ý đổi ảnh bốn nhẫn #1520, #1522, #1523, #1524 trên website và Shopee theo bản xem trước T84, kèm ba câu nói về ảnh, bảng size và ảnh 10 size. Chỉ cho bốn món này | Chủ shop |
| 2026-12-31 | Đổi ảnh 13 đôi bông tai trên cả hai sàn theo bộ T75, T78. Đưa ảnh đã duyệt vào Bộ 9 Ảnh để đổi đồng loạt, giữ ảnh an toàn trên R2 và lấy từ R2 về lại hai sàn khi cần | Chủ shop |
| 2026-12-31 | Đồng ý gộp PR #95 và phát hành 0.47.0, dùng câu mới về ảnh ở mục 26. Duyệt ba bộ cho bài Shopee bán sáu đôi (54863586985, 51713596207, 42687255000), bỏ dòng "Sáu Loại Đá 4 Li" trên ảnh bìa | Chủ shop |
| 2026-12-31 | Đồng ý gộp PR #96 và đổi ảnh các bộ còn lại T79–T82 trên cả hai sàn | Chủ shop |
| 2026-12-31 | Duyệt năm bộ T86 cho bài Shopee bán nhiều loại đá (51313538626, 45613575647, 52613543244, 57913555765, 45163612220) và đổi ảnh năm bài đó | Chủ shop |
| 2026-12-31 | Duyệt 78 ảnh phân loại T87 và đồng ý làm bản 0.48.0. Plugin được đổi ảnh của phân loại đang bán, sau khi xem trước và bấm nút. Phát hành thì hỏi lại | Chủ shop |
| 2026-12-31 | Đồng ý gộp PR #99 và phát hành 0.48.0 | Chủ shop |
| 2026-12-31 | Đổi ảnh phân loại trên website và Shopee bằng 78 ảnh đã duyệt | Chủ shop |
| 2027-01-01 | Đồng ý gộp PR #100 và phát hành 0.48.1 | Chủ shop |
| 2027-01-01 | Duyệt năm ảnh ghép đeo trên cổ cho tấm 02 của mặt dây 3 cánh hoa, thay trên website và Shopee | Chủ shop |
| 2027-01-01 | Ảnh đưa lên hai sàn phải theo đúng chuẩn Bộ 9 Ảnh hiện tại, không lệch khi đổi AI. Đặt quy tắc rõ ràng cho mọi nguồn, kể cả bot Telegram và content.opalina.vn | Chủ shop |
| 2027-01-01 | Đồng ý gộp PR #102, phát hành 0.49.0. Website cập nhật xong thì gộp PR #84 ở repo bot và đưa bản bot mới lên n8n | Chủ shop |
| 2027-01-01 | Đồng ý gộp PR #103. Muốn plugin dùng AI đang nối để dựng bộ ảnh cho sản phẩm mới, cùng một chuẩn. Skill Hermes đã cập nhật bản mới nhất | Chủ shop |
| 2027-01-01 | Đồng ý gộp PR #104, phát hành 0.50.0. Sửa bot để bài Facebook soạn từ Telegram dùng Bộ 9 Ảnh đã duyệt khi sản phẩm đã có | Chủ shop |
| 2027-01-01 | Đồng ý gộp PR #107, phát hành 0.50.1, cập nhật website và vẽ thử #1544 | Chủ shop |
| 2027-01-01 | Làm lại trang Cấu hình AI trước khi vẽ tiếp: model ảnh phải là `cx/gpt-image-2.6-sunburst`, chọn được chất lượng, test riêng hoặc theo nhóm. Đồng ý gộp, phát hành, cập nhật website. Nhận cỡ chấu tấm 03 của bộ vẽ thử #1544, cho vẽ lại 01, 05, 06, 07 | Chủ shop |
| 2027-01-01 | Đồng ý phát hành 0.51.1, vẽ lại tấm 03 của #1544, thử mức `original` của 9Router. Từ nay Claude Code được tự gộp PR và phát hành plugin. Làm tới khi ảnh đẹp, chi tiết, chính xác, có luật rõ để không phải chỉnh lại | Chủ shop |
| 2027-01-02 | Ảnh AI phải đúng kiểu chấu của món thật: chấu lá dẹp không được vẽ thành thanh tròn hay chấm tròn. Khai báo cấu tạo chi tiết từng loại món trước khi vẽ, không để AI đoán. Hoàn chỉnh luồng ảnh thô từ Telegram tới Facebook, website, Shopee | Chủ shop |

## 10. Câu hỏi còn mở

1. ~~Banner quay vòng trên Trang Trí Shop nhận cỡ nào?~~ Đã rõ ngày 2026-12-25, bảng ở mục 19.
2. ~~Ai trả phí làm phiếu kiểm định DOJILAB?~~ Khách trả, chủ shop chốt ngày 2026-12-26, ghi vào ảnh từ 0.41.1. Mức phí và thời gian làm phiếu chưa có, nên ảnh không ghi.
3. `get_item_limit` trả bao nhiêu ký tự cho các ngành của shop? Website đã chạy 0.31.0, xem khi soạn bài lần tới.
4. **Đã chốt 2026-12-30:** dùng [chuẩn T75](trang-tri/CHUAN-BO-9-ANH.md) thay phong cách thử T69 cho các bộ tiếp theo.
5. Chủ shop chọn những mã nào trong [bộ nhẫn T70](trang-tri/t70/README.md) sau khi đối chiếu với sản phẩm thật?
6. Những bộ nào ở [T71](trang-tri/t71/README.md) khớp món thật và được chọn? Riêng #1521 dùng [bản sáu chấu T72](trang-tri/t71/duyet/1521/tong-quan.jpg) để duyệt.
7. **Đã chốt 2026-12-30:** T75 là mẫu chuẩn. Việc đăng lên từng sàn và duyệt các bộ nhẫn là quyết định riêng.

## 11. Nhật ký

- **2026-12-30, Claude Code, T77** · Nhận ở `75ade8c`. Dựng một bộ nhẫn #1521 theo chuẩn T75 bằng công cụ tạo ảnh của Codex. Chấu mảnh, đủ sáu chấu, nền trắng tuyệt đối, bóng có sẵn trong ảnh. Tấm 02 là ảnh người thật 2182, chỉ đổi màu viên đá. Ảnh 2160 trong bài là nhẫn bốn chấu, khác mẫu, cần chủ shop xem.
- **2026-12-30, Claude Code, T77** · Chủ shop duyệt #1521. Dựng tiếp #1520, #1522, #1523, #1524 bằng cách đổi viên đá trên năm ảnh đã duyệt của #1521, nên năm nhẫn cùng dáng và cùng bóng. Thêm tấm gói quà và bảo hành có GRA cho Moissanite. Ảnh đeo #1524 giữ nguyên ảnh chụp. Phần hỏi đáp của #1522, #1523 ghi "không dùng ảnh dựng", cả năm bài ghi ảnh tự chụp trên mẫu thật: phải sửa các câu đó trước khi đăng.
- **2026-12-30, Claude Code, T78** · Dựng xong 12 đôi bông tai. Nụ tròn đổi viên đá trên năm góc của T75. Đôi 4 cánh hoa dựng khuôn mới bằng Codex, rồi đổi đá ngay trên máy bằng `doi-da.py`, nên cả nhóm cùng dáng và không tốn lượt AI. Peridot #3671 có thể dùng chốt khác, chờ chủ shop so với hàng thật. Topaz #1541, #1553: mô tả website ghi "trong suốt", ảnh thật là xanh dương.
- **2026-12-30, Claude Code, T78** · Sửa bảy đôi 4 cánh hoa theo góp ý: dựng lại khuôn cả năm góc, bỏ thanh bạc che mép đá, cánh mảnh, đầu chấu nhỏ, tấm 05 đứng thẳng, tấm 01 xoay nghiêng rõ. Bảy bộ qua `kiem.py`. Cánh nay mảnh hơn hàng thật, đã báo chủ shop.
- **2026-12-30, Claude Code, T78** · Bỏ bản cánh mảnh. Dựng lại #1525 từ ảnh tách nền thật làm mẫu, qua `kiem.py`. Sáu đôi còn lại chờ duyệt mẫu.
- **2026-12-30, Claude Code, T78** · #1525: thành cánh thấp đi khoảng 30%, chấu nhỏ đi khoảng 25–35%, qua `kiem.py`. Vẫn chờ duyệt mẫu.
- **2026-12-30, Claude Code, T78** · Dựng xong #1526, #1527, #1528, #1529, #1553, #3671 theo mẫu #1525, qua `kiem.py`, xem từng bộ bằng mắt. Chờ duyệt.
- **2026-12-30, Claude Code, T79** · Nhận 16 mặt dây đá: #1530–#1538, #1547, #1548, #1555, #3653, #3657, #3661, #3665. Khuôn lấy từ ảnh chụp thật.
- **2026-12-30, Claude Code, T79** · Dựng xong 16 bộ. Ba khuôn, mỗi khuôn năm góc, do Codex dựng từ ảnh chụp thật; màu đá đổi trên máy. Phát hiện mặt dây 3 cánh hoa có hai chiều xoáy, nên #1531, #1537 dùng khuôn lật ngang. Chín món không có ảnh người đeo, tấm 02 dùng ảnh bối cảnh thật. Chờ duyệt.
- **2026-12-30, Claude Code, T79** · Chủ shop góp ý: khoen của mặt dây một viên nhìn hơi dài, rút ngắn khoảng 1/10; mặt dây 3 cánh và 4 cánh giữ nguyên. Đã sửa tấm 01, 03–07 của #1547, #1548, #3653, #3657, #3661, #3665 bằng `rut-khoen.py`. Sáu bộ qua `kiem.py`. Chờ duyệt.
- **2026-12-31, chủ shop** · Duyệt hình cả 16 mặt dây T79, dựng tiếp nhóm dây chuyền. Chưa phải duyệt đăng.
- **2026-12-31, Claude Code, T80** · Nhận bốn dây chuyền #1539, #1540, #2859, #2740.
- **2026-12-31, Claude Code, T80** · Dựng xong bốn bộ, 20 góc do Codex dựng từ ảnh chụp thật. #1540 không có ảnh người đeo. Ảnh đeo 2119 của dây bướm đang nằm trong #1539 trên website. Chất liệu và khóa của #2740 cần chủ shop xác nhận. Chờ duyệt.
- **2026-12-31, chủ shop** · Duyệt hình cả bốn dây chuyền T80, dựng tiếp nhóm vòng tay. Chưa phải duyệt đăng. Chưa trả lời về chất liệu, khóa của #2740 và màu ngọc #1540.
- **2026-12-31, Claude Code, T81** · Nhận ba lắc tay #3180, #3239, #3233. Mỗi món có một ảnh trọn món và một ảnh đeo thật.
- **2026-12-31, Claude Code, T81** · Dựng xong ba bộ, 15 góc do Codex dựng từ ảnh chụp thật. Lắc cỏ đen đổi màu khảm từ khuôn cỏ trắng. Màu ngọc cần chủ shop so với viên thật. Chờ duyệt.
- **2026-12-31, chủ shop** · Duyệt hình cả ba lắc tay T81, dựng tiếp hai mặt dây ngọc trai. Chưa phải duyệt đăng. Chưa trả lời riêng về màu ngọc và số khoen nối.
- **2026-12-31, Claude Code, T82** · Nhận hai mặt dây ngọc trai #3223, #3248.
- **2026-12-31, Claude Code, T82** · Dựng đủ chín tấm #3223 và bảy tấm #3248. Codex hết hạn mức trước khi vẽ góc 05, 07 của #3248. Lòng vỏ ốc nhìn trên ảnh đeo là bạc soi màu ngọc, không phải mạ vàng; chờ chủ shop xác nhận.
- **2026-12-31, chủ shop** · Duyệt hình #3223, vẽ nốt #3248. Chưa phải duyệt đăng. Chưa trả lời riêng về lòng vỏ bạc và màu ngọc.
- **2026-12-31, Claude Code, T82** · Codex có lại hạn mức, đã vẽ nốt góc 05, 07 của #3248. Đủ chín tấm, chờ duyệt.
- **2026-12-31, chủ shop** · Duyệt hình #3248, bảo gộp PR #87 đến #92 vào `main`. Chưa phải duyệt đăng. Chưa trả lời riêng về lòng vỏ bạc và màu ngọc.
- **2026-12-31, Claude Code, T83** · Đọc hai trang đang bán của #1521 và soạn bản xem trước. Bộ mới thiếu bảng size nên dựng thêm một tấm; Shopee có ô Bảng quy đổi kích cỡ đang trống. Ba câu "tự chụp" phải sửa cùng lúc với ảnh.
- **2026-12-31, Claude Code, T83** · Chủ shop đồng ý đổi. Website xong 11:21, mô tả Shopee 11:26, ảnh Shopee 11:29. Ô Bảng quy đổi kích cỡ đã có ảnh cũ, ghi "đang trống" ở dòng trên là sai, nên chưa động vào. Plugin chặn mô tả quá 18 hashtag, bài có 19 nên câu 6 sửa trong Kênh Người Bán.
- **2026-12-31, Claude Code, T83** · Chủ shop đồng ý thêm: thay ảnh bảng size cũ trên Shopee và ảnh 10 size trên website. Xong 11:35, đã đọc lại hai sàn.
- **2026-12-31, chủ shop** · Đồng ý gộp PR #93, bảo soạn bản xem trước cho bốn nhẫn còn lại.
- **2026-12-31, Claude Code, T84** · Đọc bốn bài Shopee và bốn trang website. Cả bốn có đúng ba câu "tự chụp" và dùng chung ảnh bảng size cũ. Dựng bốn bảng size bằng mẫu T83.
- **2026-12-31, Claude Code, T84** · Chủ shop đồng ý đổi. Bốn câu và bốn bảng size trên Shopee xong trước 12:02, website xong 12:02, 9 ảnh Shopee của bốn bài xong 12:17. Đã đọc lại hai sàn. Ảnh nhỏ từng size trên Shopee của năm nhẫn vẫn là ảnh cũ.
- **2026-12-31, chủ shop** · Đã cập nhật website lên 0.47.0, bảo đổi 13 đôi bông tai.
- **2026-12-31, Claude Code, T85** · Tải 21 bộ, 194 ảnh lên R2. Đổi thử #1529, rồi đổi các dòng còn lại, không dòng nào lỗi. Đọc lại 13 sản phẩm website và 11 bài Shopee: đúng ảnh, đúng thứ tự, đúng câu mới. Bài 54863586985 đang chờ Shopee duyệt. Ảnh nhỏ từng phân loại trên Shopee vẫn là ảnh cũ.
- **2026-12-31, chủ shop** · Đồng ý gộp PR #96 và đổi ảnh các bộ còn lại.
- **2026-12-31, Claude Code, T86** · Tải 25 bộ, 225 ảnh lên R2. Đổi thử #1534 rồi đổi các dòng còn lại: 25 sản phẩm website, 10 bài Shopee. Dựng năm bộ cho năm bài Shopee bán nhiều loại đá, trình chủ shop.
- **2026-12-31, chủ shop** · Duyệt năm bộ, đồng ý đổi năm bài đó.
- **2026-12-31, Claude Code, T86** · Đổi xong năm bài. Đọc lại 15 bài Shopee: đúng 135 ảnh, đúng thứ tự, đúng câu mới. Hai bài có lúc vẫn báo cần đổi vì Shopee trả mô tả cũ ngay sau khi ghi; đọc lại dữ liệu là hết, không ghi thêm lần nào.

- **2026-12-31, Claude Code, T87** · Đọc lại 43 sản phẩm website và 32 bài Shopee: ảnh đúng bộ đã duyệt, trừ bài 45763616738 đang chờ Shopee duyệt. R2 kiểm kê đủ. Dựng 78 ảnh phân loại, gán cho 164 phân loại Shopee và 78 biến thể website. Chưa ghi gì lên hai sàn.

- **2026-12-30, Codex, T76** · Nhận ở `9e8ad73`. Ghi quyết định duyệt mẫu T75 và cách kiểm bóng vào [quy cách chung](trang-tri/CHUAN-BO-9-ANH.md). Các mốc chờ duyệt T75 trước đây là lịch sử. Không sửa ảnh hoặc plugin.

- **2026-12-30, Codex, T75** · Hoàn thành bộ duyệt ở `cfc759e`. Đã đối chiếu 10 vùng đá, thước 4 mm, logo và chữ. Dựng lại trùng 9 JPEG và tổng quan; ZIP trùng cả 9 tấm. PHPUnit 590/590, PHPCS và PHPStan đạt. Bàn giao [PR #86](https://github.com/tnfsmith/opalina-shopee/pull/86), chưa ghi lên hai sàn hoặc R2.

- **2026-12-30, Codex, tiếp nối T75** · Phiên trước đã lưu T73–T74 và nhận T75 trên cùng nhánh nhưng chưa đẩy. Cập nhật thêm `AGENTS.md` và chỉ dẫn ở T69, T71, T73, T74 để các phiên sau chọn đúng bản #1544. Giữ ảnh người mẫu thật, bảng có ảnh đeo và ZIP chứa ảnh đó trên máy chủ shop.

- **2026-12-30, Codex, T75** · Nhận việc ở `02fb506`. Dùng lại trình dựng T69 và đọc các tấm T74. Mọi bản mới lưu riêng trong T75.

- **2026-12-30, Codex, T74** · Nhận việc ở `1d091dd`. Đọc lại bảy tấm T73, dùng trình dựng T69 và ảnh `img/qua.webp` trong thư mục trang trí. Giữ nguyên các bản trước.
- **2026-12-30, Codex, T74** · Trình dựng `d5b1c37`. Đã kiểm cú pháp, xem ảnh, đo màu đá, kiểm tra 9 JPEG và ZIP. Bảy tấm còn lại khớp T73 theo SHA-256. Chưa chạy Composer hoặc CI cho mẫu cục bộ. Chờ chủ shop duyệt.

- **2026-12-30, Codex, T71** · Tách phần vẽ chữ, logo, bóng và kiểm tra ảnh dùng chung ở `docs/trang-tri/t69/mau.js`, `mau-chung.js` và `dung.mjs` để T71 dùng lại. Kiểm tra bộ T69 không đổi sau khi tách.

- **2026-12-24, Claude Code:** xong T0. Chưa sửa mã plugin.
- **2026-12-24, Claude Code:** xong T2–T8. Chưa ghi gì lên Shopee hay website thật.
- **2026-12-24, Claude Code:** chủ shop duyệt, gộp PR #52, phát hành 0.31.0.
- **2026-12-24, Claude Code:** website chạy 0.31.0, kiểm tra xong T12. Thấy ảnh khung cũ chỉ có trên Shopee vẫn nằm cuối bài sau khi đổi mẫu, nên thêm lựa chọn giữ hay bỏ. Viết T13.
- **2026-12-24, Claude Code:** website chạy 0.32.0, kho R2 thật nối được, xong T16. Đo ảnh thấy chưa nét nhất, viết T17. Chưa ghi gì lên Shopee.
- **2026-12-24, Claude Code:** chủ shop duyệt, gộp PR #54, phát hành 0.33.0. Viết xong T19. Chưa ghi gì lên Shopee.
- **2026-12-25, Claude Code:** đổi thử Mặt Dây Garnet trên shop thật. Thấy Shopee trả bộ ảnh cũ ngay sau khi nhận bộ mới, và ảnh mới chỉ được xem khi mở tab Ảnh và bài đăng; cả hai sửa trong 0.35.0.
- **2026-12-25, Claude Code:** kiểm tra kho R2: đủ 360/360 ảnh nhưng chỉ của 18 trên 37 sản phẩm. Viết T21.
- **2026-12-25, Claude Code:** gộp PR #56, phát hành 0.35.0, cập nhật website, xong T22. Thấy nhiều album có cùng một ảnh hai, ba lần nên dừng lượt cất, viết T23 trước. Chưa ghi gì lên Shopee.
- **2026-12-25, Claude Code:** website chạy 0.35.2 mà vẫn sót ảnh trùng. Thư viện có 134 ảnh `-scaled` nhưng chỉ 4 ảnh còn `original_image`, trong khi tệp gốc vẫn còn trên máy chủ. Nghĩa là bốn mẫu có cảnh chụp và Nền Trắng lâu nay ghép từ bản đã nén, T17 và T18 chưa đạt như đã ghi. Viết T25.
- **2026-12-25, Claude Code:** website lên 0.36.0. Nhờ AI thật xem 5 ảnh của Nhẫn Moissanite Trắng 7 Li: nhận đúng cả 5. Đổi món này sang Bộ 9 Ảnh trên Shopee và website, tải ảnh hai bên về xem lại, đủ 9 ảnh và đúng thứ tự. Khôi phục được ở Shopee Sync → Ghép 2 sàn → tab Bản nháp. Thấy hai việc nhỏ, để dành cho bản sau: plugin Imagify trên website nén thêm ảnh trang trí (ảnh 2 từ 329 KB còn 64 KB), và hàng Website ở tab Ảnh và bài đăng không bày ảnh thiết kế (cận cảnh, thông số, size, bảo hành) dù bài có đủ.
- **2026-12-25, chủ shop:** ảnh gói quà giữ cả hai túi, vì túi đỏ đặt trong giỏ Opalina lớn. Sản phẩm Moissanite luôn kèm sẵn GRA, câu "cung cấp khi yêu cầu" chỉ dùng cho đá quý và ngọc trai. Đã sửa 8 bài trên website; nội dung cũ giữ trong meta `opl_desc_backup_20261225`.
- **2026-12-25, Claude Code:** chủ shop đã nối Canva và bật Tự xử lý ảnh mới. Thử 3 ảnh của sản phẩm #3248: ảnh 3244 và 3245 tách xong, cất vào R2, chờ duyệt; áp phích 3246 bị Canva từ chối và plugin báo đúng lý do. Duyệt 3245, chép về Thư viện thành 3288. Ảnh người đeo 3244 giữ nguyên nền, 3246 đánh dấu ảnh có chữ. Kho đủ 1.435 trên 1.435 ảnh. Đọc 11 bài Moissanite trên Shopee: cả 11 còn câu GRA "cung cấp theo yêu cầu", đã soạn sẵn câu sửa trong tab Bản nháp, chưa ghi lên Shopee.
- **2026-12-25, Claude Code:** ghi 11 mô tả Moissanite lên Shopee, cả 11 xong, khôi phục được. Viết 0.37.0 (T34), chủ shop duyệt, gộp PR #63 và phát hành.
- **2026-12-25, Claude Code:** website lên 0.37.0, đổi lại nhẫn #1524. Ảnh gói quà mới trên website giữ nguyên 437.008 byte như lúc ghi, nên Imagify đã chừa ra. Bảy ảnh làm bằng 0.36.0 của món này (3279–3285) vẫn là bản Imagify đã nén, phóng to mới thấy kém nét. Kho R2 đủ 1.435 trên 1.435 ảnh; mẫu Bộ 9 Ảnh chưa được đánh dấu để cất sẵn.
- **2026-12-25, Claude Code:** đổi bốn nhẫn sang Bộ 9 Ảnh. Amethyst (#1522, Shopee 41232265724) và Garnet (#1523, Shopee 53363312635) đổi trên cả hai sàn; Moissanite Xanh Lá (#1520) và Citrine (#1521) mới đổi trên website. Tải ảnh thật của hai sàn về xem: đúng món, dưới 0,6 MB, Imagify không nén. Trước khi đổi đã làm lại bốn ảnh tách nền 1481–1484, vì bản cũ còn dính cuộn vải trắng. Bảy ảnh 3279–3285 đã về bản gốc bằng nút Restore Original của Imagify (ví dụ 3279 từ 57 KB về 208 KB). Đã đánh dấu Bộ 9 Ảnh ở mục Kho ảnh R2; kho đủ 1.758 trên 1.758 ảnh, 1,9 GB, nặng nhất 1,9 MB, xong lúc 21:04.
- **2026-12-25, Claude Code:** hai bài Shopee chưa nhận được Bộ 9 Ảnh vì SKU. Bài Citrine 50263321906 để cả 10 size chung SKU `OPL-RG-AME-7` của Amethyst nên bị ghép nhầm vào #1522; phải ghép lại vào #1521. Bài Moissanite Xanh Lá 50213280233 chưa có SKU ở cả 10 size; phải ghép vào #1520. Sửa ở Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn, chờ chủ shop duyệt.
- **2026-12-25, Claude Code:** đọc lại website (chỉ đọc). Bộ 9 Ảnh: website 5 trên 38 sản phẩm, Shopee 3 trên 28 bài; 15 bài Shopee đổi được ngay, 10 bài phải xem riêng. Kho R2 đủ 1.758 trên 1.758 ảnh. Ảnh cận cảnh của 11 đôi bông tai đều lệch hoặc mất một chiếc, vì AI chỉ được hỏi vị trí một viên đá. Viết T36. Chưa ghi gì lên hai sàn.
- **2026-12-25, Claude Code:** website lên 0.38.0. AI xem lại 129 ảnh, không lỗi, ảnh cận cảnh đạt. Sáu chỗ chưa tốt: AI không tự bắt đầu sau khi cập nhật; khung tròn ở ảnh bảo hành cắt góc món hàng; ảnh góc nhìn cắt món nằm lệch; xem trước cận cảnh mờ; ảnh bìa bị ô tìm kiếm và nút của Shopee che; cỡ banner không khớp chỗ nào của Shopee. Đọc trang Trang Trí Shop thật (chỉ đọc) để lấy yêu cầu. Viết T38. Chưa ghi gì lên hai sàn.
- **2026-12-26, Claude Code:** gộp PR #65, phát hành 0.39.0, cập nhật website lúc 00:18. Tải thử sáu tệp của bộ Đêm Lễ Hội từ website: đúng cỡ, nặng nhất 1.006 KB, banner tab Sản phẩm 228 KB. Kho R2 tự ghép lại các ảnh đã đổi ngay sau khi cập nhật, không phải bấm. AI đã xem hết ảnh từ bản trước nên phần tự xem lại mới thử trên CI, chưa gặp trên website thật. Xem 39 ảnh bảo hành, mọi ảnh cận cảnh và góc nhìn: thấy trọn món. Nhật ký không có lỗi mới. Còn hai ảnh nên canh tay nếu dùng: 2134 (mặt dây nằm hơi cao, trong ảnh phối bộ của Mặt Dây 4 Cánh Hoa Moissanite Xanh Lá) và 1507 (viên ngọc sát mép vòng ở mẫu Vòng Ngọc). Chưa ghi gì lên hai sàn, chưa đụng tới Trang Trí Shop.
- **2026-12-26, Claude Code:** trang Đổi ảnh sản phẩm ở chế độ Chỉ website đếm 40 trong khi website có 38 sản phẩm: #1542 và #1522 mỗi món có hai bài Shopee nên hiện hai dòng. Bấm đổi tất cả thì lần ghi thứ hai bị chặn, ảnh không hỏng nhưng báo lỗi. Viết T40.
- **2026-12-26, Claude Code:** website đã chạy 0.39.1. Chỉ website đếm đúng 38, #1522 và #1542 mỗi món một dòng. Năm nhẫn #1520–#1524 ghi "có 3 ảnh mới hơn ảnh đang đăng". Kho R2 tự vẽ đủ 1.758 ảnh. Nhật ký không có lỗi mới. Chưa đổi ảnh nào trên hai sàn.
- **2026-12-26, Claude Code:** viết 0.40.0 (T41–T44) theo năm yêu cầu của chủ shop. Khi xem ảnh bìa kiểu phẳng dưới lớp chữ của Shopee thì thấy nền sáng làm chữ trắng khó đọc, nên năm bộ nền sáng có nền đậm riêng cho ảnh bìa shop. Chưa ghi gì lên hai sàn, chưa đụng tới kho R2 thật.
- **2026-12-26, Claude Code:** website đã chạy 0.40.0, kiểm tra bằng cách đọc trang. Năm tab Cài đặt mở được; kho R2 cũ nhận đúng, kiểm kê 2.140 tệp không thiếu; Kho ảnh R2 đủ 1.827 trên 1.827 ảnh, nặng nhất 1,9 MB. Bổ sung ảnh: 33 trên 38 sản phẩm đủ chín tấm từ ảnh của chính nó, năm món còn thiếu (#1553, #2740, #2859, #3180, #3223); chưa tải thử ảnh thật. Tám bộ ảnh bìa phẳng ghép đúng cỡ, thẻ dưới 300 KB. Lỗi tìm ra: ảnh gói quà bản có GRA còn hình cũ vì bước xuất chỉ chạy tấm `chin2`, trong khi hai bản đó nằm ở `chin3`. Viết T46. #1525 và #1542 chỉ có hai ảnh gốc nên có hai tấm gần giống nhau, muốn hết thì cần chụp thêm góc. Chưa ghi gì lên hai sàn.
- **2026-12-26, Claude Code:** website đã chạy 0.41.0. Cập nhật mẫu tìm đúng sáu sản phẩm, chủ shop đồng ý, đã cập nhật cả sáu. Đổi bài mặt dây Garnet 47813341874 sang Bộ 9 Ảnh lúc 16:38: Kênh Người Bán có đủ chín tấm mới, nhưng danh sách trong plugin vẫn hiện sáu ảnh cũ. Viết T52. Thấy thêm 12 bài đá quý có tên ghi "Kèm Kiểm Định", viết T54.
- **2026-12-26, Claude Code:** gộp PR #73, phát hành 0.41.2, website đã chạy. Đủ 38 trên 38 sản phẩm website và 18 bài Shopee dùng Bộ 9 Ảnh, Cập nhật mẫu còn 0, kho R2 đủ 1.818 ảnh, nhật ký không có lỗi mới. 10 bài Shopee hiện lại "Phải xem riêng" sau khi lên 0.41.2 và không bị đụng tới. Năm sản phẩm website (#3180, #3223, #3233, #3239, #3248) còn ảnh khuyến mãi Giáng Sinh ở cuối bộ, vì ảnh đã có chữ thì plugin giữ nguyên; hết khuyến mãi thì chủ shop gỡ. Năm sản phẩm chưa đủ chín tấm vì ít ảnh thật: danh sách ở trang Bổ sung ảnh.
- **2026-12-26, Claude Code:** sửa SKU Shopee theo lời chủ shop ([`SKU.md`](SKU.md) mục 3). Bốn bài hết vướng và đã sang Bộ 9 Ảnh, xem từng ảnh đang đăng: 55263313534, 52713595728, 50263321906, 50213280233. Tổng cộng 22 bài Shopee. Còn 9 bài phải xem riêng: 51713596207, 54863586985, 45163612220 (bán nhiều loại đá), 51313538626, 45613575647, 52613543244, 57913555765 (bán trắng và xanh lá), 42687255000 (có Peridot website không bán), 52016440909 (ảnh dọc 3:4).
- **2026-12-26, Claude Code:** gộp PR #74, phát hành 0.42.0, website đã chạy. Ghi nốt 15 SKU phân loại và 16 SKU sản phẩm, đủ 192 trên 192 ([`SKU.md`](SKU.md)). Trang trí giữ nguyên: 22 bài Shopee đúng mẫu, 9 bài phải xem riêng, Cập nhật mẫu còn 0.
- **2026-12-26, Claude Code:** xong T60, T61, T62 (0.43.0). Kiểm lại ảnh JPG thật của cả 22 bộ, thấy vài dòng chữ mất từ cuối: máy chủ thu nhỏ chữ rồi vẫn dài hơn chỗ dành sẵn vài phần nghìn nên bỏ luôn từ cuối. Đã sửa `Composer::fit()` và `assets/decor.js` để thu thêm từng chút trước khi bỏ từ, thêm kiểm thử đo đủ 1.606 dòng chữ. Chủ shop đã cho phép gộp và phát hành từ khi giao việc.
- **2026-12-26, Claude Code:** trước khi gộp, xem ảnh bìa dưới lớp nút của Shopee trên điện thoại thì năm ảnh có mặt dây lấn vào nút Theo dõi 1–3%, một ảnh sát nút; đã dịch và dựng lại cả sáu. Gộp PR #75, phát hành 0.43.0, website đã chạy. Kiểm tra trên website thật: đủ 22 bộ, ba ảnh mỗi chỗ, nhãn "Bạc hồng"; tải thử đủ sáu cỡ đúng kích thước; tệp zip 19 mục, 3–7,5 MB, máy chủ ghép khoảng 7 giây; nhật ký không có lỗi mới. Chưa đưa ảnh nào lên Trang Trí Shop, việc này chủ shop tự làm.
- **2026-12-27, Claude Code:** làm T63 (0.44.0). Nguyên nhân bài 57913555765 báo xong mà Shopee chưa đổi: xem [`PLAN.md`](PLAN.md) mục 9.
- **2026-12-27, Claude Code:** 0.44.0 đã phát hành, đổi xong tám trên chín bài. Lúc xem lại thấy tab Trang trí báo nhầm "Shopee chưa đổi ảnh" cho cả bài đã đổi: bảng này không nạp `told` (`DraftRepository::with_told()`). Sửa trong T64, `CatalogPage::state()` từ nay không nói gì về sàn khi thiếu dữ liệu.
- **2026-12-28, Claude Code:** xong T65. Bảy ảnh ghi lúc 15:04, 29 ảnh ghi lúc 18:45. Ảnh gốc của Topaz 4 cánh hoa (#1553) và Peridot (#3671) quá nhỏ nên Codex phải đoán một số chi tiết; chủ shop cần so với hàng thật.
- **2026-12-28, Claude Code:** xong T66. Bài 29295212966 và website #1525 thay bốn tấm, bài 42687255000 thay một tấm. Đo 21 ảnh đá màu còn lại so với ảnh chuẩn (trừ Peridot vì không có đôi nụ để so): bốn ảnh lệch: 1491, 2100, 2101, 1513, xem mục 24. Đã sửa ở T67.
- **2026-12-28, Claude Code:** xong T67. Bài 53113314088 và website #1529 thay bốn tấm, bài 42687255000 và website #1545 mỗi nơi một tấm. Chủ shop chốt màu chuẩn cho mọi loại sản phẩm. Nhẫn, mặt dây xem T68. Lưu ý khi tải nhiều ảnh lên trang Ảnh tách nền: mỗi ảnh mất 10 đến 20 giây, chờ trang tự tải lại rồi mới chuyển trang, nếu không ảnh cuối sẽ không lên.
- **2026-12-28, Claude Code:** chuẩn bị T68 cho Codex. `do.py` đo được từng viên (`--viec`), `ghep.py` nhận nhiều loại đá trong một ảnh (`mau-chuan.json`) và giữ nguyên viên chưa tô. Đã chạy thử: bốn ảnh cũ ghép lại giống hệt từng điểm; cắt đủ 44 viên; ghép thử sáu ảnh, có cả ảnh hộp nhung. Đã đối chiếu 28 ảnh trên máy với bản trong kho R2: khớp dung lượng.
- **2026-12-29, Codex:** T68 đã ghép và đo 42 viên trên 28 ảnh, so từng viên với ảnh chuẩn và soi phần chấu. Ảnh 1505 cũng cần sửa vì màu xám hơn 2144. Ba ảnh mẫu đã được chủ shop duyệt, gồm bản 2165 giữ bề mặt bạc thật ở ổ nhẫn (`4a9fb6b`). Chưa kiểm tra được trang Cập nhật mẫu vì cửa sổ Chrome chưa đọc được.
- **2026-12-29, Codex:** đã đưa T68 lên R2 và ghi 14 dòng sau khi xem trước, theo ảnh đã chỉnh trong commit `2cacfdb`. Kiểm trực tiếp 11 bài trong Kênh Người Bán và 28 tệp ảnh mới của 9 sản phẩm trên website. Sau khi tải nhóm B và C, Cập nhật mẫu báo 0 trên cả hai sàn. Bảng kết quả có trong [bàn giao T68](BAN-GIAO-MAU-DA-NHAN-MAT-DAY.md).
- **2026-12-29, Codex, kết phiên T68:** ảnh chụp của chủ shop xác nhận Kho ảnh R2 báo Đủ lúc 13:52, 2.415/2.415 tấm. Bốn tấm Nền Trắng Tách Nền đã xong. Đã đối chiếu lại 28 PNG với tệp việc và số đo. Không còn việc trên hai sàn. Chỉ chủ shop quyết định gộp PR #85.
- **2026-12-29, Codex, T69** · Nhận việc ở `b273f39`, bàn giao [bộ duyệt](trang-tri/t69/README.md) ở `4104af6`. Đã so bìa với ảnh cũ và mẫu chủ shop gửi. Đổi ảnh thử nhẫn từ 1483 sang 2156 để thấy trọn vòng. Dựng hai lần cho cùng mã SHA-256 ở cả 13 JPEG. Đã xem bảng thu nhỏ 390 px mỗi tấm và hai bìa riêng. Đã kiểm tra tệp ZIP tại máy. PHPUnit đạt 590/590 với GD và PDO SQLite, PHPCS và PHPStan đều đạt.

- **2026-12-29, Codex, T70** · Nhận việc ở `8d86df6`. Đã phục dựng 10 ảnh đơn, 5 ảnh phối bộ và 1 ảnh năm nhẫn ở `c8e5249`. Kiểm tra 20 vòng khép kín, đo 16 viên có màu và xem 4 viên trắng. PHPUnit đạt 590/590, PHPCS và PHPStan đều đạt. [Bảng trước và sau](trang-tri/t70/truoc-sau.jpg). Chưa đăng.
- **2026-12-30, Codex, T71** · Nhận việc ở `650b3de`. Đã dựng [54 tấm](trang-tri/t71/README.md) ở `cefccde`. Kiểm 203 khối chữ, năm logo bìa nhẫn, 10 vòng khép kín và màu đá. Dựng lại T69 không đổi ảnh. PHPUnit đạt 590/590, PHPCS và PHPStan đều đạt. Chưa đăng.
- **2026-12-30, Codex, T72** · Nhận việc ở `8926855`. Sửa ảnh 1482 và bốn tấm dùng chung ở `82d0b3a`. Ảnh đính kèm trùng bản thử đã loại. Kiểm tra màu 38° so với 39° chuẩn, kiểm tệp ZIP và trình xem ở bốn độ rộng. PHPUnit đạt 590/590, PHPCS và PHPStan đều đạt. Chưa đăng.
- **2026-12-30, Codex, T73** · Nhận việc ở `f25eae7`, mẫu #1544 ở `8d30a56`. Kiểm 9 JPEG 2.000 px dưới 2 MB, tệp ZIP, màu minh họa và bảng so sánh. Chưa chạy Composer hoặc CI cho mẫu cục bộ. Chưa áp dụng hàng loạt.

## 12. Kho ảnh trên Cloudflare R2 (0.32.0)

Từ 0.40.0 có nhiều kho, xem mục 20.

**Cách chạy**

1. `SetJob` (tác vụ `opl_shopee_decor_sets`) đi qua mọi sản phẩm đổi được hàng loạt và các mẫu đã chọn, ghép ảnh còn thiếu rồi cất. Mỗi lượt 20 giây, nghỉ 30 giây. Tác vụ dọn dẹp hằng ngày cho chạy lại để thêm phần mới.
2. `DecorStore::picture()` hỏi kho trước (`SetStore::get()`), không có thì `compose()` ghép tại chỗ. Cả ba nơi dùng ảnh đều qua đây: gửi lên Shopee, thêm vào thư viện website, **Xem ảnh thật**.
3. Ảnh lấy về phải đúng MD5 lúc cất và là ảnh đọc được. Sai hoặc mất thì bỏ dòng ghi nhớ, ghép tại chỗ, lần cất sau đưa lên lại. Kho không trả lời thì cả lượt đó thôi hỏi, để không chờ nhiều lần.

| Tệp | Việc |
|---|---|
| `src/Storage/AwsV4.php` | Chữ ký AWS Signature V4 (hàm thuần) |
| `src/Storage/R2.php` | Ghi, đọc, liệt kê để kiểm kê (0.40.0), tạo liên kết có hạn. **Không có lệnh xóa** |
| `src/Storage/R2Stores.php` | Các kho và khóa, mã hóa trong tùy chọn `opl_shopee_r2`; chọn kho cho tệp mới (0.40.0, trước đó là `R2Config.php`) |
| `src/Catalog/Decor/SetStore.php` | Bảng `opl_shopee_decor_sets`, tên tệp trong kho, lấy ảnh sẵn |
| `src/Catalog/Decor/SetJob.php` | Tác vụ nền, tùy chọn `opl_shopee_r2_sets` |
| `src/Admin/Pages/DecorSets.php` | Phần **Kho ảnh R2** trên trang |

**Đã kiểm chứng** (tài liệu Cloudflare, 2026-12-24)

- Miễn phí mỗi tháng 10 GB, 1 triệu lượt ghi, 10 triệu lượt đọc, tải ra không tính tiền ([giá](https://developers.cloudflare.com/r2/pricing/)). Tính chung cả tài khoản.
- Liên kết có hạn chỉ dùng được với địa chỉ `r2.cloudflarestorage.com`, tối đa 7 ngày ([tài liệu](https://developers.cloudflare.com/r2/api/s3/presigned-urls/)). Plugin dùng 1 giờ.
- Khóa quyền Object Read & Write giới hạn được trong một kho ([tài liệu](https://developers.cloudflare.com/r2/api/tokens/)).

**Tên tệp:** `san-pham/<ID Shopee>-<tên>/<mẫu>/<dai-dien|ghep-ba-goc|khung-mong>-<ID ảnh gốc>.jpg`, `gian-hang/<mẫu>/<banner|bia-shop>-<ID ảnh gốc>.jpg`. Ảnh mới của cùng một chỗ ghi đè tệp cũ. Ảnh gốc đổi thì tệp cũ vẫn nằm lại trong kho.

## 13. Chất lượng ảnh (0.33.0)

**Đã đo ngày 2026-12-24** (chỉ đọc, trên website và trên ảnh shop đang có ở Shopee)

| Điều | Số đo |
|---|---|
| Shopee làm gì với ảnh nhận được | Thu về tối đa 1024 px. Giữ nguyên mức nén và độ màu của tệp gửi lên: tệp gửi ở mức 99, đủ màu thì ảnh hiển thị cũng vậy. Đó là ảnh đăng ở Kênh Người Bán; ảnh gửi qua API thì Shopee nén lại ở mức 90, giữ đủ màu (đo lại 2026-12-25) |
| Ảnh trên website | 60 trên 64 ảnh đang dùng là bản `-scaled` của WordPress, 1707 × 2560, có bản đã nén tới mức 69. Tệp gốc còn đủ, khoảng 3500 × 5260, mức 99 |
| Ảnh plugin 0.32.0 ghép ra | 1500 × 1500, mức 90, còn nửa độ màu (4:2:0), khoảng 0,2 MB |
| Ảnh 0.33.0 ghép thử tại máy | 2000 × 2000, mức 98, 0,8–1,1 MB khi nén bằng GD. Đủ màu thì nặng thêm khoảng một phần ba |

**Cách làm**

1. `Picture::source()` chọn tệp gốc đã tải lên khi tệp đang dùng chỉ là bản `-scaled` hoặc `-rotated` của nó. Ảnh đã cắt, sửa trong Thư viện thì dùng bản đã sửa. Không đủ bộ nhớ thì dùng bản thu nhỏ. Từ 0.35.3, WordPress quên tệp gốc (`original_image` không còn trong meta) thì `Picture::forgotten()` tìm tệp cùng tên cạnh đó, chỉ nhận khi cùng tỷ lệ và không nhỏ hơn. `Picture::found()` nằm trong mã nhận biết ảnh, nên chỉ những ảnh này phải ghép lại.
2. Khung xuất ở 2000 px, tệp WebP không mất nét. Ảnh sản phẩm chỉ được co một lần, từ tệp gốc vào khung.
3. `Colours` đổi ảnh Display P3, Adobe RGB về sRGB, vì GD bỏ hồ sơ màu.
4. `Picture::jpeg()` thử từ mức 98 xuống, lấy mức đầu tiên dưới 2.000.000 byte. Nén bằng ImageMagick (đủ màu 4:4:4 từ mức 90); máy chủ không có thì GD làm, chỉ còn 4:2:0.
5. Bản cho website đi qua `Picture::lighter()`: cùng cỡ, mức 90.
6. `Composer::MADE` nằm trong mã nhận biết ảnh. Tăng số này thì kho R2 tự ghép lại ở nền.

## 14. Mẫu Nền Trắng (0.34.0)

**Chủ shop yêu cầu (2026-12-24):** ảnh bìa để nền trắng, thể hiện rõ sản phẩm, chữ đen, logo phía trên. Kèm hai ảnh tham khảo của shop trang sức khác, không đưa vào repo.

**Cân nhắc khi làm theo**

| Trong ảnh tham khảo | Ở Opalina |
|---|---|
| Món hàng trên nền trắng trơn | 104 ảnh trên website đều chụp có cảnh, chưa có ảnh nền trắng nào. Mẫu dùng được cả hai: ảnh có cảnh nằm gọn trên trang trắng, ảnh nền trắng thì liền với trang |
| Nhãn "Shopee Mall" cạnh logo | Không vẽ. Đó là nhãn của Shopee, sàn tự gắn |
| Chữ "kim cương nhân tạo" | Không dùng. Lời cam kết ghi đúng tên đá: Moissanite kiểm định GRA |
| Dây chuyền chạy ra mép trên | Mờ dần ở mép trên, không bị cắt ngang dưới logo |

**Cách làm**

1. `PictureLook::white()` xem viền ảnh thu nhỏ đã có sẵn trong bảng `pictures`: từ 90% viền sáng từ 240 và không ngả màu thì là ảnh nền trắng. Trả về chỗ của món hàng trong ảnh và nền còn thiếu bao nhiêu thì trắng hẳn. Không tải hay đọc lại ảnh nào.
2. `DecorRows::lead()`: với mẫu có `white` trong `frames.json`, ảnh nền trắng đầu tiên đứng đầu. Thứ tự trên website không đổi.
3. `Composer::place()` đặt trọn món hàng vào 96% chỗ đặt ảnh thay vì cắt cho đầy. Thanh Ngang, Dọc, Phóng vẫn dùng được. `assets/decor.js` tính giống hệt.
4. Chỉ ảnh của mẫu này có thêm khóa `white`, nên mã nhận biết của ảnh bốn mẫu cũ không đổi, kho R2 không phải làm lại.

## 15. Ảnh tách nền (0.35.0)

**Đã tách nền gì (2026-12-25)**

| Nhóm | Số ảnh | Cách làm |
|---|---|---|
| Ảnh món hàng | 104 | Tách nền bằng Canva Pro, đặt lên nền trắng 2400 px, chỉnh sáng và nét |
| Ảnh tải lên nhiều lần | dùng chung | Tên tệp nối các mã bằng dấu cộng, ví dụ `1510+2095+2096-….jpg` |
| Người mẫu đeo trang sức, ảnh có chữ | giữ nguyên nền | Chủ shop yêu cầu không tách |

Vài ảnh nhẫn chụp bị khuất phần đáy, nên đầu hở của vòng nhẫn được cho mờ dần. Muốn thấy trọn vòng thì phải chụp lại.

**Cách làm**

1. `CutStore` giữ ảnh tách nền theo từng tệp Thư viện, trong meta `_opl_shopee_cut`. Tên tệp trong kho có mã MD5, nên tải bản mới không ghi đè bản cũ.
2. `CutStore::prepare()` chỉ nhận ảnh mà `PictureLook::white()` coi là nền trắng. JPG đúng chuẩn thì giữ nguyên từng byte.
3. Mẫu `tach` khai báo `"like": "trang", "cut": 1` trong `frames.json`: cùng khung, cùng phông với `trang`, chỉ khác nguồn ảnh. Sửa `trang` là sửa luôn `tach`.
4. `DecorRows::spec()` ghi MD5 của ảnh tách nền vào `cut`. Ảnh bị thay sau khi đã xem trước thì `CutStore::bytes()` từ chối, không gửi ảnh chưa ai xem.
5. `DecorRows::website()` thêm các sản phẩm không có bài Shopee riêng. Bản đổi ảnh của chúng có `source_id` = `target_id` = mã sản phẩm Woo (`DraftRepository::web_only()`), và `SyncWriter` không gọi Shopee.
6. `DecorRows::set()` cho đủ bộ: đại diện, ghép ba góc, khung mỏng cho từng ảnh. `Composer::MADE` và `v` không đổi nên ảnh đã cất vẫn dùng được.
7. Từ 0.35.1, `DecorRows::row()` bỏ ảnh trùng. Tệp đứng trước được giữ, tệp sau ghi vào `twins`. Trùng nghĩa là cùng tệp gốc đã tải lên (`Picture::fingerprint()`, từ 0.35.2). Đừng so bằng `PictureLook` hay `PictureMatch`: bản website đang dùng được nén mỗi lần một khác, còn hai ảnh cùng tấm chụp mà khác chữ (2849 và 2853) lại trông như một. Bỏ khung (`Frames::PLAIN`) không coi ảnh trùng là khác biệt, để không đụng tới sản phẩm chưa trang trí.
8. Từ 0.35.4, ảnh đã là một tấm thiết kế có chữ, giá hoặc khung thì được đánh dấu ở trang Ảnh tách nền (`CutStore::word()`). `DecorRows::lead()` chỉ trả về ảnh được vào khung: ảnh có dấu bị bỏ ra, trừ khi có bản tách nền hoặc sản phẩm không còn ảnh nào khác. `entries()` đặt ảnh bị bỏ ra xuống cuối, để nguyên. Bản tách nền của ảnh có dấu được dùng ở mọi mẫu, không chỉ `tach`. Plugin không tự nhận ra chữ trong ảnh, người quản trị phải đánh dấu.
9. Từ 0.35.5, `DecorRows::again()` bỏ ảnh sẽ hiện lại đúng bản tách nền của ảnh đứng trước (cùng `hash`). Khác với `twins`: hai ảnh này là hai tệp khác nhau, ở mẫu không dùng bản tách nền thì vẫn hiện đủ.
10. `safe` trong `frames.json` là phần ô ảnh mà logo và cột cam kết không che. Chỉ dùng khi món hàng được đặt trọn, nên ảnh đã cất không đổi.

| Sản phẩm có ảnh như vậy (2026-12-25) | Mã ảnh |
|---|---|
| Dây Chuyền Đính Bướm (Shopee 53372630126) | 2849, 2850, 2851, 2853 có bản tách nền; 2854 không |
| Lắc Tay Cỏ Bốn Lá Xà Cừ Đen (website 3180) | 3188 |
| Lắc Tay Cỏ Bốn Lá Xà Cừ Trắng (website 3239) | 3235 |
| Lắc Tay Đính Bướm (website 3233) | 3228, 3231 |
| Mặt Dây Vỏ Ốc (website 3223) | 3218 |
| Dây Chuyền Mắc Xích, Chấm Bi (website 2740) | 2747, 2748, 2751 |

## 16. Bộ 9 Ảnh (0.36.0)

**Mỗi ảnh một việc.** Thiếu dữ liệu thì bỏ ô đó, không bịa, không vẽ thêm.

| Thứ tự | Loại | Lấy từ đâu | Thiếu thì |
|---|---|---|---|
| 1 | `cover` Ảnh bìa | Ảnh món hàng, ưu tiên bản tách nền | Dùng ảnh chụp đầu tiên |
| 2 | `view` Đeo thật | Ảnh loại `worn` | Bỏ |
| 3 | `close` Cận cảnh viên đá | Vị trí viên đá do AI hoặc người quản trị chỉ | Bỏ |
| 4 | `angles`, `pair` Nhiều góc | Ba hoặc hai ảnh khác nhau | Bỏ |
| 5 | `view` Phối cùng bộ | Ảnh loại `set` | Bỏ |
| | `view` Giấy kiểm định | Ảnh loại `cert`. Hiện chưa sản phẩm nào có | Bỏ |
| 6 | `spec` Thông số | Thuộc tính sản phẩm trên website, ít nhất ba dòng | Bỏ |
| 7 | `size` hoặc `chain` Size nhẫn, độ dài dây | Biến thể của sản phẩm | Bỏ |
| 8 | `gift` Gói quà | Ảnh dựng sẵn, giống nhau ở mọi sản phẩm. Từ 0.37.0 ảnh loại `box` của món đó thành ảnh `view` riêng, đứng sau ảnh này | Vẫn có |
| 9 | `care` Bảo hành | Lời cam kết theo loại đá, bảo hành 12 tháng, làm sạch trọn đời | Luôn có |

**Cách làm**

1. `NineSet` là hàm thuần: đưa vào ảnh, loại ảnh, thuộc tính, trả ra danh sách ảnh và danh sách ô đang thiếu.
2. `PhotoRole` nhớ mỗi ảnh là gì trong meta của tệp Thư viện, kèm ai nói. Người quản trị chọn rồi thì AI không ghi đè. Chưa ai nói thì đoán theo ảnh tách nền và dấu giữ nguyên nền.
3. `PhotoReader::test()` cho model đọc một số ngẫu nhiên trong ảnh trước khi hỏi. Có cổng AI bỏ mất phần ảnh mà không báo lỗi, model khi đó trả lời bừa.
4. `src/Canva` dùng Canva Connect với quyền `asset:read`, `asset:write`. Mã phiên chỉ dùng một lần. Khóa mã hóa trong cơ sở dữ liệu.
5. Kết quả tách nền phải qua đúng phép kiểm tra nền trắng của ảnh tải tay, rồi nằm ở `CutStore::waiting()` tới khi được duyệt.
6. Lỗi do riêng một ảnh là `PhotoException`: ghi nhớ và bỏ qua ảnh đó. Lỗi khác thì dừng tới hôm sau. Thiếu phân biệt này thì một ảnh khó sẽ chặn mọi ảnh phía sau mỗi ngày.
7. `PhotoJob` chỉ chạy khi chủ shop bật, không ghi gì lên Shopee hay website.

**Ảnh gói quà** là một cảnh 3D dựng theo ảnh chụp bao bì thật, mã nguồn ở `trang-tri/qua3d/`. Hộp nhung ngoài đời không in logo nên trong ảnh cũng không có. Dòng chữ dưới ghi "Hộp theo từng món" để khách không hiểu là được cả bốn hộp.

**Ảnh chủ shop gửi ngày 2026-12-25** (chưa gắn vào sản phẩm nào)

| Mã Thư viện | Là gì | Dùng cho |
|---|---|---|
| 3251, 3252, 3253 | Lắc bướm, cỏ bốn lá đen, cỏ bốn lá trắng, đeo thật | 3233, 3180, 3239. Trùng ảnh 3229, 3178, 3237 đã có |
| 3254 | Dây chuyền nhánh cây ngọc trai vàng, đeo thật | Sản phẩm mới Mặt Dây Cành Lá Ngọc Trai Biển 8 Li, chủ shop xác nhận 2026-12-25. Cùng một tấm với 3244, ảnh đầu của bài #3248, nên không gắn thêm |
| 3255 | Mặt dây vỏ ốc, đeo thật | 3223, đang thiếu ảnh đeo |
| 3259 | Nhẫn Citrine, đeo thật | 1521 |
| 3256, 3264, 3265 | Nhẫn trái tim trắng: đeo thật, chụp riêng, trong hộp | Chưa có trên website |
| 3258, 3262, 3266, 3263 | Nhẫn trái tim xanh lá: đeo thật hai tấm, chụp riêng, trong hộp | Chưa có trên website |
| 3261, 3260, 3268 | Nhẫn ngọc trai đính đá: đeo thật, chụp riêng, trong hộp | Chưa có trên website |
| 3257 | Mặt dây ngôi sao hồng, đeo thật | Chưa có trên website |
| 3267, 3269 | Thẻ bảo hành và thiệp cảm ơn; giỏ xách | Ảnh tham khảo bao bì |

**Ảnh hiện có (2026-12-25, 37 sản phẩm):** 22 sản phẩm có ảnh người thật đeo. 15 sản phẩm chưa có: 3223, 2740, 1555, 1553, 1546, 1545, 1544, 1543, 1542, 1541, 1540, 1537, 1535, 1533, 1531. 36 sản phẩm có thuộc tính để làm ảnh thông số, thiếu 2740.

## 17. Ảnh gói quà mới và mức dùng Canva (0.37.0)

**Ảnh gói quà**

1. Nửa phải là ảnh thật: hộp nhung mở có nhẫn ngọc trai, tách khỏi nền, bỏ viền vàng và khăn (`trang-tri/img/hop-ngoc-trai.webp`). Nửa trái là cảnh 3D ở mục 16, xếp lại cho gọn.
2. Mọi sản phẩm dùng chung một ảnh, nên có dòng "Nhẫn ngọc trai trong hộp là ảnh minh họa cách gói". Bỏ dòng này thì khách mua món khác có thể hiểu nhầm.
3. Khung này không có ô ảnh sản phẩm (`photos` rỗng). Ảnh trong hộp của chính món hàng là một ảnh riêng.
4. Mỗi loại ảnh có thể có số `v` riêng trong `frames.json`. `Frames::version()` chỉ đổi ở loại đó, nên kho R2 chỉ ghép lại ảnh gói quà. `Frames::drawn()` gộp mọi số này để `SetJob` biết phải xem lại kho một lượt.

**Canva cho dùng bao nhiêu**

- Tài liệu của Canva ghi 20 yêu cầu tách nền mỗi **phút** cho mỗi người dùng, và trừ vào lượt AI của gói. Không có con số theo ngày. Mức 20 ảnh mỗi ngày trước đây do plugin tự đặt.
- `PhotoJob` làm từng ảnh, cách nhau 10 giây. Canva báo bận thì chờ 5 phút, tối đa 6 lần. Hết lượt AI (`credit_quota_exceeded` và hai mã cùng loại trong `CanvaClient::SPENT`) thì dừng tới hôm sau, kể cả khi mã HTTP là 429.
- AI xem ảnh tối đa 200 lần mỗi ngày.

**Imagify:** `ShopeeMedia::store_as_is()` tắt nén tự động đúng cho lần tải đó, qua bộ lọc `imagify_auto_optimize_attachment`. Ai bấm nén hàng loạt trong trang Imagify thì các ảnh này vẫn bị nén.

## 18. Cận cảnh, GRA, Theo dõi mẫu, ảnh bìa (0.38.0)

**Ảnh cận cảnh**

1. AI trả lời hai điều: viên đá ở đâu, và khung ôm trọn thứ phải thấy (cả đôi với bông tai). `PhotoRole` nhớ cả hai, tính theo phần của ảnh từ 0 đến 1.
2. `NineSet::zoom()` đặt khung đó vào giữa, chừa một khoảng thở, và không phóng tới mức chạm mép ảnh. Lệch tâm quá mức cho phép hoặc phải cắt mất một phần thì trả về rỗng, ô cận cảnh bị bỏ và trang ghi lý do.
3. `NineSet::both()` loại ảnh bông tai chỉ thấy một chiếc.
4. Câu trả lời cũ của AI chưa có khung nên được hỏi lại một lần. Điều người quản trị đã chọn thì giữ nguyên.

**GRA theo dòng hàng**

| Bản | Món | Gói quà | Bảo hành |
|---|---|---|---|
| `moi` | Moissanite | Giấy và thẻ | Thẻ bảo hành, giấy và thẻ GRA, "trong mỗi hộp" |
| `the` | Đá quý, ngọc trai | Thẻ | Thẻ bảo hành, thẻ GRA "theo yêu cầu" |
| không | Món khác | Không có | Thẻ bảo hành |

Từ 0.41.0 bản `the` không còn GRA, xem mục 21.

- `Frames::kind()` chọn bản theo dòng hàng, thiếu bản nào thì dùng bản chung. Không ghi "cung cấp khi yêu cầu" cho Moissanite.
- Thẻ mẫu là của một viên đá thật, nên mã QR, địa chỉ web và số giấy đã làm mờ. Shopee cũng không thích mã QR và đường dẫn trong ảnh.

**Theo dõi mẫu**

- `StyleWatch` so ảnh đang đăng với ảnh sẽ ghép hôm nay, từng sản phẩm, từng sàn. Chạy mỗi ngày sau khi quét danh mục, và sau khi ảnh mới xử lý xong.
- Sản phẩm vừa lưu trên website: khoảng 10 phút sau plugin xem ảnh mới, xong thì cất thêm vào kho R2 rồi quét lại.
- Chỉ đếm và báo. Đổi ảnh đang đăng vẫn phải bấm (mục 5, luật 4). Tự đổi hẳn là chuyện chủ shop phải quyết định, hiện chưa làm.

**Ảnh bìa gian hàng**

- Năm cảnh 3D, mã nguồn ở `trang-tri/bia3d/`. Món hàng là ảnh tách nền thật, chỉ chỉnh màu ánh sáng cho hợp cảnh, không vẽ lại món.
- Ba cỡ ở bản 0.38.0: ngang, dọc, ảnh bìa. Từ 0.39.0 đổi thành bốn cỡ đúng khung Shopee, xem mục 19. Chữ do plugin viết khi tải về nên sửa được.
- `season()` chọn bộ theo tháng. Dòng "Hợp lúc này" lấy từ đây.
- Ảnh tham khảo của shop khác chủ shop gửi chỉ dùng để xem cách bố trí. Không chép và không đưa vào git.

## 19. Ảnh bìa đúng khung Shopee, AI tự xem ảnh sau khi lên bản mới (0.39.0)

**Shopee nhận ảnh thế nào**

Đọc trong trình chỉnh sửa Trang Trí Shop của gian hàng và [bài hướng dẫn của Shopee](https://banhang.shopee.vn/edu/courseDetail/97?lessonId=206), ngày 2026-12-25. Bảng này cũng nằm trong plugin, ở `DecorCovers::RULES`.

| Chỗ | Cỡ (px) | Nặng nhất | Số ảnh |
|---|---|---|---|
| Ảnh bìa | 1200×518 | 2 MB | 1, máy tính và điện thoại dùng cùng cỡ |
| Banner quay vòng | 2:1, 16:9, 1:1 hoặc tùy chỉnh, mỗi cạnh tới 2000 | 2 MB | 1–6 mỗi khối, mỗi ảnh một đường dẫn |
| Banner 1 hình ảnh, Banner tổng hợp | Ngang 1200, cao 100–4800 | 2 MB | 1; banner tổng hợp gắn tới 10 đường dẫn |
| Banner nhiều hình ảnh | Nên dùng 600×600 | 2 MB | 2–4 |
| Tab Sản phẩm | 720×1108 | 300 KB | 2, ở vị trí 6 và 11 |

Mỗi loại banner đặt được tới 10 khối trên một trang (Video 3, Banner quay vòng & Văn bản 1). Đọc lại trong Trang Trí Shop ngày 2026-12-26: các cỡ trên không đổi.

**Shopee che phần nào của ảnh bìa** (phần trăm tính từ góc trên bên trái)

| Trên | Bị che |
|---|---|
| Điện thoại | Ô tìm kiếm: ngang 13–87, dọc 22–45. Ảnh đại diện và tên shop: ngang 0–61, dọc 51–84. Hai nút: ngang 75–97, dọc 50–82. Mép dưới bo trắng từ khoảng 89 |
| Máy tính | Ảnh đại diện và tên ở góc trên bên trái. Hàng nút từ khoảng 75 trở xuống. Cả ảnh bị phủ tối hơn một nửa |

Vì vậy ảnh bìa không có chữ và logo, nền bên trái sẫm để chữ trắng của Shopee đọc được, món hàng nằm trong khoảng trống giữa tên shop và hai nút.

**Bốn cỡ của mỗi bộ**

| Khóa | Cỡ gốc | Tệp tải về |
|---|---|---|
| `wide` | 2000×1000 | 2000×1000, 1200×600 |
| `square` | 2000×2000 | 2000×2000, 600×600 |
| `shop` | 1200×518 | 1200×518 |
| `card` | 720×1108 | 720×1108, dưới 300.000 byte |

`DecorCovers::PLACES` giữ cỡ và mức nặng của từng tệp. `Picture::sized()` thu nhỏ rồi nén cho vừa mức đó.

**Sau khi lên bản mới**

1. `Scheduler::ensure_schedules()` thấy `PhotoJob::waits()` thì xếp ngay lượt xem ảnh. Điều kiện: đang bật **Tự xử lý ảnh mới**, hôm nay chưa phải dừng, và phiên bản đã ghi trong `opl_shopee_photo_job_seen` khác bản đang chạy.
2. Lượt cất vào kho R2 đợi lượt xem ảnh xong, để không ghép hai lần.
3. Sản phẩm còn ảnh AI chưa xem thì `PhotoJob::holds()` trả về đúng: trang ghi **Chờ AI xem ảnh**, nút đổi tất cả chừa ra. Mở riêng sản phẩm đó thì vẫn đổi được.

**Món hàng không bị cắt**

- Khung tròn (ảnh bảo hành, mẫu Vòng Ngọc): `Composer::place()` tính sao cho cả khung chữ nhật ôm món hàng nằm trong vòng tròn. Dây chuyền chạy ra khỏi mép trên của ảnh chụp thì chỉ tính hai góc dưới, dây treo từ mép vòng.
- Ảnh chụp phủ kín ô (góc nhìn): `DecorPlan::aim()` giữ tâm cũ, chỉ dời khi món hàng sắp bị cắt. Khung món hàng lấy từ câu trả lời của AI. Quản trị viên đã canh tay thì không dời.
- Cùng cách tính với `whole()` trong `assets/decor.js`.

**Hai bài Shopee cùng một sản phẩm website (0.39.1)**

`DecorRows::alone()` chọn một bài đứng tên cho sản phẩm đó ở website: ưu tiên bài không có nghi vấn ghép nhầm, rồi tới bài đứng trước. Đợt "Cả hai sàn" thì bài còn lại chỉ ghi Shopee. `StyleWatch::board()` đếm website theo cùng cách này.

## 20. Nhiều kho R2, bổ sung ảnh, ảnh bìa kiểu phẳng (0.40.0)

**Nhiều kho R2**

- Mỗi dòng ghi nhớ (`opl_shopee_decor_sets.store`, `_opl_shopee_cut`, `_opl_shopee_kept`) có tên kho. Đọc tệp thì hỏi đúng kho đó, không đoán theo cách chia đang chọn. Vì vậy đổi cách chia không làm mất ảnh.
- `R2Stores::pick()` chọn kho cho tệp mới. Bỏ qua kho chưa nối được, kho đã tắt nhận và kho quá mức đầy. Ảnh ghép của sản phẩm đã có trong một kho thì vào tiếp kho đó khi xoay vòng.
- Cấu hình của bản trước (một kho) được đọc như kho chính, không phải nhập lại khóa. CSDL lên phiên bản 14.
- `StoreFiles::check()` liệt kê tệp thật rồi so với ghi nhớ. `StoreFiles::move()` đọc ở kho cũ, so MD5, ghi sang kho mới (kèm mã băm nội dung, sai một byte là Cloudflare từ chối), xong mới đổi địa chỉ. Tệp cũ không bị xóa.
- `Originals` cất bản gốc theo `ban-goc/<ID website>-<tên>/<ID tệp>-<tên tệp>`, tệp quá 64 MB thì bỏ qua và ghi rõ.

**Bộ 9 Ảnh tự đủ**

`NineSet::fill()` thêm ảnh theo thứ tự, tới 9 thì dừng:

1. Góc nhìn lớn của những ảnh mới chỉ hiện nhỏ trong tấm ghép.
2. Tối đa hai cận cảnh nữa, từ ảnh có đủ chi tiết để phóng.
3. Ảnh chụp có cảnh của món đang làm ảnh bìa nền trắng.
4. Tấm ghép món hàng với ảnh đeo thật.

Hai ảnh gần như giống hệt nhau thì chỉ dùng một. Vẫn thiếu thì trang nói thiếu gì và dẫn sang **Bổ sung ảnh**.

**Bổ sung ảnh**

- Tên tệp: `<SKU>_<chỗ>.jpg`, hoặc `W<ID website>_<chỗ>.jpg`. Danh sách chỗ ở `PhotoNeeds::PLACES`.
- Không đoán: tên khớp hai sản phẩm hoặc không khớp sản phẩm nào thì từ chối. Ảnh gần giống ảnh của sản phẩm khác cũng từ chối, trừ ảnh phối bộ, trong hộp, giấy kiểm định.
- Ảnh vào Thư viện website và meta `_opl_shopee_more` của sản phẩm. Trang bán không đổi cho tới khi có người bấm đổi ảnh.
- Nhân bản sản phẩm trong WooCommerce thì ảnh bổ sung không đi theo món mới.

**Ảnh bìa kiểu phẳng**

- Tám bộ, mỗi bộ bốn kiểu ảnh, nguồn ở `trang-tri/bia3d/phang.js`. Ô lời theo thứ tự `DecorPlan::BANNER`: hai dòng lớn, dòng nhỏ, dòng ở góc, rồi nhãn từng món. Nhãn để trống thì dùng chữ có sẵn, vì khung nhãn đã vẽ trong ảnh.
- Ảnh bìa shop: món hàng nằm trong khoảng x 590–900, y 230–470 (trên cỡ 1200×518), nền có độ tương phản với chữ trắng từ 4,5 trở lên.
- Bộ Sương Sớm có màu riêng cho từng nhãn (0.40.1): viền và chữ là màu viên đá, nền là tông nhạt của màu đó. Đã thử ba cách: nền trong thì mờ trên điện thoại; nền đậm chữ trắng thì nặng và Citrine ra nâu.
- Lấy ý từ kiểu trình bày của hai ảnh chủ shop gửi. Không dùng chữ, hình hay món hàng của ảnh đó.

## 21. Cập nhật mẫu, giấy kiểm định theo dòng hàng (0.41.0)

**Cập nhật mẫu**

- Mỗi tấm trong `frames.json` có số bản vẽ `v`. Từ 0.41.0 mỗi dòng hàng trong `for` cũng có `v` riêng: vẽ lại tấm gói quà của đá quý thì ảnh gói quà của Moissanite không bị coi là cũ.
- Tăng `v` thì ghi kèm `at` (giờ vẽ lại) và `note` (đã đổi gì). Có bài kiểm tra bắt lỗi quên ghi.
- `Redrawn` so ảnh đang đăng với ảnh sẽ ghép hôm nay, theo đúng mẫu và cách dùng bài đó đã chọn lần trước (`DecorRows::chosen()`). Ghép cặp cũ và mới theo loại ảnh và ảnh gốc. Ảnh làm trước giờ `at` thì lý do là "Mẫu được vẽ lại", còn lại là nội dung đổi.
- `StyleWatch::note()` nhớ số bài cũ và bản vẽ đã đếm. Bản vẽ khác lần đếm trước thì đếm lại ngay, không đợi tới lượt mỗi ngày.
- Không tự ghi. Bài phải xem riêng và bài đang chờ AI xem ảnh thì nút cập nhật tất cả chừa lại.

**Giấy kiểm định**

| Bản | Món | Gói quà | Bảo hành |
|---|---|---|---|
| `moi` | Moissanite trắng, xanh | Giấy và thẻ GRA | "Món này có sẵn": giấy và thẻ GRA. "Dòng khác": phiếu DOJILAB |
| `the` | Đá quý, ngọc trai | Không có GRA | "Món này, theo yêu cầu": phiếu DOJILAB. "Dòng khác": thẻ GRA |
| không | Bạc trơn | Không có | Chỉ thẻ bảo hành |

- Dòng hàng lấy theo tên sản phẩm (`DecorPlan::line()`). Đã đối chiếu cả 38 sản phẩm website và 28 bài Shopee ngày 2026-12-26: không món nào sai dòng, không món nào do người quản trị chọn tay.
- `DecorPlan::mixed_up()` báo khi người quản trị chọn cam kết khác dòng của tên.
- Phiếu mẫu là của một viên đá thật. Số phiếu, ngày, loại đá và phần ghi riêng đã che, chỉ giữ tên đơn vị và cách trình bày. Không sửa nội dung phiếu thành món khác.
- Từ 0.41.1, bản `the` ghi "Làm theo yêu cầu, khách trả phí" ở cả hai tấm. Ảnh của Moissanite không nhắc phí, để các bài đó không phải đổi ảnh lại.
- 12 bài Shopee đá quý có tên ghi "Kèm Kiểm Định" trong khi mô tả ghi "theo yêu cầu riêng" (đọc ngày 2026-12-26): Garnet 55263313534, 47813341874, 51663537608, 53363312635; Citrine 50263321906, 44613329718, 55213528319, 45716406951; Amethyst 53113314088, 57513540992, 40682354426, 41232265724. Chờ chủ shop quyết, vì đổi tên ảnh hưởng tìm kiếm.

**12 tên đề xuất, chưa duyệt**

| Mã bài | Tên đề xuất |
|---|---|
| 53363312635 | Nhẫn Nữ Bạc S925 Đính Đá Garnet Thiên Nhiên 7 li - Nhẫn Bạc Xi Bạch Kim Tặng Hộp Quà |
| 41232265724 | Nhẫn Nữ Bạc S925 Đính Đá Amethyst Thiên Nhiên 7 li - Nhẫn Bạc Xi Bạch Kim Tặng Hộp Quà |
| 50263321906 | Nhẫn Nữ Bạc S925 Đính Đá Citrine Thiên Nhiên 7 li - Nhẫn Bạc Xi Bạch Kim Tặng Hộp Quà |
| 55263313534 | Bông Tai Nữ Bạc S925 Nụ 4 Cánh Hoa Đính Đá Garnet Thiên Nhiên 4 li - Khuyên Tai Xi Bạch Kim |
| 53113314088 | Bông Tai Nữ Bạc S925 Nụ 4 Cánh Hoa Đính Đá Amethyst Thiên Nhiên 4 li - Khuyên Tai Xi Bạch Kim |
| 44613329718 | Bông Tai Nữ Bạc S925 Nụ Đính Đá Citrine Thiên Nhiên 4 li - Khuyên Tai Xi Bạch Kim |
| 47813341874 | Mặt Dây Chuyền Bạc S925 3 Cánh Hoa Đính Đá Garnet Thiên Nhiên 4 li Xi Bạch Kim (Không Kèm Dây) |
| 40682354426 | Mặt Dây Chuyền Bạc S925 3 Cánh Hoa Đính Đá Amethyst Thiên Nhiên 4 li Xi Bạch Kim (Không Kèm Dây) |
| 55213528319 | Mặt Dây Chuyền Bạc S925 3 Cánh Hoa Đính Đá Citrine Thiên Nhiên 4 li Xi Bạch Kim (Không Kèm Dây) |
| 51663537608 | Mặt Dây Chuyền Bạc S925 4 Cánh Hoa Đính Đá Garnet Thiên Nhiên 6 li Xi Bạch Kim (Không Kèm Dây) |
| 57513540992 | Mặt Dây Chuyền Bạc S925 4 Cánh Hoa Đính Đá Amethyst Thiên Nhiên 6 li Xi Bạch Kim (Không Kèm Dây) |
| 45716406951 | Mặt Dây Chuyền Bạc S925 Cỏ Bốn Lá Đính Đá Citrine Thiên Nhiên 6 li Xi Bạch Kim (Không Kèm Dây) |

- "Kèm Kiểm Định" thay bằng "Thiên Nhiên", giống tên trên website. Tên dài nhất 96 trên 120 ký tự.
- "(Không Kèm Dây)": sáu bài mặt dây chỉ bán riêng mặt.
- Bỏ "Không Đen" ở 55263313534 và 45716406951, vì bạc vẫn có thể xỉn theo thời gian.

**Ảnh theo đúng thứ mỗi sàn bán (0.41.2)**

- Bộ 9 Ảnh lấy phân loại của sản phẩm trên website để biết có làm tấm "Độ dài dây" không. Sáu bài mặt dây trên Shopee chỉ bán riêng mặt dây (một SKU), nên tấm này làm khách tưởng có kèm dây. Nay `NineSet::measures()` nhận thêm tên các phân loại của bài Shopee: bài không bán kèm cả hai cỡ dây thì bỏ tấm này, chỗ trống dùng thêm một góc nhìn.
- Bảng đo size nhẫn không đổi theo cách này, vì nhẫn nào cũng cần đo size và shop ghi size trên Shopee nhiều kiểu.
- `DecorConfig` nhớ thêm danh sách ảnh đã bỏ dấu (`off`), và ảnh từng bỏ dấu (`known`) để đánh dấu lại thì còn tìm thấy. Mẫu có khung thì cả hai bên không dùng các ảnh này; mẫu Ảnh gốc vẫn trả lại đủ ảnh ban đầu. Bài Shopee bán nhiều sản phẩm website thì dấu chỉ tính cho Shopee như trước.

**Chốt "Phải xem riêng" (0.41.2)**

- Ghi xong thì `SyncWriter::remember()` nhớ hai bên là đã khớp. Đổi ảnh trang trí ở một bên cũng nhớ như vậy, nên bài nghi ghép nhầm hoặc bán nhiều loại hơn mất chốt ở bên kia. Nay `ContentSync::state()` không tính lần nhớ đó khi chỉ một bên có ảnh trang trí và bài đang ở diện nghi ngờ. Sửa ở chỗ đọc nên dữ liệu đã lưu trước đó cũng đúng lại.

**Đọc lại sau khi ghi (0.41.1)**

- Ngay sau khi nhận ảnh mới, Shopee có thể trả bộ cũ ở lần đọc này và bộ mới ở lần đọc kế. Trước đây `SyncWriter::finish()` đọc hai lần: một lần để cất, một lần để đối chiếu, nên có lúc cất bản cũ mà vẫn báo xong. Nay chỉ đọc một lần, đối chiếu và cất cùng một bản (`ProductSync::store()`).

## 22. Ba ảnh mỗi chỗ, 22 bộ ảnh bìa, tải cả bộ (0.43.0)

**Các bộ**

| Bộ gốc | Bản đổi màu | Kiểu |
|---|---|---|
| Khoảnh Khắc Lụa `lua` | Lụa Biển Xanh `bien` | Cảnh |
| Ngọc Trai `ngoc` | Ngọc Trai Đêm `da` | Cảnh |
| Xuân Phú Quý `tet` | Xuân Phú Quý Vàng `mai` | Cảnh |
| Ngày Của Nàng `hong` | Ngày Của Nàng Tím `oai` | Cảnh |
| Đêm Lễ Hội `dem` | Đêm Lễ Hội Xanh Thẳm `khuya` | Cảnh |
| Than Chì `than` | Xanh Chàm `cham` | Phẳng |
| Men Sứ `su` | Men Lam `lam` | Phẳng |
| Phấn Ngọc `phan` | Sữa Ngọc `kem` | Phẳng |
| Vang Đỏ `vang` | Tím Mận `tim` | Phẳng |

Sương Sớm, Rêu Đậm, Ô Màu và Trang Mục Lục chưa có bản đổi màu.

**Dữ liệu**

- `frames.json`, mỗi bộ: `banner` và `kinds` là ảnh thứ nhất, `more` là ảnh thứ hai và thứ ba. `Frames::shots()` gom lại, đếm từ 1.
- Lời lưu theo `Frames::cover_key()`: ảnh thứ nhất giữ khóa cũ `bia-<bộ>`, nên lời đã sửa ở bản trước không mất. Hai ảnh sau là `bia-<bộ>-2`, `bia-<bộ>-3`.
- Tệp ảnh: `assets/frames/bia/<bộ>[-2|-3]-<wide|square|shop|card>.webp`, thêm bản nhỏ `-s` cho trang quản trị.

**Tải về**

- Một ảnh: `opalina-<bộ>-<chỗ>-<số ảnh>-<rộng>x<cao>.jpg`.
- Cả bộ: `CoverPack::build()` vẽ mỗi ảnh một lần rồi thu về từng cỡ trong `DecorCovers::PLACES`. 18 ảnh trong bốn thư mục `banner-ngang`, `banner-vuong`, `anh-bia`, `tab-san-pham`, kèm `doc-truoc.txt`. Trên website mất khoảng bảy giây một bộ, tệp nặng 3–7,5 MB. Không cất sẵn tệp zip, vì lời có thể đã sửa.

**Bạc hồng**

Ảnh chụp 2124, 2125, 2126 của dây chuyền xuyên tâm bạc hồng (#1540) bị đèn vàng nên dây trông như vàng kim. `bia3d/hong.py` nắn màu theo ảnh 2127 chụp nền trắng: chỉ đổi màu dây và viên ngọc, không đổi hình. Ba ảnh gốc trên website và Shopee giữ nguyên.

**Hai luật khi thêm hoặc sửa bộ**

- Ảnh bìa: mép phải của món không quá 75% bề ngang, vì trên điện thoại hai nút của Shopee bắt đầu ở 75,5%. Kiểu phẳng có `bia3d/soi.py` đo. Kiểu cảnh phải xem ở trang quản trị, hình "Trên điện thoại".
- Lời có sẵn phải vừa chỗ ở mọi cỡ tải về, không bị bỏ từ và không nhỏ hơn 85% cỡ gốc. `StyleWatchTest` đo tất cả.

## 23. Bài Shopee bán nhiều sản phẩm (0.44.0)

- `DecorRows::row()` gom `members`: các sản phẩm website mà bài đang bán và có ảnh, sản phẩm chính đứng đầu. Sản phẩm bán kèm (dây trơn trong bài mặt dây) không tính là một món để chọn.
- `GroupSet` gồm các hàm thuần: tên chung và nhãn từng món từ các tên website, dòng hàng chung, thông số đúng với mọi món, thứ tự ảnh.
- Thứ tự: ảnh bìa của món chính, tấm chọn mẫu (mỗi tấm 2–6 món, nhiều hơn thì chia hai tấm), ảnh đeo thật, cận cảnh, ảnh góc nhìn lần lượt của các món khác, thông số, độ dài dây, gói quà, kiểm định. Shop bị giới hạn ít ảnh thì tấm chọn mẫu vẫn được giữ.
- Dòng `pha` (`DecorConfig::MIXED`) dành cho bài có cả Moissanite và đá quý hoặc ngọc trai. Chỉ plugin tự chọn, không có trong ô chọn tay của một sản phẩm.
- Chỉ mẫu có tấm cho mọi việc (`nine`) dùng được. Bốn mẫu còn lại vẫn báo phải xem riêng.
- Bài có phân loại website chưa bán (`ContentSync::WIDE`) vẫn phải xem riêng, vì plugin không có ảnh của món đó.
- Ảnh khung 3:4: ảnh ghép luôn vuông nên lần ghi gửi kèm `image_ratio` `1:1`. `before.ratio` nhớ khung cũ để đưa về đúng.
- Tên chung ngắn hơn ba từ thì lấy các từ chung của tên đầy đủ (`GroupSet::shared()`, từ 0.45.0): "Mặt Dây Bạc S925 Xi Bạch Kim". Vẫn quá ít thì mới dùng tên bài Shopee.
- Tấm `chain` chỉ vẽ dây 42 và 45 cm. Bản có dây 50 cm từng làm thử nhưng bỏ trước khi phát hành: shop không bán dây 50 cm (chủ shop, 2026-12-27).

## 24. Ảnh tách nền làm lại bằng Codex, giữ đúng màu đá (2026-12-28)

Áp dụng khi nhờ AI làm lại ảnh món hàng. Đọc hết mục này trước khi gửi ảnh đi. Công cụ và lời dặn nằm ở [`trang-tri/mau-da/`](trang-tri/mau-da/).

**Lỗi đã gặp: cùng một loại đá mà hai màu xanh**

Ảnh gốc 1486 (Bông Tai 4 Cánh Hoa Moissanite Xanh Lá) chụp dưới đèn vàng, trên nền đá vàng, mặt đá còn dính bụi. Lời dặn cũ bảo Codex giữ màu như trong ảnh, nên nó giữ luôn cả lỗi: đá nhạt, ngả vàng, giữa viên có mảng xám. Đặt cạnh Bông Tai Nụ thì thành hai loại đá khác nhau.

![Trước, sau và ảnh chuẩn](trang-tri/mau-da/truoc-sau-1486.webp)

**Luật**

1. **Màu đá lấy theo ảnh chuẩn của loại đá đó, không lấy theo ảnh gốc của từng món** (chủ shop chốt ngày 2026-12-28). Ảnh gốc chỉ cho biết hình dáng, số chấu, góc chụp. Áp dụng cho mọi loại sản phẩm: bông tai, nhẫn, mặt dây.
2. Khi nhờ Codex làm lại ảnh, gửi kèm ảnh chuẩn cùng loại đá và nói rõ: hình lấy từ ảnh gốc, màu lấy từ ảnh chuẩn. Bụi, xước, ánh đèn vàng không phải là màu đá.
3. Sai mỗi màu đá thì **chỉ sửa viên đá**: cắt sát từng viên, tô lại, rồi ghép đúng vùng đá vào ảnh cũ. Đừng làm lại cả ảnh, vì chấu và dáng món hàng sẽ đổi theo.
4. Đo bằng `do.py` trước khi tải lên. Báo **XEM LẠI** thì phải xem bằng mắt cạnh ảnh chuẩn.
5. Ảnh có nhãn "Hình thật sản phẩm" và "Cận cảnh viên đá" là ảnh chụp, giữ nguyên, trừ khi chủ shop yêu cầu. Muốn đúng màu thì chụp lại dưới đèn trắng, lau sạch đá trước khi chụp.

**Màu chuẩn từng loại đá** (đo bằng `do.py`, ảnh ở [`chuan.webp`](trang-tri/mau-da/chuan.webp))

| Đá | Ảnh chuẩn | Góc màu | Độ đậm | Sáng giữa | Chủ shop chốt |
|---|---|---|---|---|---|
| Moissanite trắng | 2080 | xem bằng mắt | | | ✅ 2026-12-28 |
| Moissanite xanh lá | 2098 | 141° | 0,72 | 47 | ✅ 2026-12-28 |
| Citrine (vàng) | 2091 | 39° | 0,76 | 140 | ✅ 2026-12-28 |
| Amethyst (tím) | 2087 | 279° | 0,63 | 63 | ✅ 2026-12-28 |
| Garnet (đỏ) | 2094 | 8° | 0,86 | 40 | ✅ 2026-12-28 |
| Peridot (xanh chuối) | 3668 | 70° | 0,51 | 138 | ✅ 2026-12-28 |
| Topaz xanh dương | 2107 | 196° | 0,68 | 127 | Chưa nhắc tới |

**Bốn ảnh bông tai lệch chuẩn, đã sửa ngày 2026-12-28**

![Bốn ảnh trước và sau](trang-tri/mau-da/truoc-sau-dot-2.webp)

| Ảnh | Món | Trước | Sau | Đang hiện ở |
|---|---|---|---|---|
| 1491 | 4 cánh hoa Amethyst | ngả hồng 18° | 270°, khớp | Bốn tấm của bài 53113314088 và website #1529, tấm "Chọn mẫu bạn thích" của bài 42687255000 |
| 2100 | Nụ Moissanite xanh lá, nhìn ngang | ngả vàng 24° | 148°, khớp | Tấm "Nhiều góc nhìn" của website #1545 |
| 1513 | Nụ Moissanite xanh lá, nằm nghiêng | sáng hơn 41 mức | 143°, khớp | Tấm "Nhiều góc nhìn" của website #1545 |
| 2101 | Nụ Moissanite xanh lá, chính diện | ngả vàng 29°, sáng hơn 70 mức | 146°, khớp | Chỉ có trong kho R2, dùng cho các mẫu khác |

**Nhẫn và mặt dây: 28 ảnh, giao cho Codex ngày 2026-12-28.** Danh sách từng ảnh, từng viên và cách làm nằm trong [bàn giao sửa màu đá](BAN-GIAO-MAU-DA-NHAN-MAT-DAY.md). Lần đo đầu tính cả ảnh nên nhầm màu hộp nhung và bạc thành màu đá. Đo lại từng viên và xem bằng mắt ngày 2026-12-29 cho thấy cả 28 ảnh cần sửa. Ảnh 1505 đo khớp nhưng màu đá nhạt và xám hơn ảnh 2144 của cùng món.

**Sửa màu một ảnh**

1. Chép `viec-1486.json` thành `viec-<mã ảnh>.json`. Sửa `anh`, `chuan`, `ra`. `khung` là ô vuông quanh từng viên, tính theo điểm của ảnh; `da` là đường viền viên đá trong khung 1024, đi sát trong mép chấu. Viên có ghi `loai` (MSG, AME, GAR, CIT) thì lấy màu ở `mau-chuan.json`, không cần `chuan` và `mau`. Đổi ảnh chuẩn thì sửa cả `mau`: `da` là khung bầu dục quanh viên, `chau` là các ô che chấu, trong khung 900.
2. `python -X utf8 ghep.py cat viec-….json <thư mục ảnh> <thư mục làm việc>`.
3. Đưa `target.png` và `colour.png` của từng viên cho Codex với lời dặn trong `loi-dan.txt`. Lưu kết quả thành `<viên>.png` trong thư mục làm việc.
4. `python -X utf8 ghep.py ghep viec-….json <thư mục ảnh> <thư mục làm việc>`. Nó kéo màu về gần ảnh chuẩn theo `do_khop` (0,5 là vừa; 0,85 làm viên đá bị nâu) và không lưu nếu có điểm nào ngoài vùng đá bị đổi. Từng viên có thể ghi thêm: `kin` lấp chỗ mặt đá phản sáng trắng, `them` và `bo` thêm hoặc bớt một vùng, `do_khop` riêng cho viên đó.
5. `python -X utf8 do.py <ảnh chuẩn> <ảnh mới>`, rồi phóng to xem mép chấu. Ảnh có hộp nhung hay nhiều loại đá thì đo từng viên: `do.py --viec <tệp việc> <thư mục ảnh> <ảnh mới>`.
6. Tải lên ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền**, tên tệp bắt đầu bằng mã ảnh. Bản cũ vẫn nằm trong kho R2.
7. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu**, xem trước, chủ shop đồng ý thì bấm Cập nhật. Xem lại ảnh thật trên cả hai sàn.

**Lỗi AI khác phải soi trước khi dùng**

| Lỗi | Gặp ở | Cách xử lý |
|---|---|---|
| Thừa một chấu khi hoa xoay 45° | 1552 | Ghi rõ số chấu và vị trí từng chấu trong lời dặn, làm lại |
| Chép sợi bụi, đốm bụi trên mặt đá | 2101, 1486 | Nói rõ đó là bụi, phải bỏ |
| Vẽ vạch khắc giả trên cạnh viên Moissanite | 2078 | Xóa cho trơn. Không vẽ lại chữ hay số nào |
| Vết mờ quanh món hàng trong nền trong suốt | nhiều ảnh | Xóa điểm mờ nằm ngoài món hàng |

**Thứ tự ảnh của bài bán nhiều sản phẩm.** Bài 51713596207, 54863586985, 42687255000 dùng chung cài đặt chọn ảnh với sản phẩm website đứng đầu bài (#1545, #1546, #1526). Lưu thứ tự ở trang riêng của sản phẩm đó thì bài nhiều sản phẩm chỉ còn ảnh của một món. Luôn lưu ở trang của bài nhiều sản phẩm, với đủ mọi ảnh. Đây là lỗi của plugin, cần sửa ở bản sau.

## 25. Bộ 9 Ảnh thử bóng và chữ tiếng Việt (T69, 2026-12-29)

**Mẫu ban đầu.** Các bộ mới theo [quy cách chung](trang-tri/CHUAN-BO-9-ANH.md), mẫu chuẩn là [T75](trang-tri/t75/README.md). Tài liệu đối chiếu T69: [So bìa cũ và mới](trang-tri/t69/duyet/so-sanh.jpg) · [Xem chín tấm](trang-tri/t69/duyet/tong-quan.jpg) · [Ảnh đầy đủ, hai bìa thử và cách dựng lại](trang-tri/t69/README.md).

- Bông Tai Nụ Citrine #1544 dùng bóng riêng dưới từng chiếc. Phản chiếu mờ dần trước vùng chữ. Chỉ tăng nhẹ độ nét ở cạnh bên trong bông tai tách nền. Giữ màu chuẩn theo mục 24 và giữ phần ảnh chụp thật.
- Giữ logo trên khung gốc. Dùng Lora cho tiêu đề và Plus Jakarta Sans cho chú thích. Đo cả dấu và nét nghiêng. Khi tên dài, xuống hai dòng, giữ đủ từ và đơn vị. Mẫu nhỏ nhất dùng chữ 60 px trên ảnh cạnh 2.000 px.
- 11 tấm duyệt đều dưới 2 MB. Hai bìa 10 và 11 dành cho nhẫn và mặt dây, để riêng ngoài bộ Citrine. Bộ dựng chạy tại máy. Chưa thay mã ghép chữ trên website hoặc đổi ảnh đang bán.

## 26. Bộ ảnh đã duyệt trong Bộ 9 Ảnh (T85, 0.47.0)

**Vì sao làm.** Đổi ảnh năm nhẫn (T83, T84) phải làm tay từng bước: tải ảnh lên Thư viện, gắn vào sản phẩm, tải lên Kênh Người Bán, sửa câu chữ. Plugin lại không biết các ảnh đó, nên bấm đổi sang Bộ 9 Ảnh thì ảnh ghép cũ quay về. Chủ shop yêu cầu ngày 2026-12-31: đưa ảnh vào Bộ 9 Ảnh, đổi đồng loạt hai sàn, giữ ảnh an toàn trên R2 và lấy lại được từ đó.

**Cách chạy**

| Việc | Cách làm | Mã nguồn |
|---|---|---|
| Cất ảnh | Tải lên ở trang Bộ ảnh đã duyệt. Kiểm tra JPG, vuông, 1.200–2.000 px, dưới 2 MB. Cất vào `bo-anh-duyet/<mã>-<tên>/<số tấm>-<8 ký tự đầu MD5>.jpg`, đọc lại, so MD5. Bản mới không đè bản cũ | `Catalog/Decor/ReadySet.php` |
| Sổ ảnh | Bảng `decor_sets`, mẫu `duyet`. Không thêm bảng, không đổi cấu trúc | như trên |
| Chọn bộ | Bài Shopee: bộ mang mã của bài, không có thì bộ của sản phẩm website nếu bài chỉ bán một món. Website: bộ của sản phẩm. Thiếu một tấm hoặc hai tấm giống hệt thì chưa dùng | `ReadySet::of()` |
| Tấm số 10 | Bảng size, chỉ website dùng. Trên Shopee, bảng size là mục riêng của bài | `ReadySet::SLOTS` |
| Ghi | Vẫn đi qua `SyncWriter`: xem trước, bấm nút, ghi ở nền, khôi phục ở tab Bản nháp. Không thêm API ghi nào của Shopee | `Catalog/SyncWriter.php` |
| Câu chữ | Chỉ thay các câu đã biết. Shopee chưa nhận ảnh thì giữ câu cũ | `Catalog/Decor/ReadyWords.php` |
| Mất ảnh | Kho mất tệp thì lấy từ Thư viện website, so MD5 rồi cất lại. Cả hai đều mất thì báo tấm nào, không ghép ảnh khác thay vào | `ReadySet::bytes()`, `ReadySet::heal()` |
| Trang quản trị | Tải lên, bộ còn thiếu, bảng đổi hai sàn | `Admin/Pages/DecorReady.php` |

**Câu mới về ảnh**

| Ở đâu | Câu cũ | Câu mới |
|---|---|---|
| Website, mục cam kết | Sản phẩm y hình, do Opalina tự chụp trên mẫu thật. | Giao đúng mẫu bông tai trong ảnh. Ảnh trên trang là ảnh minh họa, dựng theo mẫu thật. |
| Website, câu hỏi về ảnh | Toàn bộ ảnh trên trang là ảnh do Opalina tự chụp trên mẫu thật, không dùng ảnh dựng… | Ảnh trên trang là ảnh minh họa, dựng theo mẫu thật. Đá thiên nhiên mỗi viên một sắc, nên màu có thể chênh nhẹ so với ảnh và tùy màn hình. Món trong ảnh gói quà chỉ minh họa cách gói. Opalina cam kết giao đúng mẫu bông tai như mô tả. |
| Shopee, ba cách viết | Ảnh do shop tự chụp trên mẫu thật… | Ảnh trong bài là ảnh minh họa, dựng theo mẫu thật. Màu có thể chênh nhẹ tùy viên đá và màn hình. Món trong ảnh gói quà chỉ minh họa cách gói. |

Moissanite thì câu về màu ghi "tùy ánh sáng và màn hình". Bài Shopee đã dài quá mức khai báo thì dùng câu ngắn, bỏ phần gói quà.

**Giới hạn đã biết**

- Nút **Đưa các dòng đã đánh dấu về ảnh trước khi trang trí** chỉ trả ảnh, không trả câu cũ. Muốn trả cả hai thì bấm **Khôi phục** ở **Shopee Sync → Ghép 2 sàn → tab Bản nháp**.
- Khôi phục ảnh website thì biến thể theo ảnh bìa cũ của sản phẩm, không về đúng ảnh riêng trước đó.
- Bài đang trong chương trình khuyến mãi thì Shopee có thể từ chối ảnh. Plugin báo lại, website vẫn đổi. Hết khuyến mãi thì bấm **Thử lại**.

**Thứ tự đưa lên**

1. Chủ shop đồng ý phát hành, website lên 0.47.0.
2. Lưu lại hiện trạng 13 đôi bông tai trên hai sàn.
3. Tải bộ của năm nhẫn và 13 đôi bông tai lên kho. Năm nhẫn phải hiện **Đã đúng mẫu này**.
4. Xem bảng, bấm đổi 13 đôi bông tai, đọc lại hai sàn.
5. Ba bài Shopee bán nhiều đôi (54863586985, 51713596207, 42687255000) có bộ riêng, chủ shop đã duyệt ngày 2026-12-31. Tải lên cùng lượt.

Đã làm đủ năm bước ngày 2026-12-31, [kết quả](trang-tri/t85/README.md#kết-quả-đổi-13-đôi-bông-tai).

## 27. Ảnh của từng phân loại (T88, 0.48.0)

**Vì sao làm.** Rà soát T87 thấy ảnh nhỏ ở từng phân loại còn sai: bài bốn cánh hiện ảnh ba cánh, "1 chiếc" hiện cả đôi, mặt dây lẻ và mặt dây kèm dây chung một ảnh. Đổi tay là 164 phân loại trên Shopee và 78 biến thể trên website.

**Cách chạy**

| Việc | Cách làm | Mã nguồn |
|---|---|---|
| Cất ảnh | Cùng cách kiểm tra với bộ đã duyệt: JPG, vuông, 1.200–2.000 px, dưới 2 MB, đọc lại, so MD5. Tệp nằm ở `anh-phan-loai/<tên>-<8 ký tự đầu MD5>.jpg`. Bảng `decor_sets`, mẫu `phanloai`, không thêm bảng | `Catalog/Decor/OptionPhotos.php` |
| Bảng gán | Tệp `phan-cong.json`: bài Shopee → tên phân loại → tên ảnh; sản phẩm website → mã biến thể → tên ảnh. Tên `bia-<mã>` là tấm 01 trong bộ đã duyệt của món đó. Bảng sai một chỗ thì không nhận, bảng cũ còn nguyên | như trên |
| Ảnh đang đăng | Lưu kèm phân loại mỗi lần đồng bộ sản phẩm. Nút **Đọc lại từ Shopee** đọc ngay | `Mapper/ItemMapper.php` |
| Bảng xem trước | Mỗi bài hoặc sản phẩm một dòng. Thiếu ảnh thì chưa cho đổi dòng đó. Phân loại chưa gán thì giữ ảnh cũ | `Catalog/OptionRows.php`, `Admin/Pages/DecorOptions.php` |
| Ghi lên Shopee | Đọc bài ngay trước khi ghi, khác lúc xem trước thì dừng. Gửi `update_tier_variation` với đủ mọi phân loại, chỉ mã ảnh khác. Đọc lại, đối chiếu ảnh, SKU, giá, danh sách phân loại | `Catalog/OptionWriter.php` |
| Ghi lên website | Mỗi ảnh vào Thư viện một lần, gắn cho từng biến thể | như trên |
| Khôi phục | Nhớ ảnh từ trước lần đổi đầu tiên. Có người đổi tay sau đó thì lần đổi tiếp theo nhớ ảnh đó | như trên |

**Giới hạn đã biết**

- Shopee cần mọi phân loại trong một bài đều có ảnh hoặc đều không. Bài có phân loại chưa có ảnh và chưa gán thì plugin không ghi.
- Bài đang khuyến mãi có thể bị từ chối. Ngày 2026-12-31 bài 45716406951 đang có combo khuyến mãi vẫn đổi được ảnh; loại chương trình khác chưa gặp.
- Bảng gán không tự cập nhật khi thêm phân loại mới. Phân loại mới lấy ảnh của biến thể website, như từ 0.45.0.

**Thứ tự đưa lên**

1. Chủ shop đồng ý phát hành, website lên 0.48.0.
2. Lưu lại ảnh phân loại đang có trên hai sàn.
3. Tải 78 ảnh ở `docs/trang-tri/t87/duyet/` và `docs/trang-tri/t87/phan-cong.json` lên trang **Ảnh phân loại**, bấm **Đọc lại từ Shopee**.
4. Đổi thử một bài Shopee và một sản phẩm website, xem bằng mắt, rồi đổi phần còn lại. Bài nào bị khóa vì khuyến mãi thì đổi trong khoảng 01–10/01/2027.
5. Đọc lại hai sàn, ghi kết quả.

Đã làm đủ năm bước ngày 2026-12-31, [kết quả ở đây](trang-tri/t87/README.md#5-kết-quả-đổi-trên-hai-sàn).

## 28. Chỉ nhận ảnh theo chuẩn (0.49.0)

**Vì sao làm.** Kiểm ngày 2027-01-01: bot Telegram và content.opalina.vn dùng chung một luồng, tải thẳng ảnh gốc lên website rồi công khai ngay. Không có bước nào kiểm khổ, nền, logo hay đủ chín tấm. Năm sản phẩm từng lên theo cách này (#3180, #3223, #3233, #3239, #3248) nay đã có bộ duyệt, nhưng bấm **Cập nhật lên opalina.vn** ở bot là ảnh gốc có thể quay lại.

| Việc | Cách làm | Mã nguồn |
|---|---|---|
| Kiểm từng tấm khi tải lên | Đúng 2.000 × 2.000 px. Tấm 01, 03–07, 09 so logo với mẫu cắt từ T75 và đo viền trắng. Tấm 02, 08 chỉ đo khổ | `Catalog/Decor/PhotoStandard.php`, mẫu ở `assets/chuan/` |
| Khóa ảnh đã duyệt | Yêu cầu qua API của WooCommerce đổi ảnh sản phẩm đang dùng bộ duyệt: chỉ có ảnh thì từ chối (409), có cả chữ thì nhận chữ và giữ ảnh | `Catalog/Decor/PhotoGuard.php` |
| Sản phẩm mới | API không công khai được khi chưa có bộ duyệt, sản phẩm ở lại bản nháp | như trên |
| Báo cho bot biết | Trường `opalina_anh` trong API sản phẩm: đang khóa không, đã có bộ duyệt không | như trên |
| Sáu mẫu chưa theo chuẩn | Không đổi được ảnh sản phẩm, ghi rõ lý do. Vẫn làm ảnh bìa gian hàng | `DecorRows::below()`, `CatalogDecor.php` |
| Bản nháp Shopee | Báo lỗi khi ảnh chưa phải bộ duyệt | `Catalog/Drafter.php` |
| Công tắc | **Chỉ nhận ảnh theo chuẩn**, ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Theo dõi mẫu**, bật sẵn | `DecorConfig::strict()` |

**Đã đo**

| Nhóm | Số ảnh | Lệch logo | Viền trắng |
|---|---|---|---|
| 51 bộ đã duyệt | 459 | cao nhất 0,084 | thấp nhất 0,805 |
| Ảnh Shopee cũ | 133 | thấp nhất 11,78 ở tấm phải có logo | không dùng để kết luận |
| Mức cho qua | | dưới 6 | từ 0,75 |

**Giới hạn đã biết**

- Máy không chấm được bóng, bạc, số chấu, dáng món, tấm 02 và 08. Chủ shop vẫn phải xem.
- Người sửa ảnh trong WordPress hoặc Kênh Người Bán không bị chặn. Trang Theo dõi mẫu báo lệch.
- Sản phẩm đã công khai mà chưa có bộ duyệt thì không bị khóa.

**Bot** sửa ở repo `opalina-n8n-hermes-fb`, PR #84: giữ nguyên chín ảnh khi cập nhật, báo rõ khi còn chờ bộ ảnh, bỏ câu "ảnh tự chụp". Bot chưa có bản đó thì website vẫn chặn đúng, chỉ là tin báo ghi như lỗi.

**Thứ tự đưa lên:** gộp và phát hành 0.49.0 → cập nhật website → gộp PR #84, đẩy lên n8n → thử với một sản phẩm nháp.

**Kết quả ngày 2027-01-01**

- Website lên 0.49.0, công tắc đang bật. Đọc qua API: 43 sản phẩm công khai, cả 43 được nhận là đang dùng bộ đã duyệt. Theo dõi mẫu: Shopee 31, website 43, không có việc nào.
- Bot bản mới bật lúc 15:03 (`b9636768`, bản trước `b7a34b8f`). Chạy mã đang bật trên dữ liệu thật của #3180, #3223, #3233, #3239, #3248, không ghi: cả năm giữ đúng chín ảnh, chỉ đổi clip.
- Chưa thử: đăng một sản phẩm mới thật từ đầu tới cuối. Lần đầu có mẫu mới thì theo dõi.

## 29. AI dựng bộ ảnh ngay trong plugin (0.50.0)

**Vì sao làm.** Từ 0.49.0 sản phẩm mới phải có Bộ 9 Ảnh mới công khai được, nhưng bộ ảnh vẫn phải dựng trên máy. Chủ shop muốn dùng luôn AI đang nối với plugin.

**Trang:** **Shopee Sync → Ghép 2 sàn → tab Trang trí → AI dựng bộ ảnh**.

| Việc | Cách làm | Mã nguồn |
|---|---|---|
| Gọi AI vẽ | Cổng 9Router, `/images/generations`, cùng địa chỉ và khóa đang dùng. Model và chất lượng ở Cấu hình AI, đặt sẵn `cx/gpt-image-2.6-sunburst`, Cao (0.51.0) | `Ai/AiClient.php` |
| Lời dặn, loại món, màu đá, bảng thông số | Một nơi cho mọi model. Đá theo ảnh chuẩn ở mục 24 | `Catalog/Decor/MakePlan.php` |
| Đo và chỉnh | Làm trắng nền, đo màu đá, đặt món đúng chỗ như tấm khuôn. Lệch màu dưới 25° thì chỉnh về chuẩn, hơn thì vẽ lại | `Catalog/Decor/MakePhoto.php` |
| Chạy nền | Mỗi lượt một tấm: 3, 1, 5, 6, 7. AI bận thì nghỉ ba phút, sáu lần thì dừng | `Ai/SetMaker.php`, `Scheduler::H_MAKE` |
| Chỗ chờ duyệt | Ghi cùng sản phẩm, ảnh ở `uploads/opl-shopee-make`, tên không đoán được. Duyệt hoặc bỏ thì xóa | `Catalog/Decor/MakeStore.php` |
| Logo, chữ, thước | Vẽ trên trang, lấy nguyên cách đặt của T77–T81 | `assets/make.js` |
| Cất bộ đã duyệt | Qua đúng cửa kiểm của 0.49.0. Không ghi đè bộ đã có | `Admin/MakeActions.php` |

**Hai cách vẽ**

- **Cùng dáng, khác đá:** AI sửa chính tấm đã duyệt, chỉ đổi màu đá. Phần còn lại lệch quá mức thì bị loại.
- **Dáng mới, từ 0.52.0:** AI chỉnh ngay trên ảnh chụp, xem mục con 0.52.0 ở cuối mục này. Trước đó AI vẽ mới theo góc của khuôn.

**Đã thử trên máy ngày 2027-01-01**

- Bốn tấm vẽ bằng Codex với đúng lời dặn này (mặt dây 4 cánh hoa và mặt dây một viên) đều qua máy đo.
- Dựng lại sáu bộ #1530, #1521, #1544, #1539, #3180, #2740 bằng trang mới từ phần ảnh món hàng của bộ đã duyệt: 42 tấm đều qua cửa kiểm, đặt cạnh bộ đã duyệt thấy khớp bố cục.
- **Chưa thử:** gọi AI vẽ từ website thật. Đó là bước vẽ thử đầu tiên sau khi cập nhật.

**0.50.1, sửa ngày 2027-01-01.** Lần đầu mở trang trên website thật để vẽ thử #1544 thì không có biểu mẫu. `DecorRows::alone()` đánh số dòng theo mã bài Shopee, còn trang và nút bắt đầu tìm theo mã website, nên món đã có bài riêng trên Shopee không mở được. Nay cả hai dùng `DecorRows::by_product()`. Bài thử cũ chỉ có món chưa lên Shopee nên không lộ lỗi; đã thêm bài thử với món đang có bài Shopee. Chưa gọi AI vẽ lần nào.

**Vẽ thử #1544 lần đầu, ngày 2027-01-01, bằng Flare.** Năm tấm đều qua máy đo nhưng không đạt khi nhìn: bốn tấm 01, 05, 06, 07 có ba hạt bạc trên viên đá, là chốt cánh bướm phía sau bị vẽ thành hạt. Tấm 03 vẽ tới lần ba, chấu còn to hơn T75, chủ shop nhận cỡ chấu này.

**0.51.0, chọn model và chất lượng.** Theo tài liệu OpenAI, trong GPT Image 2.6 thì Sunburst dành cho ảnh cần nhiều chi tiết và sửa chính xác, Flare nhỏ và nhanh hơn. Mức `xhigh`, `max` chỉ có ở hai model này từ bản 2.5.

| Điều cần biết khi gọi qua 9Router | Plugin làm gì |
|---|---|
| Mức Vừa và Cao đi thẳng cổng ảnh của đúng model. Có ghi cỡ ảnh, nền trong, số ảnh trên 1 hoặc nén là bị đi vòng | Không gửi cỡ ảnh, số ảnh, định dạng. Chỉ gửi chất lượng và nền đục |
| Mức Rất cao và Tối đa luôn đi vòng qua một model viết | Ghi rõ trên trang, lỗi thì gợi ý về Cao |
| Ảnh mẫu chỉ nhận ở trường `images`. Trường lạ bị bỏ qua mà vẫn báo thành công | Gửi `images`. Test vẽ ảnh kiểm bằng một màu chỉ có trong ảnh mẫu |
| Câu trả lời không ghi tên model đã vẽ | Ghi model, chất lượng, cỡ ảnh, số giây theo từng tấm |

**Kiểm trên website thật ngày 2027-01-01, 0.51.0.** Cả sáu phần test đều đạt. Nhóm viết bài xong trong dưới 12 giây. Nút Lưu không chạy test. Ảnh mẫu tới được model ở mọi mức.

| Mức gửi đi | Ảnh nhận về | Thời gian | Token cổng báo |
|---|---|---|---|
| Vừa | 1254 × 1254 px | 19,3 giây | 515 |
| Cao | 1254 × 1254 px | 20,3 giây | 515 |
| Tối đa | 1254 × 1254 px | 26,7 giây | 156, là token của model chữ |

**Mức chất lượng chưa có tác dụng khi dùng tài khoản ChatGPT.** Bảng giá OpenAI cho GPT Image 2.6 vuông 1024 px: Vừa 1.449 token, Cao 1.756, Tối đa 7.024. Vừa và Cao đều ra 515 nghĩa là OpenAI tự chọn mức. Người khác đo cũng ra như vậy ([codex2api #949](https://github.com/james-6-23/codex2api/issues/949), [shenbot-plugins](https://github.com/shenjackyuanjie/shenbot-plugins/blob/main/docs/codex-image-26-test.md)). Muốn đúng mức phải dùng khóa API OpenAI trả tiền theo ảnh. Đường `openai/` của 9Router hiện bỏ ảnh mẫu gửi kèm, nên phải gọi thẳng OpenAI. Chưa làm, chờ chủ shop quyết định.

**Vẽ lại #1544 bằng Sunburst, ngày 2027-01-01**

| Lượt | Kết quả khi nhìn |
|---|---|
| 1 | Hết ba hạt bạc thừa, đủ bốn chấu. Ổ đá bị vẽ thành vành bạc kín, hàng thật hở hình chữ V |
| 2, dặn thêm kiểu ổ đá | Ổ hở hình chữ V, không hạt thừa, đủ bốn chấu. Thanh ổ thẳng và mảnh hơn hàng thật, đầu chấu còn to hơn T75 |

Tấm 03 vẫn là ảnh Flare chủ shop đã nhận. Chưa cho phép model nào.

**0.52.0, bám ảnh chụp.** Đặt cạnh nhau thì T75 giống hàng thật hơn hẳn. Lý do không nằm ở model: T75 **chỉnh ảnh chụp**, còn plugin dặn AI **vẽ ảnh mới** theo góc của món khác và gửi ảnh chụp thu nhỏ, đôi bông tai chỉ còn khoảng 480 px bề ngang.

| Bước | Cách làm | Mã nguồn |
|---|---|---|
| 1. Đọc ảnh chụp | AI ghi cấu tạo, khoanh món trong từng ảnh, chọn ảnh làm gốc cho từng tấm. Tấm 01, 03, 05, 06 mỗi tấm một ảnh khác nhau, 07 được dùng lại ảnh và khoanh một chiếc | `PieceReader::learn()` |
| 2. Cắt sát | Từ tệp gốc, chừa 14 % quanh khung, cạnh tới 1.600 px | `CutStore::sheet()`, `window()` |
| 3. Chỉnh | Ảnh gốc đứng đầu, thêm tối đa hai ảnh góc khác, tấm khuôn chỉ để lấy ánh sáng và bóng, ảnh chuẩn màu | `MakePlan::words()` |
| 4. Vẽ góc còn thiếu | Sau cùng, theo ảnh chụp và tấm đã chỉnh | `SetMaker::order()`, `shown()` |
| 5. Đo | Như cũ: nền, màu đá, chỗ đứng | `MakePhoto` |
| 6. So với ảnh chụp | Lỗi nặng thì sửa đúng chỗ đó trên tấm vừa vẽ (0.53.0), tối đa bốn lần, giữ tấm ít lỗi nhất | `PieceReader::judge()`, `MakePlan::correction()` |

**Image Detail của 9Router** (`auto`, `low`, `high`, `original`) là cỡ ảnh mẫu khi AI **đọc vào**, không phải chất lượng ảnh **vẽ ra**. `original` là không thu nhỏ ảnh mẫu. Mức Vừa và Cao gọi thẳng cổng ảnh, cổng này luôn đọc kỹ ảnh mẫu và không nhận mục đó. Chỉ Rất cao và Tối đa mới nhận, nên plugin gửi `original` ở hai mức này. Đo trên website ngày 2027-01-02: Tối đa, `original`, xin ảnh 2.048 px thì vẫn nhận ảnh 1.254 px trong 32 giây, y như mức Cao. Tài khoản ChatGPT tự chọn mức và cỡ. **Nên để Cao.**

**Vẽ lại #1544 bằng 0.52.0, ngày 2027-01-01, Sunburst, Cao.** AI đọc đúng hàng thật: bốn chấu đầu tròn, ổ hở, tay chấu cong ôm đá, chốt cánh bướm. Tấm 05, 06, 07 đạt khi nhìn: đá có vân thật, bạc thật, ổ đá đúng dáng. Tấm 01 thừa một trụ ở chiếc trái, AI so ảnh tự thấy nhưng vẽ lại ba lần vẫn mắc. Tấm 03 thấy trụ dựng sau viên đá dù nhìn chính diện, chốt có chữ khắc giả. 0.53.0 sửa các lỗi này.

**Vẽ lại bằng 0.53.0, ngày 2027-01-02.** Tấm 01 hết trụ thừa nhờ sửa một chỗ. Còn bốn việc, 0.53.1 sửa:

| Thấy gì | Vì sao | Cách sửa |
|---|---|---|
| Tấm đẹp bị sửa nhiều lần | AI chê trụ "ngắn" do góc nhìn, hai chiếc "giống nhau quá" | Lỗi chia loại. Chỉ các loại ở `PieceReader::GRAVE` mới sửa, còn lại chỉ ghi |
| Chốt có dấu khắc méo | Ảnh chụp có dấu dập, AI chép theo | Dấu khắc là lỗi phải sửa |
| Tấm 06 món nhỏ, chừng 45 % khung | Lấy cỡ theo khuôn dẹt của #1525 | Cạnh dài ít nhất 76 % khung, `MakePhoto::FULL` |
| Tấm 07 vẽ cả đôi, trùng góc 05 | Phần ảnh cắt vuông dính chiếc bên cạnh | Cắt sát một chiếc, `CutStore::tight()`; AI so ảnh coi hai chiếc là lỗi |

**Vẽ lại bằng 0.53.1, ngày 2027-01-02**, từ đầu, đủ năm tấm trong chừng mười phút. Tấm 03, 05, 06, 07 đạt khi nhìn: bốn chấu nhỏ, ổ hở đúng dáng, mỗi chiếc một trụ, không dấu khắc, món đủ lớn. Hai chỗ 0.53.2 sửa: tấm 01 quay chiếc trái song song với chiếc phải, khác ảnh chụp; tấm 04 xén mờ mép chốt vì mép bạc sáng nằm ngoài khung đo.

**Làm lại tấm 01 bằng 0.53.2, cùng ngày.** Lượt đầu thừa một trụ ở chiếc trái, AI so ảnh bắt được, lượt hai sửa đúng chỗ đó là sạch. Hai chiếc đúng hướng ảnh chụp, tấm 04 hết xén. Ba điểm khác hàng thật là cố ý: đầu chấu nhỏ hơn, tay ổ đá mảnh hơn một chút, không có dấu dập trên chốt. Nhẫn, mặt dây xem ngay dưới.

**Vẽ thử nhẫn #1521 và mặt dây #1530, ngày 2027-01-02** (chủ shop đồng ý, ảnh đang bán không đổi). Ba món thử đều chờ chủ shop xem rồi mới bấm **Đạt**.

| Món | Ảnh gửi AI | Khi nhìn, so với ảnh chụp | Phải sửa |
|---|---|---|---|
| Nhẫn #1521 | 1482, 2161, 2163 | Đủ sáu chấu, một hàng đá nhỏ quanh cổ ổ, sáu viên mỗi vai | Tấm 03 lúc đầu bảy viên mỗi vai, và đá nhạt hơn màu chuẩn |
| Mặt dây #1530 | 1495, 2131 | Đủ bốn chấu, 12 viên đá nhỏ, móc ba gân như hàng thật | Tấm 03 có đốm trắng trong đá, khoen và móc hơi to |

- Ảnh 2160 đang có trên trang #1521 là một chiếc nhẫn khác: không có hàng đá quanh cổ ổ. Không gửi cho AI, chờ chủ shop quyết định có thay không.
- Mặt dây chỉ có hai ảnh chụp, đều gần chính diện. Tấm 05, 06 là AI đoán phần dày và mặt bên, phải so với hàng thật.
- **Đá nhạt mà máy không báo:** tấm 03 nhẫn đúng sắc (37°), đúng độ sáng, nhưng độ đậm chỉ 0,76 trong khi tấm 03 của các bộ Citrine đã duyệt từ 0,89. 0.53.3 đo thêm độ đậm, mức ít nhất 0,80; riêng tấm 07 nhìn gần được thấp hơn 0,1, vì bộ T75 đo được 0,77. Nhạt thì AI tô lại viên đá theo ảnh màu chuẩn. Sửa thử: lên 0,97, chấu và bạc giữ nguyên.

**0.54.0, khai báo cấu tạo trước khi vẽ** (chủ shop yêu cầu ngày 2027-01-02). Chủ shop chỉ ra chấu thật là lá dẹp mà ảnh vẽ thành chấm tròn. Xem lại thì lỗi do plugin: lời dặn bắt mọi món vẽ đầu chấu thành "chấm bạc tròn, bằng nửa bề rộng", không chỗ nào hỏi kiểu chấu, và tấm khuôn của món khác làm AI bắt chước thêm.

| Việc | Cách làm | Mã nguồn |
|---|---|---|
| Danh sách bộ phận, kiểu, lời tả tiếng Anh | Một bảng duy nhất, khóa => tên Việt, lời cho AI. Thêm kiểu mới thì thêm một dòng | `Catalog/Decor/Build.php` |
| AI điền sẵn | Trả khóa của từng bộ phận, không chắc thì `null`, kèm khung chỗ chấu rõ nhất | `PieceReader::study()`, `learnt()` |
| Dừng chờ người | Trạng thái `ask`. Thiếu ô nào thì không vẽ được. Sửa khác điều AI đọc thì đọc lại ảnh theo khai báo | `MakeStore::built()`, `MakeActions::build()` |
| Nhắc ở mọi lời dặn | Vẽ, sửa một chỗ, so ảnh đều kèm khai báo, ghi rõ là đúng hơn ảnh chụp | `MakePlan::declared()` |
| Ảnh cắt sát chấu | Gửi sau các ảnh chụp khi vẽ, sửa, so | `SetMaker::photos()` |
| Sai kiểu chấu là lỗi phải sửa | Loại lỗi `prong` | `PieceReader::GRAVE` |
| Bot lưu nháp | Tự bắt đầu, chỉ đọc ảnh, mỗi sản phẩm một lần | `Catalog/Decor/MakeAuto.php` |

**Vẽ lại bằng 0.54.0, cùng ngày** (ảnh đang bán không đổi). Bảng so trước và sau: `so-sanh-0-54-0.jpg` trong `ve-thu-ai-<mã>` của kho ảnh gốc.

| Món | Khai báo | Khi nhìn, so với ảnh chụp phóng lớn |
|---|---|---|
| Bông tai #1544 | Lá dẹp, 4, chéo, ổ chụm một gốc, tròn, cánh bướm, bạc trắng | Năm tấm đều ra dải bạc dẹp uốn lên mép đá, hông đá hở. Tấm 03 (góc không có ảnh chụp) lúc đầu đầu chấu rộng 20 % viên đá, hàng thật khoảng 15 %; nói một câu thì AI sửa đúng |
| Nhẫn #1521 | Lá dẹp, 6, cách đều, ổ cao, tròn, đá nhỏ đính sát, bạc trắng | Năm tấm đều đủ sáu chấu lá dẹp, gốc rộng, đầu nhỏ, đĩa bạc và vòng đá nhỏ quanh cổ đúng hàng thật. Tấm 05 thiếu một viên đá nhỏ trên vai phải (5, hàng thật 6), nhờ AI sửa hai lần vẫn 5. AI chưa đếm đúng đá nhỏ, nên khi duyệt phải đọc lời ghi dưới từng tấm |
| Mặt dây #1530 | Chưa khai | Hai ảnh chụp không thấy rõ chấu dẹp hay tròn. Chờ chủ shop nhìn hàng thật rồi khai |

**0.54.1**, ba chỗ thấy khi vẽ:

- Ô Ghi thêm của #1544 còn câu cũ "4 chấu tròn nhỏ" trong khi đã chọn Lá dẹp. AI mà nhận hai lời ngược nhau thì phải đoán, nên trang không cho vẽ và chỉ rõ chỗ ngược (`Build::against()`). Phần sau chữ "không" và câu nói về đá nhỏ không tính.
- Dặn thêm: đầu chấu không lớn hơn ảnh chụp, tính theo bề ngang viên đá.
- Món cao như nhẫn gần chạm logo ở ảnh bìa. `assets/make.js` đo mép món rồi hạ, thu vừa khoảng 430–1652 trên khung 2000.

Cách viết lời dặn lấy từ hướng dẫn sửa ảnh của OpenAI (đánh số ảnh, nói vai từng ảnh, tách phần đổi và phần giữ, mỗi lượt sửa một việc, nhắc lại điều không được đổi) và tên gọi trong nghề của GIA: bead, claw, flat, V, bezel, basket, peg head.

**Canva.** Kết nối Canva Pro chỉ tách nền, dùng cho các mẫu trang trí cũ và ảnh bìa gian hàng. Bộ 9 Ảnh không dùng. Từ 2026-11-27 Canva có lệnh sửa ảnh theo ảnh mẫu cho ứng dụng nối ngoài, 3 credit mỗi ảnh, cùng quyền đang có; còn là bản thử nghiệm. Chưa nối vào plugin: phải vẽ thử món đã duyệt trước như mọi model khác.

**Giới hạn đã biết**

- Máy đo không đếm được chấu và đá tấm, AI thì đếm được nhưng có lúc nhầm. Phải kiểm bảng cấu tạo với hàng thật, rồi tự xem lại từng tấm.
- Tấm 02 cần ảnh người thật đang đeo đúng món. AI không vẽ người.
- Ngọc trai và đá không màu không tự đo được mép viên. AI ước lượng, người duyệt kéo thước cho khớp.
- Ảnh từng phân loại và bảng size vẫn tải lên riêng.
