# Đối chiếu API Shopee — plugin đang dùng gì, còn gì

Cập nhật: 2026-12-17, theo tài liệu chính thức của Shopee Open Platform (473 API, 32 nhóm) và quyền ghi ở từng API cho loại app **Seller In House System** của shop.

**Kết luận ngắn:** trong các nhóm liên quan tới một shop bán tại Việt Nam, app được phép gọi 293 API. Plugin dùng 50, đủ cho những việc đang làm. Số còn lại không dùng vì một trong bốn lý do: Shopee không mở cho loại app này, dành cho nước khác hoặc kiểu bán khác, cố ý không dùng để an toàn, hoặc chưa cần. Đáng thêm tiếp theo là **sức khỏe shop**. Dùng hết 473 API không phải là mục tiêu đúng: mỗi API ghi là thêm một chỗ có thể làm hỏng gian hàng.

## 1. Từng nhóm

| Nhóm | Số API | App được gọi? | Plugin dùng | Đánh giá |
|---|---|---|---|---|
| Public, Auth | 6 | ✅ | Lấy và làm mới token | Đủ |
| Shop | 9 | ✅ | `get_shop_info`, `get_profile` | Đủ. Chế độ nghỉ (`holiday_mode`): chỉ làm trong Kênh Người Bán |
| Product | 65 | ✅ 64 | 19: danh sách, chi tiết, tạo, phân loại, SKU, tồn kho, hiện sản phẩm, gợi ý ngành và thuộc tính, chấm bài, vi phạm, khuyến mãi của từng sản phẩm (0.20.0) | Xem mục 2 |
| MediaSpace | 6 | ✅ | `upload_image` | Thiếu video, xem mục 2 |
| Order | 23 | ✅ | `get_order_list`, `get_order_detail` | Đủ để đọc. Hủy, tách, ghi chú đơn: **cố ý không dùng** |
| Logistics | 50 | ✅ | `get_channel_list` | Giao hàng, in vận đơn làm trong Kênh Người Bán: **cố ý không dùng** |
| Payment | 18 | ✅ | `get_escrow_detail`, `get_escrow_detail_batch` | Đủ cho báo cáo. Nên thêm `get_wallet_transaction_list` để đối chiếu ví và tiền nạp quảng cáo |
| Returns | 15 | ✅ | `get_return_list`, `get_return_detail` | Đủ để đọc. Đồng ý, khiếu nại trả hàng: **cố ý không dùng** |
| Ads | 25 | ✅ 22 | 13 API đọc: số dư, công tắc, chiến dịch, cài đặt, hiệu quả ngày và giờ, GMV Max, gợi ý ROAS, ngân sách, sản phẩm. 2 API ghi, từ 0.20.0, mặc định tắt: `edit_manual_product_ads` (chỉ tạm dừng, chạy lại, đổi ngân sách, đổi ROAS) và `create_manual_product_ads` | Đủ. Xóa, dừng hẳn, sửa từ khóa, GMV Max toàn shop: **cố ý không dùng** |
| AccountHealth | 6 | ✅ | – | Nên thêm: điểm phạt, chỉ số vận hành, bài có vấn đề. Đi cùng phần quảng cáo vì shop bị phạt thì quảng cáo kém |
| Discount, Voucher, Shop Flash Sale, Add-On Deal, Follow Prize, Top Picks | 53 | ✅ | `get_voucher_list`, `get_shop_flash_sale_list`, `get_shop_flash_sale_items` (0.20.0) | Đủ để biết doanh số tăng do khuyến mãi hay do quảng cáo. Tạo khuyến mãi là đổi giá bán: chưa làm |
| Bundle Deal | 10 | ✅ | `get_bundle_deal_list` | Đủ (dùng để tách phần giảm giá combo) |
| ShopCategory | 7 | ✅ | – | Chưa cần: shop ít danh mục |
| Push | 4 | ✅ | Nhận webhook | Đủ: có lượt quét định kỳ nên tin bị mất vẫn được bù |
| AMS (tiếp thị liên kết) | 36 | ❌ | – | Shopee chỉ mở cho loại app Affiliate Marketing. Phí tiếp thị liên kết của từng đơn plugin vẫn đọc được qua escrow |
| Video, Livestream | 40 | ❌ | – | Chỉ mở cho loại app riêng |
| Media | 6 | ✅ | – | Dành cho ảnh trả hàng và Shopee Video, không phải ảnh sản phẩm |
| GlobalProduct, Merchant, SBS, FBS, FirstMile, Buybox, BrandPortal, Installation, BusinessInsights | 94 | – | – | Cho bán xuyên biên giới, kho Shopee, Brazil, hãng lớn. Không áp dụng cho shop |

