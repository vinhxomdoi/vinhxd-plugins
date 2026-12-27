# XD Extra – Changelog

## 3.5.0
**Nút liên hệ (XD Extra → Nút Liên Hệ, có khung xem trước)**
- 5 kiểu hiển thị: Cổ điển (như cũ, mặc định), Tròn gọn, Viên thuốc, Gom 1 nút, Mép màn hình. 3 cỡ, 2 tông màu, đặt trái / phải.
- 6 lựa chọn hiệu ứng: Rung chuông + sóng, Sóng lan nhẹ, Nhịp tim, Sáng dần, Vệt sáng lướt, Không. Mỗi nhịp ngắn rồi nghỉ, thay cho rung liên tục. Có thể chỉ áp dụng cho nút đầu tiên.
- Điện thoại: giống máy tính, thanh đáy (Gọi · Báo giá · Zalo · Messenger) hoặc ẩn.
- Nút **Báo giá** mới: mở popup của VinhXD Ô tô 3.x / 4.0, hoặc link tự nhập (`#chat` mở Vĩnh XD Chatbot).
- Messenger nhận link `facebook.com/profile.php?id=…`.

**Nút lên đầu trang**
- Sửa lỗi 3.4.4 không né được Vĩnh XD Chatbot: PHP đọc sai option (`vxcb_settings`, đúng là `vxcb_opt`), JS dò sai class (`.vxcb-launcher`, đúng là `.vxcb-launch` / `.vxcb-teaser`).
- Cách né mới, dùng chung cho mọi nút nổi: đo vị trí thật của chatbot, lời chào, thanh đáy, widget lạ gắn vào trang rồi đẩy nút lên; hết vướng thì về chỗ cũ; tạm ẩn khi khung chat mở. Widget đặc biệt: thêm thuộc tính `data-xd-avoid`.
- 4 kiểu: Nửa viên sát mép, Tròn, Tròn + vòng tiến độ đọc, Tròn nền trắng. Tắt riêng được trên điện thoại.

**Tương thích Theme XD, VinhXD Ô tô**
- `z-index` nút nổi 99999 → 9980: không còn đè lên popup báo giá, menu mobile, ảnh phóng to; tự ẩn khi các lớp này mở.
- Tuỳ chọn ẩn nút nổi ở trang đã có thanh đáy của Ô tô; thanh đáy của XD Extra tự nhường thanh của Ô tô.
- Có VinhXD Ô tô: ô Zalo trống thì dùng hotline; giờ làm việc đọc cả trường `gio-mo-cua`.
- Cài mới trên Theme XD: mặc định dùng mẫu Tin tức / Bài viết của theme. Web đang chạy giữ nguyên.
- Hết thẻ `<main>` lồng nhau trên Theme XD; giá xe dạng số hiện `689.000.000đ`.

**Sửa lỗi khác**
- Khôi phục bản sửa font 3.4.3 bị mất ở 3.4.4 (CSS lại gọi "Be Vietnam Pro" dù không tải font).
- `[xd_uu_dai]` có CSS trong plugin, popup đóng được bằng Esc. Web đã tự viết CSS `.xd-uudai-*` (CSS toàn site, Theme XD, Customizer) thì không nạp.
- Favicon của plugin không còn bị Site Icon của WordPress đè.
- `[xd_news]` theo màu ở trang Design.

**Gộp từ nhánh `xd-extra-3.4.4-dong-bo`**
- Chưa đặt màu ở Design thì template bài viết, Page XD và `[xd_lien_he]` theo màu Elementor; trang Design điền sẵn màu này.
- Trang "CSS toàn site" cảnh báo CSS font cũ dễ gây lỗi, kèm số dòng. Chỉ báo, không tự sửa.

## 3.4.4
**Cải thiện & Sửa lỗi**
- Tự động né nút Chat AI (Vĩnh XD Chatbot, Messenger, Tawk, Crisp...) cho nút Lên đầu trang (`#xd-back-to-top`) ở cả SSR PHP lẫn JS đo DOM thực tế, tránh hoàn toàn tình trạng nút lên đầu trang đè hoặc bị kẹt phía sau nút chat và bong bóng chào.
- Thu gọn kích thước `#xd-back-to-top` thanh thoát hơn (48×48px Desktop, 44×44px Mobile) và hạ `z-index` xuống `99980` để không đè lên cửa sổ chat khi mở.

## 3.4.3
**Sửa lỗi**
- Lỗi font tiếng Việt khi ô font ở XD Extra → Design để trống: CSS gọi "Be Vietnam Pro" nhưng plugin không tải font này. Nay để trống thì dùng font của web: tiêu đề theo font tiêu đề, phần còn lại theo font chữ thường.
- Áp dụng cho template bài viết, template lưu trữ, nút Gọi / Zalo, nút nhấp nháy mobile, `[xd_news]`, `[xd_lien_he]`. Có nhập font ở Design thì vẫn dùng font đó như cũ.
- Trang Coming Soon dùng font hệ thống.

