# Bot Telegram gửi báo cáo kế toán (Cloudflare Workers)

Bot lấy file Excel kế toán từ website rồi gửi vào nhóm Telegram:

- **Tự động mỗi sáng**: gửi file của ngày hôm qua khi ngày đó đã chốt sổ và có phát sinh (đơn mới cần xuất hóa đơn, hủy đơn, giao thất bại, trả hàng). Đến giờ cảnh báo mà chưa chốt sổ được thì bot nhắn lý do.
- **Theo lệnh**: `/baocao 12/12/2026` lấy file một ngày bất kỳ, `/tonghop 01/12 12/12` lấy báo cáo tổng hợp một khoảng ngày.

Bot chỉ **đọc** báo cáo. Khóa API của bot không đọc được dữ liệu nào khác của website và thu hồi được bất cứ lúc nào.

Mã Worker mẫu: [`telegram-worker.js`](telegram-worker.js).

## 1. Tạo khóa API trên website

1. Vào **Shopee Sync → Cài đặt → API cho bot**, bấm **Tạo khóa API**.
2. Khóa (dạng `oplbot_…`) **chỉ hiện một lần**. Chép ngay vào chỗ an toàn để bước 3 dùng. Website chỉ lưu mã băm SHA-256 của khóa.
3. Mất khóa thì bấm **Tạo lại khóa**: khóa cũ hết hiệu lực ngay. Không dùng bot nữa thì bấm **Thu hồi khóa**.

Ô **File Excel gửi qua bot kèm tên đăng nhập, tên, SĐT, địa chỉ người nhận** mặc định tắt. Chỉ bật khi kế toán cần các thông tin này để xuất hóa đơn. File gửi qua Telegram sẽ nằm trên máy chủ Telegram.

## 2. Tạo bot Telegram

