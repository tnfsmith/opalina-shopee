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
| Quyền API | Shop, Product, Order, Payment, Returns (chỉ cần quyền đọc) |

Redirect URL Domain phải trùng **chính xác** với **Settings → General → WordPress Address (URL)** của site, kể cả `https` và có hay không có `www`. Shopee sẽ chuyển về `https://opalina.vn/wp-admin/admin-post.php?action=opl_shopee_callback`; nếu domain lệch, Shopee báo lỗi redirect khi kết nối shop.

### 2.2. Form Go-Live (Console → App → Go Live)

| Ô trong form | Điền |
|---|---|
| Live version of your business product's URL | `https://opalina.vn/wp-admin/admin.php?page=opl-shopee` |
| Test Username / Test Password (không bắt buộc) | Để trống. Nếu Shopee yêu cầu thì tạo tài khoản xem báo cáo tạm thời (xem bên dưới), duyệt xong thì xóa. |
| Brief Introduction (≤ 500 ký tự) | Đoạn tiếng Anh bên dưới (474 ký tự). |
| Your client user interface screenshot | Ảnh trang **Shopee Sync → Tổng quan** và **Đơn hàng** đã có dữ liệu Sandbox. |
| Test Redirect URL Domain | Giữ như mục 2.1. |
| Live Redirect URL Domain | `https://opalina.vn` (cùng quy tắc với mục 2.1). |
| Does this App require buyer PII access? | **Bật** nếu muốn lưu đủ tên, SĐT, địa chỉ người mua; khi đó phải khai IP máy chủ (mục 2.5). Không cần thì tắt. |
| IP Address Whitelist | Bắt buộc khi bật quyền PII ở trên: IP máy chủ website (mục 2.5). |

Brief Introduction:

```text
Opalina Shopee Sync is a private, in-house WordPress/WooCommerce plugin used only by Opalina's own Shopee shop on our website opalina.vn. It syncs our shop info, products, orders, escrow/income and returns into our own database for sales reporting and SKU/stock matching, and updates the stock of products we select from our WooCommerce stock. It never changes listings, prices, orders or shipping. API keys and tokens are stored encrypted, and only our staff can access it.
```

Bản giới thiệu trước 0.14.0 ghi plugin chỉ đọc ("It is read-only… never changes… stock"). App đã duyệt với đoạn cũ thì cập nhật lại đoạn này trong Console **trước khi** bật đồng bộ tồn kho (mục 16).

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

Lịch sử được quét ngược từng khoảng 15 ngày (giới hạn của Shopee) cho tới khi Shopee không trả dữ liệu nữa. Tiến độ xem ở **Shopee Sync → Đồng bộ**. Shop nhiều đơn có thể mất vài giờ.

Khoảng nào Shopee từ chối 3 lần thì được bỏ qua. Plugin ghi lại mốc cuối của khoảng mới nhất bị bỏ, vì từ mốc đó trở về trước có thể thiếu đơn. Sổ kế toán không cho lùi ngày bắt đầu sổ về trước mốc này. Khi 6 khoảng liền nhau bị từ chối, plugin dừng quét và ghi "Shopee không trả dữ liệu trước …". Muốn thử lại thì bấm **Quét lại từ đầu**; mốc cũ được xóa theo.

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

## 7. Chuyển từ Sandbox sang Live

1. Sau khi Go-Live được duyệt, lấy **Live Partner ID** và **Live Partner Key** trong Console. Nhập vào khung **Live** rồi bấm **Lưu thông tin ứng dụng**.
2. Nếu đã bật quyền PII: kiểm tra IP Whitelist đã có IP máy chủ và đã bật (mục 2.5).
3. Bấm **Kết nối shop qua Shopee** trong khung Live, đăng nhập bằng tài khoản shop Opalina thật.
4. Khai báo Push (mục 2.3) nếu muốn.
5. Dữ liệu Sandbox vẫn nằm trong CSDL (theo shop_id riêng); báo cáo tự chuyển sang shop Live. Muốn dọn sạch thì dùng **Xóa dữ liệu đã đồng bộ** ở cuối trang Cài đặt, rồi để plugin tải lại.
6. Sổ kế toán tính riêng theo từng shop: sổ của shop Live bắt đầu từ ngày kết nối Live (xem mục 10 nếu muốn đổi ngày bắt đầu).

