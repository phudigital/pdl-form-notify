# Nhật ký thay đổi

## 2.2.0

Giao diện trang cài đặt làm lại thành một web app phẳng, thống nhất.

- Khung app có thanh điều hướng bên trái (6 mục có icon); trên điện thoại chuyển thành thanh tab ngang.
- Tab **Tổng quan** mới: sơ đồ đường đi của tin (Form, site, Zalo / Telegram) theo trạng thái thật, 5 bước thiết lập có nút đi tới bước kế tiếp, số liệu 7 ngày.
- Tab **Hướng dẫn** mới: 5 bước thiết lập, cách gửi mỗi form cho người khác nhau, xử lý 5 lỗi thường gặp.
- Mọi nút có icon và chữ rõ việc làm; nút chính / phụ / nguy hiểm phân biệt bằng màu. Công tắc bật kênh, nút chọn liền khối, chip chọn người nhận.
- Thông báo nổi có icon, nút đóng; trạng thái rỗng luôn chỉ cách làm tiếp.
- Nhật ký trên điện thoại hiện dạng thẻ; báo khi bộ lọc không còn dòng nào.
- Chọn "Mọi form có action Custom" thì ẩn ô tick từng form; viền xanh cập nhật ngay khi đổi lựa chọn.
- Điều hướng bằng phím mũi tên, focus rõ, tôn trọng "giảm chuyển động".
- Font Be Vietnam Pro (giấy phép SIL OFL) đóng gói trong plugin, không tải từ máy chủ ngoài.

## 2.1.0

- Người nhận riêng cho từng form: tab "Form áp dụng" → mỗi form chọn "Mọi người nhận" (như cũ) hoặc "Chọn người nhận" rồi tick người theo từng kênh. Không tick ai ở một kênh = form đó không gửi kênh này.
- Nút "Gửi thử form này": gửi tin mẫu tới đúng người nhận của form.
- Dòng "Chỉ nhận: …" / "Nhận mọi form" dưới mỗi người nhận khi có form chọn người riêng.
- Nhật ký ghi rõ khi người nhận được chọn của form đang tắt hoặc đã xoá.
- "Gửi thử tất cả" ở từng kênh vẫn gửi mọi người nhận đang bật.

## 2.0.0

Bản plugin đầu tiên, thay module `inc/pdl-form-notify.php` trong child theme.

- Nhiều người nhận cho mỗi kênh, quản lý từng người: đặt tên, tắt tạm, xoá, gửi thử, trạng thái gửi gần nhất.
- Nút "Thêm người nhận tự động": chờ tối đa 60 giây để người nhận nhắn bot, bấm Thêm là xong.
- Báo lỗi theo từng người nhận, giải thích rõ (Zalo 410 = chat_id của bot khác hoặc đã chặn bot; token sai; lỗi mạng).
- Tự gửi lại khi lỗi mạng / máy chủ bot lỗi (2, 10, 30, 60 phút), hàng đợi xem / gửi ngay / bỏ.
- Nhật ký 200 lần gửi, lọc lỗi / kênh; thẻ tóm tắt 7 ngày.
- Sửa mẫu tin với biến + xem trước.
- Chọn form áp dụng; dò cả form nằm trong component Bricks.
- Sửa lỗi trang cài đặt cũ hiện "Zalo: Lỗi —" và "Chưa có kênh nào có token" cùng lúc khi kết quả gửi thử hết hạn.
- Tự cập nhật từ GitHub Releases.
- Dùng lại token / chat_id của module cũ, không cần nhập lại.
