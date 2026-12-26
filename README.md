# Opalina Shopee Sync

Plugin WordPress/WooCommerce đồng bộ toàn bộ dữ liệu của một gian hàng Shopee về website `opalina.vn` để truy xuất số liệu và báo cáo, và (tùy chọn) đưa tồn kho WooCommerce lên Shopee.

- Sản phẩm và biến thể (giá, tồn kho, lượt bán, đánh giá)
- Đơn hàng và dòng hàng, kèm thông tin người mua/người nhận
- Tài chính từng đơn (escrow: tiền thực nhận, phí sàn, phí vận chuyển, voucher)
- Trả hàng/hoàn tiền
- Báo cáo trong WP Admin, xuất CSV, REST API cho Google Sheets/Looker Studio, WP-CLI
- Menu **Báo cáo**: báo cáo tổng hợp theo ngày và sổ kế toán hằng ngày (xuất hóa đơn, hủy đơn, giao thất bại, trả hàng) xuất Excel
- API chỉ đọc cho bot Telegram trên Cloudflare Workers: tự gửi file Excel kế toán mỗi sáng ([`docs/TELEGRAM-BOT.md`](docs/TELEGRAM-BOT.md))
- Khớp SKU với WooCommerce: so sánh tồn kho và doanh số giữa hai kênh
- **Quảng cáo Shopee** (mặc định tắt): chiến dịch, hiệu quả theo ngày và giờ, giá vốn và ROAS hòa vốn, sự kiện khuyến mãi; AI và Hermes agent (MCP) phân tích, đề xuất; người quản trị duyệt thì plugin ghi lên Dịch vụ Hiển thị rồi đọc lại để đối chiếu ([`docs/SETUP.md`](docs/SETUP.md), mục 19; kế hoạch: [`docs/PLAN-QUANG-CAO.md`](docs/PLAN-QUANG-CAO.md))
- **Đồng bộ tồn kho Woo → Shopee**, mặc định tắt, chọn từng SKU: đơn Shopee trừ tồn Woo, tồn Woo được ghi lên Shopee ([`docs/SETUP.md`](docs/SETUP.md), mục 16). SKU đặc thù có quy tắc tồn riêng, kể cả cho phép lệch
- **Ghép 2 sàn**: so sánh danh mục Shopee và Woo, tạo sản phẩm còn thiếu ở cả hai chiều từ bản nháp đã duyệt, làm SKU hai bên giống nhau; so và đồng bộ ảnh, bài đăng, video của sản phẩm có ở cả hai sàn (mục 17)
- **Trang trí ảnh**: ghép ảnh sản phẩm vào khung thương hiệu, xem trước rồi đổi hàng loạt trên Shopee và website; sáu mẫu có sẵn, kho ảnh sản phẩm đã tách nền, kho mẫu theo dịp, 22 bộ ảnh bìa gian hàng tải về một lần; bộ ảnh ghép sẵn cất trên Cloudflare R2, tùy chọn (mục 17.6)
- **AI** (tùy chọn): viết bài theo mẫu của website, theo quy định của Shopee, và chỉ ra chỗ lệch giữa hai bài. Dùng cổng kiểu OpenAI như 9Router (mục 18)

Với sản phẩm **đang bán** trên Shopee, plugin chỉ có thể sửa **số lượng tồn** (khi bật đồng bộ tồn kho), **SKU** (khi người dùng bấm ghép) và **ảnh, mô tả, tên, video** (khi người dùng xem trước rồi bấm; riêng ảnh trang trí đổi được nhiều sản phẩm một lần; khôi phục lại được). Plugin không sửa giá, đơn hàng hay giao hàng. Sản phẩm mới chỉ được tạo sau khi người dùng duyệt bản nháp, và luôn ở trạng thái ẩn (Shopee) hoặc nháp (Woo). Dữ liệu Shopee nằm trong bảng riêng, không tạo đơn WooCommerce.

## Yêu cầu

| Thành phần | Phiên bản |
|---|---|
| WordPress | ≥ 6.5 |
| WooCommerce | ≥ 8.0 (cung cấp Action Scheduler) |
| PHP | ≥ 7.4 (khuyến nghị 8.1+), có OpenSSL |
| MySQL / MariaDB | ≥ 5.7 / ≥ 10.3 |
| Shopee Open Platform | App đã được duyệt, có quyền API Shop, Product, Order, Payment, Returns; tạo sản phẩm cần thêm Media Space, Logistics |

## Cài đặt nhanh

1. Tải `opalina-shopee-sync.zip` từ mục [Releases](../../releases), vào **Plugins → Add New → Upload Plugin**.
2. **Nếu đang dùng snippet cũ "Opalina Shopee Reports", hãy tắt nó trước.** Plugin tự nhập cấu hình đã lưu của snippet nên không cần kết nối lại shop.
3. Vào **Shopee Sync → Cài đặt**, nhập Partner ID/Partner Key, bấm **Kết nối shop qua Shopee**.
4. Backfill chạy nền. Theo dõi tiến độ ở **Shopee Sync → Đồng bộ**.

Hướng dẫn đầy đủ và checklist kiểm thử: [`docs/SETUP.md`](docs/SETUP.md). Kế hoạch và kiến trúc: [`docs/PLAN.md`](docs/PLAN.md). Agent làm việc trong repo đọc [`AGENTS.md`](AGENTS.md) trước.

## Phát triển

```bash
composer install
composer test      # PHPUnit
composer phpcs     # WordPress Coding Standards + PHPCompatibilityWP
composer phpstan   # Phân tích tĩnh
```

Quy trình làm việc:

- Làm trên nhánh `feature/*`, mở PR vào `main`. CI phải xanh.
- Phát hành: tăng phiên bản ở `opalina-shopee-sync.php` (header `Version` và hằng `OPL_SHOPEE_VERSION`), ghi `CHANGELOG.md`, rồi gộp PR vào `main`. CI đạt thì GitHub Actions tự tạo tag, build zip và tạo Release. Muốn gộp mà chưa phát hành thì ghi tiêu đề `## [X.Y.Z] – chờ phát hành`; đổi tiêu đề là phát hành.
- Site đã cài plugin tự thấy bản cập nhật trong WP Admin. Vì repo private, cần thêm vào `wp-config.php`:

  ```php
  define( 'OPL_SHOPEE_GITHUB_TOKEN', 'github_pat_...' ); // fine-grained token, chỉ Contents: Read cho repo này
  ```

## Giấy phép

GPL-2.0-or-later. Xem [LICENSE](LICENSE).
