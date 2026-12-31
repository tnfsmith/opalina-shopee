# T82 · Bộ 9 Ảnh cho hai mặt dây ngọc trai

**Dựng ngày 31/12/2026.** Cả hai bộ đủ chín tấm. **Chủ shop đã duyệt #3223 cùng ngày; #3248 chờ duyệt.** Chưa ghi gì lên website, Shopee hay R2. Duyệt ở đây là duyệt hình, chưa phải duyệt đăng.

[Đặt cạnh ảnh chụp thật](doi-chieu-hang-that.jpg) · [Cả hai mặt dây](hai-mat-day.jpg) · [Chuẩn T75](../CHUAN-BO-9-ANH.md)

![Ảnh chụp thật và mẫu dựng](doi-chieu-hang-that.jpg)

## Hai bộ

![Hai mặt dây](hai-mat-day.jpg)

| Mã | Mặt dây | Xem | Tấm 02 (ảnh gốc) | Trạng thái |
|---|---|---|---|---|
| #3223 | Mặt Dây Vỏ Ốc Ngọc Trai Biển 8 Li | [01](duyet/3223/01.jpg) [03](duyet/3223/03.jpg) [04](duyet/3223/04.jpg) [05](duyet/3223/05.jpg) [06](duyet/3223/06.jpg) [07](duyet/3223/07.jpg) | Đeo thật 3255 | Đã duyệt |
| #3248 | Mặt Dây Hoa Ngọc Trai Biển 8 Li | [01](duyet/3248/01.jpg) [03](duyet/3248/03.jpg) [04](duyet/3248/04.jpg) [05](duyet/3248/05.jpg) [06](duyet/3248/06.jpg) [07](duyet/3248/07.jpg) | Đeo thật 3254 | Chờ duyệt |

Tấm 02 giữ nguyên ảnh chụp, chỉ cắt vuông. Tấm 08, 09 dùng chung của chuẩn T75.

## Cấu tạo thật, mọi góc phải giữ đủ

- **Vỏ ốc (#3223):** lòng vỏ mở, vành bạc lượn sóng, chừng 18 đường gân xòe từ dưới viên ngọc. Khoen treo thon như giọt nước, nối bằng một vòng tròn. Dựng không kèm dây vì shop bán cả lẻ mặt dây.
- **Lòng vỏ là bạc soi màu viên ngọc, không phải mạ vàng.** Trong ảnh đeo 3255, mỗi đường gân có mặt hướng về viên ngọc thì vàng, mặt kia trắng bạc; đầu khoen treo gần ngọc cũng ngả vàng. Vì vậy phải để ánh vàng nhạt và chừa ánh bạc.
- **Hai nhánh lá (#3248):** hai nhánh bắt chéo thành chữ V, nhánh phải nằm trước. Mỗi nhánh có hai viên đá trắng và ba lá trơn, tổng cộng **bốn viên đá, sáu lá**. Ngọc treo dưới chỗ bắt chéo bằng một vòng tròn và một nắp bạc nhỏ. Dây nối vào hai đầu nhánh.
- Ảnh 3245 của #3248 chụp **mặt sau**: thấy lỗ dưới viên đá và dấu S925. Đừng lấy ảnh đó làm mẫu cho mặt trước.

## Cần chủ shop xem

- Lòng vỏ ốc đúng là bạc, không mạ vàng?
- Màu ngọc: #3223 dựng vàng champagne, #3248 dựng vàng kem, theo chữ trên website. Cần so với viên thật.
- #3248 tên là "Hoa" nhưng dáng thật là hai nhánh lá. Tên giữ nguyên, tấm 04 ghi kiểu dáng "Hai nhánh lá".
- Mặt lưng vỏ ốc trên tấm 06 suy ra từ các ảnh khác, vì shop chưa có ảnh chụp mặt lưng.

**Trên máy chủ shop:** `duyet/<mã>/02.jpg`, `duyet/<mã>/tong-quan.jpg`, `Opalina-<mã>-T82.zip`. Các tệp này có ảnh người nên không đưa lên GitHub.

## Dựng lại

1. Kho ảnh `mat-day-ngoc-trai-bo-9-anh-t82/`: `ban-codex/`, `ban-chot/`, `loi-dan/`, `cong-cu/`, `anh-02/` (chép vào `docs/trang-tri/t82/local/<mã>/deo.jpg`).
2. Làm nền: `python -B -X utf8 docs/trang-tri/t82/nen.py <ảnh> docs/trang-tri/t82/nguon/<mã>/n<tấm>.png --ngoc=x,y,r --sac=...`. Vỏ ốc thêm `--vang=205,166,100` cho phần soi màu ngọc.
3. `node docs/trang-tri/t82/dung.mjs <mã>`, rồi `python -B -X utf8 docs/trang-tri/t82/kiem.py <mã> --dong-goi`.

## Đã kiểm tra

- Cả hai bộ qua `kiem.py`: mỗi bộ chín JPEG khác nhau, 2.000 × 2.000 px, nặng nhất dưới 0,7 MB. Thước tấm 04 lệch mép viên ngọc không quá 2 px.
- Góc 05, 07 của #3248 dựng kèm ảnh mặt trước đã dựng làm mẫu, nên lá, đá và khoen giống các tấm kia.
- Đã đếm lá, đá và so dáng với ảnh chụp. Đã xem ở bản thu nhỏ và cỡ thật.
