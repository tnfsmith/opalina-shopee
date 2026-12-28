# Kế hoạch phát triển — Opalina Shopee Sync

Cập nhật: 2026-12-16 · Trạng thái: **đã duyệt, đang triển khai**

## 1. Mục tiêu

Đưa toàn bộ dữ liệu của **một gian hàng Shopee** về website `opalina.vn` (WordPress + WooCommerce) để truy xuất số liệu và báo cáo. Plugin không bao giờ sửa đơn hàng, giao hàng, hay giá của sản phẩm đang bán trên Shopee. Từ 0.14.0 (giai đoạn 2), chủ shop có thể bật việc đưa **tồn kho** WooCommerce lên Shopee cho từng SKU; mặc định tắt. Từ 0.15.0 (giai đoạn 3), chủ shop có thể **tạo sản phẩm còn thiếu** ở sàn này từ sàn kia, từng sản phẩm, sau khi duyệt bản nháp.

Plugin phát triển từ snippet `Opalina Shopee Reports` 0.1.0. Snippet đó chỉ đọc khi bấm nút và giữ dữ liệu trong cache 10 phút. Plugin mới thay snippet bằng cơ chế đồng bộ nền, lưu dữ liệu lâu dài vào DB.

## 2. Quyết định đã chốt

| # | Vấn đề | Quyết định |
|---|---|---|
| 1 | Nơi lưu dữ liệu | Bảng riêng `wp_opl_shopee_*`. Đồng bộ **không** tạo đơn hay sản phẩm Woo. Liên kết với Woo qua SKU. Sản phẩm Woo chỉ được tạo khi người dùng duyệt bản nháp ở trang Ghép 2 sàn (0.15.0). |
| 2 | Thông tin người mua | **Lưu** đúng như Shopee trả về: username, user id, tên/SĐT/địa chỉ người nhận (Shopee có thể che một phần), lời nhắn, ghi chú. Chỉ người có quyền `opl_shopee_view_buyer` mới xem được. Có tùy chọn tự xóa sau N tháng. |
| 3 | Phạm vi | Giai đoạn 1 (tới 0.13): chỉ đọc. Giai đoạn 2 (0.14.0): ghi ngược **tồn kho** Woo → Shopee, mặc định tắt, chọn từng SKU (mục 4.6). Giai đoạn 3 (0.15.0): tạo sản phẩm còn thiếu hai chiều và làm SKU hai bên giống nhau (mục 4.7). Sản phẩm đang bán trên Shopee chỉ được ghi tồn kho và SKU. |
| 4 | Backfill | Lấy **tối đa** những gì API Shopee còn trả: quét lùi từng cửa sổ 15 ngày, xuống tới mốc 2015-01-01 (Shopee ra đời 2015), dừng sớm khi Shopee từ chối liên tiếp các cửa sổ cũ. |
| 5 | Tên plugin | **Opalina Shopee Sync**, slug `opalina-shopee-sync`. |
| 6 | Mã nguồn | Repo private `tnfsmith/opalina-shopee`. |
| 7 | AI | Cổng kiểu OpenAI của chủ shop (9Router). AI viết chữ, đề xuất SKU theo cách đặt của website và chỉ ra chỗ lệch; mọi thứ chờ duyệt ở bản nháp. Giá, tồn, ảnh không bao giờ lấy từ AI; không gửi dữ liệu người mua. Không có AI thì plugin vẫn chạy đủ. |

## 3. Giới hạn API Shopee (đã đối chiếu tài liệu Open Platform 07–11/2026)

- `access_token` hết hạn sau 4 giờ. `refresh_token` hiệu lực 30 ngày và chỉ dùng được 1 lần. Refresh token cũ vẫn dùng được thêm 4 giờ, nên nếu lỡ mất token mới vẫn khôi phục được. Ủy quyền shop tối đa 365 ngày.
- Link ủy quyền mới `open.shopee.com/auth` hỗ trợ `state` chống CSRF.
- `get_order_list`: mỗi lần tối đa 15 ngày, `page_size` ≤ 100, phân trang bằng cursor. `get_order_detail`: ≤ 50 đơn/lần.
- `get_item_list`: `page_size` ≤ 100, phân trang bằng offset. `get_item_base_info` và `get_item_extra_info`: ≤ 50 sản phẩm/lần. `get_model_list`: 1 sản phẩm/lần.
- `get_escrow_detail_batch` (POST): ≤ 50 đơn/lần, Shopee khuyến nghị 1–20.
- `get_return_list`: phân trang `page_no`, ≤ 100/trang, mỗi lần tối đa 15 ngày.
- Push: header `Authorization` = hex(HMAC-SHA256(`url|raw_body`, partner_key)). Shopee gửi lại sau 300 giây, 1800 giây và 10800 giây nếu không nhận được phản hồi; cùng một tin có thể đến nhiều lần.
- Shopee không công bố giới hạn lùi về quá khứ của dữ liệu đơn hàng.
- `update_stock`: 1 sản phẩm/lần, 1–50 phân loại, số tuyệt đối, chỉ đổi `seller_stock`. Phải xem `failure_list` cả khi `error` rỗng. Không đặt được thấp hơn phần đang giữ cho khuyến mãi. Shopee tự trừ `seller_stock` khi có đơn (kể cả chưa thanh toán) và cộng lại khi đơn hủy.

