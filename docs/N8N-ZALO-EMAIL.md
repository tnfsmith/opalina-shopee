# Gửi báo cáo kế toán vào nhóm Zalo (và email nếu muốn) bằng n8n

Luồng n8n mẫu: [`n8n-bao-cao-ke-toan.json`](n8n-bao-cao-ke-toan.json). Luồng lấy các ngày của **lần xuất cho kế toán** (các ngày đã chốt sổ chưa gửi), gửi **mỗi ngày một tin** vào nhóm Zalo Kế toán bằng **tài khoản Zalo cá nhân** qua community node [`n8n-nodes-ultimate`](https://www.npmjs.com/package/n8n-nodes-ultimate), rồi ghi nhận lần xuất trên website. Website giữ mốc lần xuất (xem `TELEGRAM-BOT.md` mục 7), nên không ngày nào bị sót.

Email là **tùy chọn và đang tắt** (mục 6).

## 1. Tin gửi vào nhóm: cùng mẫu với bot Telegram

Mỗi ngày đã chốt sổ và có phát sinh là một tin, kèm file `shopee-ke-toan-YYYY-MM-DD.xlsx` (đúng file của `/accounting/file?date=`). Nội dung tin dựng giống `accountingCaption()` trong `telegram-worker.js`:

```
📊 Báo cáo kế toán Shopee 12/12/2026
Shop: <tên shop>
✅ Đã chốt sổ
• Hóa đơn: 3 – 12.500.000 ₫
• Hủy trước giao: 1 – -450.000 ₫
• Giao thất bại: 0
• Trả hàng: 0
```

- Nhãn và số liệu lấy từ `/accounting?date=` (`summary.*.label/count/amount`). Số tiền chỉ hiện khi số lượng lớn hơn 0, định dạng `12.500.000 ₫`.
- Ngày không có phát sinh thì **không nhắn**, như bot Telegram (`NOTIFY_EMPTY` mặc định tắt). Ngày đó vẫn được tính là đã xuất.
- Node **Gửi Zalo** gửi **tin chữ thường** (`captionText`, **Message Format = Plain Text**) và file trong **cùng một node**: **Attachment Type = Binary Data**, field `data`, File Name `{{ $json.fileName }}`. Không tách tin và file ra hai node.

## 2. Chuẩn bị

1. **Community node**: n8n → **Settings → Community nodes** → cài `n8n-nodes-ultimate`. Node này dùng API Zalo không chính thức; dùng tài khoản Zalo nào là do chủ shop chọn và chịu trách nhiệm.
2. **Phiên Zalo của tài khoản gửi**: đăng nhập một lần bằng QR theo hướng dẫn của node (chủ tài khoản tự quét). Sau đó mọi node Zalo trong luồng đăng nhập bằng **phiên đã lưu**: bật **Select a custom credential by ID**, ô **User ID or Phone** là `{{ $('Cấu hình').first().json.zaloAccount }}`.
3. Tài khoản gửi phải **đã ở trong nhóm Kế toán**.
4. **Khóa API bot trên website**: n8n dùng cùng khóa `oplbot_…` với bot Telegram. Nếu bấm **Tạo lại khóa**, khóa cũ hết hiệu lực: phải đặt lại `OPL_TOKEN` của Worker Telegram (`npx wrangler secret put OPL_TOKEN`).

## 3. Nhập luồng vào n8n

1. n8n → **Workflows → Import from File** → chọn `n8n-bao-cao-ke-toan.json`.
2. **Credentials → Add credential → Header Auth**: tên `Opalina bot API (X-Opl-Token)`, Name `X-Opl-Token`, Value là khóa `oplbot_…`. Chọn credential này ở 5 node HTTP gọi website: Xem lần xuất, Giữ chỗ lần xuất, Đọc báo cáo ngày, Tải file Excel, Ghi nhận trên website.
3. Ở 2 node **Lấy nhóm Zalo** và **Danh sách nhóm Zalo**, bật **Lấy Thông Tin Nhóm** để danh sách có tên nhóm.
4. Mở node **Cấu hình** và điền:

| Khóa | Ý nghĩa |
|---|---|
| `testMode` | `true` = chạy thử (mục 4). `false` = gửi thật vào nhóm Kế toán và ghi nhận lần xuất. |
| `zaloAccount` | ID phiên Zalo của tài khoản gửi. |
| `zaloGroupName` | Một phần tên nhóm Kế toán. Luồng đọc danh sách nhóm của tài khoản gửi và chọn nhóm có tên chứa chuỗi này. |
| `zaloGroupThreadId` | Điền để ép đúng một ID nhóm (nên điền khi chạy thật). Để trống thì tự tìm theo tên. |
| `zaloTestThreadId`, `zaloTestThreadType` | Nơi nhận bản chạy thử (`0` = chat 1-1, `1` = nhóm). ID này phải lấy từ **danh sách bạn bè/nhóm của chính tài khoản gửi** (node User → `getAllFriends`, hoặc Group → `getAllGroups`), không phải ID phiên của tài khoản nhận. |
| `emailEnabled` … `ownerEmail` | Email tùy chọn (mục 6). |
| `exportLabel` | Tên hiện ở cột **Người xuất** trên website. |

**Tìm ID nhóm**: bấm **Execute workflow** ở nhánh riêng **Tìm ID nhóm Zalo (bấm chạy riêng)**. Node **Danh sách nhóm Zalo** trả về `groups[].groupId` và `groups[].name`. Nhánh này chỉ đọc danh sách, không gửi gì.

## 4. Chạy thử và bật chạy thật

1. Đặt `testMode: true`, bấm **Execute workflow**. Luồng lấy báo cáo kế toán của **hôm qua**, gửi một tin (kể cả khi ngày đó không phát sinh) tới `zaloTestThreadId`, thêm dòng `🧪 Bản chạy thử, chưa gửi vào nhóm Kế toán. Nhóm sẽ nhận: <tên nhóm> (ID …)` để soát nhóm đích. **Không** giữ chỗ, **không** ghi nhận lần xuất.
2. Kiểm tra trong Zalo: tin đủ các dòng, xuống hàng đúng, file `.xlsx` đi kèm mở được.
3. Đổi `testMode: false`, lưu, bấm **Publish**. Từ đó luồng chạy lúc 8:15 và 11:15 (giờ Việt Nam) và mỗi khi website báo chốt sổ (mục 5).

Khi `testMode: false`, bấm **Execute workflow** cũng là **gửi thật** vào nhóm Kế toán và ghi nhận lần xuất.

## 5. Báo n8n ngay khi chốt sổ (không bắt buộc)

Website chốt sổ tự động 30 phút một lần khi đã đồng bộ đủ. Để kế toán nhận file ngay khi chốt:

1. Trong n8n, mở node **Website báo đã chốt sổ**, chép **Production URL**.
2. Website: **Shopee Sync → Cài đặt → API cho bot → Báo n8n khi chốt sổ**, dán địa chỉ, bấm **Lưu và gửi thử**. Kết quả "n8n trả HTTP 200" là được (luồng phải đã Publish). Tin gửi thử cũng làm luồng chạy: nếu còn ngày đã chốt chưa gửi, luồng gửi chúng như bình thường.

Tin báo chỉ gồm các ngày vừa chốt, không có số liệu đơn hàng:

```json
{ "event": "accounting.days_closed", "site": "https://opalina.vn/", "shop_id": 123456,
  "dates": ["2026-12-14"], "from": "2026-12-14", "to": "2026-12-14", "closed_through": "2026-12-14",
  "sent_at": 1797300000, "version": "0.11.0" }
```

Header `X-Opl-Signature: sha256=<hex>` là HMAC-SHA256 của thân yêu cầu (nguyên văn), khóa ký là SHA-256 dạng hex của khóa `oplbot_…`. Luồng mẫu không bắt buộc kiểm chữ ký: tin báo chỉ làm n8n xem có lần xuất mới hay không, còn số liệu và file vẫn phải lấy bằng khóa API. Muốn kiểm thì bật **Raw Body** ở node Webhook và tính HMAC trên đúng các byte nhận được.

Website không gửi tin báo khi chưa có khóa API bot. Mỗi lần gửi được ghi ở **Đồng bộ → Nhật ký** (kênh `accounting`).

## 6. Email: tùy chọn, mặc định tắt

Luồng không gửi email nào khi `emailEnabled: false` (mặc định). Hai node **Gửi email** và **Email cho chủ shop** cũng để **Deactivated**, nên luồng Publish được mà không cần credential SMTP.

Bật email:

1. Trong **Cấu hình**: `emailEnabled: true`, điền `emailTo` (kế toán, nhiều địa chỉ cách nhau dấu phẩy), `emailFrom`, và `ownerEmail` nếu muốn nhận bản chạy thử và email cảnh báo khi gửi lỗi.
2. **Credentials → SMTP**: máy chủ mail của shop. Chọn ở node **Gửi email** và **Email cho chủ shop**.
3. Chuột phải từng node → **Activate**.

Email dùng cùng tiêu đề và nội dung với tin Zalo (dạng chữ thường), kèm cùng file.

## 7. Cách luồng tránh gửi trùng và không sót ngày

- Mỗi lượt chạy thật: xem lần xuất (`GET /exports`) → giữ chỗ (`POST /exports`, trả về `dates[]`) → gửi từng ngày → **xác nhận** (`/exports/commit`) khi mọi ngày đều xong, hoặc **bỏ chỗ** (`/exports/release`, kèm lý do) khi có ngày gửi lỗi.
- Một ngày tính là xong khi: không có phát sinh (không nhắn), hoặc Zalo gửi được, hoặc email gửi được (khi bật).
- Có ngày lỗi thì cả lần xuất được bỏ chỗ để lượt sau gửi lại. Ngày đã gửi được trong lượt lỗi có thể bị **gửi lại** ở lượt sau; chấp nhận như vậy để không bao giờ sót ngày.
- Lịch 8:15/11:15 và tin báo chốt sổ có thể chạy gần nhau: lượt sau thấy đang có chỗ giữ (hoặc hết ngày chưa gửi) thì dừng.
- n8n dừng giữa chừng thì chỗ giữ tự bỏ sau 15 phút.
- Bot Telegram của shop (chế độ **Tự gửi buổi sáng**) cũng dùng lần xuất này từ Shopee Sync 0.11.0. Hai bên dùng chung một lần xuất: mỗi ngày đã chốt chỉ đi qua bên giữ chỗ trước (n8n khi website báo chốt sổ hoặc lúc 8:15, bot từ 8:00). Kế toán nhận qua Zalo thì tắt **Tự gửi buổi sáng** trong `/ketoan` của bot. Bot mẫu `telegram-worker.js` không dùng lần xuất: nó gửi file từng ngày, độc lập với luồng này.

## 8. Xử lý sự cố

| Hiện tượng | Cách xử lý |
|---|---|
| Node Xem lần xuất báo 401 | Khóa trong credential sai hoặc đã tạo khóa mới. |
| Không có gì được gửi | Bình thường khi không có ngày đã chốt chưa xuất, hoặc các ngày đó không có phát sinh. Xem **Báo cáo → Kế toán → Xuất cho kế toán** trên website. |
| Lần xuất bị bỏ chỗ, lý do "Không thấy nhóm nào có tên chứa …" | Tài khoản gửi chưa ở trong nhóm, `zaloGroupName` không khớp, hoặc chưa bật **Lấy Thông Tin Nhóm**. Điền `zaloGroupThreadId` để ép ID nhóm. |
| Lỗi đăng nhập Zalo | Phiên hết hạn hoặc bị đăng xuất: đăng nhập lại phiên của tài khoản gửi bằng QR. |
| Tin Zalo hiện cả thẻ `<b>`, `<br>` | Node **Gửi Zalo** đang gửi `captionHtml`: đổi Message thành `{{ $json.captionText }}`, Format = Plain Text. |
| Gửi Zalo báo lỗi mã **114** (tham số không hợp lệ), không tới người nhận | Sai ID nơi nhận hoặc sai Type. ID phải lấy từ danh sách bạn bè/nhóm **của tài khoản 708** (`getAllFriends` / `getAllGroups`); Type `0` = chat 1-1, `1` = nhóm. |
| `Header name must be a valid HTTP token ["Opalina bot API (X-Opl-Token)"]` | Credential Header Auth điền nhầm tên credential vào ô **Name**. Ô Name phải đúng `X-Opl-Token`. |
| Email không đi | Chưa bật (mục 6), hoặc credential SMTP sai; xem hộp thư rác của kế toán. |
| Gửi thử webhook báo lỗi 404 | Luồng chưa Publish, hoặc dán nhầm Test URL. |

## 9. Lỗi đã gặp khi triển khai (12/2026) và cách tránh

Ghi lại các lỗi Claude đã làm khi dựng luồng này, để lần sau không lặp lại:

1. **Sai ô Name của credential**: điền tên credential `Opalina bot API (X-Opl-Token)` vào ô **Name** của Header Auth, n8n báo `Header name must be a valid HTTP token`. Ô Name phải là `X-Opl-Token`; tên credential là chỗ khác.
2. **Đoán sai "chưa kết bạn"**: khi tin không tới tài khoản nhận thử, Claude kết luận hai tài khoản chưa kết bạn mà không kiểm tra. Thực tế đã kết bạn và nhắn bình thường. Phải đọc lỗi thật (mã 114) và kiểm tra dữ liệu trước khi kết luận.
3. **Sai ID người nhận thử**: dùng ID phiên của chính tài khoản nhận, trong khi Zalo cấp **ID khác nhau theo từng tài khoản nhìn**. Lấy ID từ danh sách bạn bè/nhóm của tài khoản gửi (708) thì gửi được ngay.
4. **Tự đổi cách gửi khi chưa được đồng ý**: chuyển tin sang HTML rồi Plain Text, tách tin và file ra hai node. Đúng cách là một node `sendMessage` có **Attachment Binary Data**, tin chữ thường. Đổi công cụ hoặc cách làm phải hỏi chủ shop trước.
5. **Mở URL `/rest/` của n8n trong trình duyệt** làm phiên đăng nhập n8n bị thoát. Chỉ thao tác qua giao diện editor.
6. **Chạy thử từ trình duyệt của Claude** bị "Lost connection to the server", nên chủ shop tự bấm Execute khi test.

Kiểm tra số liệu khi chuyển production (15/12/2026): ngày 14/12 luồng đọc ra 0 hóa đơn, 0 hủy, 0 giao thất bại, 0 trả hàng, khớp **Báo cáo → Kế toán – hóa đơn hằng ngày** trên website (đã chốt sổ tự động lúc 00:48 15/12). Ngày đó có 1 đơn mới nhưng bị hủy ngay trong ngày trước khi xuất hóa đơn, nên đúng quy tắc không phát sinh chứng từ.
