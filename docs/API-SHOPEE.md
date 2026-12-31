# Đối chiếu API Shopee — plugin đang dùng gì, còn gì

Cập nhật: 2026-12-23, theo tài liệu chính thức của Shopee Open Platform (473 API, 32 nhóm) và quyền ghi ở từng API cho loại app **Seller In House System** của shop.

**Kết luận ngắn:** trong các nhóm liên quan tới một shop bán tại Việt Nam, app được phép gọi 293 API. Plugin dùng 54, đủ cho những việc đang làm. Số còn lại không dùng vì một trong bốn lý do: Shopee không mở cho loại app này, dành cho nước khác hoặc kiểu bán khác, cố ý không dùng để an toàn, hoặc chưa cần. Đáng thêm tiếp theo là **sức khỏe shop**. Dùng hết 473 API không phải là mục tiêu đúng: mỗi API ghi là thêm một chỗ có thể làm hỏng gian hàng.

## 1. Từng nhóm

| Nhóm | Số API | App được gọi? | Plugin dùng | Đánh giá |
|---|---|---|---|---|
| Public, Auth | 6 | ✅ | Lấy và làm mới token | Đủ |
| Shop | 9 | ✅ | `get_shop_info`, `get_profile` | Đủ. Chế độ nghỉ (`holiday_mode`): chỉ làm trong Kênh Người Bán |
| Product | 65 | ✅ 64 | 19: danh sách, chi tiết, tạo, phân loại, SKU, tồn kho, hiện sản phẩm, gợi ý ngành và thuộc tính, chấm bài, vi phạm, khuyến mãi của từng sản phẩm (0.20.0) | Xem mục 2 |
| MediaSpace | 6 | ✅ | `upload_image`; video (0.29.0): `init_video_upload`, `upload_video_part`, `complete_video_upload`, `get_video_upload_result` | Đủ |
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
| Tên, mô tả, ảnh (1–9) | ✅ | Độ dài lấy từ `get_item_limit` của ngành hàng. Ảnh được chỉnh đúng chuẩn trước khi gửi, xem bảng dưới |
| Giá, tồn kho, SKU | ✅ | Tồn đọc lại đúng lúc tạo |
| Phân loại | ✅ | Tối đa 2 nhóm, 50 phân loại (giới hạn của Shopee). Gửi theo cấu trúc mới `standardise_tier_variation`; cấu trúc cũ Shopee đã bỏ khỏi tài liệu từ 12/09/2025 |
| Ngành hàng, thương hiệu, cân nặng, kích thước gói, vận chuyển | ✅ | Học từ sản phẩm giống nhất đang bán |
| Thuộc tính | ✅ | Từ website, rồi sản phẩm tương tự, rồi Shopee gợi ý (0.17.0), rồi AI |
| Bảng size | ✅ từ 0.17.0 | Dùng lại bảng size của sản phẩm cùng ngành. Shop chưa có bảng size nào thì tạo một lần trong Kênh Người Bán |
| Video | ✅ từ 0.29.0 | Gửi sau khi tạo, ở tab Ảnh và bài đăng |
| Mã vạch GTIN | Một phần | Ngành cho phép "không có mã" thì được; ngành bắt buộc mã thật thì đăng tay |
| Ảnh trong mô tả | ❌ | Shopee chỉ mở cho shop được chọn; plugin đăng mô tả bằng chữ |

**Sản phẩm đang bán:**

| Phần | Khi nào được sửa |
|---|---|
| Tồn kho | Khi bật đồng bộ tồn kho |
| SKU của phân loại và SKU sản phẩm | Khi người quản trị bấm ghép, hoặc gõ rồi bấm ghi (từ 0.42.0) |
| Ảnh, mô tả, tên, video (từ 0.29.0) | Khi người quản trị xem trước rồi bấm đồng bộ **từng sản phẩm** |
| Ảnh trang trí (từ 0.31.0) | Khi người quản trị xem trước cả danh sách rồi bấm; một lần bấm đổi được nhiều sản phẩm |
| Giá, phân loại, ảnh của phân loại, ngành hàng, vận chuyển | Không bao giờ |

Shopee dùng chung API `update_item` cho tất cả các phần này, nên lớp gọi API của plugin có danh sách trường riêng (`Client::CONTENT_FIELDS`): mỗi lần gửi đúng một nhóm (ảnh, mô tả, tên hoặc video), có trường lạ như giá thì dừng lại không gửi. Trước khi ghi, plugin đọc lại sản phẩm; phần nào vừa bị sửa ở nơi khác thì không ghi đè. Shopee từ chối một phần (thường do đang khuyến mãi) thì các phần khác vẫn được ghi.

**Chuẩn ảnh và video plugin áp dụng**

