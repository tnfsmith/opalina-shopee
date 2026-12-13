# Kế hoạch phát triển — Opalina Shopee Sync

Cập nhật: 2026-12-12 · Trạng thái: **đã duyệt, đang triển khai**

## 1. Mục tiêu

Đưa toàn bộ dữ liệu của **một gian hàng Shopee** về website `opalina.vn` (WordPress + WooCommerce) để truy xuất số liệu và báo cáo. Plugin **chỉ đọc**: không bao giờ sửa giá, tồn kho, đơn hàng hay giao hàng trên Shopee.

Plugin phát triển từ snippet `Opalina Shopee Reports` 0.1.0. Snippet đó chỉ đọc khi bấm nút và giữ dữ liệu trong cache 10 phút. Plugin mới thay snippet bằng cơ chế đồng bộ nền, lưu dữ liệu lâu dài vào DB.

## 2. Quyết định đã chốt

| # | Vấn đề | Quyết định |
|---|---|---|
| 1 | Nơi lưu dữ liệu | Bảng riêng `wp_opl_shopee_*`. **Không** tạo đơn hay sản phẩm Woo. Liên kết với Woo qua SKU. |
| 2 | Thông tin người mua | **Lưu** đúng như Shopee trả về: username, user id, tên/SĐT/địa chỉ người nhận (Shopee có thể che một phần), lời nhắn, ghi chú. Chỉ người có quyền `opl_shopee_view_buyer` mới xem được. Có tùy chọn tự xóa sau N tháng. |
| 3 | Phạm vi | Chỉ đọc. Ghi ngược (tồn kho Woo → Shopee) để phase sau. |
| 4 | Backfill | Lấy **tối đa** những gì API Shopee còn trả: quét lùi từng cửa sổ 15 ngày, xuống tới mốc 2015-01-01 (Shopee ra đời 2015), dừng sớm khi Shopee từ chối liên tiếp các cửa sổ cũ. |
| 5 | Tên plugin | **Opalina Shopee Sync**, slug `opalina-shopee-sync`. |
| 6 | Mã nguồn | Repo private `tnfsmith/opalina-shopee`. |

## 3. Giới hạn API Shopee (đã đối chiếu tài liệu Open Platform 07–11/2026)

- `access_token` hết hạn sau 4 giờ. `refresh_token` hiệu lực 30 ngày và chỉ dùng được 1 lần. Refresh token cũ vẫn dùng được thêm 4 giờ, nên nếu lỡ mất token mới vẫn khôi phục được. Ủy quyền shop tối đa 365 ngày.
- Link ủy quyền mới `open.shopee.com/auth` hỗ trợ `state` chống CSRF.
- `get_order_list`: mỗi lần tối đa 15 ngày, `page_size` ≤ 100, phân trang bằng cursor. `get_order_detail`: ≤ 50 đơn/lần.
- `get_item_list`: `page_size` ≤ 100, phân trang bằng offset. `get_item_base_info` và `get_item_extra_info`: ≤ 50 sản phẩm/lần. `get_model_list`: 1 sản phẩm/lần.
- `get_escrow_detail_batch` (POST): ≤ 50 đơn/lần, Shopee khuyến nghị 1–20.
- `get_return_list`: phân trang `page_no`, ≤ 100/trang, mỗi lần tối đa 15 ngày.
- Push: header `Authorization` = hex(HMAC-SHA256(`url|raw_body`, partner_key)). Shopee gửi lại sau 300 giây, 1800 giây và 10800 giây nếu không nhận được phản hồi; cùng một tin có thể đến nhiều lần.
- Shopee không công bố giới hạn lùi về quá khứ của dữ liệu đơn hàng.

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
  Reports/   Queries (truy vấn tổng hợp, dùng chung cho Admin, REST và CSV)
  Admin/     Admin, Pages (Tổng quan, Đơn hàng, Sản phẩm, Tài chính, Trả hàng, Đồng bộ, Cài đặt), ListTables, Csv
  Rest/      DataController (API chỉ đọc cho BI)
  Cli/       Command (WP-CLI)
  Updater/   GitHubUpdater (tự cập nhật từ GitHub Releases)
assets/  admin.css, admin.js (biểu đồ SVG tự viết, không dùng CDN)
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
- **Đồng bộ**: trạng thái và tiến độ backfill, hàng đợi, nhật ký, nút đồng bộ ngay hoặc chạy lại backfill.
- **Cài đặt**: Partner ID/Key cho Sandbox và Live, kết nối/ngắt, môi trường đang dùng, chu kỳ, email cảnh báo, hạn lưu dữ liệu, tạm dừng, xóa dữ liệu.
- Mọi danh sách xuất được CSV (UTF-8 có BOM, mở thẳng bằng Excel).
- Quyền: `opl_shopee_view_reports` (Admin, Shop Manager), `opl_shopee_view_buyer` (Admin, Shop Manager). Cấu hình chỉ dành cho `manage_options`.

### 4.4 Lấy số liệu ra ngoài

- REST API chỉ đọc `/wp-json/opalina-shopee/v1/{summary,orders,orders/<sn>,order-items,products,finance,returns}`, xác thực bằng Application Passwords.
- WP-CLI: `wp opalina-shopee status|sync|backfill|refresh-order`.

### 4.5 Bảo mật

- Partner Key và token được mã hóa AES-256-GCM. Có thể khai báo khóa bằng hằng số trong `wp-config.php`.
- OAuth `state` ràng buộc phiên đăng nhập, dùng 1 lần, hết hạn sau 10 phút.
- Client chỉ gọi được các API đọc trong danh sách cho phép.
- Nonce và kiểm tra quyền cho mọi thao tác, escape toàn bộ output, SQL dùng prepared statement.
- Push được kiểm chữ ký bằng `hash_equals` và giới hạn kích thước body.
- Tự nhập cấu hình từ snippet cũ (`opl_sr_sandbox`, `opl_sr_live`). Khi snippet cũ còn chạy, plugin tạm dừng đồng bộ để hai bên không cùng làm mới token.

## 5. Quản lý trên GitHub

- `main` chứa code ổn định. Tính năng làm trên nhánh `feature/*` và gộp qua PR.
- CI (`.github/workflows/ci.yml`): lint PHP 7.4/8.0/8.1/8.2/8.3, PHPCS (WordPress + PHPCompatibilityWP), PHPStan, PHPUnit.
- Release (`.github/workflows/release.yml`): đẩy tag `vX.Y.Z` → build `opalina-shopee-sync.zip` → đính kèm vào GitHub Release.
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
| M7 | Anh kiểm thử Sandbox → Live trên staging, sửa lỗi, phát hành 1.0.0 | ⏳ |

## 7. Kiểm thử

- Tự động: unit test (ký, mã hóa, tiền tệ, cửa sổ thời gian, mapper, xác thực push, phân loại lỗi API), lint, PHPCS, PHPStan, và smoke test kích hoạt plugin trên WordPress Playground có WooCommerce.
- Thủ công (cần tài khoản Shopee thật): làm theo checklist trong `docs/SETUP.md`. Thứ tự: Sandbox trên staging, rồi Live trên staging, rồi production.