- `add_item` không chống trùng: gửi lại là có hai sản phẩm. Phân loại thêm bằng `init_tier_variation` sau khi tạo vài giây (2 nhóm, 50 phân loại, đủ mọi tổ hợp). Ảnh phải tải trước qua `media_space/upload_image` (JPG/PNG, ≤ 10 MB, không nhận WebP).
- Giới hạn tên, mô tả, ảnh, giá, tên phân loại khác nhau theo ngành hàng, lấy từ `get_item_limit`. Thuộc tính bắt buộc lấy từ `get_attribute_tree`, thương hiệu từ `get_brand_list`.
- `update_item` và `update_model` chỉ đổi trường được gửi, nên dùng được để sửa riêng SKU, ảnh, mô tả, tên hoặc video. Ảnh thì gửi cả danh sách: thiếu ảnh nào là bài mất ảnh đó.
- Video: `init_video_upload` (md5 và cỡ tệp) → `upload_video_part` từng phần 4 MB → `complete_video_upload` → hỏi `get_video_upload_result` tới khi `SUCCEEDED` → gắn vào bài bằng `video_upload_id`.
- Đối chiếu toàn bộ 473 API với plugin: `docs/API-SHOPEE.md`.

## 4. Kiến trúc

```
opalina-shopee-sync.php        Header plugin, khởi động
uninstall.php                  Dọn dữ liệu (tùy cài đặt)
src/  (namespace Opalina\ShopeeSync, autoload PSR-4)
  Plugin.php, Installer.php, Autoloader.php
  Support/   Settings, Money, Time, Lock, Logger, Notifier
  Crypto/    Vault (AES-256-GCM, khóa từ WP salts)
  Api/       Environment, Signer, Client, ShopApi, ApiException
  Auth/      CredentialStore, TokenManager, OAuthController, LegacyMigrator
  Db/        Schema, Tables, Upsert, *Repository
  Sync/      Scheduler, Context, StateStore, Window,
             ShopInfoJob, ProductSync, OrderSync, EscrowSync, ReturnSync, Maintenance
  Mapper/    OrderMapper, ItemMapper, EscrowMapper, ReturnMapper
  Push/      PushController (REST nhận webhook)
  Stock/     StockSync, StockPlan (luật), StockRepository, WooStock, StockHooks, StockList (đồng bộ tồn Woo → Shopee)
  Catalog/   WooCatalog, ShopeeCatalog, Matcher (so khớp), WooStandard, ShopeeStandard (học theo mẫu),
             SkuGuide (cách đặt SKU), WooDraft, ShopeeDraft (soạn và kiểm bản nháp), WooWriter, ShopeeWriter (tạo), SkuMerge, CatalogJob, Health,
             ShopLimits (giới hạn ảnh, chữ), Decor/ (trang trí ảnh, xem PLAN-TRANG-TRI.md)
  Ai/        AiConfig, AiClient, AiPrompts (lời dặn sửa được), AiWriter (cổng AI kiểu OpenAI)
  Reports/   Queries (truy vấn tổng hợp, dùng chung cho Admin, REST và CSV)
  Admin/     Admin, Pages (Tổng quan, Đơn hàng, Sản phẩm, Ghép 2 sàn, Tồn kho, Tài chính, Trả hàng, Đồng bộ, Cấu hình AI, Cài đặt), ListTables, Csv
  Rest/      DataController (API chỉ đọc cho BI)
  Cli/       Command (WP-CLI)
  Updater/   GitHubUpdater (tự cập nhật từ GitHub Releases)
assets/  admin.css, admin.js (biểu đồ SVG tự viết, không dùng CDN), decor.css, decor.js, frames/, fonts/ (trang trí ảnh)
tests/   PHPUnit (unit)
docs/    PLAN.md, SETUP.md (cài đặt + checklist kiểm thử)
```

### 4.1 Bảng dữ liệu (`{prefix}opl_shopee_*`)

| Bảng | Khóa duy nhất | Nội dung |
|---|---|---|
| `shops` | `shop_id` | Tên shop, vùng, trạng thái, thời điểm ủy quyền và hạn ủy quyền |
| `items` | `shop_id, item_id` | Sản phẩm: tên, SKU, danh mục, thương hiệu, trạng thái, khoảng giá, tổng tồn, lượt bán/xem/thích, đánh giá, JSON gốc |
| `models` | `shop_id, item_id, model_id` | Biến thể (`model_id = 0` nếu sản phẩm không có biến thể): SKU, tên phân loại, giá, tồn kho, JSON gốc |
| `orders` | `shop_id, order_sn` | Đơn: trạng thái, các mốc thời gian, tiền, thanh toán, vận chuyển, hủy, người mua/người nhận, JSON gốc |
| `order_items` | id | Dòng hàng: item/model, SKU, số lượng, giá gốc và giá sau giảm, khuyến mãi |
| `order_income` | `shop_id, order_sn` | Escrow: tiền thực nhận và từng loại phí/trợ giá, JSON gốc |
| `returns` | `shop_id, return_sn` | Trả hàng/hoàn tiền: lý do, trạng thái, số tiền, người mua, JSON gốc |
| `log` | id | Nhật ký đồng bộ (không bao giờ ghi token hay khóa) |
| `stock_sync` | `shop_id, item_id, model_id` | Các phân loại đã chọn đồng bộ tồn kho, hàng đợi ghi, lỗi gần nhất |
| `stock_moves` | `shop_id, order_sn, item_id, model_id` | Số lượng mỗi đơn Shopee đang giữ khỏi tồn Woo; nhờ bảng này mỗi đơn chỉ trừ một lần |
| `stock_log` | id | Lịch sử đổi tồn ở cả hai bên (giữ 180 ngày) |
| `stock_rules` | `shop_id, item_id, model_id` | SKU có quy tắc tồn riêng, kèm lý do |
| `catalog_drafts` | `shop_id, direction, source_id` | Bản nháp tạo sản phẩm, bản so sánh hai bên, các lỗi cần sửa, tiến độ để làm tiếp khi bị ngắt, bản cũ để khôi phục |
| `pictures` | `image_id` | Dấu vân tay, cỡ và bản thu nhỏ 96 px của từng ảnh đã xem: ảnh Shopee theo mã ảnh, ảnh website là `woo:<id>`; kết quả so từng cặp là `same:<mã>` (0.29.1) |
| `decor` | id | Ảnh đã đóng khung: mã ảnh Shopee hoặc tệp website, mẫu, loại, các ảnh gốc (0.31.0) |
| `decor_sets` | `style, item_id, slot` | Ảnh ghép sẵn nằm trong kho Cloudflare R2: đường dẫn, mã nhận biết, MD5, cỡ tệp (0.32.0) |

