# Hướng dẫn cài đặt và kiểm thử – Opalina Shopee Sync

Tài liệu này dành cho người quản trị website opalina.vn. Làm lần lượt từ trên xuống. Nên chạy thử trên **staging** trước, rồi mới cài lên site thật.

## 1. Chuẩn bị

- WordPress ≥ 6.5, WooCommerce ≥ 8.0 đang bật, PHP ≥ 7.4 có OpenSSL.
- Sao lưu CSDL trước khi cài.
- Đồng bộ chạy nền bằng Action Scheduler (đi kèm WooCommerce), vốn dựa vào WP-Cron. Site ít truy cập thì nên đặt cron thật trên hosting, 5 phút một lần:

  ```bash
  */5 * * * * wget -q -O - "https://opalina.vn/wp-cron.php?doing_wp_cron" >/dev/null 2>&1
  # hoặc nếu có WP-CLI:
  */5 * * * * cd /đường/dẫn/website && wp action-scheduler run --quiet
  ```

## 2. Khai báo trong Shopee Open Platform Console

Đăng nhập [open.shopee.com](https://open.shopee.com), mở App đã được duyệt.

| Mục | Giá trị |
|---|---|
| Redirect URL Domain (Live) | `https://opalina.vn` |
| Quyền API | Shop, Product, Order, Payment, Returns (chỉ cần quyền đọc) |
| Push Mechanism → Callback URL (tùy chọn) | `https://opalina.vn/wp-json/opalina-shopee/v1/push` |
| Push cần bật | Order Status Push, Order TrackingNo Push, Shop Deauthorization Push, Open API Authorization Expiry Push |

Trang **Shopee Sync → Cài đặt** trong WP Admin hiển thị đúng các URL này cho site đang dùng, nên chép từ đó cho chắc.

Push chỉ giúp đơn hàng cập nhật nhanh hơn. Không bật push thì plugin vẫn lấy đủ dữ liệu theo chu kỳ.

Để thử với **Sandbox**: tạo shop thử trong Console (mục Sandbox / Test Account) và khai báo Redirect URL Domain cho môi trường test (staging hoặc chính opalina.vn).

## 3. Cài plugin

1. **Tắt snippet cũ "Opalina Shopee Reports"** (trong Code Snippets hoặc `functions.php`). Nếu hai bên cùng chạy, cả hai sẽ cùng làm mới token Shopee và shop sẽ mất kết nối. Khi còn thấy snippet cũ, plugin tự dừng đồng bộ và hiện cảnh báo đỏ.
2. Tải `opalina-shopee-sync.zip` từ trang Releases của repo, rồi vào **Plugins → Add New → Upload Plugin → Activate**.
3. Khi kích hoạt, plugin tạo bảng dữ liệu riêng (`wp_opl_shopee_*`). Nếu snippet cũ đã lưu Partner ID/Key và token, plugin tự nhập lại, nên có thể không cần kết nối lại shop.

## 4. Nhập Partner ID / Partner Key

Vào **Shopee Sync → Cài đặt**. Mỗi môi trường (Sandbox, Live) có một khung riêng:

1. Nhập **Partner ID** và **Partner Key** của App rồi bấm **Lưu thông tin ứng dụng**.
2. Partner Key được mã hóa AES-256-GCM trước khi lưu vào CSDL, và không bao giờ hiển thị lại. **Không gửi Partner Key qua email hay chat.**

Có thể khai báo trong `wp-config.php` thay cho nhập tay (khi đó ô nhập sẽ bị khóa):

```php
define( 'OPL_SHOPEE_LIVE_PARTNER_ID', 1234567 );
define( 'OPL_SHOPEE_LIVE_PARTNER_KEY', '...' );
// SANDBOX thay cho LIVE với môi trường thử.

// Tùy chọn: khóa mã hóa riêng, để đổi salt của WordPress không làm mất cấu hình.
// Nếu thêm sau khi đã lưu cấu hình thì phải nhập lại Partner Key và kết nối lại shop.
define( 'OPL_SHOPEE_ENCRYPTION_KEY', 'một-chuỗi-ngẫu-nhiên-dài-ít-nhất-32-ký-tự' );
```

## 5. Kết nối shop

1. Bấm **Kết nối shop qua Shopee** trong khung môi trường muốn dùng.
2. Đăng nhập Shopee bằng tài khoản **shop** (không phải tài khoản chính/main account), chọn shop và đồng ý.
3. Shopee chuyển về trang Cài đặt, báo "Đã kết nối shop …". Môi trường vừa kết nối trở thành môi trường đồng bộ.

Shopee cho mỗi lần ủy quyền tối đa 365 ngày. Plugin gửi email nhắc trước 14 ngày; khi đó chỉ cần bấm **Kết nối lại / gia hạn**.

## 6. Đồng bộ lần đầu

Ngay sau khi kết nối, các tác vụ sau chạy nền:

| Tác vụ | Chu kỳ mặc định |
|---|---|
| Đơn hàng mới / thay đổi | 15 phút |
| Doanh thu & phí (escrow) | 60 phút, và ngay sau mỗi lượt đơn hàng |
| Sản phẩm thay đổi | 60 phút |
| Quét toàn bộ sản phẩm | 1 ngày |
| Trả hàng / hoàn tiền | 60 phút |
| Thông tin shop, hạn ủy quyền | 12 giờ |
| Lịch sử đơn hàng và trả hàng | Chạy nối tiếp tới khi xong |

Lịch sử được quét ngược từng khoảng 15 ngày (giới hạn của Shopee) cho tới khi Shopee không trả dữ liệu nữa. Tiến độ xem ở **Shopee Sync → Đồng bộ**. Shop nhiều đơn có thể mất vài giờ.

Có WP-CLI thì có thể chạy nhanh hơn:

```bash
wp opalina-shopee status
wp opalina-shopee backfill orders --max-minutes=120
wp opalina-shopee backfill returns
wp opalina-shopee sync products-full
wp opalina-shopee sync escrow
wp opalina-shopee refresh-order 240101ABCDEF12
```

## 7. Chuyển từ Sandbox sang Live

1. Nhập Partner ID/Key của Live (nếu khác Sandbox) và bấm **Kết nối shop qua Shopee** trong khung Live.
2. Dữ liệu Sandbox vẫn nằm trong CSDL (theo shop_id riêng); báo cáo tự chuyển sang shop Live. Muốn dọn sạch thì dùng **Xóa dữ liệu đã đồng bộ** ở cuối trang Cài đặt, rồi để plugin tải lại.

## 8. Phân quyền

| Quyền | Mặc định có | Cho phép |
|---|---|---|
| `opl_shopee_view_reports` | Administrator, Shop manager | Xem báo cáo, danh sách, xuất CSV, gọi REST API |
| `opl_shopee_view_buyer` | Administrator, Shop manager | Xem tên đăng nhập, tên, SĐT, địa chỉ người nhận, lời nhắn |
| `manage_options` | Administrator | Cài đặt, kết nối, chạy đồng bộ, xem nhật ký |

Gỡ `opl_shopee_view_buyer` khỏi một vai trò (ví dụ bằng plugin quản lý vai trò) thì người đó vẫn xem số liệu nhưng không thấy thông tin cá nhân. Shopee đã che bớt một phần tên, SĐT và địa chỉ người nhận với ứng dụng bên ngoài.

Mục **Lưu thông tin người mua (tháng)** trong Cài đặt: đặt số tháng để tự xóa thông tin cá nhân của đơn cũ. Số liệu bán hàng vẫn giữ nguyên.

## 9. REST API (Google Sheets, Looker Studio, …)

Tạo Application Password cho một tài khoản có quyền `opl_shopee_view_reports` (Users → Profile → Application Passwords), rồi gọi:

```bash
curl -u "ten-dang-nhap:xxxx xxxx xxxx xxxx" \
  "https://opalina.vn/wp-json/opalina-shopee/v1/summary?from=2026-01-01&to=2026-01-31"
```

| Endpoint | Nội dung |
|---|---|
| `GET /opalina-shopee/v1/summary` | KPI, doanh số theo ngày, theo trạng thái, bán chạy |
| `GET /opalina-shopee/v1/orders` | Danh sách đơn (`status`, `search`, `page`, `per_page` ≤ 500) |
| `GET /opalina-shopee/v1/orders/<order_sn>` | Chi tiết đơn, dòng hàng, escrow, trả hàng |
| `GET /opalina-shopee/v1/products` | Biến thể Shopee kèm sản phẩm Woo khớp SKU (`match=matched|unmatched|nosku`) |
| `GET /opalina-shopee/v1/finance` | Doanh thu/phí từng đơn và tổng theo khoản |
| `GET /opalina-shopee/v1/returns` | Trả hàng / hoàn tiền |

Tiền trả về theo đơn vị VND (không nhân 100). Thời gian là Unix timestamp. Các trường thông tin người mua chỉ có khi tài khoản có quyền `opl_shopee_view_buyer`.

## 10. Cập nhật plugin

Plugin tự kiểm tra bản mới trên GitHub Releases. Vì repo để private, cần thêm vào `wp-config.php` một fine-grained token chỉ có quyền **Contents: Read-only** cho repo `tnfsmith/opalina-shopee`:

```php
define( 'OPL_SHOPEE_GITHUB_TOKEN', 'github_pat_...' );
```

Sau đó bản cập nhật hiện ở **Dashboard → Updates** như plugin bình thường.

## 11. Checklist kiểm thử (Sandbox → Live)

- [ ] Snippet cũ đã tắt, không còn cảnh báo đỏ.
- [ ] Lưu Partner ID/Key Sandbox thành công; ô Partner Key trống sau khi lưu.
- [ ] Kết nối shop Sandbox thành công; trang Cài đặt hiện Shop ID, tên shop, hạn ủy quyền.
- [ ] **Đồng bộ → Thông tin shop → Chạy ngay** báo "đã chạy xong".
- [ ] **Quét toàn bộ sản phẩm** xong; trang Sản phẩm hiện đúng số sản phẩm/biến thể, giá, tồn kho so với Seller Centre.
- [ ] Tạo đơn thử trên shop Sandbox; trong ≤ 15 phút (hoặc sau **Đơn hàng → Chạy ngay**) đơn xuất hiện với đúng trạng thái và dòng hàng.
- [ ] Sau khi đơn được thanh toán, trang chi tiết đơn có mục "Doanh thu & phí".
- [ ] Lịch sử đơn hàng chạy tới "Hoàn tất"; số đơn khớp với Seller Centre trong cùng khoảng ngày.
- [ ] Đổi trạng thái đơn trên Shopee; nếu đã bật push thì "Push gần nhất" trên trang Đồng bộ được cập nhật.
- [ ] Xuất CSV đơn hàng mở được bằng Excel, tiếng Việt hiển thị đúng.
- [ ] Tài khoản Shop manager xem được báo cáo; gỡ quyền `opl_shopee_view_buyer` thì không còn thấy SĐT/địa chỉ.
- [ ] Gọi REST API `/summary` bằng Application Password trả JSON.
- [ ] Khớp SKU: sản phẩm Woo có cùng SKU hiện ở cột "Sản phẩm Woo".
- [ ] Lặp lại với **Live**, đối chiếu doanh số 1 tháng với báo cáo của Seller Centre.

## 12. Xử lý sự cố

| Hiện tượng | Cách xử lý |
|---|---|
| "Snippet cũ … vẫn đang bật" | Tắt snippet `OPL_Shopee_Reports` rồi tải lại trang. |
| "Kết nối Shopee đang lỗi: Làm mới token thất bại" | Token đã bị thu hồi hoặc hết hạn. Bấm **Kết nối lại / gia hạn**. |
| "Không giải mã được cấu hình" | Salt trong `wp-config.php` đã đổi. Nhập lại Partner Key và kết nối lại shop; nên đặt `OPL_SHOPEE_ENCRYPTION_KEY`. |
| Tác vụ đứng yên, "Lần tới" đã qua lâu | WP-Cron không chạy. Đặt cron thật (mục 1), kiểm tra **WooCommerce → Status → Scheduled Actions** nhóm `opalina-shopee`. |
| Báo lỗi `error_permission` / `error_auth` cho một nhóm API | App chưa được cấp quyền API đó trong Console. Bổ sung quyền rồi kết nối lại shop. |
| Doanh thu thiếu ở đơn mới | Escrow chỉ có sau khi đơn được thanh toán; plugin tự lấy lại. Có thể chạy **Doanh thu & phí → Chạy ngay**. |

Chi tiết lỗi nằm ở **Shopee Sync → Đồng bộ → Nhật ký**. Nhật ký không bao giờ chứa token hay Partner Key.

## 13. Gỡ plugin

Gỡ plugin mặc định **giữ** dữ liệu và cấu hình. Muốn xóa sạch thì trước khi gỡ, bật **Khi xóa plugin: Xóa toàn bộ bảng dữ liệu và cấu hình** trong Cài đặt.
