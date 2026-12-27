# SKU của Opalina trên website và Shopee

Cập nhật: 2026-12-27. SKU là mã duy nhất nối một món trên Shopee với đúng món đó trên website: tồn kho, báo cáo, giá vốn, ảnh trang trí đều dựa vào nó. SKU của website là gốc, Shopee theo website.

## 1. Cách đặt

`OPL-loại-đá-cỡ`, có phân loại thì thêm `-mã phân loại`. Ví dụ `OPL-RG-GAR-7-S8` là nhẫn Garnet 7 li size 8.

| Phần | Mã |
|---|---|
| Loại | `RG` nhẫn · `E3` bông tai nụ trơn · `E4` bông tai nụ 4 cánh hoa · `PP` mặt dây một viên đá · `PF` mặt dây 3 cánh hoa · `PC` mặt dây 4 cánh hoa · `NK` dây chuyền gắn sẵn ngọc, đá · `CH` dây chuyền trơn |
| Đá, ngọc | `GAR` Garnet · `AME` Amethyst · `CIT` Citrine · `TPZ` Topaz · `PER` Peridot · `MSW` Moissanite trắng · `MSG` Moissanite xanh lá · `PRL` ngọc trai |
| Cỡ | Số li của viên chủ; dây chuyền ngọc trai đánh số thứ tự mẫu |
| Mặt dây | `M` mặt dây · `D` dây · `C42`, `C` combo dây 42, 45 cm · `M4`, `C4` viên 4 li trong sản phẩm 5 li |
| Nhẫn | `S8` size 8 |
| Bông tai | `DOI4` một đôi 4 li · `CHIEC4` một chiếc 4 li. Sản phẩm chỉ bán theo đôi thì không thêm mã; phân loại bán lẻ một chiếc của nó thêm `CHIEC4` |

- Phân loại chỉ bán mặt dây ghi 42, 45 cm vẫn là một mặt dây: dùng chung SKU `-M`.
- **SKU sản phẩm** (mã chung của cả bài Shopee) là SKU không có mã phân loại. Bài bán nhiều loại đá thì lấy của loại chính.
- Mã mới do chủ shop quyết định. `PER` thêm ngày 2026-12-26. Mã `C50` bỏ ngày 2026-12-27 vì shop không bán dây 50 cm (mục 5), không dùng lại.

## 2. Sửa ở đâu

**Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn → Xem và sửa SKU.**

- Phân loại website có bán: ghép ở bảng trên, SKU tự theo website.
- Phân loại website không bán, và SKU sản phẩm: gõ ở bảng **Gõ SKU trên Shopee** (từ 0.42.0).

Đổi SKU không đổi giá, tồn, tên, ảnh. Đơn cũ giữ SKU cũ.

## 3. Đợt sửa ngày 2026-12-26

Chủ shop yêu cầu sửa và bổ sung mọi SKU sai, thiếu trên hai sàn. Shopee có 192 phân loại trong 32 bài: 172 phân loại phải sửa, trong đó 53 đang trống. Đã so từng dòng với ảnh, giá và tên.

- **Xong lúc 20:52: đủ 192 trên 192 SKU phân loại và 32 trên 32 SKU sản phẩm.** 177 phân loại ghi bằng 0.41.2; 15 phân loại và 16 SKU sản phẩm trong hai bảng dưới ghi bằng 0.42.0. Giá, tồn, tên, trạng thái của cả 192 phân loại không đổi (so trước và sau). Đã đối chiếu SKU sản phẩm trên Kênh Người Bán.
- Website: 38 sản phẩm đều đúng SKU. Dòng biến thể rỗng #2310 của #1535 chủ shop đã tự xóa ngày 2026-12-26.
- Số bài Shopee ghép được với website tăng từ 28 lên 31. "Phải xem riêng" ở trang Trang trí còn 9 bài. Bốn bài vừa hết vướng (55263313534, 52713595728, 50263321906, 50213280233) đã sang Bộ 9 Ảnh cùng ngày, theo lời duyệt đổi hết trước đó.

**Phân loại website không bán, đã gõ tay:**

| Bài Shopee | Phân loại | Mã phân loại | SKU |
|---|---|---|---|
| 51713596207 | 1 chiếc Amethyst 4li | 336818758002 | `OPL-E3-AME-4-CHIEC4` |
| 51713596207 | 1 chiếc Garnet 4li | 336818758006 | `OPL-E3-GAR-4-CHIEC4` |
| 51713596207 | 1 chiếc Topaz 4li | 336818758008 | `OPL-E3-TPZ-4-CHIEC4` |
| 54863586985 | 1 chiếc Amethyst | 288139755844 | `OPL-E3-AME-4-CHIEC4` |
| 54863586985 | 1 chiếc Garnet | 288139755848 | `OPL-E3-GAR-4-CHIEC4` |
| 54863586985 | 1 chiếc Topaz | 326818597980 | `OPL-E3-TPZ-4-CHIEC4` |
| 42687255000 | Peridot Xanh chuối | 346811570229 | `OPL-E4-PER-4` |
| 51313538626 | trắng + dây 50 cm | 316482195818 | `OPL-PF-MSW-4-C50` |
| 51313538626 | xanh lá + dây 50 cm | 316482195822 | `OPL-PF-MSG-4-C50` |
| 45613575647 | trắng + dây 50 cm | 351481596899 | `OPL-PF-MSW-4-C50` |
| 45613575647 | xanh lá + dây 50 cm | 351481596898 | `OPL-PF-MSG-4-C50` |
| 52613543244 | trắng + dây 50 cm | 346481623980 | `OPL-PC-MSW-6-C50` |
| 52613543244 | xanh lá + dây 50 cm | 346481623979 | `OPL-PC-MSG-6-C50` |
| 57913555765 | trắng + dây 50 cm | 326481646274 | `OPL-PC-MSW-6-C50` |
| 57913555765 | xanh lá + dây 50 cm | 326481646265 | `OPL-PC-MSG-6-C50` |