- Ảnh tách nền của một tệp Thư viện, hoặc dấu "giữ nguyên nền", nằm trong meta `_opl_shopee_cut` của tệp đó (0.35.0).
- Tiền lưu `BIGINT` ở đơn vị nhỏ nhất (×100). Thời gian lưu Unix UTC, hiển thị theo múi giờ của site (Asia/Ho_Chi_Minh).
- Cột `raw` giữ nguyên JSON Shopee trả về, để không mất trường nào ("lấy toàn bộ thông tin").

### 4.2 Đồng bộ (Action Scheduler của WooCommerce, nhóm `opalina-shopee`)

| Tác vụ | Chu kỳ | Cách làm |
|---|---|---|
| Backfill đơn hàng | Một lần, tự nối tiếp | Lùi từng cửa sổ 15 ngày theo `create_time`, từ lúc kết nối xuống 2015-01-01 |
| Backfill trả hàng | Một lần, tự nối tiếp | Như trên, dùng `get_return_list` |
| Đơn hàng định kỳ | 15 phút (chỉnh được) | Tiến theo `update_time`, lấy chồng 30 phút lên khoảng trước; tự đuổi kịp nếu bị gián đoạn |
| Sản phẩm định kỳ | 60 phút | `get_item_list` theo `update_time`, gồm cả sản phẩm đã xóa |
| Sản phẩm toàn bộ | Mỗi ngày | Quét mọi trạng thái; sản phẩm không còn thấy thì đánh dấu `MISSING` |
| Escrow | 60 phút | Đơn đã thanh toán có thay đổi (cờ `escrow_dirty`), lô 20 đơn |
| Trả hàng định kỳ | 60 phút | Theo `update_time` |
| Thông tin shop | 12 giờ | Lấy tên shop và hạn ủy quyền; cảnh báo trước 14 ngày |
| Bảo trì | Mỗi ngày | Dọn log, xóa thông tin người mua theo hạn lưu, kiểm tra lịch chạy |
| Tồn kho Woo → Shopee | Khi tồn Woo đổi, có đơn mới/đổi trạng thái, sau mỗi lượt sản phẩm | Chỉ khi bật (mục 4.6) |
| Ghép 2 sàn | Khi người dùng xếp hoặc duyệt bản nháp | Soạn, nhờ AI viết, tạo sản phẩm (mục 4.7) |
| Làm mới 1 đơn | Khi nhận push | Push code 3/4 → lấy lại chi tiết đơn đó |

- Mỗi lượt chạy tối đa khoảng 20 giây, lưu tiến độ (cửa sổ, cursor, offset) rồi tự xếp lượt tiếp, nên chạy được trên hosting giới hạn thời gian.
- Khóa theo tác vụ để không có hai tiến trình cùng chạy một tác vụ. Khóa riêng khi làm mới token, vì mỗi refresh token chỉ dùng được 1 lần.
- Lỗi tạm thời (lỗi server, mạng, giới hạn tần suất gọi) → thử lại sau. Lỗi ủy quyền → dừng đồng bộ, hiện cảnh báo trong admin và gửi email.

### 4.3 Quản trị (menu **Shopee**)

- **Tổng quan**: KPI theo khoảng ngày chọn (đơn, GMV, thực nhận, phí sàn, phí vận chuyển shop chịu, giá trị đơn trung bình, số lượng bán, tỷ lệ hủy, trả hàng, khách mới/quay lại), biểu đồ theo ngày, phân bố trạng thái, top sản phẩm.
- **Đơn hàng**: danh sách có lọc/tìm, trang chi tiết (dòng hàng, phí, người nhận).
- **Sản phẩm**: theo biến thể, tồn Shopee so với tồn Woo, số đã bán trên Shopee và trên Woo trong kỳ, lọc SKU chưa khớp hoặc lệch tồn.
- **Tài chính**: từng loại phí theo đơn và tổng của kỳ.
- **Trả hàng**: danh sách yêu cầu trả hàng/hoàn tiền.
- **Ghép 2 sàn**: so sánh danh mục hai sàn, bản nháp, ghép SKU, kiểm tra cấu hình (mục 4.7).
- **Đồng bộ**: số sản phẩm và tình trạng dữ liệu của hai sàn, nút cập nhật tất cả; phần kỹ thuật (tác vụ, backfill, nhật ký) gập lại.
- **Cấu hình AI**: địa chỉ, khóa, model, nút kiểm tra, sửa lời dặn.
- **Cài đặt**: Partner ID/Key cho Sandbox và Live, kết nối/ngắt, môi trường đang dùng, chu kỳ, email cảnh báo, hạn lưu dữ liệu, tạm dừng, xóa dữ liệu.
- Mọi danh sách xuất được CSV (UTF-8 có BOM, mở thẳng bằng Excel).
- Quyền: `opl_shopee_view_reports` (Admin, Shop Manager), `opl_shopee_view_buyer` (Admin, Shop Manager). Cấu hình chỉ dành cho `manage_options`.

### 4.4 Lấy số liệu ra ngoài

