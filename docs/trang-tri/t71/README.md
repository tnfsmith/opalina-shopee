# T71 · Sáu bộ ảnh chờ duyệt ngày 30/12/2026

**Riêng bông tai #1544:** đã duyệt [T75 làm chuẩn](../CHUAN-BO-9-ANH.md). Bản #1544 bên dưới và trong trang xem T71 chỉ để đối chiếu.

Mở [index.html](index.html) trên máy để đổi sản phẩm và xem từng tấm. Dùng phím mũi tên để chuyển ảnh. Trên GitHub, chọn một trong các bảng dưới đây. Bộ này thay cho bản xem thử T69 của #1544 và dùng lại các góc nhẫn T70. Ảnh đang bán, kho R2 và mã plugin vẫn giữ nguyên.

| Sản phẩm | Bảng 9 tấm | Cận cảnh | Góc khác | Phối bộ hoặc mặt trên |
|---|---|---|---|---|
| Nhẫn Moissanite Xanh Lá | [#1520](duyet/1520/tong-quan.jpg) | [02](duyet/1520/02.jpg) | [07](duyet/1520/07.jpg) | [08](duyet/1520/08.jpg) |
| Nhẫn Citrine Thiên Nhiên | [#1521](duyet/1521/tong-quan.jpg) | [02](duyet/1521/02.jpg) | [07](duyet/1521/07.jpg) | [08](duyet/1521/08.jpg) |
| Nhẫn Amethyst Thiên Nhiên | [#1522](duyet/1522/tong-quan.jpg) | [02](duyet/1522/02.jpg) | [07](duyet/1522/07.jpg) | [08](duyet/1522/08.jpg) |
| Nhẫn Garnet Thiên Nhiên | [#1523](duyet/1523/tong-quan.jpg) | [02](duyet/1523/02.jpg) | [07](duyet/1523/07.jpg) | [08](duyet/1523/08.jpg) |
| Nhẫn Moissanite Trắng | [#1524](duyet/1524/tong-quan.jpg) | [02](duyet/1524/02.jpg) | [07](duyet/1524/07.jpg) | [08](duyet/1524/08.jpg) |
| Bông tai nụ Citrine Thiên Nhiên | [#1544](duyet/1544/tong-quan.jpg) | [02](duyet/1544/02.jpg) | [07](duyet/1544/07.jpg) | [08](duyet/1544/08.jpg) |

## T72 · Sửa bìa nhẫn Citrine #1521 ngày 30/12/2026

[So bìa trước và sau](citrine-truoc-sau.jpg) · [Bìa mới](duyet/1521/01.jpg) · [Cận cảnh](duyet/1521/02.jpg)

Tệp đính kèm trùng mã SHA-256 với bản thử đã loại khi dựng T71. Không tìm thấy tệp trùng trong lịch sử Git, thư mục dự án hoặc kho ảnh trên máy. Bộ duyệt lấy bìa từ [1482](../t70/duyet/1482.png). Góc nghiêng dùng 2161. Ảnh cũ 2160 có kiểu chấu khác.

Ảnh 1482 mới dùng góc chính diện, sáu chấu nhìn rõ, hai vai cân nhau. Dựng bằng AI theo 1482 cũ, tham chiếu thân nhẫn Garnet 1484 và màu Citrine 2091. Đã căn lại khung phóng đại và xuất lại tấm 01–04. Cả bốn vùng đá từ 1482 đều đo được 38° so với chuẩn 39°. 50 tấm khác giữ nguyên. Chờ chủ shop đối chiếu với nhẫn thật trước khi đăng.

## Phạm vi và điểm cần duyệt

- 54 JPEG, mỗi sản phẩm có 9 tấm từ `01.jpg` đến `09.jpg`. Ảnh tổng quan chỉ dùng để xem. Tấm 02 của nhẫn có cả vòng bên trái và ổ đá phóng đại bên phải. Tấm 08 ghi rõ dây chuyền và bông tai không đi kèm nhẫn.
- Dùng công cụ tạo ảnh tích hợp của Codex để làm [12 PNG có kênh trong suốt](nguon/). Các tệp `g` là góc nhẫn, `b` là ảnh phối bộ. Hai tệp `e2`, `e6` dựng từ góc bông tai cũ của T69 và lần lượt dùng ở tấm 06, 02. Ảnh đã chỉnh sửa không mang nhãn “Hình thật sản phẩm”.
- Dùng các góc 2176, 2156, 2171 làm tham chiếu cho nhẫn xanh, tím và đỏ. Nhẫn trắng dùng dáng 2176, màu theo 2080. Nhẫn Citrine lấy ổ đá theo 2161 vì góc 2160 có kiểu chấu khác. Năm ảnh phối dựa trên 2172, 2162, 2128, 2166 và 2179 của T70. Ảnh phối Amethyst đã dựng lại hai dây riêng.
- Chủ shop cần đối chiếu số chấu, dáng ổ, dãy đá bên vai, kích thước tương đối và họa tiết mặt dây với món thật. AI có thể diễn giải khác các chi tiết này. Bóng tiếp xúc và phản chiếu được dựng lại.
- Tấm 05 giữ cảnh gói quà riêng của shop với nhẫn ngọc trai minh họa. Tấm 09 giữ hình thẻ và giấy của shop. Chỉ Moissanite có giấy và thẻ GRA. Phiếu DOJILAB của dòng đá quý làm theo yêu cầu, khách trả phí.

## Dựng lại và kiểm tra

Dùng Node.js và Edge như [T69](../t69/README.md). Đặt hai phông bổ sung trong `t69/local/` theo hướng dẫn đó. Cần các PNG bông tai 2091, 1512 và 2090 trong kho ảnh cạnh repo. Từ thư mục gốc chạy

```powershell
node docs/trang-tri/t71/dung.mjs ../opalina-anh-nen-trang
```

- Lệnh dựng lại 6 thư mục trong `duyet/`, kiểm kích thước, dung lượng, dấu và vị trí chữ. Tệp `kiem-tra.json` ở từng thư mục chỉ lưu trên máy. Có tổng cộng 203 khối chữ. Dựng lại T69 bằng phần dùng chung cho kết quả trùng bản đã lưu.
- Đã xem sáu bảng tổng quan và kiểm lại logo ở năm bìa nhẫn. 54 ảnh đều 2.000 × 2.000 px, lớn nhất 711.374 byte. Không trùng tệp trong từng bộ.
- Đã dựng lần hai cho kết quả trùng cả 54 ảnh và 6 bảng tổng quan. Kiểm tra trên Edge ở chiều rộng 320, 390, 768 và 1.440 px. Cả 54 ảnh đều mở được, chuyển được bằng nút và phím mũi tên, cửa sổ ảnh không tràn ngang.
- Đã kiểm khe hở bằng cách tô lan từ góc trên trái ở phần trong suốt của 10 PNG nhẫn. Màu tô không lọt vào lòng vòng nào. Kiểm này không xác nhận độ chính xác của dáng nhẫn.
- Đã dùng [do.py](../mau-da/do.py) đối chiếu 10 ảnh có đá màu với 2098, 2091, 2087 và 2094. Tấm 08 của bốn bộ nhẫn có đá màu đã kiểm riêng từng viên chủ trên nhẫn, hai mặt dây và hai bông tai. Cả 20 vùng đều đạt trên PNG nguồn và JPEG xuất ra sau khi sửa màu bộ xanh lá. Hai tệp Moissanite trắng được xem bằng mắt.

Chưa áp dụng sang các sản phẩm khác. Chỉ thay ảnh thật sau khi chủ shop duyệt từng bộ và chọn sàn.
