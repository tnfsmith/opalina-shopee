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
| `zaloGroupName` | Một phần tên nhóm Kế toán. Chỉ dùng khi chạy thử, để bản thử ghi tên nhóm sẽ nhận. |
| `zaloGroupThreadId` | ID nhóm Kế toán, **bắt buộc khi chạy thật**. Để trống thì luồng báo lỗi ngay ở node Cấu hình, trước khi giữ chỗ lần xuất. Luồng không đoán nhóm theo tên khi gửi thật: nhóm bị đổi tên, hoặc có nhóm khác trùng tên, thì file sẽ đi nhầm chỗ. |
| `zaloTestThreadId`, `zaloTestThreadType` | Nơi nhận bản chạy thử (`0` = chat 1-1, `1` = nhóm). ID này phải lấy từ **danh sách bạn bè/nhóm của chính tài khoản gửi** (node User → `getAllFriends`, hoặc Group → `getAllGroups`), không phải ID phiên của tài khoản nhận. |
| `emailEnabled` … `ownerEmail` | Email tùy chọn (mục 6). |
| `exportLabel` | Tên hiện ở cột **Người xuất** trên website. |
| `maxDaysPerRun` | Mỗi lượt gửi tối đa chừng này ngày (mặc định 7). Còn nhiều ngày hơn thì lượt sau gửi tiếp (mục 7). |

**Tìm ID nhóm**: điền ID phiên của tài khoản gửi vào ô **User ID or Phone** của node **Danh sách nhóm Zalo** (luồng mẫu để trống), rồi bấm **Execute workflow** ở nhánh riêng **Tìm ID nhóm Zalo (bấm chạy riêng)**. Node **Danh sách nhóm Zalo** trả về `groups[].groupId` và `groups[].name`. Nhánh này chỉ đọc danh sách, không gửi gì.

## 4. Chạy thử và bật chạy thật

1. Đặt `testMode: true`, bấm **Execute workflow**. Luồng lấy báo cáo kế toán của **hôm qua**, gửi một tin (kể cả khi ngày đó không phát sinh) tới `zaloTestThreadId`, thêm dòng `🧪 Bản chạy thử, chưa gửi vào nhóm Kế toán. Nhóm sẽ nhận: <tên nhóm> (ID …)` để soát nhóm đích. **Không** giữ chỗ, **không** ghi nhận lần xuất. Bản thử chỉ chạy khi bấm **Execute workflow**: lúc `testMode: true`, lịch 8:15/11:15 và tin báo chốt sổ không gửi gì.
2. Kiểm tra trong Zalo: tin đủ các dòng, xuống hàng đúng, file `.xlsx` đi kèm mở được.
3. Đổi `testMode: false`, lưu, bấm **Publish**. Từ đó luồng chạy lúc 8:15 và 11:15 (giờ Việt Nam), và mỗi khi website báo chốt sổ nếu bật **Gửi ngay khi chốt sổ** (mục 5).

Khi `testMode: false`, bấm **Execute workflow** cũng là **gửi thật** vào nhóm Kế toán và ghi nhận lần xuất.

## 5. Báo n8n ngay khi chốt sổ (không bắt buộc)

Website chốt sổ tự động 30 phút một lần khi đã đồng bộ đủ, nên sổ của hôm trước **thường chốt lúc 0–1 giờ sáng**. Báo ngay thì n8n gửi file cho kế toán vào giờ đó. Vì vậy từ Shopee Sync 0.13.0 ô **Gửi ngay khi chốt sổ** mặc định **tắt**: website giữ địa chỉ Webhook nhưng không báo gì, và n8n gửi các ngày đã chốt theo lịch 8:15 / 11:15 (không sót ngày nào, xem mục 7).

Muốn kế toán nhận file ngay khi chốt:

