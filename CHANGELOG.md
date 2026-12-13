# Changelog

Định dạng theo [Keep a Changelog](https://keepachangelog.com/vi/1.1.0/). Phiên bản theo [SemVer](https://semver.org/lang/vi/).

## [Unreleased]

### Fixed

- Workflow Release: bước kiểm tra phiên bản đọc nhầm dòng `if ( defined( 'OPL_SHOPEE_VERSION' ) )` nên tag nào cũng bị từ chối. Release v0.10.0 được tạo tay từ đúng tag, với cùng file zip.

### Docs

- `docs/SETUP.md`: mục 2.5 về quyền PII người mua và IP Whitelist (IP nào cần khai, cách kiểm tra, lấy lại đơn đã bị che), cùng các mục liên quan trong form Go-Live, chuyển sang Live, checklist và xử lý sự cố; ghi rõ cập nhật chỉ hiện khi có Release mới.

## [0.10.0] – beta

### Added

- Menu **Báo cáo** với hai thẻ:
  - Tổng hợp: đơn mới, hủy trước giao, giao thất bại, trả hàng/hoàn tiền theo từng ngày, xuất Excel;
  - Kế toán – hóa đơn hằng ngày: danh sách đơn cần xuất hóa đơn (từng dòng hàng), đơn cần hủy hóa đơn (hủy, giao thất bại) và trả hàng cần hủy/điều chỉnh hóa đơn, kèm ngày đã xuất HĐ trước đó.
- Sổ kế toán tự chốt từng ngày (tác vụ 30 phút một lần) khi đơn hàng và trả hàng đã đồng bộ qua hết ngày; ngày đã chốt không thay đổi. Mỗi đơn chỉ vào danh sách xuất hóa đơn một lần. Ngày bắt đầu sổ riêng theo shop.
- Xuất Excel (.xlsx) không cần thư viện ngoài: nhiều trang, định dạng tiền và ngày giờ Việt Nam, dòng tiêu đề cố định, bộ lọc.
- API chỉ đọc cho bot `opalina-shopee/v1/bot/*` (status, accounting, accounting/file, accounting/days, summary, summary/file) với khóa API riêng: lưu dạng băm, thu hồi được, giới hạn số lần sai khóa theo IP. Tùy chọn kèm thông tin người mua trong file gửi qua bot (mặc định tắt).
- Mã mẫu bot Telegram trên Cloudflare Workers (`docs/telegram-worker.js`) và hướng dẫn `docs/TELEGRAM-BOT.md`.

### Changed

- Cấu trúc CSDL phiên bản 2: thêm bảng `opl_shopee_ledger` và `opl_shopee_closings`. **Xóa dữ liệu đã đồng bộ** không xóa sổ kế toán.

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
