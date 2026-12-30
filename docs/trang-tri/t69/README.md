# T69 · Bộ 9 Ảnh dùng để duyệt

**Bản thử ngày 29/12/2026.** Duyệt Bông Tai Nụ Citrine Thiên Nhiên 4 Li (#1544) theo [T75](../t75/README.md). Hai bìa cuối dùng để thử cách đặt bóng và xuống dòng trên sản phẩm khác. Chưa thay ảnh đang bán.

## So bìa cũ và mới

Bên trái là bìa đang dùng khi lấy mẫu. Bên phải là đề xuất. Giữ logo Opalina từ khung gốc. Đôi bông tai lớn hơn, có bóng sát từng chân và hình phản chiếu nhạt dần. Tên sản phẩm dùng chữ nghiêng màu nâu.

![Bìa cũ bên trái và bìa đề xuất bên phải](duyet/so-sanh.jpg)

## Bộ Citrine

![Chín tấm theo thứ tự từ trái sang phải, mỗi tấm rộng 390 px](duyet/tong-quan.jpg)

| Mở ảnh 2.000 × 2.000 px | Điểm cần duyệt |
|---|---|
| [01 · Bìa](duyet/01.jpg) | Độ rõ của cạnh bạc, độ đậm của bóng và kiểu chữ tên món |
| [02 · Cận cảnh](duyet/02.jpg) | Khoảng trống trên dấu tiếng Việt, dưới chữ và cạnh logo |
| [03 · Nhiều góc nhìn](duyet/03.jpg) | Đủ hai chiếc ở từng góc, thấy trọn chốt phía sau |
| [04 · Thông số](duyet/04.jpg) | Bốn ô dễ đọc khi thu nhỏ, giữ loại đá, nguồn gốc, cỡ, chất liệu và giác cắt |
| [05 · Gói quà](duyet/05.jpg) | Nhẫn trong hộp chỉ minh họa. Khách trả phí nếu yêu cầu phiếu DOJILAB |
| [06](duyet/06.jpg) · [07](duyet/07.jpg) · [08](duyet/08.jpg) · Ảnh thật | Giữ phần chụp, thay chữ ở dải dưới |
| [09 · Bảo hành và kiểm định](duyet/09.jpg) | Tách quyền lợi bảo hành khỏi phí kiểm định. Citrine không kèm thẻ GRA |

## Hai bìa thử riêng

| [10 · Nhẫn Amethyst 7 Li](duyet/10.jpg) | [11 · Mặt dây Moissanite xanh lá 4 Li](duyet/11.jpg) |
|---|---|
| ![Nhẫn, ảnh nguồn 2156](duyet/10.jpg) | ![Mặt dây, ảnh nguồn 2144](duyet/11.jpg) |
| Góc 2156 thấy trọn vòng nhẫn. Bóng tiếp xúc nằm dưới thân nhẫn. | Bóng nhẹ theo viền món đang treo. Tên chia hai dòng và giữ số đo. |

## Khi dựng lại

Chỉ cần các ảnh trong [duyet](duyet/) để xem. Để dựng lại trên máy có kho ảnh Opalina, dùng Node.js và Edge. Có thể đặt biến `EDGE_PATH` tới tệp chạy của trình duyệt. Không cần đăng nhập hay kết nối R2.

1. Chuẩn bị thư mục `local/` cạnh `dung.mjs`. Máy làm T69 đã có các tệp này. Giữ bản cũ 2.000 × 2.000 px của #1544, theo thứ tự ngày 29/12/2026. Tệp `cu-1.jpg` để so bìa, `cu-2.jpg`, `cu-6.jpg`, `cu-7.jpg`, `cu-8.jpg` cung cấp phần ảnh chụp. Không lấy bản đã thay chữ làm nguồn cho lần sau.
2. Trong `local/`, dùng [Lora Italic](https://raw.githubusercontent.com/google/fonts/main/ofl/lora/Lora-Italic%5Bwght%5D.ttf) với tên `Lora-Italic.ttf` và [Plus Jakarta Sans](https://raw.githubusercontent.com/google/fonts/main/ofl/plusjakartasans/PlusJakartaSans%5Bwght%5D.ttf) với tên `Jakarta.ttf`. Mã kiểm tra hai tệp nằm trong `dung.mjs`. Nếu phông thay phiên bản, đối chiếu lại dấu và độ rộng chữ trước khi cập nhật mã kiểm tra.
3. Kiểm tra năm PNG trong kho `opalina-anh-nen-trang` theo đường dẫn trong [dung.mjs](dung.mjs). Bông tai dùng 2091, 1512 và 2090. Nhẫn và mặt dây dùng 2156 và 2144 đã duyệt màu ở T68.
4. Chạy từ thư mục gốc của repo với kho ảnh ở cạnh repo.

```powershell
node docs/trang-tri/t69/dung.mjs ../opalina-anh-nen-trang
```

Lệnh ghi lại 11 ảnh, bảng tổng quan và ảnh so sánh trong `duyet/`. Xem `kiem-tra.json` để kiểm tra vị trí chữ và `thu-ten-dai.json` để kiểm tra tên sau khi ngắt dòng. Hai tệp này chỉ dùng trên máy. So ảnh ở cỡ đầy đủ và khi thu nhỏ. Thử lại nếu thấy bóng chạm chữ, mất chấu, mất dấu hoặc mép ảnh bị cắt.

## Khi chủ shop duyệt

- Ghi lại mẫu được chọn, ngày duyệt và phạm vi. Bản duyệt này chưa thay đổi plugin. Không tải cả thư mục lên sàn.
- [mau.js](mau.js) đặt bóng theo từng góc chụp cụ thể. Khi mở rộng, kiểm tra điểm chạm riêng cho mỗi món. Không dùng chung tọa độ đôi Citrine cho mọi sản phẩm. Giữ màu đá theo [mục 24](../../PLAN-TRANG-TRI.md#24-ảnh-tách-nền-làm-lại-bằng-codex-giữ-đúng-màu-đá-2026-12-28).
- Khi tích hợp, xem [Composer::fit()](../../../src/Catalog/Decor/Composer.php) vì hàm này có thể bỏ từ cuối khi chữ quá dài. Đo cả nét nghiêng và dấu, chuẩn hóa Unicode, giữ số đi cùng đơn vị. Tên không vừa hai dòng phải chuyển sang duyệt riêng. Kiểm thử cả bản dựng bằng PHP vì kích thước chữ có thể khác trình duyệt.
- Kiểm tra lại nội dung bảo hành và kiểm định theo dòng hàng. Xem trước ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu**. Để chủ shop quyết định việc ghi lên từng sàn. Bài nhiều sản phẩm cần kiểm tra đủ ảnh của từng món.