## 2. Đưa sản phẩm Woo lên Shopee: được đến đâu

**Sản phẩm mới: được đầy đủ để bán**, sau khi người duyệt bản nháp. Cách gọi đã đối chiếu từng trường với tài liệu `add_item` và `init_tier_variation`.

| Phần | Được chưa | Ghi chú |
|---|---|---|
| Tên, mô tả, ảnh (1–9) | ✅ | Độ dài lấy từ `get_item_limit` của ngành hàng. Ảnh WebP tự đổi sang JPG |
| Giá, tồn kho, SKU | ✅ | Tồn đọc lại đúng lúc tạo |
| Phân loại | ✅ | Tối đa 2 nhóm, 50 phân loại (giới hạn của Shopee). Gửi theo cấu trúc mới `standardise_tier_variation`; cấu trúc cũ Shopee đã bỏ khỏi tài liệu từ 12/09/2025 |
| Ngành hàng, thương hiệu, cân nặng, kích thước gói, vận chuyển | ✅ | Học từ sản phẩm giống nhất đang bán |
| Thuộc tính | ✅ | Từ website, rồi sản phẩm tương tự, rồi Shopee gợi ý (0.17.0), rồi AI |
| Bảng size | ✅ từ 0.17.0 | Dùng lại bảng size của sản phẩm cùng ngành. Shop chưa có bảng size nào thì tạo một lần trong Kênh Người Bán |
| Video | ❌ | API có (10–60 giây, ≤ 30 MB). Làm khi website có video sản phẩm |
| Mã vạch GTIN | Một phần | Ngành cho phép "không có mã" thì được; ngành bắt buộc mã thật thì đăng tay |
| Ảnh trong mô tả | ❌ | Shopee chỉ mở cho shop được chọn; plugin đăng mô tả bằng chữ |

**Sản phẩm đang bán: chỉ tồn kho và SKU.** API cho phép sửa cả tên, giá, mô tả, ảnh, nhưng plugin chặn ở lớp gọi API, vì một lần ghi đè nhầm có thể làm sai giá hàng loạt, mất lượt hiển thị đã có, hoặc bị từ chối khi sản phẩm đang trong khuyến mãi.

**Thêm phân loại vào bài đang bán** (`update_tier_variation`, `add_model`): API cho phép, plugin chưa làm. Cần khi Woo có thêm size, loại đá mà bài Shopee chưa có. Đây là ghi vào bài đang có đơn, nên chỉ làm khi chủ shop đồng ý, từng sản phẩm, có xem trước.

**Vì sao an toàn**

1. Sản phẩm tạo ở trạng thái **ẩn**; người duyệt bấm mới hiện.
2. Lệnh tạo không bao giờ tự gửi lại. Đứt mạng thì tìm sản phẩm vừa tạo trước, nên không bị trùng.
3. Danh sách API ghi được khóa cứng trong mã và có kiểm thử canh.
4. Lỗi của một sản phẩm không chặn các sản phẩm khác.
5. Tạo xong, trang **Shopee chấm bài** lấy điểm chất lượng và vi phạm do chính Shopee đánh giá.

**Chưa chứng minh được:** toàn bộ chiều này mới chạy với Shopee giả lập trong kiểm thử tự động. Phải thử **một** sản phẩm thật theo `SETUP.md` mục 17.2 rồi mới làm nhiều.

## 3. Điểm tài liệu Shopee hay gây nhầm

- `gtin_limit` nằm **ngoài** `response` trong `get_item_limit` (sửa ở 0.17.0).
- Sau `add_item` phải chờ ít nhất 5 giây mới gọi `init_tier_variation`.
- Ads: ngày viết `DD-MM-YYYY`, ngày đầu phải khác ngày cuối, mỗi lần tối đa 1 tháng, lùi tối đa 6 tháng, 100 chiến dịch mỗi lần.
- Ads: giới hạn số lần hỏi không công bố; shop thật trả mã `ads_rate_limit_shop_api`, không phải `ads.rate_limit.exceed_shop_api` như tài liệu.
- Ads: gửi lại cùng `reference_id` sau khi đã thành công thì Shopee từ chối, nên không tạo trùng được. Không đặt ngày kết thúc thì ngày bắt đầu phải là hôm nay.
- Khuyến mãi: `get_item_promotion` chỉ trả khuyến mãi đang chạy và sắp tới, không có lịch sử. Không có API cho các chương trình của sàn đang mở đăng ký.
- `error_auth` ở API ghi thường là lỗi nghiệp vụ, không phải lỗi token.