- REST API chỉ đọc `/wp-json/opalina-shopee/v1/{summary,orders,orders/<sn>,order-items,products,finance,returns}`, xác thực bằng Application Passwords.
- WP-CLI: `wp opalina-shopee status|sync|backfill|refresh-order`.

### 4.5 Bảo mật

- Partner Key và token được mã hóa AES-256-GCM. Có thể khai báo khóa bằng hằng số trong `wp-config.php`.
- OAuth `state` ràng buộc phiên đăng nhập, dùng 1 lần, hết hạn sau 10 phút.
- Client chỉ gọi được các API trong danh sách cho phép: các API đọc, `update_stock`, và 5 API sản phẩm (`add_item`, `init_tier_variation`, `update_item`, `update_model`, `unlist_item`). `update_item` và `update_model` bị khóa ở lớp Client: đường thường chỉ gửi được SKU; từ 0.29.0 `update_item` có thêm đường riêng `content_write()`, mỗi lần đúng một nhóm: ảnh, mô tả, tên hoặc video. Không có API giá, đơn hàng, giao hàng, xóa sản phẩm.
- Khóa AI mã hóa như Partner Key, không hiện lại, không ghi nhật ký, không theo chuyển hướng. Địa chỉ ngoài Internet phải là https; http chỉ dùng được cho IP và tên máy nội bộ, khi chủ shop cho phép; đổi sang máy chủ khác thì khóa cũ bị xóa.
- Chỉ tải ảnh và video từ máy chủ của Shopee. Bài AI viết bị lọc còn thẻ trình bày đơn giản, không liên kết, không ảnh, không script.
- Nonce và kiểm tra quyền cho mọi thao tác, escape toàn bộ output, SQL dùng prepared statement.
- Push được kiểm chữ ký bằng `hash_equals` và giới hạn kích thước body.
- Tự nhập cấu hình từ snippet cũ (`opl_sr_sandbox`, `opl_sr_live`). Khi snippet cũ còn chạy, plugin tạm dừng đồng bộ để hai bên không cùng làm mới token.

### 4.6 Đồng bộ tồn kho Woo → Shopee (giai đoạn 2)

WooCommerce giữ số tồn chuẩn cho các SKU đã chọn. Shopee tự trừ tồn của nó khi có đơn, nên tồn Woo phải được trừ theo trước khi số Woo được ghi lên Shopee; nếu không, mỗi lần ghi sẽ trả lại đúng những gì Shopee vừa bán.

1. **Đơn Shopee → tồn Woo.** Đơn đặt từ lúc bật (hoặc từ lúc SKU được chọn) trừ tồn Woo một lần, kể cả đơn chưa thanh toán. Đơn hủy khi hàng chưa rời kho thì cộng lại. Giao thất bại, hủy sau khi đã giao cho đơn vị vận chuyển và trả hàng không tự cộng. Đơn do kho Shopee giao (`fulfilled_by_shopee`) không tính.
2. **Tồn Woo → Shopee.** Trước mỗi lượt ghi: đồng bộ đơn mới nhất (không quá 120 giây trước), tính xong các đơn đó, đọc tồn thật trên Shopee, rồi chỉ ghi khi khác. Số ghi = tồn Woo − số giữ lại, không âm.
3. **Không mất thay đổi.** Tồn Woo đổi trong lúc đang ghi thì SKU được xếp lại. Đơn hủy nào cũng làm các SKU của đơn được so lại. Sau mỗi lượt sản phẩm, plugin so lại mọi SKU đã chọn để bắt số bị sửa ở Seller Center.
4. **Lỗi.** Shopee từ chối thì thử lại sau 5 phút, 15 phút, 45 phút, 2 giờ 15 phút, rồi mỗi 6 giờ; từ 3 lần thì cảnh báo. Cùng một lỗi 3 sản phẩm liên tiếp thì dừng lượt. `error_auth` của API này thường là lỗi nghiệp vụ nên không làm mới token.
5. **Không ghi** khi SKU không khớp đúng một sản phẩm Woo, sản phẩm Woo không quản lý số lượng, phân loại có nhiều kho trên Shopee, hoặc sản phẩm Shopee không ở trạng thái `NORMAL`/`UNLIST`.

**San bằng một lần (0.44.0, `StockLevel`)** không thuộc phần trên và chạy được khi đồng bộ đang tắt: ghi một số cho cả hai sàn từ bảng xem trước, do chủ shop bấm. Việc còn dở nằm trong option `opl_shopee_stock_level`, tác vụ tồn kho làm tiếp. Số thật khác số đã xem thì bỏ qua, không ghi đè.

Giới hạn và cách bật: `docs/SETUP.md` mục 16.

### 4.7 Ghép 2 sàn (giai đoạn 3)

1. **So khớp** bằng SKU (không phân biệt hoa thường), giống đồng bộ tồn kho và báo cáo. Tên chỉ để gợi ý; hai tên ghi kích thước khác nhau thì không gợi ý.
2. **Soạn** từ dữ liệu thật của sàn nguồn, theo chuẩn học được của sàn đích: website học từ sản phẩm mẫu, Shopee học từ sản phẩm giống nhất đang bán của shop cộng với giới hạn của ngành hàng.
3. **Kiểm** theo luật từng sàn. Mục "Phải sửa" chặn việc tạo ở máy chủ, không chỉ ẩn nút.
4. **Duyệt** bởi người dùng, từng bản nháp. Woo tạo ở trạng thái nháp, Shopee tạo ở trạng thái ẩn.
5. **Tạo** từng bước, lưu tiến độ sau mỗi bước. Lượt bị ngắt thì làm tiếp. `add_item` mất câu trả lời thì tìm sản phẩm vừa tạo theo SKU và tên; chỉ gửi lại khi sau 90 giây vẫn không thấy.
6. **Nối** SKU hai bên và chọn vào đồng bộ tồn kho. Tồn Woo mới lấy số thật trên Shopee đúng lúc nối; tồn Shopee mới lấy số thật của Woo.

