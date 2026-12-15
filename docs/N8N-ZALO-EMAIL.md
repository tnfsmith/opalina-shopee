# Gửi báo cáo kế toán vào nhóm Zalo và email bằng n8n

Luồng n8n mẫu: [`n8n-bao-cao-ke-toan.json`](n8n-bao-cao-ke-toan.json). Luồng lấy file Excel của **lần xuất cho kế toán** (các ngày đã chốt sổ chưa gửi), gửi vào nhóm Zalo qua **Zalo Bot chính thức** và gửi email kèm file, rồi ghi nhận lần xuất trên website. Không ngày nào bị gửi hai lần hay bị sót, vì website giữ mốc lần xuất (xem `TELEGRAM-BOT.md` mục 7).

## 1. Vì sao chọn Zalo Bot chính thức, không dùng Zalo cá nhân

| Cách | Gửi file Excel vào nhóm | Rủi ro | Ghi chú |
|---|---|---|---|
| **Zalo Bot chính thức** (Zalo Bot Creator) | Có, API `sendFile` (xlsx tới 50 MB) | Không ảnh hưởng tài khoản cá nhân | Tính năng nhóm đang ở giai đoạn beta. Gói miễn phí: 3 bot, 3.000 tin/tháng, 3 nhóm. |
| Email | Có | Thấp | Kế toán có bản lưu để đối chiếu khi xuất hóa đơn. |
| Telegram (bot hiện có) | Có | Thấp | Kế toán không dùng Telegram. Giữ nguyên làm kênh của chủ shop. |
| Zalo cá nhân qua node `n8n-nodes-ultimate` | Có | **Cao** | Dùng API không chính thức (`zca-js`), trái điều khoản Zalo; tài khoản có thể bị khóa. Node đóng mã (mã đã làm rối), giữ toàn quyền phiên Zalo và cần khóa API n8n. Chỉ nên dùng với tài khoản Zalo phụ, không dùng tài khoản chính. |

## 2. Khóa API bot trên website

n8n dùng cùng khóa `oplbot_…` với bot Telegram (website chỉ có một khóa bot). Dùng lại khóa đang đặt trong Worker Telegram. Nếu không còn giữ khóa này mà bấm **Tạo lại khóa**, khóa cũ hết hiệu lực: phải đặt lại `OPL_TOKEN` của Worker Telegram (`npx wrangler secret put OPL_TOKEN`).

## 3. Tạo Zalo Bot và đưa vào nhóm kế toán

1. Trong Zalo, tìm OA **Zalo Bot Manager** → **Tạo bot** (mở Zalo Bot Creator). Tên bot bắt đầu bằng "Bot", ví dụ `Bot Opalina Báo cáo`. Token bot được gửi qua tin nhắn Zalo. Không gửi token cho ai.
2. Mời bot vào nhóm: mở **Zalo Bot Creator** trên điện thoại → chọn bot → mục **Mời Bot vào nhóm** → chia sẻ link vào nhóm kế toán. **Trưởng nhóm** (hoặc phó nhóm) bấm link trong nhóm và xác nhận **Thêm Bot vào Nhóm**. Không thấy mục này nghĩa là Zalo chưa mở tính năng nhóm cho bot đó; khi đó dùng email trước.
3. Lấy chat id (bot chưa đặt webhook thì `getUpdates` mới chạy):
   - Nhắn riêng cho bot một câu bất kỳ, rồi trên server chạy:
     ```bash
     curl -s -X POST "https://bot-api.zaloplatforms.com/bot<TOKEN>/getUpdates"
     ```
     `result.message.chat.id` (`chat_type` là `PRIVATE`) là **zaloTestChatId**.
   - Trong nhóm kế toán, gõ `@` chọn tên bot và nhắn một câu, rồi chạy lại lệnh trên. Lấy `chat.id` của tin có `chat_type` là `GROUP`: đó là **zaloGroupChatId** (không dùng `from.id`, đó là người nhắn).
   - Mỗi lần gọi trả về một tin; gọi lại nếu chưa thấy tin cần tìm.

Bot chỉ nhận tin trong nhóm khi được nhắc tên (@) hoặc được trả lời; tin nhắn khác của nhóm bot không đọc được.

## 4. Nhập luồng vào n8n

