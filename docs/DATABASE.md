# Database — Facebook Post Monitor (Phase 2)

MySQL 8.4, InnoDB, charset `utf8mb4`, collation mặc định `utf8mb4_0900_as_ci`.

## Môi trường

| Dùng cho | Server | Database |
| --- | --- | --- |
| App + queue | MySQL 8.4 trong Docker (service `mysql`, 127.0.0.1:3307) | `crawler_mebe` |
| PHPUnit | cùng server | `crawler_mebe_test` |

- `phpunit.xml` ghim `DB_HOST=mysql` / `DB_DATABASE=crawler_mebe_test`; `tests/TestCase.php` từ chối chạy
  nếu kết nối khác (RefreshDatabase xoá mọi bảng).
- Hỗ trợ MySQL managed qua TLS vẫn còn trong code: đặt `MYSQL_ATTR_SSL_CA` = đường dẫn CA thì Laravel bật
  kiểm tra chứng chỉ server (`config/database.php`).
- Lịch sử: 2026-10-08 app chạy trên Aiven MySQL vài giờ rồi quay lại MySQL local theo yêu cầu. Trước khi đổi
  lại đã so checksum từng bảng: dữ liệu hai bên giống hệt, không cần copy. Database `crawler_mebe` trên Aiven
  không còn được dùng (có thể xoá service trên Aiven Console).

## Collation và tìm kiếm tiếng Việt

`utf8mb4_0900_as_ci` = **c**ase-**i**nsensitive (không phân biệt hoa thường) và **a**ccent-**s**ensitive
(phân biệt dấu). Cột `facebook_posts.content` được đặt collation này tường minh vì keyword search chạy
`LIKE` trên cột đó.

| Keyword | Khớp | Không khớp |
| --- | --- | --- |
| `BÁN` | "Bán xe đẩy" | "bạn ơi", "ban công" |
| `đồ cho bé` | "ĐỒ CHO BÉ" | — |
| `ban` | "ban công" | "Bán xe đẩy" |

Nếu dùng `utf8mb4_unicode_ci` (mặc định của Laravel) thì "bán" sẽ khớp cả "bạn" và "ban", gây nhiều
kết quả sai. Hệ quả của lựa chọn này: người dùng phải gõ đúng dấu ("bán", không phải "ban"). Đây là
quyết định cần xác nhận trước Phase 2.3.

## Bảng

Các cột và bảng cho việc mua hàng (2026-12-22): xem [SHOPPING.md](SHOPPING.md).

### `facebook_groups`

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `id` | bigint unsigned PK | |
| `facebook_group_id` | varchar(64), **unique** | ID group của Facebook (chuỗi số), không phải khoá ngoại |
| `name` | varchar(255) null | |
| `url` | varchar(500) | |
| `is_active` | boolean, default true, index | `crawl-all` chỉ lấy group active |
| `last_crawled_at` | timestamp null | |
| `created_at`, `updated_at` | timestamp | |
| `deleted_at` | timestamp null | Soft delete (Phase 2.2) |

### `facebook_posts`

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `id` | bigint unsigned PK | |
| `facebook_group_id` | bigint unsigned, FK → `facebook_groups.id`, `ON DELETE RESTRICT` | Tên theo convention Laravel cho model `FacebookGroup` |
| `facebook_post_id` | varchar(64) | ID bài viết của Facebook (chuỗi số) |
| `author_name` | varchar(255) null | |
| `content` | mediumtext null, `utf8mb4_0900_as_ci` | Bài Facebook tối đa ~63k ký tự → vượt 64KB của `TEXT` khi là UTF-8 |
| `content_hash` | char(64) null | SHA-256 của `ContentFingerprint::of(content)` (không phân biệt hoa/thường, dấu câu, emoji, khoảng trắng; **có** phân biệt dấu tiếng Việt). Null khi bài không có chữ. Model tự cập nhật khi `content` đổi; `PostImporter` tự đặt khi insert |
| `image_urls` | json null | Danh sách link ảnh `https://*.fbcdn.net` (≤ 10). Link có chữ ký, hết hạn; crawl lại sẽ làm mới |
| `post_url` | varchar(500) null | |
| `posted_at` | timestamp null, index | Lưu UTC |
| `checked_at` | timestamp null | Lần đầu bài được mở trên Facebook từ tool (`GET /posts/{id}/open`) → nhãn "✓ Đã check"; crawl lại không đổi cột này |
| `created_at`, `updated_at` | timestamp | |

Index:

- `UNIQUE (facebook_group_id, facebook_post_id)`: chống trùng bài giữa các lần crawl.
- `(facebook_group_id, posted_at)`: lọc theo group + sắp xếp mới nhất (đã kiểm tra bằng `EXPLAIN`:
  dùng index, backward index scan, không filesort).
- `(posted_at)`: lọc theo ngày / sắp xếp khi không lọc group.
- `(content_hash, id)`: tìm "có bài cùng nội dung được lưu trước không" để ẩn bài trùng trên `/posts`.

