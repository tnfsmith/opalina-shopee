# T87 · Rà soát hai sàn và ảnh nhỏ cho từng phân loại

**Trạng thái ngày 31/12/2026: rà soát xong, chủ shop đã duyệt 78 ảnh phân loại. Đã đổi trên hai sàn ngay trong đêm, xem mục 5.**

## 1. Rà soát Bộ 9 Ảnh

Đọc lại hai sàn và kho R2 lúc 20:26–20:45 ngày 31/12/2026.

| Việc | Kết quả |
|---|---|
| Website | 43 trên 43 sản phẩm đang hiện đủ bộ đã duyệt. 392 ảnh giống hệt tệp gốc, đúng thứ tự |
| Shopee | 31 trên 32 bài đủ 9 ảnh, đúng thứ tự, 279 ảnh (gồm bài 44613329718 đang ẩn) |
| Còn thiếu | Bài 45763616738 đang Chờ duyệt từ 26/12, vẫn dùng ảnh cũ. Đợi Shopee duyệt rồi đổi |
| Thiết kế | 51 bộ đủ tấm, đều 2000 × 2000, dưới 2 MB, không tấm nào lạc sang món khác |
| Kho R2 | 4.779 tệp, 4,6 GB trên 9 GB. Bấm Kiểm kê báo đủ, không thiếu tệp nào |
| Bản trên máy | 464 trên 464 tệp giống bản đã duyệt |

**Khôi phục khi có sự cố**

- Mất ảnh trên website hoặc Shopee: trang Bộ ảnh đã duyệt báo "cần đổi", bấm một lần là lấy lại từ R2. Việc đổi ảnh ngày 31/12 đi đúng đường này nên đã chạy thật.
- Mất tệp trên R2: lần kiểm kê sau tự chép lại từ website. Đã có kiểm thử với WordPress thật trên CI. Chưa thử bằng cách xóa tệp trên kho thật.
- Mất cả cơ sở dữ liệu website: plugin không tự dựng lại danh sách từ R2. Phải khôi phục bản sao lưu website, hoặc tải lại bộ ảnh từ máy. Cần có bản sao lưu website và một bản chép thư mục ảnh ở nơi khác.

**Đồng bộ hai sàn**

- Đọc đơn hàng, sản phẩm, giá, tồn, trả hàng, tài chính: chạy bình thường, 24 giờ qua không lỗi.
- Tự đồng bộ tồn kho đang **tắt**. Hai SKU đã lệch vì có đơn: OPL-NK-PRL-3 (website 50, Shopee 49), OPL-PP-MSG-5-M (website 83, Shopee 81).
- Giá, tên không tự chạy giữa hai sàn. Đây là chủ ý, chủ shop bấm mới ghi.
- Sáu sản phẩm website chưa có bài Shopee: #1553, #3180, #3233, #3239, #3223, #3248.

## 2. Ảnh phân loại đang sai ở đâu

- Bài 57913555765 bán mặt dây **4 cánh** nhưng lựa chọn "Mặt MOI xanh lá 6 li" hiện mặt dây **3 cánh**.
- Nhiều lựa chọn "1 chiếc" hiện ảnh cả đôi.
- Mặt dây lẻ và mặt dây kèm dây dùng chung một ảnh. Bản 4 li và 5 li cũng vậy.
- Nhẫn còn ảnh cũ ở từng size, khác ảnh bìa mới.

## 3. Ảnh mới

Món to, nền trắng, hai dòng chữ nói đúng thứ khách đang chọn. Dùng lại ảnh đã duyệt ở T75, T78, T79, T80. Mặt dây kèm dây là ảnh ghép: mặt dây giữ nguyên, dây mắc xích 1 li uốn theo đường võng, cỡ dây tính theo cỡ đá.

![Mặt dây 3 cánh và 4 cánh hoa](mat-day-hoa.jpg)

![Mặt dây một viên và dây trơn](mot-vien-va-day.jpg)

![Bông tai](bong-tai.jpg)

| Nhóm | Ảnh dùng |
|---|---|
| Nhẫn, mọi size; bài chỉ có một lựa chọn | Ảnh bìa đã duyệt của món đó |
| Bông tai bán theo đôi hoặc chiếc | Một đôi hoặc một chiếc, ghi 4 li hay 5 li |
| Mặt dây | Mặt dây lẻ, mặt dây kèm dây, dây riêng |
| Dây trơn #2740 | Mắc xích, chấm bi, 42 cm, 45 cm |

Ảnh 4 li nhỏ hơn 5 li để dễ phân biệt, không phải tỷ lệ đo chính xác.

[gan.json](gan.json) ghi từng phân loại dùng ảnh nào và mã ảnh cũ: 164 phân loại của 32 bài Shopee (tệp gộp Size 9–17 thành một dòng), 78 biến thể của 23 sản phẩm website. Các biến thể khác trên website đang tự theo ảnh bìa mới, không phải làm gì. [phan-cong.json](phan-cong.json) là cùng bảng đó ở dạng plugin 0.48.0 đọc được. Riêng #3223 và #3248 dùng loại dây khác, chưa có ảnh dây nên để theo ảnh bìa.

Ảnh phân loại cũ trên Shopee đã tải về máy: `opalina-anh-nen-trang/ra-soat-t87/phan-loai-cu/`, 90 ảnh.

## 4. Dựng lại và kiểm tra

