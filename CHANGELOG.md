# Changelog

Định dạng theo [Keep a Changelog](https://keepachangelog.com/vi/1.1.0/). Phiên bản theo [SemVer](https://semver.org/lang/vi/).

## [Unreleased]

## [0.9.0] – beta

### Added

- Kết nối một shop Shopee qua OAuth (state một lần, gắn với phiên đăng nhập). Partner Key và token được mã hóa AES-256-GCM. Token được làm mới dưới khóa để không làm hỏng refresh token dùng một lần.
- Tự nhập cấu hình đã lưu của snippet cũ "Opalina Shopee Reports". Khi snippet còn bật, đồng bộ tự dừng.
- Đồng bộ nền bằng Action Scheduler:
  - đơn hàng (cập nhật theo chu kỳ, cộng tải lịch sử ngược tới giới hạn Shopee còn trả dữ liệu);
  - doanh thu và phí từng đơn (escrow);
  - sản phẩm và biến thể (cập nhật theo chu kỳ, cộng quét toàn bộ hằng ngày);
  - trả hàng / hoàn tiền;
  - thông tin shop và hạn ủy quyền.
- Endpoint nhận push của Shopee có kiểm tra chữ ký, gồm: trạng thái đơn, mã vận đơn, hủy ủy quyền, sắp hết hạn ủy quyền.
- Trang quản trị:
  - Tổng quan: KPI, biểu đồ doanh số theo ngày, trạng thái, sản phẩm bán chạy;
  - Đơn hàng và chi tiết đơn;
  - Sản phẩm, khớp SKU với WooCommerce (so sánh tồn kho và số bán giữa hai kênh);
  - Tài chính, Trả hàng, Đồng bộ (kèm nhật ký), Cài đặt.
- Xuất CSV (UTF-8 BOM) cho đơn hàng, dòng hàng, tài chính, sản phẩm, trả hàng.
- REST API chỉ đọc `opalina-shopee/v1` (summary, orders, products, finance, returns).
- WP-CLI `wp opalina-shopee` với các lệnh status, sync, backfill, refresh-order.
- Phân quyền riêng cho xem báo cáo và xem thông tin người mua. Tùy chọn tự xóa thông tin người mua sau N tháng.
- Cảnh báo trong WP Admin và qua email: mất kết nối, sắp hết hạn ủy quyền, tác vụ lỗi liên tục.
- Tự cập nhật từ GitHub Releases, hỗ trợ cả repo private (token đặt trong `wp-config.php`).
- CI: lint PHP 7.4–8.4, PHPUnit, PHPCS (WordPress, PHPCompatibilityWP), PHPStan. Workflow tự tạo release khi đẩy tag.