### `crawl_runs`

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `id` | bigint unsigned PK | |
| `facebook_group_id` | bigint unsigned, FK → `facebook_groups.id`, `ON DELETE RESTRICT` | |
| `status` | varchar(20), default `pending`, index | `pending`, `running`, `success`, `failed` (`App\Enums\CrawlRunStatus`) |
| `max_posts` | smallint unsigned null | Số bài mới nhất được yêu cầu (null = mặc định `CRAWLER_MAX_POSTS`) |
| `posts_found` | int unsigned, default 0 | |
| `posts_created` | int unsigned, default 0 | |
| `error_message` | text null | |
| `started_at`, `finished_at` | timestamp null | |
| `created_at`, `updated_at` | timestamp | |

## Quan hệ (Eloquent)

```text
FacebookGroup hasMany FacebookPost   ($group->posts)
FacebookGroup hasMany CrawlRun       ($group->crawlRuns)
FacebookPost  belongsTo FacebookGroup ($post->group)
CrawlRun      belongsTo FacebookGroup ($run->group)
```

Scope: `FacebookGroup::active()`. `FacebookPost::group()` và `CrawlRun::group()` dùng `withTrashed()` để
vẫn hiện tên group đã xoá.

## Xoá group

Xoá group là **soft delete** (`deleted_at`): group biến khỏi `/groups` và không được crawl nữa, còn posts
và crawl runs được giữ nguyên. Khoá ngoại `ON DELETE RESTRICT` chặn việc xoá cứng một group còn posts
hoặc crawl runs. Thêm lại cùng Facebook Group ID sẽ khôi phục group cũ, nên posts cũ gắn lại và chống
trùng vẫn hoạt động.

## Thời gian

Laravel chạy timezone `UTC`; mọi timestamp lưu UTC. Hiển thị và lọc theo ngày sẽ quy đổi sang
`Asia/Ho_Chi_Minh` (Phase 2.3).

## Database cho test

PHPUnit dùng database MySQL riêng `crawler_mebe_test` (tạo bởi `docker/mysql/init/01-test-database.sql`),
không dùng SQLite: `LIKE` của SQLite chỉ không phân biệt hoa thường với ký tự ASCII nên không kiểm thử
được tiếng Việt.

## Bài trùng nội dung (2026-12-08)

Cùng một bài thường được đăng vào nhiều group (và đăng lại nhiều lần), nên `/posts` chỉ hiện **một** bản.
Dữ liệu không bị xoá: các bản trùng vẫn nằm trong DB (và vẫn có ở `crawl_runs`), chỉ bị ẩn khi liệt kê.

- Quy tắc (`FacebookPost::scopeWithoutRepeatedContent`): một bài bị ẩn nếu, **trong chính kết quả đang lọc**,
  đã có bài cùng `content_hash` có `id` nhỏ hơn (được lưu trước). Bản được giữ ổn định, không đổi khi crawl thêm
  các bản sao về sau.
- Giới hạn group và khoảng ngày của bộ lọc được áp dụng cả cho "bài trước", nên lọc theo Group B vẫn thấy bài
  của B dù bản đã lưu trước nằm ở Group A; tương tự với ngày. Keyword không cần vì nội dung giống hệt thì
  khớp giống hệt.
- Bài không có chữ (chỉ ảnh, `content_hash` null) không bao giờ bị ẩn.
- Số "N posts" và phân trang tính trên danh sách đã loại bản trùng.
- Migration `2026_12_08_000001` thêm cột + index và tính `content_hash` cho dữ liệu cũ (dev: 3.420 bài, 17 s;
  445 bài bị ẩn). Khi sửa quy tắc chuẩn hoá trong `ContentFingerprint` phải tính lại hash cho dữ liệu cũ.
- Crawler Node cũng bỏ bài trùng nội dung, nhưng chỉ trong một lần crawl; phần xuyên group/xuyên lần crawl
  do lớp này xử lý.

## Hiệu năng tìm kiếm keyword (Phase 2.3)

Tìm keyword dùng `content LIKE '%…%'` (OR giữa các keyword), luôn qua binding. `LIKE` có `%` ở đầu không
dùng được index, nên MySQL quét toàn bảng (`EXPLAIN`: `type=ALL`) rồi sắp xếp. Lọc group/ngày và sắp xếp
khi không có keyword vẫn dùng index.

Với vài chục nghìn bài, cách này vẫn đủ nhanh. **Đề xuất khi dữ liệu lớn (chưa triển khai, cần xác nhận
vì thay đổi ngữ nghĩa tìm kiếm):** thêm `FULLTEXT(content)` và dùng
`MATCH(content) AGAINST('"xe đẩy" pass bán' IN BOOLEAN MODE)`. Khác biệt: FULLTEXT khớp theo **từ**,
không theo chuỗi con ("pass" không còn khớp "passs"), có độ dài từ tối thiểu (`innodb_ft_min_token_size`,
mặc định 3, nên "xe" bị bỏ qua nếu đứng riêng) và stopword; độ phân biệt dấu theo collation của cột.