```
python -B -X utf8 docs/trang-tri/t87/xo-day.py 1530 1531 1532 1533 1534 1535 1536 1537 1538 1555 1547 1547:4 1548 1548:4 3653 3657 3661 3665
node docs/trang-tri/t87/dung.mjs <nhóm>
python -B -X utf8 docs/trang-tri/t87/tong-quan.py
python -B -X utf8 docs/trang-tri/t87/gan.py <thư mục ra-soat-t87>
```

Đã kiểm: 78 ảnh 2000 × 2000, dưới 2 MB, không trùng, không mất dấu, không chồng chữ. Đã xem ở 100% và ở 100 px.

## 5. Kết quả đổi trên hai sàn

**Chủ shop đồng ý, đã đổi từ 22:17 ngày 31/12/2026 bằng plugin 0.48.0, đọc lại hai sàn đầu ngày 01/01/2027.**

| Việc | Kết quả |
|---|---|
| Kho R2 | Đủ 78 ảnh, 28,5 MB, tệp nào cũng đọc lại và so MD5 ngay lúc tải lên |
| Website | 78 trên 78 biến thể của 23 sản phẩm hiện đúng ảnh. SKU, giá, tồn, trạng thái so trước và sau: không lệch chỗ nào |
| Shopee | 31 trên 32 bài, 147 phân loại. Plugin đọc lại sau khi ghi, đối chiếu ảnh, SKU, giá, danh sách phân loại |
| Còn lại | Bài 45763616738 đang chờ Shopee duyệt, 17 phân loại. Duyệt xong thì bấm đổi, bảng gán đã có sẵn |
| Đã xem bằng mắt | Mọi phân loại trên Shopee; trang bán hàng #1555 khi chọn "Combo (Mặt + Dây 42cm)" |

- Bài 45716406951 đang có combo khuyến mãi mà Shopee vẫn nhận ảnh mới. Không phải chờ hết chương trình.
- Bài 51713596207 có hai tên thừa một dấu cách ("1 đôi xanh lá  4 li", "1 đôi xanh lá  5 li") nên lần đầu giữ ảnh cũ. Đã sửa bảng gán và đổi nốt. Plugin 0.48.1 bỏ qua chênh lệch dấu cách.
- Ô tải ảnh của 0.48.0 không nhận tệp, sửa ở 0.48.1. Lần này tải được nhờ nạp thêm phần dữ liệu còn thiếu ngay trong trình duyệt.

**Quay lại ảnh cũ:** Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh phân loại, bấm **Khôi phục ảnh cũ** ở dòng cần trả. Ảnh cũ trên website còn trong Thư viện, mã ảnh trước và sau của từng biến thể:

| Sản phẩm | Biến thể: ảnh cũ → ảnh mới |
|---|---|
| #1530 | 2333: 1495 → 4260; 2334: 2328 → 4257; 2335: 1495 → 4261; 2729: 1495 → 4262 |
| #1531 | 2336: 1497 → 4263; 2337: 2328 → 4257; 2338: 1497 → 4264; 2737: 1497 → 4265 |
| #1532 | 2339: 1496 → 4266; 2340: 2328 → 4257; 2341: 1496 → 4267; 2734: 1496 → 4268 |
| #1533 | 2342: 1498 → 4269; 2343: 2328 → 4257; 2344: 1498 → 4270; 2738: 1498 → 4271 |
| #1534 | 2345: 1502 → 4272; 2346: 2328 → 4257; 2347: 1502 → 4273; 2735: 1502 → 4274 |
| #1535 | 2313: 1503 → 4275; 2314: 2328 → 4257; 2315: 1503 → 4276; 2707: 1503 → 4277 |
| #1536 | 2348: 1504 → 4278; 2349: 2328 → 4257; 2350: 1504 → 4279; 2685: 1504 → 4280 |
| #1537 | 2351: 1505 → 4281; 2352: 2328 → 4257; 2353: 1505 → 4282; 2708: 1505 → 4283 |
| #1538 | 2354: 1506 → 4284; 2355: 2328 → 4257; 2356: 1506 → 4285; 2686: 1506 → 4286 |
| #1541 | 3650: 3961 → 4287; 3651: 3961 → 4288 |
| #1542 | 3648: 3931 → 4289; 3649: 3931 → 4290 |
| #1543 | 3646: 3911 → 4291; 3647: 3911 → 4292 |
| #1544 | 2727: 3921 → 4293; 2728: 3921 → 4294 |
| #1545 | 2723: 3991 → 4295; 2724: 3991 → 4296; 2725: 3991 → 4297; 2726: 3991 → 4298 |
| #1546 | 2719: 3951 → 4300; 2720: 3951 → 4299; 2721: 3951 → 4301; 2722: 3951 → 4302 |
| #1547 | 2357: 1515 → 4303; 2358: 2328 → 4257; 2359: 1515 → 4304; 2732: 1515 → 4305; 2733: 1515 → 4306 |
| #1548 | 2360: 1516 → 4307; 2361: 2328 → 4257; 2362: 1516 → 4308; 2730: 1516 → 4309; 2731: 1516 → 4310 |
| #1555 | 2330: 1554 → 4256; 2331: 2328 → 4257; 2332: 1554 → 4258; 2736: 1554 → 4259 |
| #2740 | 2742: 2747 → 4311; 2743: 2747 → 4312; 2744: 2748 → 4313; 2745: 2748 → 4314 |
| #3653 | 3654: 4198 → 4315; 3655: 4198 → 4316 |
| #3657 | 3658: 4189 → 4317; 3659: 4189 → 4318 |
| #3661 | 3662: 4180 → 4319; 3663: 4180 → 4320 |
| #3665 | 3666: 4207 → 4321; 3667: 4207 → 4322 |