**SKU sản phẩm đã sửa:**

| Bài Shopee | Trước | Nay |
|---|---|---|
| 55263313534 | `OPL-E3-GAR-4` | `OPL-E4-GAR-4` |
| 52713595728 | `OPL-E4-CIT-4` | `OPL-E3-CIT-4` |
| 42687255000 | trống | `OPL-E4-MSW-4` |
| 51313538626 | trống | `OPL-PF-MSW-4` |
| 52613543244 | trống | `OPL-PC-MSW-6` |
| 57913555765 | trống | `OPL-PC-MSG-6` |
| 52016440909 | trống | `OPL-CH-MXCB` |
| 57513540992 | trống | `OPL-PC-AME-6` |
| 47813341874 | trống | `OPL-PF-GAR-4` |
| 51663537608 | trống | `OPL-PC-GAR-6` |
| 45716406951 | trống | `OPL-PC-CIT-6` |
| 41232265724 | trống | `OPL-RG-AME-7` |
| 50263321906 | trống | `OPL-RG-CIT-7` |
| 53363312635 | trống | `OPL-RG-GAR-7` |
| 57313320395 | trống | `OPL-RG-MSW-7` |
| 50213280233 | trống | `OPL-RG-MSG-7` |

**Shopee có bán mà website không có (tính đến ngày 2026-12-26):** combo dây 50 cm; mặt dây một viên Garnet, Citrine, Amethyst, Topaz 4 li (bài 45163612220, SKU `OPL-PP-…-4` đã đúng); bông tai bán lẻ một chiếc Amethyst, Garnet, Topaz; bông tai Peridot. Đã bổ sung ngày 2026-12-27, xem mục 4.

## 4. Bổ sung phân loại lên website, 2026-12-27

Chủ shop yêu cầu website có đủ phân loại như Shopee. Ghi bằng WooCommerce, không đổi giá món đang bán.

| Sản phẩm website | Thêm | Giá gốc / giá bán |
|---|---|---|
| #1535, #1537 | `OPL-PF-MSW-4-C50`, `OPL-PF-MSG-4-C50` | 1.863.000 / 1.050.000; 2.025.000 / 1.131.000 |
| #1536, #1538 | `OPL-PC-MSW-6-C50`, `OPL-PC-MSG-6-C50` | 2.490.000 / 1.323.000; 2.644.000 / 1.441.000 |
| #1543, #1542, #1541 | `-DOI4` và `-CHIEC4` cho `OPL-E3-AME-4`, `OPL-E3-GAR-4`, `OPL-E3-TPZ-4` | Giá một đôi giữ nguyên; một chiếc bằng 70% giá một đôi, như các bông tai khác |
| Bản nháp #3653, #3657, #3661, #3665 | Mặt dây một viên Garnet, Citrine, Amethyst, Topaz 4 li: `OPL-PP-…-4-M`, `-C` | Giá gốc bằng giá Shopee; giá bán mặt dây bằng nửa giá gốc, combo thêm 266.000 |
| Bản nháp #3671 | Bông tai Peridot `OPL-E4-PER-4` | 1.698.000 / 1.358.000 |

- Bốn combo dây 50 cm trong bảng đã bỏ cùng ngày, xem mục 5.
- Ba bông tai trên thành sản phẩm có phân loại, nên phân loại "1 đôi" của chúng trên Shopee đổi SKU sang `-DOI4` (tám phân loại trong các bài 51713596207, 54863586985, 50663600835, 44863611130). Giá và tồn Shopee không đổi.
- Năm bản nháp đã đăng ngày 2026-12-27 theo lời chủ shop. Ảnh lấy từ bài Shopee: bốn mặt dây chỉ có một ảnh (đã cân lại màu cho kim loại đúng màu bạc), cần thêm ảnh chụp thật; Topaz trong ảnh màu xanh biển, còn hai bông tai Topaz trên website tả là trong suốt.

## 5. Bỏ dây 50 cm, 2026-12-27

Chủ shop: shop chỉ bán dây 42 và 45 cm. Phân loại 50 cm trên Shopee là lỗi đăng bài, không phải hàng thật.

| Nơi | Việc | Trạng thái |
|---|---|---|
| Website #1535, #1536, #1537, #1538 | Bốn biến thể `-C50` (#3642–#3645) vào thùng rác, bỏ lựa chọn "Combo (Mặt + Dây 50cm)" | ✅ 2026-12-27, đã xem lại từng trang. Giá các biến thể còn lại không đổi |
| Shopee 51313538626, 45613575647, 52613543244, 57913555765 | Gỡ lựa chọn "50cm", mỗi bài bốn phân loại: hai combo `-C50` và hai mặt dây dùng chung SKU `-M` | ⬜ Đã xem trước cả bốn bài ngày 2026-12-27: mỗi bài gỡ bốn, giữ tám, không có đơn chưa giao. Shopee đang khóa tới hết chương trình Giảm giá sâu ngày 2027-01-10. Cần chủ shop xác nhận, vì gỡ rồi không lấy lại được |

Giá bán hai sàn giữ nguyên.
