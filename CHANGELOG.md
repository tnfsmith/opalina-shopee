# Changelog

Định dạng theo [Keep a Changelog](https://keepachangelog.com/vi/1.1.0/). Phiên bản theo [SemVer](https://semver.org/lang/vi/).

## [0.54.1] – beta

Chặn lời khai báo mâu thuẫn và chấu to hơn thật, những chỗ thấy khi vẽ thử bằng 0.54.0.

### Fixed

- **Ô Ghi thêm nói ngược với phần đã chọn thì AI chưa vẽ.** Ví dụ chọn "Lá dẹp" mà còn ghi "4 chấu tròn nhỏ", hoặc chọn 4 chấu mà ghi "6 chấu". Trang chỉ rõ chỗ nào ngược để sửa.
- Góc không có ảnh chụp: AI được dặn đầu chấu không lớn hơn ảnh chụp, tính theo bề ngang viên đá.
- Ảnh bìa: món cao như nhẫn không còn chạm logo. Trang tự hạ và thu ảnh vừa khoảng trống giữa logo và tên, đúng như các bìa đã duyệt.

## [0.54.0] – beta

Khai báo cấu tạo từng bộ phận trước khi AI vẽ: kiểu chấu, ổ đá, chốt, móc đúng hàng thật.

### Added

- **Bảng khai báo cấu tạo theo từng loại món:** kiểu chấu (lá dẹp, thanh tròn, hạt tròn, vuốt nhọn, chấu đôi, chữ V, viền kín, ôm hai bên, ngọc cắm đinh), số chấu, chỗ đặt, ổ đá, dáng đá, đá nhỏ, đai nhẫn, chốt bông tai, móc treo, mắt dây, khóa, màu bạc.
- **AI đọc ảnh chụp rồi điền sẵn, người quản trị kiểm từng dòng với hàng thật.** Chưa đủ ô hoặc chưa xác nhận thì AI chưa vẽ. Chỗ AI đọc không chắc thì để trống, có đánh dấu.
- AI được gửi thêm một ảnh cắt sát chấu để thấy đúng hình chấu.
- Tấm vẽ sai kiểu chấu bị coi là lỗi phải sửa, như sai số chấu.
- **Bot Telegram lưu nháp thì plugin tự đọc ảnh** và chờ kiểm cấu tạo. Số trên menu Ghép 2 sàn đếm cả món đang chờ.
- Khai báo được lưu theo sản phẩm. Món cùng dáng được điền sẵn theo món đã khai báo.

### Changed

- Bỏ lời dặn cũ bắt mọi món vẽ đầu chấu thành chấm tròn nhỏ bằng nửa thật. Chấu giữ đúng kiểu, chỉ được mảnh hơn nhiều nhất một phần tư (lá dẹp) hoặc một phần ba (kiểu khác).
- AI không được lấy chấu và ổ đá của tấm khuôn, vì khuôn là món khác.
- Lời dặn về đá và bóng rõ hơn: mặt sáng cạnh mặt tối, bóng đậm nhất ở chỗ chạm nền.
- Trang Nối với Canva Pro ghi rõ khi nào cần Canva. Bộ 9 Ảnh không cần.

## [0.53.3] – beta

AI dựng bộ ảnh tự sửa viên đá nhạt màu.

### Fixed

- **Đo thêm độ đậm của đá.** Trước đây chỉ đo sắc và độ sáng, nên đá nhạt như dưới đèn chụp vẫn lọt. Nay đá nhạt hơn các bộ đã duyệt thì AI tô lại viên đá theo ảnh màu chuẩn, giữ nguyên chấu, mặt cắt và phần bạc.
- Sửa hết lượt mà đá vẫn nhạt thì trang ghi rõ "Viên đá nhạt hơn màu chuẩn".

## [0.53.2] – beta

### Fixed

- Tấm 04 · Thông số không còn xén mờ mép bạc sáng của món hàng.
- Bông tai: mỗi chiếc giữ đúng hướng như ảnh chụp. Quay sai hướng thì AI chỉnh lại từ ảnh chụp, không sửa chắp vá.
- Thanh bạc chỉ mảnh hoặc dày hơn chút ít thì ghi lại, không tự sửa tấm đã đẹp.

## [0.53.1] – beta

AI dựng bộ ảnh chấm lỗi công bằng hơn, món đủ lớn trong khung, tấm nhìn gần chỉ có một chiếc.

### Changed

- **Chỉ tự sửa lỗi cấu tạo:** sai số chấu, đá, trụ; ổ hở thành kín; thừa, thiếu, gãy bộ phận; có chữ hay dấu khắc. Trụ trông ngắn vì góc nhìn, ánh bạc quá đều, hai chiếc quá giống nhau thì chỉ ghi lại. Trước đây các điểm đó làm tấm đã đẹp bị sửa đi sửa lại.
- Cạnh dài của món chiếm ít nhất 76 % khung như bìa T75, dù khuôn mẫu có dáng khác.

### Fixed

- Tấm 07 của bông tai chỉ có một chiếc, không còn trùng góc với tấm 05.
- Dấu dập trên chốt bông tai được làm trơn, không thành chữ méo.

## [0.53.0] – beta

AI dựng bộ ảnh sửa đúng chỗ sai trên tấm đã vẽ, thay vì vẽ lại cả tấm.

### Changed

- **Tấm có một chỗ sai thì chỉ sửa chỗ đó**, phần đã đẹp giữ nguyên. Vẽ lại từ đầu hay mắc đúng lỗi cũ. Mỗi tấm được vẽ và sửa nhiều nhất 4 lần.
- Đầu chấu nhỏ hơn: chừng nửa bề rộng trên ảnh chụp, chỉ như chấm bạc sát mép đá, đúng chuẩn T75.
- Ảnh chụp có trụ cắm trong đệm vẫn được dùng làm gốc, phần trụ bị che lấy theo ảnh khác.

### Added

- Ở **Vẽ lại tấm này** có cách **Sửa đúng chỗ ghi ở trên, giữ nguyên phần khác**.

### Fixed

- Không vẽ chữ hay dấu khắc giả trên bạc.
- Bông tai nụ: mỗi chiếc đúng một trụ. Nhìn chính diện thì không thấy trụ.

## [0.52.0] – beta

AI dựng bộ ảnh bám đúng ảnh chụp thật, như cách đã làm bộ chuẩn T75.

### Changed

- **AI chỉnh ngay trên ảnh chụp, không vẽ món mới.** Góc nào có ảnh chụp rõ thì giữ nguyên góc máy và từng nét, chỉ làm sạch nền, đánh bóng bạc, chỉnh màu đá. Chỉ góc chưa ai chụp mới phải vẽ thêm, và vẽ sau theo tấm đã chỉnh.
- **Ảnh chụp gửi AI được cắt sát món hàng** từ tệp gốc. Trước đây gửi cả khung cảnh thu nhỏ nên chấu và ổ đá chỉ còn vài chục điểm ảnh.
- AI đọc tối đa 5 ảnh chụp, thay vì 3.
- Mức Rất cao và Tối đa qua 9Router gửi thêm `image_detail: original` và cỡ 2048 px. `image_detail` là độ kỹ khi AI đọc ảnh mẫu, không phải độ nét của ảnh vẽ ra.

### Added

- **AI đọc cấu tạo món trước khi vẽ:** số chấu, cỡ chấu, ổ đá hở hay kín, chốt, móc, đá tấm. Trang hiện lại các điều này để người xem đối chiếu. Số đếm trên hàng thật do shop ghi luôn được ưu tiên.
- **So từng tấm với ảnh chụp.** Sai số chấu, sai kiểu ổ đá, thừa hoặc thiếu chi tiết, nhìn như tranh vẽ thì tự vẽ lại, có nói rõ lỗi. Quá ba lần thì giữ tấm khá nhất và ghi lỗi còn lại dưới tấm.
- Mỗi tấm ghi rõ chỉnh từ ảnh chụp nào. Khi bấm **Vẽ lại tấm này** chọn được ảnh khác để chỉnh, hoặc vẽ góc mới theo khuôn.

## [0.51.1] – beta

### Fixed

- **Test vẽ ảnh nói thật về chất lượng.** Thêm dòng **Mức chất lượng**: đo bằng số token của ảnh và báo khi mức đã chọn không có tác dụng. Model nối bằng tài khoản ChatGPT hiện tự chọn mức: Vừa và Cao đều ra 515 token.
- Ở mức Rất cao và Tối đa, số token 9Router báo là của model chữ đi kèm, không còn ghi nhầm là token ảnh.
- **Lời dặn AI vẽ giữ đúng kiểu ổ đá.** Ổ hở hình chữ V không được vẽ thành vành bạc kín, và ngược lại. Ô **Đếm trên hàng thật** nhắc ghi kiểu ổ đá.

## [0.51.0] – beta

Trang Cấu hình AI: test riêng từng phần, model vẽ ảnh bản đẹp nhất, chọn được chất lượng ảnh.

### Added

- **Chất lượng ảnh** ở **Shopee Sync → Cấu hình AI**: Vừa, Cao, Rất cao, Tối đa. Đặt sẵn là Cao.
- **Test riêng từng phần.** Thẻ **Kiểm tra** chia ba nhóm: kết nối và viết bài, ảnh sản phẩm, tra cứu thị trường. Mỗi phần có nút Test, mỗi nhóm có nút Test cả nhóm. Các phần trong nhóm chạy cùng lúc, kết quả lần gần nhất được giữ lại.
- **Test model vẽ ảnh** vẽ thật một ảnh ở nền. Ảnh mẫu gửi kèm có một màu không ghi trong lời dặn, nên biết chắc cổng AI có đưa ảnh mẫu tới model hay không.
- Bộ ảnh ghi rõ từng tấm do model nào vẽ, chất lượng nào, cỡ ảnh bao nhiêu.

### Changed

- **Model vẽ ảnh đặt sẵn là `cx/gpt-image-2.6-sunburst`**, bản nhiều chi tiết của GPT Image 2.6. Website đang để bản nhỏ `cx/gpt-image-2.6-flare` được chuyển sang một lần khi cập nhật.
- **Nút Lưu chỉ lưu**, không kéo theo test. Trước đây một lần lưu thử hết mọi thứ nên rất chậm.
- Chấp nhận model theo đúng cặp model và chất lượng. Đổi một trong hai thì vẽ thử lại.
- Vẽ lại một tấm dùng model và chất lượng đang chọn. Bộ còn tấm do model khác vẽ thì chưa chấp nhận model được.
- Lời dặn cho bông tai nụ nói rõ chốt cánh bướm nằm sau, không được vẽ thành hạt bạc quanh viên đá.

### Fixed

- Trang AI dựng bộ ảnh ở chế độ vẽ thử báo lỗi ngầm khi cập nhật tấm không có trên trang.
- Ô **Kiểu chốt** được điền sẵn từ phần đã đếm trên hàng thật.

## [0.50.1] – beta

### Fixed

- **Vẽ thử và dựng bộ ảnh cho món đã có bài riêng trên Shopee.** Trang **Shopee Sync → Ghép 2 sàn → tab Trang trí → AI dựng bộ ảnh** tìm món theo mã bài Shopee thay vì mã website, nên chỉ mở được món chưa có bài riêng. Nay #1544, #1521, #1530 đều có nút vẽ thử.

## [0.50.0] – beta

AI đang nối với plugin dựng Bộ 9 Ảnh cho sản phẩm mới, theo đúng khuôn các bộ đã duyệt.

### Added

- **AI dựng bộ ảnh.** Trang mới ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → AI dựng bộ ảnh**. Chọn sản phẩm và một bộ đã duyệt làm khuôn, AI vẽ năm tấm ở nền, đóng trang vẫn chạy tiếp.
- **AI chỉ vẽ món hàng.** Logo, tên, thước đo và bảng thông số do plugin đặt vào. Tấm gói quà và bảo hành lấy nguyên từ bộ đã duyệt có cùng loại giấy kiểm định.
- **Máy tự đo từng tấm.** Nền trắng, màu đá, món hàng có bị cắt hay không. Tấm sai thì vẽ lại kèm lý do, nhiều nhất ba lần rồi dừng chờ người xem.
- **AI so lại với ảnh chụp** và nêu chỗ nghi sai, ví dụ thiếu chấu. Lời này chỉ để nhắc, người duyệt quyết định.
- **Xem đủ chín tấm cạnh bộ làm khuôn**, sửa chữ, kéo thước, vẽ lại từng tấm kèm lời dặn, rồi mới duyệt.
- **Đổi model thì phải vẽ thử trước.** Model mới vẽ lại một món đã duyệt để so. Chủ shop bấm đạt thì mới dùng được cho sản phẩm mới.
- **Chọn model vẽ ảnh** ở **Shopee Sync → Cấu hình AI**. Dùng chung địa chỉ và khóa AI đang có.

### Security

- Không gửi cho AI ảnh có người đeo, SKU, tên shop, giá hay đơn hàng. Duyệt xong bộ ảnh chỉ vào kho, hai sàn chưa đổi.

## [0.49.0] – beta

Mọi ảnh sản phẩm lên hai sàn phải là Bộ 9 Ảnh đã duyệt, dù ảnh tới từ đâu và do AI nào làm.

### Added

- **Chỉ nhận ảnh theo chuẩn.** Công tắc ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Theo dõi mẫu**, bật sẵn.
- **Ảnh đã duyệt không bị thay từ bên ngoài.** Bot Telegram và content.opalina.vn gửi ảnh khác cho sản phẩm đang dùng Bộ 9 Ảnh thì website giữ nguyên ảnh và trả lời lý do. Giá, chữ, tồn vẫn sửa được.
- **Sản phẩm mới chờ đủ bộ ảnh mới công khai.** Bot đăng sản phẩm chưa có bộ ảnh thì website giữ ở bản nháp. Người làm trong WordPress thì không bị chặn.
- **Kiểm từng tấm khi tải lên.** Đúng 2.000 × 2.000 px, logo Opalina gốc đúng chỗ, nền trắng. Tấm sai thì không nhận và nói rõ vì sao. Ngưỡng đo trên 459 ảnh đã duyệt: tất cả đều đạt, còn 133 ảnh cũ thì mọi tấm phải có logo đều không đạt.
- **Danh sách sản phẩm chưa có bộ ảnh** ở trang **Bộ ảnh đã duyệt**.

### Changed

- **Plugin không tự ghép Bộ 9 Ảnh nữa** khi sản phẩm chưa có bộ đã duyệt: bản ghép tự động vẽ theo kiểu cũ, không có bóng mềm.
- **Sáu mẫu còn lại ghi "Chưa theo chuẩn"** trong Kho mẫu. Vẫn làm được ảnh bìa gian hàng, không dùng cho sản phẩm.
- **Bản nháp Shopee báo lỗi** khi ảnh chưa phải Bộ 9 Ảnh đã duyệt.
- **Câu "ảnh do Opalina tự chụp"** trong mô tả tự đổi theo ảnh khi bot lưu sản phẩm đang dùng bộ đã duyệt.

## [0.48.1] – beta

### Fixed

- **Ô tải ảnh ở trang Ảnh phân loại không nhận tệp.** Chọn tệp xong thì không có gì xảy ra. Nay chọn tệp là tải lên ngay, có dòng báo đang tải tới đâu. Trang: **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh phân loại**.
- **Tên phân loại thừa một dấu cách vẫn nhận đúng ảnh.** Trước đây tên trên Shopee có hai dấu cách thì phân loại đó giữ ảnh cũ.
- **Mức ROAS do AI viết sai không còn lọt qua.** Khi đối chiếu, plugin đọc nhầm số tiền "4.836 ₫" thành 6, nên có ngày tưởng "ROAS 6" là số có thật. Nay tiền, ngày tháng, phần trăm và số đơn không bị coi là mức ROAS. Trang: **Shopee Sync → Quảng cáo → tab Đề xuất**.

## [0.48.0] – beta

Đổi được ảnh nhỏ của từng phân loại trên cả hai sàn bằng một nút, ảnh gốc giữ trong kho R2.

### Added

- **Ảnh phân loại.** Trang mới ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh phân loại**. Tải các ảnh đã duyệt và bảng gán lên một lần. Plugin cất ảnh vào kho R2 rồi đọc lại để chắc chắn tệp còn nguyên. Tải lên chưa đổi gì trên hai sàn.
- **Xem trước rồi mới đổi.** Mỗi phân loại hiện ảnh đang đăng và ảnh sau khi đổi. Bấm **Đổi cả N dòng trên hai sàn** hoặc chỉ các dòng đã đánh dấu. Chỉ ảnh được đổi. Tên phân loại, giá, tồn và SKU giữ nguyên, và plugin đọc lại Shopee sau khi ghi để đối chiếu.
- **Khôi phục ảnh cũ.** Ảnh phân loại trước lần đổi đầu tiên được nhớ lại, mỗi dòng có nút đưa về.
- **Báo khuyến mãi.** Bài đang trong chương trình thì trang ghi tên và ngày hết. Shopee từ chối thì bài đó còn nguyên, website vẫn đổi, hết chương trình bấm lại.
- **Đọc lại từ Shopee.** Có người đổi ảnh tay trên Kênh Người Bán thì bấm nút này để trang hiện đúng.

### Changed

- **Kiểm kê kho R2** đếm riêng ảnh phân loại. Kho mất tệp thì cất lại từ Thư viện website, như với bộ ảnh đã duyệt.
- **Biến thể đã có ảnh phân loại thì giữ ảnh đó** khi đổi ảnh bìa của sản phẩm.

## [0.47.0] – beta

Bộ ảnh chủ shop đã duyệt nằm trong kho R2 và là một phần của **Bộ 9 Ảnh**: một nút đổi cả Shopee và website, mất ở đâu lấy lại được ở đó.

### Added

- **Bộ ảnh đã duyệt.** Trang mới ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Bộ ảnh đã duyệt**. Tải ảnh hoàn chỉnh lên, tên tệp là mã sản phẩm và số tấm, ví dụ `1525-01.jpg`. Plugin cất vào kho R2 rồi đọc lại để chắc chắn tệp còn nguyên. Tải lên chưa đổi gì trên hai sàn.
- **Một nút đổi cả hai sàn.** Bảng cho xem ảnh đang có và ảnh sau khi đổi của từng sản phẩm. Bấm **Đổi cả N sản phẩm trên hai sàn** thì plugin đưa đúng các tệp đã duyệt lên Shopee và website, không ghép lại, không nén lại.
- **Lấy lại từ kho.** Sàn nào mất ảnh hoặc bị thay ảnh khác thì sản phẩm đó hiện lại là cần đổi, bấm nút để đưa ảnh từ kho về. Ngược lại, kho thiếu tệp thì lần kiểm kê cất lại từ Thư viện website.
- **Câu nói về ảnh đổi theo ảnh.** Bài đang ghi ảnh do shop tự chụp thì câu đó đổi thành "ảnh minh họa, dựng theo mẫu thật". Chỉ đổi những câu plugin biết, phần còn lại giữ nguyên. Còn câu nào nói sai thì trang nhắc sửa tay. Shopee chưa nhận ảnh mới thì câu cũ cũng giữ nguyên.
- **Nhận ra ảnh đã đăng bằng tay.** Tải lên kho đúng các tệp đang có trên website hoặc Shopee thì plugin biết đó là bộ đã duyệt, không đòi đổi lại.

### Changed

- **Bộ 9 Ảnh ưu tiên bộ đã duyệt.** Sản phẩm có đủ chín tấm đã duyệt thì mọi trang dùng bộ đó. Chưa có hoặc còn thiếu tấm thì plugin vẫn ghép như trước. Bài Shopee bán nhiều sản phẩm cần bộ riêng mang mã của bài, không mượn bộ của một món.
- **"Cả Shopee và website" gồm cả sản phẩm chỉ có trên website.** Trước đây phải chọn "Chỉ website" và làm riêng một lượt.
- **Biến thể theo ảnh bìa mới.** Mọi biến thể của một sản phẩm đang dùng chung một ảnh cũ thì chuyển sang ảnh bìa mới. Biến thể có ảnh riêng thì giữ nguyên.
- **Kiểm kê kho R2** đếm riêng ảnh đã duyệt và nói rõ tấm nào mất.

## [0.46.0] – beta

Giá đưa lên Shopee tính được từ giá gốc của website, tab So sánh 2 sàn bớt nhắc thừa.

### Added

- **Số liệu để chọn mức cộng.** Ở **Shopee Sync → Ghép 2 sàn → tab Tiêu chuẩn và kiểm tra**, bảng **Mức cộng theo danh mục** có thêm hai cột. **Shopee đang hơn web**: món đang bán ở hai sàn chênh nhau bao nhiêu phần trăm. **Shopee giữ lại**: phần giá bán shop không nhận về, tính từ đơn đã hoàn thành trong 90 ngày, kèm mức cộng đủ để bù. Plugin chỉ cho xem số, không tự điền mức nào.
- **Báo bản nháp không còn cần.** Bài Shopee đã ghép đủ với website thì bản nháp cũ của nó ghi rõ là nên xóa, vì bấm tạo sẽ ra sản phẩm trùng. Bản nháp đó cũng không che các nút của dòng ấy ở tab So sánh 2 sàn nữa.
- **Nhắc khi đổi loại giá mà quên mức cộng.** Đổi giữa giá gốc và giá đang bán mà các mức cộng vẫn như cũ thì trang báo phải xem lại.

### Changed

- **Chọn "Giá gốc trên web" thì bảng kiểm tra cũng so theo giá gốc.** Bảng **Giá đang bán so với tiêu chuẩn** so giá gốc hai bên với nhau; phần giảm của chương trình khuyến mãi không còn bị tính là bán thấp hơn tiêu chuẩn. Trước đây chọn loại nào bảng cũng so theo giá đang bán.
- **Mức của danh mục con thay cho mức của danh mục cha**, kể cả khi sản phẩm được đánh dấu cả hai. Trước đây lấy mức cao hơn trong hai mức. Các danh mục ngang nhau thì vẫn lấy mức cao nhất.
- **Một món bán ở nhiều bài Shopee chỉ còn là ghi chú**, gom vào một dòng và không đếm vào **Cần sửa**. Bộ lọc đó nay chỉ còn việc phải làm thật.

### Fixed

- **Lệch đúng 1.000 đ được coi là do làm tròn.** Trước đây bị báo là sai tiêu chuẩn.

## [0.45.1] – beta

Sửa trang **Thêm, bớt phân loại** (nút ở **Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn**) sau lần chạy đầu trên gian hàng thật.

### Added

- **Báo trước chương trình khuyến mãi.** Trang ghi bài đang hoặc sắp nằm trong chương trình nào, tới ngày nào, và lúc đó Shopee thường không cho làm gì. Trước đây bấm ghi rồi mới biết.

### Fixed

- **Thêm phân loại không còn hỏng vì Shopee cập nhật chậm.** Shopee nhận lựa chọn mới nhưng cần vài giây mới cho thêm phân loại vào đó. Nay plugin chờ rồi thử lại, tối đa ba lần.
- **Bị từ chối thì bài trở lại như cũ.** Trước đây bài còn lại các lựa chọn trống vừa tạo, phải tự gỡ.
- **Gỡ lựa chọn trống thì nói rõ.** Bảng xem trước có dòng cho lựa chọn trống, thông báo ghi bỏ mấy lựa chọn trống, thay vì bảng rỗng và "gỡ 0, thêm 0".
- **Ghi chú giá nói đúng giá gốc hay giá đang bán.** Bài Shopee theo giá gốc của website thì ô giá ghi "giá gốc trên website", không còn ghi "bằng giá website" cạnh một số khác.

## [0.45.0] – beta

### Added

- **Giá đưa lên Shopee theo từng danh mục.** **Shopee Sync → Ghép 2 sàn → tab Tiêu chuẩn và kiểm tra** có bảng danh mục của website, mỗi danh mục một mức cộng riêng. Danh mục để trống thì theo danh mục cha, không có nữa thì theo mức chung như trước. Sản phẩm nằm trong nhiều danh mục thì lấy mức cao nhất.
- **Kéo sản phẩm từ Shopee về thì trừ lại đúng mức đó.** Giá website và giá Shopee của cùng một món luôn đi theo một quy tắc, đưa lên rồi kéo về không lệch.
- **Giá dây trong combo.** Combo mặt dây và dây tính bằng giá mặt dây cộng giá dây: 399.000 đ trên Shopee, 266.000 đ trên website, sửa được ở cùng trang.
- **Bảng Giá đang bán so với tiêu chuẩn.** Cùng tab, bảng liệt kê từng SKU đang bán: giá website, giá Shopee nên có, giá khách đang trả, chênh bao nhiêu. Bảng chỉ để xem, plugin không sửa giá sản phẩm đang bán.
- **Thêm, bớt phân loại của bài đang bán trên Shopee.** Ở **Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn**, mỗi bài có nút **Thêm, bớt phân loại**. Trang này cho gỡ một lựa chọn, thêm phân loại website đã có, hoặc đánh dấu **Không bán trên Shopee** để không bị báo thiếu. Luôn có bảng xem trước, bấm **Ghi lên Shopee** mới ghi. Phân loại được giữ không đổi giá, tồn, SKU, số đã bán. Ghi xong plugin đọc lại và đối chiếu.

### Fixed

- **So sánh 2 sàn báo đủ phân loại còn thiếu.** Bài bán nhiều sản phẩm website trước đây chỉ kiểm sản phẩm chính, món thứ hai thiếu phân loại thì không ai biết.
- **Ghi chú giá không còn báo thừa.** Trước đây món nào có giá hai sàn khác nhau cũng bị ghi chú, dù khác đúng theo mức đã đặt. Nay chỉ báo khi lệch khỏi tiêu chuẩn.
- **Tab Trang trí không còn báo nhầm "Shopee chưa đổi ảnh".** Bảng Đổi ảnh sản phẩm, trang Chỉnh ảnh và Cập nhật mẫu ghi câu này cho cả bài đã đổi xong ở 0.44.0. Nay ghi đúng sàn nào đã ghi, giống tab Bản nháp và So sánh 2 sàn.
- **Xem trước ảnh không khung hiện trọn tấm.** Ảnh dọc trước đây bị cắt hai đầu trong hình xem trước, nên chữ cũ ở mép ảnh không thấy được trước khi đổi.
- **Tên ngắn gọn trên ảnh của bài bán nhiều loại đá.** Khi các món chỉ giống nhau chữ "Mặt Dây", ảnh dùng loại hàng và chất liệu chung ("Mặt Dây Bạc S925 Xi Bạch Kim"), không còn chép cả tên dài của bài Shopee.

### Changed

- AI đề xuất SKU không còn mã `C50`, vì shop chỉ bán dây 42 và 45 cm.

## [0.44.0] – beta

### Fixed

- **Không còn báo "Đã xong" khi mới ghi một sàn.** Tab Bản nháp và So sánh 2 sàn trước đây ghi "Đã xong" cả khi lần đổi ảnh chỉ ghi website, nên bài Shopee trông như đã đổi. Nay ghi rõ "Shopee chưa đổi ảnh", hoặc "Đã ghi" kèm từng phần: Shopee: ảnh, mô tả; website: ảnh.
- **Bài Shopee mang đúng tên sản phẩm của nó.** Bài bán chung nhiều sản phẩm website nay lấy sản phẩm có SKU trùng SKU của bài làm chính. Trước đây bài mặt dây xanh lá 57913555765 bị coi là mặt dây trắng.
- **Thêm phân loại vào đúng sản phẩm.** Bài bán nhiều sản phẩm thì mỗi phân loại còn thiếu được xếp về sản phẩm website của nó, mỗi sản phẩm một nút. Phân loại nào không thêm bằng nút được thì trang nói rõ vì sao.

### Added

- **Bộ 9 Ảnh cho bài Shopee bán nhiều sản phẩm.** Thêm tấm "Chọn mẫu bạn thích" bày 2 đến 6 món kèm tên, ảnh đeo thật và ảnh góc nhìn chia đều cho các món. Bài bán cả Moissanite lẫn đá quý có ảnh gói quà và ảnh kiểm định riêng, ghi rõ GRA cho Moissanite, phiếu DOJILAB theo yêu cầu cho đá quý. Trước đây các bài này bị bỏ qua với lý do "Phải xem riêng".
- **Bộ 9 Ảnh cho bài đang dùng ảnh khung 3:4.** Bài được chuyển sang ảnh vuông. Đưa về ảnh cũ thì khung 3:4 cũng trở lại.
- **Tồn kho → San bằng tồn hai sàn.** Bảng liệt kê SKU có số tồn khác nhau, gợi ý số lớn hơn của hai sàn, sửa được từng số. Bấm một lần thì ghi cùng số đó lên website và mọi bài Shopee có SKU ấy, không cần bật đồng bộ liên tục. Số nào vừa đổi vì có người mua thì giữ nguyên và ghi lại lý do.

### Changed

- Phân loại website đang ăn theo tồn của sản phẩm cha sẽ có số tồn riêng khi được san bằng.

## [0.43.1] – beta

Bản này là kết quả một lượt rà soát cả plugin: 104 trang quản trị trên website đang chạy và mã nguồn.

### Fixed

- **Trang Sản phẩm hiện đúng tồn Woo của phân loại.** Phân loại dùng chung số tồn của sản phẩm cha (mặt dây, nhẫn nhiều cỡ) trước đây hiện "Không quản lý", dù trang Tồn kho vẫn đúng. Sản phẩm website đã bỏ vào thùng rác không còn được coi là khớp SKU.
- **Quảng cáo → tab Đề xuất nói đúng vì sao chưa chạy được.** Bài Shopee đang duyệt, đang ẩn hoặc bị khóa được gọi đúng tên, không còn ghi chung là "Không còn đăng bán".
- **Số viết kiểu Việt Nam ở mọi chỗ.** Kết quả kiểm tra quyền quảng cáo, thử AI, kiểm kê kho R2 và vài câu báo lỗi khi tải tệp trước đây viết kiểu Mỹ ("10,439,922 ₫", "6.64").
- **Quảng cáo → tab Từng tháng:** ROAS luôn hai số lẻ, phần trăm bỏ số 0 thừa ("27,4%").
- Một đơn bị hủy thì ghi "1 đơn đã bị hủy", không phải "đều bị hủy".
- Đổi ảnh Shopee mà hai chỗ dùng chung một ảnh thì không còn báo thiếu ảnh nhầm.

### Changed

- **Trang Tổng quan** giải thích vì sao Thực nhận cộng Phí sàn có thể lớn hơn Doanh số: Shopee trả bù cho shop phần mã giảm giá và xu của sàn.
- **Trang trí → Kho ảnh R2** ghi rõ trong kho có bao nhiêu ảnh đang dùng, bao nhiêu ảnh bìa, bao nhiêu ảnh của cách ghép trước.
- **Quảng cáo → tab Thiết lập → Quyền của app:** lần kiểm tra cũ hơn một ngày chỉ còn kết quả quyền, không hiện lại số tiền và số đơn của hôm đó.
- **Quảng cáo → tab Giá vốn:** ô dây để trống mà đang mượn giá của dây khác thì ghi rõ "đang tính theo" dây nào.
- **Trang trí → Kho mẫu** đếm cả sản phẩm website đang dùng mẫu, trước đây chỉ đếm bài Shopee.
- Bản đổi ảnh chỉ trên website ghi là "Trang trí ảnh, riêng website", để khỏi trông như hai dòng trùng nhau.

## [0.43.0] – beta

### Added

- **Mỗi bộ ảnh bìa có ba ảnh khác nhau cho từng chỗ.** Banner ngang, banner vuông, ảnh bìa và banner tab Sản phẩm đều có ảnh 1, 2, 3, bày nhiều loại trang sức khác nhau: nhẫn, mặt dây, bông tai, dây chuyền, lắc tay. Trước đây mỗi chỗ chỉ có một ảnh. Mỗi ảnh có lời riêng, sửa và lưu riêng.
- **Chín bộ ảnh bìa mới, là bản đổi màu của bộ đã có.** Kiểu phẳng: Xanh Chàm, Men Lam, Sữa Ngọc, Tím Mận. Cảnh dựng theo dịp: Lụa Biển Xanh, Ngọc Trai Đêm, Xuân Phú Quý Vàng, Ngày Của Nàng Tím, Đêm Lễ Hội Xanh Thẳm. Tổng cộng 22 bộ, 264 ảnh. Bộ đổi màu đứng ngay sau bộ gốc của nó.
- **Nút Tải cả bộ (.zip).** Một tệp gồm 18 ảnh JPG đúng cỡ và đủ nhẹ cho Shopee, xếp sẵn theo từng chỗ, kèm tệp ghi chú ảnh nào đưa vào đâu. Lời đã sửa cũng có trong tệp.

### Changed

- Trang **Ảnh bìa gian hàng** chia lại: chọn bộ, xem và tải về, sửa lời, đưa lên Shopee. Tệp tải về có tên bộ, chỗ dùng, số ảnh và cỡ.
- Phần Shopee nhận ảnh thế nào ghi thêm: mỗi loại banner đặt được tới mười khối trên một trang, một khối Banner quay vòng chứa tới sáu ảnh.
- Tháng 6 và tháng 7 gợi ý bộ Lụa Biển Xanh.

### Fixed

- **Bộ Phấn Ngọc: dây chuyền ngọc trai xuyên tâm là bạc hồng, không phải vàng kim.** Màu dây đã nắn theo ảnh chụp nền trắng của chính món đó, nhãn và phần giới thiệu ghi "Bạc hồng". Bộ Ngọc Trai và bộ Ô Màu cũng dùng món này nên đã làm lại.
- **Chữ trên ảnh không còn mất từ cuối.** Dòng dài hơn chỗ dành sẵn thì chữ nhỏ lại cho vừa. Trước đây có lúc plugin vẫn bỏ từ cuối dù chỉ dài hơn một chút, cả trên ảnh sản phẩm lẫn ảnh bìa.

## [0.42.0] – beta

### Added

- **Gõ được SKU cho phân loại chỉ có trên Shopee, và SKU sản phẩm của cả bài.** Trước đây plugin chỉ chép SKU từ website sang, nên phân loại website không bán (combo dây 50 cm, bông tai bán lẻ một chiếc, Peridot) không sửa được, và SKU sản phẩm phải sửa trong Kênh Người Bán. Ở **Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn → Xem và sửa SKU** có thêm bảng **Gõ SKU trên Shopee**. Bảng ghi rõ SKU nào còn trống, dùng chung, khác kiểu của website hoặc website không có. Chỉ ô đã sửa mới được ghi; giá, tồn, tên, ảnh không đổi.
- Trang **Cập nhật mẫu** hiện cả tấm sẽ bỏ, và báo cả bài chỉ thừa một tấm.
- Mã đá `PER` (Peridot) và mã combo `C50` (dây 50 cm) có trong lời dặn AI và bảng giá vốn. Cách đặt SKU gom về một chỗ: `docs/SKU.md`.

### Fixed

- **Trang Ghép SKU chọn sẵn đúng món hơn.** Phân loại đã đúng SKU thì chọn theo SKU trước. Tên hai bên nói rõ hai màu hoặc hai loại đá khác nhau thì để "Bỏ qua", không chọn sẵn món khác màu cùng cỡ.
- **Shopee báo bận ngay sau khi nhận SKU thì không còn báo lỗi nhầm.** SKU đã ghi rồi, chỉ là plugin chưa đọc lại được. Bấm lại thì bản lưu trong plugin theo đúng Shopee.

## [0.41.2] – beta

### Fixed

- **Bài Shopee chỉ bán riêng mặt dây không còn tấm "Độ dài dây 42 cm, 45 cm" trong Bộ 9 Ảnh.** Tấm này làm khách tưởng có kèm dây. Chỗ trống dùng thêm một góc nhìn của món hàng. Website bán kèm dây nên vẫn giữ tấm này, và bài Shopee nào bán kèm cả hai cỡ dây cũng vậy.
- **Đổi ảnh riêng website xong thì bài Shopee nghi ghép nhầm vẫn phải xem riêng.** Trước đây plugin coi việc đổi ảnh một bên là đã duyệt cả hai bên, nên bài ghép nhầm SKU, hoặc bài bán nhiều màu hơn website, bị tính vào nút đổi tất cả của Shopee. Chưa bài nào bị đổi nhầm vì lỗi này.
- **Bỏ dấu "Dùng ảnh này" ở trang Chỉnh ảnh thì website cũng thôi dùng ảnh đó.** Trước đây dấu này chỉ có tác dụng với Shopee, nên một tấm chụp nhầm món vẫn lọt vào bộ ảnh của website. Tệp vẫn ở trong Thư viện, đánh dấu lại thì dùng lại được. Bài Shopee bán nhiều sản phẩm website thì dấu này vẫn chỉ tính cho Shopee.

### Ghi chú

- Ảnh đang đăng không tự đổi. Các bài mặt dây đã dùng Bộ 9 Ảnh nằm chờ ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu**.

## [0.41.1] – beta

### Changed

- **Ảnh của đá quý và ngọc trai ghi rõ phiếu kiểm định DOJILAB do khách trả phí.** Câu này có ở tấm bảo hành và tấm gói quà của Bộ 9 Ảnh. Ảnh của Moissanite giữ nguyên, không phải đổi lại.
- Lời dặn AI viết bài nói thêm khách trả phí làm phiếu. Tên bài Shopee do AI soạn cho đá quý và ngọc trai không ghi "Kèm kiểm định" nữa.

### Fixed

- **Đổi ảnh xong mà danh sách trong plugin vẫn hiện bộ ảnh cũ.** Ngay sau khi ghi, Shopee có lúc còn trả bộ ảnh cũ, và plugin cất nhầm bản đó tới lần đồng bộ sau. Nay plugin cất đúng bản nó vừa đối chiếu. Ảnh trên Shopee không bị ảnh hưởng.

### Ghi chú

- Ảnh đang đăng trên hai sàn không tự đổi. Bài đá quý, ngọc trai đã dùng Bộ 9 Ảnh nằm chờ ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu**. Kho R2 tự ghép lại hai tấm này ở lần cất sau.

## [0.41.0] – beta

### Added

- **Shopee Sync → Ghép 2 sàn → tab Trang trí → Cập nhật mẫu.** Khi một mẫu trong Kho mẫu được vẽ lại, trang này liệt kê mọi bài còn đăng ảnh theo bản vẽ cũ, trên Shopee và trên website. Mỗi bài hiện từng cặp: tấm đang đăng bên trái, tấm mới bên phải, kèm lý do phải thay. Cập nhật từng bài, các bài đã đánh dấu, hoặc tất cả. Chỉ tấm đã đổi mới được thay, mẫu đang dùng và các tấm khác giữ nguyên. Không cần chọn mẫu ở Theo dõi mẫu trước.
- Trang nói luôn mẫu nào vừa đổi gì, ngày nào.
- Số bài cần cập nhật hiện ở tên tab Trang trí, ở menu, trong Kho mẫu và ở phần kiểm tra cấu hình. Số này tự đếm lại mỗi ngày và ngay sau khi plugin lên bản mới.
- **Xem lại cam kết:** tên sản phẩm là một dòng hàng mà đang chọn cam kết của dòng khác thì trang báo đỏ, vì giấy kiểm định trong ảnh sẽ sai.

### Changed

- **Giấy kiểm định trong Bộ 9 Ảnh đi đúng dòng hàng.** Moissanite trắng và xanh: giấy và thẻ GRA, có sẵn trong hộp. Đá quý và ngọc trai: phiếu kiểm định DOJILAB, chỉ làm khi khách yêu cầu. Món bạc trơn: không nhắc.
- **Tấm bảo hành (tấm cuối bộ) vẽ lại.** Có hai ô đặt cạnh nhau, ghi rõ món này đi với giấy nào và giấy kia dành cho dòng nào, để khách không nhầm hai loại. Phiếu DOJILAB lấy từ ảnh thật, phần ghi riêng từng món đã che.
- **Tấm gói quà của đá quý và ngọc trai không còn thẻ GRA,** và có dòng nhắn shop trước khi đặt nếu cần phiếu kiểm định.
- Lời cam kết đặt sẵn của đá quý ở mọi mẫu: "Kiểm định GRA theo yêu cầu" thành "Kiểm định theo yêu cầu". Lời dặn AI viết bài cũng đổi theo.

### Ghi chú

- Ảnh đang đăng trên hai sàn không tự đổi. Các bài đã dùng Bộ 9 Ảnh nằm chờ ở Cập nhật mẫu. Kho R2 tự ghép lại tấm bảo hành và tấm gói quà ở lần cất sau.

## [0.40.1] – beta

### Fixed

- **Ảnh gói quà của Moissanite, đá quý và ngọc trai nay cũng xếp theo cách mới.** Ở bản 0.40.0 chỉ ảnh gói quà không có GRA được đổi, hai bản có GRA vẫn là hình cũ, thẻ bảo hành che hộp trang sức. Đã xuất lại cả hai: hai hộp trang sức lộ trọn, thẻ bảo hành nằm ở khoảng trống cạnh thẻ GRA.
- **Mã `#ID` trên ảnh không mất khi đổi thứ tự.** Trước đây bấm mũi tên hoặc bỏ chọn một ảnh thì mã trên mọi ảnh biến mất cho tới khi tải lại trang.

### Changed

- **Bộ ảnh bìa Sương Sớm: nhãn mang màu của viên đá.** Garnet viền và chữ đỏ, Citrine vàng, Topaz xanh nước, Amethyst tím, Moissanite xám bạc, Moissanite xanh màu lục, trên nền nhạt cùng tông. Màu lấy từ chính viên đá trong ảnh. Bố cục, tiêu đề và nền xanh sương giữ nguyên. Áp dụng cho banner ngang, banner vuông và banner tab Sản phẩm; ảnh bìa shop không có nhãn nên không đổi.
- Nhãn trên ảnh gốc gọn lại, không che món hàng: vị trí ở góc trái, mã `#ID` ở góc phải, "Có ảnh tách nền" nằm sát mép dưới.
- Có bài kiểm tra so từng ảnh gói quà với bản vẽ gốc. Sót một bản là không phát hành được.

### Ghi chú

- Sản phẩm đã dùng Bộ 9 Ảnh sẽ ghi "có ảnh mới hơn ảnh đang đăng". Ảnh trên hai sàn chỉ đổi khi có người bấm. Kho R2 tự ghép lại ảnh gói quà ở lần cất sau.

## [0.40.0] – beta

### Added

- **Shopee Sync → Ghép 2 sàn → tab Trang trí → Bổ sung ảnh.** Trang liệt kê từng sản phẩm còn thiếu ảnh nào cho Bộ 9 Ảnh, kèm tên tệp ghi sẵn theo SKU, ví dụ `OPL-RG-GAR-7_deo-that.jpg`. Tải danh sách cần chụp ra Excel. Đặt đúng tên, chọn hết ảnh một lượt, plugin cho xem ảnh nào vào sản phẩm nào rồi mới tải lên. Tên không khớp sản phẩm nào, ảnh quá nhỏ, hoặc ảnh giống ảnh của sản phẩm khác thì bị từ chối và nói rõ lý do.
- **Bộ 9 Ảnh tự đủ 9 tấm từ ảnh của chính sản phẩm.** Khi thiếu, plugin làm thêm góc nhìn lớn, cận cảnh thứ hai, hoặc tấm ghép món hàng với ảnh đeo thật, thay cho việc lấy lại ảnh khung cũ trên Shopee. Ô **Khi chưa đủ 9 ảnh** cho chọn lại cách cũ hoặc để trống.
- **Shopee Sync → Cài đặt → tab Kho ảnh R2.** Nối được nhiều kho, nhiều tài khoản Cloudflare. Ba cách chia ảnh mới: dùng kho chính, xoay vòng chia đều, hoặc theo từng đợt có ngày bắt đầu. Kho đầy thì tự sang kho kế tiếp. Có kiểm kê từng kho và chuyển ảnh giữa hai kho.
- **Cất thêm bản gốc** ảnh và video sản phẩm vào kho R2, để lỡ mất Thư viện thì vẫn còn. Đặt sẵn là tắt.
- **Tám bộ ảnh bìa gian hàng kiểu phẳng:** Sương Sớm, Than Chì, Men Sứ, Phấn Ngọc, Rêu Đậm, Vang Đỏ, Ô Màu, Trang Mục Lục. Một màu nền, chữ lớn, món hàng tách nền xếp thoáng, mỗi món một nhãn sửa được. Cùng năm bộ dựng cảnh là mười ba bộ, thẻ chọn hiện sẵn ảnh có chữ.
- Ảnh trong phần **Ảnh gốc: chọn, xếp thứ tự, canh giữa** có thêm mã `#ID`, trùng với mã ở phần **Cận cảnh**.

### Changed

- **Trang Cài đặt chia thành năm tab:** Kết nối Shopee, Đồng bộ và giới hạn, Kho ảnh R2, API cho bot, Cập nhật và dữ liệu. Phần nối kho R2 chuyển từ tab Trang trí sang đây.
- **Ảnh gói quà xếp lại.** Thẻ bảo hành nằm ở khoảng trống giữa hộp trang sức và hộp nhẫn, không che hai hộp trang sức. Thiệp cảm ơn dời sang bên, chữ trên túi Opalina lộ rõ. Cả cụm quà cách mép trái thêm một chút.

### Fixed

- **Hộp trang sức trong ảnh gói quà không còn bị thẻ bảo hành cắt ngang.** Bản vẽ có thêm bước tự kiểm tra các vật có đâm vào nhau không.

### Ghi chú

- Ảnh gói quà đổi hình, nên sản phẩm đã dùng Bộ 9 Ảnh sẽ ghi "có ảnh mới hơn ảnh đang đăng". Ảnh trên hai sàn chỉ đổi khi có người bấm.
- Kho R2 đang nối vẫn dùng tiếp, không phải nhập lại khóa. Plugin vẫn không có lệnh xóa tệp trong kho.

## [0.39.1] – beta

### Changed

- **Shopee Sync → Ghép 2 sàn → tab Trang trí → Đổi ảnh sản phẩm:** sản phẩm đang dùng đúng mẫu nhưng mẫu đã được vẽ đẹp hơn thì ghi rõ "Đang dùng … , có 3 ảnh mới hơn ảnh đang đăng". Bộ lọc đổi tên thành **Cần đổi ảnh** và **Đã đúng mẫu**, vì "Chưa dùng mẫu này" làm tưởng là chưa đổi bao giờ.

### Fixed

- **Một sản phẩm website có hai bài Shopee chỉ còn một dòng khi chọn "Chỉ website".** Trước đây hiện hai dòng, nút đổi tất cả đếm dư, và lần ghi thứ hai bị chặn lại nên báo lỗi dù ảnh đã đổi xong. Ghi vào cả hai sàn thì website cũng chỉ ghi một lần.
- **Theo dõi mẫu** đếm mỗi sản phẩm website một lần.

## [0.39.0] – beta

### Added

- **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh bìa gian hàng làm lại theo đúng khung của Shopee.** Mỗi bộ có bốn ảnh: banner ngang, banner vuông, ảnh bìa, banner tab Sản phẩm. Mỗi nút tải ra một tệp đúng cỡ và đủ nhẹ cho một chỗ trong Trang trí shop: 2000×1000, 1200×600, 2000×2000, 600×600, 1200×518, và 720×1108 dưới 300 KB.
- **Bảng "Shopee nhận ảnh thế nào"** ở cuối trang: cỡ ảnh, mức nặng nhất, số ảnh của từng chỗ, cùng các bước đưa lên cho bản máy tính và bản điện thoại.
- **Xem trước ảnh bìa như khách nhìn thấy**, trên điện thoại và trên máy tính, có ô tìm kiếm, tên shop và nút bấm nằm đè lên.

### Changed

- **Ảnh bìa gian hàng vẽ lại cả năm bộ.** Shopee đặt ô tìm kiếm, tên shop và hai nút lên ảnh, nên món hàng ở bản cũ bị che và chữ trắng khó đọc. Bản mới có nền sẫm hơn, món hàng nằm đúng khoảng trống còn lại.
- Banner dọc 1200×1500 bỏ, vì Shopee không có chỗ nào cho tỷ lệ này. Thay bằng banner vuông và banner tab Sản phẩm.
- Liên kết sang Trang trí shop mở đúng thẻ Trang chủ và thẻ Sản phẩm.

### Fixed

- **Vừa lên bản mới là AI xem lại ảnh ngay.** Trước đây phải chờ lượt quét của ngày hôm sau, trong lúc đó sản phẩm hiện thiếu ảnh cận cảnh. Nay kho R2 đợi AI xem xong rồi mới ghép, và nút đổi tất cả chừa lại sản phẩm AI chưa xem, có ghi rõ "Chờ AI xem ảnh".
- **Ảnh bảo hành và mẫu Vòng Ngọc: khung tròn không cắt mất góc của món hàng nữa.** Dây chuyền treo từ mép trên của vòng tròn, phần mặt dây nằm trọn bên trong.
- **Ảnh góc nhìn không cắt mất món hàng nằm lệch trong ảnh chụp.** Món nào sắp bị cắt thì khung tự dời để thấy trọn. Ảnh quản trị viên đã canh tay thì giữ nguyên.
- Ảnh cận cảnh ở phần xem trước nét hơn. Ảnh ghi lên hai sàn trước giờ vẫn nét.

### Ghi chú

- Kho R2 chỉ ghép lại ảnh bảo hành, mẫu Vòng Ngọc và những ảnh có món hàng được dời khung.
- Shopee chưa cho phần mềm ghi vào Trang trí shop, nên tải ảnh lên vẫn làm bằng tay.

## [0.38.0] – beta

### Added

- **Theo dõi mẫu**, phần mới ở **Shopee Sync → Ghép 2 sàn → tab Trang trí**. Chọn một mẫu cho Shopee và một mẫu cho website. Plugin quét mỗi ngày, và quét ngay sau khi có ảnh mới, rồi cho biết từng sản phẩm đang đúng mẫu, chưa theo mẫu, có ảnh mới, hay phải xem riêng và vì sao. Bấm một lần để xem trước rồi đổi các sản phẩm còn thiếu. Số sản phẩm còn thiếu hiện ở tên tab Trang trí, ở menu, và ở **Shopee Sync → Ghép 2 sàn → tab Tổng quan**.
- **Năm bộ ảnh bìa gian hàng làm sẵn**, theo dịp: Khoảnh Khắc Lụa, Ngọc Trai, Xuân Phú Quý, Ngày Của Nàng, Đêm Lễ Hội. Cảnh 3D có lụa, bệ đá, hoa và ngọc trai, món hàng là ảnh thật của Opalina. Mỗi bộ có ba cỡ: ngang 1920 × 960, dọc 1200 × 1500, ảnh bìa shop 1200 × 518. Lời trên ảnh sửa được. Nằm ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh bìa gian hàng**.
- **Giấy kiểm định và thẻ GRA trong ảnh gói quà và ảnh bảo hành**, tùy dòng hàng. Moissanite: có giấy và thẻ, ghi "trong mỗi hộp". Đá quý, ngọc trai: chỉ có thẻ, ghi "theo yêu cầu". Món khác: không nhắc GRA. Mã QR, địa chỉ web và số giấy trên thẻ mẫu đã làm mờ.

### Changed

- **Ảnh cận cảnh lấy trọn món hàng.** Trước đây ảnh lấy viên đá làm tâm, nên món hàng hay lệch sang một bên và đôi bông tai mất một chiếc. Nay AI khoanh cả món hàng rồi plugin mới phóng to: đôi bông tai luôn đủ hai chiếc, nằm giữa ảnh. Món không phóng to được mà không bị cắt thì bỏ ảnh cận cảnh. Sau khi cập nhật, AI xem lại mỗi ảnh một lần.
- **Ảnh gói quà:** hộp có nhẫn ngọc trai nhỏ lại 18%. Thiệp cảm ơn, thẻ bảo hành, giấy và thẻ GRA dựng nghiêng, tựa vào hộp quà, đọc được chữ.
- **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền:** mỗi con số có lời giải thích và việc cần làm. Thêm bảng cho biết khi có sản phẩm hoặc ảnh mới thì bước nào tự chạy, bước nào phải bấm.
- **Có ảnh mới là kho R2 được bổ sung ngay** sau khi ảnh xử lý xong, đủ các mẫu đã chọn. Trước đây phải chờ tới lượt chạy của ngày hôm sau.
- Đổi ảnh **chỉ trên website** không còn bị giữ lại vì những nghi vấn của bài Shopee, như SKU có thể ghép nhầm hay ảnh dọc 3:4.

### Ghi chú

- Plugin vẫn không tự ghi ảnh lên Shopee hay website theo lịch. Mỗi lần đổi đều do người quản trị xem trước rồi bấm.
- Kho R2 chỉ ghép lại ảnh cận cảnh, gói quà và bảo hành của mẫu Bộ 9 Ảnh.

## [0.37.0] – beta

### Changed

- **Ảnh gói quà vẽ lại.** Hộp nhung đang mở, bên trong là nhẫn ngọc trai thật của Opalina, chiếm nửa bên phải ảnh. Giỏ xách, túi đỏ, hộp gắn nơ, hai hộp nhung, thẻ bảo hành và thiệp cảm ơn dọn gọn sang trái. Ảnh có dòng nhỏ ghi rõ nhẫn trong hộp là ảnh minh họa cách gói.
- **Ảnh chụp trong hộp của chính món hàng thành một ảnh riêng**, đứng ngay sau ảnh gói quà khi còn chỗ. Trước đây ảnh đó bị thu nhỏ vào một góc của ảnh gói quà.
- **Bỏ mức 20 ảnh mỗi ngày khi tách nền bằng Canva.** Mức này do plugin tự đặt. Nay plugin tách liên tục, mỗi lượt cách nhau 10 giây, tới khi Canva báo hết lượt AI của tháng. Canva báo bận thì plugin chờ 5 phút rồi làm tiếp.
- Kho R2 chỉ ghép lại ảnh gói quà sau khi cập nhật. Các ảnh khác giữ nguyên.

### Fixed

- **Hết lượt AI của Canva không còn bị hiểu nhầm là Canva đang bận.** Plugin dừng tới hôm sau và ghi rõ lý do ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền**.
- **Imagify không nén thêm ảnh trang trí và ảnh tách nền nữa.** Ảnh lên website giữ đúng chất lượng lúc ghép. Ảnh khác của website vẫn được Imagify nén như cũ.
- **Shopee Sync → Ghép 2 sàn → tab Ảnh và bài đăng:** hàng Website hiện đủ ảnh. Trước đây hàng này thiếu các ảnh thiết kế như thông số, bảng size, bảo hành.

## [0.36.0] – beta

### Added

- **Mẫu thứ bảy: Bộ 9 Ảnh.** Mỗi ảnh một việc: ảnh bìa nền trắng, đeo thật, cận cảnh viên đá, nhiều góc, phối cùng bộ, thông số, bảng size hoặc độ dài dây, gói quà, bảo hành. Chất liệu, loại đá, kích thước và size lấy từ thuộc tính sản phẩm trên website. Thiếu ảnh hay thiếu số liệu nào thì bỏ ảnh đó, và trang nói rõ đang thiếu gì. Dùng cho cả Shopee và website.
- **Ảnh gói quà Opalina** dựng 3D theo bao bì thật: giỏ xách phẳng phiu, túi nhung, hộp theo từng loại món, thẻ bảo hành và thiệp cảm ơn.
- **AI xem ảnh.** AI cho biết ảnh nào là món hàng, người thật đang đeo, phối bộ hay chụp trong hộp, và viên đá nằm ở đâu. Người quản trị sửa lại được, và AI không ghi đè điều người quản trị đã chọn. Model không xem được ảnh thì plugin phát hiện và báo ngay.
- **Nối Canva Pro để tách nền.** Đánh dấu ảnh rồi bấm **Tách nền bằng Canva** ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền**. Kết quả nằm ở nhóm **Chờ duyệt**, có ảnh gốc bên cạnh. Chưa duyệt thì không mẫu nào dùng.
- **Tự xử lý ảnh mới, đặt sẵn là tắt.** Bật lên thì sản phẩm mới trên website được AI xem ảnh, rồi Canva tách nền ảnh chụp riêng món hàng, tối đa 20 ảnh mỗi ngày. Không ảnh nào tự lên Shopee hay website.

### Ghi chú

- Plugin chỉ xin Canva quyền đọc và ghi tệp tải lên, không xem được thiết kế nào. Chỉ ảnh sản phẩm và tên sản phẩm được gửi cho AI và Canva.
- Ảnh đã cất trong kho R2 của sáu mẫu cũ không phải ghép lại.

## [0.35.5] – beta

### Fixed

- **Một ảnh tách nền chỉ hiện một lần trong mỗi sản phẩm.** Hai tấm thiết kế làm từ cùng một ảnh chụp dùng chung một bản tách nền, nên bộ ảnh từng có hai tấm giống hệt nhau. Gặp ở Mặt Dây 3 Cánh Hoa Garnet và Dây Chuyền Đính Bướm.

## [0.35.4] – beta

### Fixed

- **Ảnh đã là một tấm thiết kế không còn bị lồng thêm khung.** Vài sản phẩm trên website có ảnh in sẵn chữ, giá khuyến mãi hoặc khung cũ. Các mẫu trang trí từng lồng khung mới ra ngoài, có khi lấy cả tấm đó làm ảnh đại diện. Nay ảnh như vậy để nguyên và đứng cuối; ảnh nào có bản tách nền thì mọi mẫu dùng bản tách nền.
- Mẫu Lụa Ngà chừa chỗ cho món hàng đã tách nền, không để logo và cột cam kết che mất.

### Added

- **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền** có nhóm **Ảnh có chữ hoặc khung sẵn**: đánh dấu và bỏ dấu ngay trên trang. Ảnh gốc trong Thư viện không bị sửa.

## [0.35.3] – beta

### Fixed

- **Ảnh trang trí ghép từ tệp gốc, nét hơn hẳn.** Trên website, phần lớn ảnh lớn đã mất ghi chép về tệp gốc, nên plugin phải ghép từ bản WordPress thu nhỏ và nén lại, có tấm chỉ còn 60 KB. Tệp gốc vẫn nằm cạnh bản đó: nay plugin tự tìm lại, chỉ nhận khi cùng tỷ lệ và không nhỏ hơn. Ảnh gửi lên Shopee cũng dùng tệp gốc.
- Ảnh trùng nhận ra được cả khi website mất ghi chép về tệp gốc.

### Ghi chú

- Ảnh trong kho R2 ghép từ bản đã nén sẽ được ghép lại. Bộ Nền Trắng Tách Nền dùng ảnh tách từ tệp gốc nên giữ nguyên, trừ ảnh giữ nguyên nền.
- Sản phẩm đã đổi ảnh trước bản này hiện lại là đổi được, vì nay có bản nét hơn. Plugin không tự đổi.

## [0.35.2] – beta

### Fixed

- **Nhận ra đủ ảnh tải lên nhiều lần.** Website nén mỗi lần tải lên một khác, nên 0.35.1 còn sót phần lớn ảnh trùng. Nay plugin so tệp gốc đã tải lên. Hai ảnh cùng tấm chụp nhưng khác chữ vẫn là hai ảnh.

## [0.35.1] – beta

Gom các chỗ thấy khi dùng thật 0.35.0, trước khi kho R2 ghép hết bộ ảnh.

### Changed

- **Ảnh trùng chỉ dùng một lần.** Nhiều sản phẩm có cùng một tấm ảnh tải lên hai, ba lần, nên bộ ảnh trang trí cũng lặp lại. Nay plugin nhận ra và chỉ bày một lần, bảng ghi rõ **ảnh trùng**. Tệp trong Thư viện và album đang hiện trên website giữ nguyên cho tới khi đổi mẫu; khôi phục vẫn trả lại đủ album cũ.

### Fixed

- Trang có việc chạy nền tự tải lại đúng lúc vừa bấm sang trang khác thì cú bấm bị hủy. Nay plugin chờ trang kia mở xong. Đang tải ảnh tách nền lên cũng không tự tải lại.
- **Kiểm tra và cất phần còn thiếu** và các nút chạy ngay khác: đã có lượt hẹn muộn hơn thì nay chạy luôn, không phải chờ tới năm phút.

## [0.35.0] – beta

Ảnh sản phẩm đã tách nền có chỗ cất riêng và mẫu riêng. Kho R2 có đủ bộ ảnh cho mọi sản phẩm.

### Added

- **Shopee Sync → Ghép 2 sàn → tab Trang trí → Ảnh tách nền**: tải ảnh đã tách nền lên kho R2, nhiều ảnh một lần. Trang chia ảnh sản phẩm thành bốn nhóm: chưa có, đã tách nền, giữ nguyên nền, nền đã trắng sẵn. Ảnh gốc trong Thư viện không bị sửa.
- **Mẫu thứ sáu: Nền Trắng Tách Nền.** Cùng cách bày với Nền Trắng nhưng dùng ảnh đã tách nền. Mẫu Nền Trắng giữ nguyên như cũ, còn cảnh chụp.
- Ảnh người mẫu, ảnh có chữ đánh dấu **Giữ nguyên nền** thì mẫu mới dùng thẳng ảnh gốc.
- **Chép vào Thư viện**: lấy ảnh tách nền từ kho ra dùng ở mọi nơi trên website, không khung, không chữ.
- **Đổi ảnh cho sản phẩm chưa có bài Shopee.** Chọn **Ghi vào: Chỉ website** thì bảng có mọi sản phẩm của website. Khôi phục được như thường.

### Changed

- **Kho R2 có đủ bộ ảnh cho mọi sản phẩm website.** Trước đây chỉ có sản phẩm đổi được hàng loạt; nay thêm sản phẩm thuộc loại Phải xem riêng và sản phẩm chưa có bài Shopee. Mỗi ảnh đều có bản khung mỏng, kể cả ảnh cuối. Ảnh đã cất giữ nguyên, plugin chỉ ghép thêm phần thiếu.
- Mở tab Trang trí thì plugin tự xem các ảnh mới, không phải mở tab Ảnh và bài đăng trước.

### Fixed

- Shopee có lúc trả bộ ảnh cũ ngay sau khi nhận bộ mới, làm plugin ghi nhầm ảnh nào là ảnh nào. Nay plugin chờ rồi đọc lại, tối đa ba phút; vẫn chưa đổi thì nhắc mở bài xem lại.
- Kho R2 hỏng giữa chừng thì lượt cất dừng rồi chạy lại sau, không đánh dấu ảnh là không ghép được.

### Ghi chú

- Muốn có sẵn mẫu mới trong kho: **Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho ảnh R2**, đánh dấu thêm Nền Trắng Tách Nền rồi bấm **Kiểm tra và cất phần còn thiếu**.
- Bốn mẫu đầu và mẫu Nền Trắng không đổi hình.

## [0.34.0] – beta

Mẫu trang trí thứ năm: Nền Trắng.

### Added

- **Mẫu Nền Trắng** ở **Shopee Sync → Ghép 2 sàn → tab Trang trí**: trang trắng, logo phía trên, món hàng to và rõ, tên và cam kết chữ đen ở dưới. Đủ năm loại ảnh như các mẫu khác: ảnh đại diện, ghép ba góc, ảnh chi tiết, ảnh bìa shop, banner.
- **Plugin tự nhận ra ảnh sản phẩm nền trắng** (ảnh chụp nền trắng hoặc PNG đã tách nền). Trong mẫu này ảnh đó được đặt làm ảnh đại diện, thấy trọn món hàng, nền liền với trang. Dây chuyền chạm mép trên thì mờ dần.
- Bảng ghi rõ sản phẩm nào chưa có ảnh nền trắng. Những sản phẩm đó vẫn dùng được mẫu này, chỉ là ảnh đại diện còn thấy cảnh chụp.

### Ghi chú

- Bốn mẫu cũ không đổi. Ảnh đã ghép và ảnh trong kho R2 giữ nguyên.
- Muốn có sẵn mẫu mới trong kho: **Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho ảnh R2**, đánh dấu thêm Nền Trắng rồi bấm **Ghép và cất vào kho**.

## [0.33.0] – beta

Ảnh trang trí nét nhất có thể, luôn dưới 2 MB khi lên Shopee.

### Changed

- **Ảnh có khung to và nét hơn:** 2000×2000 px thay cho 1500×1500. Khung của cả bốn mẫu được xuất lại ở cỡ này, không nén mất nét.
- **Lấy từ ảnh gốc đã tải lên website.** Trước đây lấy bản WordPress đã thu nhỏ và nén lại. Ảnh gốc không còn hoặc quá lớn so với bộ nhớ máy chủ thì dùng bản thu nhỏ như cũ.
- **Nén ít nhất mà vẫn dưới 2 MB.** Plugin thử từ mức nét nhất, chỉ hạ khi tệp vượt 2 MB. Máy chủ có ImageMagick thì giữ đủ độ màu, nên viền vàng mảnh và viên đá nhỏ không bị xỉn.
- Ảnh không khung gửi lên Shopee từ tab **Ảnh và bài đăng** và khi tạo sản phẩm mới cũng theo cách này.
- Ảnh có khung đặt trên website cùng cỡ nhưng nhẹ hơn, để trang mở nhanh.

### Fixed

- Ảnh chụp bằng điện thoại hoặc máy ảnh có dải màu rộng (Display P3, Adobe RGB) không còn bị nhạt màu sau khi ghép khung.

### Added

- **Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho ảnh R2** ghi dung lượng từng ảnh và ảnh nặng nhất trong kho.

### Ghi chú

- Sau khi cập nhật, plugin tự ghép lại cả kho R2 ở nền, không cần bấm gì. Bộ mới ghi đè bộ cũ.
- Shopee tự thu ảnh về 1024 px khi hiển thị nhưng giữ mức nén của tệp gửi lên, nên tệp gửi lên càng nét thì người mua thấy càng nét.
- Gói plugin nặng thêm khoảng 6 MB vì khung nét hơn.

## [0.32.0] – beta

Kho ảnh trên Cloudflare R2: bộ ảnh trang trí được ghép sẵn, cất ngoài website, lấy ra dùng khi cần. Ở **Shopee Sync → Ghép 2 sàn → tab Trang trí → Kho ảnh R2**.

### Added

- **Ghép sẵn cả bộ, cất vào kho riêng.** Chọn mẫu muốn có sẵn rồi bấm một lần. Plugin ghép từng ít ảnh ở nền, có nghỉ giữa các lượt để website vẫn nhanh. Mỗi ngày tự thêm sản phẩm mới và ảnh vừa đổi.
- **Đổi mẫu thì lấy ảnh từ kho.** Các nút đổi ảnh cho Shopee và website dùng như trước, máy chủ không phải ghép lại. Kho trục trặc hoặc thiếu tệp thì plugin tự ghép tại chỗ.
- **Xem kho:** mỗi sản phẩm, mỗi mẫu có bao nhiêu ảnh sẵn; mở từng bộ để xem, tải ảnh thẳng từ Cloudflare. Ảnh bìa và banner đã tải về cũng được cất vào kho.
- **Ảnh cũ chỉ có trên Shopee:** khi đổi mẫu, chọn giữ ở phía sau hay bỏ khỏi bài, để bài đăng không lẫn khung cũ với khung mới. Mặc định là giữ. Đã bỏ vẫn đưa về được.

### Ghi chú

- Khóa R2 dán trong trang quản trị, được mã hóa và không hiện lại. Plugin chỉ ghi và đọc trong đúng một kho, không xóa gì.
- Kho để riêng tư. Liên kết xem ảnh tự hết hạn sau một giờ.
- Chưa nối kho thì mọi thứ chạy như bản 0.31.0.
- Cơ sở dữ liệu lên phiên bản 13: thêm bảng ghi nhớ ảnh trong kho.

## [0.31.0] – beta

Trang trí ảnh sản phẩm và gian hàng theo mẫu của thương hiệu, ở **Shopee Sync → Ghép 2 sàn → tab Trang trí**.

### Added

- **Bốn mẫu có sẵn:** Vòng Ngọc (mẫu riêng của Opalina, quanh năm), Lụa Ngà (quanh năm, 8/3, 20/10), Đêm Ngọc (ngày đôi, Noel, năm mới), Xuân Son (Tết, Valentine). Mỗi mẫu có ảnh đại diện, ảnh chi tiết, ảnh ghép ba góc, ảnh bìa shop và banner, dùng logo chuẩn.
- **Xem trước cả danh sách rồi bấm một lần để đổi hết**, hoặc chỉ đổi các dòng đã đánh dấu. Ảnh lấy từ website, đưa lên đúng sản phẩm Shopee tương ứng; muốn thì đổi cả ảnh trên website.
- **Đổi mẫu lúc nào cũng được.** Ảnh gốc không bao giờ bị sửa, mẫu mới luôn ghép lại từ ảnh gốc. Có nút đưa về đúng bộ ảnh trước khi trang trí, và nút khôi phục từng lần đổi.
- **Chỉnh riêng từng sản phẩm:** chọn ảnh, thứ tự, kéo và phóng ảnh trong khung, đổi lời cam kết, tên ngắn. Bấm **Xem ảnh thật** để thấy đúng ảnh sẽ gửi.
- **Kho mẫu:** sửa lời cam kết theo dòng hàng, thêm khung PNG tự thiết kế cho các dịp khác, thấy mẫu nào hợp với tháng này và đang dùng cho bao nhiêu sản phẩm.
- **Ảnh bìa gian hàng:** tạo ảnh bìa 1200×518 và banner 1920×960 để tải lên trang Trang trí shop. Shopee chưa có API cho phần này.
- **Shopee Sync → Cài đặt → Giới hạn đăng bài:** khai báo loại shop (Mall hoặc thường), số ảnh và số ký tự mô tả tối đa. Đặt sẵn cho Mall: 9 ảnh, 5.000 ký tự. Tạo sản phẩm, đồng bộ và trang trí đều không gửi quá mức này; ngành hàng nào Shopee cho ít hơn thì lấy số của Shopee.

### Changed

- Lời cam kết và bài AI viết: Moissanite trắng và xanh lá có kèm kiểm định GRA; đá quý thiên nhiên kiểm định GRA theo yêu cầu.
- Tab **Ảnh và bài đăng** nhận ra ảnh plugin đã đóng khung là cùng một ảnh với ảnh gốc trên website, không báo khác nhau.

### Ghi chú

- Chỉ ghi khi người quản trị bấm nút sau khi xem trước. Không có lịch tự đổi ảnh.
- Mỗi bài đăng luôn còn ít nhất một ảnh thật không khung, theo quy định của Shopee.
- Cơ sở dữ liệu lên phiên bản 12: thêm bảng ghi nhớ ảnh đã đóng khung.

## [0.30.1] – beta

### Fixed

- **Nút khôi phục ảnh, bài không còn bị bấm nhầm hai lần.** Trước đây khôi phục xong nút vẫn mang tên cũ, bấm lần nữa thì bản đã đồng bộ quay trở lại. Nay khôi phục xong nút đổi thành **Hoàn tác lần khôi phục**, trang ghi rõ sản phẩm đang như trước lần đồng bộ nào và không cần bấm gì thêm.
- Bản so sánh đã khôi phục được ghi **Đã khôi phục** ở mọi danh sách, không còn ghi **Đã xong** như bản đã đồng bộ. Nhật ký cũng phân biệt khôi phục với hoàn tác.
- Hoàn tác lần khôi phục thì sản phẩm lại được tính là đã thống nhất, vì đó là bản đã duyệt.
- Nút có chữ dài ở cột **Việc cần làm** không còn bị giãn dòng.

### Added

- Trước khi bấm khôi phục hoặc hoàn tác, trang cho xem từng ảnh, mô tả, tên và video sẽ trở lại.

## [0.30.0] – beta

Tìm và mở đúng sản phẩm từ mọi tab của **Shopee Sync → Ghép 2 sàn**.

### Added

- **Mỗi sản phẩm hiện ID của cả hai sàn, kèm liên kết**, ở cả bốn tab danh sách, trang một bản nháp và trang ghép SKU:
  - **Shopee 55263313534** mở trang bán trên Shopee, **Sửa trên Shopee** mở đúng sản phẩm trong Kênh Người Bán.
  - **Website #1542** mở trang sản phẩm trên website (sản phẩm chưa đăng thì mở bản xem trước), **Sửa trên website** mở WooCommerce.
  - Bài Shopee bán nhiều sản phẩm website thì bấm **và N sản phẩm website khác** để thấy từng ID. Sản phẩm đang ẩn, còn là bản nháp hoặc đã xóa được ghi rõ.
- **Tab Shopee chấm bài có nút "Sửa trên Shopee"** ở từng dòng, mở thẳng sản phẩm trong Kênh Người Bán. Bấm các ô Xuất sắc, Đạt, Cần cải thiện, Vi phạm để lọc.
- **Tab Bản nháp và tab Shopee chấm bài có thanh lọc, ô tìm và chia trang** như hai tab kia. Bản nháp có thêm nút **Mở**.
- Ô tìm nhận ID gõ đúng như trang đang ghi: `1542`, `#1542`, `Website #1542`, `Shopee 55263313534`. Tìm ra cả các sản phẩm website ghép chung một bài Shopee.
- Sản phẩm **Có thể ghép nhầm** và **Chưa ghép đủ phân loại** có nút chính là **Xem và sửa SKU**, mở thẳng trang ghép.

### Changed

- Trong bảng, tên sản phẩm website không còn là liên kết; bấm **Sửa trên website** ngay dưới tên.

### Fixed

- **Mọi tab của Ghép 2 sàn mở ra luôn hiện 20 sản phẩm.** Trước đây số đã chọn một lần bị nhớ mãi cho tài khoản, kể cả khi chỉ mở một liên kết có sẵn số khác, còn tab Bản nháp thì không chia trang. Nay số khác chỉ giữ trong lúc đang lọc và lật trang ở tab đó.
- Sản phẩm có một ảnh đăng hai lần không còn bị báo **Khác thứ tự ảnh** khi hai bên giống nhau.
- Trang đang chờ việc chạy nền không tự tải lại khi đang gõ ô tìm.
- Xóa một bản nháp, bấm **Chấm lại ngay** hoặc quên đánh dấu dòng thì vẫn ở đúng tab, bộ lọc và trang đang xem. Trước đây bị đưa về đầu danh sách, có lúc sang tab khác.
- Nút lật trang (**« Trước**, **Sau »**) và trạng thái sản phẩm website (**bản nháp**, **chờ duyệt**…) luôn viết bằng tiếng Việt.

## [0.29.2] – beta

### Added

- **Cảnh báo "Có thể ghép nhầm"** khi bài Shopee và sản phẩm website mang cùng SKU nhưng không chung ảnh nào, ví dụ nhẫn Citrine ghép với nhẫn Amethyst. Các sản phẩm này đứng đầu bảng ở **Shopee Sync → Ghép 2 sàn → tab Ảnh và bài đăng** và không được đánh dấu ghi sẵn ảnh, bài, video.

### Fixed

- **Cập nhật từ 0.29.0 lên 0.29.1 trong cùng ngày thì mọi ảnh Shopee bị coi là không đọc được cho tới hôm sau**, nên bảng Ảnh và bài đăng báo hai bên khác hẳn nhau. Nay ảnh do phiên bản cũ ghi lại được xem lại ngay sau khi cập nhật.
- Ảnh không đọc được nay ghi rõ **không đọc được nên chưa so**, không còn bị hiểu là bên kia thiếu ảnh.
- Ảnh được chỉnh màu viên đá cho nổi trước khi đăng Shopee vẫn được nhận ra là cùng một ảnh.

Chạy thử trên 257 ảnh thật của shop: 64 cặp ảnh trùng trong từng sản phẩm được ghép đúng cả 64, không cặp nào nhầm loại đá. Sau khi cập nhật, plugin xem lại toàn bộ ảnh một lần ở nền, mất vài phút.

## [0.29.1] – beta

Sửa phần nhận diện ảnh của 0.29.0 sau khi chạy với ảnh thật của shop, và không để ảnh của loại đá này lọt vào sản phẩm khác.

Sau khi cập nhật, plugin xem lại toàn bộ ảnh một lần ở nền, mất vài phút. Bản so sánh soạn bằng 0.29.0 mà chưa ghi thì phải bấm **So lại từ đầu**; lần ghi cũ vẫn khôi phục được.

### Added

- **Chọn bộ ảnh làm chuẩn** ở trang so sánh: Dùng bộ ảnh Shopee, Dùng bộ ảnh website, hoặc Gộp cả hai, bỏ ảnh trùng. Đặt sẵn cho mọi sản phẩm ở **Shopee Sync → Ghép 2 sàn → tab Tiêu chuẩn và kiểm tra**, ô **Bộ ảnh chuẩn**; vẫn phải duyệt từng sản phẩm.
- **Nói trước mỗi bên mất gì:** thay mấy ảnh, bỏ mấy ảnh đang có. Đưa ảnh có khung vào website thì nhắc chuẩn ảnh của Google Mua sắm.

### Changed

- Chỉ đánh dấu ghi ảnh sẵn khi đã rõ bộ nào đúng. Hai bên khác khung hoặc khác hẳn nhau thì chờ người quản trị chọn.

### Fixed

- **Ảnh website được đóng khung, thêm logo và chữ trước khi đăng Shopee nay được nhận ra là cùng một ảnh.** Trước đây bị coi là ảnh khác, nên bộ ảnh chung chứa mỗi ảnh hai lần.
- **Hai viên đá khác màu chụp cùng hộp, cùng góc không còn bị coi là một ảnh.** Trước đây ảnh của một loại đá có thể bị bỏ vì tưởng là trùng.
- **Bài Shopee bán nhiều loại đá mà website mới ghép được một sản phẩm** không còn được đề xuất ghi hết ảnh, bài, video vào sản phẩm đó. Bảng ghi **Chưa ghép đủ phân loại** và chỉ chỗ ghép SKU.
- Đếm đủ số ảnh chỉ có trên website; trước đây chỉ đếm trong 9 ảnh đầu.
- Nút **So và đồng bộ** không còn bị ép mỗi chữ một dòng trên màn hình hẹp.

## [0.29.0] – beta

Ảnh, bài đăng và video của sản phẩm có ở cả hai sàn được so với nhau và làm cho giống nhau, theo cả hai chiều.

### Added

- **Tab "Ảnh và bài đăng"** ở **Shopee Sync → Ghép 2 sàn**. Mỗi dòng đặt bộ ảnh của Shopee và của website cạnh nhau, đúng thứ tự khách đang thấy, và nói rõ: thiếu ảnh nào ở bên nào, khác thứ tự, ảnh chưa đủ nét, mô tả giống bao nhiêu phần trăm, video có ở bên nào. Plugin nhận ra cùng một ảnh dù hai bên khác tên, khác cỡ hay có thêm viền.
- **Trang so sánh từng sản phẩm.** Chọn một bộ ảnh dùng chung, xếp thứ tự (theo website, theo Shopee, hoặc tự xếp), chọn bên có bài đúng, sửa tên, chọn video. Bấm **Đồng bộ các phần đã chọn** thì mới ghi. Bấm **Hai bên đã đúng, không ghi gì** thì sản phẩm hết bị nhắc cho tới khi một bên thay đổi.
- **Khôi phục như trước lần ghi này.** Ảnh, mô tả, tên cũ của cả hai bên được giữ lại (5 lần gần nhất). Riêng video cũ trên Shopee không lấy lại được, trang có báo trước.
- **Video hai chiều.** Video MP4 trong Thư viện gửi được lên Shopee; video trên Shopee tải được về website và hiện trong bộ ảnh sản phẩm của WoodMart. Kiểm trước theo chuẩn Shopee: MP4, 10–60 giây, tối đa 30 MB, cạnh dài tối đa 1280 px.
- Tab **Tiêu chuẩn và kiểm tra** có thêm dòng **Ảnh và bài hai sàn**; trang **Shopee Sync → Sản phẩm** có lối sang tab mới.

### Changed

- **Mọi ảnh gửi lên Shopee đều được chỉnh đúng chuẩn trước**, kể cả khi tạo sản phẩm mới: khung vuông (ảnh dài được thêm nền cùng màu, không bị cắt), cạnh tối đa 2000 px, dưới 2 MB, JPG hoặc PNG, đúng chiều chụp, không nền trong suốt. Ảnh đã đúng chuẩn thì gửi nguyên bản, không nén lại.
- Ảnh dưới 500 px không được gửi lên Shopee, ảnh dưới 1024 px thì nhắc. Một ảnh hỏng hoặc quá nhỏ không còn chặn cả sản phẩm: plugin bỏ ảnh đó và nói rõ.
- Ảnh tải từ Shopee về Thư viện chỉ tải một lần, lần sau dùng lại. Chữ thay thế của ảnh có số thứ tự.
- Sản phẩm đang bán trên Shopee nay sửa được ảnh, mô tả, tên, video, **chỉ khi người quản trị bấm đồng bộ từng sản phẩm**. Giá, phân loại, ảnh của phân loại vẫn không bao giờ bị sửa; plugin không tự ghi đè theo lịch.

### Fixed

- Ảnh chụp bằng điện thoại được gửi lên Shopee bằng bản đã xoay đúng chiều. Trước đây gửi tệp gốc nên ảnh dọc có thể nằm ngang.
- Ảnh khác tỷ lệ được thêm nền cho đúng khung. Trước đây để Shopee tự xử lý nên có thể bị cắt mất một phần sản phẩm.

## [0.28.0] – beta

AI nghiên cứu chính sách Shopee, tin tức và ngành trang sức đều đặn hơn, và tính lời khuyên theo quy định đang áp dụng.

### Added

- **Nghiên cứu nâng cao chạy được 1, 2 hoặc 3 lần mỗi tuần,** cả mức pro. Chọn ở **Shopee Sync → Cấu hình AI**, ô **Số lần nghiên cứu mỗi tuần**. Mỗi lần một chủ đề, thay phiên: chính sách Shopee và tin tức; đối thủ và khách mua; xu hướng và các dịp sắp tới. Hai lần cách nhau ít nhất 2 ngày (3 lần mỗi tuần) hoặc 3 ngày (2 lần), không bao giờ hai ngày liền. Trang tính sẵn mỗi tháng tốn bao nhiêu credit và báo khi các khóa không đủ. Mặc định vẫn 1 lần, không tốn thêm.
- **Khung "Chính sách Shopee và tin ảnh hưởng quảng cáo"** ở **Shopee Sync → Quảng cáo → tab Đề xuất**: tin mới có nguồn, và bảy quy định đã đối chiếu với trang chính thức của Shopee kèm ý nghĩa với shop hôm nay (cách tính tiền của GMV Max, mức ROAS mục tiêu cao nhất, khi nào được hoàn tiền, giá thầu ngày sale, thuế). Tìm kiếm hằng ngày có thêm hai câu về quy định quảng cáo và phí sàn.
- **Thuế trên tiền nạp quảng cáo.** Shopee cộng 8% thuế GTGT khi nạp (10% từ 01/01/2027 nếu không gia hạn) mà báo cáo quảng cáo không ghi. Shop không được khấu trừ thì mức hòa vốn cao thêm đúng bấy nhiêu. Mặc định plugin tự nhận qua việc Shopee có khấu trừ thuế trên đơn hay không; đổi được ở **Shopee Sync → Quảng cáo → tab Giá vốn**.

### Changed

- AI chỉ được nói về quy định, phí sàn dựa trên bảng đã đối chiếu, tin có nguồn hoặc báo cáo nghiên cứu; mức phí không có trong trang nào thì plugin bỏ.
- AI đọc tất cả báo cáo còn mới cùng lúc, nguồn đánh số chung một dãy.

### Fixed

- **Chiến dịch được khuyên dừng không còn kèm câu "Nên nâng ROAS mục tiêu lên …".** Hai lời này ngược nhau; nay câu sau ghi "Khi chạy lại phải đặt từ …".

## [0.27.6] – beta

Rà soát lại toàn bộ phần quảng cáo một lượt: đọc lại mọi quy tắc, chạy giả hàng trăm nghìn lượt xem với đủ kiểu shop và người bán, rồi sửa hết các chỗ nói ngược nhau.

### Added

- **Báo ngay khi ROAS mục tiêu thấp hơn mức hòa vốn.** Chạy đúng mục tiêu như vậy cũng lỗ. Tab Chiến dịch và tab Đề xuất báo đỏ kèm mức nên nâng lên, lịch việc có việc **Nâng ROAS mục tiêu** ở phần làm ngay, AI phải kèm đề xuất đổi ROAS. Việc này không phải chờ máy học xong và không bị giới hạn mỗi lần 20%.
- **Báo khi cài đặt đã đổi sau lần phân tích.** Đầu trang Đề xuất ghi chiến dịch nào đổi gì. Lời AI viết theo cài đặt cũ được thay bằng nhận định tính từ số hôm nay, kèm lý do. Đổi đúng như bản phân tích khuyên thì không báo; chỉ đổi ngân sách thì lời AI vẫn dùng được và có ghi chú.
- Khung **Đề xuất chưa làm được hôm nay** cho các đề xuất lúc phân tích thì đúng mà theo số hôm nay thì chưa nên. Đề xuất mà cài đặt đã đổi thì tự hết hạn.

### Changed

- **Mọi tab dùng chung một bộ quy tắc.** Trước đây tab Chiến dịch và tab Đề xuất tính riêng nên có lúc nói khác nhau. Nay tab Chiến dịch, trang của từng chiến dịch, tab Đề xuất, lịch việc và AI cùng dựa vào một kết luận.
- **Đổi ROAS mục tiêu liên tục vẫn là một đợt thử.** Trước đây mỗi lần đổi là mốc dừng khẩn đếm lại từ đầu nên không bao giờ tới mốc. Nay cả đợt được xét chung; bật tắt ngắn ngày cũng không làm đếm lại. Cài đặt mới chạy đủ 21 ngày thì chỉ xét bằng số của cài đặt mới.
- **Chỉ khuyên việc làm được.** Thêm ngân sách chỉ được khuyên khi lãi chắc chắn, đủ hàng, chưa chạm hạn mức, đã chạy đủ 14 ngày; thiếu điều nào thì trang ghi rõ. Chiến dịch đã dừng vì lỗ không bị khuyên bật lại cho tới khi có người sửa cài đặt.
- Thông báo "Mức hòa vốn đã đổi" kể thêm giá đang bán trong các lý do có thể.

### Fixed

- **Bước phân tích bị ngắt giữa chừng không còn treo "Đang phân tích" tới 40 phút.** Trang biết ngay, ghi đứt ở bước nào và cho bấm **Phân tích ngay** để làm tiếp; đang bật chạy tự động thì plugin tự làm tiếp.
- Hết hàng thì khuyên dừng, hôm sau lại khuyên bật lại dù vẫn hết hàng.
- Câu chữ khi chưa có đơn, chỉ có một đơn, hoặc đơn bị hủy hết.

## [0.27.5] – beta

Sửa các chỗ thấy khi kiểm tra bản 0.27.4 với số thật của shop.

### Changed

- **Món mới bán được ít mà giá đã đổi thì mức hòa vốn tính theo giá đang bán.** Áp dụng khi 90 ngày qua bán dưới 10 món và giá đang bán của đúng những phân loại đó lệch trên 20% so với giá lúc bán (phân loại đã xóa trên Shopee thì lấy trung bình các phân loại đang bán). Trước đây dây chuyền trơn chỉ bán được 2 sợi giá thấp nên bị ghi "chạy kiểu nào cũng lỗ", dù nay đang bán giá cao hơn nhiều. Trang và AI đều thấy cả hai giá.
- **Tab Shopee Sync → Quảng cáo → Chiến dịch: lời nhận định và việc AI đề xuất nằm một dòng riêng, rộng cả bảng, ngay dưới các con số của chiến dịch.** Trước đây hai lời này bị ép vào một cột hẹp nên mỗi chiến dịch dài gần hết màn hình.

### Fixed

- **Tab Đề xuất, danh sách "Chưa nên chạy": dòng "Số liệu" theo số hôm nay,** không giữ số lúc phân tích. Danh sách chiến dịch đã nghỉ cũng vậy.
- Món lúc phân tích được khuyên chạy mà theo số hôm nay thì không nên (hết hàng, có đơn cũng lỗ) được chuyển sang danh sách "Chưa nên chạy" kèm lý do, lịch việc không còn nhắc mở chiến dịch. Ngược lại, món lúc phân tích không chạy được mà nay được thì trang nhắc bấm **Phân tích ngay**.

## [0.27.4] – beta

Sửa các chỗ thấy khi kiểm tra bản 0.27.3 với số thật của shop.

### Changed

- **Chiến dịch lỗ được chạy lại không còn được bảo "để yên 7 ngày" khi cài đặt vẫn y như cũ.** Trước đây nghỉ hơn một tuần thì plugin coi như chưa có số và ghi "Đang học". Nay kết quả 90 ngày trước vẫn được dùng: tab **Shopee Sync → Quảng cáo → Chiến dịch** ghi "Đang lỗ" hoặc "Đốt tiền" kèm số tiền đã tiêu, và ở tab Đề xuất AI chỉ được chọn "Dừng" hoặc "Sửa". Chỉ đổi ngân sách thì vẫn là cài đặt cũ.
- **Chạy lại với ROAS mục tiêu, cách đặt giá hoặc sản phẩm mới thì được chạy thử,** nhưng cả hai tab nói rõ cài đặt cũ đã lỗ bao nhiêu, không thêm tiền, tới mốc dừng khẩn thì dừng.
- Chiến dịch AI bảo giữ hoặc chờ lúc phân tích mà số hôm nay chỉ còn cho dừng thì **Lịch việc theo ngày** có việc **Dừng** kèm lý do.
- Mọi đơn quảng cáo của món đều bị hủy thì "Chỗ yếu nhất" luôn là đơn bị hủy.

### Fixed

- **"Chỗ yếu nhất: Ít người thấy" không còn hiện cho chiến dịch vừa chạy lại.** Tuần trước chiến dịch đang nghỉ nên không tiêu tiền, không phải vì ít người thấy. Tỷ lệ dùng ngân sách của tuần có đổi ngân sách nay tính theo ngân sách của từng ngày.
- **Mốc xét lại không còn trừ đơn hủy hai lần.** Mức hòa vốn đã gồm phần đơn bị hủy; AI so mức đó với "ROAS sau khi bỏ đơn hủy" thì bị bắt sửa, vẫn sai thì plugin viết lại mốc theo ROAS Shopee ghi.
- **Dây trơn mắc xích, chấm bi chưa có SKU trên Shopee được nhận ra theo tên kiểu dây và chiều dài,** nên có giá vốn. Phân loại nào vẫn không nhận ra thì trang nói rõ cần đặt SKU trên Shopee, không phải điền thêm giá vốn.

## [0.27.3] – beta

Sửa các chỗ thấy khi kiểm tra bản 0.27.2 với số thật của shop.

### Added

- **Báo chiến dịch được mở hoặc chạy lại sau lần phân tích.** Đầu tab **Shopee Sync → Quảng cáo → Đề xuất** gọi tên từng chiến dịch, ngân sách mỗi ngày, trạng thái lúc phân tích và kết luận theo số hôm nay. Dòng của chiến dịch đó hiện kết luận plugin tính từ số hôm nay, không hiện lời AI viết lúc chiến dịch còn nghỉ; phải dừng thì **Lịch việc theo ngày** có việc **Dừng**.
- Món đã có chiến dịch từ sau lần phân tích thì phiếu cài đặt ghi "đừng mở thêm" kèm lối tới chiến dịch đó, và lịch việc không còn nhắc mở chiến dịch mới.
- Tab Chiến dịch, trang chi tiết chiến dịch và tab Sản phẩm ghi màu đỏ số đơn quảng cáo đều bị hủy, ngay dưới số đơn.

### Changed

- **Đơn quảng cáo đều bị hủy không còn được tính là có đơn.** Shopee vẫn đếm đơn đã hủy trong đơn, doanh số và ROAS. Nay khi mọi đơn của chính món đó trong kỳ đều bị hủy, plugin bỏ chừng ấy đơn và doanh số ra khỏi nhận định, lãi sau quảng cáo, ROAS dự kiến và mốc dừng khẩn, và ghi rõ Shopee báo bao nhiêu. Còn giữ được dù một đơn thì vẫn tính như cũ, vì mức hòa vốn đã gồm tỷ lệ hủy. Đơn mua món khác không bị bỏ.
- Đề xuất loại khác hoặc ghi chú đang chờ duyệt không còn làm mất việc **Dừng** trong lịch; chỉ đề xuất tạm dừng mới thay được.

### Fixed

- **Món đã nhập giá vốn mà 90 ngày qua chưa bán được không còn bị ghi là chưa có giá vốn.** Giá vốn được so theo giá đang bán trên Shopee, có ghi chú; bán được đơn đầu tiên thì theo giá bán thực tế như các món khác.
- Mốc dừng khẩn và số ngày từ lần đổi gần nhất đếm lại khi mở lại chiến dịch đã kết thúc hoặc đã đóng, không chỉ khi bật lại chiến dịch tạm dừng.
- Cùng một chiến dịch không còn hiện hai mức hòa vốn lệch nhau vài phần trăm (4,10 và 4,16).

## [0.27.2] – beta

Sửa các chỗ thấy khi kiểm tra bản 0.27.1 với số thật của shop.

### Added

- **Mốc dừng khẩn cho từng chiến dịch**, ở **Shopee Sync → Quảng cáo → tab Đề xuất**, bảng **Đánh giá từng chiến dịch**. Trước đây chiến dịch lỗ vừa đổi cài đặt có thể được ghi "Chờ số" tới 21 ngày mà không có mốc nào ở giữa. Nay chiến dịch đang chạy hoặc chờ chạy mà chưa chứng minh có lãi đều có một số tiền: tiêu tới đó từ sau đơn gần nhất mà không có thêm đơn nào thì tạm dừng, không đợi ngày xem lại. Mốc bằng 3 lần tiền quảng cáo tối đa cho một đơn, tính lại theo số liệu mỗi khi mở trang.
- Đã tới mốc thì dòng đó chuyển đỏ và lên đầu bảng, **Lịch việc theo ngày** có việc **Dừng khẩn**, AI chỉ còn được chọn "Dừng", và plugin loại đề xuất tăng ngân sách. Plugin vẫn không tự dừng chiến dịch.
- **Nhắc phân tích lại khi mức hòa vốn đổi.** Giá vốn, tiền đóng gói, phí sàn hay tỷ lệ hủy đổi sau lần phân tích làm mức hòa vốn lệch từ 5% thì đầu tab Đề xuất gọi tên từng món, mức cũ và mức mới.

### Changed

- **"Gợi ý" ở phần chọn sản phẩm chủ lực là các món bán chạy nhất 90 ngày qua**, còn hàng và bán có lãi. Trước đây xếp theo điểm nên chạy quảng cáo, nên món bán chạy nhất bị bỏ qua khi quảng cáo của nó đang lỗ.
- Bảng Đánh giá từng chiến dịch, các dòng nhãn **Quy tắc** và phiếu cài đặt của món nên chạy luôn theo số của lúc mở trang, không theo số lúc phân tích. Nhận định của AI không còn hợp với số hôm nay, hoặc ROAS mục tiêu trong phiếu nay thấp hơn mức an toàn, thì có ghi chú.
- Món bán ra đã lỗ kể cả không quảng cáo thì không còn được "Chờ số".

### Fixed

- Chiến dịch đã kết thúc không còn ghi ngày xem lại.
- Mốc ngày 7 không khuyên hạ ROAS mục tiêu khi mức đang đặt đã là thấp nhất để không lỗ; GMV Max tự động không có ROAS mục tiêu thì chỉ khuyên xem ảnh bìa, giá và từ khóa.
- Lý do hủy "Others / change of mind" được dịch ra tiếng Việt.
- ROAS trong lịch sử đổi cài đặt ghi kiểu Việt Nam (7,50), không còn "7.00".
- Giá thấp nhất, cao nhất của món tương tự ở dòng căn cứ có đơn vị ₫.

## [0.27.1] – beta

Sửa cách tính mức hòa vốn và các lỗi thấy khi chạy bản 0.27.0 với số thật của shop.

### Fixed

- **Mức hòa vốn tính theo tỷ lệ đơn hủy của từng món.** Trước đây món nào cũng tính theo tỷ lệ hủy chung của cả shop, nên món ít bị hủy bị báo mức hòa vốn quá cao và có thể bị gọi là lỗ oan. Nay món có từ 10 đơn trong 90 ngày dùng tỷ lệ của chính nó, ít đơn hơn thì trộn với tỷ lệ của shop. Phần doanh số quảng cáo là món khác vẫn tính theo mức trung bình của shop, nên mức hòa vốn và tiền lãi luôn khớp nhau. Áp dụng cho mọi tab của **Shopee Sync → Quảng cáo**, cho AI và Hermes.
- **Món quảng cáo đã chứng minh là lỗ không còn đứng đầu bảng "Điểm nên chạy".** Đủ số liệu để kết luận là lỗ (đã cộng cả sai số do ít đơn) thì điểm không quá 30, dù món đó bán chạy, nhiều đánh giá hay được Shopee khuyên chạy.
- Quảng cáo của một món đã đạt ROAS cao hơn mức Shopee gợi ý thì plugin không dùng mức gợi ý đó để chê món nữa.
- **Ngày xem lại không còn quá sớm.** Chiến dịch chưa chạy, mới chạy hoặc vừa đổi cài đặt thì hẹn từ ngày thứ 21, khi có đủ 14 ngày Shopee đã chốt số. AI hẹn sớm hơn thì phải sửa; vẫn sai thì plugin dời ngày và ghi rõ.
- **Chưa tính được lãi thì nói rõ vì sao:** gọi đúng tên ô giá vốn còn trống và khung chứa ô đó, hoặc phân loại nào không nhận ra từ SKU và tên. Trước đây gộp chung một câu nên AI khuyên đi tìm lỗi đồng bộ.
- Các dòng căn cứ ở tab Đề xuất không còn khóa kỹ thuật và chữ tiếng Anh. Lý do hủy đơn của Shopee được dịch ra tiếng Việt ở tab Đề xuất, tab Đơn hủy và thư soạn sẵn.
- AI không ghép số bán 365 ngày của từng phân loại với số 90 ngày nữa.

### Added

- **Shopee Sync → Quảng cáo → tab Giá vốn** có danh sách **Nên điền trước**: các ô còn trống của hàng đã bán trên Shopee, ô ảnh hưởng nhiều doanh số nhất đứng đầu. Món chỉ bán trên Shopee, website không có, cũng có ô để điền.
- Bản phân tích viết theo cách tính cũ được nhắc ở đầu tab Đề xuất, để bấm **Phân tích ngay** lấy bản mới.

## [0.27.0] – beta

Viết lại **Shopee Sync → Quảng cáo → tab Đề xuất**: plugin tự tính số đo và kết luận trước, AI phân tích theo từng bước, plugin đối chiếu lại và bắt AI sửa chỗ sai.

### Added

- **Sản phẩm chủ lực.** Chọn từ 1 tới 8 món shop muốn dồn sức. AI tra giá thị trường của các món này trước, rồi trả lời từng món: đáng đẩy chưa, làm gì, mốc sau 30 ngày. Chưa chọn thì AI đề xuất.
- **Đo lường từng chiến dịch.** Mỗi chiến dịch đang chạy, chờ chạy hay tạm dừng có bảng số: ROAS với mức hòa vốn, tiền quảng cáo mỗi đơn với mức tối đa được phép, tỷ lệ bấm và tỷ lệ mua so với cả shop, phần ngân sách đã dùng, tỷ lệ hủy của món đó. Ghi rõ số liệu đã đủ để kết luận chưa, còn thiếu gì.
- **Phiếu cài đặt cho món nên chạy.** Loại chiến dịch, cách đặt giá thầu, ngân sách, ROAS mục tiêu, ngày chạy, việc phải làm trước, khách mục tiêu, từ khóa, ảnh bìa; mốc phải đạt ở ngày 3, 7, 14 và khi nào dừng; các bước mở bằng tay trong Kênh Người Bán.
- **Lịch việc theo ngày.** Việc làm ngay, việc chuẩn bị trong tuần, ngày bắt đầu, ngày xem lại, ngày chấm kết quả của mọi chiến dịch gộp vào một bảng.
- **Khách mục tiêu và cách tiếp cận.** Từng nhóm khách: mua gì, lo gì, tiếp cận bằng cách nào, món nào hợp.
- **Thị trường và đối thủ.** Bảng giá món tương tự cạnh giá của shop, có đường dẫn nguồn; mục **Chưa tìm thấy trên web** ghi điều chưa tra được.
- **Từ khóa người mua tìm trên Shopee** (lượt tìm mỗi tháng, giá thầu gợi ý) của các món đang xét, lấy từ API của Shopee.
- Nghiên cứu nâng cao (Tavily) có thêm câu hỏi về khách mua trang sức: ai mua, vì sao, lo gì.
- Khi đang phân tích, thanh trên cùng ghi đang ở bước mấy trên bốn.

### Changed

- **AI phân tích bốn bước thay vì một lần hỏi:** (1) đọc kết quả tìm web và báo cáo Tavily, rút ra ý có nguồn; (2) đánh giá từng chiến dịch, tìm gốc rễ; (3) chọn món, khách, cài đặt, kế hoạch; (4) sửa những chỗ plugin thấy sai. Bước nào hỏng thì lần sau làm tiếp từ bước đó.
- **Plugin tính trước, AI không tự tính.** Kết luận lãi, lỗ, chưa đủ số của từng chiến dịch do plugin tính từ số của Shopee; AI chỉ được chọn trong những hướng hợp với kết luận đó.
- **Chặn số bịa.** Căn cứ phải trỏ tới số có thật; mốc ROAS, ngân sách, ngày phải khớp dữ liệu; giá thị trường phải có trong trang đã đọc; nguồn phải là trang công cụ tìm đã trả về. Sai thì AI phải sửa; sửa rồi vẫn sai thì plugin bỏ hoặc thay bằng số của plugin và ghi rõ trên trang.
- Chiến dịch AI bỏ sót được plugin kết luận từ số liệu, gắn nhãn **Quy tắc**.
- Ngân sách đề xuất không dưới 100.000 ₫ mỗi ngày (mức thấp nhất của Shopee từ 05/01/2026). ROAS mục tiêu gợi ý bằng hòa vốn chia 0,8, vì GMV Max thường chỉ đạt 80–120% mục tiêu.
- Hermes nộp bài qua cùng bộ kiểm tra; công cụ `submit_analysis` nhận thêm các phần mới và trả về danh sách chỗ chưa khớp số liệu.

## [0.26.0] – beta

Tải bảng giá sản phẩm Shopee ra Excel, và ghi phiên bản plugin ở đầu mọi trang.

### Added

- **Nút Xuất bảng giá** ở **Shopee Sync → Tổng quan** và **Shopee Sync → Sản phẩm**. Tải file Excel gồm mọi sản phẩm đang có trên Shopee (kể cả đang ẩn), không theo bộ lọc của bảng. Sản phẩm đã xóa không có trong file.
  - **Cơ bản** (mặc định): SKU, tên, phân loại, giá gốc, giá đang bán, % giảm, tồn kho, trạng thái, ID, liên kết trang bán.
  - **Nâng cao** (đánh dấu vào ô cạnh nút): thêm trang **Sản phẩm** (ngành hàng, thương hiệu, giá sỉ, đã bán, lượt xem, lượt thích, đánh giá, chất lượng bài đăng, mã vạch, cân nặng, kích thước, đặt trước, vận chuyển, thuộc tính, mô tả, ảnh, video, ngày tạo và sửa) và trang **Phân loại** (tồn từng loại, đã bán, mã vạch, cân nặng riêng). Số đã bán tính theo khoảng ngày đang chọn trên trang.
  - File không có giá vốn và không có thông tin người mua. Ai xem được báo cáo thì tải được; mỗi lần tải ghi vào nhật ký.
- **Phiên bản plugin** hiện cạnh tiêu đề ở mọi trang của menu Shopee Sync.

## [0.25.0] – beta

Sửa giao diện tab Đề xuất, thêm ID và liên kết sang Kênh Người Bán Shopee.

### Fixed

- **Shopee Sync → Quảng cáo → tab Đề xuất:** dòng chữ cuối trang của WordPress ("Thank you for creating with WordPress", số phiên bản) nằm đè lên giữa nội dung. Nguyên nhân là khung "Phân tích chi tiết" mở bằng thẻ `<details>` nhưng đóng bằng `</div>`, làm khung trang của WordPress kết thúc sớm. Bài thử trên WordPress thật nay kiểm mọi trang của plugin phải đóng mở thẻ HTML cân bằng.

### Added

- **Kế hoạch cho từng chiến dịch:** dưới tên mỗi chiến dịch có **ID** của chiến dịch trên Shopee, bấm vào mở đúng chiến dịch đó trong Kênh Người Bán. Tên chiến dịch vẫn mở trang chi tiết trên website.
- **Nên chạy quảng cáo sản phẩm nào:** dưới tên mỗi sản phẩm có **ID** sản phẩm trên Shopee (mở sản phẩm trong Kênh Người Bán) và liên kết **Trang bán trên Shopee**.
- **Cột Nhận định dễ đọc hơn:** chữ **AI** thành nhãn màu tím, **Quy tắc** thành nhãn xám, mỗi nhận định một dòng. Dưới bảng có chú thích cách đọc và nghĩa từng nhãn (Thêm tiền, Giữ, Sửa, Chờ số, Dừng, Để nghỉ); rê chuột lên nhãn cũng hiện nghĩa. Tab Chiến dịch dùng cùng nhãn AI màu tím.

## [0.24.0] – beta

Tab Đề xuất của quảng cáo nói rõ làm gì với từng chiến dịch, nên chạy món nào; lấy phiếu gửi hàng của đơn Shopee về website.

### Added

- **Shopee Sync → Quảng cáo → tab Đề xuất: Kế hoạch cho từng chiến dịch.** Bảng đầu trang, mỗi chiến dịch đang chạy, đã lên lịch hay tạm dừng một dòng: nhận định của AI (Thêm tiền, Giữ, Sửa, Chờ số, Dừng, Để nghỉ) cạnh nhận định theo quy tắc của plugin, việc cần làm cụ thể, bài học, ngày xem lại và mốc quyết định. Chiến dịch đã nghỉ gom vào một mục gập "vì sao không chạy lại".
- **Nên chạy quảng cáo sản phẩm nào.** Bảng các món nên chạy, nên sửa trang rồi chạy, nên chờ dịp hay không nên chạy: lý do và căn cứ bằng số, ngân sách mỗi ngày, ROAS mục tiêu, khoảng ngày, việc phải làm trước khi chạy, khi nào dừng.
- **Phân tích đa chiều.** Mỗi góc (quảng cáo, bán tự nhiên, trang bán, giá và đối thủ, đánh giá, hủy đơn, thời điểm, tồn kho) ghi: thấy gì, bài học, làm gì, căn cứ.
- **Shopee Sync → Quảng cáo → tab Đơn hủy (mới).** Bảng đơn hủy 90 ngày, đơn nghi đặt để phá và thư soạn sẵn gửi Shopee chuyển từ tab Đề xuất sang đây.
- **Shopee Sync → Quảng cáo → tab Chiến dịch:** cột Nhận định có thêm việc AI đề nghị cho chiến dịch đó và ngày xem lại.
- **Phiếu gửi hàng (PDF) của đơn Shopee, lưu 30 ngày.** Bật ở Shopee Sync → Cài đặt → "Phiếu in đơn hàng". Cứ 30 phút plugin lấy phiếu của các đơn đã bấm "Chuẩn bị hàng" trên Shopee (chờ lấy hàng, đã xử lý, giao lại, đang giao) trong 30 ngày gần nhất. Tải ở Shopee Sync → Đơn hàng, cột **Phiếu in**. Phiếu có tên, số điện thoại, địa chỉ người nhận nên được mã hóa khi lưu, chỉ người được xem thông tin người mua mới thấy cột và tải được, mỗi lần tải ghi vào nhật ký, phiếu tự xóa sau 30 ngày (kể cả khi đã tắt). Việc này chỉ in lại phiếu Shopee đã có, không đổi trạng thái đơn hay vận chuyển. Shopee không có API xuất hóa đơn VAT cho đơn ở Việt Nam: hóa đơn điện tử vẫn xuất bằng phần mềm hóa đơn của shop.

### Changed

- Tab Đề xuất xếp lại: kết luận, kế hoạch từng chiến dịch, món nên chạy, việc cần làm, phân tích đa chiều. Phân tích chi tiết, điểm theo quy tắc và nguồn tra cứu thị trường gập lại, bấm mới mở.
- Lời dặn AI và khuôn câu trả lời (kể cả cho Hermes agent) có thêm kế hoạch từng chiến dịch, món nên chạy và các góc phân tích. Báo cáo cũ vẫn đọc được; bấm **Phân tích ngay** để có báo cáo theo cách mới.

## [0.23.0] – beta

Lấy dữ liệu mới nhất từ Shopee ngay tại trang đang xem, không phải vào trang Đồng bộ.

### Added

- **Thanh "Dữ liệu từ Shopee" ở đầu các trang.** Thanh ghi dữ liệu của trang được cập nhật lúc nào (kèm "12 phút trước"), tình trạng như ở trang Đồng bộ (Bình thường, Chậm, Lỗi, Đang tắt…), và nút **Cập nhật ngay** để lấy số mới nhất từ Shopee rồi quay lại đúng trang, tab và bộ lọc đang xem. Mỗi trang lấy đúng phần dữ liệu của nó:

  | Trang | Dữ liệu được cập nhật |
  |---|---|
  | Shopee Sync → Tổng quan | Đơn hàng, tiền Shopee thanh toán, trả hàng, sản phẩm |
  | Shopee Sync → Báo cáo | Đơn hàng, tiền Shopee thanh toán |
  | Shopee Sync → Đơn hàng | Đơn hàng |
  | Shopee Sync → Sản phẩm | Sản phẩm, giá, tồn kho Shopee |
  | Shopee Sync → Ghép 2 sàn | Danh sách sản phẩm Shopee (quét toàn bộ) |
  | Shopee Sync → Tồn kho | Tồn kho Woo → Shopee |
  | Shopee Sync → Quảng cáo (mọi tab trừ Thiết lập) | Quảng cáo |
  | Shopee Sync → Tài chính | Đơn hàng, rồi tiền Shopee thanh toán |
  | Shopee Sync → Trả hàng | Trả hàng, hoàn tiền và chi tiết trả hàng |

  Nút chạy ngay trong lúc chờ, tối đa khoảng 20 giây; phần chưa xong tự chạy tiếp ở nền và thông báo nói rõ phần nào đã xong. Khi bấm, nút đổi thành "Đang cập nhật…" và không bấm lại được. Chỉ quản trị viên thấy nút; người chỉ xem báo cáo vẫn thấy giờ cập nhật. Dữ liệu đang tắt (tồn kho, quảng cáo) thì thanh ghi "Đang tắt" và chỉ chỗ bật, không có nút.

### Changed

- Trang Ghép 2 sàn: nút "Cập nhật danh sách từ Shopee" ở cuối bảng chuyển lên thanh đầu trang.
- Trang Tổng quan và trang Quảng cáo: dòng "cập nhật lần cuối" / "Số liệu lấy lúc" thay bằng thanh mới.

## [0.22.1] – beta

Đề xuất quảng cáo dễ thấy hơn, dùng được nhiều khóa Tavily xoay vòng, và sửa các lỗi thấy trên shop thật sau khi lên 0.22.0.

### Added

- **Nhiều khóa Tavily, tự xoay khóa.** Ở Shopee Sync → Cấu hình AI → Nghiên cứu nâng cao, dán được nhiều khóa một lần (cách nhau bằng dấu phẩy hoặc dấu cách), tối đa 10 khóa. Bảng khóa ghi 4 ký tự cuối của từng khóa, credit đã dùng và còn lại, khóa nào đang dùng, khóa nào vừa bị Tavily từ chối, và nút **Xóa** từng khóa. Chọn một trong hai cách dùng:
  - **Dùng một khóa tới khi gần hết credit rồi mới đổi** (mặc định): trước mỗi lần nghiên cứu, plugin đọc credit còn lại của các khóa; khóa đang dùng còn ít hơn một lần nghiên cứu thì chuyển sang khóa còn đủ.
  - **Xoay vòng**: mỗi lần nghiên cứu dùng khóa kế tiếp, để credit các khóa giảm đều.

  Cách nào cũng vậy, khóa nào Tavily từ chối (hết credit, gọi quá dày, khóa sai) thì plugin chuyển ngay sang khóa kế tiếp trong cùng lần đó và ghi vào nhật ký. Credit chỉ cộng dồn khi các khóa thuộc các tài khoản Tavily khác nhau. Trong wp-config.php, `OPL_SHOPEE_TAVILY_KEY` nhận nhiều khóa cách nhau bằng dấu phẩy.

### Changed

- **Đề xuất quảng cáo nổi bật hơn.** Ở Shopee Sync → Quảng cáo → Đề xuất, ngay dưới phần tóm tắt của AI có khung **Đề xuất chờ quyết định** kèm số lượng: mỗi dòng là việc cần làm, chiến dịch hay sản phẩm nào, thay đổi gì (ví dụ ngân sách 200.000 ₫ → 160.000 ₫) và độ tin cậy; bấm vào là tới thẻ chi tiết. Các thẻ đề xuất đặt ngay sau khung này, trước phần **Phân tích chi tiết**. Mỗi thẻ ghi thứ tự (Đề xuất 1/5), viền màu theo loại việc, tên chiến dịch hoặc sản phẩm, phần **Vì sao**, **Các bước**, **Căn cứ**, **Rủi ro** tách rõ, và nút quay lại danh sách.
- Mức **pro** được ghi rõ là tốn nhiều credit (một báo cáo có thể hơn 200 credit); thanh Phân tích ngay nhắc đổi sang mini khi đang dùng pro.

### Fixed

- **Credit Tavily hiện 0/1.000 dù vừa tốn 224 credit.** Tavily trả hai số, của tài khoản và của khóa, và số của tài khoản có lúc chưa cộng kịp. Giờ lấy số lớn hơn, ghi giờ Tavily báo, nói rõ khi số có thể chưa cộng báo cáo vừa xong, và đọc lại số credit khi phân tích nếu số cũ hơn 12 giờ.
- **Số nguồn [n] trong báo cáo Tavily không khớp danh sách nguồn.** Bản trước chỉ giữ 20 nguồn đầu, nên báo cáo dẫn [22] thì không có nguồn 22. Giờ giữ đúng các nguồn báo cáo dẫn ra (tối đa 40), với đúng số của nó; danh sách nguồn trên trang đánh số theo số đó.
- Căn cứ về giá món tương tự trên web ghi bằng lời: "Thị trường · Sản phẩm "…" · giá món tương tự trên web · giá ở giữa: 125.000 ₫" thay cho "Thị trường · prices · median: 125000".
- AI không còn coi là số lệch khi số cả đời của chiến dịch lớn hơn số 7 và 28 ngày: hai kỳ này tính tới hết hôm qua, còn cả đời có cả số đang chạy của hôm nay.
- Bấm Enter trong một ô ở Cấu hình AI giờ chỉ lưu, không còn trúng nút xóa khóa.

## [0.22.0] – beta

Biết rõ AI đang đọc web từ đâu, thêm mức nghiên cứu sâu bằng Tavily Research, và sửa các lỗi thấy trên shop thật sau khi lên 0.21.0.

### Added

- **Thanh "Phân tích ngay" cho biết nguồn web.** Ở Shopee Sync → Quảng cáo → Đề xuất, ngay dưới nút có hai dòng. **Tìm kiếm web qua 9Router**: công cụ đang chọn, công cụ nào 9Router đang có, lần tìm gần nhất được mấy câu, lỗi gì; chưa bật hoặc chọn công cụ mà 9Router chưa có thì nói rõ và chỉ chỗ bật. **Nghiên cứu nâng cao (Tavily Research)**: đang tắt thì khuyên bật mức mini; đang bật thì báo cáo gần nhất ngày nào, bao nhiêu nguồn và credit, báo cáo mới từ ngày nào, Tavily còn bao nhiêu credit.
- **Plugin tự dò công cụ web của 9Router** (`/v1/models/web`): chỉ những công cụ đã có kết nối, kể cả combo. Ô **Tra cứu thị trường** ở Shopee Sync → Cấu hình AI gợi ý đúng các tên đó và báo khi tên đã chọn không có trong 9Router.
- **Nghiên cứu nâng cao bằng Tavily Research.** Ô mới ở Shopee Sync → Cấu hình AI: Tắt, mini (nên dùng) hoặc pro, cùng ô khóa Tavily. Mỗi tuần một lần, trước khi AI phân tích, plugin gửi Tavily một câu hỏi về giá đối thủ của các món đang chạy quảng cáo, xu hướng năm nay và năm sau, các dịp sắp tới. Tavily tự tìm, đọc nhiều trang và viết báo cáo có nguồn; AI đọc báo cáo cùng hồ sơ và chỉ được dẫn những nguồn có trong đó. Báo cáo hiện ở tab Đề xuất, dưới phần Thị trường trang sức. 9Router chưa có phần nghiên cứu nên plugin gọi thẳng api.tavily.com. Khóa được mã hóa khi lưu, hoặc khai báo `OPL_SHOPEE_TAVILY_KEY` trong wp-config.php, và chỉ được gửi tới api.tavily.com. Câu hỏi chỉ có tên sản phẩm, dòng hàng, giá đang bán và các dịp; không có tên shop, đơn hàng hay người mua.
- **Lưu và kiểm tra** ở Cấu hình AI giờ dò công cụ web của 9Router, thử một câu tìm qua công cụ đã chọn (tốn nhiều nhất 1 credit), và kiểm khóa Tavily cùng số credit đã dùng. Không thử nghiên cứu vì mỗi lần tốn vài credit trở lên.

### Fixed

- **Tavily qua 9Router từ chối mọi câu tìm.** Bản 0.21.0 gửi tên nước là `VN`, trong khi Tavily chỉ nhận tên viết thường (`vietnam`). Giờ chỉ gửi tên nước cho Tavily, đúng cách Tavily nhận; công cụ khác không gửi. Đọc thêm được nội dung trang khi 9Router trả kèm.
- **Điểm "nên chạy" tin cả đơn quảng cáo chưa bao giờ thành hàng bán.** Shopee tính cho quảng cáo mọi đơn đặt trong vài ngày sau lượt bấm, kể cả đơn mua món khác trong shop và đơn bị hủy sau đó. Một món quảng cáo báo 6 đơn, ROAS 9,87, mà cả năm chưa bán được món nào vẫn được 65 điểm. Giờ số đơn, ROAS và tỷ lệ mua của quảng cáo được thu lại theo số món chính món đó bán được (không tính đơn hủy), và bảng ghi rõ "Shopee báo N đơn nhưng cả năm món này chỉ bán được M món". AI cũng được dặn so số đơn quảng cáo với số bán cả năm.
- Số của kỳ như 90, 180, 365 ngày trong bài AI viết không còn bị gắn là "số không có trong dữ liệu".
- Căn cứ của đề xuất ghi tên dễ đọc thay cho tên khóa (`attributes` → số thuộc tính, `day` → ngày), và ngày, tháng viết dd/mm/yyyy, mm/yyyy thay cho 2026-11-23, 2026-11.

## [0.21.0] – beta

Đọc kỹ hơn trước khi đề xuất: cả đời từng chiến dịch, trang bán, giá món tương tự trên web; tìm tài khoản đặt đơn để phá; trang Quảng cáo dễ đọc hơn.

### Added

- **AI tìm gốc rễ, không chỉ đọc số hiện tại.** AI nhận cả đời từng chiến dịch: ngày mở, 4 tuần đầu so với 4 tuần gần nhất, tuần tốt nhất và tệ nhất, ngày sale so với ngày thường, từng giai đoạn giữa hai lần đổi ngân sách hay ROAS. Bản phân tích ở Quảng cáo → Đề xuất có thêm các phần **Gốc rễ của vấn đề**, **Từng chiến dịch, từ lúc mở tới nay**, **Trang bán và đối thủ**, **Thị trường trang sức** (năm nay, năm sau). Mỗi dịp sắp tới có ngày bắt đầu, ngày kết thúc, món nào, ngân sách mỗi ngày và độ tin cậy. Mỗi đề xuất có các bước làm và độ tin cậy.
- **Tra cứu thị trường qua 9Router.** Ô mới **Tra cứu thị trường** ở Cấu hình AI (tavily, exa, tinyfish, searxng hoặc tên combo; để trống là tắt). Trước khi AI phân tích, plugin tìm trên web giá các món tương tự, xu hướng trang sức năm nay và năm sau, các dịp sale và tặng quà sắp tới. Câu tìm chỉ có tên sản phẩm của shop và từ khóa thị trường. Mỗi ngày tìm một lần, tối đa 11 câu. Nguồn AI dẫn được kiểm: chỉ giữ trang mà công cụ tìm thật sự trả về.
- **Trang bán trên Shopee** của từng sản phẩm được chấm: độ dài tên, số ảnh, có video, độ dài mô tả, số thuộc tính. AI nhận chỗ còn thiếu và đoạn đầu mô tả.
- **Nghi đặt đơn để phá.** Quảng cáo → Đề xuất có bảng các tài khoản chỉ đặt rồi hủy, chưa nhận đơn nào, với mức nghi ngờ Cao, Vừa, Thấp theo dấu hiệu: hủy liên tục, đặt dồn vài đơn trong 20 phút, tên tài khoản gần giống nhau, đơn COD lớn gấp đôi đơn thường. Kèm **thư soạn sẵn gửi Shopee** và nút chép thư. Thư chỉ có tài khoản mức Cao và Vừa. AI chỉ nhận tổng số, không nhận tên hay mã đơn.
- Nút **A−, A, A+** ở góc mỗi trang của plugin để đổi cỡ chữ; mặc định to hơn trước. Trình duyệt nhớ cỡ đã chọn.
- **Phân tích ngay** chạy nền: trang tự chờ, có đồng hồ, xong thì tự hiện kết quả, không phải tải lại.
- **Số việc mới cạnh menu** Shopee Sync: đơn mới, trả hàng mới, nhật ký đồng bộ mới từ lần xem trước, đề xuất quảng cáo chờ duyệt, bản nháp chờ xem, và các cảnh báo.
- Thông báo của plugin có nút **Xem** mở đúng trang. Phân tích AI xong luôn có thông báo, kể cả khi không có đề xuất mới.

### Changed

- **Điểm "nên chạy quảng cáo" dựa trên kết quả thật.** Bản trước cộng điểm theo số bán, đánh giá, tồn kho nên một món đang lỗ quảng cáo vẫn được 65 điểm. Giờ điểm trừ mạnh khi quảng cáo của chính món đó lỗ (ROAS dưới hòa vốn, hoặc tiêu từ 200.000 ₫ mà không ra đơn), cộng khi có lãi; so tỷ lệ mua với cả shop; trừ khi trang bán còn thiếu. Chưa có giá vốn thì so với mức hòa vốn của shop khi giá vốn bằng 0. Bảng ghi từng lý do cộng trừ điểm và **độ tin cậy** của điểm.
- Tiền viết có dấu chấm ngăn nghìn, số lẻ có dấu phẩy, ở mọi trang của plugin, dù ngôn ngữ của tài khoản là gì. Ngày trong bài AI viết đổi thành dd/mm/yyyy; mã chiến dịch, mã sản phẩm đổi thành tên; tên khóa kỹ thuật đổi thành chữ.
- Dòng "AI của plugin · model · ngày giờ" in đậm.
- Lời dặn AI phân tích quảng cáo viết lại theo các phần mới. Ai đã sửa lời dặn này thì trang Cấu hình AI báo có bản mới của plugin.
- Câu trả lời của AI được dài tới 16.000 token và chờ thêm 3 phút.

## [0.20.3] – beta

Kiểm tra trên shop thật sau khi lên 0.20.2.

### Fixed

- **Số "Shopee trả về" trong cảnh báo đỏ ở Quảng cáo → Tổng quan thấp hơn thực tế.** Bản trước lấy doanh số cả shop, tính theo tiền người mua trả (đã trừ voucher Shopee), nhân với tỷ lệ Shopee trả tính trên giá bán (chưa trừ voucher). Hai số khác gốc nên ra khoảng 58%, trong khi ở các đơn bình thường shop nhận khoảng 80% tiền người mua trả. Giờ tỷ lệ lấy từ chính tiền người mua trả của các đơn Shopee đã quyết toán, đã tính cả phí sàn lẫn hàng bị trả, và cảnh báo ghi rõ tỷ lệ đó. ROAS hòa vốn không đổi, vì doanh số quảng cáo của Shopee tính trên giá bán.
- **Số tài khoản đặt rồi hủy ở Tổng quan và ở Đề xuất không khớp nhau.** Tổng quan tính 90 ngày, bỏ 14 ngày gần nhất, còn bảng mã đơn tính 90 ngày đến hôm nay, mà không nơi nào ghi ngày. Giờ Tổng quan ghi rõ từ ngày nào đến ngày nào và vì sao bỏ 14 ngày gần nhất. Bảng mã đơn bắt đầu từ cùng ngày đó và tính đến hôm nay, nên mọi tài khoản ở Tổng quan đều có mã đơn trong bảng.
- Lời dặn AI nói rõ tỷ lệ Shopee trả tính trên giá bán, không được nhân với doanh số cả shop.

## [0.20.2] – beta

Kiểm tra trên shop thật sau khi lên 0.20.1.

### Fixed

- **Tỷ lệ hủy bị một nhóm tài khoản làm lệch.** Shop thật có vài tài khoản tên gần giống nhau đặt ít nhất 21 đơn giao khi nhận hàng, mỗi đơn 4 đến 13 triệu, rồi hủy hết với lý do "Need to Modify Order", nhiều đơn cách nhau vài phút, đúng các ngày sale. Riêng nhóm này gần 150 triệu, chiếm phần lớn số "79% tiền đơn đặt bị hủy". Tháng 11 và 12 các đơn này lớn hơn cả doanh số quảng cáo cả tháng, nên phần lớn không đến từ quảng cáo. Giờ tài khoản nào hủy từ 3 đơn trở lên và chưa có đơn nào không hủy thì không tính vào tỷ lệ hủy và ROAS hòa vốn. Tổng quan báo riêng số tài khoản, số đơn, số tiền.
- Tỷ lệ "Đã tiêu … % doanh số cả shop" chỉ so trong những ngày có số quảng cáo, không so tiền quảng cáo 6 tháng với doanh số cả shop 12 tháng.
- Một tin push báo "shop hủy ủy quyền" không còn tự dừng đồng bộ. Plugin ghi nhật ký; nếu shop hủy thật, lần gọi Shopee tới bị từ chối và trang Cài đặt báo lỗi kết nối như trước.

### Added

- Tab **Đề xuất** có bảng **tài khoản đặt rồi hủy liên tục**: số đơn, giá trị, từ ngày đến ngày và mã đơn, để gửi Shopee. Tên tài khoản chỉ hiện với người có quyền xem người mua.
- Tổng quan báo đỏ khi **tiền quảng cáo nhiều hơn tiền Shopee trả về cho cả shop** trong cùng những ngày. Phép so này không cần biết đơn nào nhờ quảng cáo: khi đó quảng cáo lỗ dù tính cách nào.
- AI và Hermes nhận tổng của nhóm tài khoản này (số tài khoản, số đơn, số tiền), không nhận tên hay mã đơn.

## [0.20.1] – beta

Kiểm tra trên shop thật sau khi lên 0.20.0.

### Fixed

- **Đơn hủy tính theo tiền.** Shopee tính doanh số và ROAS quảng cáo trên cả đơn sau đó bị hủy. Shop thật có 57% số đơn bị hủy trong 90 ngày, và đơn hủy là đơn to nên 82% tiền đơn đặt bị hủy. Plugin trước đây tính phần giữ lại theo số đơn (43%), nên ROAS hòa vốn và lãi sau quảng cáo bị tính lạc quan hơn thật. Giờ tính theo tiền.
- **Tin push của Shopee bị bỏ qua.** Shopee ký push bằng một khóa riêng, Push Partner Key, không phải Partner Key. Cài đặt có thêm ô nhập khóa này. Không nhập thì vẫn như trước: plugin lấy dữ liệu theo chu kỳ.

### Added

- Chưa có giá vốn vẫn biết **lỗ chắc chắn**: ROAS dưới mức hòa vốn khi giá vốn bằng 0 (tính từ đơn hủy và phí sàn thật) thì nhận định "Đang lỗ". Cột ROAS ghi "hòa vốn ≥ …".
- Tổng quan báo phần tiền đơn đặt bị hủy khi quá 20%. Tab Đề xuất có bảng **đơn bị hủy trong 90 ngày**: ai hủy, lý do, giá trị. AI và Hermes cũng nhận bảng này.
- Khuyến mãi loại "Deep Discount" có tên tiếng Việt; loại chưa rõ do ai tổ chức thì ghi "Chưa rõ".

### Changed

- Tab Chiến dịch ẩn các chiến dịch đã kết thúc hoặc đã đóng mà không tiêu đồng nào trong khoảng đang xem, có nút hiện lại.

## [0.20.0] – beta

AI và Hermes agent đọc toàn bộ số liệu quảng cáo rồi đề xuất; người quản trị duyệt; plugin ghi lên Dịch vụ Hiển thị Shopee và đọc lại để đối chiếu. Mặc định vẫn chỉ đọc.

### Added

- Tab **Quảng cáo → Đề xuất**: bản phân tích, chiến lược 30 ngày, và từng đề xuất với bảng thông số cũ → mới, lý do, căn cứ, rủi ro. Căn cứ là con số plugin tự tra trong dữ liệu, không phải số AI viết ra.
- **AI phân tích** qua kết nối ở trang Cấu hình AI: bấm "Phân tích ngay", hoặc mỗi sáng một lần khi bật. Lời dặn riêng về đặc thù trang sức của Opalina, sửa được ở trang Cấu hình AI.
- **Hermes agent** nối qua MCP (`/wp-json/opalina-shopee/v1/agent/mcp`) bằng khóa riêng: đọc toàn bộ hồ sơ, từng ngày, từng giờ, từng sản phẩm, rồi nộp đề xuất vào cùng chỗ. Không sửa được quảng cáo, không đọc được đơn hàng hay người mua.
- **Duyệt và áp dụng lên Shopee**: tạm dừng, chạy lại, đổi ngân sách, đổi ROAS mục tiêu, mở chiến dịch mới cho một sản phẩm. Mặc định tắt; chỉ bật được khi đã đặt trần chi mỗi ngày và ngân sách cao nhất mỗi chiến dịch. Trước khi ghi plugin đọc lại chiến dịch, đã bị ai chỉnh thì không ghi đè; ghi xong đọc lại để đối chiếu; có nút trả về số cũ. Không có đường nào để xóa hay dừng hẳn chiến dịch.
- Quy tắc an toàn cho mọi đề xuất, do mã giữ: mỗi lần đổi tối đa 20%, không chỉnh chiến dịch đang trong 7 ngày học, không đặt ROAS dưới hòa vốn, không tăng tiền cho chiến dịch đang lỗ, không vượt hạn mức.
- Tab **Sự kiện**: khuyến mãi đang chạy và sắp tới của từng sản phẩm (chiến dịch, Flash Sale của Shopee; Flash Sale, giảm giá, mã giảm giá của shop), bảng so trong và ngoài chương trình của Shopee để biết có cần chạy quảng cáo không, lịch dịp tặng quà và ngày sale của sàn.
- Tab **Từng tháng**: quảng cáo cạnh doanh số cả shop trong 24 tháng, và **nhập báo cáo CSV** tải từ Kênh Marketing cho thời gian trước 6 tháng mà API không cho lấy.
- Bảng **Sản phẩm nên chạy**: chấm điểm theo quy tắc cố định, kèm ROAS và ngân sách Shopee gợi ý cho từng sản phẩm.
- Sau 7 ngày, mỗi đề xuất đã làm được so kết quả trước và sau; lần phân tích kế tiếp đọc lại các kết quả này.

### Changed

- CSDL phiên bản 9: thêm bảng `ads_periods`, `ads_promos`, `ads_reports`, `ads_advice`.

### Fixed

- Xóa plugin kèm dữ liệu thì xóa cả các bảng quảng cáo (trước đây còn sót từ 0.18.0).

## [0.19.1] – beta, phát hành cùng 0.20.0

Lần chạy đầu trên shop thật: Shopee giới hạn số lần hỏi dữ liệu quảng cáo chặt hơn tài liệu nói, nên đồng bộ dừng giữa chừng.

### Fixed

- Lỗi `ads_rate_limit_shop_api`: plugin không nhận ra đây là giới hạn số lần hỏi (tài liệu ghi tên khác) nên mỗi giờ lại làm từ đầu rồi dừng ở cùng một chỗ. Số dư, lần lấy gần nhất, GMV Max và lịch sử 6 tháng vì vậy không bao giờ xong. Giờ các câu hỏi cách nhau ít nhất 1 giây; bị giới hạn thì giữ phần đã lấy, chờ 1 phút rồi đi tiếp, bị nữa thì chờ lâu gấp đôi, tối đa 30 phút. Trang Thiết lập ghi lúc sẽ lấy tiếp.

### Added

- Ảnh sản phẩm ở danh sách chiến dịch, trang từng chiến dịch và tab Sản phẩm. Chiến dịch nhiều sản phẩm hiện ảnh món đầu và số món còn lại.
- Khoảng ngày 3, 6, 12, 24 tháng ở trang Quảng cáo, vẫn chọn được ngày tùy ý.

### Changed

- Trang Quảng cáo mặc định xem **12 tháng** gần nhất. Biểu đồ gộp theo tuần khi xem quá 100 ngày, theo tháng khi xem quá 1 năm, và nói rõ số liệu có từ ngày nào.

## [0.19.0] – beta

Giai đoạn 2 của `docs/PLAN-QUANG-CAO.md`: biết chiến dịch nào lãi, chiến dịch nào lỗ. Vẫn chỉ đọc.

### Added

- Tab **Quảng cáo → Giá vốn**: khung nhập theo nhóm hàng dựng từ sản phẩm đang bán trên website, mỗi dòng một kiểu và cỡ, mỗi cột một loại đá. Nhận số tiền hoặc phần trăm; ô trống lấy phần trăm chung của khung. Combo tự cộng mặt và dây, một chiếc bông tai tính nửa đôi, mọi size nhẫn như nhau.
- **Kiểm tra lại từng sản phẩm**: giá bán, giá vốn, cách tính, sản phẩm nào còn thiếu.
- **ROAS hòa vốn** của từng sản phẩm, từ giá vốn, tiền Shopee thực trả và tỷ lệ hủy đơn thật của shop.
- **Lãi sau quảng cáo** ở Tổng quan, Chiến dịch, Sản phẩm.
- **Nhận định** cho từng chiến dịch (Đang học, Đốt tiền, Đang lỗ, Gần hòa vốn, Có lãi…) kèm lý do và việc nên làm, theo quy tắc cố định và chỉ trên ngày đã chốt số.

### Security

- Giá vốn, lãi lỗ và nhận định chỉ người quản trị xem được.

### Tests

- `CostTest` với 33 sản phẩm thật của website: mọi phân loại đều nhận ra kiểu, đá, cỡ.

## [0.18.0] – beta

Quảng cáo Shopee, giai đoạn 1 của `docs/PLAN-QUANG-CAO.md`. Chỉ đọc, mặc định tắt.

### Added

- Menu **Quảng cáo**: Tổng quan (đã tiêu, doanh số, ROAS, tiền mỗi đơn, số dư còn mấy ngày, biểu đồ theo ngày và theo giờ), Chiến dịch (chi tiết, từ khóa, lịch sử thay đổi), Sản phẩm (kể cả từng sản phẩm trong GMV Max toàn shop), Thiết lập.
- Đồng bộ mỗi giờ số dư, chiến dịch, hiệu quả từng ngày và từng giờ; lấy lại 6 tháng lịch sử khi bật lần đầu. 8 ngày gần nhất được đọc lại mỗi lượt vì Shopee còn cộng đơn trong 7 ngày sau khi khách bấm.
- Ghi lại mọi thay đổi của chiến dịch: ngân sách, ROAS mục tiêu, trạng thái, từ khóa, sản phẩm.
- **Hạn mức chi** mỗi ngày và mỗi tháng, nhắc khi vượt; nhắc khi số dư không đủ 2 ngày; nhắc khi shop đang bật công tắc có thể tiêu vượt ngân sách.
- Thiếu quyền quảng cáo thì tự tắt và báo cách xử lý, không báo lỗi mỗi giờ.

### Changed

- Nút Kiểm tra quyền quảng cáo chuyển từ trang Đồng bộ sang Quảng cáo → Thiết lập.
- Cấu trúc CSDL phiên bản 8 (thêm 5 bảng `ads_*`).
- Kế hoạch quảng cáo ghi quyết định của chủ shop: hai chế độ **Tôi duyệt** và **AI tự chỉnh trong hạn mức**, cùng các khóa an toàn.

### Tests

- `AdsSyncTest` với Shopee giả lập từ chối đúng như Shopee thật (quá 1 tháng, trùng ngày, quá 6 tháng); `tests/smoke/catalog.php` chạy trọn trang Quảng cáo.

## [0.17.0] – beta

### Added

- **Cấu hình AI: nút Test model** ngay sau ô Model. Thử đúng các giá trị đang điền mà chưa cần lưu, báo từng mục: kết nối, model thật sự trả lời, context, mức suy luận cổng có nhận không, đủ dài cho một bài sản phẩm không, số token.
- **Chọn context**, mặc định theo model (đọc từ 9Router), hoặc 32K đến 1M token.
- **Chọn mức suy luận**: Tự động (mặc định), Thấp, Vừa, Cao, Rất cao, Tối đa. Plugin tự chừa thêm độ dài và thời gian chờ theo mức đã chọn. Cổng không nhận thì hỏi lại không kèm mức suy luận thay vì hỏng bài.
- **Ghép 2 sàn → Shopee chấm bài**: điểm chất lượng từng bài do Shopee chấm, việc còn thiếu, bài vi phạm hoặc bị hạ hiển thị.
- Đưa sản phẩm lên Shopee: điền thuộc tính còn trống theo **gợi ý của Shopee**; dùng lại **bảng size** của sản phẩm cùng ngành; báo trước khi ngành bắt buộc bảng size.
- **Đồng bộ → Quảng cáo Shopee**: kiểm tra app có đọc được số liệu quảng cáo không. Chỉ đọc.
- Tài liệu: `docs/API-SHOPEE.md` (đối chiếu 473 API) và `docs/PLAN-QUANG-CAO.md` (kế hoạch quản lý quảng cáo).

### Changed

- Bài dài hoặc suy luận cao được nhận từng mảnh, vì 9Router ngắt khi model im lặng quá 60 giây. Lỗi 502 cũng được hỏi lại theo cách này.

### Fixed

- Quy định mã vạch của ngành hàng được đọc sai chỗ, nên sản phẩm mới ở ngành đòi khai "không có mã vạch" có thể bị Shopee từ chối.
- Câu trả lời của AI bị đứt giữa chừng không còn bị coi là bài hoàn chỉnh.

### Tests

- `AiBudgetTest`, `ShopeeAdviceTest`, và `tests/smoke/catalog.php` (Test model qua admin-ajax, chấm bài, quyền quảng cáo).

## [0.16.0] – beta

### Added

- **Sửa lời dặn cho AI ngay trên trang Cấu hình AI**: bốn lời dặn (Quy tắc chung, Kéo về Woo, Đưa lên Shopee, AI rà soát), lưu là dùng ngay. Bản gốc của plugin luôn được giữ, bấm **Về mặc định** để lấy lại; bản gốc có cải tiến ở phiên bản sau thì trang báo cho biết. Phần bắt buộc (cấu trúc câu trả lời, giới hạn Shopee) hiện riêng và không sửa được, nên sửa lời dặn không làm hỏng chức năng.
- **AI đề xuất SKU** khi kéo sản phẩm về Woo, theo cách đặt SKU của website (`OPL-loại-đá-cỡ-phân loại`). AI nhận bảng SKU đang có để không đặt trùng. SKU Shopee đang đúng kiểu thì giữ; chỗ trống, trùng hoặc sai kiểu thì điền đề xuất. Mọi SKU đều chờ duyệt trong bản nháp.
- Bài AI viết được soát câu sáo ("không chỉ… mà còn…", "món quà ý nghĩa", "nguồn năng lượng"…) và nhắc trong bản nháp.
- Sản phẩm mới trên Woo tự có liên kết tới danh mục và hashtag ở cuối bài, như các bài khác của website.
- Trang **Tồn kho** và **Sản phẩm** chọn được 10, 20 hoặc 30 dòng mỗi trang, mặc định 20.

### Changed

- Viết lại toàn bộ lời dặn gốc theo nội dung opalina.vn: đủ ba dòng hàng (ngọc trai biển, đá quý thiên nhiên, Moissanite) trên nền bạc S925; giọng người bán am hiểu; danh sách câu không được dùng; kiến thức chất liệu đã kiểm chứng; chuẩn SEO; bố cục bài của website.
- Đoạn Cam kết và Hướng dẫn bảo quản đứng trước phần Câu hỏi thường gặp; phần Phong thủy nằm trong khung riêng như các bài khác.
- Không có AI thì SKU phân loại còn trống cũng theo cách đặt của website: "Size 8" là `S8`, "Mặt dây" là `M`.
- Trang **Đơn hàng**: cột Mã đơn rộng hơn và nằm trọn một dòng, cột SL hẹp lại, nhãn trạng thái dài không đè sang cột bên.
- Trang **Tài chính**: "Tổng hợp theo khoản" chia bốn nhóm xếp cột thay vì một bảng giãn hết màn hình.

### Tests

- `CatalogSkuTest` với sản phẩm thật của website, `AiTest` (lời dặn đã sửa đúng là lời dặn được gửi), `tests/smoke/catalog.php` (lưu, về mặc định, bố cục bài, các trang danh sách).

## [0.15.2] – beta

Sửa theo dữ liệu thật của gian hàng: một bài Shopee thường gồm nhiều sản phẩm Woo, và nhiều phân loại đang trùng SKU.

### Added

- Mọi thứ có AI tham gia đều có **biểu tượng và màu riêng**: nút "AI rà soát", "Nhờ AI rà soát các dòng đã chọn", "Viết lại bằng AI".
- Ô **Nhờ AI viết bài** đưa lên đầu bảng, nói rõ khi nào "Kéo về Woo" và "Đưa lên Shopee" có gọi AI. Bản nháp ghi bài do AI viết (kèm tên model) hay ghép theo mẫu.
- Trang **Cấu hình AI** cho xem nút nào dùng AI, gửi gì, được đổi gì, và nguyên văn lời dặn.
- Ghép 2 sàn: chọn **10, 20 hoặc 30 sản phẩm mỗi trang**, mặc định 20, nhớ theo người dùng. Có nút chuyển trang ở cả đầu bảng.
- Trang ghép SKU: một sản phẩm Shopee ghép được với **nhiều sản phẩm Woo**, và nhiều phân loại Shopee ghép được với cùng một phân loại Woo.
- Bản nháp nhắc khi sàn kia đã có sản phẩm tên gần giống, để không tạo trùng.

### Changed

- Phân loại trùng SKU được gộp thành một dòng thay vì hàng chục dòng giống nhau.
- Sản phẩm Shopee chỉ có một phân loại và dùng SKU của sản phẩm không còn bị báo "Phải sửa".
- Nút "Thêm phân loại vào Woo" chỉ tính phân loại có SKU riêng. Phân loại trống hoặc trùng SKU được hướng dẫn sửa SKU trước.
- Khi sàn kia có sản phẩm tên gần giống, nút "Ghép với sản phẩm có sẵn" là nút chính.

### Fixed

- Ghép SKU báo lỗi trùng với mọi sản phẩm Shopee đang có sẵn phân loại trùng SKU, dù các SKU sắp ghi đều đúng.

### Tests

- `CatalogTextTest`, `CatalogJobTest`, `AiTest` (lời dặn hiện trên trang đúng là lời dặn được gửi), `tests/smoke/catalog.php` (ghép một bài Shopee với hai sản phẩm Woo).

## [0.15.1] – beta

### Added

- **Cấu hình AI → Mạng LAN**: cho phép gọi cổng AI bằng IP hoặc tên máy nội bộ, qua http hoặc https, ví dụ 9Router chạy cùng máy chủ với website. Mặc định tắt. Cổng trong LAN không đòi khóa thì để trống ô khóa được.

### Changed

- Địa chỉ AI không dùng được thì báo rõ lý do: chưa cho phép LAN, http ra ngoài Internet, hay viết sai.

### Fixed

- Đổi địa chỉ AI sang máy chủ khác kèm một khóa sai định dạng thì khóa của máy chủ cũ không còn bị giữ lại.

### Tests

- `AiTest`: http chỉ đi được tới địa chỉ nội bộ, kể cả khi địa chỉ viết kiểu lạ. `tests/smoke/catalog.php`: bật LAN, khóa cũ không bị gửi sang máy chủ mới.

## [0.15.0] – beta

Giai đoạn 3: hai sàn là một danh mục. Cập nhật xong không có gì tự thay đổi trên Shopee hay website; mọi việc tạo sản phẩm, sửa SKU, gọi AI chỉ chạy khi bấm nút. Đọc `docs/SETUP.md` mục 17 và 18 trước khi dùng.

### Added

- Trang **Ghép 2 sàn** (chỉ Administrator): so sánh sản phẩm Shopee và Woo theo SKU, báo SKU trống, SKU trùng, kích thước trong tên khác nhau, lệch tồn, lệch giá, thiếu phân loại.
  - **Kéo về Woo**: soạn bài từ sản phẩm Shopee theo sản phẩm mẫu của website (danh mục, thuộc tính, thương hiệu, thẻ, đoạn Cam kết và Hướng dẫn bảo quản, SEO Rank Math, ảnh đặt tên theo SKU), tạo ở trạng thái nháp.
  - **Đưa lên Shopee**: soạn bài từ sản phẩm Woo theo quy định của ngành hàng Shopee, học ngành hàng, thương hiệu, gói hàng, vận chuyển, thuộc tính từ sản phẩm giống nhất của shop, tạo ở trạng thái ẩn. Giá lấy giá đang bán hoặc giá gốc, cộng thêm % để bù phí sàn.
  - **Thêm phân loại** mới của Shopee vào sản phẩm Woo có sẵn.
  - **Ghép với sản phẩm có sẵn**: làm SKU hai bên giống nhau, bật quản lý tồn Woo theo số Shopee, chọn vào đồng bộ tồn kho.
  - Bản nháp được kiểm theo luật của từng sàn; còn mục "Phải sửa" thì không tạo được.
  - **Tiêu chuẩn và kiểm tra**: kiểm cấu hình hai sàn và chỉ chỗ sửa; chọn sản phẩm mẫu, cách tính giá, gói hàng mặc định.
- Trang **Cấu hình AI**: kết nối cổng AI kiểu OpenAI (điền sẵn 9Router của shop), khóa được mã hóa, nút kiểm tra, danh sách model. AI viết lại bài cho từng sàn, gợi ý thuộc tính, và rà soát chỗ lệch giữa hai bài. SKU, giá, tồn, ảnh không bao giờ lấy từ AI. Không gửi đơn hàng hay thông tin người mua.
- **Quy tắc tồn riêng** cho từng SKU ở trang Tồn kho: giữ lại riêng, hiện nhiều hơn, theo phần trăm, luôn hiện một số, hoặc cho lệch.
- Tác vụ nền **Ghép 2 sàn**, `wp opalina-shopee sync catalog`.

### Changed

- Trang **Đồng bộ** viết lại: số sản phẩm của hai sàn và số đã khớp, tình trạng từng loại dữ liệu bằng lời thường, nút **Cập nhật tất cả ngay**. Các tác vụ kỹ thuật, lịch sử, escrow, nhật ký được gập lại bên dưới.
- Thẻ **Cập nhật plugin** tìm đúng chỗ sai của khóa GitHub (chưa chọn kho, thiếu quyền Contents, khóa của tài khoản khác, khóa sai hoặc hết hạn, còn là chữ mẫu) và ghi từng bước sửa.
- Lớp gọi API có thêm 5 API ghi sản phẩm. Lệnh tạo sản phẩm không bao giờ tự gửi lại. `update_item` và `update_model` chỉ gửi được SKU. Giá của sản phẩm đang bán, đơn hàng và giao hàng vẫn không có đường nào để ghi.
- Cơ sở dữ liệu lên phiên bản 7: bảng `stock_rules`, `catalog_drafts`. Tự cập nhật khi nâng cấp.
- Đoạn giới thiệu app cho Shopee (`docs/SETUP.md` mục 2.2) có thêm việc đăng sản phẩm của shop. Cần cập nhật trong Console trước khi tạo sản phẩm Shopee.

### Tests

- `CatalogTextTest`, `CatalogDraftTest`, `CatalogJobTest`, `AiTest`: so khớp, soạn và kiểm bản nháp hai chiều, mất câu trả lời khi tạo sản phẩm không sinh sản phẩm thứ hai, Shopee từ chối, hết giờ giữa chừng, câu trả lời AI chỉ đổi được phần chữ. `StockPlanTest`, `StockSyncTest`: quy tắc tồn riêng. `ClientTest`: những gì được ghi và không được ghi.
- `tests/smoke/catalog.php` chạy trọn hai chiều trên WordPress + WooCommerce + MySQL thật qua đúng các nút trong trang quản trị, với Shopee và AI giả lập.
- Phần tạo sản phẩm chưa chạy với shop Shopee thật.

## [0.14.0] – beta

Giai đoạn 2 của kế hoạch: đưa tồn kho WooCommerce lên Shopee. **Mặc định tắt**; cập nhật xong không có gì thay đổi cho tới khi chủ shop chọn SKU và bật. Đọc `docs/SETUP.md` mục 16 trước khi bật.

### Added

- Trang **Tồn kho** (chỉ Administrator): so sánh tồn Woo và Shopee theo SKU, chọn SKU đồng bộ, công tắc bật/tắt, số lượng giữ lại, lịch sử đổi tồn ở cả hai bên.
- **Đồng bộ tồn kho Woo → Shopee** cho các SKU đã chọn:
  - Đơn Shopee mới trừ tồn Woo đúng một lần. Đơn hủy khi hàng chưa gửi thì cộng lại. Giao thất bại và trả hàng không tự cộng.
  - Tồn Woo đổi thì ghi lên Shopee sau khi đã đồng bộ đơn mới nhất và đọc tồn thật trên Shopee. Chỉ ghi khi hai bên khác nhau.
  - Đơn hủy nào cũng làm SKU được so lại, vì Shopee tự cộng tồn khi đơn hủy.
  - Shopee từ chối thì thử lại thưa dần, từ 3 lần thì cảnh báo.
- Tác vụ nền **Tồn kho Woo → Shopee**, `wp opalina-shopee sync stock`.
- **Cập nhật plugin** (trang Cài đặt): cho biết khóa GitHub trong `wp-config.php` có dùng được không, bản mới nhất là bản nào, nút **Kiểm tra bản mới** và nút cập nhật một lần bấm. Khóa sai, hết hạn hoặc thiếu quyền thì hiện cảnh báo và gửi email, thay vì im lặng không báo bản mới.

### Changed

- Lớp gọi API có thêm **một** API ghi duy nhất: `update_stock`. Giá, đơn hàng và giao hàng vẫn không có đường nào để ghi.
- Cơ sở dữ liệu lên phiên bản 6: bảng `stock_sync`, `stock_moves`, `stock_log`; cột `models.stock_seller`, `orders.stock_dirty`. Tự cập nhật khi nâng cấp.
- Đoạn giới thiệu app cho Shopee (`docs/SETUP.md` mục 2.2) không còn ghi "read-only".
- Plugin hỏi GitHub tối đa mỗi giờ một lần (trước là 6 giờ).
- **Gộp vào `main` là phát hành**: phiên bản mới trên `main` tự thành bản phát hành khi CI đạt, không cần tạo tag. Phiên bản có tiêu đề ghi "chờ phát hành" trong file này thì được giữ lại tới khi đổi tiêu đề.

### Tests

- `StockPlanTest` (luật tính) và `StockSyncTest` (cả tác vụ, SQL và lớp gọi API thật, với Shopee và WooCommerce giả lập): không trả lại hàng Shopee vừa bán, mỗi đơn tính một lần, hủy trước và sau khi gửi, đơn từ trước khi bật, tồn Woo đổi đúng lúc đang ghi, biến thể theo tồn sản phẩm cha, khuyến mãi, lỗi mạng, lỗi quyền. `ClientTest`: `update_stock` là đường ghi duy nhất.
- CI có thêm lượt chạy thử trên WordPress + WooCommerce + MySQL thật (`tests/smoke/stock.php`, Shopee giả lập): nâng cấp từ 0.12.0, trang Tồn kho và các nút, đơn web và đơn Shopee đổi tồn ở cả hai bên.
- CI thử cập nhật thật từ bản phát hành mới nhất trên GitHub, bằng cả bộ cập nhật của 0.12.0 và của bản này. `GitHubUpdaterTest`: lỗi khóa được giải thích.
- Phần đồng bộ tồn kho chưa chạy với shop Shopee thật.

## [0.13.0] – phát hành cùng 0.14.0

### Added

- **Gửi ngay khi chốt sổ** (Cài đặt → API cho bot → Báo n8n khi chốt sổ): công tắc bật/tắt việc báo n8n ngay lúc chốt sổ. **Mặc định tắt, kể cả khi nâng cấp từ 0.12.0**: sổ thường chốt lúc 0–1 giờ sáng nên báo ngay làm kế toán nhận file giữa đêm. Địa chỉ Webhook vẫn được giữ. Khi tắt, n8n gửi các ngày đã chốt theo lịch của nó (luồng mẫu: 8:15 và 11:15). Nút **Lưu và gửi thử** vẫn gửi khi đang tắt.

### Fixed

- Tác vụ **Thông tin shop** báo lỗi mỗi lượt từ 0.11.0: API danh sách combo (`get_bundle_deal_list`) thiếu trong danh sách API được phép gọi, nên danh sách combo của shop chưa bao giờ tải được. Phần thông tin shop và cảnh báo hạn ủy quyền vẫn chạy. Lỗi khi lấy combo giờ không làm hỏng tác vụ.
- Gỡ plugin kèm xóa dữ liệu giờ xóa cả bảng các lần xuất cho kế toán (`opl_shopee_exports`).

### Tests

- `CloseWebhookTest`: tắt thì không gửi, bật thì gửi, gửi thử không phụ thuộc công tắc. `BundleDealsTest`: lấy combo qua đúng lớp gọi API thật, và mọi API mà `ShopApi` dùng phải nằm trong danh sách được phép.

## [0.12.0] – beta

PR #13: website báo n8n ngay khi chốt sổ, kèm luồng n8n mẫu gửi báo cáo kế toán vào nhóm Zalo.

### Added

- **Báo n8n khi chốt sổ** (Cài đặt → API cho bot). Mỗi lượt chốt sổ có ngày mới, website gửi một tin báo `accounting.days_closed` (chỉ gồm các ngày vừa chốt, không có số liệu đơn hàng) tới địa chỉ Webhook https đã nhập, ký bằng header `X-Opl-Signature` (HMAC-SHA256, khóa ký là SHA-256 của khóa API bot). Gửi không chờ trả lời, không làm chậm lượt chốt sổ. Nút **Lưu và gửi thử** gửi tin `accounting.test` và báo mã HTTP n8n trả về. Chưa có khóa API bot thì không gửi.
- Hook `opl_shopee_days_closed` ( `$dates`, `$shop_id`, `$closed_through` ) phát sau mỗi lượt chốt sổ có ngày mới, sau khi nhả khóa.
- Luồng n8n mẫu `docs/n8n-bao-cao-ke-toan.json` và hướng dẫn `docs/N8N-ZALO-EMAIL.md`: lấy các ngày của lần xuất cho kế toán, gửi mỗi ngày một tin vào nhóm Zalo Kế toán bằng tài khoản Zalo cá nhân qua community node `n8n-nodes-ultimate` (tự tìm ID nhóm theo tên), cùng mẫu tin và file với bot Telegram, rồi xác nhận lần xuất (hoặc bỏ chỗ khi có ngày gửi lỗi). Email tùy chọn, mặc định tắt (`emailEnabled`). Có chế độ chạy thử không ghi nhận lần xuất.

### Tests

- `CloseWebhookTest`: chữ ký kiểm được bằng khóa bot, nội dung tin báo chỉ có ngày, địa chỉ chỉ nhận https. `LedgerTest`: lượt chốt sổ phát hook một lần với các ngày đã chốt.

### Luồng n8n mẫu (PR #15)

Sửa theo kiểm tra PR #13. Chỉ đổi `docs/`, không nằm trong file plugin; luồng đang chạy phải sửa tay theo mục 10 của `docs/N8N-ZALO-EMAIL.md` hoặc nhập lại mẫu.

- Chạy thật bắt buộc `zaloGroupThreadId`: thiếu thì luồng dừng trước khi giữ chỗ, không chọn nhóm theo tên nữa.
- Mỗi lượt giữ chỗ tối đa `maxDaysPerRun` ngày (mặc định 7, gửi `until` khi giữ chỗ), nghỉ 4 giây sau mỗi tin Zalo.
- Chạy thử chỉ gửi khi bấm Execute trong editor; lịch và webhook không gửi bản thử.
- 5 node gọi website không đi theo chuyển hướng; chỉ đính kèm file khi website trả về file Excel.
- Múi giờ `Asia/Ho_Chi_Minh`; không lưu lần chạy thành công và lần chạy tay, vẫn lưu lần chạy lỗi.
- Mẫu không còn ID tài khoản Zalo, tên nhóm kế toán và đường dẫn webhook thật: Path để giá trị mẫu, hướng dẫn đổi sang chuỗi ngẫu nhiên.

### Lưu ý khi dùng cùng bot Telegram

- Đã đổi từ 16/12/2026: **Tự gửi buổi sáng** của bot Telegram chỉ gửi bản sao file từng ngày, không ghi vào lần xuất, nên bot và n8n/Zalo gửi song song được, **không cần tắt bên nào**. Chỉ khi đổi **Cách tự gửi** trong `/ketoan` sang ghi vào sổ website, hoặc bấm **Xuất từ lần trước**, thì các ngày đó không đi qua Zalo nữa (`docs/N8N-ZALO-EMAIL.md` mục 7).

## [0.11.0] – beta

Issue #10: sổ kế toán lấy được ngày cũ, lần xuất cho kế toán nối tiếp nhau, cột hàng hóa theo từng sản phẩm. Phần đồng bộ (chi tiết trả hàng, lấy lại escrow, combo của shop) ở PR #11; phần báo cáo ở PR của lane báo cáo.

### Added

- **Lần xuất cho kế toán** (Báo cáo → Kế toán → Xuất cho kế toán, và API bot `/bot/exports`). Mỗi lần xuất ghi lại các ngày đã gửi, khoảng thời gian đến từng giây, lúc gửi, người gửi và kênh (bot, website, ghi nhận tay). Nút **Xuất từ lần trước đến nay** lấy các ngày đã chốt chưa xuất, cũ nhất trước, tối đa 62 ngày.
  - Chỉ gồm ngày đã chốt sổ. Số tạm tính không bao giờ được tính là đã xuất.
  - Bot giữ chỗ, gửi file rồi xác nhận. Gọi lại cùng mã yêu cầu không tạo lần xuất thứ hai. Chỗ giữ tự bỏ sau 15 phút; xác nhận muộn vẫn được nhận khi chưa lần xuất nào khác giữ các ngày đó.
  - Website tạo file trước, file tạo được thì lần xuất mới được ghi là đã gửi.
  - Chủ shop hủy được lần gần nhất (ghi lý do), hoặc ghi nhận các ngày đã gửi kế toán bằng cách khác. Số thứ tự không dùng lại.
  - File của lần xuất: trang Tổng hợp theo ngày, số lần xuất, từ giờ nào đến giờ nào, tiếp nối lần nào; trang chi tiết có cột Ngày sổ. Tải lại thì file ghi "bản tải lại".
  - Xác nhận và hủy chỉ ghi khi lần xuất chưa bị yêu cầu khác đổi trạng thái cùng lúc (vd. chỗ giữ vừa hết hạn). Xác nhận vẫn được nhận nếu các ngày chưa thuộc lần xuất khác; không thì báo lỗi để xuất lại.
  - Bảng mới `exports` (CSDL phiên bản 5, tự nâng cấp). Xóa dữ liệu đã đồng bộ không xóa các lần xuất.
- Cột hàng hóa ở mọi trang gửi kế toán (Xuất hóa đơn, Hủy - Giao thất bại, Trả hàng - Hoàn tiền) và các trang Đơn mới, Hủy, Trả hàng của báo cáo Tổng hợp, mỗi sản phẩm một dòng: SKU sản phẩm, Tên sản phẩm, SKU phân loại hàng, Tên phân loại hàng, Giá gốc, Giá ưu đãi, Số lượng, Tổng giá bán (sản phẩm), Mã giảm giá của Shop, **Giảm giá từ Combo của Shop**.
  - Giảm giá từ Combo của Shop = `selling_price − discounted_price` của dòng combo trong `get_escrow_detail` (`selling_price` là giá sau khuyến mãi sản phẩm, trước combo). Dòng thường là 0. Chưa có escrow thì để trống, có ghi chú.
  - Trang Xuất hóa đơn và Đơn mới có thêm **Mã voucher của Shop** (`order_income.seller_voucher_code`), giữ cả mã chỉ gồm chữ số.
  - Dòng hủy lấy hàng hóa của hóa đơn đã xuất (đơn ngoài sổ: theo escrow hoặc `get_order_detail`).
  - Dòng trả hàng lấy sản phẩm, số lượng và tiền hoàn theo dòng từ `get_return_detail` (PR #11), rồi khớp dòng hóa đơn cùng `item_id` + `model_id` (không có thì cùng SKU) để có Tên phân loại, Giá ưu đãi, phần Mã giảm giá và Combo của Shop theo số lượng trả. Dòng combo lấy tiền hoàn ở `activity[].items[]`.
  - Trả cả dòng thì Tổng giá bán đúng bằng tổng của dòng hóa đơn (không nhân lại từ giá đơn vị đã làm tròn); trả một phần thì chia theo số lượng. Cùng sản phẩm, cùng phân loại nằm ở hai dòng hóa đơn (dòng combo và dòng thường) mà Shopee trả về một dòng thì hai dòng được gộp; số lượng trả vẫn nhiều hơn thì dòng có ghi chú để đối chiếu Seller Center. Nguồn ghi `return_detail` chỉ khi chi tiết trả hàng có dòng sản phẩm.
  - Trang **Đối chiếu API Shopee** ghi nguồn của từng cột mới.
- `/bot/status` trả thêm `closed_through` (mọi ngày từ ngày bắt đầu sổ tới ngày này đã chốt) và `exports` (lần xuất gần nhất, ngày chưa xuất).

### Changed

- **Ngày bắt đầu sổ lùi được bất cứ lúc nào**, kể cả sau khi đã chốt ngày. Trước đây ngày bắt đầu sổ là ngày đầu tiên mở báo cáo và bị khóa khi chốt ngày đầu tiên, nên các ngày cũ đã có trên Shopee không lấy được cho kế toán. Từ bản này:
  - Lần đầu, ngày bắt đầu sổ là ngày 1 của tháng hiện tại.
  - Lùi ngày bắt đầu về trước thì các ngày cũ được chốt lần lượt từ ngày cũ nhất, trước các ngày mới; ngày đã chốt giữ nguyên. Dời về sau chỉ được khi chưa chốt ngày nào.
  - Đơn cũ mà sổ đã ghi hủy "ngoài sổ" (lúc chốt, đơn đặt trước ngày bắt đầu sổ) được xuất HĐ ở ngày đặt, ghi chú nêu ngày đã ghi hủy. File của ngày hủy ghi ngày HĐ đó.
- Sổ chờ chi tiết trả hàng (`get_return_detail`) của các yêu cầu hoàn tiền trong ngày cần chốt, như chờ escrow: tối đa 5 lượt, sau đó dùng `get_return_list`. Yêu cầu trả hàng của đơn sổ đã ghi hủy hoặc giao thất bại không giữ ngày lại.
- Ngày bắt đầu sổ không lùi được tới ngày có mốc Shopee đã từ chối trả lịch sử (`rejected_to`, PR #11) hoặc trước đó; sổ bắt đầu sớm nhất từ ngày hôm sau. Lùi ngày bắt đầu khi tải lịch sử đã dừng vì Shopee không trả dữ liệu cũ thì trang báo lý do dừng, vì các ngày cũ hơn sẽ thiếu đơn.

### Tests

- `LedgerTest`: lùi ngày bắt đầu sổ sau khi đã chốt (ngày cũ chốt trước, đơn hủy ngoài sổ có HĐ ở ngày đặt), chờ chi tiết trả hàng, lần xuất cho kế toán (giữ chỗ, gọi lại, xác nhận, bỏ chỗ, hết hạn, xác nhận muộn, hủy, ghi nhận tay, đợt ngày cũ), file của lần xuất; cột hàng hóa mới ở file mẫu; trả hàng của đơn đã hủy không giữ ngày; mốc lịch sử Shopee từ chối.
- `RulesTest`: giảm giá combo, mã voucher của shop, dòng trả hàng khớp dòng hóa đơn và tiền hoàn theo dòng; tổng của dòng trả hàng, gộp hai dòng hóa đơn cùng phân loại, trả nhiều hơn dòng khớp được, mã voucher chỉ gồm số. `WorkbooksTest`: cột mới của trang trả hàng.

### Đồng bộ (PR #11)

- Chi tiết trả hàng (`get_return_detail`) cho mỗi yêu cầu trả hàng mới hoặc vừa thay đổi (`update_time` hoặc trạng thái). Tác vụ mới **Trả hàng / hoàn tiền (chi tiết)** (`wp opalina-shopee sync return-details`) chạy ngay sau mỗi lượt trả hàng.
  - Phản hồi được lưu ở cột `returns.detail_raw`, gồm tiền hoàn theo dòng `item[].refund_amount`, `activity[]` (combo), `is_partial_quantity_return`, `is_refund_amount_adjusted`, `return_refund_request_type`, `reassessed_request_reason`, `return_solution`, `negotiation`, `seller_compensation`.
  - Không lưu thông tin liên hệ, địa chỉ lấy hàng, ảnh, video và lời nhắn của người mua (`user`, `return_pickup_address`, `virtual_contact_number`, `image`, `buyer_videos`, `text_reason`).
  - Hàng đợi và số lượt thử như escrow: tối đa 5 lượt, mỗi yêu cầu tối đa 1 lượt mỗi giờ (lỗi tạm thời: mỗi 6 giờ).
  - Bảng `returns` có thêm `detail_raw`, `detail_dirty`, `detail_attempts`, `detail_failed_at`, `detail_synced_at` (CSDL phiên bản 4, tự nâng cấp). Sau khi nâng cấp, chi tiết của mọi yêu cầu trả hàng đã có được lấy dần trong nền.
- Escrow của đơn được lấy lại, với đủ lượt thử mới, khi yêu cầu trả hàng của đơn được tạo hoặc đổi trạng thái. Một ngày sau khi hoàn tiền (ACCEPTED), escrow được lấy thêm một lần nếu lần lấy trước sớm hơn, vì Shopee có thể ghi khoản hoàn muộn (`seller_return_refund`, `prorated_*_offset_return_items`, `drc_adjustable_refund`).
- Trang **Đồng bộ**, mục **Lấy lại số liệu thanh toán (escrow) và chi tiết trả hàng**: xếp lại các đơn và yêu cầu trả hàng đặt hoặc có thay đổi trong một khoảng ngày, mặc định chỉ phần chưa có hoặc đã hết lượt thử. Mục này cũng cho biết số đơn hết lượt lấy escrow và tiến độ lấy chi tiết trả hàng. WP-CLI: `wp opalina-shopee requeue-escrow --from=… --to=… [--all] [--run]`.
- Danh sách combo khuyến mãi của shop (`get_bundle_deal_list`), tải mỗi ngày cùng tác vụ **Thông tin shop**, để báo cáo phân biệt combo của shop với combo khác qua `activity_id` (`Sync\BundleDeals::is_shop_deal()`). App chưa có quyền API combo thì nhật ký ghi một cảnh báo và plugin thử lại sau 7 ngày.
- Tải lịch sử đơn hàng hoặc trả hàng bỏ qua một khoảng Shopee từ chối 3 lần thì ghi mốc `rejected_to` (cuối khoảng mới nhất bị bỏ, Unix time) vào trạng thái tải lịch sử; lý do dừng nêu ngày của mốc này. Sổ kế toán dùng mốc để không cho lùi ngày bắt đầu sổ về trước. Tải lịch sử trả hàng dừng thì nhật ký ghi lý do. **Quét lại từ đầu** xóa cả mốc.
- Hàng đợi chi tiết trả hàng lấy trước các yêu cầu đã chấp nhận hoàn tiền (ACCEPTED), là những yêu cầu sổ kế toán đang chờ.

### Tests

- `BackfillTest`: mốc `rejected_to` khi bỏ khoảng Shopee từ chối, dừng sau một chuỗi khoảng bị từ chối.
- `ReturnDetailTest`: chọn yêu cầu cần lấy chi tiết và đơn cần lấy lại escrow; hàng đợi chi tiết và số lượt thử; chi tiết cũ hơn yêu cầu đã lưu thì vẫn chờ; lấy lại escrow một ngày sau hoàn tiền; xếp lại escrow và chi tiết trả hàng theo khoảng ngày; chi tiết lưu không có thông tin người mua; danh sách combo.

## [0.10.4] – beta

### Fixed

- Sổ kế toán chờ escrow theo thời gian, không theo số lần gọi (issue #7). Ở 0.10.2, mọi lỗi của cả lô `get_escrow_detail_batch` đều tính là một lượt. Plugin thử lại sau 2–5 phút, nên một đợt Shopee giới hạn tốc độ hoặc mạng chập chờn 10–25 phút đủ dùng hết 5 lượt. Khi đó ngày được chốt cố định theo giá `get_order_detail`: dòng combo theo giá gốc, không có voucher và Shopee Xu. Từ bản này:
  - Mỗi đơn chỉ tính tối đa 1 lượt mỗi giờ khi lỗi bền (thiếu quyền API, Shopee báo lỗi riêng cho đơn), tức khoảng 4 giờ mới hết 5 lượt.
  - Lỗi tạm thời (giới hạn tốc độ, mạng, 5xx, Shopee bảo trì) chỉ tính 1 lượt mỗi 6 giờ. Lỗi kéo dài thì sau khoảng 24 giờ sổ vẫn chốt, không kẹt mãi như 0.10.1.
  - Lỗi token không tính lượt: khi đó đồng bộ đơn cũng dừng nên sổ vẫn chờ.
  - Trong một lượt chạy, mỗi đơn chỉ được gọi một lần. Hàng đợi ưu tiên đơn chưa lỗi lần nào, nên vài đơn Shopee liên tục từ chối không chặn các đơn khác.
  - Bảng đơn hàng có thêm cột `escrow_failed_at` (CSDL phiên bản 3, tự nâng cấp khi cập nhật plugin).
- Bộ đếm sai khóa của API bot và nhật ký push dùng IP thật của người gọi khi website đi qua Cloudflare (issue #8). Header `CF-Connecting-IP` chỉ được tin khi yêu cầu đến từ một dải IP của Cloudflare, nên gọi thẳng vào máy chủ với header giả không có tác dụng. Danh sách dải IP đổi được qua filter `opl_shopee_trusted_proxies`. Hướng dẫn cấu hình OpenLiteSpeed để cả website thấy IP thật ở SETUP.md mục 11.
- Bot mẫu `docs/telegram-worker.js`: gọi website với `cache: 'no-store'` và `redirect: 'manual'`, không gửi khóa theo chuyển hướng sang địa chỉ khác, và báo rõ khi WP_BASE bị chuyển hướng.

### Tests

- `LedgerTest::test_escrow_attempts_count_by_time`: 10 lỗi tạm thời trong 30 phút chỉ tính 1 lượt, ngày vẫn chờ escrow; lỗi bền mỗi giờ đủ 5 lượt thì ngày chốt theo `get_order_detail`; lỗi tạm thời chỉ tính lại sau 6 giờ.
- `LedgerTest::test_escrow_queue_order`, `EscrowSyncTest` (phân loại lỗi), `ClientIpTest` (dải IPv4/IPv6, header giả bị bỏ qua).

## [0.10.3] – beta

### Fixed

- Báo cáo kế toán, ngày chưa chốt (**Hôm nay · tạm tính** của bot, trang **Báo cáo → Kế toán**): ngày kế tiếp cần chốt được tính đúng theo quy tắc chốt sổ đến lúc hỏi. Trước đây file tạm tính chỉ gồm đơn đặt trong chính ngày đó, nên đơn đặt hôm trước nhưng thanh toán sau giờ chốt không có trong file tạm tính mà lại có trong file đã chốt. Ngày sau một ngày còn chưa chốt vẫn chỉ gồm việc phát sinh trong ngày.
- File Excel kế toán: thời điểm ghi đến từng giây theo kiểu giờ phút giây ngày tháng năm, như bot Telegram. File tạm tính ghi **TẠM TÍNH lúc 08:30:05 12/12/2026**; file đã chốt ghi **Đã chốt sổ lúc …** có giây; ô **Xuất lúc** (cả file Tổng hợp) dạng `hh:mm:ss dd/mm/yyyy`. Tên file tạm tính có thêm giờ phút giây (`shopee-ke-toan-2026-12-12-tam-tinh-083005.xlsx`), nên các lần tải trong ngày không trùng tên.
- Trang **Báo cáo → Kế toán**, bảng Xuất hóa đơn: cột **Người mua trả** lấy `buyer_total_amount` của escrow như cột **Tổng số tiền người mua thanh toán** trong file Excel (trước đây lấy `total_amount` của `get_order_detail`, nên màn hình và file có thể lệch). Nhãn **Tạm tính** ghi lúc tính.
- API cho bot: thông tin người mua chỉ vào file khi người gọi dùng khóa của bot, hoặc là người dùng WordPress có quyền xem người mua. Trước đây một người dùng chỉ có quyền xem báo cáo, gọi `/bot/accounting/file` bằng phiên đăng nhập, tải được tên, SĐT, địa chỉ người nhận khi cài đặt **Kèm thông tin người mua** đang bật.

### Added

- `/bot/accounting` trả thêm `counted_at`: lúc tính số liệu của ngày chưa chốt.

## [0.10.2] – beta

### Fixed

- Sổ kế toán không còn có thể chờ escrow mãi. Từ 0.10.1, ngày chỉ chốt khi các đơn đã mua có escrow hoặc đã hết lượt thử. Nhưng khi Shopee trả lỗi cho cả lô `get_escrow_detail_batch` (quyền API, mạng, bảo trì), lượt thử không được đếm, nên ngày bị kẹt và bot không gửi file. Nay lỗi cả lô cũng tính một lượt thử. Sau 5 lượt, ngày chốt theo giá `get_order_detail`, có ghi chú.
- Trang **Xuất hóa đơn**, dòng combo (`activity_type = bundle_deal`): Shopee trả `discount_from_coin = 0` cho sản phẩm combo, nên cột Shopee Xu để trống. Ghi chú nêu Shopee Xu của cả đơn (`order_income.coins`, trường FAQ 639 dùng cho báo cáo Seller Center).
- Tải Excel và CSV (trang quản trị và API bot): bỏ phần đang chờ trong bộ đệm PHP trước khi gửi file. Một cảnh báo hay khoảng trắng của plugin hoặc theme khác lọt vào đầu file làm Excel báo file hỏng.
- `/bot/status` chỉ tính độ sẵn sàng của hôm qua một lần (trước đây chạy các truy vấn hai lần).
- Cập nhật từ GitHub: **Bảng tin → Cập nhật → Kiểm tra lại** bỏ qua bộ đệm kết quả (6 giờ) và hỏi GitHub ngay. Trước đây bản mới (như bản sửa bảo mật 0.10.1) có thể 6 giờ sau mới hiện.

### Tests

- `LedgerTest::test_sample_workbooks` dựng sổ có đủ các trường hợp: escrow có voucher và Xu, combo, đơn COD không có escrow, giao thất bại, trả một phần. Test xuất file Kế toán (đã chốt và tạm tính) và file Tổng hợp. Test kiểm tra mọi phần của file là XML hợp lệ, không ô nào nằm ngoài bảng, tên cột đúng như Seller Center, và các số tiền.
- CI lưu các file Excel mẫu đó thành artifact `excel-mau` (14 ngày) để mở thử bằng Excel.

## [0.10.1] – beta

### Security

- API cho bot: mọi câu trả lời của `opalina-shopee/v1` được đánh dấu không lưu đệm (`litespeed_control_set_nocache`, `DONOTCACHEPAGE`, `Cache-Control: no-store`, `X-LiteSpeed-Cache-Control: no-cache`). Bản 0.10.0 để LiteSpeed Cache lưu câu trả lời JSON của bot theo URL rồi phát lại cho người gọi không có khóa. Lần đầu vào trang quản trị sau khi cập nhật, plugin xóa bộ nhớ đệm LiteSpeed một lần (`litespeed_purge_all`).
- Khóa API đúng luôn được nhận, kể cả khi IP đang bị chặn vì sai khóa (sau Cloudflare, nhiều người dùng chung IP). Chỉ lần sai khóa bị đếm.

### Added

- `/bot/status` trả thêm `version` (phiên bản plugin), `now` và `synced_to` (đơn hàng và trả hàng đã đồng bộ tới lúc nào).
- File kế toán: trang **Đối chiếu API Shopee** ghi mỗi cột lấy từ API và trường nào của Shopee.

### Changed

- Trang **Xuất hóa đơn** theo báo cáo đơn hàng của Seller Center: giá gốc, giá ưu đãi, số lượng, SKU sản phẩm, SKU phân loại, tên lấy từ `get_escrow_detail` (`order_income.items[]`), đúng như Shopee đối chiếu ở FAQ 639. Thêm cột Mã giảm giá của Shop, Mã giảm giá của Shopee, Shopee Xu, Tổng số tiền người mua thanh toán (`buyer_total_amount`), Nguồn số liệu và Ghi chú. Tên cột theo Seller Center.
- Hàng combo (bundle deal): `get_order_detail` trả `model_discounted_price` bằng 0, nên giá sau combo chỉ có trong escrow. Sổ chờ escrow của đơn đã mua trước khi chốt ngày (tối đa số lần thử escrow); đơn không lấy được escrow dùng giá gốc và có ghi chú.

### Fixed

- Workflow Release: bước kiểm tra phiên bản đọc nhầm dòng `if ( defined( 'OPL_SHOPEE_VERSION' ) )` nên tag nào cũng bị từ chối. Release v0.10.0 được tạo tay từ đúng tag, với cùng file zip.

### Docs

- `docs/SETUP.md`: mục 2.5 về quyền PII người mua và IP Whitelist (IP nào cần khai, cách kiểm tra, lấy lại đơn đã bị che), cùng các mục liên quan trong form Go-Live, chuyển sang Live, checklist và xử lý sự cố; ghi rõ cập nhật chỉ hiện khi có Release mới.

## [0.10.0] – beta

### Added

- Menu **Báo cáo** với hai thẻ:
  - Tổng hợp: đơn mới, hủy trước giao, giao thất bại, trả hàng/hoàn tiền theo từng ngày, xuất Excel;
  - Kế toán – hóa đơn hằng ngày: danh sách đơn cần xuất hóa đơn (từng dòng hàng), đơn cần hủy hóa đơn (hủy, giao thất bại) và trả hàng cần hủy/điều chỉnh hóa đơn, kèm ngày đã xuất HĐ trước đó.
- Sổ kế toán tự chốt từng ngày (tác vụ 30 phút một lần) khi đơn hàng và trả hàng đã đồng bộ qua hết ngày; ngày đã chốt không thay đổi. Mỗi đơn chỉ vào danh sách xuất hóa đơn một lần. Ngày bắt đầu sổ riêng theo shop.
- Xuất Excel (.xlsx) không cần thư viện ngoài: nhiều trang, định dạng tiền và ngày giờ Việt Nam, dòng tiêu đề cố định, bộ lọc.
- API chỉ đọc cho bot `opalina-shopee/v1/bot/*` (status, accounting, accounting/file, accounting/days, summary, summary/file) với khóa API riêng: lưu dạng băm, thu hồi được, giới hạn số lần sai khóa theo IP. Tùy chọn kèm thông tin người mua trong file gửi qua bot (mặc định tắt).
- Mã mẫu bot Telegram trên Cloudflare Workers (`docs/telegram-worker.js`) và hướng dẫn `docs/TELEGRAM-BOT.md`.

### Changed

- Cấu trúc CSDL phiên bản 2: thêm bảng `opl_shopee_ledger` và `opl_shopee_closings`. **Xóa dữ liệu đã đồng bộ** không xóa sổ kế toán.

## [0.9.0] – beta

### Added

- Kết nối một shop Shopee qua OAuth (state một lần, gắn với phiên đăng nhập). Partner Key và token được mã hóa AES-256-GCM. Token được làm mới dưới khóa để không làm hỏng refresh token dùng một lần.
- Tự nhập cấu hình đã lưu của snippet cũ "Opalina Shopee Reports". Khi snippet còn bật, đồng bộ tự dừng.
- Đồng bộ nền bằng Action Scheduler:
  - đơn hàng (cập nhật theo chu kỳ, cộng tải lịch sử ngược tới giới hạn Shopee còn trả dữ liệu);
  - doanh thu và phí từng đơn (escrow);
  - sản phẩm và biến thể (cập nhật theo chu kỳ, cộng quét toàn bộ hằng ngày);
  - trả hàng / hoàn tiền;
  - thông tin shop và hạn ủy quyền.
- Endpoint nhận push của Shopee có kiểm tra chữ ký, gồm: trạng thái đơn, mã vận đơn, hủy ủy quyền, sắp hết hạn ủy quyền.
- Trang quản trị:
  - Tổng quan: KPI, biểu đồ doanh số theo ngày, trạng thái, sản phẩm bán chạy;
  - Đơn hàng và chi tiết đơn;
  - Sản phẩm, khớp SKU với WooCommerce (so sánh tồn kho và số bán giữa hai kênh);
  - Tài chính, Trả hàng, Đồng bộ (kèm nhật ký), Cài đặt.
- Xuất CSV (UTF-8 BOM) cho đơn hàng, dòng hàng, tài chính, sản phẩm, trả hàng.
- REST API chỉ đọc `opalina-shopee/v1` (summary, orders, products, finance, returns).
- WP-CLI `wp opalina-shopee` với các lệnh status, sync, backfill, refresh-order.
- Phân quyền riêng cho xem báo cáo và xem thông tin người mua. Tùy chọn tự xóa thông tin người mua sau N tháng.
- Cảnh báo trong WP Admin và qua email: mất kết nối, sắp hết hạn ủy quyền, tác vụ lỗi liên tục.
- Tự cập nhật từ GitHub Releases, hỗ trợ cả repo private (token đặt trong `wp-config.php`).
- CI: lint PHP 7.4–8.4, PHPUnit, PHPCS (WordPress, PHPCompatibilityWP), PHPStan. Workflow tự tạo release khi đẩy tag.
