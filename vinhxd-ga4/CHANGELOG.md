# XD Analytics – Changelog

## 1.18.0

### Kết nối Google 1 bấm qua cổng XD Connect
- Thêm trang **XD Analytics → Kết nối Google** (Wizard 3 bước):
  1. **Kết nối**: bấm "Kết nối Google" 1 lần, hoặc bấm "Gửi link cho chủ tài khoản" để tạo liên kết mời dùng 1 lần (hiệu lực 24 giờ, có nút sao chép & gửi qua Zalo), hoặc chế độ cấp quyền bằng email Service Account dùng chung.
  2. **Chọn tài sản tự động theo tên miền**: tự động lấy danh sách GA4 (`accountSummaries` + `dataStreams`), Search Console (`sites.list`) và Google Ads (`listAccessibleCustomers` + GAQL `customer_client` hiển thị tên tài khoản & tự điền `login-customer-id` cho MCC).
  3. **Sức khỏe kết nối**: đèn xanh/vàng/đỏ cho GA4 / Search Console / Ads, hiển thị email đã kết nối, cảnh báo quyền còn thiếu (nút "Cấp thêm quyền"), nút "Kiểm tra kết nối" và "Ngắt kết nối".
- Thêm lớp `Vinhxd_GA4_Google_Auth`: nguồn token chung cho GA4, Search Console và Google Ads; cache access token 50 phút (mã hoá bằng `wp_salt()`); phát hiện thu hồi quyền (`reconnect_required`) để hiện thông báo wp-admin & cảnh báo trong email báo cáo.
- Thêm endpoint `GET /wp-json/xd-analytics/v1/connect-challenge` để chứng minh quyền sở hữu tên miền khi đăng ký với cổng XD Connect.
- Hỗ trợ chế độ **MCC Proxy** (tài khoản Ads con dưới MCC của Vĩnh XD đi qua `/proxy/ads/*` trên cổng, không bao giờ gửi token MCC xuống web khách).
- **Tương thích ngược 100%**: website đang chạy 1.17 với Service Account JSON / Google Ads OAuth riêng vẫn hoạt động bình thường không cần cấu hình lại.

### Tích hợp Google Search Console (chỉ đọc)
- Thêm lớp `Vinhxd_GA4_GSC_Client` (`webmasters.readonly`), cache 12 giờ (không cache lỗi API).
- Trang **Phân tích khách & QC** thêm thẻ **🔍 SEO → lead (28 ngày)**: ghép lượt click SEO theo trang với số lead nguồn `Google (tự nhiên)` trong Nhật ký, kèm tỷ lệ chuyển đổi, top từ khóa và cảnh báo trang giảm > 40% click so với kỳ trước.
- Hộp **Thống kê bài viết / trang xe** thêm khu vực Search Console 28 ngày (Click, Hiển thị, CTR, vị trí trung bình + 5 từ khóa hàng đầu).
- **Email báo cáo tự động** thêm dòng tóm tắt Search Console (tổng click, ±%, trang tăng/giảm mạnh nhất) và cảnh báo trang giảm > 40% click.

### Gộp module Traffic AI (từ nhánh 1.15.0 trên diadiembaoloc.net)
- Hợp nhất đầy đủ trang **XD Analytics → Traffic AI**: theo dõi lượt truy cập từ các trợ lý AI (ChatGPT, Gemini, Perplexity, Claude, Copilot, DeepSeek, Grok...) và lượt bot AI crawl (GPTBot, ClaudeBot, PerplexityBot...) hoạt động tốt cả khi bật cache trang (JS beacon + fallback server, không lưu IP).

## 1.17.0

### Vĩnh XD AI Chatbot Ô tô (1.5.x)
- Khách để lại SĐT trong chatbot (gõ số trong chat hoặc form nhỏ) được ghi vào Nhật ký với hành động riêng **"Chatbot"**: nhu cầu (báo giá / lăn bánh / trả góp / khuyến mãi / lái thử / đặt cọc / tư vấn), xe, nguồn (gclid / utm / Facebook), từ khóa Google Ads thừa hưởng từ lượt vào cùng IP, mã thiết bị + hành trình. Link "💬 Khách chat #ID" mở SĐT + lịch sử chat.
- Phễu chatbot: mở khung chat → nhắn tin / bấm gợi ý → để lại SĐT (bước cuối ghi phía server).
- **Đồng bộ trạng thái 3 bên**: Nhật ký chuyển đổi ⇄ Chatbot – Khách ⇄ bản chép bên Khách hàng của Ô tô. Lưu ở Chatbot – Khách đồng bộ ngay; đổi trực tiếp trong bảng chatbot được đọc lại khi mở Nhật ký / Phân tích / gửi email.
- Trang Phân tích có thẻ **🤖 Chatbot**: lượt mở chat, bắt đầu nhắn, để SĐT, số cuộc chat AI và số tin trung bình, khách hỏi về gì, xe được hỏi nhiều.
- Nút gọi / Zalo trong khung chat được ghi với tên chuyển đổi "Chatbot". Thẻ thống kê, email báo cáo tính thêm lead chatbot.

