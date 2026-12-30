# T70 · Phục dựng vòng nhẫn Opalina

**Cập nhật T72 ngày 30/12/2026.** Ảnh 1482 đã chuyển sang góc chính diện, vòng tròn đầy và ổ sáu chấu. Hai bảng xem bên dưới đã dùng ảnh mới. [So bìa cũ và mới của #1521](../t71/citrine-truoc-sau.jpg).

**Bộ duyệt ngày 29/12/2026.** Có 16 ảnh nền trắng với 20 lượt nhẫn. Chưa đăng lên website, Shopee hoặc R2. Không dùng các bản dựng này làm ảnh chụp thật. Chủ shop cần kiểm tra hình dáng, chấu, dãy đá hai bên và tỷ lệ so với món thật trước khi chọn ảnh.

[Xem từng cặp trước và sau](truoc-sau.jpg) · [Mở thư mục PNG](duyet/)

![Mười ảnh nhẫn đơn, năm ảnh phối bộ và một ảnh năm màu đá](tong-quan.jpg)

| Dòng nhẫn | Góc chính | Góc khác | Phối bộ |
|---|---|---|---|
| Moissanite xanh lá | [1481](duyet/1481.png) | [2173](duyet/2173.png) | [2172](duyet/2172.png) |
| Citrine | [1482](duyet/1482.png) | [2161](duyet/2161.png) | [2162](duyet/2162.png) |
| Amethyst | [1483](duyet/1483.png) | [2159](duyet/2159.png) | [2128](duyet/2128.png) |
| Garnet | [1484](duyet/1484.png) | [2165](duyet/2165.png) | [2166](duyet/2166.png) |
| Moissanite trắng | [1485](duyet/1485.png) | [2177](duyet/2177.png) | [2179](duyet/2179.png) |

[2168 · Năm màu đá](duyet/2168.png) giữ thứ tự Citrine, xanh lá, Amethyst ở hàng trên, trắng và Garnet ở hàng dưới. Hai hàng cách nhau để thấy trọn cả năm vòng.

## Cách làm và giới hạn

- Dùng công cụ tạo ảnh tích hợp của Codex cho 10 nhẫn đơn và ảnh 2168. Lấy dáng ở ảnh khuyết, tham khảo độ dày và độ cong từ các góc trọn vòng 2156, 2160, 2171 và 2176. Màu đá theo chuẩn 2098, 2091, 2087, 2094 và 2080 của Opalina.
- Yêu cầu nối liền hai đầu theo đường cong của vòng, thu nhẹ độ dày theo góc nhìn, để phần dưới bằng bạc trơn, giữ viền sáng và bóng mềm dưới điểm chạm. Không thêm chữ, giá đỡ hay mảng phản chiếu đen. Phần khuất được ước lượng theo ảnh tham chiếu. AI cũng có thể thay đổi chi tiết nhỏ ở ổ đá và vai nhẫn.
- Ảnh đơn và ảnh 2168 có cạnh 1.254 px. Năm ảnh phối bộ có cạnh 2.400 px. Mỗi bộ dùng nhẫn ở cột **Góc khác** cùng hàng. Giữ dây, mặt dây và bông tai từ ảnh bộ gốc. Ảnh 2128 có đoạn dây mờ và đứt quãng phía trên từ trước, nằm ngoài vùng nhẫn.
- Các ảnh thấy trọn vòng, nhẫn cắm trong hộp và ảnh chụp có người đeo vẫn giữ nguyên. Không thay ảnh nguồn T68. Bìa T69 dùng ảnh 2156 có sẵn trọn vòng.

## Kiểm tra và dựng lại ảnh phối bộ

1. Xem cả đường viền trong và ngoài trên bản lớn. Đã kiểm tra 20 lòng nhẫn tách biệt với nền ngoài khi tô lan từ góc ảnh, với ngưỡng trắng 242/255. Kiểm tra này chỉ phát hiện khe hở.
2. Đã đo 16 viên có màu bằng [do.py](../mau-da/do.py). Tất cả nằm trong ngưỡng lệch góc màu 10° và độ sáng giữa 40 mức so với chuẩn. Bốn viên Moissanite trắng đã xem bằng mắt. Ảnh nhiều món chỉ đo vùng viên trên nhẫn.
3. Để ghép lại năm bộ từ thư mục gốc repo, dùng PHP có GD và kho ảnh Opalina nằm cạnh repo. Lệnh ghi lại năm PNG ở cột **Phối bộ**. Ảnh 2128, 2166 và 2172 lấy từ kho đã duyệt T68. Ảnh 2162 và 2179 lấy ở `tach-nen/png-trong-suot`.

```powershell
php -d memory_limit=512M docs/trang-tri/t70/phoi-bo.php ../opalina-anh-nen-trang
```

4. Tên số chỉ mã ảnh nguồn. Bản PNG dùng để lưu và duyệt. Khi chọn tệp đăng, dùng bản JPEG dưới 2 MB. Không tự đưa ảnh lên sàn.
