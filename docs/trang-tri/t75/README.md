# T75 · Bông tai nụ Citrine thiên nhiên 4 li · #1544

**Chủ shop duyệt T75 làm mẫu chuẩn ngày 30/12/2026.** Áp dụng [quy cách chung về bóng, chữ và bố cục](../CHUAN-BO-9-ANH.md) cho các bộ tiếp theo. Mẫu đối chiếu: OPL-E3-CIT-4, `cfc759e`. Chưa thay ảnh đang bán, kho R2, khung hay mã plugin.

[So chấu trước và sau trên sáu tấm](so-sanh.jpg) · [Bìa](duyet/01.jpg) · [Chính diện](duyet/03.jpg) · [Thước 4 mm](duyet/04.jpg)

![Sáu góc trước và sau khi thu chấu](so-sanh.jpg)

## Dùng đúng bản

| Tấm | Nội dung |
|---|---|
| [01](duyet/01.jpg) | Bìa giữ logo, tên, bóng và khoảng trống của T73. Chấu chỉ là chấm bạc nhỏ sát mép đá. |
| 02 | Ảnh mẫu thật đã ghép nụ E3, giữ nguyên T74. Tỷ lệ đeo là ước lượng, không phải ảnh chụp nguyên bản. Chỉ xem trên máy chủ shop. |
| [03](duyet/03.jpg) · [04](duyet/04.jpg) | Bốn đầu chấu tròn trên mỗi viên. Tấm thông số dùng chính chiếc bên phải của 03. Hai vạch 710–1.290 cách nhau 580 px, chỉ đường kính đá 4 mm, không tính chấu. |
| [05](duyet/05.jpg) · [06](duyet/06.jpg) · [07](duyet/07.jpg) | Hai góc nghiêng, mặt sau và một chiếc phóng lớn. Chân chấu mảnh hơn. Giữ chốt cánh bướm. |
| [08](duyet/08.jpg) | Gói quà gốc như T74. Nhẫn ngọc trai trong hộp chỉ minh họa cách gói. Không dùng hộp thử AI của T73. |
| [09](duyet/09.jpg) | Giữ chính sách bảo hành và kiểm định của T74. Khách trả phí DOJILAB nếu yêu cầu. |

**Trên máy chủ shop:** mở `duyet/tong-quan.jpg`, `duyet/02.jpg` hoặc `Opalina-1544-T75.zip` ngay trong thư mục này. GitHub công khai chỉ có tám tấm không chứa người mẫu thật. Không thêm ảnh mẫu, bảng tổng quan có người mẫu hay ZIP vào Git. Không dùng ảnh đeo AI của T73 để lấp tấm thiếu trên máy khác.

## Dựng và kiểm tra

- [T73](../t73/README.md): thu bìa, bỏ tiêu đề lặp, chuyển ảnh đeo lên số 02. [T74](../t74/README.md): thay ảnh đeo, trả lại gói quà cũ. T75 chỉ đổi **01, 03, 04, 05, 06, 07**. Các tấm minh họa đã qua AI, cần chủ shop đối chiếu chấu và tỷ lệ với hàng thật.
- [Lời dặn](local/lenh.txt) và năm PNG sản phẩm `local/nu{1,3,5,6,7}.png` là nguồn phần thay đổi. Không cần tạo ảnh lại. [Trình dựng](dung.mjs) dùng nền và chữ T73 giống T74, 02 thật từ T74 và 08 đã giữ ở T75. Dùng hai phông bổ sung và Edge như [T69](../t69/README.md).
- Từ gốc repo, chạy `python -B -X utf8 docs/trang-tri/t75/kiem.py` với Pillow để kiểm tám tấm công khai. Trên máy có đủ bộ T74 và T75, chạy `node docs/trang-tri/t75/dung.mjs`, sau đó `python -B -X utf8 docs/trang-tri/t75/kiem.py --local`. Bản dựng kiểm tra nằm ở `local/kiem-lai/`, không thay bộ đã duyệt. T75 dùng lại chữ đã ghép nên danh sách khối chữ mới trống; kiểm vùng chữ bằng cách so ảnh, không coi danh sách trống là đã kiểm.
- Đã kiểm 9 JPEG khác nhau, 2.000 × 2.000 px, lớn nhất 818.674 byte. ZIP chỉ có 01–09 và trùng từng byte. Dựng lại khớp cả 9 ảnh và bảng tổng quan. 02, 08, 09 trùng T74. Mười vùng đá trên sáu tấm đã sửa đo 36,8–39,6°, chuẩn 2091 là 39°. Ở đường ngang y = 720, đá của 04 trải từ x = 707 đến 1.290, lệch tối đa 3 px so với vạch thước. Đã xem bảng so sánh và tổng quan.

**Tiếp theo:** dùng T75 làm chuẩn thiết kế cho sản phẩm mới. Căn bóng theo từng món, kiểm đúng số chấu và tỷ lệ thật. Lưu bản mới riêng, không ghi đè mẫu chuẩn. Không tự đăng, đổi mẫu đang bán hay phát hành plugin.
