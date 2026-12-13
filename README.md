# PDL Form Notify

Plugin WordPress gửi tin tóm tắt tới **Zalo Bot** và **Telegram** mỗi khi khách gửi form **Bricks Builder**. Email của form vẫn gửi như cũ; plugin chỉ gửi thêm tin nhắn.

Dùng cho 360vr.com.vn, pdl.vn, bookingreal.com (thay module `inc/pdl-form-notify.php` trong child theme).

## Tính năng

- **Nhiều người nhận mỗi kênh**: mỗi form gửi tới mọi người nhận đang bật; đặt tên, tắt tạm, xoá, gửi thử từng người.
- **Thêm người nhận tự động**: bấm nút rồi người đó nhắn 1 tin bất kỳ cho bot trong 60 giây là thêm được, không cần chép chat_id.
- **Báo lỗi dễ hiểu theo từng người nhận**: chat_id hỏng (Zalo 410 — chat_id của bot khác hoặc người nhận đã chặn bot), token sai, lỗi mạng…
- **Tự gửi lại khi lỗi mạng / máy chủ bot lỗi** (sau 2, 10, 30, 60 phút) bằng WP-Cron; có hàng đợi để gửi ngay hoặc bỏ.
- **Nhật ký** 200 lần gửi gần nhất, lọc theo lỗi / kênh.
- **Sửa mẫu tin** với biến `{ten}`, `{sdt}`, `{cac_truong}`, `{truong:ten_o}`… và xem trước dạng bong bóng chat.
- **Chọn form áp dụng**: mọi form có action Custom hoặc chỉ một số form (dò cả form trong component Bricks).
- **Người nhận riêng cho từng form**: mỗi form gửi tới mọi người nhận (mặc định) hoặc chỉ những người được tick ở từng kênh; nút "Gửi thử form này".
- **Trang cài đặt dạng web app** (từ 2.2.0): Tổng quan có sơ đồ đường đi của tin và các bước thiết lập, tab Hướng dẫn, mọi nút có icon, dùng tốt trên điện thoại.
- **Tự cập nhật từ GitHub Releases** như plugin thường (Plugin → Cập nhật).

## Cài đặt

1. Tải `pdl-form-notify.zip` ở [Releases](https://github.com/phudigital/pdl-form-notify/releases/latest).
2. WP admin → Plugin → Cài mới → Tải plugin lên → chọn zip → Kích hoạt.
3. Cài đặt → **Thông báo form**. Token và người nhận của module cũ trong child theme được dùng lại, không cần dán lại.
4. Trong Bricks, form cần có action **Custom** (Form → Actions → Custom).

Khi plugin bật, module cũ trong child theme tự bỏ qua (vì plugin đã khai báo `pdl_form_notify_send_all`). Có thể xoá dòng `require` module cũ khỏi `functions.php` sau.

## Cập nhật

Site đã cài sẽ thấy bản mới ở Plugin → Cập nhật (đệm tối đa 6 giờ; bấm **Kiểm tra cập nhật** dưới tên plugin để thấy ngay).

Phát hành bản mới (người phát triển):

```bash
# 1. thêm mục "## X.Y.Z" vào CHANGELOG.md, commit mọi thay đổi khác
# 2. đổi version, lint, commit, tag, push → GitHub Actions dựng zip + Release
scripts/release.sh X.Y.Z
```

## Hook cho code riêng của từng site

```php
// Đổi danh sách chat_id theo dữ liệu form (vd. bookingreal chia nhóm theo dự án).
// $ids đã được lọc theo "người nhận riêng của form" (nếu form có chọn) trước khi vào filter này.
add_filter( 'pdl_form_notify_chat_ids', function ( array $ids, string $channel, array $data ) { return $ids; }, 10, 3 );

// Sửa nội dung tin trước khi gửi
add_filter( 'pdl_form_notify_message', function ( string $text, string $channel, array $data ) { return $text; }, 10, 3 );

// Sửa dữ liệu lấy từ form Bricks (form_id, form_name, page_url, fields[])
add_filter( 'pdl_form_notify_data', function ( array $data, $form ) { return $data; }, 10, 2 );

// Sau mỗi lần gửi: $results = [ [channel, recipient, ok, note], … ]
add_action( 'pdl_form_notify_sent', function ( array $results, array $data ) {}, 10, 2 );
```

Hàm tương thích module cũ: `pdl_form_notify_send_all( $data )`, `pdl_form_notify_chat_ids( $channel )`, `pdl_form_notify_mask( $id )`.

## Dữ liệu lưu (option)

| Option | Nội dung |
|---|---|
| `pdl_form_notify_zalo_token`, `pdl_form_notify_tg_token` | Token bot (giữ tên cũ) |
| `pdl_form_notify_recipients` | Người nhận theo kênh (tên, bật/tắt, trạng thái) |
| `pdl_form_notify_zalo_chat`, `pdl_form_notify_tg_chat` | Danh sách chat_id đang bật — đồng bộ ngược để code cũ vẫn đọc được |
| `pdl_form_notify_settings` | Bật kênh, mẫu tin, form áp dụng, tự gửi lại; `routes` = `[form_id => [kênh => [key người nhận]]]` (form không có trong `routes` gửi mọi người nhận; kênh rỗng = không gửi kênh đó) |
| `pdl_form_notify_log`, `pdl_form_notify_queue` | Nhật ký (200 dòng), hàng đợi gửi lại |

Token và chat_id không bao giờ in ra đầy đủ trong trang quản trị hay nhật ký.

## Giấy phép font

`assets/fonts/` chứa Be Vietnam Pro (400/600/700, bộ latin + vietnamese), giấy phép SIL Open Font License 1.1, xem `assets/fonts/OFL.txt`.

## Yêu cầu

WordPress 6.2+, PHP 7.4+, theme Bricks Builder.