**Giống nhau ở hai sàn (0.29.0).** Sản phẩm có ở cả hai sàn được so ảnh, mô tả, video (`ContentCompare`, `ContentSync`). Ảnh được nhận ra bằng hình, không dựa vào tên tệp hay mã: `PictureMatch` (0.29.1) dò phần giữa của ảnh Shopee trong ảnh website ở mọi cỡ và vị trí, rồi so màu, nên nhận ra ảnh đã đóng khung mà không nhầm hai viên đá khác màu chụp cùng góc. Ngưỡng đo trên 257 ảnh thật của shop; bản PHP chạy trên chính các ảnh đó ghép đúng cả 64 cặp (0.29.2). Hai bên không chung ảnh nào thì báo có thể ghép nhầm SKU và không đề xuất ghi. Bài Shopee bán nhiều loại đá hơn sản phẩm website (`Kinds`) thì không đề xuất ghi gì. Người dùng chọn, xem trước, bấm đồng bộ từng sản phẩm; `SyncWriter` giữ bản cũ để khôi phục, không ghi đè phần vừa bị sửa ở nơi khác, và một phần bị từ chối không chặn phần khác. Ảnh gửi lên Shopee đi qua `Picture`, video qua `ShopeeVideo`.

Không làm: sửa giá sản phẩm đang bán, tự ghi đè ảnh hay bài theo lịch, sửa ảnh của phân loại, thêm phân loại vào sản phẩm đang bán trên Shopee, xóa sản phẩm. Cách dùng: `docs/SETUP.md` mục 17 và 18.

## 5. Quản lý trên GitHub

- `main` chứa code ổn định. Tính năng làm trên nhánh `feature/*` và gộp qua PR.
- CI (`.github/workflows/ci.yml`): lint PHP 7.4–8.4, PHPCS (WordPress + PHPCompatibilityWP), PHPStan, PHPUnit, và chạy thử đồng bộ tồn kho, tạo sản phẩm hai chiều trên WordPress + WooCommerce + MySQL (`tests/smoke/stock.php`, `tests/smoke/catalog.php`, `tests/smoke/content.php`; Shopee và AI giả lập).
- Release (`.github/workflows/release.yml`): phiên bản mới vào `main`, CI đạt → tạo tag `vX.Y.Z`, build `opalina-shopee-sync.zip`, đính kèm vào GitHub Release. Tiêu đề phiên bản trong `CHANGELOG.md` ghi "chờ phát hành" thì chưa phát hành. Đẩy tag bằng tay vẫn được.
- Tự cập nhật: header `Update URI` và filter `update_plugins_github.com`. Repo private cần `define( 'OPL_SHOPEE_GITHUB_TOKEN', '...' );` (fine-grained token, chỉ quyền Contents: Read).

## 6. Tiến độ

| Mốc | Nội dung | Trạng thái |
|---|---|---|
| M0 | Repo, CI, tài liệu kế hoạch | ✅ |
| M1 | Khung plugin, mã hóa, API client, OAuth, cài đặt, nhập cấu hình từ snippet | ✅ |
| M2 | Cấu trúc DB, đồng bộ sản phẩm và đơn hàng (backfill + định kỳ), trang Đồng bộ | ✅ |
| M3 | Escrow, trả hàng, push, cảnh báo hạn ủy quyền | ✅ |
| M4 | Báo cáo, danh sách, CSV, khớp SKU với Woo, REST API, WP-CLI | ✅ |
| M5 | Tự cập nhật, release, `docs/SETUP.md`, phiên bản 0.9.0 (beta) | ✅ |
| M6 | Menu Báo cáo, sổ kế toán xuất hóa đơn hằng ngày, xuất Excel, API cho bot Telegram (0.10.0) | ✅ |
| M7 | Giai đoạn 2: đồng bộ tồn kho Woo → Shopee (0.14.0) | ✅ code, ⏳ chạy thử trên shop thật |
| M8 | Giai đoạn 3: ghép 2 sàn, AI, quy tắc tồn riêng (0.15.0) | ✅ code, ⏳ chạy thử trên shop thật |
| M9 | Test model, context, suy luận; Shopee chấm bài; kiểm tra quyền quảng cáo (0.17.0) | ✅ code |
| M10 | Quản lý quảng cáo, theo `docs/PLAN-QUANG-CAO.md`. Giai đoạn 1: đồng bộ chỉ đọc (0.18.0). Giai đoạn 2: giá vốn, hòa vốn, nhận định (0.19.0). Giai đoạn 3–5: AI và Hermes đề xuất, duyệt rồi ghi lên Shopee (0.20.0) | ✅ code, ⏳ chạy thử trên shop thật; chế độ AI tự chỉnh làm sau |
| M11 | Đồng bộ ảnh, bài đăng, video hai chiều cho sản phẩm có ở cả hai sàn (0.29.0) | ✅ code, ⏳ chạy thử trên shop thật |
| M12 | Trang trí ảnh sản phẩm và gian hàng, kho mẫu, giới hạn shop thường và Mall (0.31.0), theo `docs/PLAN-TRANG-TRI.md` | ✅ phát hành 2026-12-24, chờ chạy thử trên shop thật |
| M12b | Kho ảnh trang trí trên Cloudflare R2 (0.32.0) | ✅ phát hành 2026-12-24, kho thật đã nối |
| M12c | Ảnh trang trí nét nhất, dưới 2 MB (0.33.0) | ✅ phát hành 2026-12-24, chờ cập nhật website |
| M12d | Mẫu trang trí thứ năm: Nền Trắng, tự nhận ra ảnh sản phẩm nền trắng (0.34.0) | ✅ phát hành 2026-12-24, website đã chạy |
| M12e | Ảnh sản phẩm tách nền cất trên R2, mẫu Nền Trắng Tách Nền, đủ bộ ảnh cho mọi sản phẩm website (0.35.0–0.35.2) | ✅ phát hành 2026-12-25 |
| M13 | Kiểm thử đủ checklist trên shop Live, sửa lỗi, phát hành 1.0.0 | ⏳ |

