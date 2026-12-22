# Tính năng mua hàng (2026-12-22)

Mục đích của tool: thấy tin bán đồ mẹ và bé sớm nhất và liên hệ trước người khác.

| Bước | Tính năng | Code |
| --- | --- | --- |
| Lấy tin | Tự động crawl | `AutoCrawl`, `facebook:auto-crawl`, service `scheduler` |
| Hiểu tin | Tin bán / cần mua, giá, khu vực, loại đồ, shop | `PostAnalyzer`, `PostText` |
| Biết ngay | Săn đồ + báo Telegram / trình duyệt | `Watch`, `WatchMatcher`, `Telegram`, `public/js/feed.js` |
| Chốt | Chép tin nhắn và mở bài, gọi/Zalo, lưu, bỏ qua, chặn | `PostController`, `posts/_card.blade.php` |

## Tự động crawl

Mặc định **tắt**, bật ở `/settings`. Scheduler gọi mỗi phút; mỗi lần chỉ đưa vài group đến lượt vào hàng đợi (lâu
chưa crawl đi trước) nên các lượt được rải đều. Group có 2 lần gần nhất ≥ 70% bài mới (trong 2 giờ) được quét
dày gấp đôi; 3 lần gần nhất ≤ 10% bài mới thì thưa một nửa. Không chạy trong giờ nghỉ, không dồn thêm khi đã có
3 lượt đang chờ. Gặp `LOGIN_REQUIRED` / `CHECKPOINT` thì **tự tắt**, hiện cảnh báo trên mọi trang và báo Telegram.

## Phân tích tin (`PostAnalyzer`)

Luật regex, không dùng AI, nên có sai sót. Tin không xếp được nằm ở tab "Tất cả". Sửa luật xong phải chạy
`php artisan posts:analyze` để tính lại bài cũ. Test dùng câu thật: `tests/Unit/PostAnalyzerTest.php`.
Giá lưu theo khoảng (`price_min`–`price_max`) vì một tin thường bán nhiều món; bỏ qua tiền ship, cọc, giá mua ban đầu.
"Có vẻ là shop" = lời văn giống shop, hoặc cùng tên đăng ≥ 8 tin khác nhau trong 30 ngày (trừ người ẩn danh).

Tab "Đang mua" (`?tab=mua`) liệt kê tin tìm mua (`intent = buy`) để chào bán; nút ⚡ ở các tin này chép
`seller_message` thay cho `buyer_message` (sửa cả hai ở `/settings`). Săn đồ không báo tin tìm mua.

## Săn đồ

Từ khoá: dấu phẩy = hoặc; trong một cụm phải có đủ các chữ, không cần liền nhau, phân biệt dấu. Tin không ghi
giá/khu vực vẫn khớp. Chỉ báo tin đăng trong 6 giờ, mỗi nội dung một lần, tối đa 5 tin mỗi lượt crawl rồi gộp.
Token Telegram được mã hoá trong bảng `settings`, không hiện lại trên web và không ghi log.
Báo trên trình duyệt cần để tab mở; Chrome trên Android chỉ kêu, không hiện thông báo hệ thống.

## Dữ liệu

- `facebook_posts`: thêm `intent`, `price_min`, `price_max`, `area`, `categories`, `is_shop`, `user_status`
  (`saved`/`hidden`/`bought`), `listed_at` (= `posted_at`, hoặc lúc tool thấy lần đầu nếu Facebook không cho ngày;
  dùng để sắp xếp và lọc ngày).
- Bảng mới: `watches`, `post_watch`, `settings`, `blocked_authors` (chặn theo tên hiển thị vì không có ID).
- Bài trùng nội dung chỉ bị ẩn khi bản trước đó đăng trong vòng 7 ngày; đăng lại sau đó sẽ hiện lại.