### VinhXD Ô tô 4.0
- **Sửa ghi trùng lead**: 4.0 có sẵn đoạn tự ghi vào XD Analytics trên cùng hook → XD Analytics gỡ đoạn đó và dùng bản ghi đầy đủ của mình (trước đây mỗi lead thành 1 dòng "Lượt = 2").
- Nhận popup `[data-vxo-modal]`, form `[data-vxo-form]`, nút `[data-vxo-lead]` / `#vxo-…` / `.baogiaxd`, bảng tính `[data-vxo-calc]`, sự kiện `vxo:lead`; loại yêu cầu mới "Liên hệ", "Tính lăn bánh".
- Không gửi thêm `generate_lead` cho 4.0 (4.0 đã tự gửi GA4 / Google Ads) để tránh đếm đôi.
- Lead của 4.0 / chatbot được bổ sung dữ liệu trình duyệt bằng cách khớp lead mới nhất cùng IP trong 3 phút (trình duyệt không cần biết mã lead).

## 1.16.0

### Tương thích VinhXD Ô tô (3.x)
- Form báo giá / trả góp / lái thử của VinhXD Ô tô được ghi vào Nhật ký chuyển đổi ngay phía server (hook `vinhxd_lead_created`): loại yêu cầu, xe quan tâm, nguồn (gclid / utm), chiến dịch; tự thừa hưởng từ khóa Google Ads từ lượt vào gần nhất cùng IP.
- Trình duyệt bắt sự kiện `xd_lead` để bổ sung mã thiết bị, hành trình và tín hiệu nghi vấn cho đúng lead đó (khớp lead_id + IP).
- **Trạng thái đồng bộ 2 chiều** với Xe → Khách hàng (Mới ⇄ Mới, Đã liên hệ ⇄ Đã gọi, Hẹn xem xe ⇄ Hẹn, Đã chốt ⇄ Đã chốt, Không chốt/Rác → Không mua). Cột Nhật ký có link "👤 Khách #ID" mở thông tin khách.
- Gửi sự kiện GA4 `generate_lead` khi gửi form thành công (tắt được nếu dùng GTM).

### Thời điểm & hành vi khách (trang mới: Chuyển Đổi → Phân tích khách & QC)
- Bản đồ lead theo thứ × giờ + "giờ vàng" để xếp ca trực.
- Hiệu quả quảng cáo theo khung giờ, gợi ý tăng/giảm giá thầu (Ad schedule).
- Hành trình trước khi liên hệ: lần ghé thứ mấy, số ngày cân nhắc, số trang xem; tỷ lệ khách quay lại → gợi ý remarketing.
- Nguồn đầu tiên → nguồn lúc liên hệ (kênh "gieo" vs kênh "chốt"). Ghi nhận gbraid/wbraid (Ads trên iOS), fbclid, utm, TikTok.
- Lead theo loại yêu cầu và theo xe, kèm tỷ lệ chốt.
- Phễu form: mở popup (khách bấm / tự hiện) → bắt đầu điền → gửi, tỷ lệ bỏ dở. Hỗ trợ form VinhXD Ô tô, Contact Form 7, Fluent Forms, Elementor.
- Số trang khách dùng bảng tính dự toán lăn bánh / trả góp.
- Từ khóa tìm kiếm trên web và từ khóa tìm không ra kết quả.

### Chất lượng quảng cáo & click tặc
- Biểu đồ theo ngày: lượt vào bình thường / nghi vấn / lead từ Google Ads.
- Nhận xét từng từ khóa: Ra khách chốt · Nhiều nghi vấn · Toàn lead rác · Nên phủ định.
- Hiệu quả theo thiết bị; hiệu quả các IP đã chặn (còn vào lại từ quảng cáo hay không).
- Email báo cáo thêm mục "Gợi ý hành động": giờ vàng, tỷ lệ bỏ dở form, từ khóa nên phủ định, tìm kiếm không có kết quả.

