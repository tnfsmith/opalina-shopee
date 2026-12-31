# T87 · Rà soát hai sàn và ảnh nhỏ cho từng phân loại

**Trạng thái ngày 31/12/2026: rà soát xong, chủ shop đã duyệt 78 ảnh phân loại. Chưa ghi lên website, Shopee hay R2, chờ plugin 0.48.0.**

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
