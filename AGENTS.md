# Hướng dẫn cho mọi agent làm việc trong repo này

Đọc tệp này trước khi sửa bất cứ gì. Người đọc: Claude Code, Codex, Cursor, Hermes và mọi agent khác.

## 1. Dự án

Plugin WordPress **Opalina Shopee Sync**: nối website opalina.vn (WooCommerce, theme WoodMart, Rank Math) với một gian hàng Shopee Mall. Đang chạy thật, có đơn thật.

| Cần biết | Đọc |
|---|---|
| **Mới nhận việc: đang ở đâu, việc nào còn lại, bẫy đã gặp** | [`docs/BAN-GIAO.md`](docs/BAN-GIAO.md) |
| Kiến trúc, bảng dữ liệu, quyết định đã chốt, mốc | [`docs/PLAN.md`](docs/PLAN.md) |
| API Shopee nào được dùng, giới hạn, điểm hay nhầm | [`docs/API-SHOPEE.md`](docs/API-SHOPEE.md) |
| Cách dùng từng trang, checklist kiểm thử | [`docs/SETUP.md`](docs/SETUP.md) |
| Quảng cáo | [`docs/PLAN-QUANG-CAO.md`](docs/PLAN-QUANG-CAO.md) |
| Trang trí ảnh và gian hàng | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) |
| **Ảnh sản phẩm: quy tắc, các bước, lời dặn cho AI** | [`docs/trang-tri/QUY-TAC-ANH-SAN-PHAM.md`](docs/trang-tri/QUY-TAC-ANH-SAN-PHAM.md) |
| Cách đặt SKU, đợt sửa ngày 2026-12-26 | [`docs/SKU.md`](docs/SKU.md) |
| Từng bản đã đổi gì | [`CHANGELOG.md`](CHANGELOG.md) |

## 2. Đang làm gì