| | Shopee quy định | Plugin gửi |
|---|---|---|
| Định dạng ảnh | JPG, PNG (API `upload_image`) | JPG hoặc PNG; WebP và ảnh có nền trong suốt được đổi sang JPG |
| Dung lượng ảnh | API nhận tới 10 MB. Mức 2 MB của Kênh Người Bán là số nhiều nơi hướng dẫn, chưa thấy trong tài liệu API | Mức nén nhẹ nhất mà tệp còn dưới 2 MB (0.33.0) |
| Khung ảnh | 1:1; 3:4 chỉ mở cho một số shop | 1:1, hoặc 3:4 nếu bài đang dùng 3:4. Thêm nền, không cắt |
| Cỡ ảnh | API không ghi mức nhỏ nhất. Mức 500 px và 1024 px là khuyến nghị phổ biến | 500–2000 px; dưới 1024 px thì nhắc |
| Shopee xử lý ảnh nhận được | Không thấy ghi trong tài liệu. Đo ảnh của shop ngày 2026-12-24: thu về tối đa 1024 px, giữ mức nén và độ màu của tệp gửi lên | Gửi 2000 px, đủ màu, để bản 1024 px nét nhất |
| Số ảnh | Theo ngành, `get_item_limit` | Số nhỏ hơn giữa mức đó và mức khai báo ở **Shopee Sync → Cài đặt → Giới hạn đăng bài** (đặt sẵn 9) |
| Mô tả | Theo ngành, `get_item_limit`. Không có trường nào cho biết shop là Mall | Như trên (đặt sẵn: Mall 5.000 ký tự, shop thường 3.000) |
| Ảnh bìa, banner gian hàng | Không có API | Tạo ảnh để tải lên bằng tay (0.31.0) |
| Video | MP4, 10–60 giây, tối đa 30 MB, tối đa 1280 px, một video mỗi bài ([Shopee](https://banhang.shopee.vn/edu/article/6333)) | Kiểm đủ các mức này trước khi gửi. Plugin không tự cắt hay nén video |

**Thêm, bớt phân loại của bài đang bán** (`update_tier_variation`, `add_model`, từ 0.45.0, theo [hướng dẫn của Shopee](https://open.shopee.com/developer-guide/219)):

- Gỡ: gọi `update_tier_variation` với các lựa chọn còn lại và `model_list` là các phân loại **được giữ** kèm vị trí mới. Phân loại không có trong `model_list` sẽ mất hẳn, nên `Client::variation_write()` từ chối danh sách rỗng.
- Thêm: gọi `update_tier_variation` với lựa chọn mới ở cuối, rồi `add_model` cho phân loại mới. Đứt giữa chừng thì lựa chọn còn trống được dùng lại ở lần sau.
- Phân loại được giữ chỉ gửi mã và vị trí. Không gửi giá, tồn, SKU.
- Đổi cấu trúc (một nhóm thành hai nhóm) phải dùng `init_tier_variation`, xóa hết mã phân loại cũ: plugin không làm.
- `delete_model` không cần và không nằm trong danh sách được phép.
- Lỗi khi đang khuyến mãi: `error_cannt_delete_option_in_promotion`, `error_in_item_promotion_remove_model`, `error_cannt_change_tier_variation_in_promotion`.
- Khuyến mãi khóa gì, thấy trên gian hàng thật ngày 2026-12-27: chương trình **đang chạy** thì `update_tier_variation` vẫn nhận lựa chọn mới nhưng `add_model` từ chối ("The product cannot create new variation because the product has promotion"); chương trình **sắp chạy** thì thêm được, không gỡ được. `has_promotion` và `promotion_id` trong `get_model_list` không cho biết các chương trình này, phải hỏi `get_item_promotion`.
- Đổi ảnh phân loại (từ 0.48.0): gọi `update_tier_variation` với đủ mọi lựa chọn cùng tên và mã cũ, `model_list` đủ mọi phân loại, chỉ `image_id` khác. Bài đang có combo khuyến mãi vẫn nhận (thấy ngày 2026-12-31). Tên lựa chọn phải giữ nguyên từng ký tự, kể cả dấu cách thừa. Shopee chỉ nhận ảnh ở nhóm phân loại đầu tiên, và các lựa chọn trong nhóm phải cùng có ảnh hoặc cùng không.
- `add_model` gọi ngay sau `update_tier_variation` có thể bị từ chối với `product.error_param`, "Model tier_index error": Shopee chưa kịp cập nhật. Chờ vài giây rồi gọi lại là được, chưa có gì bị thêm.
- Lựa chọn nào của nhóm đầu có ảnh thì mọi lựa chọn đều phải có ảnh.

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
