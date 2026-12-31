# T85 · Bộ ảnh cho ba bài Shopee bán sáu đôi

**Chủ shop duyệt ngày 31/12/2026**, bỏ dòng "Sáu Loại Đá 4 Li" trên ảnh bìa. Chưa tải lên kho R2, chưa ghi lên Shopee hay website.

Ba bài này bán sáu loại đá trong một bài, nên không dùng bộ của riêng một đôi được: khách sẽ tưởng chỉ bán loại đó. Bộ mới dùng lại ảnh đã duyệt ở [T75](../t75/README.md) và [T78](../t78/README.md), chỉ dựng thêm bảng chọn đá, tấm thông số chung và tấm bảo hành chung.

| Bài Shopee | Kiểu | Bìa và ảnh đeo | Xem |
|---|---|---|---|
| 54863586985 | Nụ tròn | Moissanite trắng | [01](duyet/54863586985/01.jpg) [03](duyet/54863586985/03.jpg) [04](duyet/54863586985/04.jpg) [05](duyet/54863586985/05.jpg) [06](duyet/54863586985/06.jpg) [07](duyet/54863586985/07.jpg) [09](duyet/54863586985/09.jpg) |
| 51713596207 | Nụ tròn | Moissanite xanh lá | [01](duyet/51713596207/01.jpg) [03](duyet/51713596207/03.jpg) [04](duyet/51713596207/04.jpg) [05](duyet/51713596207/05.jpg) [06](duyet/51713596207/06.jpg) [07](duyet/51713596207/07.jpg) [09](duyet/51713596207/09.jpg) |
| 42687255000 | 4 cánh hoa mini | Moissanite trắng | [01](duyet/42687255000/01.jpg) [03](duyet/42687255000/03.jpg) [04](duyet/42687255000/04.jpg) [05](duyet/42687255000/05.jpg) [06](duyet/42687255000/06.jpg) [07](duyet/42687255000/07.jpg) [09](duyet/42687255000/09.jpg) |

- **03** là bảng sáu loại đá, cùng cỡ, cùng góc, có tên từng loại.
- **05, 06, 07** là ba góc nhìn, mỗi góc một loại đá khác, có tên ở dưới.
- **09** tách hai cột: Moissanite kèm giấy và thẻ GRA; đá thiên nhiên có phiếu DOJILAB theo yêu cầu, khách trả phí.
- **08** giữ nguyên của T75. Tấm 02 có ảnh người nên chỉ nằm trên máy chủ shop.

## Dựng lại

```
node docs/trang-tri/t85/dung.mjs 54863586985
python -B -X utf8 docs/trang-tri/t85/kiem.py 54863586985 docs/trang-tri/t85/duyet/54863586985
```

Đổi sản phẩm đứng đầu, thứ tự đá, loại đá ở tấm 05–07 trong [mon.json](mon.json).

## Ảnh để tải lên kho

21 bộ đã duyệt (năm nhẫn, 13 đôi bông tai, ba bài Shopee bán sáu đôi) đã gom sẵn, 194 tệp, đúng tên trang **Shopee Sync → Ghép 2 sàn → tab Trang trí → Bộ ảnh đã duyệt** cần. Nhẫn có thêm tấm 10 là bảng size. Tệp nằm ở kho ảnh cạnh repo: `opalina-anh-nen-trang/bo-anh-duyet-tai-len/`.
