# Bông tai nụ Citrine 4 li · Bản duyệt lại T74

Ngày 30/12/2026, một bộ #1544 (OPL-E3-CIT-4). Chỉ xem trên máy của chủ shop. Chưa áp dụng hàng loạt.

**Bản cũ.** Đã duyệt [T75 làm chuẩn](../CHUAN-BO-9-ANH.md). T74 chỉ lưu trên máy: `duyet/tong-quan.jpg`, `duyet/02.jpg`, `chi-tiet.jpg`, `duyet/08.jpg` và `Opalina-1544-T74.zip`.

- Tấm 02 dùng ảnh người mẫu thật OPL-E4-CIT-4-2.jpg của chủ shop. Dùng công cụ tạo ảnh tích hợp để thay phần bông tai bốn cánh bằng minh họa nụ E3. Bốn chấu là bốn chấm bạc sát mép đá. Căn theo vị trí và đường kính viên đá trên ảnh chụp, khoảng 156 px trước khi thu ảnh. Đây là tỷ lệ ước lượng.
- Tấm 08 dùng lại [ảnh gói quà gốc](../img/qua.webp) của Opalina. Nhẫn ngọc trai trong hộp chỉ minh họa cách đóng gói.
- Bảy tấm còn lại giữ nguyên từng byte từ T73. Không thay đổi các ảnh cận sản phẩm.

## Kiểm tra trên máy

Chạy `node docs/trang-tri/t74/dung.mjs` với trình dựng và phông của T69, bộ T73, ảnh chụp `local/model.jpg` và chi tiết `local/citrine.png`. Lệnh chỉnh ảnh ở `local/lenh-minh-hoa.txt`. Ảnh người mẫu, chi tiết, bản xuất và ZIP chỉ lưu trên máy.

Đã kiểm tra chín JPEG khác nhau, 2.000 × 2.000 px, mỗi ảnh dưới 2 MB. So SHA-256 từng tệp trong ZIP với bản xuất và bảy tấm giữ lại với bản T73. Đã xem tổng thể và chi tiết ảnh đeo. Công cụ đo màu của dự án báo khớp ở vùng 1086,1483–1162,1559 của ảnh 02 (36° so với ảnh chuẩn 39°).