1. Trong n8n, mở node **Website báo đã chốt sổ**, đổi **Path** (luồng mẫu để `opl-ke-toan-DOI-THANH-CHUOI-NGAU-NHIEN`) thành một chuỗi ngẫu nhiên dài, lưu, rồi chép **Production URL**. Không dán địa chỉ này vào chat, issue hay repo; lỡ để lộ thì đổi Path và dán lại địa chỉ mới vào website.
2. Website: **Shopee Sync → Cài đặt → API cho bot → Báo n8n khi chốt sổ**, dán địa chỉ, đánh dấu **Gửi ngay khi chốt sổ**, bấm **Lưu và gửi thử**. Kết quả "n8n trả HTTP 200" là được (luồng phải đã Publish). Tin gửi thử cũng làm luồng chạy: nếu còn ngày đã chốt chưa gửi, luồng gửi chúng như bình thường.

Không muốn gửi giữa đêm nữa thì bỏ dấu **Gửi ngay khi chốt sổ** rồi bấm **Lưu**; không cần xóa địa chỉ.

Tin báo chỉ gồm các ngày vừa chốt, không có số liệu đơn hàng:

```json
{ "event": "accounting.days_closed", "site": "https://opalina.vn/", "shop_id": 123456,
  "dates": ["2026-12-14"], "from": "2026-12-14", "to": "2026-12-14", "closed_through": "2026-12-14",
  "sent_at": 1797300000, "version": "0.11.0" }
```

Header `X-Opl-Signature: sha256=<hex>` là HMAC-SHA256 của thân yêu cầu (nguyên văn), khóa ký là SHA-256 dạng hex của khóa `oplbot_…`. Luồng mẫu không bắt buộc kiểm chữ ký: tin báo chỉ làm n8n xem có lần xuất mới hay không, còn số liệu và file vẫn phải lấy bằng khóa API. Muốn kiểm thì bật **Raw Body** ở node Webhook và tính HMAC trên đúng các byte nhận được.

Website không gửi tin báo khi đang tắt **Gửi ngay khi chốt sổ** hoặc chưa có khóa API bot. Nút **Lưu và gửi thử** luôn gửi. Mỗi lần gửi được ghi ở **Đồng bộ → Nhật ký** (kênh `accounting`).

## 6. Email: tùy chọn, mặc định tắt

Luồng không gửi email nào khi `emailEnabled: false` (mặc định). Hai node **Gửi email** và **Email cho chủ shop** cũng để **Deactivated**, nên luồng Publish được mà không cần credential SMTP.

Bật email:

1. Trong **Cấu hình**: `emailEnabled: true`, điền `emailTo` (kế toán, nhiều địa chỉ cách nhau dấu phẩy), `emailFrom`, và `ownerEmail` nếu muốn nhận bản chạy thử và email cảnh báo khi gửi lỗi.
2. **Credentials → SMTP**: máy chủ mail của shop. Chọn ở node **Gửi email** và **Email cho chủ shop**.
3. Chuột phải từng node → **Activate**.

Email dùng cùng tiêu đề và nội dung với tin Zalo (dạng chữ thường), kèm cùng file.

## 7. Cách luồng tránh gửi trùng và không sót ngày

