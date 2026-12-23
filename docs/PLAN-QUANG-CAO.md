# Kế hoạch: quản lý quảng cáo Shopee trong plugin

Cập nhật: 2026-12-17 · Trạng thái: **giai đoạn 1 và 2 xong (0.18.0–0.20.0), giai đoạn 3 và chế độ duyệt tay của giai đoạn 4, 5 đã viết (0.20.0), chờ chạy thử trên shop thật** · Phạm vi: Kênh Marketing → Dịch vụ Hiển thị Shopee

## 1. Mục tiêu

Biết mỗi ngày: tiền quảng cáo đi đâu, ra bao nhiêu đơn, **lãi hay lỗ thật** sau giá vốn và phí sàn; chiến dịch nào nên tăng, giữ, giảm, dừng; sản phẩm nào nên chạy tiếp theo, dịp nào, ngân sách bao nhiêu, đặt ROAS mấy.

Nguyên tắc: **tiền chỉ được tiêu trong hạn mức chủ shop đặt.** Giai đoạn 1–3 chỉ đọc. Từ giai đoạn 4, chủ shop chọn một trong hai chế độ (mục 10): tự duyệt từng đề xuất, hoặc để AI tự tăng giảm trong hạn mức.

## 2. Shopee cho lấy những gì (đã đối chiếu tài liệu)

Loại app của shop (Seller In House System) được gọi 22 trên 25 API quảng cáo.

| Dữ liệu | API | Dùng để |
|---|---|---|
| Số dư quảng cáo | `get_total_balance` | Báo sắp hết tiền |
| Công tắc tự nạp tiền, tự tăng ngân sách ngày sale | `get_shop_toggle_info` | Cảnh báo chi vượt dự tính |
| Danh sách chiến dịch | `get_product_level_campaign_id_list` | – |
| Cài đặt: tên, trạng thái, vị trí, ngân sách, thời hạn, kiểu đặt giá, **ROAS mục tiêu**, từ khóa và giá thầu, sản phẩm | `get_product_level_campaign_setting_info` (100 chiến dịch/lần) | Lưu lịch sử thay đổi |
| Hiệu quả từng chiến dịch theo **ngày** và **giờ**: lượt xem, lượt bấm, CTR, chi phí, đơn, doanh số, ROAS, ACOS, tỷ lệ mua, chi phí mỗi đơn; tách đơn trực tiếp và đơn kéo theo | `get_product_campaign_daily_performance`, `…_hourly_performance` | Phần chính |
| Toàn shop theo ngày và giờ | `get_all_cpc_ads_daily_performance`, `…_hourly_…` | Tổng quan |
| GMV Max toàn shop, và **từng sản phẩm** trong đó | `get_gms_campaign_performance`, `get_gms_item_performance` | Biết sản phẩm nào ăn tiền mà không ra đơn |
| Sản phẩm Shopee gợi ý (bán chạy, ROI tốt, được tìm nhiều) | `get_recommended_item_list` | Chọn sản phẩm |
| ROAS mục tiêu gợi ý: thấp, vừa, cao, kèm mức cạnh tranh | `get_product_recommended_roi_target` | Đặt ROAS |
| Ngân sách gợi ý: tối thiểu, nên dùng, tối đa | `get_create_product_ad_budget_suggestion` | Đặt ngân sách |
| Từ khóa: lượt tìm 30 ngày, điểm chất lượng, giá thầu gợi ý | `get_recommended_keyword_list` | Quảng cáo tìm kiếm, và viết tên sản phẩm |
| Tạo, sửa, dừng chiến dịch | `create_/edit_manual_product_ads`, `create_/edit_gms_product_campaign`… | **Chỉ giai đoạn 4 và 5** |

**Giới hạn phải thiết kế theo**