1. n8n → **Workflows → Import from File** → chọn `n8n-bao-cao-ke-toan.json`. Không cần cài community node nào.
2. **Credentials → Add credential → Header Auth**: tên `Opalina bot API (X-Opl-Token)`, Name `X-Opl-Token`, Value là khóa `oplbot_…`. Chọn credential này ở 4 node HTTP gọi website (Xem lần xuất, Giữ chỗ lần xuất, Tải file Excel, Ghi nhận trên website).
3. **Credentials → SMTP**: máy chủ mail của anh. Chọn ở node **Gửi email** và **Email cho chủ shop**.
4. Mở node **Cấu hình**, điền `zaloBotToken`, `zaloGroupChatId`, `zaloTestChatId`, `emailFrom`, `emailTo` (kế toán), `ownerEmail` (anh). Để trống phần nào thì kênh đó không gửi.
5. **Chạy thử**: để `testMode: true`, bấm **Execute workflow**. Luồng lấy file kế toán của hôm qua, gửi vào chat riêng của anh với bot và vào `ownerEmail`, **không** ghi nhận lần xuất. Anh nhận thêm email kết quả chạy thử.
6. Thử xong: đổi `testMode: false`, **Save**, bật **Active**. Từ đó luồng chạy lúc 8:15 và 11:15 (giờ Việt Nam) và mỗi khi website báo chốt sổ.

## 5. Báo n8n ngay khi chốt sổ (không bắt buộc)

Website chốt sổ tự động 30 phút một lần khi đã đồng bộ đủ. Để kế toán nhận file ngay khi chốt:

1. Trong n8n, mở node **Website báo đã chốt sổ**, chép **Production URL**.
2. Website: **Shopee Sync → Cài đặt → API cho bot → Báo n8n khi chốt sổ**, dán địa chỉ, bấm **Lưu và gửi thử**. Kết quả "n8n trả HTTP 200" là được (luồng phải đang Active). Tin gửi thử cũng làm luồng chạy: nếu còn ngày đã chốt chưa gửi, luồng gửi chúng như bình thường.

Tin báo chỉ gồm các ngày vừa chốt, không có số liệu đơn hàng:

```json
{ "event": "accounting.days_closed", "site": "https://opalina.vn/", "shop_id": 123456,
  "dates": ["2026-12-14"], "from": "2026-12-14", "to": "2026-12-14", "closed_through": "2026-12-14",
  "sent_at": 1797300000, "version": "0.11.0" }
```

Header `X-Opl-Signature: sha256=<hex>` là HMAC-SHA256 của thân yêu cầu (nguyên văn), khóa ký là SHA-256 dạng hex của khóa `oplbot_…`. Luồng mẫu không bắt buộc kiểm chữ ký: tin báo chỉ làm n8n xem có lần xuất mới hay không, còn file vẫn phải lấy bằng khóa API. Muốn kiểm thì bật **Raw Body** ở node Webhook và tính HMAC trên đúng các byte nhận được.

Website không gửi tin báo khi chưa có khóa API bot. Mỗi lần gửi được ghi ở **Đồng bộ → Nhật ký** (kênh `accounting`).

## 6. Cách luồng tránh gửi trùng

- Lịch 8:15/11:15 và tin báo chốt sổ có thể chạy gần nhau: lượt sau thấy đang có chỗ giữ (hoặc hết ngày chưa gửi) thì dừng.
- Gửi được ít nhất một kênh (Zalo hoặc email) thì lần xuất được ghi là đã gửi. Cả hai đều lỗi thì bỏ chỗ giữ, lượt sau gửi lại; anh nhận email cảnh báo.
- n8n dừng giữa chừng thì chỗ giữ tự bỏ sau 15 phút.
- Bot Telegram vẫn gửi file theo từng ngày như cũ, độc lập với lần xuất. Website ghi người xuất là `n8n (Zalo + email)`.

## 7. Xử lý sự cố

| Hiện tượng | Cách xử lý |
|---|---|
| Node Xem lần xuất báo 401 | Khóa trong credential sai hoặc đã tạo khóa mới. |
| Không có gì được gửi | Bình thường khi không có ngày đã chốt chưa xuất. Xem **Báo cáo → Kế toán → Xuất cho kế toán** trên website. |
| Zalo trả lỗi 431/432/433 | Địa chỉ file, định dạng hoặc kích thước không hợp lệ (tối đa 50 MB khi tải lên). |
| Zalo trả lỗi về chat id | Sai `zaloGroupChatId`, hoặc bot đã bị xóa khỏi nhóm. Lấy lại chat id ở mục 3. |
| Email không đi | Kiểm tra credential SMTP và hộp thư rác của kế toán. |
| Gửi thử webhook báo lỗi 404 | Luồng chưa Active, hoặc dán nhầm Test URL. |