## 8. Phân quyền

| Quyền | Mặc định có | Cho phép |
|---|---|---|
| `opl_shopee_view_reports` | Administrator, Shop manager | Xem báo cáo, danh sách, xuất CSV/Excel, gọi REST API |
| `opl_shopee_view_buyer` | Administrator, Shop manager | Xem tên đăng nhập, tên, SĐT, địa chỉ người nhận, lời nhắn |
| `manage_options` | Administrator | Cài đặt, kết nối, chạy đồng bộ, xem nhật ký |

Gỡ `opl_shopee_view_buyer` khỏi một vai trò (ví dụ bằng plugin quản lý vai trò) thì người đó vẫn xem số liệu nhưng không thấy thông tin cá nhân. Nếu app chưa bật quyền PII và IP Whitelist (mục 2.5), Shopee chỉ trả về tên, SĐT, địa chỉ đã bị che.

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

## 11. Bot Telegram

Bot (chạy trên Cloudflare Workers) tự gửi file Excel kế toán mỗi sáng vào nhóm Telegram khi có phát sinh, và trả file theo lệnh `/baocao`, `/tonghop`. Bot dùng khóa API riêng tạo ở **Cài đặt → API cho bot**, chỉ đọc được các endpoint `/opalina-shopee/v1/bot/*`.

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

**Kiểm tra khóa**: **Shopee Sync → Cài đặt → Cập nhật plugin → Kiểm tra bản mới** (từ 0.14.0). Khóa sai, hết hạn hoặc thiếu quyền thì thẻ này ghi rõ lý do, và plugin gửi email cảnh báo.

**Cập nhật**: khi có bản mới, WordPress báo ở **Bảng tin → Cập nhật** và trang **Plugin** như plugin bình thường. Bấm **Cập nhật** một lần là WordPress tự tải và cài, không phải tải file về. Dữ liệu và cài đặt được giữ nguyên.

- Bản cập nhật chỉ hiện khi GitHub đã có **Release** với số phiên bản cao hơn bản đang cài. Từ 0.14.0, gộp phiên bản mới vào `main` là Release được tạo tự động sau vài phút, trừ khi tiêu đề phiên bản trong `CHANGELOG.md` ghi "chờ phát hành".
- WordPress tự kiểm tra hai lần mỗi ngày, nên thông báo có thể đến chậm vài giờ. Muốn thấy ngay, bấm **Kiểm tra bản mới** ở trang Cài đặt của plugin, hoặc **Bảng tin → Cập nhật → Kiểm tra lại** (từ 0.10.2). Với bản 0.10.1 trở về trước, nút này không bỏ qua bộ đệm: hoặc chờ, hoặc tải file `opalina-shopee-sync.zip` của Release rồi vào **Plugin → Cài mới → Tải plugin lên → Thay thế bản hiện tại**.

## 13. Checklist kiểm thử (Sandbox → Live)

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
- [ ] **Báo cáo → Kế toán**: hôm sau ngày có đơn thử, ngày đó tự chuyển sang "Đã chốt sổ"; file Excel mở được, có đơn ở trang "Xuất hóa đơn".
- [ ] Hủy một đơn thử đã nằm trong danh sách xuất HĐ: hôm sau đơn hiện ở trang "Hủy – Giao thất bại" với đúng **Ngày đã xuất HĐ**.
- [ ] Bot Telegram: `/trangthai` trả lời; `/baocao homqua` gửi file; sáng hôm sau bot tự gửi file khi có phát sinh.
- [ ] Live, nếu bật quyền PII: IP Whitelist đã bật; **Đồng bộ → Thông tin shop → Chạy ngay** không báo lỗi `Request Source IP`; đơn mới có đủ tên, SĐT, địa chỉ.
- [ ] Lặp lại với **Live**, đối chiếu doanh số 1 tháng với báo cáo của Seller Centre.
- [ ] Đồng bộ tồn kho (nếu dùng): làm đủ các bước chạy thử ở mục 16 với 1–2 SKU trước khi chọn thêm.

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
| Bot báo lỗi 401 hoặc "không trả JSON" | Xem mục Xử lý sự cố trong [`TELEGRAM-BOT.md`](TELEGRAM-BOT.md). |