- Số liệu chỉ lùi được **6 tháng**. Lưu càng sớm thì sau này càng có lịch sử để so mùa vụ.
- Mỗi lần hỏi tối đa 1 tháng; ngày đầu khác ngày cuối.
- Đơn được tính cho quảng cáo trong **7 ngày** sau khi bấm, nên số của 7 ngày gần nhất **còn tăng**. Mỗi ngày phải đọc lại 8 ngày trước, và không kết luận bằng số của hôm qua.
- ROAS của Shopee tính trên đơn **đã đặt**. Đơn hủy, trả vẫn được tính, nên ROAS thật thấp hơn.
- API **không** cho biết đơn nào đến từ quảng cáo, không có ảnh quảng cáo, tệp khách hay số liệu đối thủ.
- Quảng cáo kiểu "tự chọn sản phẩm" (`…_auto_product_ads`) Shopee sắp bỏ, không làm.
- Tiếp thị liên kết, livestream và video không mở cho loại app này.

**Đã kiểm chứng trên shop thật (2026-12-17):** app đọc được quảng cáo, có 20 chiến dịch. Shopee giới hạn số lần hỏi chặt và báo bằng mã `ads_rate_limit_shop_api`, khác tài liệu; từ 0.19.1 plugin giãn nhịp và đi tiếp từng phần.