## 7. Kiểm thử

- Tự động: unit test (ký, mã hóa, tiền tệ, cửa sổ thời gian, mapper, xác thực push, phân loại lỗi API), lint, PHPCS, PHPStan, và smoke test kích hoạt plugin trên WordPress Playground có WooCommerce.
- Thủ công (cần tài khoản Shopee thật): làm theo checklist trong `docs/SETUP.md`. Thứ tự: Sandbox trên staging, rồi Live trên staging, rồi production.

## 8. Rà soát cả plugin, 2026-12-27 (0.43.1)

Chủ shop yêu cầu kiểm tra toàn diện, còn lỗi thì sửa và phát hành ngay. Người làm: Claude Code.

**Đã kiểm tra**

- Mở 104 trang quản trị trên website đang chạy: tất cả tải được, không có cảnh báo hay lỗi PHP, trung bình 3 giây mỗi trang. Riêng Trang trí 4–6 giây vì tính bộ ảnh cho mọi sản phẩm.
- Trang Đồng bộ: mọi tác vụ nền đều xong, không có lỗi trong 24 giờ.
- Mọi nút ghi đều kiểm tra quyền và mã chống giả mạo; API cho bot và agent đều đòi khóa; webhook đòi chữ ký.
- Đọc lại mã: báo cáo, quảng cáo, trang trí, kho R2, Canva, ghi lên Shopee, tự cập nhật.

**Đã sửa:** xem `CHANGELOG.md`, mục 0.43.1. Gộp PR #77, phát hành và cập nhật website ngày 2026-12-27.

**Kiểm tra sau khi cập nhật website**

- Tồn Woo ở trang Sản phẩm bằng trang Tồn kho ở cả 117 SKU. Còn bốn SKU dây trơn (`OPL-CH-MX-42`, `-45`, `OPL-CH-CB-42`, `-45`) ghi "Không quản lý" vì trên website chưa nhập số tồn.
- Kho R2: 2.346 ảnh đang dùng, 493 ảnh của cách ghép trước. Kho mẫu: Bộ 9 Ảnh có 22 bài Shopee và 38 sản phẩm website.
- Quảng cáo: bài 45763616738 ghi đúng là Shopee đang duyệt. Từng tháng, Quyền của app, Giá vốn hiện đúng như mô tả trong CHANGELOG.
- Mở lại các trang của plugin trên bản mới, không trang nào có lỗi PHP.

**Thấy nhưng để nguyên**

- Bài Shopee bán chung nhiều sản phẩm website thì tên hiện theo sản phẩm có nhiều phân loại khớp nhất, bằng nhau thì theo sản phẩm đứng trước. Bài 57913555765 vì vậy mang tên #1536. Đổi cách chọn sẽ làm bộ ảnh trang trí của các bài bán chung phải ghép lại, nên không đổi.
- Kho R2 giữ ảnh của cách ghép trước. Plugin không có lệnh xóa tệp trong kho, đó là quy tắc.
- Issue #10 trên GitHub (báo cáo kế toán) đã làm từ 0.11.0, chủ shop đóng khi tiện.

## 9. Hai sàn khớp nhau, 2026-12-27 (0.44.0)

Người làm: Claude Code, nhánh `feat/0.44.0-bai-nhieu-mau`.

**Vì sao plugin báo "Đã xong" mà ảnh Shopee chưa đổi**

