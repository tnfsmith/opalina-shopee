# T80 · Bộ 9 Ảnh cho bốn dây chuyền

**Dựng ngày 31/12/2026. Chủ shop duyệt cả bốn bộ cùng ngày.** Chưa ghi gì lên website, Shopee hay R2. Duyệt ở đây là duyệt hình, chưa phải duyệt đăng.

[Đặt cạnh ảnh chụp thật](doi-chieu-hang-that.jpg) · [Cả bốn dây chuyền](bon-day-chuyen.jpg) · [Chuẩn T75](../CHUAN-BO-9-ANH.md)

![Ảnh chụp thật và mẫu dựng](doi-chieu-hang-that.jpg)

## Bốn bộ

![Bốn dây chuyền, tấm 01, 03, 05, 06, 07](bon-day-chuyen.jpg)

| Mã | Dây chuyền | Xem | Tấm 02 (ảnh gốc) |
|---|---|---|---|
| #1539 | Dây Chuyền Xuyên Tâm Ngọc Trai Biển 8 Li | [01](duyet/1539/01.jpg) [03](duyet/1539/03.jpg) [04](duyet/1539/04.jpg) [05](duyet/1539/05.jpg) [06](duyet/1539/06.jpg) [07](duyet/1539/07.jpg) [09](duyet/1539/09.jpg) | Đeo thật 1508 |
| #1540 | Dây Chuyền Xuyên Tâm Sắc Hồng Ngọc Trai Biển 8 Li | [01](duyet/1540/01.jpg) [03](duyet/1540/03.jpg) [04](duyet/1540/04.jpg) [05](duyet/1540/05.jpg) [06](duyet/1540/06.jpg) [07](duyet/1540/07.jpg) [09](duyet/1540/09.jpg) | Bối cảnh thật 1507, không có ảnh đeo |
| #2859 | Dây Chuyền Đính Bướm Ngọc Trai Biển 8 Li | [01](duyet/2859/01.jpg) [03](duyet/2859/03.jpg) [04](duyet/2859/04.jpg) [05](duyet/2859/05.jpg) [06](duyet/2859/06.jpg) [07](duyet/2859/07.jpg) [09](duyet/2859/09.jpg) | Đeo thật 2119 |
| #2740 | Dây Chuyền Mắc Xích, Dây Chuyền Chấm Bi 1 Li | [01](duyet/2740/01.jpg) [03](duyet/2740/03.jpg) [04](duyet/2740/04.jpg) [05](duyet/2740/05.jpg) [06](duyet/2740/06.jpg) [07](duyet/2740/07.jpg) [09](duyet/2740/09.jpg) | Hai ảnh thật trên cổ trưng bày, 2328 và 2746 |

## Cấu tạo thật, mọi góc phải giữ đủ

- **#1539:** dây bạc gồm các mắt tròn dẹt có vân khía tỏa ra, nối nhau bằng mắt trơn nhỏ. Dây luồn xuyên qua viên ngọc, không có khoen treo.
- **#1540:** dây sắc hồng bện kiểu đuôi chồn, luồn xuyên qua viên ngọc.
- **#2859:** ba con bướm nối nhau: hai con đính đá, con giữa trơn. Một đoạn dây buông từ con thứ ba, cuối dây là viên ngọc. Chỉ có **một** đoạn dây buông.
- **#2740:** mắc xích là mắt bầu dục dẹt, **có khe hở ở giữa**, nối bằng mắt rất nhỏ. Chấm bi là hạt tròn trơn đều nhau.

## Cần chủ shop xem

- **#2740 là Bạc S925**, chủ shop xác nhận 31/12/2026. Tấm 04 dựng trước đó nên chưa ghi chất liệu; thêm dòng này trước khi đăng món này.
- **Khóa dây ở tấm 06 của #2740** dựng từ một ảnh chụp nhỏ. Chủ shop xác nhận đúng, 31/12/2026.
- **Màu ngọc của #1540:** ảnh chụp ngả vàng vì ánh sáng ấm. Mẫu dựng để trắng hồng nhẹ. Chủ shop xác nhận giống viên thật, 31/12/2026.
- **#1540 không có ảnh người đeo.** Tấm 02 dùng ảnh bối cảnh thật của chính món này.
- **Ảnh 2119 đang nằm nhầm chỗ:** ảnh người đeo dây bướm, nhưng website đang để trong #1539. Bộ mới dùng ảnh này cho #2859.
- Độ dài dây của #1539 và #1540 chưa ghi ở đâu, nên tấm 04 không nói. Không có ảnh khóa của ba dây ngọc trai, nên không dựng khóa.

**Trên máy chủ shop:** `duyet/<mã>/02.jpg`, `duyet/<mã>/tong-quan.jpg`, `Opalina-<mã>-T80.zip`. Các tệp này có ảnh người nên không đưa lên GitHub.

## Dựng lại

1. Kho ảnh cạnh repo, thư mục `day-chuyen-bo-9-anh-t80/`: `ban-codex/` là mọi bản Codex dựng, `ban-chot/` là 20 góc đã chọn, `loi-dan/` là lời dặn, `cong-cu/` là lệnh đã dùng, `anh-02/` là ảnh cho tấm 02 (chép vào `docs/trang-tri/t80/local/<mã>/deo.jpg`).
2. Làm nền trắng: `python -B -X utf8 docs/trang-tri/t80/nen.py <ảnh> docs/trang-tri/t80/nguon/<mã>/n<tấm>.png`. Thêm `--lat` để lật ngang, `--dam` cho dây trơn, `--bac=x,y,r` để khử ám vàng của bạc mà chừa viên ngọc. `cong-cu/dat.sh` ghi đủ cờ của từng tấm.
3. Chỉnh màu ngọc cho đều giữa các góc: `mau-ngoc.py`, đã dùng cho tấm 05 của #1539 và tấm 05, 06 của #2859.
4. Dựng và kiểm: `node docs/trang-tri/t80/dung.mjs <mã>`, rồi `python -B -X utf8 docs/trang-tri/t80/kiem.py <mã> --dong-goi`. Vị trí và chữ nằm ở [mon.json](mon.json).

## Đã kiểm tra

- Bốn trên bốn bộ qua `kiem.py`: chín JPEG khác nhau, 2.000 × 2.000 px, nặng nhất 1,28 MB. Mỗi ZIP chỉ có 01–09.
- Thước tấm 04 lệch mép viên ngọc không quá 3 px trên ảnh 2.000 px.
- Dây bạc không ám màu, dây hồng đúng sắc hồng.
- Đã xem khi thu nhỏ và soi mép ngọc, mắt dây, chân bóng ở cỡ thật. Đã đặt cạnh ảnh chụp thật để so mắt dây.