### Khác
- Lượt vào từ quảng cáo vẫn được ghi khi trang phục vụ từ cache (beacon từ trình duyệt, không đếm trùng).
- Sự kiện từ trình duyệt tự động (navigator.webdriver) không được tính.
- Bảng mới `wp_xd_event_daily` (chỉ đếm theo ngày, không lưu IP); bảng log thêm cột hành trình (tự nâng cấp).

## 1.15.0

### Nhật ký chuyển đổi chuyển sang database
- Log lưu trong bảng riêng `wp_xd_conv_log` (có index) thay cho file CSV: ghi/gộp/lọc luôn nhanh, không chậm dần theo dung lượng log.
- Tự chuyển dữ liệu CSV cũ vào bảng khi vào wp-admin (mỗi lần ~3.000 dòng); file cũ được đổi tên `*-da-chuyen-sang-db.csv` làm bản sao lưu.
- Trang Nhật ký: phân trang 50 dòng, lọc theo khoảng thời gian (hôm nay/7/30/90 ngày/toàn bộ), nguồn, trạng thái lead, tìm theo IP/từ khóa/ghi chú; nút **Xuất CSV** theo đúng bộ lọc (mở được bằng Excel).
- "IP vào nhiều lần" giờ đếm trong 7 ngày gần nhất (trước đây đếm trên toàn bộ log, dễ báo sai); tooltip nhắc IP mạng 4G dùng chung.
- Bản đồ thiết bị → IP chỉ ghi lại khi IP đổi hoặc sau 1 giờ (trước đây ghi DB ở mọi lượt xem trang).

### Trạng thái lead
- Mỗi lead (Gọi/Zalo/Form/Click) có trạng thái: Mới · Đã liên hệ · Hẹn xem xe/lái thử · Đã chốt · Không chốt · Rác/Spam, kèm ô ghi chú – lưu ngay trên bảng.
- Thẻ thống kê thêm "Đã chốt" và "Lead rác".
- Bảng **Hiệu quả theo từ khóa Google Ads**: lượt vào, lead, tỷ lệ, đã chốt, rác, nghi vấn – bấm từ khóa để lọc nhật ký.
- Cho phép sale (Editor) dùng trang nhật ký qua filter `vinhxd_ga4_log_capability` (nút Chặn IP/Xóa vẫn chỉ Admin).

### Tự xoá / ẩn danh log theo hạn
- Cài đặt thời hạn lưu (30/90/180/365/730 ngày, mặc định 180). Quá hạn: Visit bị xoá; lead được giữ để thống kê nhưng ẩn danh IP (x.x.x.0, IPv6 /48) và xoá device_id, gclid, referrer. Chạy WP-Cron mỗi ngày.

### Báo cáo tự động qua email
- Email tóm tắt hằng ngày (số liệu hôm qua) hoặc hằng tuần (7 ngày), chọn giờ gửi và nhiều người nhận.
- Nội dung: tổng liên hệ (so với kỳ trước), gọi/Zalo/form/click, lead chốt/rác/nghi vấn, số liệu GA4 (nếu đã kết nối), lead theo nguồn, từ khóa nổi bật, trang ra nhiều lead, IP nghi vấn.
- Nút "Gửi thử email báo cáo ngay" trong Cài đặt.

### Khác
- Thêm `uninstall.php`: mặc định giữ dữ liệu; bật "Xoá dữ liệu khi gỡ" để xoá bảng, cài đặt, post meta, thư mục log.

## 1.14.1 (hotfix bảo mật & ổn định – gộp trong 1.15.0)
- Sửa XSS ở hộp "Thống kê bài viết" (escape dữ liệu GA4).
- Lấy IP khách an toàn: chỉ tin `CF-Connecting-IP` từ Cloudflare, chỉ tin `X-Forwarded-For` qua proxy tin cậy; Cài đặt có mục "Proxy tin cậy" + hiển thị IP nhận diện.
- OAuth Google Ads có `state` chống CSRF; Client Secret không còn in ra HTML; secret không autoload.
- Giới hạn 30 lượt log / IP / 10 phút; sanitize cookie/POST; CSV xuất ra chống formula injection.
- Thư mục log: `.htaccess` Apache 2.2 + 2.4, `index.php`, tên file ngẫu nhiên.
- Dải IP Google tải bằng WP-Cron (không còn treo request khách tới 20 giây).
- Click gọi/Zalo gửi bằng `sendBeacon` (không mất log khi chuyển trang).
- Không cache lỗi GA4 API; Google Ads báo lỗi tiếng Việt khi Cloud project chưa có Explorer access.
- Thẻ "Tỷ lệ thoát" tăng hiển thị màu đỏ.