**Đã xác nhận (2026-12-23):** từ 29/05/2026 GMV Max tính tiền theo lượt hiển thị thay vì lượt bấm ([Shopee Ads](https://ads.shopee.vn/learn/faq/396/2283)). Từ 0.28.0 các quy định kiểu này nằm trong `src/Ads/AdsPolicy.php`, mỗi dòng có trang chính thức và ngày đối chiếu; đọc lại trang thì sửa ngày `CHECKED`.

## 3. Con số quyết định: ROAS hòa vốn

Shopee chỉ báo ROAS. Muốn biết lãi lỗ phải có thêm giá vốn và phí sàn:

```text
Lãi trước quảng cáo = giá bán − giá vốn − phí sàn và thuế − đóng gói
ROAS hòa vốn        = giá bán ÷ lãi trước quảng cáo
ROAS mục tiêu       = ROAS hòa vốn × 1,3   (để còn lãi và bù đơn hủy)
```

Từ 0.28.0, shop không được khấu trừ thuế GTGT trên tiền nạp quảng cáo thì ROAS hòa vốn nhân thêm 1,08 (từ 2027 là 1,10).

Ví dụ minh họa (không phải số của shop): bán 500.000 ₫, giá vốn 200.000 ₫, phí sàn 75.000 ₫, đóng gói 10.000 ₫. Lãi trước quảng cáo 215.000 ₫, ROAS hòa vốn 2,3, mục tiêu 3,0. Chiến dịch báo ROAS 2,0 nghĩa là **bán càng nhiều càng lỗ**, dù nhìn vẫn có đơn.

Plugin đã có sẵn **phí sàn thật** của từng đơn (escrow) và **tỷ lệ hủy, trả** của từng sản phẩm. Còn thiếu **giá vốn**: đọc từ ô giá vốn của WooCommerce nếu shop đã nhập, hoặc nhập theo nhóm hàng (ví dụ bạc trơn, đá quý, ngọc trai) trong trang Thiết lập. Không có giá vốn thì mọi kết luận lãi lỗ chỉ là đoán.

## 4. Quy tắc do mã tính, không giao cho AI

| Nhận diện | Điều kiện | Đề xuất |
|---|---|---|
| Đang học | Chạy chưa đủ 7 ngày, hoặc vừa đổi ROAS dưới 7 ngày | **Không động vào** |
| Đốt tiền | Hết 7 ngày học, đã tiêu từ 3 lần "chi phí cho phép mỗi đơn" mà 0 đơn | Dừng |
| Bán lỗ | ROAS 14 ngày, trừ đơn hủy, dưới hòa vốn | Tăng ROAS mục tiêu tối đa 20%, hoặc dừng nếu đã chỉnh 2 lần |
| Lãi và hết ngân sách sớm | ROAS trên mục tiêu, tiền hết trước 18 giờ | Tăng ngân sách tối đa 20% |
| Không ai thấy | Gần như không có lượt xem | Hạ ROAS mục tiêu tối đa 20%, kiểm tra ảnh, giá |
| Xem nhiều, không bấm | CTR thấp hơn hẳn mức chung của shop | Sửa ảnh bìa, tên; chưa tăng tiền |
| Bấm nhiều, không mua | Tỷ lệ mua thấp hơn hẳn mức chung của shop | Sửa giá, mô tả, đánh giá; chưa tăng tiền |
| Không đáng chạy | ROAS hòa vốn cao hơn 125% mức cao nhất Shopee gợi ý | Không chạy quảng cáo cho sản phẩm này |
| Sắp hết hàng | Tồn không đủ bán 7 ngày theo tốc độ hiện tại | Dừng trước khi hết |

Các ngưỡng 7 ngày học, mỗi lần chỉnh không quá 20%, đánh giá theo 7–14 ngày và không đặt ROAS quá 25% so với mức gợi ý là khuyến nghị của chính [Shopee Ads](https://ads.shopee.com.my/learn/faq/78/1831) (trang Malaysia; phải so lại với trang Việt Nam). Shopee cũng nêu ROAS thật thường đạt 80–120% mục tiêu sau 7 ngày. Ngưỡng "3 lần" và "1,3" là đề xuất của kế hoạch, chỉnh được trong Thiết lập.

Shop nhỏ ít đơn thì số liệu từng ngày rất nhiễu. Thiếu dữ liệu thì trang ghi **"chưa đủ để kết luận"**, không đoán.

## 5. AI làm gì

Chạy mỗi sáng sau khi số liệu về đủ, dùng chính kết nối 9Router, context và mức suy luận ở trang Cấu hình AI.

**Nhận:** bảng đã tính sẵn (chiến dịch, sản phẩm, ROAS hòa vốn, cờ ở mục 4), điểm Shopee chấm bài, tồn kho, giá, lịch sự kiện, các đề xuất trước và kết quả. **Không nhận** đơn hàng hay thông tin người mua. Số liệu kinh doanh có đi qua nhà cung cấp model đang dùng trong 9Router; chủ shop cần đồng ý điều này.

**Trả lời:**

1. Ba dòng tóm tắt: hôm qua tiêu bao nhiêu, lãi lỗ ra sao, việc gấp nhất.
2. Đề xuất, mỗi cái có: việc cần làm, con số cũ → mới, lý do kèm số liệu, rủi ro, ngày kiểm tra lại.
3. Cơ hội: sản phẩm nên chạy, dịp nào, ngân sách, ROAS.

**Kiểm soát:** mã kiểm lại từng đề xuất. Sai chiến dịch, vượt trần ngân sách, chỉnh quá 20%, đụng chiến dịch đang học, hay dẫn số không có trong bảng thì bị loại. Lời dặn cho AI sửa được như các lời dặn hiện có. Sau 7 và 14 ngày, plugin tự chấm đề xuất cũ đúng hay sai để biết có nên tin AI không.

## 6. Chọn sản phẩm, dịp, ngân sách, ROAS

**Sản phẩm.** Chấm điểm theo: lãi trước quảng cáo, tỷ lệ mua tự nhiên (lượt xem và lượt bán đã có trong plugin), điểm đánh giá, tồn kho, Shopee chấm bài từ mức Đạt, nhãn gợi ý của Shopee, hợp dịp. Bài "Cần cải thiện" phải sửa trước khi chạy.

**Dịp.** Bắt đầu trước ít nhất 14 ngày: 7 ngày cho máy học, 7 ngày bán.

| Dịp | Ngày | Hợp với |
|---|---|---|
| Noel, năm mới | 24/12/2026 – 01/01/2027 | Quà tặng, Moissanite. Đã quá sát để mở chiến dịch mới |
| Sinh nhật tháng 1, tháng 2 | – | Garnet (tháng 1), Amethyst (tháng 2) |
| Tết Đinh Mùi | 06/02/2027 | Dây chuyền, bông tai; chú ý ngày ngừng giao hàng |
| Valentine | 14/02/2027 | Nhẫn, mặt dây Garnet, Moissanite |
| 8/3 | 08/03/2027 | Toàn bộ, nhất là ngọc trai |
| Ngày của Mẹ | 09/05/2027 | Ngọc trai |
| Sinh nhật tháng 6, tháng 11 | – | Ngọc trai (tháng 6), Citrine, Topaz (tháng 11) |
| 20/10, 20/11 | 2027 | Quà tặng |
| Ngày sale của sàn (ngày đôi, giữa tháng, cuối tháng) | Theo lịch Shopee | Sản phẩm đã có lịch sử bán tốt |

**ROAS.** Lấy mức gợi ý của Shopee nằm trong khoảng từ ROAS mục tiêu (mục 3) tới 125% mức cao nhất Shopee gợi ý. Không có mức nào nằm trong khoảng thì không chạy.

**Ngân sách.** Chi phí cho phép mỗi đơn = giá bán ÷ ROAS mục tiêu. Ngân sách ngày thử = số lớn hơn giữa mức tối thiểu Shopee cho và chi phí cho phép mỗi đơn, nhưng không vượt trần ngày. Chủ shop đặt **trần ngày** và **trần tháng** cho toàn bộ quảng cáo; mọi đề xuất phải nằm trong đó.

## 7. Giao diện

Menu mới **Quảng cáo**:

- **Tổng quan**: chi, doanh số, lãi sau quảng cáo, ROAS so với hòa vốn, số dư còn mấy ngày; biểu đồ 30 ngày; phần số chưa chín tô nhạt.
- **Chiến dịch**: mỗi dòng có trạng thái, ngân sách, ROAS mục tiêu và thật, lãi lỗ, nhãn ở mục 4. Bấm vào xem theo ngày, theo giờ và lịch sử thay đổi cài đặt.
- **Sản phẩm**: bảng điểm nên chạy hay không, kèm lý do.
- **Đề xuất hôm nay**: của quy tắc và của AI, có **Duyệt** và **Bỏ qua**.
- **Thiết lập**: giá vốn, đóng gói, hệ số lãi, trần ngân sách, lịch dịp.

Cảnh báo qua email quản trị (sau này thêm Telegram): số dư còn dưới 2 ngày, chiến dịch đốt tiền, chi vượt trần.

## 8. Kỹ thuật

- Bảng mới: `ads_campaigns` (cài đặt hiện tại), `ads_changes` (lịch sử thay đổi), `ads_daily` (shop và chiến dịch theo ngày), `ads_hourly` (cả shop giữ mãi, từng chiến dịch giữ 60 ngày), `ads_items` (từng sản phẩm trong GMV Max, chụp mỗi ngày theo kỳ 7 và 28 ngày). Giai đoạn 3 thêm `ads_advice` (đề xuất và kết quả).
- Tác vụ nền: lấy lịch sử 6 tháng (một lần); mỗi giờ đọc số dư, cài đặt, hôm nay và 8 ngày trước đó, khoảng 8 lần gọi API với dưới 100 chiến dịch; lượt đầu mỗi ngày đọc thêm GMV Max theo sản phẩm và số theo giờ đã chốt. AI chạy sau cùng.
- Ở giai đoạn 1–3, API ghi quảng cáo **không có trong danh sách cho phép**, nên có lỗi mã cũng không tiêu được tiền.

## 9. Các giai đoạn

| GĐ | Nội dung | Ghi lên Shopee? | Xong khi |
|---|---|---|---|
| 0 | Kiểm tra quyền (có trong 0.17.0) | Không | Cả bốn dòng "Đọc được" hoặc "Không có" |
| 1 | Đồng bộ, lưu lịch sử, trang Tổng quan, Chiến dịch, Sản phẩm (**có trong 0.18.0**) | Không | Số khớp Kênh Marketing trong 7 ngày liền |
| 2 | Giá vốn, ROAS hòa vốn, lãi sau quảng cáo, nhận định theo mục 4 (**0.19.0**); chấm điểm sản phẩm nên chạy, ROAS và ngân sách Shopee gợi ý, sự kiện (**0.20.0**) | Không | Chủ shop thấy nhãn đúng với hiểu biết của mình |
| 3 | AI hằng ngày, Hermes qua MCP, trang Đề xuất, so kết quả đề xuất cũ (**0.20.0**) | Không | Đủ 4 tuần để biết đề xuất đúng bao nhiêu |
| 4 | Áp dụng thật: dừng, chạy lại, đổi ngân sách, đổi ROAS. Chế độ **Tôi duyệt** có trong **0.20.0**; còn lại: **AI tự chỉnh trong hạn mức** | **Có** | Chạy thử chế độ duyệt tay với một chiến dịch nhỏ, rồi mới bật tự động |
| 5 | Tạo chiến dịch mới từ đề xuất, có xem trước (**0.20.0**) | **Có**, từng lần bấm | – |

Giai đoạn 4 trở đi có thêm khóa an toàn ở mục 10. Tạo chiến dịch mới luôn cần người duyệt, kể cả ở chế độ tự động.

Làm giai đoạn 1 trước tháng 1/2027 thì kịp có số liệu nền cho Valentine và 8/3.

## 10. Hai chế độ điều chỉnh (chủ shop quyết 2026-12-16)

**Hạn mức** luôn có hiệu lực, ở cả hai chế độ:

| Hạn mức | Thấp nhất | Cao nhất |
|---|---|---|
| Ngân sách mỗi chiến dịch mỗi ngày | ✅ | ✅ |
| ROAS mục tiêu | ✅, không dưới ROAS hòa vốn | ✅ |
| Tổng chi mỗi ngày, mỗi tháng của cả shop | – | ✅ |

- **Tôi duyệt** (mặc định): AI đề xuất, bấm Duyệt mới áp dụng.
- **AI tự chỉnh**: mỗi sáng AI đọc kết quả rồi tự tăng, giảm ngân sách và ROAS, tạm dừng chiến dịch đốt tiền.

Khóa an toàn của chế độ tự động, do mã giữ chứ không do AI:

1. Không ra ngoài hạn mức; mỗi lần không quá 20%; mỗi chiến dịch nhiều nhất một lần trong 7 ngày, vì đổi ROAS là máy học lại từ đầu.
2. Không đụng chiến dịch đang học hoặc chưa đủ dữ liệu. Không có giá vốn thì không tự tăng.
3. Chạm trần ngày hoặc trần tháng thì chỉ được giảm hoặc dừng.
4. Mỗi thay đổi ghi nhật ký (số cũ, số mới, lý do) và báo qua email. Có nút **Dừng tự động** và nút trả về số cũ.
5. Trước khi bật phải chạy thử trên giấy ít nhất 14 ngày: plugin ghi lại AI *sẽ* làm gì rồi tự chấm đúng sai. Kết quả kém thì không cho bật.
6. Số liệu không về đủ, hoặc Shopee báo lỗi, thì hôm đó không chỉnh gì.

## 11. Quyết định và việc còn chờ

| Việc | Trạng thái |
|---|---|
| Làm giai đoạn 1–3 (chỉ đọc) trước | ✅ đồng ý |
| Gửi số liệu quảng cáo, giá vốn, doanh số cho model AI | ✅ đồng ý, lấy mọi số liệu quảng cáo lấy được. Thông tin người mua vẫn **không** gửi |
| Hai chế độ điều chỉnh | ✅ như mục 10 |
| Cách nhập giá vốn | ✅ theo nhóm hàng (kiểu × loại đá × cỡ), số tiền hoặc phần trăm, ở tab Giá vốn |
| Kết quả nút Kiểm tra quyền quảng cáo trên shop thật | ✅ đọc được (2026-12-17) |
| Ghi lên Dịch vụ Hiển thị Shopee, có đối chiếu (chủ shop yêu cầu 2026-12-17) | ✅ từng đề xuất, sau khi duyệt; mặc định tắt |
| Hermes agent đọc toàn bộ số liệu và đề xuất (chủ shop yêu cầu 2026-12-17) | ✅ qua MCP, khóa riêng, không có quyền sửa |
| Chế độ AI tự chỉnh | ⏳ sau khi chế độ duyệt tay chạy ổn và có ít nhất 14 ngày chấm đề xuất |
| Con số hạn mức cụ thể | ⏳ nhập ở trang Thiết lập |