- Bản đổi ảnh #58 của bài 57913555765 chạy lúc 18:49 ngày 2026-12-26 và chỉ ghi website. Lúc đó bài mới ghép với một sản phẩm website vì SKU chưa sửa, nên việc của website được ghi dưới mã bài Shopee. Nhãn "Đã xong" không nói đã ghi sàn nào.
- 20:52 cùng ngày sửa xong SKU, bài này thành bài bán hai sản phẩm (#1536 trắng và #1538 xanh lá). Bộ ảnh khi đó chưa làm được cho bài nhiều sản phẩm nên bị bỏ qua, dòng "Đã xong" cũ vẫn còn.
- Tổng cộng chín bài Shopee ở tình trạng này: 51713596207, 54863586985, 42687255000, 51313538626, 45613575647, 52613543244, 57913555765, 52016440909 (ảnh khung 3:4), 45163612220.

**Quyết định của chủ shop, 2026-12-27**

| Việc | Quyết định |
|---|---|
| Bốn mẫu dây trơn `OPL-CH-MX-42`, `-45`, `OPL-CH-CB-42`, `-45` | Tồn 50 mỗi mẫu |
| Tồn các SKU khác | Hai sàn dùng số lớn hơn |
| Chiến dịch Dây Chuyền Bướm Ngọc Trai đang lỗ | Người quản lý sàn Shopee của shop xử lý, plugin và agent không nhắc nữa |
| Phân loại | Bổ sung lên website cho đủ, rồi đồng bộ lên Shopee |

**Đã làm trên website và Shopee thật ngày 2026-12-27, trước khi phát hành 0.44.0**

- Website: bốn dây trơn tồn 50 mỗi mẫu; thêm bốn combo dây 50 cm (đã bỏ cùng ngày, xem mục 10); ba bông tai Amethyst, Garnet, Topaz có thêm bán lẻ một chiếc; năm bản nháp cho món chỉ có trên Shopee. Chi tiết: [`SKU.md`](SKU.md) mục 4.
- Shopee: tám SKU "1 đôi" đổi sang `-DOI4` cho khớp website.

**Đã làm ngày 2026-12-27, sau khi phát hành 0.44.0** (chủ shop đồng ý gộp, phát hành, san bằng tồn và đổi ảnh chín bài)

- 13:43 san bằng tồn 100 SKU: ghi 87 SKU trên website, 64 phân loại trên Shopee, không bỏ SKU nào. Bài 45763616738 Shopee đang xét duyệt nên 17 phân loại của nó chưa ghi được; mở lại thì vào **Shopee Sync → Tồn kho** san bằng thêm một lần.
- Đổi ảnh sang Bộ 9 Ảnh: tám trên chín bài xong từ 13:53 đến 14:02, đã xem từng ảnh đang đăng: 51713596207, 54863586985, 42687255000, 51313538626, 45613575647, 52613543244, 57913555765, 52016440909. Ảnh cũ đưa về được bằng nút "Đưa … về ảnh trước khi trang trí".
- Bài 52016440909 và website #2740 bỏ tấm ghép cũ có chữ đỏ (#2751), ảnh vẫn còn trong Thư viện. Hai ảnh #2747, #2748 cũng có chữ đỏ nhưng giữ lại vì nói rõ dây nào là mắc xích, dây nào là bi.
- Năm bản nháp trên website cũng đã có Bộ 9 Ảnh. Đã đăng cùng ngày, xem mục 10.
- Bài 45163612220 chưa đổi: tên trên ảnh quá dài, chờ 0.45.0. Bốn ảnh mặt dây đá quý lấy từ Shopee bị ngả vàng vì đèn, đã cân lại cho kim loại đúng màu bạc (#3675–#3678), màu đá giữ nguyên. Ảnh cũ #3652, #3656, #3660, #3664 còn trong Thư viện, không sản phẩm nào dùng.

**Câu hỏi còn mở**

- Topaz trong ảnh thật màu xanh biển (bài 45163612220 và bông tai `OPL-E3-TPZ-4`), còn bài viết của bông tai Topaz #1541, #1553 tả là trong suốt: sửa bài viết hay thay ảnh.
- Có bán riêng "Dây" trong các bài mặt dây đá quý trên Shopee không.

## 10. Giá theo danh mục, thêm bớt phân loại, 2026-12-27 (0.45.0)

Người làm: Claude Code, nhánh `feat/0.44.1-ten-chung-day-50`, PR #80. Bản này gồm cả phần sửa đổi trước đó định phát hành là 0.44.1.

**Quyết định của chủ shop, 2026-12-27**

| Việc | Quyết định |
|---|---|
| Năm bản nháp trên website (#3653, #3657, #3661, #3665, #3671) | Đăng |
| Giá combo trên Shopee | Giá mặt dây cộng giá bán lẻ dây 399.000 đ, dây 42 và 45 cm |
| Dây 50 cm | Shop không bán ở bất cứ sản phẩm nào. Bỏ trên website, rồi bỏ trên Shopee |
| Giá khi đồng bộ phân loại | Giữ nguyên giá của cả hai sàn |
| Giá đưa lên Shopee | Mỗi danh mục một mức cộng riêng, không có thì theo mức chung. Kéo về thì trừ lại đúng mức đó |

**Cách làm**

- `PriceRule` (hàm thuần): mức của một sản phẩm, giá lên Shopee, giá về website, combo. Mức riêng tìm theo danh mục rồi danh mục cha; nhiều danh mục thì lấy mức cao nhất, vì đặt thấp là lỗ.
- `PriceCheck`: so giá đang bán với tiêu chuẩn, chỉ để xem.
- `VariationPlan` (hàm thuần): đọc phân loại đang có, tính bộ lựa chọn mới, việc gỡ và thêm, đối chiếu sau khi ghi.
- `VariationWriter`: đọc lại Shopee ngay trước khi ghi, khác lúc xem trước thì dừng. Ghi xong đọc lại tối đa ba lần.
- `VariationChoice`: lựa chọn của người quản trị, giữ một giờ. Dấu "Không bán trên Shopee" là post meta `_opl_shopee_skip` của biến thể website.
- Chưa đặt sẵn mức nào cho danh mục: mức là số của chủ shop, plugin không đoán.

**Rà soát lại trang Ghép 2 sàn**

| Chỗ chưa hợp lý | Đã xử lý |
|---|---|
| Bài bán nhiều sản phẩm chỉ kiểm phân loại của sản phẩm chính | Kiểm mọi sản phẩm trong bài, ghi rõ SKU thuộc sản phẩm nào |
| Phân loại cố ý không bán trên Shopee bị báo thiếu mãi | Có dấu "Không bán trên Shopee"; bản nháp đưa lên Shopee cũng bỏ qua |
| Thiếu phân loại trên Shopee thì phải tự làm trong Kênh Người Bán | Có trang Thêm, bớt phân loại |
| Ghi chú giá hiện ở gần như mọi dòng | Chỉ hiện khi lệch khỏi tiêu chuẩn |
| Kéo về Woo lấy nguyên giá Shopee dù giá đó đã cộng phí sàn | Trừ lại theo mức của danh mục |

**Đã làm trên website thật ngày 2026-12-27**

- Đăng năm bản nháp, đã xem trang của từng món.
- #1535–#1538: bỏ biến thể và lựa chọn 50 cm, đã xem lại. Bảng hướng dẫn chọn cỡ dây trên trang sản phẩm vẫn có dòng "50 cm"; bảng này nằm trong giao diện website, không thuộc plugin.

**Đã làm trên Shopee thật ngày 2026-12-27, bằng 0.45.0**

- Bài 45163612220 đã sang Bộ 9 Ảnh, đã xem lại trong Kênh Người Bán.
- Thêm combo 42 và 45 cm cho ba bài mặt dây đá quý, giá bằng giá mặt dây cộng 399.000 đ, giá mặt dây không đổi:

| Bài | Mặt dây | Giá mỗi combo |
|---|---|---|
| 55213528319 | Citrine 4 li | 2.548.000 |
| 40682354426 | Amethyst 4 li | 2.600.000 |
| 47813341874 | Garnet 4 li | 2.588.000 |

**Còn chờ**

| Việc | Vì sao chờ | Làm được từ |
|---|---|---|
| Combo cho 45716406951 (Citrine 6 li, 3.884.000), 57513540992 (Amethyst 6 li, 3.910.000), 51663537608 (Garnet 6 li, 4.034.000) | Bài đang trong "Combo khuyến mãi" của shop, Shopee không nhận phân loại mới | 2027-01-01, hoặc khi đưa bài ra khỏi chương trình |
| Gỡ mười sáu phân loại "50cm" ở bốn bài ([`SKU.md`](SKU.md) mục 5) | Bài đã đăng ký "Giảm giá sâu" ngày 2027-01-10, Shopee khóa việc gỡ. Cũng cần chủ shop xác nhận riêng | Sau 2027-01-10, hoặc khi rút khỏi chương trình |
| ~~Mức cộng của từng danh mục~~ | Đã điền ngày 2026-12-27 theo chênh lệch với giá đang bán: Bông Tai 25 %, Dây Chuyền & Mặt Dây 99,9 %, Ngọc Trai 53,9 %, Nhẫn 66,6 %. Đặt lại khi chuyển sang giá gốc, xem mục 11 | |

**0.45.1: sửa những chỗ lộ ra khi chạy thật**

| Chỗ hỏng | Đã sửa |
|---|---|
| `add_model` gọi ngay sau `update_tier_variation` bị báo sai vị trí, vì Shopee chưa kịp thấy lựa chọn mới | Chờ tới khi Shopee trả đúng danh sách lựa chọn, gặp đúng lỗi này thì thử lại, tối đa ba lần |
| Shopee nhận lựa chọn mới rồi từ chối phân loại, bài còn lựa chọn trống | Tự bỏ các lựa chọn vừa tạo, báo bài đã trở lại như cũ |
| Không báo trước khuyến mãi | Hỏi `get_item_promotion` khi mở trang, ghi tên chương trình, ngày, việc bị khóa. Chỉ nhắc, không chặn |
| Gỡ lựa chọn trống thì bảng xem trước rỗng | Có dòng riêng, thông báo đếm riêng |
| Ghi "bằng giá website" khi giá lấy từ giá gốc | Ghi rõ giá gốc và số tiền |

## 11. Giá từ giá gốc website, 2026-12-27 (0.46.0)

Người làm: Claude Code, nhánh `feat/0.46.0-gia-goc-website`, PR #82. Chủ shop duyệt phát hành ngày 2026-12-27, bốn mức cộng đặt về 0 %.

**Quyết định của chủ shop, 2026-12-27**

| Việc | Quyết định |
|---|---|
| Giá đưa lên Shopee | Tính từ giá gốc của website, cộng phần trăm theo phí sàn từng danh mục |
| Phân loại "Dây" bán riêng (`-D`) ở các bài mặt dây | Không bán trên Shopee |
| Bản nháp số 2 (bông tai 4 cánh hoa, soạn thử ngày 2026-12-17) | Chủ shop đã xóa |

**Vì sao đổi**

Ngày 2026-12-27, 190 phân loại bán ở hai sàn. 173 phân loại trên Shopee bán đúng bằng giá gốc website, hoặc giá gốc mặt dây cộng 399.000 đ. Phần chênh so với giá đang bán là do website giảm giá, mỗi món giảm một kiểu, nên không có mức cộng nào đúng cho cả danh mục.

**Cách làm**

- `PriceRule::start()`: giá website mà quy tắc bắt đầu từ đó. `PriceCheck` theo đúng loại giá này: giá gốc so với giá gốc, giá đang bán so với giá khách trả.
- `PriceRule::percent()`: bỏ danh mục cha khi danh mục con đã có mức. Danh mục ngang nhau vẫn lấy mức cao nhất.
- `PriceRates` (hàm thuần): mức chênh ở giữa của từng danh mục, phần Shopee giữ lại, mức cộng đủ bù. Dưới 10 lượt bán thì không nói gì về phí.
- `Queries::received_by_item()`: tiền nhận về của từng bài, đơn nhiều món thì chia theo giá. Chỉ tính đơn đã hoàn thành.
- `CatalogPage::spare()`: bản nháp tạo mới mà hai sàn đã ghép đủ.
- Không đổi mặc định và không đổi mức đã lưu: người quản trị tự chọn loại giá và mức cộng.

**Đã làm trên website thật ngày 2026-12-27**

Đánh dấu "Không bán trên Shopee" cho 12 phân loại `-D` của #1530–#1538, #1547, #1548, #1555. Thiếu phân loại từ 12 dòng còn 7, đều đang chờ khuyến mãi (mục 10).

**Khi phát hành** (đã làm xong trên website ngày 2026-12-27: đang dùng giá gốc, bốn mức cộng 0 %)

1. Cập nhật website.
2. **Shopee Sync → Ghép 2 sàn → tab Tiêu chuẩn và kiểm tra**: chọn **Giá gốc trên web** và đặt lại bốn mức cộng trong cùng một lần lưu. Để nguyên mức cũ thì giá món mới tăng gần gấp đôi.
