# T77 · Bộ 9 Ảnh nhẫn theo chuẩn T75

**Ngày 30/12/2026. Đang chờ chủ shop duyệt bộ đầu tiên, #1521.** Chưa duyệt thì chưa dựng #1520, #1522, #1523, #1524. Chưa ghi gì lên website, Shopee hay R2.

[So trước và sau](so-sanh-1521.jpg) · [Bìa](duyet/1521/01.jpg) · [Chính diện](duyet/1521/03.jpg) · [Thông số](duyet/1521/04.jpg) · [Chuẩn T75](../CHUAN-BO-9-ANH.md)

![Hàng trên là T71 và T72, hàng dưới là T77](so-sanh-1521.jpg)

## #1521 · Nhẫn Citrine Thiên Nhiên 7 Li (OPL-RG-CIT-7)

| Tấm | Nội dung | Nguồn |
|---|---|---|
| [01](duyet/1521/01.jpg) | Bìa chính diện, sáu chấu mảnh, bóng và phản chiếu ngắn dưới chân nhẫn | Sửa từ 1482 của T72 |
| 02 | Ảnh người thật đeo đúng nhẫn này. Chỉ viên đá đổi về màu chuẩn, mọi điểm ngoài viên đá giữ nguyên | Ảnh gốc 2182 trên website |
| [03](duyet/1521/03.jpg) | Nhìn từ trên, thấy trọn mặt đá | Dựng mới theo ảnh 2182, 2163 |
| [04](duyet/1521/04.jpg) | Dùng lại tấm 03. Hai vạch thước đúng hai mép viên đá 7 mm, không tính chấu | Thuộc tính sản phẩm trên website |
| [05](duyet/1521/05.jpg) | Góc nghiêng | Sửa từ 2161 của T70 |
| [06](duyet/1521/06.jpg) | Nhẫn nằm, nhìn từ phía sau, thấy lòng nhẫn | Dựng mới |
| [07](duyet/1521/07.jpg) | Cận ổ đá, đĩa bạc, vành đá nhỏ và hai vai | Dựng mới theo ảnh 1482, 2161 |
| [08](duyet/1521/08.jpg), [09](duyet/1521/09.jpg) | Gói quà, bảo hành và kiểm định | Giữ nguyên của T75, cùng dòng Citrine |

**Trên máy chủ shop:** `duyet/1521/tong-quan.jpg`, `duyet/1521/02.jpg`, `Opalina-1521-T77.zip`. Ba tệp này có ảnh người thật nên không đưa lên GitHub.

**Cần chủ shop đối chiếu với nhẫn thật**

- 01, 03–07 là ảnh minh họa dựng bằng AI. Chấu được làm mảnh hơn nhẫn thật một chút theo yêu cầu; xem ảnh chụp 1482, 2163, 2182.
- Số viên đá nhỏ ở vành cổ và hai vai có thể khác nhẫn thật một hai viên.
- Ảnh 2160 trong bài đang bán là nhẫn bốn chấu, không phải mẫu này. Không dùng ở đây.
- Mô tả sản phẩm ghi "do Opalina tự chụp trên mẫu thật". Nếu đăng bộ này thì cần sửa câu đó.

## Dựng lại, làm món khác

1. Lời dặn Codex ở [lenh-1521.txt](lenh-1521.txt). Mọi bản thử nằm ở kho ảnh cạnh repo, `nhan-bo-9-anh-t77/1521/`.
2. `python -B -X utf8 docs/trang-tri/t77/nen.py <ảnh Codex> docs/trang-tri/t77/nguon/<mã>/n<tấm>.png` đưa nền về trắng tuyệt đối, bạc về màu trung tính. Ảnh Codex đã có bóng, **không đổ thêm bóng**.
3. Ảnh đeo: sửa màu viên đá bằng [ghep.py](../mau-da/ghep.py) với [viec-2182.json](viec-2182.json), cắt vuông vào `local/<mã>/deo.jpg`, 2.000 × 2.000 px.
4. Thêm mã vào [mon.json](mon.json): chữ, vị trí từng tấm, `vien` là mép trái, mép phải và hàng giữa của viên đá trên ảnh 03.
5. `node docs/trang-tri/t77/dung.mjs <mã>` rồi `python -B -X utf8 docs/trang-tri/t77/kiem.py <mã> --dong-goi`. Cần phông và Edge như [T69](../t69/README.md).

**Lỗi AI đã gặp với nhẫn, phải soi:** đầu chấu nhọn như gai; chấu cụt giữa viên đá khi yêu cầu làm mảnh; mảnh trong suốt lạ dưới viên đá; đáy viên đá như một chóp rời; viền vòng bị bóng ma; bạc đục như nhựa.

## Đã kiểm tra #1521

- Chín JPEG khác nhau, 2.000 × 2.000 px, nặng nhất 736.495 byte. ZIP chỉ có 01–09. Dựng lại lần hai giống hệt từng byte.
- Màu đá bảy tấm 37–40°, chuẩn 39°. Độ sáng 121–145, chuẩn 140. Mép viên đá ở tấm 04 trùng hai vạch thước.
- Đã xem bảng tổng quan khi thu nhỏ và phóng to ổ đá từng tấm: đủ sáu chấu ở 01, 02, 03, 05, 07. Tấm 06 thấy bốn chấu, hai chấu còn lại khuất sau viên đá.