1. Nhắn [@BotFather](https://t.me/BotFather): `/newbot`, đặt tên. BotFather trả về **token** của bot (dạng `123456:ABC…`). Không gửi token này cho ai.
2. Tạo nhóm Telegram cho kế toán (hoặc dùng nhóm có sẵn) rồi thêm bot vào nhóm.
3. Chat id của nhóm sẽ lấy ở bước 5 bằng lệnh `/chatid`.

## 3. Tạo Worker

Cần tài khoản Cloudflare (gói miễn phí là đủ) và Node.js để chạy `wrangler`.

```bash
npm create cloudflare@latest opl-shopee-bot -- --type=hello-world --lang=js
cd opl-shopee-bot
```

Chép nội dung `docs/telegram-worker.js` vào `src/index.js`. Sửa `wrangler.toml` (hoặc `wrangler.jsonc` tương ứng):

```toml
name = "opl-shopee-bot"
main = "src/index.js"
compatibility_date = "2026-12-01"

[triggers]
# 01:00 UTC = 08:00 giờ Việt Nam; 04:00 UTC = 11:00 giờ Việt Nam.
crons = ["0 1 * * *", "0 4 * * *"]

[[kv_namespaces]]
binding = "OPL_STATE"
id = "<id in ra ở lệnh tạo KV bên dưới>"
```

Tạo KV (để bot nhớ ngày đã gửi, không gửi trùng và tự gửi bù ngày bị lỡ):

```bash
npx wrangler kv namespace create OPL_STATE
```

Không muốn dùng KV thì xóa khối `[[kv_namespaces]]` và **chỉ để một cron** (`crons = ["0 1 * * *"]`). Khi đó bot chỉ gửi file của ngày hôm qua; nếu lúc đó chưa chốt sổ thì nhắn cảnh báo ngay.

Đặt các biến bí mật (mỗi lệnh sẽ hỏi giá trị, gõ vào terminal, không ghi vào file):

```bash
npx wrangler secret put WP_BASE            # https://opalina.vn
npx wrangler secret put OPL_TOKEN          # khóa oplbot_… ở bước 1
npx wrangler secret put TG_BOT_TOKEN       # token từ BotFather
npx wrangler secret put TG_WEBHOOK_SECRET  # chuỗi ngẫu nhiên tự đặt, ví dụ: openssl rand -hex 24
npx wrangler secret put TG_CHAT_ID         # tạm nhập 0, sửa ở bước 5
npx wrangler deploy
```

Lệnh deploy in ra địa chỉ Worker, ví dụ `https://opl-shopee-bot.<tên>.workers.dev`.

Biến tùy chọn (đặt trong Dashboard → Worker → Settings → Variables, hoặc `[vars]` trong `wrangler.toml`):

| Biến | Mặc định | Ý nghĩa |
|---|---|---|
| `WARN_HOUR` | `11` | Từ giờ này (giờ Việt Nam) trở đi, nếu hôm qua chưa chốt sổ thì bot nhắn cảnh báo (chỉ áp dụng khi có KV). |
| `NOTIFY_EMPTY` | (tắt) | Đặt `1` để bot vẫn nhắn "không có phát sinh" vào ngày không có đơn. |

## 4. Nối Telegram với Worker (webhook)

Chạy trên máy của anh (thay giá trị trong `<…>`):

```bash
curl -s "https://api.telegram.org/bot<TG_BOT_TOKEN>/setWebhook" \
  -d "url=https://opl-shopee-bot.<tên>.workers.dev/telegram" \
  -d "secret_token=<TG_WEBHOOK_SECRET>" \
  -d 'allowed_updates=["message"]'
```

Kết quả đúng: `{"ok":true,"result":true,"description":"Webhook was set"}`. Worker từ chối mọi yêu cầu không mang đúng `secret_token`.

## 5. Lấy chat id và chạy thử

1. Trong nhóm kế toán, gõ `/chatid`. Bot trả lời chat id (nhóm thường là số âm, dạng `-100…`).
2. Đặt lại biến: `npx wrangler secret put TG_CHAT_ID` → nhập chat id. Nhiều nơi nhận thì cách nhau dấu phẩy: `-1001234567890,987654321`.
3. Gõ `/trangthai` để xem bot đọc được website chưa, rồi `/baocao homqua`.

Bot chỉ trả lời các chat có trong `TG_CHAT_ID` (riêng `/chatid` thì trả lời mọi chat). Ai trong nhóm cũng dùng được lệnh, nên chỉ thêm bot vào nhóm có người được phép xem số liệu.

## 6. Lệnh của bot

| Lệnh | Việc làm |
|---|---|
| `/baocao` | File kế toán ngày hôm qua |
| `/baocao 12/12/2026` | File kế toán một ngày. Nhận `12/12/2026`, `12/12` (năm nay), `2026-12-12`, `homqua`, `homnay`. Ngày chưa chốt sổ thì file có chữ **tạm tính**. |
| `/tonghop` | Báo cáo tổng hợp 7 ngày tới hôm qua |
| `/tonghop 01/12/2026 12/12/2026` | Báo cáo tổng hợp từ ngày … đến ngày … (tối đa 366 ngày) |
| `/trangthai` | Ngày bắt đầu sổ, đã chốt đến ngày nào, lý do nếu hôm qua chưa chốt |
| `/chatid` | Xem chat id |

## 7. API cho bot

Gốc: `https://opalina.vn/wp-json/opalina-shopee/v1/bot`. Các yêu cầu đọc là `GET`; riêng ghi nhận lần xuất cho kế toán là `POST` (từ 0.11.0). Mọi yêu cầu gửi khóa trong header:

```bash
curl -H "X-Opl-Token: oplbot_..." "https://opalina.vn/wp-json/opalina-shopee/v1/bot/accounting?date=2026-12-12"
curl -H "X-Opl-Token: oplbot_..." -o bao-cao.xlsx "https://opalina.vn/wp-json/opalina-shopee/v1/bot/accounting/file?date=2026-12-12"
```

Header `Authorization: Bearer oplbot_...` cũng được chấp nhận. Không đặt khóa trên URL.

| Endpoint | Trả về |
|---|---|
| `/status` | Phiên bản plugin (`version`, từ 0.10.1), giờ máy chủ (`now`), shop, ngày bắt đầu sổ, ngày đã chốt gần nhất (`last_closed`), ngày mà mọi ngày từ ngày bắt đầu sổ tới đó đã chốt (`closed_through`, từ 0.11.0), ngày sẽ chốt tiếp, hôm qua đã sẵn sàng chốt chưa (kèm lý do), đơn hàng và trả hàng đã đồng bộ tới lúc nào (`synced_to.orders`, `synced_to.returns`, Unix time), tóm tắt lần xuất cho kế toán (`exports`, từ 0.11.0) |
| `/accounting?date=YYYY-MM-DD` | Báo cáo kế toán một ngày (mặc định hôm qua): trạng thái, số đơn và số tiền từng nghiệp vụ, danh sách sự kiện (tối đa 500), đường dẫn file |
| `/accounting/file?date=YYYY-MM-DD` | File Excel kế toán của ngày đó |
| `/accounting/days?from=…&to=…` | Trạng thái từng ngày (mặc định 7 ngày tới hôm qua, tối đa 62 ngày) |
| `/summary?from=…&to=…` | Tổng hợp theo ngày: đơn mới, hủy, giao thất bại, hoàn tiền (tối đa 366 ngày) |
| `/summary/file?from=…&to=…` | File Excel tổng hợp |
| `GET /exports` | Lần xuất cho kế toán: lần gần nhất, các ngày đã chốt chưa xuất, chỗ đang giữ, 10 lần gần nhất (từ 0.11.0) |
| `POST /exports` | Giữ chỗ lần xuất tiếp theo (từ 0.11.0) |
| `GET /exports/file?id=…` | File Excel của một lần xuất |
| `POST /exports/commit`, `POST /exports/release` | Xác nhận đã gửi file, hoặc bỏ chỗ khi gửi lỗi |

Ví dụ `/accounting`:

```json
{
  "shop": { "id": 123456, "name": "Opalina" },
  "date": "2026-12-12",
  "status": "closed",
  "provisional": false,
  "counted_at": null,
  "reason": "",
  "closed_at": 1797094800,
  "has_activity": true,
  "summary": {
    "invoice":         { "label": "Xuất hóa đơn", "count": 12, "amount": 3450000 },
    "cancel":          { "label": "Hủy đơn (trước khi giao)", "count": 1, "amount": 199000 },
    "failed_delivery": { "label": "Giao thất bại / hoàn về", "count": 0, "amount": 0 },
    "return":          { "label": "Trả hàng / hoàn tiền", "count": 1, "amount": 150000 }
  },
  "events": [
    { "event": "invoice", "label": "Xuất hóa đơn", "order_sn": "261212ABCDEF01", "return_sn": null,
      "time": 1797066000, "amount": 548000, "invoice_date": null }
  ],
  "events_total": 14,
  "file": { "name": "shopee-ke-toan-2026-12-12.xlsx", "url": "https://opalina.vn/wp-json/opalina-shopee/v1/bot/accounting/file?date=2026-12-12" }
}
```

- `status`: `closed` (đã chốt sổ, số liệu cố định), `open` (chưa chốt, số liệu tạm tính), `before_start` (trước ngày bắt đầu sổ), `future`.
- Tiền tính bằng đồng (VND), không nhân 100. Thời gian là Unix timestamp. Ngày theo giờ Việt Nam.
- `invoice_date` của dòng hủy/trả hàng là ngày báo cáo đã đưa đơn đó vào mục xuất hóa đơn.
- Ngày chưa chốt (`open`, kể cả hôm nay) được tính lúc nhận yêu cầu, từ dữ liệu đã đồng bộ (xem `synced_to` ở `/status`). `counted_at` (từ 0.10.3) là lúc tính, Unix timestamp; ngày đã chốt thì `null`. File tạm tính ghi lúc tính đến từng giây (**TẠM TÍNH lúc 08:30:05 12/12/2026**, ô **Xuất lúc** dạng `hh:mm:ss dd/mm/yyyy`). Tên file có thêm giờ phút giây: `shopee-ke-toan-2026-12-12-tam-tinh-083005.xlsx`.
- Ngày kế tiếp cần chốt (thường là hôm nay khi hôm qua đã chốt) được tính đúng như khi chốt sổ lúc đó (từ 0.10.3): đơn đặt hôm trước nhưng thanh toán sau giờ chốt cũng có trong file tạm tính. Ngày sau một ngày còn chưa chốt chỉ gồm việc phát sinh trong chính ngày đó.
- Mọi câu trả lời có `Cache-Control: no-store` và `X-LiteSpeed-Cache-Control: no-cache` (từ 0.10.1). Bộ nhớ đệm trang (LiteSpeed Cache, proxy) không được giữ báo cáo.
- Thông tin người mua (tên, SĐT, địa chỉ) chỉ vào file khi bật **Kèm thông tin người mua** ở Cài đặt → API cho bot. Người dùng WordPress gọi các đường này bằng phiên đăng nhập thì cần thêm quyền xem người mua (`opl_shopee_view_buyer`), như trong trang quản trị (từ 0.10.3).

File kế toán (`/accounting/file`, `/exports/file`): trang **Xuất hóa đơn**, **Hủy - Giao thất bại** và **Trả hàng - Hoàn tiền** ghi mỗi sản phẩm một dòng với cùng nhóm cột hàng hóa: SKU sản phẩm, Tên sản phẩm, SKU phân loại hàng, Tên phân loại hàng, Giá gốc, Giá ưu đãi, Số lượng, Tổng giá bán (sản phẩm), Mã giảm giá của Shop, Giảm giá từ Combo của Shop (từ 0.11.0). Trang **Xuất hóa đơn** có thêm Mã voucher của Shop (`order_income.seller_voucher_code`). Dòng hủy lấy hàng hóa của hóa đơn đã xuất. Dòng trả hàng lấy sản phẩm và tiền hoàn theo dòng từ `get_return_detail`, rồi lấy phân loại, giá ưu đãi và phần voucher, combo của Shop từ dòng hóa đơn cùng `item_id` + `model_id`. Trang **Xuất hóa đơn** theo báo cáo đơn hàng của Seller Center. Giá gốc, giá ưu đãi, số lượng, SKU và tên lấy từ `get_escrow_detail` (`order_income.items[]`), như Shopee đối chiếu ở [FAQ 639](https://open.shopee.com/faq/639). Trang **Đối chiếu API Shopee** ghi nguồn của từng cột.

### Lần xuất cho kế toán (từ 0.11.0)

Mỗi lần xuất ghi lại đã gửi kế toán những ngày nào, khoảng thời gian chính xác đến từng giây, lúc nào, ai gửi và gửi qua đâu (bot, website, ghi nhận tay). Lần sau bắt đầu từ chỗ lần trước dừng, nên không ngày nào bị gửi hai lần hay bị sót. Website (Báo cáo → Kế toán → Xuất cho kế toán) và bot dùng chung mốc này.

- Chỉ gồm ngày **đã chốt sổ**. Số tạm tính không bao giờ được tính là đã xuất.
- Mỗi lần lấy đợt ngày đã chốt liền nhau chưa xuất, cũ nhất trước, tối đa 62 ngày. Sau khi lùi ngày bắt đầu sổ, các ngày cũ thành một đợt riêng và được xuất trước.
- Số thứ tự lần xuất không dùng lại. Chủ shop hủy được lần gần nhất trên website (phải ghi lý do), các ngày của lần đó sẽ vào lần xuất tới.

Cách bot xuất:

1. `POST /exports` với JSON `{"request_id": "<8–64 ký tự A-Z a-z 0-9 _ ->", "label": "Bot Telegram"}`. Gọi lại cùng `request_id` luôn nhận lại đúng lần xuất đó, nên bot gửi lại an toàn khi mất kết nối. `until` (YYYY-MM-DD, không bắt buộc) giới hạn ngày cuối. `label` là tên hiện ở cột Người xuất, không ghi số Telegram hay số điện thoại.
2. `GET` đường `file.url` trong câu trả lời để lấy file, gửi file cho kế toán.
3. Gửi xong: `POST /exports/commit` với `{"id": …, "request_id": "…"}`. Gửi lỗi: `POST /exports/release` với `{"id": …, "request_id": "…", "reason": "…"}`.

Chỗ giữ tự bỏ sau 15 phút. Xác nhận muộn vẫn được nhận nếu chưa có lần xuất nào khác giữ các ngày đó, nếu không thì trả 409 và bot xuất lại. Trong lúc một chỗ đang giữ, lần giữ chỗ khác nhận 409.

Câu trả lời của `POST /exports`, `/exports/commit`, `/exports/release` và từng phần tử `last`, `active`, `history[]` của `GET /exports`:

```json
{
  "id": 7, "no": 3, "state": "reserved", "channel": "bot", "channel_label": "Bot Telegram", "actor": "Bot Telegram",
  "from": "2026-12-13", "to": "2026-12-14", "days": 2, "dates": ["2026-12-13", "2026-12-14"],
  "from_time": 1797094800, "to_time": 1797267599, "created_at": 1797300000, "exported_at": null,
  "voided_at": null, "reason": null,
  "summary": { "invoice": { "label": "Xuất hóa đơn", "count": 20, "amount": 7460000 }, "...": {} },
  "file": { "name": "shopee-ke-toan-lan-003_2026-12-13_2026-12-14.xlsx", "url": "https://opalina.vn/wp-json/opalina-shopee/v1/bot/exports/file?id=7" }
}
```

- `state`: `reserved` (đang giữ chỗ), `done` (đã gửi), `void` (đã hủy), `released` (đã bỏ chỗ). `file` là `null` khi đã hủy hoặc đã bỏ.
- `GET /exports` trả thêm `start_date`, `closed_through`, `next_to_close`, `pending` (`count`, `from`, `to`, `runs[]` các đợt ngày liền nhau, `next` là đợt của lần xuất tới) và `history`.
- File của lần xuất có trang **Tổng hợp** theo ngày (số đơn, số tiền từng nghiệp vụ, giờ chốt sổ), dòng đầu ghi lần xuất số mấy, từ giờ nào đến giờ nào, tiếp nối lần nào. Các trang chi tiết có thêm cột **Ngày sổ**. Tải lại một lần đã gửi thì file ghi "bản tải lại".
- Ghi nhận lần xuất bằng phiên đăng nhập WordPress cần quyền quản lý plugin (`manage_options`).

Mã lỗi:

| HTTP | Nghĩa |
|---|---|
| 400 | Ngày sai định dạng hoặc khoảng ngày quá dài |
| 401 | Thiếu khóa, sai khóa hoặc khóa đã bị thu hồi |
| 403 | Người dùng WordPress chỉ có quyền xem mà gọi đường ghi nhận lần xuất |
| 404 | Không có lần xuất này (hoặc đã hủy) |
| 409 | Lần xuất: không còn ngày đã chốt chưa xuất, đang có chỗ giữ khác, hoặc chỗ giữ đã bị bỏ |
| 429 | Một địa chỉ IP gửi sai khóa quá 20 lần trong 15 phút. Chờ 15 phút. Khóa đúng không bao giờ bị chặn, nên bot nhận 429 nghĩa là khóa của bot sai. Website đi qua Cloudflare: từ 0.10.4 plugin đếm theo IP thật của người gọi (SETUP.md mục 11). |
| 503 | Website chưa có dữ liệu shop Shopee |

## 8. Xử lý sự cố

| Hiện tượng | Cách xử lý |
|---|---|
| Bot im lặng khi gõ lệnh | Kiểm tra webhook: `curl "https://api.telegram.org/bot<TOKEN>/getWebhookInfo"`. Xem `last_error_message`. Chat chưa có trong `TG_CHAT_ID` thì bot không trả lời. |
| "Website trả lỗi 401" | Khóa sai hoặc đã tạo khóa mới. Đặt lại `OPL_TOKEN`. |
| "Website không trả JSON" | Tường lửa (Cloudflare WAF, Bot Fight Mode, Wordfence, …) chặn Worker. Cho phép đường dẫn `/wp-json/opalina-shopee/v1/bot/` hoặc bỏ chặn theo header `X-Opl-Token`. |
| Gọi `/bot/status` không có khóa vẫn nhận 200, header `x-litespeed-cache: hit` | Bộ nhớ đệm trang đang giữ báo cáo (bản 0.10.0). Cập nhật lên 0.10.1. Trong **LiteSpeed Cache → Cache → Excludes → Do Not Cache URIs** thêm `/wp-json/opalina-shopee/`, rồi **Purge All**. Kiểm lại: `curl -sI https://opalina.vn/wp-json/opalina-shopee/v1/bot/status` phải trả 401. |
| Bot báo "Chưa chốt sổ" | Lý do nằm trong tin nhắn. Thường do đồng bộ đơn hàng hoặc trả hàng đang dừng: xem **Shopee Sync → Đồng bộ**. Khi đồng bộ chạy lại, sổ tự chốt (30 phút một lần) và bot gửi bù ở lượt cron sau (khi có KV). |
| Muốn gửi lại file một ngày | Gõ `/baocao <ngày>`. |

Xem nhật ký Worker: `npx wrangler tail`. Website ghi lại mỗi lần bot tải file ở **Shopee Sync → Đồng bộ → Nhật ký**.