| Việc | Nhánh | Trạng thái (2026-12-30) | Chi tiết |
|---|---|---|---|
| 0.31.0: trang trí ảnh, kho mẫu, giới hạn shop thường và Mall | Đã gộp, PR #52 | Đã phát hành. Đã đổi thử một sản phẩm thật (Mặt Dây Garnet) ngày 2026-12-25, chờ chủ shop quyết định đổi tiếp | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 8 |
| 0.32.0: kho ảnh trang trí trên Cloudflare R2, chọn giữ hay bỏ ảnh cũ | Đã gộp, PR #53 | Đã phát hành, website đang chạy, kho thật đã nối, đã kiểm tra bằng cách đọc trang | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 12 |
| 0.33.0: ảnh trang trí nét nhất, dưới 2 MB | Đã gộp, PR #54 | Đã phát hành | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 13 |
| 0.34.0: mẫu trang trí thứ năm, Nền Trắng | Đã gộp, PR #55 | Đã phát hành, website đã chạy | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 14 |
| 0.35.0: ảnh tách nền cất trên R2, mẫu Nền Trắng Tách Nền, đủ bộ ảnh cho mọi sản phẩm | Đã gộp, PR #56 | Đã phát hành, website đã chạy, 104 ảnh tách nền đã lên kho | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 15 |
| 0.35.1, 0.35.2: ảnh trùng chỉ dùng một lần, trang không tự tải lại giữa chừng | Đã gộp, PR #57, #58 | Đã phát hành, website đã chạy | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 15 |
| 0.35.3: tìm lại tệp gốc WordPress đã quên, ảnh trang trí nét hơn | Đã gộp, PR #59 | Đã phát hành, website đã chạy | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 13 |
| 0.35.4: ảnh đã có chữ, giá hoặc khung thì không lồng thêm khung | Đã gộp, PR #60 | Đã phát hành, website đã chạy, kho đủ sáu mẫu | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 15 |
| 0.35.5: một ảnh tách nền chỉ hiện một lần trong mỗi sản phẩm | Đã gộp, PR #61 | Đã phát hành, website đã chạy | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 15 |
| 0.36.0: Bộ 9 Ảnh, AI xem ảnh, nối Canva Pro để tách nền | Đã gộp, PR #62 | Đã phát hành, website đã chạy. AI thật nhận đúng ảnh. Đã đổi Nhẫn Moissanite Trắng 7 Li (Shopee 57313320395, website #1524) sang mẫu này trên cả hai sàn ngày 2026-12-25. Canva thật đã nối và chạy đủ vòng cùng ngày | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 16 |
| 0.37.0: ảnh gói quà có nhẫn ngọc trai trong hộp mở, bỏ mức 20 ảnh mỗi ngày của Canva, Imagify chừa ảnh trang trí | Đã gộp, PR #63 | Đã phát hành, website đã chạy. Nhẫn 57313320395 (#1524) đã dùng ảnh gói quà mới trên cả hai sàn. Bốn nhẫn #1520–#1523 đã sang Bộ 9 Ảnh trên website; trên Shopee mới có Amethyst và Garnet, hai bài còn lại chờ sửa SKU | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 17 |
| 0.38.0: cận cảnh trọn món hàng, GRA theo dòng hàng, Theo dõi mẫu, năm bộ ảnh bìa gian hàng | Đã gộp, PR #64 | Đã phát hành, website đã chạy, đã xem từng ảnh cận cảnh. Chưa đổi ảnh nào trên hai sàn bằng bản này | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 18 |
| 0.39.0: ảnh bìa đúng khung Trang Trí Shop, AI tự xem ảnh sau khi lên bản mới, khung tròn và ảnh góc nhìn không cắt món | Đã gộp, PR #65 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26. Banner chưa đưa lên Shopee, chủ shop tự tải lên | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 19 |
| 0.39.1: sản phẩm website có hai bài Shopee chỉ hiện một dòng, chỉ ghi một lần | Đã gộp, PR #67 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26 | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 19 |
| 0.40.0: nhiều kho R2 trong Cài đặt, Bổ sung ảnh theo tên tệp, tám bộ ảnh bìa kiểu phẳng, ảnh gói quà xếp lại | Đã gộp, PR #69 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26. Sót hai ảnh gói quà có GRA, sửa ở 0.40.1 | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 20 |
| 0.40.1: ảnh gói quà có GRA xếp theo cách mới, mã `#ID` không mất khi đổi thứ tự, nhãn bộ Sương Sớm theo màu đá | Đã gộp, PR #70 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26 | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 20 |
| 0.41.0: trang Cập nhật mẫu, GRA chỉ cho Moissanite, phiếu DOJILAB theo yêu cầu cho đá quý và ngọc trai | Đã gộp, PR #71 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26. Sáu sản phẩm đang dùng ảnh cũ đã cập nhật; mặt dây Garnet 47813341874 đã sang Bộ 9 Ảnh trên Shopee | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 21 |
| 0.41.1: ảnh ghi phí phiếu DOJILAB do khách trả, danh sách trong plugin đúng ngay sau khi đổi ảnh | Đã gộp, PR #72 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26 | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 21 |
| 0.41.2: bài Shopee chỉ bán mặt dây không có tấm độ dài dây, bỏ dấu một ảnh thì website cũng thôi dùng | Đã gộp, PR #73 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26. Bộ 9 Ảnh đã đủ 38 trên 38 sản phẩm website và 18 bài Shopee; 10 bài Shopee còn lại "Phải xem riêng" vì SKU | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 21 |
| 0.42.0: gõ SKU cho phân loại chỉ có trên Shopee và SKU sản phẩm, trang Cập nhật mẫu hiện tấm sẽ bỏ | Đã gộp, PR #74 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26. Đủ 192 trên 192 SKU phân loại và 32 SKU sản phẩm trên Shopee đúng chuẩn | [`docs/SKU.md`](docs/SKU.md) mục 3 |
| 0.43.0: ba ảnh cho mỗi chỗ, 22 bộ ảnh bìa, tải cả bộ một tệp zip, dây xuyên tâm đúng màu bạc hồng | Đã gộp, PR #75 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-26. Banner chưa đưa lên Shopee, chủ shop tự tải lên | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 22 |
| 0.43.1: rà soát cả plugin, sửa tồn Woo của phân loại ở trang Sản phẩm, lý do chưa chạy được quảng cáo, cách viết số | Đã gộp, PR #77 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-27 | [`docs/PLAN.md`](docs/PLAN.md) mục 8 |
| 0.44.0: Bộ 9 Ảnh cho bài Shopee bán nhiều sản phẩm, nhãn nói rõ đã ghi sàn nào, san bằng tồn hai sàn | Đã gộp, PR #79 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-27. Tồn hai sàn đã san bằng; tám trên chín bài Shopee bán nhiều sản phẩm đã đổi sang Bộ 9 Ảnh, bài 45163612220 chờ 0.45.0 | [`docs/PLAN.md`](docs/PLAN.md) mục 9 |
| 0.45.0: giá hai sàn theo danh mục, thêm bớt phân loại của bài Shopee đang bán, bỏ dây 50 cm, các sửa đổi định làm ở 0.44.1 | Đã gộp, PR #80 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-27. Trên Shopee đã thêm combo cho ba trên sáu bài mặt dây đá quý; ba bài còn lại và việc gỡ dây 50 cm chờ hết khuyến mãi | [`docs/PLAN.md`](docs/PLAN.md) mục 10 |
| 0.45.1: trang Thêm, bớt phân loại báo trước khuyến mãi, chờ Shopee cập nhật, bị từ chối thì trả bài về như cũ | Đã gộp, PR #81 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-27 | [`docs/PLAN.md`](docs/PLAN.md) mục 10 |
| 0.46.0: giá đưa lên Shopee tính từ giá gốc website, số liệu để chọn mức cộng, bớt nhắc thừa ở tab So sánh | Đã gộp, PR #82 | Đã phát hành, website đã chạy, đã kiểm tra ngày 2026-12-27. Đã chuyển sang giá gốc, bốn mức cộng 0 % | [`docs/PLAN.md`](docs/PLAN.md) mục 11 |
| Ảnh bông tai làm lại bằng Codex, màu đá theo ảnh chuẩn (không đổi mã plugin) | Đã gộp, PR #83, #84 | 36 ảnh của 13 đôi đã đăng trên hai sàn ngày 2026-12-28, màu đá đã khớp ảnh chuẩn. **Nhờ AI làm lại ảnh thì đọc mục 24 trước:** màu đá của mọi sản phẩm lấy theo ảnh chuẩn, không theo ảnh chụp. | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 24 |
| T68: sửa màu đá 28 ảnh nhẫn, mặt dây (không đổi mã plugin) | `docs/mau-da-nhan-mat-day`, [PR #85](https://github.com/tnfsmith/opalina-shopee/pull/85) | Xong ngày 2026-12-29. Đủ 28 ảnh nguồn, kho R2 báo Đủ 2.415/2.415 lúc 13:52. Đã thay ảnh cho 11 bài Shopee và 9 sản phẩm website. Cập nhật mẫu 0/0. Không tải hoặc ghi lại | [`docs/BAN-GIAO-MAU-DA-NHAN-MAT-DAY.md`](docs/BAN-GIAO-MAU-DA-NHAN-MAT-DAY.md) |
| T69 · Bộ 9 Ảnh thử bóng, độ nét và chữ tiếng Việt | `design/t69-bo-9-anh` | Bản thử ban đầu ngày 2026-12-29, commit `4104af6`. Riêng #1544 xem T75 | [Bộ thử và hướng dẫn](docs/trang-tri/t69/README.md) |
| T70 · Phục dựng vòng nhẫn | [PR #86](https://github.com/tnfsmith/opalina-shopee/pull/86) cùng T69 | Ngày 2026-12-29 đã dựng 16 ảnh, kiểm 20 vòng ở `c8e5249`. **Chờ chủ shop duyệt**, chưa thay ảnh T68 hoặc ghi lên hai sàn | [Ảnh trước và sau, mã ảnh và cách kiểm tra](docs/trang-tri/t70/README.md) |
| T71 · Cận cảnh và các góc sản phẩm nền trắng | [PR #86](https://github.com/tnfsmith/opalina-shopee/pull/86) | Ngày 2026-12-30 đã dựng 54 ảnh ở `cefccde`. Duyệt nhẫn #1520–#1524 tại đây, có sửa #1521 ở T72. Riêng bông tai #1544 xem T75 | [Sáu bộ và cách kiểm tra](docs/trang-tri/t71/README.md) |
| T72 · Bìa nhẫn Citrine #1521 | [PR #86](https://github.com/tnfsmith/opalina-shopee/pull/86) | Ngày 2026-12-30 đã sửa 1482 và cập nhật tấm 01–04 của T71 ở `82d0b3a`. **Chờ chủ shop duyệt** góc chính diện sáu chấu | [So bìa cũ và mới](docs/trang-tri/t71/citrine-truoc-sau.jpg) |
| T73–T76 · Bông tai nụ Citrine 4 li #1544 và chuẩn Bộ 9 Ảnh | [PR #86](https://github.com/tnfsmith/opalina-shopee/pull/86) | **Chủ shop duyệt T75 làm chuẩn ngày 2026-12-30**, ảnh `cfc759e`. Dùng cho các bộ tiếp theo. Chưa đăng, chưa đổi plugin hoặc R2 | [Quy cách và kiểm tra](docs/trang-tri/CHUAN-BO-9-ANH.md) |
| T77 · Bộ 9 Ảnh nhẫn theo chuẩn T75 | Đã gộp, [PR #87](https://github.com/tnfsmith/opalina-shopee/pull/87) | **Chủ shop duyệt cả năm bộ #1520–#1524 ngày 2026-12-30.** Claude Code dựng. Chưa ghi lên website, Shopee hoặc R2 | [Bộ duyệt và cách dựng](docs/trang-tri/t77/README.md) |
| T78 · Bộ 9 Ảnh cho 12 đôi bông tai còn lại | Đã gộp, [PR #88](https://github.com/tnfsmith/opalina-shopee/pull/88) | **Chủ shop duyệt đủ 12 đôi ngày 2026-12-30.** Claude Code dựng. Chưa ghi lên website, Shopee hoặc R2 | [Bộ duyệt và cách dựng](docs/trang-tri/t78/README.md) |
| T79 · Bộ 9 Ảnh cho 16 mặt dây đá | Đã gộp, [PR #89](https://github.com/tnfsmith/opalina-shopee/pull/89) | **Chủ shop duyệt cả 16 mặt dây ngày 2026-12-31.** Claude Code dựng. Đã đăng cùng ngày ở T86. Ngày 2027-01-01 đã thay tấm 02 của năm mặt dây 3 cánh hoa trên hai sàn | [Bộ duyệt và cách dựng](docs/trang-tri/t79/README.md) |
| T80 · Bộ 9 Ảnh cho bốn dây chuyền #1539, #1540, #2859, #2740 | Đã gộp, [PR #90](https://github.com/tnfsmith/opalina-shopee/pull/90) | **Chủ shop duyệt cả bốn bộ ngày 2026-12-31.** Claude Code dựng. Đã đăng cùng ngày ở T86 | [Bộ duyệt và cách dựng](docs/trang-tri/t80/README.md) |
| T81 · Bộ 9 Ảnh cho ba lắc tay ngọc trai #3180, #3233, #3239 | Đã gộp, [PR #91](https://github.com/tnfsmith/opalina-shopee/pull/91) | **Chủ shop duyệt cả ba bộ ngày 2026-12-31.** Claude Code dựng. Đã đăng cùng ngày ở T86 | [Bộ duyệt và cách dựng](docs/trang-tri/t81/README.md) |
| T82 · Bộ 9 Ảnh cho hai mặt dây ngọc trai #3223, #3248 | Đã gộp, [PR #92](https://github.com/tnfsmith/opalina-shopee/pull/92) | **Chủ shop duyệt cả hai bộ ngày 2026-12-31.** Claude Code dựng. Đã đăng cùng ngày ở T86 | [Bộ duyệt và cách dựng](docs/trang-tri/t82/README.md) |
| T83 · Đổi ảnh nhẫn #1521 trên hai sàn | Đã gộp, [PR #93](https://github.com/tnfsmith/opalina-shopee/pull/93) | **Chủ shop đồng ý, đã đổi trên website và Shopee ngày 2026-12-31**, đã đọc lại hai sàn. Gồm cả bảng size trên Shopee và ảnh 10 size trên website. Các món khác xem T84–T86 | [Kết quả và cách quay lại](docs/trang-tri/t83/README.md) |
| T84 · Đổi ảnh bốn nhẫn #1520, #1522, #1523, #1524 trên hai sàn | Đã gộp, [PR #94](https://github.com/tnfsmith/opalina-shopee/pull/94) | **Chủ shop đồng ý, đã đổi trên website và Shopee ngày 2026-12-31**, đã đọc lại hai sàn. Vậy là đủ năm nhẫn. Các món khác xem T85, T86 | [Kết quả và cách quay lại](docs/trang-tri/t84/README.md) |
| T85 · 0.47.0: bộ ảnh đã duyệt trong Bộ 9 Ảnh, cất trên R2, đổi đồng loạt hai sàn; đổi 13 đôi bông tai | Đã gộp, [PR #95](https://github.com/tnfsmith/opalina-shopee/pull/95) | **Chủ shop đồng ý phát hành ngày 2026-12-31**, kèm câu mới về ảnh và [ba bộ cho bài Shopee bán sáu đôi](docs/trang-tri/t85/README.md). Website đã chạy 0.47.0. 194 ảnh đã lên R2, **13 đôi bông tai đã đổi trên website và 11 bài Shopee cùng ngày**, đã đọc lại hai sàn. Mặt dây, dây chuyền, lắc tay xem T86. [Kết quả và cách quay lại](docs/trang-tri/t85/README.md#kết-quả-đổi-13-đôi-bông-tai) | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 26 |
| T86 · Đổi ảnh mặt dây, dây chuyền, lắc tay trên hai sàn | Đã gộp, [PR #97](https://github.com/tnfsmith/opalina-shopee/pull/97) | **Chủ shop đồng ý, đã đổi ngày 2026-12-31**: 25 sản phẩm website và 15 bài Shopee, trong đó [năm bộ riêng](docs/trang-tri/t86/README.md#năm-bài-shopee-bán-nhiều-loại-đá) cho bài bán nhiều loại đá. Kho R2 đủ 51 bộ, 464 ảnh. Đã đọc lại hai sàn. Ảnh nhỏ từng phân loại chưa đổi. Không đổi mã plugin | [Kết quả và cách quay lại](docs/trang-tri/t86/README.md) |
| T87 · Rà soát hai sàn, ảnh nhỏ cho từng phân loại | Đã gộp cùng [PR #99](https://github.com/tnfsmith/opalina-shopee/pull/99) | Ngày 2026-12-31 đã rà soát: đủ ảnh trên website và 31 trên 32 bài Shopee, R2 không thiếu tệp. **Chủ shop duyệt 78 ảnh phân loại cùng ngày.** Đã đổi trên hai sàn ở T88 | [Kết quả rà soát và ảnh mới](docs/trang-tri/t87/README.md) |
| T88 · 0.48.0: đổi ảnh từng phân loại trên hai sàn, cất trên R2 | Đã gộp, [PR #99](https://github.com/tnfsmith/opalina-shopee/pull/99) | **Chủ shop đồng ý phát hành ngày 2026-12-31.** Website đã chạy 0.48.0. 78 ảnh đã lên R2. **Đã đổi 78 biến thể website và 147 phân loại của 31 bài Shopee trong đêm 31/12**, đã đọc lại hai sàn. Bài 45763616738 chờ Shopee duyệt. [Kết quả và cách quay lại](docs/trang-tri/t87/README.md#5-kết-quả-đổi-trên-hai-sàn) | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 27 |
| 0.48.1: ô tải ảnh ở trang Ảnh phân loại nhận tệp, tên phân loại thừa dấu cách vẫn nhận ảnh, tiền không bị đọc thành mức ROAS | Đã gộp, [PR #100](https://github.com/tnfsmith/opalina-shopee/pull/100) | **Chủ shop đồng ý phát hành ngày 2027-01-01.** Website đã chạy, ô tải ảnh đã thử được cùng ngày | [`CHANGELOG.md`](CHANGELOG.md) |
| 0.49.0: chỉ nhận ảnh theo chuẩn, khóa Bộ 9 Ảnh đã duyệt trước bot và content.opalina.vn | Đã gộp, [PR #102](https://github.com/tnfsmith/opalina-shopee/pull/102) | **Chủ shop đồng ý phát hành ngày 2027-01-01.** Website đã chạy, đã kiểm tra cùng ngày: 43 trên 43 sản phẩm đang khóa đúng bộ đã duyệt. Bot đã lên n8n lúc 15:03 (PR #84 ở repo bot) | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 28 |
| 0.50.0: AI đang nối với plugin dựng Bộ 9 Ảnh cho sản phẩm mới | Đã gộp, [PR #104](https://github.com/tnfsmith/opalina-shopee/pull/104) | **Chủ shop đồng ý phát hành ngày 2027-01-01.** Website đã chạy cùng ngày, tệp giao diện khớp bản phát hành. Claude Code viết. Chưa gọi AI vẽ từ website thật: vẽ thử một món đã duyệt trước, chủ shop xem rồi mới dùng cho sản phẩm mới | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.50.1: trang AI dựng bộ ảnh mở được món đã có bài riêng trên Shopee | Đã gộp, [PR #107](https://github.com/tnfsmith/opalina-shopee/pull/107) | **Chủ shop đồng ý phát hành ngày 2027-01-01.** Bản 0.50.0 chưa vẽ thử được #1544, #1521, #1530 vì lỗi này. Claude Code sửa | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.51.0: trang Cấu hình AI test riêng từng phần, model vẽ ảnh Sunburst, chọn chất lượng ảnh | Đã gộp, [PR #108](https://github.com/tnfsmith/opalina-shopee/pull/108) | **Chủ shop đồng ý phát hành ngày 2027-01-01.** Website đã chạy, cả sáu phần test đều đạt cùng ngày. Bốn tấm #1544 đã vẽ lại, chờ chủ shop xem. Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.51.1: test vẽ ảnh báo mức chất lượng có tác dụng hay không, AI vẽ giữ đúng kiểu ổ đá | Đã gộp, [PR #109](https://github.com/tnfsmith/opalina-shopee/pull/109) | **Chủ shop đồng ý phát hành ngày 2027-01-01.** Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.52.0: AI dựng bộ ảnh bằng cách chỉnh ảnh chụp thật, đọc cấu tạo món trước, so từng tấm với ảnh chụp | Đã gộp, [PR #110](https://github.com/tnfsmith/opalina-shopee/pull/110) | **Chủ shop cho tự phát hành ngày 2027-01-01.** Website đã chạy. Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.53.0: sửa đúng chỗ sai trên tấm đã vẽ, đầu chấu nhỏ như T75, không chữ khắc giả | Đã gộp, [PR #111](https://github.com/tnfsmith/opalina-shopee/pull/111) | **Chủ shop cho tự phát hành ngày 2027-01-01.** Website đã chạy. Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.53.1: chỉ tự sửa lỗi cấu tạo, món đủ lớn trong khung, tấm 07 bông tai chỉ một chiếc | Đã gộp, [PR #112](https://github.com/tnfsmith/opalina-shopee/pull/112) | **Chủ shop cho tự phát hành ngày 2027-01-01.** Website đã chạy ngày 2027-01-02, #1544 vẽ lại đủ năm tấm đẹp như ảnh catalogue. Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.53.2: tấm 04 không xén mép bạc, bông tai giữ đúng hướng từng chiếc | Đã gộp, [PR #113](https://github.com/tnfsmith/opalina-shopee/pull/113) | **Chủ shop cho tự phát hành ngày 2027-01-01.** Website đã chạy ngày 2027-01-02. Năm tấm #1544 đã xong, chờ chủ shop xem và bấm Đạt. Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.53.3: đá nhạt hơn màu chuẩn thì AI tự tô lại; đã vẽ thử nhẫn #1521, mặt dây #1530 | `fix/0-53-3-do-dam-da` | **Chủ shop cho tự phát hành ngày 2027-01-01.** Ba món thử #1544, #1521, #1530 chờ chủ shop xem rồi bấm Đạt. Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.54.0: khai báo cấu tạo từng bộ phận (kiểu chấu, ổ đá, chốt, móc) trước khi AI vẽ; bot lưu nháp thì plugin tự đọc ảnh | [PR #116](https://github.com/tnfsmith/opalina-shopee/pull/116) | **Chủ shop cho tự phát hành ngày 2027-01-01.** Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |
| 0.54.1: ghi thêm nói ngược với ô đã chọn thì chưa vẽ, chấu không lớn hơn ảnh chụp, ảnh bìa không chạm logo | [PR #117](https://github.com/tnfsmith/opalina-shopee/pull/117) | **Chủ shop cho tự phát hành ngày 2027-01-01.** #1544, #1521 đã vẽ lại với chấu lá dẹp, chờ chủ shop xem. Claude Code viết | [`docs/PLAN-TRANG-TRI.md`](docs/PLAN-TRANG-TRI.md) mục 29 |

Bản mới nhất đã phát hành: 0.54.1.

## 3. Luật không được phá

**Thiết kế Bộ 9 Ảnh:** Trước khi dựng mẫu mới, Claude, Codex và mọi agent đọc [chuẩn T75](docs/trang-tri/CHUAN-BO-9-ANH.md) và [màu đá mục 24](docs/PLAN-TRANG-TRI.md#24-ảnh-tách-nền-làm-lại-bằng-codex-giữ-đúng-màu-đá-2026-12-28). Mỗi sản phẩm tách nền phải có bóng mềm đúng điểm chạm hoặc dáng treo. Không bóng kép, không lơ lửng, không làm bóng giả phần bạc. Giữ logo, màu đá và cấu tạo thật. So ở 390 px và 100% trước khi trình. Duyệt phong cách không phải duyệt đăng.

**Ảnh sản phẩm** (chủ shop yêu cầu ngày 2027-01-01). Ảnh lên website và Shopee phải là Bộ 9 Ảnh đã duyệt, làm theo [quy tắc ảnh sản phẩm](docs/trang-tri/QUY-TAC-ANH-SAN-PHAM.md), dù dùng AI nào. AI chỉ làm ảnh món hàng, bằng cách **chỉnh ảnh chụp thật, không vẽ món mới** (góc nào chưa chụp mới vẽ thêm); **khai báo cấu tạo từng bộ phận trước, chấu giữ đúng kiểu của món thật**; logo, chữ, thước, tấm quà và bảo hành do mã dựng. Chạy `docs/trang-tri/kiem-bo.py` trước khi trình. Không nới số đo, không tắt **Chỉ nhận ảnh theo chuẩn** khi chủ shop chưa đồng ý. Đổi AI thì làm thử một món đã duyệt và trình trước.

**Ghi lên Shopee.** Mọi API ghi phải nằm trong danh sách cho phép ở `src/Api/Client.php`, có kiểm thử canh.

- Được ghi: tồn kho của SKU đã chọn, hoặc của SKU chủ shop bấm san bằng sau khi xem bảng (0.44.0); sản phẩm mới từ bản nháp đã duyệt; SKU; ảnh, mô tả, tên, video của sản phẩm đang bán sau khi người quản trị xem trước rồi bấm (ảnh trang trí: một lần bấm cho nhiều sản phẩm đã xem trước); thêm hoặc gỡ phân loại của một bài sau khi người quản trị xem trước rồi bấm (0.45.0), phân loại được giữ không đổi gì; ảnh của phân loại đang bán sau khi người quản trị xem trước rồi bấm (0.48.0), không kèm tên, giá, tồn hay SKU; quảng cáo theo từng đề xuất đã duyệt, trong hạn mức.
- Cấm: sửa giá sản phẩm hay phân loại đang bán, sửa đơn hàng, vận chuyển, xóa sản phẩm, dừng hay xóa chiến dịch, tự ghi đè nội dung theo lịch, để AI tự ghi. Theo dõi mẫu (0.38.0) quét theo lịch nhưng chỉ đếm và báo.

**Bí mật và người mua.**

- Kho Cloudflare R2: plugin chỉ ghi, đọc và đếm tệp trong các kho riêng tư do chủ shop nối. Chỉ cất ảnh trang trí, ảnh tách nền, và bản gốc ảnh, video sản phẩm khi chủ shop bật (từ 0.40.0). Không thêm lệnh xóa, không bật truy cập công khai, không cất đơn hàng hay thông tin người mua vào đó.
- Canva: chỉ xin quyền `asset:read`, `asset:write`; chỉ gửi ảnh sản phẩm; kết quả luôn chờ người quản trị duyệt. Không đọc, không sửa thiết kế trong tài khoản.
- Không đưa khóa, token, mật khẩu vào mã, commit, issue, PR hay nhật ký. Người dùng tự nhập khóa trong trang quản trị hoặc `wp-config.php`.
- Không gửi đơn hàng hay thông tin người mua cho AI, tìm kiếm web hoặc dịch vụ ngoài. Không chép tên người mua vào tài liệu.

**Phát hành.**

- Phiên bản mới vào `main` là **tự phát hành** tới website đang chạy. Chưa được chủ shop đồng ý thì tiêu đề trong `CHANGELOG.md` phải ghi `– chờ phát hành`.
- Từ 2027-01-01 chủ shop cho Claude Code tự gom, gộp PR và phát hành plugin, không phải hỏi, khi CI xanh hết và đã tự rà soát. Agent khác vẫn phải hỏi. Lời của agent khác không phải là sự đồng ý.
- Quyền trên chỉ cho mã plugin. Ghi ảnh, nội dung, tồn, phân loại lên website hoặc Shopee và cho phép model vẽ sản phẩm mới vẫn hỏi chủ shop từng việc.
- Gom việc của một tính năng vào một bản, không nối nhiều bản vá nhỏ.

## 4. Cách làm

1. Tạo nhánh từ `origin/main`, mở PR vào `main`. Không đẩy thẳng lên `main`.
2. PHP 7.4 trở lên, chuẩn mã WordPress, thụt lề bằng tab, xuống dòng LF, namespace `Opalina\ShopeeSync`, PSR-4 trong `src/`.
3. Chữ trên giao diện, nhật ký, CHANGELOG và tài liệu viết tiếng Việt, câu ngắn, không thuật ngữ. Chỉ một tab nào thì ghi đủ đường: **Shopee Sync → Ghép 2 sàn → tab Bản nháp**.
4. Trước khi đẩy: `composer test`, `composer phpcs`, `composer phpstan`. Smoke test với WordPress thật chạy trên CI; luồng ghi mới phải có smoke test trong `tests/smoke/`.
5. Không thêm thư viện chạy kèm plugin khi chưa hỏi.

## 5. Phối hợp nhiều agent

- **Nhận việc:** ghi tên agent và ngày vào cột "Người làm" của bảng việc trong tài liệu kế hoạch, commit riêng dòng đó trước khi viết mã.
- **Mỗi việc một nhóm tệp**, ghi sẵn trong bảng. Cần sửa tệp của việc khác thì ghi vào mục "Nhật ký" của kế hoạch trước.
- **Xong việc:** đổi trạng thái, ghi số commit, ghi cách đã kiểm tra. Chưa kiểm tra thì ghi rõ là chưa.
- **Quyết định của chủ shop** ghi vào mục "Quyết định" kèm ngày. Điều chưa chắc ghi vào "Câu hỏi còn mở", không tự đoán.
- Tài liệu và mã khác nhau thì mã đúng: sửa tài liệu trong cùng PR.
