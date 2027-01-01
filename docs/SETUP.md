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

Đăng nhập [open.shopee.com](https://open.shopee.com) và mở App. App mới tạo ở trạng thái **Developing** và chỉ có Partner ID/Key **Test** (Sandbox). Partner ID/Key **Live** chỉ được cấp sau khi Shopee duyệt Go-Live.

Thứ tự đúng:

1. Thử với Sandbox trên website (mục 3–6, dùng Partner ID/Key Test).
2. Chụp màn hình plugin đã có dữ liệu Sandbox.
3. Gửi form Go-Live (mục 2.2).
4. Khi được duyệt: nhập Partner ID/Key Live và kết nối shop thật (mục 7).

Trang **Shopee Sync → Cài đặt** trong WP Admin hiển thị đúng các URL dưới đây cho site đang dùng. Nên chép từ đó cho chắc.

### 2.1. Thông tin App

| Mục | Giá trị |
|---|---|
| App Category | Seller In House System |
| Test Redirect URL Domain | `https://opalina.vn` (hoặc domain staging nếu thử Sandbox trên staging) |
| Quyền API | Shop, Product, Order, Payment, Returns. Đưa sản phẩm lên Shopee (mục 17) cần thêm Media Space (tải ảnh) và Logistics (đọc danh sách đơn vị vận chuyển). |

Redirect URL Domain phải trùng **chính xác** với **Settings → General → WordPress Address (URL)** của site, kể cả `https` và có hay không có `www`. Shopee sẽ chuyển về `https://opalina.vn/wp-admin/admin-post.php?action=opl_shopee_callback`; nếu domain lệch, Shopee báo lỗi redirect khi kết nối shop.

### 2.2. Form Go-Live (Console → App → Go Live)

| Ô trong form | Điền |
|---|---|
| Live version of your business product's URL | `https://opalina.vn/wp-admin/admin.php?page=opl-shopee` |
| Test Username / Test Password (không bắt buộc) | Để trống. Nếu Shopee yêu cầu thì tạo tài khoản xem báo cáo tạm thời (xem bên dưới), duyệt xong thì xóa. |
| Brief Introduction (≤ 500 ký tự) | Đoạn tiếng Anh bên dưới (479 ký tự). |
| Your client user interface screenshot | Ảnh trang **Shopee Sync → Tổng quan** và **Đơn hàng** đã có dữ liệu Sandbox. |
| Test Redirect URL Domain | Giữ như mục 2.1. |
| Live Redirect URL Domain | `https://opalina.vn` (cùng quy tắc với mục 2.1). |
| Does this App require buyer PII access? | **Bật** nếu muốn lưu đủ tên, SĐT, địa chỉ người mua; khi đó phải khai IP máy chủ (mục 2.5). Không cần thì tắt. |
| IP Address Whitelist | Bắt buộc khi bật quyền PII ở trên: IP máy chủ website (mục 2.5). |

Brief Introduction:

```text
Opalina Shopee Sync is a private, in-house WordPress/WooCommerce plugin used only by Opalina's own Shopee shop on our website opalina.vn. It reads our shop info, products, orders, income, returns and ads performance into our own database for reports, updates the stock of selected SKUs, and lists our own products after staff approval. It never changes orders, shipping, ads, or prices of existing listings. Keys and tokens are stored encrypted, and only our staff can access it.
```

App của shop là loại Seller In House System, do Shopee tự điền và chủ shop toàn quyền quản lý. App đã duyệt thì **không cần sửa lại đoạn này** khi bật thêm tính năng (chủ shop xác nhận 2026-12-16).

**Quyền PII người mua.**

- Tắt: Shopee che tên, SĐT và địa chỉ người nhận. Doanh số, phí, sản phẩm và sổ kế toán vẫn đầy đủ. Không phải khai IP.
- Bật: Shopee trả dữ liệu người nhận đầy đủ, nhưng phải khai IP máy chủ và bật IP Whitelist (mục 2.5). Từ đó chỉ máy chủ đã khai mới gọi được Shopee API. Nếu Shopee hỏi lý do, dùng đoạn tiếng Anh ở mục 2.5.
- Plugin lưu đúng những gì Shopee trả về. Bật hay tắt thì quyền `opl_shopee_view_buyer` vẫn quyết định ai được xem.

**Ảnh chụp màn hình.** Không để lộ Partner Key, token, hay thông tin người mua thật trong ảnh. Trang Cài đặt không bao giờ hiện lại Partner Key, nên chụp được.

**Tài khoản cho người duyệt (chỉ khi Shopee yêu cầu).** Chạy WP-CLI trên server:

```bash
wp role create opl_shopee_reviewer "Shopee Reviewer" --clone=subscriber
wp cap add opl_shopee_reviewer view_admin_dashboard opl_shopee_view_reports
wp user create shopee-review review@opalina.vn --role=opl_shopee_reviewer --user_pass="mật-khẩu-mạnh"
# Duyệt xong:
wp user delete shopee-review --yes && wp role delete opl_shopee_reviewer
```

Tài khoản này xem được Tổng quan, Đơn hàng, Sản phẩm, Tài chính, Trả hàng. Nó không thấy thông tin người mua, Cài đặt hay Đồng bộ. Quyền `view_admin_dashboard` là để WooCommerce không chặn vào WP Admin.

### 2.3. Push Mechanism (tùy chọn, làm sau khi lên Live)

| Mục | Giá trị |
|---|---|
| Live Callback URL | `https://opalina.vn/wp-json/opalina-shopee/v1/push` |
| Push cần bật | Shop Deauthorization Push, Order Status Push, Order TrackingNo Push, Open API Authorization Expiry Push |

Sau khi lưu Callback URL, Console hiện **Live Push Partner Key**. Đây là khóa riêng Shopee dùng để ký tin push, khác Partner Key. Dán nó vào **Shopee Sync → Cài đặt → tab Kết nối Shopee → Push Partner Key** của môi trường Live (từ 0.20.1), hoặc khai báo `OPL_SHOPEE_LIVE_PUSH_KEY` trong `wp-config.php`. Thiếu khóa này thì Nhật ký báo "Bỏ qua push không có chữ ký hợp lệ".

Push chỉ giúp đơn hàng cập nhật nhanh hơn. Không bật push thì plugin vẫn lấy đủ dữ liệu theo chu kỳ. Nếu Console báo không gọi được Callback URL, kiểm tra tường lửa (Cloudflare, Wordfence, …) có chặn `POST /wp-json/` không.

### 2.4. Tài khoản Sandbox

Tạo shop thử ở **Console → Test Account-Sandbox**. Khi bấm kết nối trong khung Sandbox của plugin, đăng nhập bằng tài khoản shop thử này, không phải shop thật. Đơn thử tạo ở **Console → Test Order**.

### 2.5. Dữ liệu người mua và IP Whitelist

Mặc định Shopee **che** tên, SĐT, địa chỉ người nhận và thông tin xuất hóa đơn của người mua trong dữ liệu đơn hàng và trả hàng. Muốn plugin lưu đủ các thông tin này thì phải làm cả hai việc trong Console (form **Go Live**, hoặc **Edit** nếu app đã Live):

1. Bật **Does this App require buyer PII access?** (mục PII Necessity Declaration).
2. Ở mục **IP Address Whitelist**: nhập IP máy chủ website vào **APP IP Address Management** (mỗi dòng một IP), bật **Enable IP Address Whitelist**, rồi bấm **Submit**.

Khi đã bật, **chỉ những IP đã khai mới gọi được Shopee API**. Gọi từ IP khác, Shopee trả lỗi `Request Source IP (x.x.x.x) is undeclared`. Nhờ vậy, nếu Partner Key bị lộ, người khác cũng không dùng được từ máy của họ.

**IP cần khai** là IP *đi ra* của máy chủ hosting đang chạy WordPress opalina.vn:

- **Không** phải IP của Cloudflare. Nếu tên miền đi qua Cloudflare, Cloudflare chỉ nằm ở chiều khách truy cập vào website; plugin gọi Shopee thẳng từ máy chủ.
- Có SSH thì chạy trên máy chủ: `curl -4 -s https://api.ipify.org; echo`. Không có SSH thì hỏi nhà cung cấp hosting "IP outbound của máy chủ" và có mấy IP. Hosting chạy nhiều máy thì phải khai đủ tất cả (Shopee cho tối đa 1.000 IP).
- Máy chủ API của Shopee hiện chỉ có IPv4, nên chỉ cần khai IPv4.
- Cách kiểm tra chắc nhất: sau khi bật, vào **Shopee Sync → Đồng bộ → Thông tin shop → Chạy ngay**. Nếu báo lỗi `Request Source IP (…) is undeclared` thì IP trong ngoặc chính là IP thật của máy chủ; thêm IP đó vào danh sách.

**Lưu ý:**

- Đổi hosting, đổi máy chủ, hoặc hosting báo đổi IP: thêm IP mới vào whitelist **trước** khi chuyển. Nếu không, mọi tác vụ đồng bộ sẽ báo lỗi cho tới khi khai IP mới.
- Mọi công cụ khác dùng app này để gọi Shopee (Postman, script trên máy cá nhân…) cũng bị chặn nếu IP chưa khai. **Bot Telegram không bị ảnh hưởng**, vì bot chỉ gọi opalina.vn chứ không gọi Shopee.
- Đơn đã tải về lúc dữ liệu còn bị che sẽ giữ bản đã che cho tới khi được lấy lại. Đơn nào Shopee cập nhật thì plugin tự lấy lại đơn đó. Muốn lấy lại toàn bộ: vào **Đồng bộ**, ở mục lịch sử **Đơn hàng** và **Trả hàng** bấm **Quét lại từ đầu**. Có thể lấy lại một đơn bằng `wp opalina-shopee refresh-order <mã đơn>`.
- Dù đã bật, ở một số trạng thái đơn Shopee vẫn che thông tin theo chính sách của họ. Đó không phải lỗi plugin.
- Shopee chỉ đòi báo cáo kiểm thử xâm nhập (penetration test) với nhà phát triển loại đối tác bên thứ ba (ISV). Người bán tự làm app cho shop của mình thì không cần.

Nếu Shopee hỏi vì sao cần dữ liệu người mua:

```text
Opalina Shopee Sync is used only by our own Shopee shop. We need the recipient name, phone and address to issue VAT e-invoices for our orders, to cancel or adjust invoices for failed deliveries and returns, and to support our customers. Data is stored only on our own server, API calls come only from our whitelisted server IP, access is limited to authorized staff by role, keys and tokens are encrypted, and buyer data can be deleted automatically after a retention period we set.
```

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
| Chi tiết trả hàng (`get_return_detail`) | Ngay sau mỗi lượt trả hàng, cho yêu cầu mới hoặc vừa thay đổi |
| Thông tin shop, hạn ủy quyền | 12 giờ |
| Danh sách combo khuyến mãi của shop | 1 ngày (cùng tác vụ Thông tin shop) |
| Lịch sử đơn hàng và trả hàng | Chạy nối tiếp tới khi xong |

Lịch sử được quét ngược từng khoảng 15 ngày (giới hạn của Shopee) cho tới khi Shopee không trả dữ liệu nữa. Tiến độ xem ở **Shopee Sync → Đồng bộ → Tải dữ liệu lịch sử**. Shop nhiều đơn có thể mất vài giờ.

Khoảng nào Shopee từ chối 3 lần thì được bỏ qua. Plugin ghi lại mốc cuối của khoảng mới nhất bị bỏ, vì từ mốc đó trở về trước có thể thiếu đơn. Sổ kế toán không cho lùi ngày bắt đầu sổ về trước mốc này. Khi 6 khoảng liền nhau bị từ chối, plugin dừng quét và ghi "Shopee không trả dữ liệu trước …". Muốn thử lại thì bấm **Quét lại từ đầu**; mốc cũ được xóa theo.

Trang **Đồng bộ** có hai phần. Phần trên là số sản phẩm của từng sàn, số đã khớp, và tình trạng từng loại dữ liệu, kèm nút **Cập nhật tất cả ngay**. Phần kỹ thuật bên dưới được gập lại: từng tác vụ nền (nút **Chạy ngay**), lịch sử, lấy lại số liệu thanh toán, dữ liệu đã có, nhật ký.

Từ 0.23.0, không cần vào trang Đồng bộ mới lấy được số mới: đầu các trang Tổng quan, Báo cáo, Đơn hàng, Sản phẩm, Ghép 2 sàn, Tồn kho, Quảng cáo, Tài chính, Trả hàng có thanh **Dữ liệu từ Shopee**. Thanh ghi dữ liệu của trang được cập nhật lúc nào và tình trạng (cùng cách ghi với trang Đồng bộ), kèm nút **Cập nhật ngay**. Nút chỉ lấy phần dữ liệu trang đó dùng (ví dụ Shopee Sync → Quảng cáo chỉ lấy quảng cáo, Shopee Sync → Tài chính lấy đơn hàng rồi tiền Shopee thanh toán), chạy tối đa khoảng 20 giây trong lúc chờ, phần còn lại chạy tiếp ở nền, rồi quay lại đúng trang, tab và bộ lọc đang xem. Bảng đầy đủ trang nào lấy dữ liệu nào nằm trong CHANGELOG mục 0.23.0. Chỉ quản trị viên thấy nút. Dữ liệu đang tắt (tồn kho, quảng cáo) thì thanh ghi "Đang tắt" và chỉ chỗ bật.

Có WP-CLI thì có thể chạy nhanh hơn:

```bash
wp opalina-shopee status
wp opalina-shopee backfill orders --max-minutes=120
wp opalina-shopee backfill returns
wp opalina-shopee sync products-full
wp opalina-shopee sync escrow
wp opalina-shopee sync return-details
wp opalina-shopee refresh-order 240101ABCDEF12
wp opalina-shopee requeue-escrow --from=2026-12-01 --to=2026-12-14
```

### 6.1. Phiếu in đơn hàng (từ 0.24.0)

Shopee không có API xuất hóa đơn VAT cho đơn ở Việt Nam (API hóa đơn chỉ có ở Philippines, Brazil, Indonesia). Hóa đơn điện tử vẫn xuất bằng phần mềm hóa đơn của shop. Thứ lấy về được là **phiếu gửi hàng** (PDF) của từng đơn.

1. Vào **Shopee Sync → Cài đặt → tab Đồng bộ và giới hạn**, đánh dấu **Phiếu in đơn hàng**, bấm Lưu.
2. Cứ 30 phút plugin lấy phiếu của các đơn đã bấm "Chuẩn bị hàng" trên Shopee, đặt trong 30 ngày gần nhất. Đơn chưa chuẩn bị hàng thì chờ, 20 phút sau hỏi lại.
3. Tải ở **Shopee Sync → Đơn hàng**, cột **Phiếu in** → **Tải PDF**. Thanh "Dữ liệu từ Shopee" ở đầu trang ghi lần lấy phiếu gần nhất; nút **Cập nhật ngay** lấy đơn mới rồi lấy phiếu.

Phiếu có tên, số điện thoại, địa chỉ người nhận: plugin mã hóa khi lưu, chỉ người có quyền xem thông tin người mua mới thấy cột và tải được, mỗi lần tải ghi vào nhật ký, phiếu tự xóa sau 30 ngày (kể cả khi đã tắt). Plugin chỉ in lại phiếu Shopee đã có, không đổi trạng thái đơn hay vận chuyển. Đơn Shopee không cho in (ví dụ đã giao xong) thì cột ghi "Chưa lấy được" kèm lý do; thử tối đa 5 lần.

## 7. Chuyển từ Sandbox sang Live

1. Sau khi Go-Live được duyệt, lấy **Live Partner ID** và **Live Partner Key** trong Console. Nhập vào khung **Live** rồi bấm **Lưu thông tin ứng dụng**.
2. Nếu đã bật quyền PII: kiểm tra IP Whitelist đã có IP máy chủ và đã bật (mục 2.5).
3. Bấm **Kết nối shop qua Shopee** trong khung Live, đăng nhập bằng tài khoản shop Opalina thật.
4. Khai báo Push (mục 2.3) nếu muốn.
5. Dữ liệu Sandbox vẫn nằm trong CSDL (theo shop_id riêng); báo cáo tự chuyển sang shop Live. Muốn dọn sạch thì dùng **Xóa dữ liệu đã đồng bộ** ở **Shopee Sync → Cài đặt → tab Cập nhật và dữ liệu**, rồi để plugin tải lại.
6. Sổ kế toán tính riêng theo từng shop: sổ của shop Live bắt đầu từ ngày kết nối Live (xem mục 10 nếu muốn đổi ngày bắt đầu).

## 8. Phân quyền

| Quyền | Mặc định có | Cho phép |
|---|---|---|
| `opl_shopee_view_reports` | Administrator, Shop manager | Xem báo cáo, danh sách, xuất CSV/Excel, gọi REST API |
| `opl_shopee_view_buyer` | Administrator, Shop manager | Xem tên đăng nhập, tên, SĐT, địa chỉ người nhận, lời nhắn |
| `manage_options` | Administrator | Cài đặt, kết nối, chạy đồng bộ, xem nhật ký |

Gỡ `opl_shopee_view_buyer` khỏi một vai trò (ví dụ bằng plugin quản lý vai trò) thì người đó vẫn xem số liệu nhưng không thấy thông tin cá nhân. Nếu app chưa bật quyền PII và IP Whitelist (mục 2.5), Shopee chỉ trả về tên, SĐT, địa chỉ đã bị che.

Mục **Lưu thông tin người mua (tháng)** ở **Shopee Sync → Cài đặt → tab Đồng bộ và giới hạn**: đặt số tháng để tự xóa thông tin cá nhân của đơn cũ. Số liệu bán hàng vẫn giữ nguyên.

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
| `GET /opalina-shopee/v1/products` | Biến thể Shopee kèm sản phẩm Woo khớp SKU (`match=matched\|unmatched\|nosku`) |
| `GET /opalina-shopee/v1/finance` | Doanh thu/phí từng đơn và tổng theo khoản |
| `GET /opalina-shopee/v1/returns` | Trả hàng / hoàn tiền |

Tiền trả về theo đơn vị VND (không nhân 100). Thời gian là Unix timestamp. Các trường thông tin người mua chỉ có khi tài khoản có quyền `opl_shopee_view_buyer`.

## 10. Báo cáo và sổ kế toán

Menu **Shopee Sync → Báo cáo** có hai thẻ.

**Tổng hợp**: chọn khoảng ngày, xem số đơn mới, hủy trước giao, giao thất bại, trả hàng/hoàn tiền và số còn lại theo từng ngày. Nút **Excel** tải file gồm các trang Tổng hợp, Theo ngày, Đơn mới, Hủy – Giao thất bại, Trả hàng – Hoàn tiền. Mỗi nghiệp vụ tính vào ngày phát sinh: đơn mới theo ngày đặt, hủy theo ngày hủy, hoàn tiền theo ngày Shopee chấp nhận.

**Kế toán – hóa đơn hằng ngày**: mỗi ngày một báo cáo để kế toán xuất hoặc hủy hóa đơn.

| Nghiệp vụ | Khi nào đơn vào danh sách | Kế toán làm gì |
|---|---|---|
| Xuất hóa đơn | Đơn đã mua (đã thanh toán hoặc COD, không đang hủy) và chưa từng nằm trong danh sách xuất HĐ ngày nào. Đơn đặt hôm trước nhưng thanh toán sau giờ chốt sẽ vào ngày kế tiếp. | Xuất HĐ theo từng dòng hàng: SKU, tên hàng, phân loại, SL, đơn giá bán, thành tiền. |
| Hủy đơn (trước khi giao) | Đơn đã xuất HĐ rồi chuyển sang Đã hủy, chưa giao cho đơn vị vận chuyển. | Hủy HĐ đã xuất (cột **Ngày đã xuất HĐ** cho biết HĐ của ngày nào). |
| Giao thất bại / hoàn về | Đơn đã xuất HĐ, đã giao cho đơn vị vận chuyển (hoặc Shopee ghi lý do Failed Delivery / Parcel is Lost) rồi bị hủy, tức người mua không nhận hàng. | Hủy HĐ đã xuất. |
| Trả hàng / hoàn tiền | Yêu cầu trả hàng được Shopee chấp nhận hoàn tiền (trạng thái ACCEPTED). | Trả đủ số lượng: hủy HĐ. Trả một phần: lập HĐ điều chỉnh giảm theo các dòng hàng trả. |

**Chốt sổ.** Sau 0 giờ, khi đơn hàng và trả hàng đã đồng bộ qua hết ngày hôm trước, tác vụ **Chốt sổ kế toán** (30 phút một lần) tự chốt ngày đó. Ngày đã chốt được lưu lại và không thay đổi nữa, nên file Excel tải lại bao nhiêu lần cũng giống nhau. Một đơn chỉ được đưa vào danh sách xuất HĐ một lần. Ngày chưa chốt vẫn xem được, nhưng số liệu và tên file ghi **tạm tính**. Nếu đồng bộ bị dừng, sổ đứng ở ngày cuối cùng đủ dữ liệu; khi đồng bộ chạy lại, plugin chốt bù lần lượt từng ngày. Người có quyền `manage_options` cũng có thể bấm **Chốt sổ đến ngày này**.

**Chờ giá escrow.** Giá trên hóa đơn lấy từ `get_escrow_detail`, giống báo cáo đơn hàng trên Seller Center. Đơn đã mua mà escrow chưa về thì sổ chờ, lý do ghi "Còn N đơn chờ dữ liệu escrow". Plugin thử lại liên tục, nhưng mỗi đơn chỉ tính tối đa 1 lượt mỗi giờ khi lỗi bền (thiếu quyền API, Shopee báo lỗi riêng cho đơn), và 1 lượt mỗi 6 giờ khi lỗi tạm thời (giới hạn tốc độ, mạng, Shopee bảo trì). Hết 5 lượt, tức khoảng 4 giờ lỗi bền hoặc khoảng 24 giờ lỗi tạm thời, sổ thôi chờ và chốt theo giá của `get_order_detail`, dòng combo có ghi chú. Lỗi token không tính lượt, vì khi đó đồng bộ đơn cũng dừng và sổ tự chờ.

**Trả hàng và escrow.** Yêu cầu trả hàng mới hoặc vừa thay đổi được lấy thêm `get_return_detail`: tiền hoàn theo từng dòng, combo (`activity`), trả một phần số lượng, tiền hoàn đã điều chỉnh, thương lượng, bồi thường. Plugin lưu chi tiết này không kèm thông tin liên hệ, địa chỉ lấy hàng, ảnh, video và lời nhắn của người mua. Khi yêu cầu trả hàng mới hoặc đổi trạng thái, escrow của đơn được lấy lại để có khoản hoàn (`seller_return_refund`, `prorated_*_offset_return_items`, `drc_adjustable_refund`). Một ngày sau khi hoàn tiền, plugin lấy escrow của đơn thêm một lần, vì Shopee có thể ghi khoản hoàn muộn.

**Lấy lại escrow cho những ngày cũ.** Lịch sử đơn hàng và trả hàng được tải ngược tới khi Shopee không trả nữa (mục 6), và mỗi đơn tải về đều được lấy escrow. Đơn mà Shopee từng không trả escrow (hết lượt thử) thì sổ dùng giá `get_order_detail`. Trước khi mở rộng sổ về những ngày cũ, vào **Đồng bộ → Lấy lại số liệu thanh toán (escrow) và chi tiết trả hàng**, chọn khoảng ngày rồi bấm **Xếp lại và lấy lại**:

- Mặc định chỉ lấy đơn chưa có escrow hoặc đã hết lượt thử, và yêu cầu trả hàng chưa có chi tiết mới. Tích **Lấy lại cả phần đã có** để lấy lại mọi đơn và yêu cầu đặt hoặc có thay đổi trong khoảng ngày.
- Mỗi đơn, mỗi yêu cầu được đủ 5 lượt thử mới. Ngày chưa chốt sẽ chờ các đơn này rồi mới chốt theo giá escrow. Ngày đã chốt không thay đổi.
- WP-CLI: `wp opalina-shopee requeue-escrow --from=YYYY-MM-DD --to=YYYY-MM-DD [--all] [--run]`.

**Ngày bắt đầu sổ.** Mặc định là ngày đầu tiên plugin mở sổ cho shop (với shop Live là ngày kết nối Live). Muốn sổ bắt đầu từ một ngày trước đó thì đổi trong mục **Cách tính và ngày bắt đầu sổ** ở cuối thẻ Kế toán, trước lần chốt đầu tiên (sau 0 giờ hôm sau). Đơn đặt trước ngày bắt đầu sổ mà sau đó bị hủy hoặc trả hàng vẫn được liệt kê, kèm ghi chú để kế toán kiểm tra HĐ cũ.

Sổ kế toán không bị xóa khi dùng **Xóa dữ liệu đã đồng bộ**. Sổ chỉ bị xóa khi gỡ plugin có bật xóa toàn bộ dữ liệu.

### 10.1. Bảng giá sản phẩm (từ 0.26.0)

Nút **Xuất bảng giá** ở **Shopee Sync → Tổng quan** và **Shopee Sync → Sản phẩm** tải file Excel mọi sản phẩm đang có trên Shopee. Đánh dấu ô **Nâng cao** để thêm hai trang Sản phẩm và Phân loại với mọi thông tin plugin lấy được từ Shopee. Số liệu là của lần đồng bộ sản phẩm gần nhất (giờ ghi ở đầu file): muốn số mới nhất thì bấm **Cập nhật ngay** trước. File không có giá vốn và thông tin người mua. Nếu chưa lấy được danh sách ngành hàng từ Shopee, cột Ngành hàng để trống, còn ID ngành hàng vẫn có.

## 11. Bot Telegram

Bot (chạy trên Cloudflare Workers) tự gửi file Excel kế toán mỗi sáng vào nhóm Telegram khi có phát sinh, và trả file theo lệnh `/baocao`, `/tonghop`. Bot dùng khóa API riêng tạo ở **Shopee Sync → Cài đặt → tab API cho bot**, chỉ đọc được các endpoint `/opalina-shopee/v1/bot/*`.

Hướng dẫn từng bước và mã Worker mẫu: [`TELEGRAM-BOT.md`](TELEGRAM-BOT.md), [`telegram-worker.js`](telegram-worker.js).

**Website đi qua Cloudflare.** Khi đó máy chủ thấy IP của Cloudflare thay vì IP của người gọi, nên bộ đếm sai khóa của API bot (20 lần trong 15 phút) bị dùng chung cho nhiều người. Từ 0.10.4, plugin lấy IP thật từ header `CF-Connecting-IP`, nhưng chỉ khi yêu cầu đến từ một dải IP của Cloudflare (header gửi từ nơi khác bị bỏ qua). Bot dùng khóa đúng không bao giờ bị chặn. Để cả website (Wordfence, WooCommerce, nhật ký máy chủ) thấy IP thật, nên cấu hình thêm ở máy chủ OpenLiteSpeed (CyberPanel):

1. Mở OpenLiteSpeed WebAdmin (cổng 7080) → **Server Configuration → General → Use Client IP in Header**: chọn **Trusted IP Only**. Không chọn **Yes**, vì khi đó ai cũng giả được IP bằng header.
2. **Server Configuration → Security → Access Control → Allowed List**: giữ `ALL`, thêm các dải IP ở https://www.cloudflare.com/ips/, mỗi dải có chữ `T` ở cuối, cách nhau bằng dấu phẩy, ví dụ `ALL, 173.245.48.0/20T, 103.21.244.0/22T, …`.
3. **Graceful Restart**.

Nếu Access Control đang có `deny ALL` thì hỏi người quản trị máy chủ trước: bật **Trusted IP Only** khi đó có thể làm khách bị lỗi 403.

## 12. Cập nhật plugin

Plugin tự kiểm tra bản mới trên GitHub Releases. Vì repo để private, cần thêm vào `wp-config.php` một fine-grained token chỉ có quyền **Contents: Read-only** cho repo `tnfsmith/opalina-shopee`:

```php
define( 'OPL_SHOPEE_GITHUB_TOKEN', 'github_pat_...' );
```

Tạo khóa ở GitHub: **Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token**; **Repository access**: Only select repositories → `opalina-shopee`; **Permissions → Contents**: Read-only. Khóa có hạn dùng (GitHub cho chọn lúc tạo), hết hạn thì phải tạo khóa mới và thay trong `wp-config.php`.

**Kiểm tra khóa**: **Shopee Sync → Cài đặt → tab Cập nhật và dữ liệu → Kiểm tra bản mới** (từ 0.14.0). Khóa sai, hết hạn hoặc thiếu quyền thì thẻ này ghi rõ lý do, và plugin gửi email cảnh báo. Từ 0.15.0, thẻ này chỉ đúng chỗ sai và ghi từng bước sửa.

**Báo "không đọc được kho mã"** nghĩa là khóa có thật nhưng không được phép xem kho riêng tư. Nguyên nhân thường gặp là **Repository access** còn để mặc định *Public repositories*. Cách sửa, không cần tạo khóa mới:

1. Đăng nhập GitHub bằng tài khoản `tnfsmith` (khóa của tài khoản khác không đọc được kho này), vào **Settings → Developer settings → Personal access tokens → Fine-grained tokens**, bấm vào tên khóa, bấm **Edit**.
2. **Repository access**: chọn **Only select repositories**, chọn `opalina-shopee`.
3. **Permissions → Repository permissions → Contents**: **Read-only**.
4. Bấm **Update**. Giá trị khóa không đổi nên không phải sửa `wp-config.php`.
5. Trong WP Admin bấm **Kiểm tra bản mới**.

**Cập nhật**: khi có bản mới, WordPress báo ở **Bảng tin → Cập nhật** và trang **Plugin** như plugin bình thường. Bấm **Cập nhật** một lần là WordPress tự tải và cài, không phải tải file về. Dữ liệu và cài đặt được giữ nguyên.

- Bản cập nhật chỉ hiện khi GitHub đã có **Release** với số phiên bản cao hơn bản đang cài. Từ 0.14.0, gộp phiên bản mới vào `main` là Release được tạo tự động sau vài phút, trừ khi tiêu đề phiên bản trong `CHANGELOG.md` ghi "chờ phát hành".
- WordPress tự kiểm tra hai lần mỗi ngày, nên thông báo có thể đến chậm vài giờ. Muốn thấy ngay, bấm **Kiểm tra bản mới** ở **Shopee Sync → Cài đặt → tab Cập nhật và dữ liệu**, hoặc **Bảng tin → Cập nhật → Kiểm tra lại** (từ 0.10.2). Với bản 0.10.1 trở về trước, nút này không bỏ qua bộ đệm: hoặc chờ, hoặc tải file `opalina-shopee-sync.zip` của Release rồi vào **Plugin → Cài mới → Tải plugin lên → Thay thế bản hiện tại**.

## 13. Checklist kiểm thử (Sandbox → Live)

- [ ] Snippet cũ đã tắt, không còn cảnh báo đỏ.
- [ ] Lưu Partner ID/Key Sandbox thành công; ô Partner Key trống sau khi lưu.
- [ ] Kết nối shop Sandbox thành công; trang Cài đặt hiện Shop ID, tên shop, hạn ủy quyền.
- [ ] **Đồng bộ → Từng tác vụ nền → Thông tin shop → Chạy ngay** báo "đã chạy xong".
- [ ] **Quét toàn bộ sản phẩm** xong; trang Sản phẩm hiện đúng số sản phẩm/biến thể, giá, tồn kho so với Seller Centre.
- [ ] Tạo đơn thử trên shop Sandbox; trong ≤ 15 phút (hoặc sau **Đơn hàng → Chạy ngay**) đơn xuất hiện với đúng trạng thái và dòng hàng.
- [ ] Sau khi đơn được thanh toán, trang chi tiết đơn có mục "Doanh thu & phí".
- [ ] Lịch sử đơn hàng chạy tới "Hoàn tất"; số đơn khớp với Seller Centre trong cùng khoảng ngày.
- [ ] Đổi trạng thái đơn trên Shopee; nếu đã bật push thì "Push gần nhất" trên trang Đồng bộ được cập nhật.
- [ ] Xuất CSV đơn hàng mở được bằng Excel, tiếng Việt hiển thị đúng.
- [ ] Tài khoản Shop manager xem được báo cáo; gỡ quyền `opl_shopee_view_buyer` thì không còn thấy SĐT/địa chỉ.
- [ ] Gọi REST API `/summary` bằng Application Password trả JSON.
- [ ] Khớp SKU: sản phẩm Woo có cùng SKU hiện ở cột "Sản phẩm Woo".
- [ ] **Báo cáo → Kế toán**: hôm sau ngày có đơn thử, ngày đó tự chuyển sang "Đã chốt sổ"; file Excel mở được, có đơn ở trang "Xuất hóa đơn".
- [ ] Hủy một đơn thử đã nằm trong danh sách xuất HĐ: hôm sau đơn hiện ở trang "Hủy – Giao thất bại" với đúng **Ngày đã xuất HĐ**.
- [ ] Bot Telegram: `/trangthai` trả lời; `/baocao homqua` gửi file; sáng hôm sau bot tự gửi file khi có phát sinh.
- [ ] Live, nếu bật quyền PII: IP Whitelist đã bật; **Đồng bộ → Thông tin shop → Chạy ngay** không báo lỗi `Request Source IP`; đơn mới có đủ tên, SĐT, địa chỉ.
- [ ] Lặp lại với **Live**, đối chiếu doanh số 1 tháng với báo cáo của Seller Centre.
- [ ] Đồng bộ tồn kho (nếu dùng): làm đủ các bước chạy thử ở mục 16 với 1–2 SKU trước khi chọn thêm.
- [ ] Ghép 2 sàn (nếu dùng): làm đủ các bước chạy thử ở mục 17.2 với 1 sản phẩm mỗi chiều trước khi làm hàng loạt.

## 14. Xử lý sự cố

| Hiện tượng | Cách xử lý |
|---|---|
| "Snippet cũ … vẫn đang bật" | Tắt snippet `OPL_Shopee_Reports` rồi tải lại trang. |
| "Kết nối Shopee đang lỗi: Làm mới token thất bại" | Token đã bị thu hồi hoặc hết hạn. Bấm **Kết nối lại / gia hạn**. |
| "Không giải mã được cấu hình" | Salt trong `wp-config.php` đã đổi. Nhập lại Partner Key và kết nối lại shop; nên đặt `OPL_SHOPEE_ENCRYPTION_KEY`. |
| Tác vụ đứng yên, "Lần tới" đã qua lâu | WP-Cron không chạy. Đặt cron thật (mục 1), kiểm tra **WooCommerce → Status → Scheduled Actions** nhóm `opalina-shopee`. |
| `Request Source IP (x.x.x.x) is undeclared` | IP máy chủ chưa có trong IP Whitelist (hosting đổi IP, hoặc máy chủ có nhiều IP ra). Thêm đúng IP trong thông báo vào Console → App → IP Address Whitelist (mục 2.5). |
| Tên, SĐT, địa chỉ người mua bị che (có dấu `*`) | App chưa bật quyền PII hoặc IP Whitelist (mục 2.5). Bật xong, bấm **Quét lại từ đầu** ở trang Đồng bộ để lấy lại đơn cũ. |
| Báo lỗi `error_permission` / `error_auth` cho một nhóm API | App chưa được cấp quyền API đó trong Console. Bổ sung quyền rồi kết nối lại shop. |
| Doanh thu thiếu ở đơn mới | Escrow chỉ có sau khi đơn được thanh toán; plugin tự lấy lại. Có thể chạy **Doanh thu & phí → Chạy ngay**. |
| Sổ kế toán không tự chốt | Thẻ **Báo cáo → Kế toán** ghi lý do (thường là đơn hàng hoặc trả hàng chưa đồng bộ qua hết ngày). Cho đồng bộ chạy lại; sổ chốt bù trong vòng 30 phút. |
| Sổ báo "Còn N đơn chờ dữ liệu escrow" lâu | Xem **Đồng bộ → Doanh thu & phí** và **Nhật ký**. Lỗi `error_permission` thì bổ sung quyền Payment API trong Console. Lỗi giới hạn tốc độ hoặc mạng thì chờ: plugin thử lại liên tục, sổ chờ tối đa khoảng 24 giờ rồi chốt theo giá `get_order_detail` (mục 10). |
| Trang Đồng bộ báo chi tiết trả hàng "hết lượt thử" | Xem **Nhật ký**, nhóm `returns`. Lỗi `error_permission` thì bổ sung quyền Returns API trong Console. Sau khi sửa, dùng mục **Lấy lại số liệu thanh toán (escrow) và chi tiết trả hàng** ở trang Đồng bộ (mục 10). |
| Trang Tồn kho báo SKU lỗi nhiều lần | Đọc lý do ở cột **Trạng thái**. Thường gặp: app chưa có quyền sửa sản phẩm (Product API), shop đang bật chế độ nghỉ, sản phẩm đang trong chương trình khuyến mãi. Sửa xong bấm **Kiểm tra và ghi lại tất cả** (mục 16). |
| Tồn Shopee không đổi theo Woo | Trang **Tồn kho**: đồng bộ đã bật chưa, SKU đã được chọn chưa, cột Trạng thái ghi gì. Plugin không ghi tồn khi chưa đồng bộ được đơn hàng mới nhất, nên xem cả tác vụ **Đơn hàng** ở trang Đồng bộ. |
| Tab Ảnh và bài đăng đứng ở "Đang chờ so ảnh" | Tác vụ nền Ghép 2 sàn chưa chạy (xem dòng dưới), hoặc máy chủ không tải được ảnh từ máy chủ ảnh của Shopee. |
| Bản nháp Ghép 2 sàn đứng ở "Đang soạn" hoặc "Đang tạo" quá 10 phút | Tác vụ nền không chạy (WP-Cron, mục 1). Bấm **Chạy ngay** ở **Đồng bộ → Từng tác vụ nền → Ghép 2 sàn**. Lượt bị ngắt giữa chừng tự làm tiếp sau khoảng 5–15 phút, không tạo trùng sản phẩm. |
| Shopee từ chối tạo sản phẩm | Bản nháp hiện nguyên văn lý do của Shopee. Sửa rồi bấm tạo lại. Lỗi `error_permission`: bổ sung quyền Product, Media Space, Logistics trong Console rồi kết nối lại shop. |
| AI báo "không nhận khóa" hoặc HTTP 5xx | Trang **Shopee Sync → Cấu hình AI**, thẻ **Kiểm tra**, bấm **Test** ở dòng **Kết nối và danh sách model**. Khóa tạo trong trang quản lý 9Router. HTTP 5xx là cổng AI hoặc nhà cung cấp model đang lỗi; bản nháp vẫn dùng được, chỉ là bài theo mẫu. |
| Bot báo lỗi 401 hoặc "không trả JSON" | Xem mục Xử lý sự cố trong [`TELEGRAM-BOT.md`](TELEGRAM-BOT.md). |

Chi tiết lỗi nằm ở **Shopee Sync → Đồng bộ → Nhật ký**. Nhật ký không bao giờ chứa token hay Partner Key.

## 15. Gỡ plugin

Gỡ plugin mặc định **giữ** dữ liệu và cấu hình. Muốn xóa sạch thì trước khi gỡ, bật **Khi xóa plugin: Xóa toàn bộ bảng dữ liệu và cấu hình** ở **Shopee Sync → Cài đặt → tab Đồng bộ và giới hạn**.

## 16. Đồng bộ tồn kho Woo → Shopee (từ 0.14.0)

Trang **Shopee Sync → Tồn kho** (chỉ Administrator). **Mặc định tắt.** Khi tắt, trang chỉ so sánh tồn hai bên, không đổi gì ở Shopee hay Woo.

Khi bật, tồn WooCommerce là số chuẩn cho **các SKU đã chọn**:

| Việc xảy ra | Plugin làm gì |
|---|---|
| Có đơn Shopee mới (kể cả chưa thanh toán) | Trừ tồn Woo một lần. |
| Đơn Shopee hủy khi hàng chưa giao cho đơn vị vận chuyển | Cộng lại tồn Woo. |
| Giao thất bại, hủy sau khi đã gửi hàng, trả hàng | **Không tự cộng.** Nhận và kiểm hàng xong thì sửa tồn trong Woo. |
| Tồn Woo đổi (đơn web, sửa tay, nhập file) | Ghi số mới lên Shopee, thường trong vài phút. |
| Có người sửa tồn ở Seller Center | Ghi đè lại theo Woo sau lượt đồng bộ sản phẩm. |

Plugin không sửa giá, đơn hàng hay giao hàng.

### 16.1. Trước khi bật

1. **Không bật nếu đã có phần mềm khác** (quản lý kho, đa kênh, plugin khác) trừ tồn Woo theo đơn Shopee hoặc ghi tồn lên Shopee. Hai bên cùng trừ thì tồn sai gấp đôi.
2. Sửa tồn Woo của các SKU định chọn cho đúng **số hàng còn bán được**: đếm hàng trong kho rồi trừ các đơn Shopee và đơn web chưa giao. Đơn đặt trước lúc bật không được plugin trừ, và nếu đơn đó hủy thì cũng không được cộng lại.
3. Nên đặt **Shopee Sync → Cài đặt → tab Đồng bộ và giới hạn → Chu kỳ đơn hàng** thành 5 phút, và bật push (mục 2.3) để đơn về nhanh.

### 16.2. Chạy thử với 1–2 SKU

1. Trang **Tồn kho**, đánh dấu 1–2 SKU ít bán, bấm **Chọn đồng bộ các SKU đã đánh dấu**.
2. Đặt **Giữ lại** 1 hoặc 2 sản phẩm. Xem cột **Shopee sẽ thành** có đúng ý không.
3. Đánh dấu ô xác nhận, bấm **Bật đồng bộ**.
4. Sau vài phút, mở Seller Center xem tồn của SKU đó. **Lịch sử tồn kho** phải có dòng **Ghi lên Shopee** (không có nếu hai bên vốn đã bằng nhau).
5. Sửa tồn Woo thêm 1, chờ vài phút, kiểm tra Shopee đổi theo.
6. Khi có đơn Shopee thật của SKU đó: lịch sử có dòng **Đơn Shopee trừ tồn Woo** đúng số lượng, và chỉ một lần. Nếu đơn hủy trước khi gửi: có dòng cộng lại.
7. Ổn vài ngày rồi mới chọn thêm. Nút **Chọn tất cả … SKU khớp** chọn hết các SKU còn lại.

Muốn dừng thì bấm **Tắt đồng bộ tồn kho**. Shopee giữ số hiện tại. Trong lúc tắt, đơn Shopee không trừ tồn Woo, nên trước khi bật lại phải làm lại bước 3 của mục 16.1.

### 16.3. Quy tắc tồn riêng cho SKU đặc thù (từ 0.15.0)

Ở bảng của trang **Tồn kho**, đánh dấu các SKU, chọn quy tắc, nhập N và lý do, bấm **Áp dụng quy tắc**. Quy tắc riêng thay cho số **Giữ lại** chung. Ví dụ Woo còn 10:

| Quy tắc | Shopee hiện | Dùng khi |
|---|---|---|
| Theo số giữ lại chung | 10 trừ số giữ lại chung | Đa số SKU |
| Giữ lại riêng 3 | 7 | Cần để dành nhiều hơn cho web hoặc cửa hàng |
| Hiện nhiều hơn Woo 5 | 15 | Nhập thêm được nhanh |
| Chỉ hiện 50% | 5 | Chia tồn cho hai kênh |
| Luôn hiện đúng 20 | 20, kể cả khi Woo hết | Hàng đặt làm |
| Cho lệch | Plugin không sửa | Tự quản lý tồn trên Shopee |

Với **Cho lệch**, plugin không ghi tồn lên Shopee và không báo lệch, nhưng đơn Shopee vẫn trừ tồn Woo nếu SKU đang chọn đồng bộ. Lọc **Có quy tắc riêng** để xem các SKU này. Chọn lại **Theo số giữ lại chung** để bỏ quy tắc.

### 16.4. San bằng tồn một lần (từ 0.44.0)

Thẻ đầu trang **Shopee Sync → Tồn kho**. Dùng khi hai sàn đang lệch và muốn đưa về cùng một số, không cần bật đồng bộ liên tục.

1. Bấm **Cập nhật ngay** ở đầu trang để có số Shopee mới nhất.
2. Mở bảng SKU đang lệch. Cột **Sẽ ghi** là số lớn hơn của hai sàn; một SKU nằm ở nhiều bài Shopee thì lấy số lớn nhất của mọi bài. Sửa số nào cũng được.
3. Bấm **Ghi cả … SKU lên hai sàn**, hoặc đánh dấu vài dòng rồi bấm **Chỉ ghi các SKU đã đánh dấu**.
4. Trang tự tải lại tới khi xong, rồi ghi số SKU đã sửa ở mỗi sàn và chỗ nào bỏ qua. Từng thay đổi có trong **Lịch sử tồn kho**.

- Sản phẩm website chưa quản lý số lượng thì được bật quản lý và nhận số mới. Phân loại đang ăn theo tồn của sản phẩm cha cũng có số riêng, sản phẩm cha giữ nguyên.
- Từ lúc xem bảng tới lúc ghi mà có người mua thì SKU đó được giữ nguyên. Xem lại rồi bấm lần nữa.
- SKU có quy tắc tồn riêng, bài đang khóa hoặc đang duyệt không nằm trong bảng.
- Đồng bộ liên tục tắt thì sau đó hai sàn lại lệch dần theo đơn hàng.

### 16.5. Giới hạn cần biết

- **Vẫn có thể bán trùng sản phẩm cuối** khi khách web và khách Shopee mua cách nhau vài phút, vì hai bên cập nhật theo lượt. Số **Giữ lại** là để tránh việc này. Đơn Shopee đặt đúng vài giây plugin đang ghi có thể làm tồn Shopee cao hơn 1 cho tới lượt sau.
- **Một SKU nằm ở nhiều sản phẩm Shopee**: mỗi chỗ đều hiện đủ tồn Woo. Tab So sánh 2 sàn chỉ ghi chú, không tính là lỗi. Hãy chọn đồng bộ tất cả các dòng cùng SKU, vì dòng không chọn thì đơn của nó không trừ tồn Woo.
- **Đang khuyến mãi**: Shopee không cho đặt tồn thấp hơn phần đã giữ cho chương trình. Plugin ghi mức thấp nhất được phép và xem lại sau 6 giờ.
- **Không đồng bộ được**: SKU trống, SKU không có hoặc trùng ở Woo, sản phẩm Woo chưa bật quản lý số lượng, phân loại có nhiều kho trên Shopee, sản phẩm bị khóa. Lý do ghi ở cột Trạng thái.
- Bỏ chọn một SKU thì plugin thôi cả trừ lẫn cộng lại cho SKU đó, kể cả đơn đã trừ trước đó.
- **Xóa dữ liệu đã đồng bộ** không xóa danh sách SKU đã chọn và lịch sử tồn kho, để đơn tải lại không bị trừ lần hai.

WP-CLI: `wp opalina-shopee sync stock` chạy ngay một lượt.

## 17. Ghép 2 sàn: tạo sản phẩm còn thiếu (từ 0.15.0)

Trang **Shopee Sync → Ghép 2 sàn** (chỉ Administrator) đặt sản phẩm của Shopee cạnh sản phẩm của Woo. Hai sản phẩm được coi là một khi **SKU giống nhau**; tên chỉ dùng để gợi ý.

| Nhóm | Nghĩa là | Làm gì |
|---|---|---|
| Chỉ có trên Shopee | Woo chưa có SKU nào của sản phẩm này | **Kéo về Woo** |
| Chỉ có trên Woo | Shopee chưa có SKU nào của sản phẩm này | **Đưa lên Shopee** |
| Thiếu phân loại | Khớp một phần, hoặc SKU phân loại bị lệch | **Xem và sửa SKU**, **Thêm phân loại vào Woo**, hoặc **Thêm, bớt phân loại** trên Shopee |
| Đã khớp | Mọi SKU có ở cả hai sàn | Không cần làm gì; có thể nhờ **AI rà soát** |

Nếu sản phẩm đã có ở cả hai sàn mà chỉ khác SKU, dùng **Ghép với sản phẩm có sẵn**, đừng tạo mới.

**Ghép SKU** (từ 0.15.2): với mỗi phân loại Shopee, chọn đúng món hàng đó trên Woo.

- Một bài Shopee bán nhiều sản phẩm Woo (Garnet, Amethyst, Citrine…) thì chọn phân loại ở các sản phẩm Woo khác nhau.
- Nhiều phân loại Shopee là cùng một món trên Woo (mặt dây 42cm và 45cm) thì chọn cùng một phân loại Woo. Chúng dùng chung SKU và mỗi phân loại đều hiện đủ tồn Woo, nên đặt số **Giữ lại** để tránh bán trùng.
- Phân loại chưa rõ để **Bỏ qua**; làm tiếp lúc khác được.

**Gõ SKU trên Shopee** (từ 0.42.0, cùng trang, bảng phía dưới): dùng cho phân loại website không bán và cho **SKU sản phẩm** (mã chung của cả bài). Cột Ghi chú nói SKU nào còn trống, dùng chung, khác kiểu của website hoặc website không có. Sửa ô cần sửa rồi bấm **Ghi SKU đã sửa lên Shopee**; ô không sửa hoặc để trống thì giữ nguyên. Giá, tồn, tên, ảnh không đổi. Cách đặt mã: [`SKU.md`](SKU.md).

**Tìm và mở sản phẩm (từ 0.30.0).** Ở mọi tab, dưới tên sản phẩm có ID của cả hai sàn. Bấm **Shopee …** hoặc **Website #…** để xem như khách thấy; bấm **Sửa trên Shopee** (Kênh Người Bán) hoặc **Sửa trên website** (WooCommerce) để sửa. Liên kết mở ở thẻ mới nên không mất chỗ đang xem trong bảng. Ô tìm nhận tên, SKU, ID Shopee, ID website. Mỗi tab mở ra với 20 sản phẩm; chọn 10 hoặc 30 thì giữ trong lúc lọc và lật trang.

### 17.1. Plugin làm gì

- **Kéo về Woo**: lấy tên, mô tả, ảnh, phân loại, giá, tồn từ Shopee. Danh mục, thuộc tính, thương hiệu, thẻ, đoạn Cam kết và Hướng dẫn bảo quản, kiểu SEO lấy theo sản phẩm mẫu của website. Ảnh được tải về thư viện, đặt tên theo SKU. Sản phẩm tạo ở trạng thái **nháp**: đọc lại rồi bấm Đăng trong WooCommerce.
- **Đưa lên Shopee**: lấy nội dung từ Woo, bỏ HTML, liên kết, số điện thoại, câu nói về website và phí vận chuyển. Ngành hàng, thương hiệu, cân nặng, kích thước gói, đơn vị vận chuyển, thuộc tính học từ sản phẩm giống nhất đang có trên shop. Sản phẩm tạo ở trạng thái **ẩn**: xem lại trong Kênh Người Bán rồi bấm **Cho hiện trên Shopee**.
- Trước khi tạo, bản nháp được kiểm theo quy định của từng sàn. Mục **Phải sửa** chặn việc tạo; mục **Kiểm tra** chỉ nhắc.
- Tạo xong, SKU hai bên giống nhau và được chọn vào đồng bộ tồn kho (bỏ được ở ô đánh dấu). Đồng bộ tồn kho vẫn chỉ chạy khi đã bật ở trang Tồn kho.
- Với sản phẩm **đang bán** trên Shopee, plugin chỉ sửa SKU (khi ghép), tồn kho (khi bật) và ảnh, mô tả, tên, video (khi bấm đồng bộ từng sản phẩm, mục 17.5), và thêm hoặc gỡ phân loại (khi bấm, mục 17.8). Giá đang bán không bao giờ bị sửa.

### 17.2. Chạy thử

1. Kiểm tra app có quyền Product, Media Space, Logistics.
2. Tab **Tiêu chuẩn và kiểm tra**: sửa các mục **Phải sửa**. Chọn **Sản phẩm mẫu trên website** là bài viết đẹp nhất. Đặt giá đưa lên Shopee (giá đang bán hay giá gốc, cộng thêm bao nhiêu %, từng danh mục nếu cần, xem mục 17.7) và gói hàng mặc định.
3. Tab **So sánh 2 sàn**: bấm **Cập nhật danh sách từ Shopee**.
4. Chọn **một** sản phẩm chỉ có trên Shopee, bấm **Kéo về Woo**. Ở tab **Bản nháp**, mở ra, sửa, bấm **Tạo sản phẩm Woo (nháp)**. Đọc lại trong WooCommerce.
5. Chọn **một** sản phẩm chỉ có trên Woo, bấm **Đưa lên Shopee**, sửa, bấm **Tạo sản phẩm Shopee (ẩn)**. Mở Kênh Người Bán, kiểm tra ngành hàng, thuộc tính, phân loại, giá, vận chuyển rồi mới cho hiện.
6. Ổn cả hai chiều rồi mới làm nhiều sản phẩm một lúc.

### 17.3. Giới hạn cần biết

- **Thêm phân loại vào sản phẩm đang bán trên Shopee** làm ở nút **Thêm, bớt phân loại** (từ 0.45.0, mục 17.8). Bài có hai nhóm phân loại hoặc chưa có nhóm nào thì vẫn phải thêm trong Kênh Người Bán, đặt đúng SKU của Woo.
- Thêm phân loại vào Woo chỉ làm được khi sản phẩm Woo có biến thể và hai bên có đúng một nhóm phân loại.
- Shopee cần đủ mọi tổ hợp phân loại, tối đa 2 nhóm và 50 phân loại. Tên phân loại bị giới hạn độ dài (thường 20 ký tự) nên plugin rút gọn và báo lại.
- Ngành hàng bắt buộc mã vạch GTIN chưa hỗ trợ.
- Ảnh xen giữa mô tả Shopee không được mang sang. Video đưa sang ở tab **Ảnh và bài đăng** sau khi tạo (mục 17.5). Bảng size (từ 0.17.0) dùng lại của sản phẩm cùng ngành đang có trên shop; shop chưa có bảng size nào thì tạo một lần trong Kênh Người Bán.
- Sau khi tạo, sửa bài ở sàn này không tự đổi bài ở sàn kia. Tab **Ảnh và bài đăng** báo chỗ khác nhau để đồng bộ khi muốn (mục 17.5). SKU và tồn kho thì plugin tự giữ giống nhau.
- Đổi SKU trên Shopee thì sổ kế toán dùng SKU mới cho các đơn đặt từ lúc đó.

WP-CLI: `wp opalina-shopee sync catalog` chạy ngay các bản nháp đang chờ.

### 17.4. Shopee chấm bài (từ 0.17.0)

Tab **Shopee chấm bài** hỏi Shopee chất lượng từng bài đăng: Xuất sắc, Đạt hay Cần cải thiện, còn thiếu gì (ảnh, thuộc tính, bảng size, video…), bài nào vi phạm hoặc bị hạ hiển thị và hạn sửa. Bấm **Sửa trên Shopee** ở từng dòng để mở đúng sản phẩm trong Kênh Người Bán (từ 0.30.0), sửa xong đợi vài phút rồi bấm **Chấm lại ngay** để lấy kết quả mới. Plugin chỉ đọc, không tự sửa theo kết quả chấm. Nên xem tab này sau khi đăng sản phẩm mới và trước khi chạy quảng cáo.

Plugin đưa được gì lên Shopee, còn thiếu gì và vì sao: `docs/API-SHOPEE.md`.

### 17.5. Ảnh, bài đăng, video giống nhau ở hai sàn (từ 0.29.0)

**Shopee Sync → Ghép 2 sàn → tab Ảnh và bài đăng** so mọi sản phẩm có ở cả hai sàn (đã khớp ít nhất một SKU). Lần đầu mở, plugin xem hết ảnh ở nền, thường mất vài phút; ảnh đã xem thì không tải lại.

**Làm từng sản phẩm**

1. Bấm **So và đồng bộ** ở dòng cần sửa. Plugin đọc lại cả hai bên rồi mở trang so sánh.
2. **Bộ ảnh dùng chung**: chọn **Dùng bộ ảnh Shopee**, **Dùng bộ ảnh website** hoặc **Gộp cả hai, bỏ ảnh trùng** (từ 0.29.1). Mỗi ô là một ảnh, ghi rõ có ở cả hai hay chỉ một bên. Đổi thứ tự bằng mũi tên, bỏ dấu ảnh không dùng. Ảnh đầu tiên là ảnh bìa.
3. Xem ô ghi lên Shopee, ghi vào website. Dùng bộ ảnh một bên thì ô của bên kia được đánh dấu sẵn.
4. **Mô tả**: đánh dấu bên cần nhận bài. Website và Shopee trình bày khác nhau, nên plugin soạn lại theo cách của từng bên; sửa được trước khi ghi.
5. **Tên**, **Video**: chỉ ghi khi sửa hoặc đánh dấu.
6. Bấm **Lưu và kiểm tra lại**, đọc các mục nhắc, rồi **Đồng bộ các phần đã chọn**.

Hai bên khác chữ nhưng đều đúng thì bấm **Hai bên đã đúng, không ghi gì**. Danh sách khi đó ghi **đã duyệt** kèm chỗ còn khác. Sản phẩm sẽ hiện lại khi một bên thay đổi.

**Ảnh có khung (từ 0.29.1).** Ảnh trên Shopee thường là ảnh website được cắt vuông rồi thêm khung, logo và chữ. Plugin nhận ra đó là cùng một ảnh và viền xanh nét đứt trong bảng. Bản nào đúng thì người quản trị chọn:

| Chọn | Kết quả |
|---|---|
| Dùng bộ ảnh Shopee | Website nhận ảnh có khung, đúng thứ tự Shopee. Google Mua sắm không nhận ảnh có khung, logo hay chữ chèn |
| Dùng bộ ảnh website | Shopee nhận ảnh gốc của website, được thêm nền cho vuông |
| Gộp cả hai | Mỗi bên giữ bản của mình, ảnh nào thiếu thì lấy từ bên kia |

Muốn chọn sẵn cho mọi sản phẩm thì đặt **Bộ ảnh chuẩn** ở **Shopee Sync → Ghép 2 sàn → tab Tiêu chuẩn và kiểm tra**. Vẫn phải duyệt từng sản phẩm. Khi chưa đặt, plugin chỉ đánh dấu ghi sẵn khi hai bên trùng ít nhất một nửa số ảnh và không khác khung, hoặc khi một bên chưa có ảnh nào.

**Chưa ghép đủ phân loại (từ 0.29.1).** Bài Shopee bán nhiều loại đá hoặc màu mà website mới ghép được một sản phẩm thì ảnh, bài, video không được đánh dấu ghi sẵn, vì sẽ đưa ảnh của loại khác vào sản phẩm đó. Ghép SKU từng phân loại ở tab **So sánh 2 sàn** trước. Plugin nhận loại đá qua tên phân loại và tên sản phẩm; tên không ghi rõ thì không kết luận.

**Có thể ghép nhầm (từ 0.29.2).** Bài Shopee và sản phẩm website ghép với nhau qua SKU nhưng không chung ảnh nào thì thường là hai món khác nhau. Bấm **Shopee …** và **Website #…** để xem hai món, bấm **Xem và sửa SKU** (từ 0.30.0) để nối lại cho đúng. SKU sai còn làm lệch tồn kho và giá vốn. Nếu đúng là một món chỉ khác ảnh thì tự chọn bộ ảnh và duyệt như thường.

**Chạy thử:** làm một sản phẩm bán chậm trước, mở xem trên Shopee và trên website, bấm thử **Khôi phục như trước lần ghi này**, rồi mới làm các sản phẩm khác.

**Khôi phục (rõ hơn từ 0.30.1).** Mở bản so sánh ở tab **Bản nháp**, xem các ảnh, bài sẽ trở lại ngay trên nút, rồi bấm **Khôi phục như trước lần ghi này** một lần. Xong thì danh sách ghi **Đã khôi phục** và nút đổi thành **Hoàn tác lần khôi phục**: chỉ bấm khi muốn lấy lại bản đã đồng bộ.

**Chuẩn ảnh plugin tự làm trước khi gửi lên Shopee:** khung vuông (thêm nền cùng màu, không cắt), cạnh tối đa 2000 px, nén ít nhất mà vẫn dưới 2 MB, JPG hoặc PNG. Từ 0.33.0 lấy từ ảnh gốc đã tải lên, không lấy bản WordPress đã thu nhỏ. Ảnh dưới 500 px không gửi. Nên tải lên website ảnh vuông từ 1200 px trở lên. **Chuẩn video:** MP4, 10–60 giây, tối đa 30 MB, cạnh dài tối đa 1280 px; video chưa đạt thì trang nói thiếu gì, phải tự cắt hoặc nén lại.

**Cần biết**

- Không ghi tự động. Mỗi sản phẩm phải có người bấm duyệt.
- Giá, tồn, SKU, phân loại và ảnh riêng của từng phân loại không đổi.
- Đổi ảnh bìa hoặc tên của bài đang chạy quảng cáo có thể làm lượt bấm thay đổi. Nên đổi từng ít sản phẩm và xem lại sau một tuần.
- Sản phẩm đang trong chương trình khuyến mãi có thể bị Shopee khóa một số phần. Trang ghi phần nào chưa xong; hết khuyến mãi thì bấm **Thử lại**.
- Phần nào bị sửa ở nơi khác sau khi soạn thì plugin không ghi đè, bấm **So lại từ đầu**.
- Một bài Shopee bán nhiều sản phẩm website: ảnh gom từ các sản phẩm đó, mô tả thì chọn một sản phẩm để so.
- Video tải về website hiện trong bộ ảnh khi giao diện là WoodMart; giao diện khác thì video chỉ nằm trong Thư viện.
- Máy chủ cần phần mở rộng **GD** của PHP. Thiếu thì trang báo đỏ.

### 17.6. Trang trí ảnh theo mẫu (từ 0.31.0)

**Shopee Sync → Ghép 2 sàn → tab Trang trí** ghép ảnh sản phẩm trên website vào khung thương hiệu rồi đưa lên đúng sản phẩm Shopee tương ứng.

**Trước lần đầu:** vào **Shopee Sync → Cài đặt → tab Đồng bộ và giới hạn → Giới hạn đăng bài**, chọn loại shop và xem lại hai số tối đa. Đặt sẵn cho Shopee Mall là 9 ảnh, 5.000 ký tự. Plugin không gửi quá mức này; ngành hàng nào Shopee cho ít hơn thì lấy số của Shopee.

**Chỉ nhận ảnh theo chuẩn (từ 0.49.0)**

Ảnh sản phẩm trên hai sàn phải là Bộ 9 Ảnh anh đã duyệt. Công tắc ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Theo dõi mẫu**, bật sẵn. Khi bật:

- Trang **Bộ ảnh đã duyệt** kiểm từng tấm lúc tải lên: đúng 2.000 × 2.000 px, logo Opalina gốc đúng chỗ, nền trắng. Tấm sai thì không nhận và nói rõ vì sao.
- Bot Telegram và content.opalina.vn không thay được ảnh của sản phẩm đang dùng bộ đã duyệt.
- Sản phẩm mới từ bot nằm ở bản nháp tới khi có đủ chín ảnh.
- Sáu mẫu còn lại chỉ dùng làm ảnh bìa gian hàng.

Các bước cho sản phẩm mới: [Quy tắc ảnh sản phẩm](trang-tri/QUY-TAC-ANH-SAN-PHAM.md).

**AI dựng bộ ảnh cho sản phẩm mới (từ 0.50.0)**

Cần bật AI ở **Shopee Sync → Cấu hình AI** và nối kho R2. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → AI dựng bộ ảnh**.

Lần đầu, và mỗi lần đổi model vẽ ảnh:

1. Bấm **Vẽ thử** một món đã duyệt, rồi **Cho AI vẽ thử**. Bộ đang đăng không bị đụng tới.
2. Khoảng 10 đến 20 phút sau mở lại, so năm tấm với bộ đã duyệt.
3. Giống thì bấm **Đạt, cho model này dựng sản phẩm mới**. Chưa giống thì vẽ lại từng tấm, hoặc đổi model.

Mỗi sản phẩm mới:

1. Lưu sản phẩm ở dạng nháp, đủ tên, thông số và ảnh chụp: chính diện, nghiêng, cạnh, người đeo. Từ 0.52.0 AI chỉnh ngay trên ảnh chụp, nên chụp đủ góc và nét thì ảnh mới đúng hàng.
2. Bấm **Dựng bộ ảnh**. Chọn bộ làm khuôn cùng loại. Món chỉ khác loại đá thì đánh dấu **Y hệt bộ trên, chỉ khác loại đá**.
3. Đếm số chấu, số đá tấm trên hàng thật và điền vào.
4. AI vẽ xong thì xem từng tấm, bấm đúp để xem đủ cỡ. Chọn ảnh người đeo cho tấm 02. Kéo thước ở tấm 04 cho chạm mép đá. Điền đủ bảng thông số.
5. Tấm nào sai thì mở **Vẽ lại tấm này**, ghi sai chỗ nào. Chọn được ảnh chụp khác để chỉnh, hoặc vẽ góc mới theo khuôn.
6. Đánh dấu đã xem, bấm **Duyệt, cất vào kho**. Hai sàn chưa đổi.
7. Sang **Bộ ảnh đã duyệt** để đổi ảnh website, rồi **Shopee Sync → Ghép 2 sàn → tab Bản nháp** để tạo bài Shopee.

AI bận hoặc website khởi động lại giữa chừng thì plugin tự làm tiếp từ tấm đang dở.

**Đổi ảnh sản phẩm**

1. Chọn mẫu. Thẻ mẫu dùng ảnh thật của shop, có nhãn **Hợp dịp này** theo tháng.
2. Chọn cách dùng: ảnh chi tiết có khung mỏng hay để nguyên, có ảnh ghép ba góc không, ghi vào Shopee, website hay cả hai.
3. Xem bảng: hàng trên là ảnh đang có, hàng dưới là ảnh sau khi đổi. Chưa có gì được ghi.
4. Bấm **Đổi cả N sản phẩm**, hoặc đánh dấu vài dòng rồi bấm **Chỉ đổi các dòng đã đánh dấu**. Việc chạy ở nền, mỗi sản phẩm khoảng nửa phút.

Lần đầu nên đổi thử một sản phẩm bán chậm, mở trên Shopee xem lại, rồi mới đổi hết.

**Theo dõi mẫu (từ 0.38.0)**

1. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Theo dõi mẫu**, chọn mẫu cho Shopee, mẫu cho website, bấm **Bắt đầu theo dõi**.
2. Xem bảng: mỗi sản phẩm đang ở tình trạng nào, trên từng sàn. Số sản phẩm còn thiếu cũng hiện ở tên tab Trang trí và ở menu.
3. Bấm **Xem trước rồi đổi N sản phẩm**. Trang mở ra là bảng xem trước như trên; bấm **Đổi cả N sản phẩm** mới ghi.

| Tình trạng | Nghĩa là | Làm gì |
|---|---|---|
| Đúng mẫu | Ảnh đang đăng đúng mẫu và mới nhất | Không phải làm gì |
| Chưa theo mẫu | Đang dùng ảnh gốc hoặc mẫu khác | Xem trước rồi đổi |
| Cần cập nhật | Có ảnh mới, lời cam kết đổi, hoặc mẫu được vẽ đẹp hơn | Xem trước rồi đổi |
| Phải xem riêng | Chưa chắc ảnh nào thuộc bài nào. Bảng ghi rõ lý do | Bấm **Chỉnh ảnh** ở dòng đó |

Plugin quét mỗi ngày và khoảng 10 phút sau khi có sản phẩm được lưu trên website. Nó chỉ đếm và báo. Ảnh đang đăng chỉ đổi khi có người bấm. Muốn thôi theo dõi một sàn thì chọn **Không theo dõi** rồi lưu.

**Bộ ảnh đã duyệt (từ 0.47.0)**

Dùng cho bộ ảnh làm sẵn mà shop đã duyệt. Cần nối kho R2 trước.

1. Đặt tên tệp: mã sản phẩm website, gạch ngang, số tấm. Ví dụ `1525-01.jpg` đến `1525-09.jpg`. Tấm `10` là bảng size, chỉ website dùng. Bài Shopee bán nhiều sản phẩm thì dùng mã bài Shopee.
2. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Bộ ảnh đã duyệt**, chọn ảnh. Chọn được nhiều bộ một lần. Ảnh chỉ vào kho, hai sàn chưa đổi.
3. Xem bảng **Đưa lên hai sàn**. Mỗi dòng có ảnh đang đăng và ảnh sau khi đổi.
4. Bấm **Đổi cả N sản phẩm trên hai sàn**, hoặc đánh dấu vài dòng rồi bấm **Chỉ đổi các dòng đã đánh dấu**.

Sàn nào mất ảnh thì mở lại trang này: dòng đó hiện là cần đổi, bấm nút để lấy ảnh từ kho về. Bấm nhầm thì mở **Lần đổi gần nhất**, bấm **Khôi phục như trước lần ghi này**.

**Ảnh phân loại (từ 0.48.0)**

Ảnh nhỏ khách thấy khi chọn phân loại.

1. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh phân loại**, chọn cùng lúc các ảnh và tệp `phan-cong.json`. Ảnh chỉ vào kho, hai sàn chưa đổi.
2. Bấm **Đọc lại từ Shopee** để trang hiện đúng ảnh đang đăng.
3. Xem từng dòng: ảnh đang đăng ở trên, ảnh sau khi đổi ở dưới. Đánh dấu một dòng, bấm **Chỉ đổi các dòng đã đánh dấu** để thử.
4. Ưng thì bấm **Đổi cả N dòng trên hai sàn**. Trang tự tải lại tới khi xong.
5. Muốn quay lại thì bấm **Khôi phục ảnh cũ** ở dòng đó.

Shopee từ chối vì khuyến mãi thì bài đó chưa đổi gì. Hết chương trình bấm lại.

**Cập nhật mẫu (từ 0.41.0)**

Mẫu trong Kho mẫu có lúc được vẽ lại. Ảnh đã đăng vẫn là bản cũ cho tới khi có người cập nhật.

1. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu**. Số trong ngoặc là số bài còn đăng bản cũ.
2. Xem từng cặp: bên trái là tấm đang đăng, bên phải là tấm mới. Dưới mỗi cặp ghi vì sao phải thay.
3. Bấm **Cập nhật** ở từng bài, hoặc **Cập nhật cả N sản phẩm**. Ô **Ghi vào** cho chọn chỉ Shopee, chỉ website, hoặc cả hai.

| Ghi dưới ảnh | Nghĩa là |
|---|---|
| Mẫu được vẽ lại | Thiết kế của tấm này đã đổi từ lần đăng trước |
| Ảnh gốc, tên hoặc lời cam kết đã đổi | Thiết kế vẫn thế, nhưng nội dung trong ảnh đã khác |
| Tấm mới của mẫu, bài chưa có | Vừa có thêm ảnh gốc hoặc mẫu có thêm tấm |

Chỉ các tấm này được thay. Bấm nhầm thì mở **Lần đổi gần nhất**, bấm **Khôi phục như trước lần ghi này**. Khác với **Theo dõi mẫu** ở chỗ: Theo dõi mẫu nhắc bài nào chưa dùng mẫu đã chọn, còn Cập nhật mẫu nhắc bài nào dùng mẫu rồi mà còn bản vẽ cũ.

Thứ tự ảnh sau khi đổi: ảnh đại diện có khung, ảnh ghép ba góc, các ảnh chi tiết, cuối cùng là một ảnh thật không khung (Shopee yêu cầu). Ảnh cũ chỉ có trên Shopee được giữ ở phía sau nếu còn chỗ (riêng Bộ 9 Ảnh có ô **Khi chưa đủ 9 ảnh**, xem dưới). Muốn bài chỉ còn khung mới thì ở ô **Ảnh cũ chỉ có trên Shopee** chọn **Bỏ khỏi bài** (từ 0.32.0); nút đưa về ảnh trước khi trang trí vẫn trả lại đủ.

| Muốn | Bấm |
|---|---|
| Đổi mẫu khác | Chọn mẫu khác rồi đổi như trên. Khung mới ghép từ ảnh gốc, không chồng lên khung cũ |
| Bỏ khung nhưng dùng ảnh website | Chọn **Ảnh gốc, không khung** |
| Trở lại đúng bộ ảnh trước khi trang trí | Đánh dấu dòng, bấm **Đưa các dòng đã đánh dấu về ảnh trước khi trang trí** |
| Bỏ riêng lần đổi vừa rồi | Mở **Lần đổi gần nhất**, bấm **Khôi phục như trước lần ghi này** |
| Món hàng bị lệch hoặc bị cắt trong khung | Bấm **Chỉnh ảnh**, kéo thanh Ngang, Dọc, Phóng |

**Phải xem riêng** nghĩa là plugin không tự đổi cùng các sản phẩm khác: SKU có thể ghép nhầm, một bài Shopee bán nhiều sản phẩm website, ảnh website quá nhỏ, hoặc bài đang dùng ảnh dọc 3:4. Bấm **Chỉnh ảnh**, chọn ảnh rồi lưu thì đổi được.

**Lời cam kết** lấy theo loại đá trong tên sản phẩm và chỉ viết điều mà tên hoặc bài có nói. Sửa ở phần **Kho mẫu**. Đặt sẵn: Moissanite ghi "kiểm định GRA", đá quý thiên nhiên ghi "Kiểm định theo yêu cầu" (phiếu DOJILAB, từ 0.41.0). Chọn nhầm cam kết của dòng khác thì trang ghi **Xem lại cam kết**.

**Mẫu Nền Trắng (từ 0.34.0):** trang trắng, logo phía trên, món hàng to và rõ, chữ đen. Đẹp nhất khi sản phẩm có ảnh chụp nền trắng hoặc ảnh đã tách nền:

1. Tách nền: trên iPhone, giữ tay vào món hàng trong ảnh rồi bấm **Chia sẻ → Lưu hình ảnh**; hoặc dùng công cụ xóa nền của Canva, tải về dạng PNG. Nên dùng ảnh từ 2000 px, thấy trọn món hàng.
2. Mở sản phẩm trên website, thêm ảnh đó vào thư viện ảnh của sản phẩm, đứng ở đâu cũng được, rồi lưu.
3. Chờ ít phút, mở lại tab Trang trí. Plugin tự nhận ra, dùng làm ảnh đại diện của mẫu này và không cắt mất phần nào.

Sản phẩm chưa có ảnh như vậy thì bảng ghi **Chưa có ảnh nền trắng**, ảnh đại diện là ảnh chụp có cảnh đặt trên trang trắng. Ảnh thêm vào sản phẩm cũng hiện trên trang bán hàng của website.

**Mẫu Nền Trắng Tách Nền (từ 0.35.0):** cùng cách bày với Nền Trắng, nhưng dùng ảnh đã tách nền cất riêng trong kho R2. Ảnh trên trang bán hàng của website không đổi. Cần nối kho R2 trước (xem dưới).

1. Tách nền ảnh gốc (Canva Pro hoặc công cụ khác), tải về JPG nền trắng trơn, hoặc PNG nền trong.
2. Đặt tên tệp bắt đầu bằng mã ảnh trong Thư viện: `1554-mat-day.jpg`. Một ảnh từng được tải lên nhiều lần thì nối các mã: `1510+2095-nhan.jpg`.
3. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền**, chọn các tệp. Chọn xong là tải lên ngay. Tải cho đúng một ảnh thì bấm **Tải ảnh tách nền lên** ngay dưới ảnh đó, tên tệp sao cũng được.
4. Ảnh người mẫu đeo trang sức: đánh dấu rồi bấm **Giữ nguyên nền**. Ảnh đã có chữ, giá hoặc khung: đánh dấu rồi bấm **Ảnh có chữ hoặc khung sẵn** (từ 0.35.4).

| Muốn | Bấm |
|---|---|
| Dùng ảnh tách nền ở chỗ khác trên website, không khung, không chữ | Đánh dấu ảnh, **Chép vào Thư viện** (mỗi lần tối đa 10 ảnh) |
| Thay một ảnh tách nền | Tải lên lại đúng mã đó. Bản cũ vẫn nằm trong kho |
| Ảnh đã có chữ, giá hoặc khung sẵn, không muốn lồng thêm khung | Đánh dấu ảnh, **Ảnh có chữ hoặc khung sẵn**. Ảnh đó để nguyên và đứng cuối; có bản tách nền thì mọi mẫu dùng bản tách nền |
| Thôi dùng ảnh tách nền của một ảnh | Đánh dấu ảnh, **Không dùng, giữ nguyên nền**. Bỏ dấu thì dùng lại được |

**Bài Shopee bán nhiều sản phẩm website (từ 0.44.0):** chỉ Bộ 9 Ảnh đổi được, vì có tấm để khách chọn mẫu. Bảng ghi "Bán … sản phẩm website" kèm tên từng món. Mỗi món cần ít nhất một ảnh trên website; bài có món website chưa bán thì vẫn phải xem riêng.

**Mẫu Bộ 9 Ảnh (từ 0.36.0):** mỗi ảnh nói một việc: ảnh bìa nền trắng, đeo thật, cận cảnh viên đá, nhiều góc, phối cùng bộ, thông số, bảng size hoặc độ dài dây, gói quà, bảo hành.

1. Điền thuộc tính sản phẩm trên website: chất liệu, đá chủ, kích thước đá, size. Ảnh thông số và bảng size lấy từ đó.
2. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền**, bấm **Nhờ AI xem ảnh chưa nhận**. Cần bật AI ở **Shopee Sync → Cấu hình AI** với model xem được ảnh.
3. Về **Đổi ảnh sản phẩm**, chọn mẫu **Bộ 9 Ảnh**, bấm **Chỉnh ảnh** ở sản phẩm muốn làm. Trang liệt kê ô nào đang thiếu và vì sao. AI nhận nhầm thì chọn lại loại ảnh ngay dưới ảnh đó.
4. Ưng rồi thì đổi như các mẫu khác. Khôi phục cũng như các mẫu khác.

**Khi chưa đủ 9 ảnh (từ 0.40.0)** chọn một trong ba cách:

| Chọn | Kết quả |
|---|---|
| **Thêm góc nhìn từ ảnh của sản phẩm** (đặt sẵn) | Plugin làm thêm góc nhìn lớn, cận cảnh thứ hai, hoặc ghép món hàng với ảnh đeo thật. Cả bộ cùng một kiểu |
| **Dùng lại ảnh cũ trên Shopee** | Như các bản trước: ảnh đang có trên Shopee đứng sau cùng |
| **Để trống, bỏ ảnh cũ** | Bài chỉ có số ảnh làm được |

**Bổ sung ảnh còn thiếu (từ 0.40.0):** ảnh chụp thật luôn tốt hơn ảnh làm thêm. Mở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Bổ sung ảnh**.

1. Bấm **Tải danh sách ảnh cần chụp (Excel)**, giao cho người chụp. Mỗi dòng là một ảnh: sản phẩm, SKU, chụp thế nào, tên tệp.
2. Đặt tên ảnh đúng như danh sách: `SKU_chỗ.jpg`. Sản phẩm chưa có SKU dùng mã website: `W1524_deo-that.jpg`. Hai ảnh cho một chỗ thì thêm số: `…_deo-that-2.jpg`.
3. Chọn hết ảnh ở ô tải lên. Bảng hiện ra cho biết ảnh nào vào sản phẩm nào, ảnh nào không nhận và vì sao. Đúng rồi thì bấm tải lên.
4. Ảnh nằm riêng cho bộ ảnh, chưa hiện trên trang bán. Muốn đổi ảnh thì vào **Đổi ảnh sản phẩm** như thường.

| Chỗ | Đuôi tên tệp |
|---|---|
| Ảnh đại diện nền trắng | `_nen-trang` |
| Đeo thật | `_deo-that` |
| Cận cảnh | `_can-canh` |
| Góc nhìn thứ hai, thứ ba | `_goc-2`, `_goc-3` |
| Phối cùng bộ, trong hộp, giấy kiểm định (có thì tốt) | `_phoi-bo`, `_trong-hop`, `_kiem-dinh` |

Ảnh cần cạnh ngắn từ 1000 px. Ảnh iPhone đuôi HEIC thì đổi sang JPG trước.

Ảnh gói quà vẽ sẵn, giống nhau ở mọi sản phẩm. Sản phẩm có ảnh chụp trong hộp thì chọn loại ảnh **Trong hộp, gói quà** cho ảnh đó: nó thành một ảnh riêng, đứng sau ảnh gói quà khi còn chỗ (từ 0.37.0).

**Giấy kiểm định trong ảnh gói quà và ảnh bảo hành (từ 0.41.0)** theo dòng hàng, lấy từ thuộc tính và tên sản phẩm:

| Dòng hàng | Trong ảnh | Lời ghi |
|---|---|---|
| Moissanite trắng, xanh | Giấy kiểm định và thẻ GRA | Có sẵn, nằm trong hộp khi giao |
| Đá quý, ngọc trai | Phiếu kiểm định DOJILAB, ở tấm bảo hành | Theo yêu cầu, khách trả phí, nhắn shop trước khi đặt (phí ghi trong ảnh từ 0.41.1) |
| Bạc trơn | Không có giấy kiểm định | Không nhắc |

Tấm bảo hành có hai ô so sánh GRA với phiếu DOJILAB, để khách biết món mình xem đi với giấy nào.

**Ảnh cận cảnh (từ 0.38.0)** luôn thấy trọn món hàng ở giữa ảnh, đôi bông tai đủ hai chiếc. Ảnh không phóng to được mà không mất một phần thì bỏ qua, và trang **Chỉnh ảnh** nói rõ lý do. Có bản mới cần AI xem lại ảnh thì: bật **Tự xử lý ảnh mới** là tự chạy ngay sau khi cập nhật (từ 0.39.0), không thì bấm **Nhờ AI xem ảnh chưa nhận**. Trong lúc đó sản phẩm ghi **Chờ AI xem ảnh** và nút đổi tất cả chừa lại.

**Nối Canva Pro để tách nền (từ 0.36.0):** làm một lần, khoảng 5 phút. Các bước và địa chỉ cần dán nằm sẵn ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền → Nối với Canva Pro**. Tóm tắt: tạo ứng dụng trên trang nhà phát triển của Canva, chọn **Anyone on Canva**, bật quyền Read và Write của dòng `asset`, dán địa chỉ quay về, rồi dán Client ID và Client secret vào plugin. Không gửi khóa qua chat hay email.

| Muốn | Bấm |
|---|---|
| Tách nền vài ảnh | Đánh dấu ở nhóm **Chưa có ảnh tách nền**, **Tách nền bằng Canva** |
| Dùng kết quả | Xem kỹ ở nhóm **Chờ duyệt**, đánh dấu, **Duyệt, dùng các ảnh đã đánh dấu** |
| Sản phẩm mới tự được xử lý | Đánh dấu **Tự xử lý ảnh mới**, bấm **Lưu**. Vẫn phải duyệt. Không giới hạn số ảnh mỗi ngày, chỉ dừng khi Canva báo hết lượt AI của tháng |
| Thôi dùng Canva | **Ngắt kết nối**. Ảnh đã tách nền vẫn còn |

Mỗi ảnh dùng một lượt AI của gói Canva Pro. Xem còn bao nhiêu lượt ở Canva → Cài đặt → Thanh toán. Ảnh đã gửi nằm lại trong mục Tải lên của tài khoản Canva.

**Sản phẩm chưa có bài Shopee (từ 0.35.0):** ở **Đổi ảnh sản phẩm** chọn **Ghi vào: Chỉ website**. Bảng khi đó có mọi sản phẩm của website, kể cả sản phẩm đang bán chung trong một bài Shopee.

**Ảnh trùng (từ 0.35.1):** một tấm ảnh tải lên nhiều lần trong cùng sản phẩm chỉ được dùng một lần, bảng ghi **ảnh trùng**. Tệp trong Thư viện không bị xóa.

**Thêm khung riêng:** ở **Kho mẫu**, tải tệp PNG nền trong, vuông, nên 2000×2000 px (ít nhất 1200×1200), chỗ đặt ảnh để trong suốt và chiếm từ 40% ảnh. Khung riêng dùng cho ảnh đại diện.

**Chất lượng ảnh (từ 0.33.0):** ảnh có khung là 2000×2000 px, ghép từ ảnh gốc đã tải lên website, luôn dưới 2 MB. Đừng xóa ảnh gốc trong thư mục tải lên và đừng để công cụ dọn dẹp xóa chúng. Nên tải ảnh chụp cạnh ngắn từ 2000 px trở lên. Máy chủ có ImageMagick thì viền vàng và viên đá nhỏ giữ màu tốt hơn.

**Ảnh bìa gian hàng:** Shopee chưa cho phần mềm ghi ảnh bìa và banner. Tạo ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh bìa gian hàng**, tải về, rồi đưa lên trang Trang trí shop (có sẵn liên kết).

Có 22 bộ làm sẵn (từ 0.43.0): 12 bộ kiểu phẳng, tinh giản dùng quanh năm, và 10 bộ dựng cảnh theo dịp. Mỗi kiểu cảnh có hai màu, ví dụ Tết có **Xuân Phú Quý** nền đỏ và **Xuân Phú Quý Vàng**. Mỗi bộ có **ba ảnh khác nhau cho từng chỗ**, bày nhiều loại trang sức. Trang mở sẵn bộ hợp với tháng hiện tại, có nhãn **Hợp lúc này**. Mỗi tệp tải về đúng cỡ và đủ nhẹ cho một chỗ trên Shopee:

| Chỗ trong Trang trí shop | Shopee nhận | Tải tệp |
|---|---|---|
| Ảnh bìa | 1200×518, tới 2 MB, máy tính và điện thoại cùng cỡ | Ảnh bìa 1200×518 |
| Banner quay vòng | 2:1, 16:9, 1:1 hoặc tùy chỉnh, mỗi cạnh tới 2000, tới 2 MB, 1–6 ảnh mỗi khối | Banner ngang 2000×1000 hoặc Banner vuông 2000×2000 |
| Banner 1 hình ảnh, Banner tổng hợp | Ngang 1200, cao 100–4800, tới 2 MB | Banner ngang 1200×600 |
| Banner nhiều hình ảnh | 2–4 ảnh, nên dùng 600×600, tới 2 MB | Banner vuông 600×600 |
| Tab Sản phẩm | 720×1108, tới 300 KB, 2 ảnh | Banner tab Sản phẩm 720×1108 |

Mỗi loại banner đặt được tới mười khối trên một trang (đọc trong Trang trí shop ngày 2026-12-26).

1. Chọn bộ. Bấm **Tải cả bộ (.zip)** để lấy một lần đủ 18 tệp, hoặc bấm nút tải dưới từng ảnh. Muốn đổi chữ thì sửa ở phần **Sửa lời trên ảnh** trước khi tải: mỗi ảnh có lời riêng, bộ kiểu phẳng có thêm ô **Nhãn món**. Ảnh bìa không có chữ, vì Shopee đặt tên shop, ô tìm kiếm và nút bấm lên trên; trang có sẵn hình cho thấy khách sẽ nhìn thấy gì.
2. Mở Trang trí shop → thẻ **Trang chủ**. Có hai bản riêng: **Phiên bản di động** và **Phiên bản máy tính**. Sửa cả hai.
3. Banner quay vòng: chọn tỷ lệ trước rồi mới tải ảnh, các ảnh cùng một tỷ lệ, mỗi ảnh gắn một đường dẫn. Đưa đủ ba ảnh của một bộ, hoặc ghép hai bộ cho đủ sáu ảnh.
4. Bấm **Lưu** mới chỉ là bản nháp. Bấm **Áp dụng** thì khách mới thấy.

Muốn tự ghép với một sản phẩm thì bấm **Tự làm với một sản phẩm** ở đầu phần này.

**Cần biết**

- Sản phẩm đang khuyến mãi có thể bị Shopee khóa ảnh. Nên đổi mẫu trước ngày sự kiện vài ngày. Bị khóa thì ảnh cũ giữ nguyên, hết chương trình thì đổi lại.
- Google Mua sắm không nhận ảnh có khung hay chữ. Website có chạy Google Mua sắm thì chỉ nên đổi trên Shopee.
- Đổi ảnh ở tab này. Ghi ảnh từ tab **Ảnh và bài đăng** khi bài đang có khung có thể làm lẫn ảnh có khung với ảnh không khung.
- Máy chủ cần PHP có GD và FreeType. Thiếu thì trang báo ngay ở đầu.

**Kho ảnh R2 (từ 0.32.0)**

Bộ ảnh ghép sẵn nằm trong kho riêng trên Cloudflare R2. Từ 0.40.0 nối được nhiều kho. Khi đổi mẫu, plugin lấy ảnh từ kho đưa lên Shopee hoặc website, nên máy chủ website không phải ghép lại và không phải chứa các mẫu chưa dùng. Không nối kho thì phần trang trí vẫn chạy như thường.

Nối kho, làm một lần:

1. Mở Cloudflare → **R2 Object Storage**. Lần đầu Cloudflare hỏi thẻ thanh toán để bật R2.
2. Bấm **Create bucket**, đặt tên `opalina-trang-tri`. Không bật truy cập công khai.
3. Trong kho, mở **Settings**, chép dòng **S3 API**.
4. Về trang R2, bấm **Manage API Tokens → Create Account API token**. Quyền **Object Read & Write**, chỉ chọn đúng kho này. Đừng dùng lại khóa cũ mở được mọi kho.
5. Mở **Shopee Sync → Cài đặt → tab Kho ảnh R2**, dán địa chỉ, **Access Key ID**, **Secret Access Key**, bấm **Lưu và thử nối**. Không gửi khóa qua chat hay email.

**Thêm kho thứ hai (từ 0.40.0):** ở tab đó mở **Thêm kho khác**, làm lại các bước trên bằng tài khoản Cloudflare khác hoặc cùng tài khoản. Rồi chọn **Cách cất ảnh mới**:

| Cách | Ảnh mới đi đâu | Hợp khi |
|---|---|---|
| **Dùng kho chính** | Kho đứng đầu danh sách, đầy thì sang kho kế tiếp | Kho đầu còn rộng, kho sau để dự phòng |
| **Xoay vòng, chia đều** | Kho đang chứa ít nhất. Ảnh ghép của một sản phẩm luôn nằm chung một kho | Muốn các kho đầy đều nhau |
| **Theo từng đợt** | Mỗi kho có ngày bắt đầu, tới ngày thì tự chuyển | Mỗi quý hoặc mỗi năm một kho |

- Đổi cách chia hay thêm kho thì ảnh đã cất vẫn nằm yên và vẫn mở được, vì mỗi tệp được ghi nhớ đang ở kho nào.
- **Kiểm kê** so từng tệp website ghi nhớ với tệp thật trong kho, báo thiếu bao nhiêu. Mỗi tuần tự chạy một lần.
- **Chuyển sang kho đó** chép mọi tệp sang kho khác, tệp nào chép xong mới đổi địa chỉ tệp đó. Tệp ở kho cũ còn nguyên.
- **Bỏ kho khỏi website** chỉ xóa khóa trên website. Tệp trong Cloudflare còn nguyên, thêm lại đúng kho đó thì dùng tiếp.
- **Cất thêm bản gốc** (đặt sẵn là tắt) chép ảnh gốc và video của mọi sản phẩm vào thư mục `ban-goc/`.
- Mức đầy đặt sẵn là 9 GB, vì Cloudflare cho mỗi tài khoản 10 GB miễn phí mỗi tháng.

Sau khi nối kho, về **Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho ảnh R2**, chọn các mẫu muốn có sẵn, bấm **Ghép và cất vào kho**. Có thể đóng trang. Mỗi ngày plugin tự thêm sản phẩm mới và ảnh vừa đổi. Từ 0.35.0 kho có đủ bộ cho mọi sản phẩm website, kể cả loại **Phải xem riêng** và sản phẩm chưa có bài Shopee; nối kho rồi thì đánh dấu thêm mẫu mới và bấm **Kiểm tra và cất phần còn thiếu**.

| Thấy | Nghĩa là |
|---|---|
| `8/8 ảnh` | Đủ bộ. Bấm vào để xem, tải, hoặc dùng cho sản phẩm |
| `0/8 ảnh` | Chưa cất, hoặc ảnh gốc, lời cam kết vừa đổi nên bộ cũ không còn đúng. Lần cất sau sẽ thay |
| `Ảnh đại diện · 1,1 MB` | Dung lượng tệp trong kho. Dòng **Nặng nhất** ở đầu trang cho biết ảnh nặng nhất, luôn dưới 2 MB |
| Cả kho về `0/8 ảnh` sau khi cập nhật plugin | Bản mới ghép ảnh nét hơn nên làm lại cả kho. Tự chạy ở nền, không cần bấm gì |
| Sản phẩm không có trong bảng | Website chưa có ảnh nào đủ lớn (từ 500 px) cho sản phẩm đó |
| `dùng riêng cho website` | Sản phẩm chưa có bài Shopee riêng. Bộ ảnh dùng cho trang bán hàng của website |

Chi phí: Cloudflare cho 10 GB miễn phí mỗi tháng, tính chung cả tài khoản, và không tính tiền tải ra. Sáu mẫu của toàn bộ sản phẩm hiện có ước khoảng 1,5 GB, cộng 0,1 GB ảnh tách nền.

Trong kho, ảnh nằm theo thư mục đọc được: `san-pham/<ID Shopee>-<tên>/<mẫu>/dai-dien-….jpg`, `website/<ID website>-<tên>/<mẫu>/…` cho sản phẩm chưa có bài Shopee riêng, `tach-nen/<mã ảnh>-<tên>-….jpg` cho ảnh đã tách nền. Plugin không xóa gì trong kho.

Thiết kế mẫu, dữ liệu và tiến độ: `docs/PLAN-TRANG-TRI.md`.

### 17.7. Giá hai sàn theo danh mục (từ 0.45.0)

**Shopee Sync → Ghép 2 sàn → tab Tiêu chuẩn và kiểm tra**, mục **Giá đưa lên Shopee**.

1. **Loại giá**: **Giá gốc trên web** hay **Giá đang bán trên web**. Nên chọn giá gốc: website tăng hay bớt giảm giá thì giá đưa lên Shopee không đổi theo. Đổi loại giá thì đặt lại các mức cộng trong cùng một lần lưu.
2. **Mức chung**: cộng thêm bao nhiêu % so với giá website. Dùng cho mọi danh mục chưa có mức riêng.
3. **Mức cộng theo danh mục**: gõ số vào ô của danh mục, viết `33,5` hay `33.5` đều được, tối đa 100. Để trống thì theo danh mục cha, rồi tới mức chung. Gõ `0` nghĩa là danh mục đó bán bằng giá website. Sản phẩm thuộc cả danh mục cha lẫn con thì theo danh mục con; thuộc nhiều danh mục ngang nhau thì lấy mức cao nhất.
4. **Giá dây trong combo**: combo bằng giá mặt dây cộng giá dây của từng sàn. Để `0` thì combo tính theo phần trăm như món khác.

Chọn mức bằng hai cột bên phải của bảng (từ 0.46.0):

- **Shopee đang hơn web**: món đang bán ở hai sàn chênh bao nhiêu. Đặt bằng số này thì món mới cùng mặt bằng giá với món cũ.
- **Shopee giữ lại**: phần giá bán shop không nhận về, gồm phí sàn, thuế, mã giảm giá của shop. Đặt bằng mức "bù đủ cần cộng" thì tiền thu về bằng giá website đã chọn. Cần ít nhất 10 lượt bán đã hoàn thành.

Cách tính:

| Chiều | Công thức | Ví dụ, mức 25 % |
|---|---|---|
| Website lên Shopee | giá website × (1 + mức), làm tròn lên nghìn đồng | 463.000 → 579.000 |
| Shopee về website | ngược lại đúng phép tính đó | 579.000 → 463.000 |

- Mức mới dùng cho bản nháp soạn từ lúc lưu. Bản nháp cũ và bài đang bán giữ giá của nó.
- **Plugin không sửa giá bài đang bán.** Bảng **Giá đang bán so với tiêu chuẩn** ở cuối tab chỉ ra SKU nào đang thấp hoặc cao hơn; sửa giá trong Kênh Người Bán.
- Chọn giá gốc thì bảng so giá gốc hai bên, phần giảm của chương trình khuyến mãi chỉ ghi ở dòng nhỏ. Chọn giá đang bán thì bảng so với giá khách đang trả trên Shopee. Lệch tới 1.000 đ là do làm tròn, coi như đúng.

### 17.8. Thêm, bớt phân loại của bài đang bán (từ 0.45.0)

**Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn**, bấm **Thêm, bớt phân loại** ở dòng của bài.

1. **Đang có trên Shopee**: đánh dấu lựa chọn cần gỡ. SKU màu đỏ là SKU website không bán.
2. **Website có, bài này chưa có**: chọn **Thêm lên Shopee** rồi xem lại tên (tối đa 20 ký tự) và giá; hoặc **Không bán trên Shopee** để không bị báo thiếu nữa.
3. Bấm **Lưu và xem trước**. Trang hiện bảng việc sẽ làm, số phân loại giữ nguyên, đơn chưa giao.
4. Bấm **Ghi lên Shopee**. Ghi xong, plugin đọc lại và báo nếu có gì khác dự tính.

Cần biết:

- **Gỡ rồi thì không lấy lại được.** Muốn bán lại phải thêm mới, và phân loại mới bắt đầu lại từ số 0.
- Phân loại được giữ không đổi giá, tồn, SKU, ảnh, số đã bán.
- **Khuyến mãi khóa phân loại.** Bài trong chương trình đang chạy thì Shopee thường không nhận phân loại mới và không cho gỡ. Chương trình sắp chạy thì vẫn thêm được, không gỡ được. Từ 0.45.1 trang ghi sẵn tên chương trình và ngày hết. Muốn làm ngay thì vào Kênh Người Bán → Kênh Marketing đưa bài ra khỏi chương trình, không thì chờ.
- Shopee từ chối phân loại mới thì plugin bỏ luôn các lựa chọn vừa tạo, bài trở lại như trước (từ 0.45.1).
- Ghi có thể mất tới nửa phút, vì plugin chờ Shopee cập nhật rồi mới thêm và đối chiếu. Đừng đóng trang.
- Phân loại mới chưa nằm trong chương trình giảm giá đang chạy, nên khách thấy giá chưa giảm cho tới khi thêm nó vào chương trình.
- Combo mới có giá bằng giá mặt dây **đang có trên Shopee** cộng giá dây, để hai phân loại cạnh nhau không lệch.
- Bài có hai nhóm phân loại (ví dụ Loại × Độ dài) gỡ được, còn thêm thì làm trong Kênh Người Bán.

## 18. Cấu hình AI (từ 0.15.0)

Trang **Shopee Sync → Cấu hình AI**. Không có AI thì mọi thứ ở mục 17 vẫn chạy, chỉ là bài viết theo mẫu cố định.

1. Mở trang quản lý 9Router, mục API keys, tạo một khóa cho plugin.
2. Dán khóa vào ô **Khóa API**. Địa chỉ điền sẵn là `https://9router.aivnd.com/v1`. Không gửi khóa qua chat hay email.
3. Ở thẻ **Kiểm tra**, bấm **Test** dòng **Kết nối và danh sách model** để tải danh sách. Chọn model, bấm **Test** dòng **Model viết bài**.
4. Đánh dấu **Dùng AI**, bấm **Lưu**. Lưu không tự chạy test.

**Test từng phần (từ 0.51.0).** Cần thử gì thì bấm đúng phần đó, hoặc bấm **Test cả nhóm**.

| Nhóm | Phần | Mất bao lâu, tốn gì |
|---|---|---|
| Kết nối và viết bài | Kết nối và danh sách model | Vài giây, không tốn token |
| | Model viết bài | 10 đến 60 giây, một câu hỏi ngắn |
| Ảnh sản phẩm | AI xem ảnh | Khoảng 10 giây |
| | Model vẽ ảnh | Vài phút, chạy ở nền, tốn một lượt vẽ. Lưu kết nối trước |
| Tra cứu thị trường | Công cụ tìm kiếm của 9Router | Vài giây, nhiều nhất 1 credit |
| | Khóa Tavily | Vài giây, không tốn credit |

**Model vẽ ảnh và chất lượng (từ 0.51.0).** Nên dùng `cx/gpt-image-2.6-sunburst`, chất lượng **Cao**. Model tên `cx/` nối bằng tài khoản ChatGPT nên OpenAI tự chọn mức, chưa theo ô này. Nút **Test** có dòng **Mức chất lượng** cho biết mức đã chọn có tác dụng hay không. Mục **Image Detail** của 9Router (auto, low, high, original) là cỡ ảnh mẫu AI đọc vào, không làm ảnh vẽ ra đẹp hơn, cứ để nguyên. Đổi model hoặc chất lượng thì vẽ thử một món đã duyệt rồi mới dựng sản phẩm mới.

**Test model viết bài** thử đúng các giá trị đang điền trên trang, chưa cần lưu: kết nối, model nào thật sự trả lời (combo của 9Router có thể chuyển sang model khác), context, mức suy luận có được cổng nhận không, và độ dài có đủ cho một bài sản phẩm không. Khóa đã lưu chỉ được gửi tới máy chủ đã lưu; đổi địa chỉ thì phải dán khóa mới.

**Context và mức suy luận (từ 0.17.0).**

| Ô | Nên để | Khi nào đổi |
|---|---|---|
| Context | **Tự động theo model** | Model nhỏ chạy tại chỗ thì chọn 32K hoặc 64K. Một bài đầy đủ cần khoảng 4–6K token để viết, cộng phần dữ liệu gửi đi và phần suy luận |
| Mức suy luận | **Tự động** | Bài khó hoặc muốn rà soát kỹ thì Vừa hoặc Cao. Rất cao và Tối đa chậm, tốn token, hiếm khi làm bài hay hơn |

Suy luận tính chung vào độ dài trả lời, nên plugin tự chừa thêm chỗ theo mức đã chọn. Mức càng cao thì chờ càng lâu (tối đa 14 phút); máy chủ có giới hạn thời gian chạy PHP ngắn thì lượt viết có thể bị ngắt, khi đó hạ mức suy luận.

**Gọi 9Router qua mạng LAN (từ 0.15.1).** Khi website và 9Router cùng máy chủ hoặc cùng mạng, có thể gọi thẳng bằng IP nội bộ, nhanh hơn và không đi ra Internet:

1. Điền địa chỉ, ví dụ `http://192.168.1.201:20128/v1`.
2. Đánh dấu **Cho phép gọi trong mạng LAN bằng http hoặc https**.
3. Dán khóa API (9Router vẫn đòi khóa khi gọi từ máy khác trong LAN), bấm **Test** ở dòng **Kết nối và danh sách model**, rồi **Lưu**.

`http` chỉ dùng được cho IP nội bộ (192.168.x.x, 10.x.x.x, 172.16–31.x.x, 127.x.x.x) và tên máy nội bộ, để khóa không đi qua Internet dạng chữ thường. Báo "Không kết nối được" thì kiểm tra từ chính máy chủ website: `curl http://192.168.1.201:20128/api/health` phải trả `{"ok":true}`; không được thì xem lại IP, cổng và tường lửa. Nên đặt IP tĩnh cho máy chạy 9Router.

Có thể để khóa trong `wp-config.php` thay vì CSDL:

```php
define( 'OPL_SHOPEE_AI_KEY', '...' );
```

Nút có biểu tượng AI màu tím là nút gọi AI. "Kéo về Woo" và "Đưa lên Shopee" chỉ gọi AI khi ô **Nhờ AI viết bài** ở đầu bảng được đánh dấu. Trang Cấu hình AI ghi rõ nút nào gửi gì và được đổi gì.

**Sửa lời dặn** (từ 0.16.0). Trang Cấu hình AI → **Sửa lời dặn** có bốn mục: Quy tắc chung (gửi kèm mọi lần hỏi), Kéo về Woo, Đưa lên Shopee, AI rà soát. Sửa xong bấm **Lưu lời dặn**, lần hỏi sau dùng ngay; bản nháp đã viết không đổi, muốn viết lại thì bấm **Viết lại bằng AI**. Bấm **Về mặc định** để lấy lại bản gốc. Nên sửa từng ít một và thử với một sản phẩm.

**SKU do AI đề xuất** theo cách đặt của website.

Bảng mã nằm ở [`SKU.md`](SKU.md). Ví dụ `OPL-RG-GAR-7-S8` là nhẫn Garnet 7 li size 8. Có thêm loại hoặc đá mới thì bổ sung mã vào lời dặn "Kéo về Woo".

AI viết lại bài khi kéo về Woo và khi đưa lên Shopee, gợi ý thuộc tính ngành hàng, và so hai bài của cùng một sản phẩm để chỉ ra chỗ lệch. AI viết chữ và đề xuất SKU; giá, tồn, ảnh luôn lấy từ dữ liệu thật. Số đo AI viết mà dữ liệu gốc không có thì bản nháp báo lại. Plugin chỉ gửi nội dung sản phẩm cho AI, không gửi đơn hàng hay thông tin người mua.

**Hermes agent** dùng được nếu bật API server: điền địa chỉ, khóa, model `hermes-agent`. Hermes là agent có công cụ chạy lệnh trên máy, nên để viết bài thì 9Router hợp hơn.

## 19. Quảng cáo (từ 0.18.0)

Trang **Shopee Sync → Quảng cáo** lấy số liệu Dịch vụ Hiển thị Shopee về website, mặc định tắt. Plugin chỉ sửa chiến dịch khi người quản trị bật quyền ghi và bấm duyệt từng đề xuất (mục 19.4); không bật thì chỉ đọc.

**Bật lần đầu**

1. Mở **Quảng cáo → Thiết lập**, bấm **Bật đồng bộ quảng cáo**. Plugin kiểm tra quyền trước; thiếu quyền thì không bật và chỉ cách xử lý.
2. Số liệu hiện sau ít phút. Lịch sử 6 tháng được lấy dần ở nền; Shopee không giữ lâu hơn, nên bật càng sớm càng có nhiều lịch sử.
3. So số của 7 ngày đã qua (bỏ 7 ngày gần nhất) với Kênh Marketing. Lệch thì báo lại kèm ảnh hai bên.

**Xem gì ở đâu**

| Tab | Có gì |
|---|---|
| Tổng quan | Đã tiêu, doanh số, ROAS, tiền mỗi đơn, số dư còn mấy ngày; biểu đồ theo ngày và theo giờ |
| Chiến dịch | Mọi chiến dịch, cái tốn tiền nhất trước. Bấm vào xem chi tiết, từ khóa, và lịch sử thay đổi ngân sách, ROAS |
| Sản phẩm | Sản phẩm nào ăn tiền quảng cáo, ra bao nhiêu đơn; số của GMV Max toàn shop theo từng sản phẩm |
| Đề xuất (từ 0.20.0, viết lại ở 0.27.0) | Việc cần làm theo ngày, sản phẩm chủ lực, đánh giá từng chiến dịch, món nên chạy và cách cài đặt, khách mục tiêu, thị trường, kết quả các đề xuất đã làm |
| Sự kiện (từ 0.20.0) | Khuyến mãi của Shopee và của shop, có cần chạy quảng cáo trong lúc đó không, dịp sắp tới |
| Từng tháng (từ 0.20.0) | Quảng cáo cạnh cả shop trong 24 tháng, nhập báo cáo cũ |
| Giá vốn (từ 0.19.0) | Khung nhập giá vốn theo nhóm hàng, và kiểm tra lại từng sản phẩm |
| Thiết lập | Bật, tắt, hạn mức, AI mỗi sáng, quyền ghi, khóa cho Hermes, quyền của app |

**Đọc số cho đúng**

- Shopee tính đơn cho quảng cáo trong 7 ngày sau khi khách bấm. Số của 7 ngày gần nhất còn tăng (cột nhạt), đừng kết luận vội.
- ROAS của Shopee tính cả đơn bị hủy sau đó, và chưa trừ giá vốn, phí sàn. ROAS 3 chưa chắc đã lãi. Từ 0.20.1 plugin tính phần đơn giữ lại theo tiền, và Tổng quan báo khi hơn 20% tiền đơn đặt bị hủy.
- Tài khoản hủy từ 3 đơn trở lên mà chưa có đơn nào không hủy thì không phải khách thật: từ 0.20.2 plugin không tính chúng vào tỷ lệ hủy, và liệt kê mã đơn ở tab Đề xuất để gửi Shopee.
- Phép so chắc nhất: tiền quảng cáo với tiền Shopee trả về cho cả shop trong cùng những ngày. Quảng cáo tiêu nhiều hơn thì lỗ, dù đơn nào nhờ quảng cáo. Từ 0.20.3, tiền Shopee trả về lấy theo các đơn đã quyết toán: cứ 100 ₫ người mua trả thì shop nhận bao nhiêu sau phí sàn và hàng bị trả.
- Tỷ lệ hủy tính 90 ngày, bỏ 14 ngày gần nhất vì đơn mới chưa biết có bị hủy không. Bảng mã đơn ở tab Đề xuất tính đến hôm nay, nên có thể nhiều đơn hơn số ở Tổng quan.
- Lịch sử thay đổi chỉ có từ ngày bật đồng bộ.
- Trang mặc định xem 12 tháng, chọn được 3, 6, 12, 24 tháng hoặc ngày tùy ý. Shopee chỉ cho lấy lại 6 tháng, nên lúc đầu chỉ có chừng đó; phần đã lấy được giữ mãi nên lịch sử dài dần ra.
- Shopee giới hạn số lần hỏi dữ liệu quảng cáo. Bị giới hạn thì plugin giữ phần đã lấy và tự lấy tiếp, tab Thiết lập ghi lúc mấy giờ. Không cần bấm lại.
- Vượt hạn mức hoặc sắp hết số dư thì plugin báo trên trang quản trị và qua email, **không tự dừng** chiến dịch.

Tắt đồng bộ hoặc xóa dữ liệu đã đồng bộ thì số liệu quảng cáo vẫn giữ, vì Shopee không cho lấy lại quá 6 tháng. WP-CLI: `wp opalina-shopee sync ads`, `wp opalina-shopee sync ads-backfill`.

### 19.1. Giá vốn theo nhóm hàng (từ 0.19.0)

Tab **Quảng cáo → Giá vốn** dựng sẵn các khung từ sản phẩm đang bán trên website. Plugin đọc kiểu, loại đá, cỡ đá từ SKU (`OPL-PC-GAR-6-C42`), thuộc tính **Đá chủ** và **Kích thước đá**, và tên phân loại.

| Khung | Một ô là |
|---|---|
| Nhẫn | Một chiếc hoàn chỉnh. Mọi size như nhau |
| Bông tai | Một đôi. Một chiếc tự tính bằng nửa đôi |
| Mặt dây | Riêng mặt, theo kiểu (một viên, 3 cánh, 4 cánh), cỡ và loại đá. Combo tự cộng thêm dây |
| Dây chuyền ngọc trai | Cả sợi, mỗi mẫu một ô |
| Dây chuyền trơn | Một sợi, theo kiểu và độ dài |

- Nhập số tiền (`250.000`, `250k`) là chính xác nhất. Nhập `40%` nếu chỉ biết tỷ lệ so với giá đang bán trên website.
- Ô để trống lấy phần trăm chung của khung. Khung không có phần trăm thì sản phẩm đó được ghi là **chưa có giá vốn**, plugin không đoán.
- **Đóng gói mỗi đơn**: hộp, khăn, thẻ, túi.
- Phần **Kiểm tra lại từng sản phẩm** cho xem plugin hiểu mỗi món gồm những gì và tính ra bao nhiêu. Nên xem qua một lượt sau khi nhập.
- Có sản phẩm mới trên website thì khung tự có thêm ô. Món chỉ bán trên Shopee cũng có ô, khi đã bán được trong 90 ngày (từ 0.27.1).
- Danh sách **Nên điền trước** ở đầu tab gọi tên các ô còn trống của hàng đã bán, ô ảnh hưởng nhiều doanh số nhất đứng đầu (từ 0.27.1).

Chỉ người quản trị xem được giá vốn, lãi lỗ và nhận định.

### 19.2. ROAS hòa vốn và nhận định (từ 0.19.0)

```text
Còn lại trước quảng cáo = phần đơn không bị hủy × (Shopee thực trả − giá vốn − đóng gói)
ROAS hòa vốn            = 1 ÷ còn lại trước quảng cáo
```

Tiền Shopee thực trả và tỷ lệ hủy lấy từ đơn thật của shop trong 90 ngày, bỏ 14 ngày gần nhất. Shop cần ít nhất 10 đơn trong kỳ.

**Thuế trên tiền nạp quảng cáo** (từ 0.28.0). Nạp 1.000.000 ₫ thì Shopee thu 1.080.000 ₫: 8% thuế GTGT tới hết 31/12/2026, từ 01/01/2027 là 10% nếu Nhà nước không kéo dài mức giảm. Báo cáo và ROAS của Shopee chỉ ghi phần chưa thuế. Shop không được khấu trừ thuế này thì nó là chi phí thật, mức hòa vốn cao thêm đúng bấy nhiêu phần trăm (6,00 thành 6,48). Chọn cách tính ở **Shopee Sync → Quảng cáo → tab Giá vốn**, phần **Thuế trên tiền nạp quảng cáo**:

| Cách | Plugin làm gì |
|---|---|
| Tự động (mặc định) | Tính khi thấy Shopee khấu trừ thuế trên đơn của shop, là cách sàn làm với hộ kinh doanh và cá nhân. Không thấy thì không tính. Trang ghi rõ đang tính hay không |
| Tính 8%, Tính 10% | Luôn tính mức đó |
| Không tính | Shop kê khai theo phương pháp khấu trừ, được trừ thuế này |

Chưa chắc shop thuộc trường hợp nào thì hỏi kế toán.

Từ 0.27.1, mỗi món có mức hòa vốn theo tỷ lệ hủy của chính nó:

- Từ 10 đơn trong kỳ: chỉ dùng tỷ lệ hủy của món đó. Ít hơn thì trộn với tỷ lệ của shop, ví dụ 5 đơn là một nửa của món, một nửa của shop. Chưa có đơn nào thì dùng của shop.
- Quảng cáo của một món cũng bán được món khác. Phần doanh số đó tính theo mức trung bình của shop, đúng như khi tính lãi.
- Món đã có giá vốn mà 90 ngày qua chưa bán được thì giá vốn so theo giá đang bán trên Shopee, trang có ghi chú (từ 0.27.3).
- Món 90 ngày qua bán dưới 10 cái mà giá đang bán của các phân loại đó lệch trên 20% so với lúc bán thì cũng tính theo giá đang bán (từ 0.27.5). Bán từ 10 cái trở lên thì luôn theo giá bán thực tế.
- Mọi đơn của món đó trong kỳ đều bị hủy thì đơn, doanh số và ROAS Shopee báo cho quảng cáo của nó không được dùng để kết luận (từ 0.27.3).
- Tổng quan vẫn ghi mức trung bình của cả shop. Xem từng món ở **Shopee Sync → Quảng cáo → tab Chiến dịch**.

Sản phẩm Shopee phải có SKU khớp với website, hoặc tên và phân loại ghi rõ loại đá, cỡ đá, thì mới biết giá vốn. Dây trơn mắc xích, chấm bi chưa có SKU thì nhận theo tên kiểu dây và chiều dài, ví dụ "Dây mắc xích, 42cm" (từ 0.27.4). Trang ghi "không nhận ra" phân loại nào thì đặt SKU cho phân loại đó trên Shopee, không phải điền thêm giá vốn.

Từ 0.27.6 mọi tab dùng chung một bộ quy tắc, nên tab Chiến dịch, trang của từng chiến dịch, tab Đề xuất và lịch việc luôn nói cùng một điều. Mỗi chiến dịch có hai phần: **kết quả** đo được và **nhận định** nên làm gì.

| Kết quả | Nghĩa là |
|---|---|
| Có lãi | Trên mức hòa vốn, kể cả khi trừ sai số do ít đơn |
| Lỗ | Dưới mức hòa vốn, kể cả khi cộng sai số; hoặc tiêu nhiều lần tiền cho phép của một đơn mà không giữ được đơn nào |
| Chưa chắc | Còn lẫn quanh mức hòa vốn, hoặc chưa đủ đơn, đủ lượt bấm |
| Chưa rõ | Món chưa có giá vốn. ROAS đã dưới mức hòa vốn khi giá vốn bằng 0 thì vẫn là "Lỗ" |

| Nhận định | Khi nào |
|---|---|
| Giữ | Đang lãi hoặc chưa chắc, không có gì phải đổi |
| Thêm tiền | Đang lãi chắc chắn, tiêu gần hết ngân sách, còn đủ hàng, chưa chạm hạn mức shop đặt, đã chạy đủ 14 ngày và lần chỉnh gần nhất đã qua ít ngày. Thiếu một điều thì là "Giữ" và trang ghi vì sao chưa tăng |
| Sửa | Phải chỉnh mới có lãi, ví dụ ROAS mục tiêu thấp hơn mức hòa vốn |
| Chờ số | Mới đổi cài đặt hoặc mới chạy, để yên. Cài đặt cũ đã lỗ thì không thêm tiền, tới mốc dừng khẩn thì dừng |
| Dừng | Đang lỗ, đã tới mốc dừng khẩn, hoặc món hết hàng |
| Chạy lại, Để nghỉ | Dành cho chiến dịch tạm dừng. Đã dừng vì lỗ thì để nghỉ cho tới khi có người chỉnh cài đặt trong lúc nghỉ |

**ROAS mục tiêu thấp hơn mức hòa vốn** (từ 0.27.6): trang báo đỏ kèm mức nên nâng lên, và **Lịch việc theo ngày** có việc **Nâng ROAS mục tiêu** ở phần làm ngay. Chạy đúng mục tiêu như vậy cũng lỗ, nên không phải chờ máy học xong.

**Đổi cài đặt nhiều lần** (từ 0.27.6): đổi ROAS mục tiêu, cách đặt giá hay sản phẩm khi lần đổi trước chưa chạy đủ 21 ngày thì vẫn là một đợt thử. Cả đợt được xét chung, nên đổi đi đổi lại không làm mốc dừng khẩn đếm lại từ đầu. Chạy đủ 21 ngày với cài đặt mới thì chỉ xét bằng số của cài đặt mới.

Nhận định không theo khoảng ngày đang chọn.

### 19.3. AI phân tích và đề xuất (từ 0.20.0, viết lại ở 0.27.0)

1. Nhập giá vốn trước (mục 19.1). Chưa có giá vốn thì mức hòa vốn chỉ là mức thấp nhất (coi giá vốn bằng 0): plugin chỉ chắc được chiến dịch nào lỗ, chưa chắc được chiến dịch nào lãi.
2. Mở **Shopee Sync → Quảng cáo → tab Đề xuất**, khung **Sản phẩm chủ lực**, chọn 1 tới 8 món shop muốn dồn sức rồi lưu. Không chọn thì AI tự đề xuất.
3. Bấm **Phân tích ngay**. Thường mất 3–10 phút, thanh trên cùng ghi đang ở bước mấy.
4. Muốn chạy tự động thì bật **AI phân tích** ở tab Thiết lập: mỗi sáng sau 6 giờ, một lần, khi số liệu trong ngày đã về đủ. Có đề xuất mới thì plugin báo qua email.

**Bốn bước phân tích**

| Bước | Làm gì |
|---|---|
| Trước khi hỏi AI | Plugin gửi kèm các quy định của Shopee đã đối chiếu với trang chính thức (mục 19.10) và tính sẵn từ số của Shopee: ROAS và mức hòa vốn từng chiến dịch, tiền mỗi đơn với mức tối đa được phép, tỷ lệ bấm và tỷ lệ mua so với cả shop, phần ngân sách đã dùng, tỷ lệ hủy, số liệu đủ hay chưa, và những hướng xử lý hợp với số đó |
| 1. Đọc thị trường | AI đọc kết quả tìm web và báo cáo Tavily, rút ra giá món tương tự, nhu cầu, khách mua, quy định và tin mới. Ý không có nguồn, giá hay mức phí không có trong trang nào thì plugin bỏ. Chưa bật nguồn web nào thì bỏ qua bước này |
| 2. Đánh giá từng chiến dịch | Đang chạy, chờ chạy, tạm dừng đều có nhận định; tìm gốc rễ |
| 3. Lập kế hoạch | Món chủ lực, món nên chạy và cài đặt, khách mục tiêu, thị trường, các dịp |
| 4. Đối chiếu | Plugin so từng căn cứ, mốc ROAS, ngân sách, ngày với dữ liệu, gửi chỗ sai cho AI sửa một lượt. Chỗ nào vẫn sai thì plugin thay bằng số của mình và ghi rõ |

**Trang Đề xuất, từ trên xuống:** kết luận và gốc rễ; **Việc cần làm** (đề xuất chờ quyết định, rồi lịch việc theo ngày); **Sản phẩm chủ lực**; **Đánh giá từng chiến dịch**; **Nên chạy quảng cáo sản phẩm nào** (mỗi món một phiếu cài đặt); các thẻ đề xuất; **Chính sách Shopee và tin ảnh hưởng quảng cáo**; **Khách mục tiêu**; **Thị trường và đối thủ**; **Phân tích chi tiết**. Nhãn **AI** là nhận định của AI, nhãn **Quy tắc** là plugin tự kết luận từ số liệu.

**Mốc dừng khẩn** (từ 0.27.2): chiến dịch chưa chứng minh có lãi có thêm một mốc ở cột **Ngày xem lại và mốc quyết định**.

```text
Tiền tối đa cho một đơn = giá trị trung bình một đơn ÷ ROAS hòa vốn
Mốc dừng khẩn           = 3 × tiền tối đa cho một đơn, làm tròn tới 1.000 ₫
```

- Tiền đã tiêu đếm từ hôm sau ngày có đơn quảng cáo gần nhất. Đổi ROAS mục tiêu, cách đặt giá hoặc sản phẩm thì đếm lại từ lần đổi đầu tiên của đợt thử, không phải từ lần đổi gần nhất (từ 0.27.6). Chạy lại sau khi nghỉ từ 7 ngày thì đếm lại từ hôm sau; nghỉ ngắn hơn thì đếm tiếp. Đổi ngân sách thì không đếm lại.
- Đơn quảng cáo của chính món đó mà đều bị hủy thì không tính là có đơn (từ 0.27.3). Trang ghi rõ Shopee báo bao nhiêu đơn.
- Tới mốc mà không có đơn nào: dòng đó chuyển đỏ, **Lịch việc theo ngày** có việc **Dừng khẩn**. Nên tạm dừng ngay, không đợi ngày xem lại. Plugin không tự dừng.
- Số tính lại mỗi khi mở trang, nên nhập thêm giá vốn hay tiền đóng gói thì mốc đổi theo.

Mức hòa vốn lệch từ 5% so với lúc phân tích thì đầu trang có khung nhắc bấm **Phân tích ngay**, vì phần chữ của AI vẫn theo mức cũ. Riêng dòng "Số liệu" và cài đặt gợi ý của từng món luôn theo số hôm nay; món nay không nên chạy nữa thì tự chuyển sang danh sách "Chưa nên chạy" (từ 0.27.5).

**Cài đặt đổi sau lần phân tích** (từ 0.27.6): đầu trang có khung ghi chiến dịch nào đổi gì, và lời AI viết trước đó được thay bằng nhận định plugin tính từ số hôm nay. Làm đúng như bản phân tích khuyên thì không báo. Chỉ đổi ngân sách thì lời AI vẫn dùng được, dòng đó có thêm ghi chú. Đề xuất đang chờ mà cài đặt đã đổi thì tự hết hạn; đề xuất chưa hợp với số hôm nay thì chuyển xuống khung **Đề xuất chưa làm được hôm nay** kèm lý do.

**Bước phân tích bị ngắt** (từ 0.27.6), ví dụ do website đang cập nhật plugin: trang nói ngay đứt ở bước nào và cho bấm **Phân tích ngay** để làm tiếp. Các bước đã xong trong 2 giờ gần đây không phải làm lại. Đang bật chạy tự động thì plugin tự làm tiếp.

**Chiến dịch được mở hoặc chạy lại sau lần phân tích** (từ 0.27.3): đầu trang gọi tên chiến dịch, dòng của nó hiện kết luận plugin tính từ số hôm nay, không hiện lời AI viết lúc trước. Shop không tự mở thì vào Kênh Người Bán xem những ai đang có quyền quản lý quảng cáo.

**Chiến dịch lỗ được chạy lại** (từ 0.27.4), kết quả 90 ngày trước vẫn được dùng:

| Cài đặt lúc chạy lại | Plugin kết luận |
|---|---|
| Y như cũ, hoặc chỉ đổi ngân sách | Vẫn là lỗ. AI chỉ được chọn Dừng hoặc Sửa |
| Đã đổi ROAS mục tiêu, cách đặt giá hoặc sản phẩm | Được chạy thử tới 21 ngày, không thêm tiền, có ghi cài đặt cũ lỗ bao nhiêu. Tới mốc dừng khẩn thì dừng |

Mức hòa vốn đã gồm phần đơn bị hủy, nên mốc giữ hay dừng luôn so với ROAS Shopee ghi. AI so với "ROAS sau khi bỏ đơn hủy" thì plugin bắt sửa hoặc viết lại mốc.

Mỗi thẻ đề xuất ghi thứ tự, viền màu theo loại việc (vàng: tạm dừng; xanh lá: chạy lại, mở mới; xanh dương: đổi ngân sách, ROAS; xám: việc cần làm), bảng thông số hiện tại và đề xuất, **Vì sao**, **Các bước**, **Căn cứ**, **Rủi ro**. Căn cứ là số plugin tự tra trong dữ liệu theo chỗ AI chỉ ra. Số nào trong lời giải thích không thấy trong dữ liệu thì có cảnh báo.

Plugin loại đề xuất vi phạm quy tắc, và ghi rõ lý do ở cuối bản phân tích:

| Quy tắc | Vì sao |
|---|---|
| Đổi ngân sách, ROAS tối đa 20% mỗi lần; cách nhau ít nhất 7 ngày | Khuyến nghị của Shopee, đổi nhiều là máy học lại |
| Không chỉnh chiến dịch trong 7 ngày học (tạm dừng thì được, có nhắc) | Số liệu chưa ổn định |
| ROAS mục tiêu không dưới hòa vốn, không quá 125% mức cao nhất Shopee gợi ý | Dưới là lỗ, quá cao thì quảng cáo không hiện |
| Ngân sách từ 100.000 ₫ mỗi ngày | Mức thấp nhất của Shopee từ 05/01/2026 |
| Không tăng tiền cho chiến dịch đang lỗ hoặc đã tới mốc dừng khẩn | – |
| Không vượt hạn mức ở tab Thiết lập | – |
| Không mở chiến dịch cho món đã có chiến dịch đang chạy hoặc tạm dừng | Tự giành khách của mình |
| Không mở chiến dịch cho món plugin xếp **Chưa chạy vội** hoặc **Không chạy** | Số liệu cho thấy dễ lỗ: hòa vốn quá cao, điểm thấp, hết hàng |
| Hẹn ngày bắt đầu thì phải có ngày kết thúc | Không có ngày kết thúc thì Shopee cho chạy ngay hôm duyệt |

Đề xuất quá 3 ngày chưa quyết định thì hết hạn. Bài phân tích mới thay các đề xuất chưa quyết định của bài cũ.

AI nhận số liệu quảng cáo cả đời từng chiến dịch, doanh số, giá vốn, tồn kho, khuyến mãi, trang bán trên Shopee, và kết quả tìm kiếm web nếu bật (mục 19.8 và 19.9). **Không** nhận đơn hàng hay thông tin người mua. Sửa lời dặn ở **Shopee Sync → Cấu hình AI → Sửa lời dặn → Phân tích quảng cáo**; lời dặn đã sửa từ bản trước 0.27.0 nên trả về mặc định, vì bản mới dặn theo bốn bước. WP-CLI: `wp opalina-shopee sync ads-advice`.

### 19.4. Ghi lên Dịch vụ Hiển thị Shopee (từ 0.20.0)

Mặc định tắt. Chưa bật thì mỗi đề xuất có phần **Cách làm trong Kênh Marketing**; làm xong bấm **Tôi đã tự chỉnh** để plugin theo dõi kết quả.

**Bật:** tab Thiết lập, đặt **trần chi mỗi ngày** và **ngân sách cao nhất mỗi chiến dịch**, đánh dấu **Ghi lên Shopee**, bấm Lưu. Nên thử với một đề xuất nhỏ trước, rồi xem lại trong Kênh Marketing.

Khi bấm **Duyệt và áp dụng lên Shopee**, plugin:

1. Đọc lại chiến dịch từ Shopee. Có ai vừa chỉnh thì dừng, không ghi đè.
2. Kiểm lại quy tắc và hạn mức với số mới.
3. Gửi một lần, kèm mã chống trùng.
4. Đọc lại để đối chiếu. Đúng mới ghi **Đã áp dụng**. Shopee chưa cập nhật thì ghi **Đang đối chiếu** và kiểm lại trong 3 giờ.

Làm được: tạm dừng, chạy lại, đổi ngân sách, đổi ROAS mục tiêu, mở chiến dịch GMV Max cho một sản phẩm. Không làm: xóa, dừng hẳn, sửa từ khóa, GMV Max toàn shop. Mục **Đã quyết định** có nút **Trả về số cũ**, và so 7 ngày trước với 7 ngày sau.

Plugin không tự áp dụng đề xuất nào khi chưa có người bấm duyệt.

### 19.5. Nối Hermes agent (từ 0.20.0)

Hermes đọc được mọi thứ AI của plugin đọc, thêm số từng ngày, từng giờ, từng sản phẩm trong khoảng bất kỳ, rồi nộp đề xuất vào cùng tab Đề xuất.

1. Tab **Thiết lập → Kết nối Hermes agent**, bấm **Tạo khóa cho Hermes**. Khóa chỉ hiện một lần.
2. Thêm vào `~/.hermes/.env`:

   ```text
   OPALINA_AGENT_KEY=oplagent_...
   ```

3. Thêm vào `~/.hermes/config.yaml`:

   ```yaml
   mcp_servers:
     opalina:
       url: "https://opalina.vn/wp-json/opalina-shopee/v1/agent/mcp"
       headers:
         X-Opl-Token: "${OPALINA_AGENT_KEY}"
       timeout: 120
   ```

4. Khởi động lại Hermes (hoặc gõ `/reload-mcp`), rồi bảo: *Đọc get_guide và get_dossier của opalina, phân tích quảng cáo rồi nộp bằng submit_analysis.*
5. Chạy mỗi sáng: `/cron add "0 8 * * *" "Đọc get_guide và get_dossier của opalina, phân tích quảng cáo rồi nộp bằng submit_analysis"`

| Công cụ | Làm gì |
|---|---|
| `get_guide` | Đặc thù của Opalina, cách phân tích, nghĩa các khóa, cấu trúc phải nộp. Chính là lời dặn "Phân tích quảng cáo" |
| `get_dossier` | Toàn bộ hồ sơ, hoặc từng phần |
| `get_daily`, `get_hourly`, `get_sales` | Số chi tiết trong khoảng ngày bất kỳ, tối đa 800 ngày |
| `get_history` | Phân tích cũ, đề xuất cũ và kết quả |
| `submit_analysis` | Nộp bài; trả về đề xuất nào bị loại, chỗ nào không khớp số liệu (`problems`) để sửa rồi nộp lại |

- Khóa này khác khóa của bot kế toán: không đọc được báo cáo kế toán, và khóa bot kế toán không vào được đây.
- Hermes không có công cụ nào để sửa quảng cáo. Đề xuất của Hermes đi qua đúng các quy tắc ở 19.3 và chờ người duyệt.
- Báo 403: Cloudflare đang chặn Hermes. Thêm luật bỏ qua cho đường dẫn `/wp-json/opalina-shopee/v1/agent/mcp`. Báo sai kiểu nội dung khi kết nối: thêm `skip_preflight: true` dưới `url`.
- Chạy cả AI của plugin lẫn Hermes được, bài nộp sau thay đề xuất chưa duyệt của bài trước. Nên chọn một bên cho việc chạy mỗi sáng.

### 19.6. Lịch sử dài hơn 6 tháng (từ 0.20.0)

Shopee chỉ trả số liệu quảng cáo của **6 tháng gần nhất** qua API, đây là giới hạn ghi trong tài liệu của họ. Ba cách để có lịch sử dài hơn:

- **Plugin giữ mãi** phần đã lấy, nên sau một năm sẽ có đủ một năm.
- **Nhập tệp**: tab **Từng tháng**, tải báo cáo CSV từ Kênh Marketing, mỗi tháng một tệp. Lùi được bao xa tùy Kênh Marketing cho chọn ngày tới đâu. Tệp chỉ có tổng của kỳ, không có từng ngày. Kỳ chồng lên phần plugin đã có thì không nhận, để khỏi cộng đôi.
- **Đơn hàng cả shop** đã có sẵn tới 24 tháng, dùng để xem mùa nào, loại đá nào bán mạnh.

### 19.7. Sự kiện và chiến dịch của Shopee (từ 0.20.0)

Mỗi ngày một lần plugin hỏi Shopee từng sản phẩm đang nằm trong khuyến mãi nào, do sàn hay do shop tổ chức. Shopee chỉ trả khuyến mãi **đang chạy và sắp tới**, nên plugin ghi lại để so về sau; các chương trình trước ngày cập nhật 0.20.0 không có.

Bảng **Trong chương trình của Shopee có cần chạy quảng cáo không?** so những ngày sản phẩm ở trong chương trình với những ngày khác trong 60 ngày: đơn tự nhiên tăng mà ROAS quảng cáo dưới hòa vốn thì khuyên nghỉ quảng cáo tới hết chương trình. Cần ít nhất 3 ngày trong chương trình.

Shopee không có API cho biết các chương trình đang mở đăng ký, nên plugin không nhắc được việc đăng ký.

### 19.8. Phân tích sâu, tra cứu thị trường, đơn nghi phá (từ 0.21.0)

**Bật tra cứu thị trường.**

1. Trong 9Router → Media Providers → Web Fetch & Search, bật một công cụ tìm kiếm (Tavily, Exa, TinyFish hoặc SearXNG) và nhập khóa của công cụ đó ngay trong 9Router.
2. Mở **Shopee Sync → Cấu hình AI**, ô **Tra cứu thị trường**, nhập tên công cụ, ví dụ `tavily`, hoặc tên combo đã tạo trong 9Router. Bấm **Test** cạnh ô, rồi **Lưu**.
3. Mở **Shopee Sync → Quảng cáo → Đề xuất**, bấm **Phân tích ngay**.

Plugin dùng cùng khóa 9Router của Cấu hình AI, gọi `/v1/search`. Mỗi ngày tìm một lần, tối đa 11 câu: giá của tối đa 4 sản phẩm (món chủ lực trước, rồi món tốn tiền quảng cáo nhất, rồi món điểm cao), xu hướng trang sức năm nay, năm sau và 2 dòng hàng bán nhiều nhất, đợt sale ngày đôi tới và 2 dịp tặng quà tới. Câu tìm chỉ có tên sản phẩm và từ khóa thị trường; trang của chính shop bị bỏ. Giá lấy từ đoạn trích của kết quả tìm, nên chỉ để tham khảo. Nguồn AI dẫn chỉ giữ được khi đúng là trang công cụ tìm đã trả về. Hermes đọc được kết quả tìm của ngày hôm đó qua `get_dossier` (phần `market`).

**Điểm "nên chạy quảng cáo"** ở bảng Sản phẩm nên chạy bắt đầu từ 50 rồi cộng trừ theo từng lý do, ghi ngay trong bảng:

| Lý do | Điểm |
|---|---|
| Quảng cáo của chính món đó: ROAS dưới nửa mức hòa vốn | −30 |
| ROAS dưới hòa vốn, hoặc trên hòa vốn | −20 hoặc +20 (ít đơn thì −10, +5) |
| Tiêu từ 200.000 ₫ mà không ra đơn | −20 |
| Tỷ lệ mua trên lượt bấm thấp hoặc cao hơn cả shop (từ 100 lượt bấm) | −10 hoặc +8 |
| Mỗi chỗ trang bán còn thiếu (tên dưới 50 ký tự, dưới 5 ảnh, không video, mô tả dưới 300 ký tự, dưới 3 thuộc tính) | −4 |
| Trang bán đủ | +5 |
| ROAS hòa vốn so với mức Shopee gợi ý; số bán 90 ngày; đánh giá; tồn kho; nhãn nên chạy của Shopee | cộng trừ như trước |

Chưa có giá vốn thì hòa vốn lấy mức thấp nhất có thể của chính món đó, coi như giá vốn bằng 0. Quảng cáo cũ đã đủ số liệu để kết luận là lỗ, tính cả sai số do ít đơn, thì điểm không quá 30 (từ 0.27.1). **Độ tin cậy** Cao khi đã có giá vốn và đủ số (ít nhất 3 đơn quảng cáo, hoặc 10 món bán trong 90 ngày); Vừa khi có một trong hai; Thấp khi thiếu cả hai. Điểm Thấp chỉ nên dùng để chọn món chạy thử với ngân sách nhỏ.

**Đơn nghi đặt để phá.** Bảng ở cuối tab Đề xuất xếp các tài khoản chỉ đặt rồi hủy, chưa nhận đơn nào:

| Mức | Khi nào |
|---|---|
| Cao | Hủy từ 3 đơn; hoặc tên gần giống tài khoản khác và có từ 2 đơn; hoặc vừa đặt dồn vừa có tên gần giống |
| Vừa | Tên gần giống và đơn lớn; hoặc từ 2 đơn, trong đó từ 2 đơn lớn |
| Thấp, cần xem thêm | Một đơn COD lớn |

Đơn lớn là từ gấp đôi giá trị trung bình của đơn được nhận. Đặt dồn là từ 3 đơn cách nhau dưới 20 phút. Tên gần giống là hai tài khoản trở lên còn giống hệt nhau sau khi bỏ số, dấu chấm, gạch dưới, và phần còn lại dài từ 4 chữ cái. Shopee không cho app biết lượt bấm quảng cáo của ai, nên plugin không tìm được bấm ảo. **Thư soạn sẵn gửi Shopee** chỉ có tài khoản mức Cao và Vừa; đọc lại trước khi gửi qua Kênh Người Bán → Hỗ trợ. Tên tài khoản chỉ hiện với người có quyền xem người mua; không có quyền thì thư chỉ có mã đơn.

### 19.9. Nguồn web của AI và nghiên cứu nâng cao (từ 0.22.0)

Dưới nút **Phân tích ngay** ở Shopee Sync → Quảng cáo → Đề xuất có hai dòng cho biết AI đang đọc web từ đâu.

| Dòng | Cho biết |
|---|---|
| Tìm kiếm web qua 9Router | Công cụ đang chọn ở ô Tra cứu thị trường; 9Router đang có công cụ nào (plugin tự dò qua `/v1/models/web`, nhớ 6 giờ); lần tìm gần nhất được mấy câu, lỗi gì. Chọn công cụ mà 9Router chưa có kết nối thì báo **Chưa dùng được**. |
| Nghiên cứu nâng cao (Tavily Research) | Tắt hay mức nào, mấy lần mỗi tuần; đang có báo cáo chủ đề nào, ngày nào, bao nhiêu nguồn, tốn bao nhiêu credit; lần tới từ ngày nào; Tavily đã dùng bao nhiêu credit (nhiều khóa thì có mấy khóa, đang dùng khóa nào, cộng còn bao nhiêu). |

**Hai mức đọc web khác nhau thế nào.**

| | Tìm kiếm (9Router) | Nghiên cứu nâng cao (Tavily Research) |
|---|---|---|
| Cách làm | Plugin hỏi tối đa 13 câu, giữ vài đoạn trích của mỗi câu | Tavily tự đặt nhiều câu tìm, đọc cả trang, so các nguồn rồi viết báo cáo có số nguồn |
| Bao lâu một lần | Mỗi ngày | 1, 2 hoặc 3 lần mỗi tuần, không bao giờ hai ngày liền nhau |
| Đi qua | 9Router, khóa 9Router | Thẳng api.tavily.com, khóa Tavily |
| Credit Tavily | 1 credit mỗi câu (nếu công cụ là Tavily) | mini 4–110, pro 15–250 credit mỗi lần |

Nhận định về từng chiến dịch (lãi, lỗ, nên dừng hay thêm tiền) dựa trên số của chính shop, nên không cần web. Web giúp phần quy định mới, phí sàn, so giá với đối thủ, xu hướng và kế hoạch cho các dịp. Nên bật cả hai.

**Số lần nghiên cứu mỗi tuần (từ 0.28.0).** Ở **Shopee Sync → Cấu hình AI**, ô **Số lần nghiên cứu mỗi tuần**. Chọn 2 hoặc 3 lần thì mỗi lần hỏi một chủ đề, thay phiên nhau, nên mỗi chủ đề được đọc kỹ hơn và dữ liệu không dồn vào một lúc:

| Số lần | Chủ đề | Hai lần cách nhau ít nhất |
|---|---|---|
| 1 (mặc định) | Một báo cáo chung cho mọi chủ đề | 7 ngày |
| 2 | Chính sách Shopee và tin tức; Đối thủ, khách mua và xu hướng | 3 ngày |
| 3 | Chính sách Shopee và tin tức; Đối thủ và khách mua; Xu hướng và các dịp sắp tới | 2 ngày |

- Trong 7 ngày bất kỳ không bao giờ quá số lần đã chọn, kể cả khi bấm **Phân tích ngay** nhiều lần.
- AI đọc tất cả báo cáo còn mới cùng lúc, nguồn được đánh số chung một dãy.
- Lần hỏng không tính vào số lần, 6 giờ sau mới thử lại.
- Chủ đề chính sách ưu tiên đọc các trang chính thức của Shopee.

**Tốn bao nhiêu credit.** Trang Cấu hình AI tính theo báo cáo thật của shop và báo khi các khóa đang có không đủ. Báo cáo pro shop đã gặp tốn 224 credit, vậy mỗi tháng khoảng 960 credit cho 1 lần mỗi tuần, 1.920 cho 2 lần, 2.880 cho 3 lần, chưa kể phần tìm kiếm hằng ngày. Một tài khoản miễn phí có 1.000 credit mỗi tháng, nên dùng pro 2–3 lần mỗi tuần thì cần thêm khóa của tài khoản Tavily khác hoặc gói trả phí. Hết credit thì nghiên cứu tạm dừng, phân tích vẫn chạy với báo cáo cũ.

**Bật nghiên cứu nâng cao.**

1. Lấy khóa ở app.tavily.com → API Keys (bắt đầu bằng `tvly-`). Có thể dùng chung khóa đã nhập trong 9Router.
2. Mở **Shopee Sync → Cấu hình AI**, ô **Nghiên cứu nâng cao**, chọn mức **mini** hoặc **pro** và số lần mỗi tuần, dán khóa vào ô **Khóa Tavily**. Hoặc khai báo trong wp-config.php: `define( 'OPL_SHOPEE_TAVILY_KEY', 'tvly-...' );`.
3. Bấm **Lưu**, rồi **Test cả nhóm** ở nhóm **Tra cứu thị trường**: plugin dò công cụ của 9Router, thử một câu tìm qua công cụ đã chọn, kiểm khóa Tavily và số credit.
4. Mở **Shopee Sync → Quảng cáo → Đề xuất**, bấm **Phân tích ngay**. Lần đầu chờ thêm tối đa 4 phút (pro: 7 phút) để Tavily viết xong. Chưa xong thì lần phân tích sau lấy báo cáo, không tốn thêm credit.

**Nhiều khóa Tavily (từ 0.22.1).** Dán thêm khóa ở ô **Thêm khóa Tavily** (nhiều khóa một lần, cách nhau bằng dấu phẩy hoặc dấu cách; tối đa 10). Bảng khóa ghi 4 ký tự cuối, credit đã dùng và còn lại, khóa đang dùng, khóa vừa bị từ chối; nút **Xóa** bỏ từng khóa. Mục **Khi có nhiều khóa** chọn cách dùng:

| Cách | Plugin làm gì |
|---|---|
| Dùng một khóa tới khi gần hết credit rồi mới đổi (mặc định) | Trước mỗi lần nghiên cứu đọc credit còn lại của các khóa (nhớ 10 phút). Khóa đang dùng còn ít hơn một lần nghiên cứu (bằng số credit báo cáo trước cùng mức đã tốn, chưa có thì lấy mức cao nhất Tavily ghi) thì chuyển sang khóa còn đủ; không khóa nào đủ thì thử khóa còn nhiều nhất. |
| Xoay vòng | Mỗi lần nghiên cứu dùng khóa kế tiếp khóa lần trước, để credit giảm đều. Khóa đã biết hết credit thì bỏ qua. |

Cách nào cũng vậy: Tavily từ chối khóa (hết credit, gọi quá dày, khóa sai) thì chuyển ngay sang khóa kế tiếp trong cùng lần, khóa bị từ chối 6 giờ sau mới được thử trước các khóa khác. Nhật ký ghi khóa nào bị từ chối, khóa nào viết báo cáo (chỉ bằng 4 ký tự cuối). Credit chỉ cộng dồn khi các khóa thuộc **các tài khoản Tavily khác nhau**; nhiều khóa của cùng một tài khoản dùng chung credit của tài khoản đó. Trong wp-config.php: `define( 'OPL_SHOPEE_TAVILY_KEY', 'tvly-aaa,tvly-bbb' );`.

Tùy chủ đề của lần đó, câu hỏi gửi Tavily có tên rút gọn của tối đa 6 sản phẩm (món chủ lực trước, rồi món tốn tiền quảng cáo nhất, rồi món điểm cao) cùng giá đang bán, các dòng hàng chính, năm nay và năm sau, đợt sale ngày đôi tới và 2 dịp tặng quà tới. Không có tên shop, đơn hàng hay người mua. Báo cáo hiện ở tab Đề xuất, trong khung Thị trường và đối thủ, bấm để mở; danh sách nguồn đánh số đúng như số [n] trong báo cáo. Lỗi (hết credit, khóa sai) thì 6 giờ sau mới thử lại. Hermes đọc được các báo cáo còn mới qua `get_dossier` (phần `market.research`).

### 19.10. Chính sách Shopee và tin ảnh hưởng quảng cáo (từ 0.28.0)

Khung này ở **Shopee Sync → Quảng cáo → tab Đề xuất**, có hai phần:

- **Tin và quy định mới** do AI rút ra từ kết quả tìm web và báo cáo Tavily: chuyện gì, ngày nào, ảnh hưởng gì tới shop, nên làm gì. Nhãn **Có trang chính thức** là có nguồn của Shopee hoặc cơ quan nhà nước; **Báo, blog** thì nên kiểm lại trước khi làm theo.
- **Bảng quy định đã đối chiếu**: bảy quy định quyết định quảng cáo tốn bao nhiêu và cài đặt nào chạy được, kèm trang chính thức và ý nghĩa **Với shop hôm nay** tính từ số của shop. Có từ sẵn trong plugin, không tốn credit, chưa bật nguồn web vẫn có.

| Quy định | Trang chính thức |
|---|---|
| GMV Max tính tiền theo lượt hiển thị, từ 29/05/2026 | [ads.shopee.vn/learn/faq/396/2283](https://ads.shopee.vn/learn/faq/396/2283) |
| Bảy ngày đầu không chỉnh; ROAS mục tiêu không quá 125% mức gợi ý cao nhất | [banhang.shopee.vn/edu/article/26970](https://banhang.shopee.vn/edu/article/26970) |
| Mỗi lần đổi ROAS mục tiêu tối đa 20% | [ads.shopee.vn/learn/faq/398/1824](https://ads.shopee.vn/learn/faq/398/1824) |
| Bảo vệ ROAS: chỉ hoàn tiền khi có từ 25 đơn quảng cáo mỗi tuần, từ 14/09/2026 | [ads.shopee.vn/learn/terms-and-conditions/2019](https://ads.shopee.vn/learn/terms-and-conditions/2019) |
| Tối ưu Giá thầu Ngày Sale tự hạ ROAS mục tiêu tới 30% | [ads.shopee.vn/learn/faq/398/2082](https://ads.shopee.vn/learn/faq/398/2082) |
| Thuế GTGT trên tiền nạp quảng cáo | [banhang.shopee.vn/edu/article/25329](https://banhang.shopee.vn/edu/article/25329) |
| GMV Max chỉ trả tiền cho đơn hoàn tất, đang thử theo lời mời | [ads.shopee.vn/learn/terms-and-conditions/2377](https://ads.shopee.vn/learn/terms-and-conditions/2377) |

AI chỉ được nói về quy định và phí dựa trên bảng này, tin đã có nguồn và báo cáo nghiên cứu. Trang chính thức mới hơn mà nghiên cứu tìm được thì dùng trang mới. Bảng ghi ngày đối chiếu gần nhất; quá 120 ngày thì trang nhắc xem lại trang nguồn.

**Điểm "nên chạy" tính theo hàng bán thật.** Shopee tính cho quảng cáo mọi đơn đặt trong vài ngày sau lượt bấm, kể cả đơn mua món khác và đơn bị hủy sau đó. Khi số đơn quảng cáo báo nhiều hơn số món chính món đó bán được cùng kỳ (không tính đơn hủy), plugin thu số đơn, ROAS và tỷ lệ mua lại theo tỷ lệ đó rồi mới chấm, và ghi rõ trong bảng.