- Mỗi lượt chạy thật: xem lần xuất (`GET /exports`) → giữ chỗ (`POST /exports`, trả về `dates[]`) → gửi từng ngày → **xác nhận** (`/exports/commit`) khi mọi ngày đều xong, hoặc **bỏ chỗ** (`/exports/release`, kèm lý do) khi có ngày gửi lỗi.
- Mỗi lượt giữ chỗ tối đa `maxDaysPerRun` ngày (mặc định 7, gửi kèm `until` khi giữ chỗ) và nghỉ 4 giây sau mỗi tin Zalo, để tài khoản Zalo cá nhân không nhắn dồn dập (Zalo có thể khóa tài khoản gửi). Khi dồn nhiều ngày, ví dụ sau khi lùi ngày bắt đầu sổ, các lượt 8:15, 11:15 và tin báo chốt sổ gửi tiếp từng đợt; muốn gửi nhanh hơn thì bấm **Execute workflow** vài lần, cách nhau vài phút.
- Một ngày tính là xong khi: không có phát sinh (không nhắn), hoặc Zalo gửi được, hoặc email gửi được (khi bật).
- Có ngày lỗi thì cả lần xuất được bỏ chỗ để lượt sau gửi lại. Ngày đã gửi được trong lượt lỗi có thể bị **gửi lại** ở lượt sau; chấp nhận như vậy để không bao giờ sót ngày.
- Lịch 8:15/11:15 và tin báo chốt sổ có thể chạy gần nhau: lượt sau thấy đang có chỗ giữ (hoặc hết ngày chưa gửi) thì dừng.
- n8n dừng giữa chừng thì chỗ giữ tự bỏ sau 15 phút.
- **Dùng cùng bot Telegram được, không phải tắt bên nào.** Từ 16/12/2026, **Tự gửi buổi sáng** của bot gửi bản sao file từng ngày đã chốt và không ghi vào lần xuất, nên n8n vẫn gửi đủ các ngày qua Zalo. Bot chỉ ghi vào lần xuất khi người quản trị bấm **📤 Xuất từ lần trước**, hoặc đổi **📨 Cách tự gửi** trong `/ketoan` sang ghi vào sổ website. Ngày nào bot đã ghi thì n8n không gửi qua Zalo nữa, nên kế toán nhận qua Zalo thì để **Cách tự gửi** là bản sao từng ngày. Bot mẫu `telegram-worker.js` cũng không dùng lần xuất.

## 8. Xử lý sự cố

| Hiện tượng | Cách xử lý |
|---|---|
| Node Xem lần xuất báo 401 | Khóa trong credential sai hoặc đã tạo khóa mới. |
| Không có gì được gửi | Bình thường khi không có ngày đã chốt chưa xuất, hoặc các ngày đó không có phát sinh. Xem **Báo cáo → Kế toán → Xuất cho kế toán** trên website. |
| Lần xuất bị bỏ chỗ, lý do "Không thấy nhóm nào có tên chứa …" | Tài khoản gửi chưa ở trong nhóm, `zaloGroupName` không khớp, hoặc chưa bật **Lấy Thông Tin Nhóm**. Điền `zaloGroupThreadId` để ép ID nhóm. |
| Lỗi đăng nhập Zalo | Phiên hết hạn hoặc bị đăng xuất: đăng nhập lại phiên của tài khoản gửi bằng QR. |
| Tin Zalo hiện cả thẻ `<b>`, `<br>` | Node **Gửi Zalo** đang gửi `captionHtml`: đổi Message thành `{{ $json.captionText }}`, Format = Plain Text. |
| Gửi Zalo báo lỗi mã **114** (tham số không hợp lệ), không tới người nhận | Sai ID nơi nhận hoặc sai Type. ID phải lấy từ danh sách bạn bè/nhóm **của tài khoản gửi** (`getAllFriends` / `getAllGroups`); Type `0` = chat 1-1, `1` = nhóm. |
| `Header name must be a valid HTTP token ["Opalina bot API (X-Opl-Token)"]` | Credential Header Auth điền nhầm tên credential vào ô **Name**. Ô Name phải đúng `X-Opl-Token`. |
| Email không đi | Chưa bật (mục 6), hoặc credential SMTP sai; xem hộp thư rác của kế toán. |
| Chốt sổ xong nhưng n8n không chạy ngay | **Gửi ngay khi chốt sổ** đang tắt (mặc định). n8n gửi theo lịch 8:15 / 11:15. |
| Kế toán nhận file lúc nửa đêm | Bỏ dấu **Gửi ngay khi chốt sổ** (mục 5). |
| Gửi thử webhook báo lỗi 404 | Luồng chưa Publish, hoặc dán nhầm Test URL. |

## 9. Lỗi đã gặp khi triển khai (12/2026) và cách tránh

Ghi lại các lỗi Claude đã làm khi dựng luồng này, để lần sau không lặp lại:

1. **Sai ô Name của credential**: điền tên credential `Opalina bot API (X-Opl-Token)` vào ô **Name** của Header Auth, n8n báo `Header name must be a valid HTTP token`. Ô Name phải là `X-Opl-Token`; tên credential là chỗ khác.
2. **Đoán sai "chưa kết bạn"**: khi tin không tới tài khoản nhận thử, Claude kết luận hai tài khoản chưa kết bạn mà không kiểm tra. Thực tế đã kết bạn và nhắn bình thường. Phải đọc lỗi thật (mã 114) và kiểm tra dữ liệu trước khi kết luận.
3. **Sai ID người nhận thử**: dùng ID phiên của chính tài khoản nhận, trong khi Zalo cấp **ID khác nhau theo từng tài khoản nhìn**. Lấy ID từ danh sách bạn bè/nhóm của tài khoản gửi thì gửi được ngay.
4. **Tự đổi cách gửi khi chưa được đồng ý**: chuyển tin sang HTML rồi Plain Text, tách tin và file ra hai node. Đúng cách là một node `sendMessage` có **Attachment Binary Data**, tin chữ thường. Đổi công cụ hoặc cách làm phải hỏi chủ shop trước.
5. **Mở URL `/rest/` của n8n trong trình duyệt** làm phiên đăng nhập n8n bị thoát. Chỉ thao tác qua giao diện editor.
6. **Chạy thử từ trình duyệt của Claude** bị "Lost connection to the server", nên chủ shop tự bấm Execute khi test.

Kiểm tra số liệu khi chuyển production (15/12/2026): ngày 14/12 luồng đọc ra 0 hóa đơn, 0 hủy, 0 giao thất bại, 0 trả hàng, khớp **Báo cáo → Kế toán – hóa đơn hằng ngày** trên website (đã chốt sổ tự động lúc 00:48 15/12). Ngày đó có 1 đơn mới nhưng bị hủy ngay trong ngày trước khi xuất hóa đơn, nên đúng quy tắc không phát sinh chứng từ.

## 10. An toàn khi chạy thật

Luồng mẫu đã có sẵn các thiết lập dưới đây. Luồng đang chạy dựng từ bản mẫu trước thì sửa tay trong n8n, hoặc nhập lại luồng mẫu: chọn lại credential, điền lại **Cấu hình**, đổi Path webhook rồi tắt luồng cũ.

1. **Workflow Settings → Timezone** = `Asia/Ho_Chi_Minh`. Không đặt thì lịch `15 8,11 * * *` chạy theo múi giờ của máy chủ n8n (`GENERIC_TIMEZONE`, mặc định America/New_York: 20:15 và 23:15 giờ Việt Nam).
2. **Workflow Settings**: **Save successful production executions = Do not save**, **Save failed production executions = Save**, **Save manual executions = Do not save**. Mỗi lần chạy được lưu kèm file Excel, mã đơn, số tiền và danh sách nhóm Zalo của tài khoản gửi. Lần chạy lỗi vẫn được lưu để xem nguyên nhân.
3. Ở 5 node HTTP gọi website (Xem lần xuất, Giữ chỗ lần xuất, Đọc báo cáo ngày, Tải file Excel, Ghi nhận trên website): **Options → Redirects → Follow Redirects = tắt**. Nếu website bị chuyển hướng sang tên miền khác, n8n gửi kèm header `X-Opl-Token` tới đó, tức là lộ khóa bot.
4. Node **Gửi Zalo**: ô Message đúng là `{{ $json.captionText }}`, không có dấu cách phía trước (có thì mọi tin bắt đầu bằng khoảng trắng).
5. Website → **Cài đặt → API cho bot**: để tắt ô "File Excel gửi qua bot kèm tên đăng nhập, tên, SĐT, địa chỉ người nhận", vì nhóm Kế toán có người ngoài shop. Ô này áp dụng cho cả bot Telegram.
6. Community node `n8n-nodes-ultimate` do một người duy trì và chạy ngay trong n8n, nên đọc được mọi credential (khóa bot, SMTP). Chỉ bấm cập nhật node này sau khi xem bản mới thay đổi gì. Bật xác thực hai lớp (2FA) cho tài khoản n8n.
7. Khóa bot dùng chung với bot Telegram: bấm **Tạo lại khóa** thì phải đặt lại cả credential trong n8n và `OPL_TOKEN` của Worker.
