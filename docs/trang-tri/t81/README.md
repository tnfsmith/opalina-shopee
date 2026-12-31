# T81 · Bộ 9 Ảnh cho ba lắc tay ngọc trai

**Dựng ngày 31/12/2026. Chủ shop duyệt cả ba bộ cùng ngày.** Chưa ghi gì lên website, Shopee hay R2. Duyệt ở đây là duyệt hình, chưa phải duyệt đăng.

[Đặt cạnh ảnh chụp thật](doi-chieu-hang-that.jpg) · [Cả ba lắc tay](ba-lac-tay.jpg) · [Chuẩn T75](../CHUAN-BO-9-ANH.md)

![Ảnh chụp thật và mẫu dựng](doi-chieu-hang-that.jpg)

## Ba bộ

![Ba lắc tay, tấm 01, 03, 05, 06, 07](ba-lac-tay.jpg)

| Mã | Lắc tay | Xem | Tấm 02 (ảnh gốc) |
|---|---|---|---|
| #3180 | Lắc Tay Cỏ Bốn Lá Xà Cừ Đen Ngọc Trai Biển 8 Li | [01](duyet/3180/01.jpg) [03](duyet/3180/03.jpg) [04](duyet/3180/04.jpg) [05](duyet/3180/05.jpg) [06](duyet/3180/06.jpg) [07](duyet/3180/07.jpg) | Đeo thật 3178 |
| #3239 | Lắc Tay Cỏ Bốn Lá Xà Cừ Trắng Ngọc Trai Biển 8 Li | [01](duyet/3239/01.jpg) [03](duyet/3239/03.jpg) [04](duyet/3239/04.jpg) [05](duyet/3239/05.jpg) [06](duyet/3239/06.jpg) [07](duyet/3239/07.jpg) | Đeo thật 3237 |
| #3233 | Lắc Tay Đính Bướm Ngọc Trai Biển 8 Li | [01](duyet/3233/01.jpg) [03](duyet/3233/03.jpg) [04](duyet/3233/04.jpg) [05](duyet/3233/05.jpg) [06](duyet/3233/06.jpg) [07](duyet/3233/07.jpg) | Đeo thật 3229 |

Tấm 02 giữ nguyên ảnh chụp, chỉ cắt vuông.

## Cấu tạo thật, mọi góc phải giữ đủ

- **Cỏ bốn lá (#3180, #3239):** ba cỏ và ba ngọc xen kẽ. Đi từ khóa theo chiều kim đồng hồ: cỏ, ngọc, cỏ, ngọc, cỏ, ngọc, thẻ bạc bầu dục, khóa. Cỏ rộng bằng viên ngọc, vành bạc trơn, lòng khảm phẳng. Dây mắt tròn nhỏ. Đoạn dây nối sáu đến bảy khoen (ảnh chụp bị khóa che nên không đếm chắc được), móc vào khoen cuối dây chứ không móc vào khóa.
- **Đính bướm (#3233):** bướm lớn ở giữa khảm trắng hai nửa, hai bên là ngọc, rồi tới hai bướm nhỏ. Bướm nhỏ bằng bạc trơn, một cánh đặc, **một cánh chỉ có viền**, nhìn xuyên qua được. Dây mắt bầu dục mảnh. Không có thẻ bạc.
- Mỗi viên ngọc có hai nắp bạc mỏng ở hai đầu.
- Hai lắc cỏ bốn lá cùng một dáng, chỉ khác màu khảm. Lắc đen đổi từ khuôn trắng.

## Cần chủ shop xem

- **Màu ngọc:** ảnh chụp ngả vàng vì nắng. Mẫu dựng để trắng ngà theo chữ "trắng ngà" trên website. Chủ shop xác nhận giống viên thật, 31/12/2026.
- **Độ dài lắc tay** chưa ghi trên website, nên tấm 04 không nói.
- Thẻ bạc bầu dục để trơn, không khắc chữ, vì ảnh chụp không đọc được chữ nào.
- Ảnh đeo 3178 của #3180 chỉ rộng 853 px, nên tấm 02 của món này mềm hơn hai món kia. Có ảnh gốc lớn hơn thì thay.

**Trên máy chủ shop:** `duyet/<mã>/02.jpg`, `duyet/<mã>/tong-quan.jpg`, `Opalina-<mã>-T81.zip`. Các tệp này có ảnh người nên không đưa lên GitHub.

## Dựng lại

1. Kho ảnh cạnh repo, thư mục `vong-tay-bo-9-anh-t81/`: `ban-codex/` là mọi bản Codex dựng, `ban-chot/` là 15 góc đã chọn, `loi-dan/` là lời dặn, `cong-cu/` là lệnh và vị trí từng viên ngọc, `anh-02/` là ảnh cho tấm 02 (chép vào `docs/trang-tri/t81/local/<mã>/deo.jpg`).
2. Làm nền, cân màu bạc, đưa ngọc về một sắc: `python -B -X utf8 docs/trang-tri/t81/nen.py <ảnh> docs/trang-tri/t81/nguon/<mã>/n<tấm>.png --ngoc=x,y,r;x,y,r`.
3. Dựng và kiểm: `node docs/trang-tri/t81/dung.mjs <mã>`, rồi `python -B -X utf8 docs/trang-tri/t81/kiem.py <mã> --dong-goi`. Vị trí và chữ nằm ở [mon.json](mon.json).

## Đã kiểm tra

- Ba trên ba bộ qua `kiem.py`: chín JPEG khác nhau, 2.000 × 2.000 px, nặng nhất dưới 0,7 MB. Mỗi ZIP chỉ có 01–09.
- Thước tấm 04 lệch mép viên ngọc không quá 3 px trên ảnh 2.000 px.
- Bạc và xà cừ đen không ám màu. Ngọc cùng một sắc ở mọi góc.
- Đã đếm từng viên ngọc, từng cỏ, từng bướm so với ảnh chụp. Đã xem khi thu nhỏ và ở cỡ thật.
