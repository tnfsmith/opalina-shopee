# Chuẩn Bộ 9 Ảnh Opalina · T75

**Chủ shop duyệt ngày 30/12/2026.** Dùng phong cách [bông tai nụ Citrine 4 li #1544](t75/README.md) cho các bộ làm tiếp theo. Mốc đối chiếu: `cfc759e`. Mẫu thống nhất về ánh sáng, bóng, logo, chữ và cách kể bằng hình. **Không sao chép hình dáng, kích thước, số chấu hoặc nội dung cam kết của Citrine sang món khác.** Đây là chuẩn thiết kế, không phải lệnh đổi ảnh đang bán hay phát hành plugin.

**Quy trình từ ảnh gốc tới hai sàn, lời dặn chung cho AI và cách kiểm:** [Quy tắc ảnh sản phẩm](QUY-TAC-ANH-SAN-PHAM.md).

| Bìa: bóng và khoảng thở | Chính diện: chấu nhỏ | Thông số: thước đúng tâm |
|---|---|---|
| [![Bìa T75](t75/duyet/01.jpg)](t75/duyet/01.jpg) | [![Chính diện T75](t75/duyet/03.jpg)](t75/duyet/03.jpg) | [![Thông số T75](t75/duyet/04.jpg)](t75/duyet/04.jpg) |

## 1. Bóng là một phần của sản phẩm

**Mọi tấm sản phẩm tách nền phải có bóng tự nhiên.** Xem [bìa](t75/duyet/01.jpg), [góc nghiêng](t75/duyet/05.jpg), [mặt sau](t75/duyet/06.jpg) và [cận chấu](t75/duyet/07.jpg). Món phải có điểm tựa trên nền trắng, không như hình dán. Khi thu nhỏ vẫn thấy độ nổi nhưng mắt nhìn vào đá trước, không nhìn vào bóng.

1. Xác định hướng sáng và từng điểm chạm thật của món. Bóng nằm **sau** sản phẩm. Nếu ảnh nguồn đã có bóng đạt chuẩn, giữ bóng đó, không đổ chồng. Với nền trắng đặc, tách đường bao trước khi dựng bóng, không đổ bóng cho cả ô chữ nhật.
2. Đặt bóng sát chân, hẹp và đậm nhất tại điểm chạm. Thêm lớp rộng, nhạt hơn, tan dần ra trắng. Giữ hướng sáng nhất quán trong cả bộ. Không để khe trắng dưới chân, quầng đen quanh viền hay mép bóng bị cắt ngang.
3. Phản chiếu **không thay cho bóng**. Chỉ dùng nhẹ ở bìa hoặc góc thật sự có mặt đỡ. Phản chiếu ngắn, nhòe dần, hết trước chữ, vạch đo hoặc món bên cạnh. Không tạo cảm giác có thêm một sản phẩm.
4. Giữ vân bạc và vùng tối tự nhiên ở chỗ chân đá vào ổ. Chỉ tăng nét nhẹ bên trong đường bao. Không làm bạc thành gương, không thêm tia sáng, không làm cháy chấu hay đổi màu đá. Đối chiếu [màu chuẩn mục 24](../PLAN-TRANG-TRI.md#24-ảnh-tách-nền-làm-lại-bằng-codex-giữ-đúng-màu-đá-2026-12-28).

| Dòng hàng | Căn bóng và kiểm hình |
|---|---|
| Bông tai | Căn từng chiếc theo chân riêng, kể cả khi hai chiếc cao thấp khác nhau. Giữ chốt, đủ chấu, **đúng kiểu chấu của món thật**: lá dẹp, thanh tròn hay hạt tròn (chủ shop dặn ngày 2027-01-02; T75 vẽ chấm tròn trong khi nụ thật là lá dẹp). [So trước và sau](t75/so-sanh.jpg). |
| Nhẫn | Bóng sát phần vòng chạm nền, không đặt dưới viên đá đang ở trên cao. Vòng khép kín, không ép méo; lòng nhẫn thông, hai vai cân, ổ và số chấu đúng mẫu thật. |
| Mặt dây, dây chuyền | Nếu đang treo, dùng bóng mềm theo dáng dây và mặt, không thêm bóng sàn hay ảnh lật dưới món. Nếu đặt nằm, bám mép tiếp xúc. Không cắt khoen, mất mắt dây hoặc thêm dây cho bài chỉ bán mặt. |
| Ngọc trai, vòng tay | Bóng bám từng vùng chạm, giữ lỗ thoáng, độ tròn và ánh ngọc. Không vẽ một đĩa xám đặc dưới vòng. |
| Ảnh đeo, gói quà, giấy tờ | Giữ ánh sáng của cảnh. Không đổ bóng sàn lên da, không thêm bóng cho cả khung. Không vẽ lại chữ, dấu bạc hoặc giấy kiểm định. |

**Điểm xuất phát khi phải dựng bóng mới**, theo [hàm dùng chung của T69](t69/mau-chung.js), không phải thông số cố định của mọi ảnh. Với chiều cao phần món là H: bán kính dọc bóng sát chân khoảng 3,8% H, độ đậm tối đa 31%; bóng tản khoảng 11,5% H, tối đa 18%. Bìa gốc [T73](t73/mau.js) cho phản chiếu giảm từ 26% qua 10,5% đến 0 trong 28% H. T75 dùng các PNG đã có bóng, [ghép lên bố cục cũ](t75/mau.js), **không chạy thêm một lượt bóng**. Căn theo ảnh cuối, không sao chép tọa độ của #1544.

## 2. Bố cục, logo và chữ

- Khung vuông 2.000 × 2.000 px, nền trắng. Bìa lấy khoảng **76% bề ngang** cho đôi bông tai, thay vì 91% như bản đầu. Với món cao hoặc dài, căn theo chiều giới hạn, giữ tỷ lệ và đủ khoảng cho bóng, logo, tên. Không kéo giãn để đủ tỷ lệ.
- Dùng nguyên biểu trưng và chữ OPALINA từ [khung gốc](../../assets/frames/chin/cover.webp). Không dùng logo của ảnh tham khảo, không gõ lại hoặc đổi màu. Bìa đặt giữa trên, rộng 408 px, y = 67; logo góc trên phải ở 03–07 và 09 rộng 258 px, x = 1.650, y = 62. Không đóng thêm logo trên 02 và 08.
- Tên bìa: Lora nghiêng 600, nâu `#674221`, căn giữa tại x = 1.000, y = 1.820. Một dòng 88 px, thu đến 67 px nếu cần; tên dài chia hai dòng cân đối 62–82 px. Không tách số khỏi đơn vị, không bỏ từ cuối. Nếu không vừa, báo duyệt tên rút gọn. Không đổi tên sản phẩm trên sàn.
- Nhãn thông số: Plus Jakarta Sans 600, 62 px. Giá trị: Lora 700, 75 px, tối thiểu 58 px. Chữ chính `#28231f`, nét nhấn `#ac8347`. Không dùng vàng nhạt cho nội dung quan trọng. Đặt chữ bằng phông thật sau khi ghép ảnh, không nhờ AI vẽ chữ.
- Chuẩn hóa Unicode NFC, đợi phông tải đủ. Đo cả dấu trên, dấu dưới, nét nghiêng và chữ cuối; cách mép trái/phải ít nhất 80 px, trên/dưới 70 px, cách khối chữ khác ít nhất 8 px. Nếu đổi trình dựng phải kiểm lại bản xuất thật, không chỉ dựa trên số đo.

## 3. Mỗi tấm có một việc

| Vị trí | Nội dung cần có |
|---|---|
| 01 | Bìa: sản phẩm trọn vẹn, bóng mềm, logo và tên ngắn có loại đá, kích thước nếu đã xác minh. |
| 02 | Mẫu đeo để thấy tỷ lệ thực. Nếu thiếu ảnh phù hợp, ghi rõ khi trình duyệt; không lấy nhầm ảnh đeo mã khác hoặc gắn nhãn “hình thật” cho ảnh ghép. |
| 03 | Cận cảnh chính diện, thấy rõ giác cắt và chấu. |
| 04 | Thông số đúng mã. Dùng lại đúng chi tiết từ 03 để đặt thước; đo viên đá, không đo cả chấu. Đổi số và vị trí vạch theo món, không mặc định 4 mm. |
| 05–07 | Ba góc khác nhau: nghiêng, sau và chi tiết chế tác. Nhẫn có thể cho thấy lòng vòng, mặt dây cho thấy khoen. Không thêm tiêu đề, tên lặp hoặc tấm ghép trùng góc. |
| 08 | [Gói quà Opalina](t75/duyet/08.jpg) đúng dòng hàng. Nhẫn ngọc trai trong hộp là minh họa đóng gói, không phải quà tặng kèm. Không dùng hộp AI thử ở T73. |
| 09 | [Bảo hành và kiểm định](t75/duyet/09.jpg) theo đúng sản phẩm. GRA chỉ cho Moissanite; DOJILAB cho đá quý và ngọc trai theo yêu cầu, khách trả phí. Không chép cam kết sang dòng không áp dụng. |

Đây là thứ tự thiết kế bộ mới. Không tự đổi ảnh đại diện, thứ tự hay lựa chọn mẫu của bài đang bán. Với bài nhiều sản phẩm, giữ đủ ảnh từng món và kiểm cấu hình chung trước khi đề xuất thay.

## 4. Kiểm trước khi bàn giao

- [ ] Xem cả bộ cạnh T75 ở chiều rộng 390 px và từng tấm ở 100%. Sản phẩm nổi khỏi nền, bóng bám chân, không bóng kép, không viền bẩn, không lấn chữ. Kiểm riêng hai chiếc, mặt dưới và góc nghiêng.
- [ ] Đối chiếu với hàng thật về hình, chấu, chốt, khoen và tỷ lệ đeo. Đối chiếu màu với ảnh chuẩn đã duyệt. Không lấy màu từ ánh đèn của ảnh chụp.
- [ ] Soát chính tả, dấu tiếng Việt, tên và đơn vị; logo, thước, hộp và giấy tờ đúng dòng. Không có chữ mất góc hoặc chạm mép sau khi nén.
- [ ] Đủ 9 JPEG khác nhau, mỗi tấm 2.000 × 2.000 px và dưới 2.000.000 byte. ZIP chỉ chứa 01–09, khớp từng tệp. Bảng tổng quan để riêng. Không đưa ảnh mẫu thật hoặc tệp chứa ảnh đó lên repo công khai.
- [ ] Ghi mã sản phẩm, nguồn, tấm đã đổi, kết quả kiểm và điểm cần đối chiếu vào kế hoạch. Nếu lỗi, sửa tấm đó và kiểm lại cả bộ. Không ghi đè bản chuẩn. Chỉ đăng theo phạm vi chủ shop cho phép sau khi xem trước.

[Kiểm tra T75](t75/kiem.py) chỉ kiểm được bản #1544 với vùng đo cố định. Với mã mới dùng [kiem-bo.py](kiem-bo.py), số đo ở [chuan-9-anh.json](chuan-9-anh.json). Kiểm tự động không đánh giá được vẻ tự nhiên của bóng, chấu hay tỷ lệ đeo.