Chi tiết lỗi nằm ở **Shopee Sync → Đồng bộ → Nhật ký**. Nhật ký không bao giờ chứa token hay Partner Key.

## 15. Gỡ plugin

Gỡ plugin mặc định **giữ** dữ liệu và cấu hình. Muốn xóa sạch thì trước khi gỡ, bật **Khi xóa plugin: Xóa toàn bộ bảng dữ liệu và cấu hình** trong Cài đặt.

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

1. Cập nhật đoạn giới thiệu app trong Console (mục 2.2), vì đoạn cũ ghi plugin không sửa tồn kho.
2. **Không bật nếu đã có phần mềm khác** (quản lý kho, đa kênh, plugin khác) trừ tồn Woo theo đơn Shopee hoặc ghi tồn lên Shopee. Hai bên cùng trừ thì tồn sai gấp đôi.
3. Sửa tồn Woo của các SKU định chọn cho đúng **số hàng còn bán được**: đếm hàng trong kho rồi trừ các đơn Shopee và đơn web chưa giao. Đơn đặt trước lúc bật không được plugin trừ, và nếu đơn đó hủy thì cũng không được cộng lại.
4. Nên đặt **Cài đặt → Chu kỳ đơn hàng** thành 5 phút, và bật push (mục 2.3) để đơn về nhanh.

### 16.2. Chạy thử với 1–2 SKU

1. Trang **Tồn kho**, đánh dấu 1–2 SKU ít bán, bấm **Chọn đồng bộ các SKU đã đánh dấu**.
2. Đặt **Giữ lại** 1 hoặc 2 sản phẩm. Xem cột **Shopee sẽ thành** có đúng ý không.
3. Đánh dấu ô xác nhận, bấm **Bật đồng bộ**.
4. Sau vài phút, mở Seller Center xem tồn của SKU đó. **Lịch sử tồn kho** phải có dòng **Ghi lên Shopee** (không có nếu hai bên vốn đã bằng nhau).
5. Sửa tồn Woo thêm 1, chờ vài phút, kiểm tra Shopee đổi theo.
6. Khi có đơn Shopee thật của SKU đó: lịch sử có dòng **Đơn Shopee trừ tồn Woo** đúng số lượng, và chỉ một lần. Nếu đơn hủy trước khi gửi: có dòng cộng lại.
7. Ổn vài ngày rồi mới chọn thêm. Nút **Chọn tất cả … SKU khớp** chọn hết các SKU còn lại.

Muốn dừng thì bấm **Tắt đồng bộ tồn kho**. Shopee giữ số hiện tại. Trong lúc tắt, đơn Shopee không trừ tồn Woo, nên trước khi bật lại phải làm lại bước 3 của mục 16.1.

### 16.3. Giới hạn cần biết

- **Vẫn có thể bán trùng sản phẩm cuối** khi khách web và khách Shopee mua cách nhau vài phút, vì hai bên cập nhật theo lượt. Số **Giữ lại** là để tránh việc này. Đơn Shopee đặt đúng vài giây plugin đang ghi có thể làm tồn Shopee cao hơn 1 cho tới lượt sau.
- **Một SKU nằm ở nhiều sản phẩm Shopee**: mỗi chỗ đều hiện đủ tồn Woo. Hãy chọn đồng bộ tất cả các dòng cùng SKU, vì dòng không chọn thì đơn của nó không trừ tồn Woo.
- **Đang khuyến mãi**: Shopee không cho đặt tồn thấp hơn phần đã giữ cho chương trình. Plugin ghi mức thấp nhất được phép và xem lại sau 6 giờ.
- **Không đồng bộ được**: SKU trống, SKU không có hoặc trùng ở Woo, sản phẩm Woo chưa bật quản lý số lượng, phân loại có nhiều kho trên Shopee, sản phẩm bị khóa. Lý do ghi ở cột Trạng thái.
- Bỏ chọn một SKU thì plugin thôi cả trừ lẫn cộng lại cho SKU đó, kể cả đơn đã trừ trước đó.
- **Xóa dữ liệu đã đồng bộ** không xóa danh sách SKU đã chọn và lịch sử tồn kho, để đơn tải lại không bị trừ lần hai.

WP-CLI: `wp opalina-shopee sync stock` chạy ngay một lượt.