## 3.4.2
**Sửa lỗi**
- Tương thích **WordPress 7.2+**: bật lại `wp_kses_force_legacy_parser` (`__return_true`, priority 99) để khắc phục lỗi JetEngine WYSIWYG và các plugin cũ không `wp_unslash()` làm hỏng thẻ `<img>` / thuộc tính HTML (`&quot;`, mất `https:`) khi lưu bài.

## 3.4.1
**Mới**
- Cho phép tick ẩn luôn menu **XD Hide** (`xd-hide`) trong danh sách *2. Ẩn Menu Admin* (sau khi ẩn vẫn truy cập trực tiếp bằng URL `wp-admin/admin.php?page=xd-hide`).

## 3.4.0
**Thay đổi**
- Tách toàn bộ module chống clone, chặn backup/file manager, khóa sửa file, chặn bot tải web, khóa tên miền, bảo vệ RSS và `includes/guard-core.php` khỏi XD Extra (chuyển sang quản lý tập trung tại Vĩnh XD Connector từ v1.4.0).
- Trang **XD Hide** giữ gọn nhẹ 3 chức năng giao diện quản trị: Ẩn Plugin, Ẩn Menu Admin, CSS Admin và tab Shortcodes.
- Không xóa các `wp_options` bảo mật cũ trong DB để bảo toàn cấu hình khi nâng cấp.

## 3.3.0
**Mới – module "CSS tùy chỉnh"** (`includes/post-css.php`, bật/tắt ở XD Extra → Cài đặt, mặc định bật)
- Meta box "CSS riêng cho trang này" cho mọi post type public (trừ attachment, elementor_library); filter `xd_post_css_post_types`. Lưu meta `_single_add_custom_css` (cùng key WP Add Custom CSS). Nonce, `edit_post`, bỏ qua autosave/revision, giữ dấu `\`, ô trống thì xoá meta.
- Trang "CSS toàn site" (Chèn Mã Nhúng → CSS toàn site), option `xd_global_css` (autoload). Thay cho ô "CSS Tùy Chỉnh" cũ.
- Lần đầu chạy: lấy CSS từ `xddb_global_css`, nếu trống thì từ `wpacc_settings['main_custom_style']`; nội dung ô `xd_custom_css` cũ được nối vào cuối.
- In inline trong `<head>` (wp_head 100): `#xd-global-css`, rồi `#xd-post-css` trên trang đơn. Lọc `</style`, `<script`; `&gt;` → `>`.
- Trình soạn có tô màu cú pháp (CodeMirror của WordPress) cho cả 2 ô.
- Guard `XD_POST_CSS_LOADED`: plugin nào nạp module trước thì chạy, bản còn lại nhường.


## 3.2.0
**Mới**
- [xd_lien_he] thiết kế lại: bản đồ nền + thẻ thông tin & form nổi; nút Gọi ngay / Chat Zalo / Chỉ đường; giờ làm việc; bản đồ chỉ tải khi bấm (ban_do="click|luon|tat"). CSS trong plugin, màu theo Design.
- Nút liên hệ nổi + nút lên đầu trang: khoảng cách dưới riêng cho Desktop và Mobile.
- Chống backup/clone: mu-plugin XD Guard (chạy trước mọi plugin, vẫn chặn khi XD Extra tắt), chặn cài (cả upload zip) và kích hoạt, ẩn khỏi tìm kiếm plugin, tắt Công cụ → Xuất dữ liệu, danh sách plugin được phép, bỏ qua tạm bằng XD_ALLOW_BACKUP.
- Chặn phần mềm tải cả website (HTTrack, wget, Scrapy, headless...), khoá tên miền (chống site nhái proxy/iframe), bảo vệ RSS, nhật ký chặn.
- Paste as Text hoạt động thật; tab Shortcodes có hướng dẫn.

**Sửa lỗi**
- Trang Kích thước ảnh: form lồng nhau làm "Lưu danh sách"/"Xóa" sai; kích thước mới không hiện ngay.
- WebP: không còn ghi đè ảnh cùng tên; ảnh WebP không bị nén lại nếu không cần thu nhỏ.
- [xd_uu_dai]: chữ hoa tiếng Việt (mb_strtoupper), tháng theo múi giờ WordPress, bỏ onclick inline.
- Chống copy: không còn chặn copy/dán trong ô nhập liệu.
- Lõi XD Guard nạp 2 lần an toàn.

**Tối ưu**
- Tách 1.300 dòng thành module (includes/, admin/).
- CSS/JS chỉ nạp khi cần; CSS shortcode nạp ở <head> (hoặc inline 1 lần) → không giật layout.
- Hiệu ứng nút dùng transform (không bắt trình duyệt tính lại layout); cuộn passive; tôn trọng prefers-reduced-motion.
- Template bài viết: 1 truy vấn bài liên quan thay vì 2, ảnh có srcset/width/height, ảnh đại diện fetchpriority=high, bỏ ảnh placehold.co, bỏ Font Awesome, breadcrumb có schema, màu theo Design.
- Bỏ !important trong CSS nút; Google Font bỏ độ đậm 300.

**Gỡ bỏ**
- Bộ cập nhật từ vinhxd.com (thêm Update URI: false để WordPress.org không đè bản cập nhật).
- includes/custom-functions.php, tab log chặn login cũ, script sticky không dùng.
