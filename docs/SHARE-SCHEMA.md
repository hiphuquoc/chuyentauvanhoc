# Ảnh chia sẻ và schema

Khi dán link vào ứng dụng nhắn tin, trình thu thập đọc thẻ Open Graph. `og:image` luôn là JPEG 1200×630 cùng tên miền trang: `/share-card.jpg`. Ảnh gốc được chuẩn hóa thành URL `http(s)` tuyệt đối, rồi mới ký bằng `APP_KEY` và chuyển sang JPEG.

Máy chủ chỉ lấy ảnh từ host của site, `SHARE_PUBLIC_ORIGIN`, host ảnh mặc định và `SHARE_ALLOWED_HOSTS`. Ảnh nằm trên đĩa được đọc trực tiếp. Nếu URL local trả HTML hoặc file chưa có trên máy local, bộ tạo thẻ thử cùng đường dẫn trên tên miền public. Ảnh mặc định kiểu `image-default`, URL trang chủ và ảnh placeholder không được dùng làm ảnh chia sẻ. Khi ảnh trang lỗi, thẻ lấy logo hoặc ảnh thật của site. JPEG đã tạo được lưu tại `storage/app/share-cards`. Lượt ghi cache lỗi vẫn trả JPEG, không trả HTML.

`og:site_name` lấy tên schema của site, không lấy slug `APP_NAME` hay tên miền.

`og:url` trùng canonical. Trang chủ ngôn ngữ mặc định không giữ hậu tố `/vi`. `og:type` là `website`, `article`, `product` hoặc `profile` theo loại trang. `article:published_time` chỉ xuất hiện khi `og:type` là `article`.

Khi SEO chưa có ảnh, hệ thống lấy ảnh của nội dung trang. Logo không bị cắt theo khung 1200×630: thẻ đặt logo nguyên khung trên nền thương hiệu. Khi trang không có ảnh thật, thẻ chia sẻ vẽ tên site bằng font Unicode trong `resources/fonts/DejaVuSans.ttf`. Ảnh sóng, icon và file trong thư mục `svg` không được dùng làm ảnh chia sẻ.

JSON-LD đi qua `App\Support\Schema\JsonLd` và `SchemaGraph`. Organization và WebSite khai báo một lần. Loại chính theo trang:

| Loại trang | Schema |
| --- | --- |
| Trang chủ, trang tĩnh | WebPage |
| Bài viết | Article hoặc BlogPosting |
| Danh sách, chuyên mục | CollectionPage và ItemList khi có mục |
| Doanh nghiệp | Organization của doanh nghiệp đó |
| Sản phẩm | Product, chỉ kèm Offer khi có giá thật |
| Tour | TouristTrip |
| Khách sạn | Hotel |
| Sự kiện | Event hoặc SportsEvent khi có ngày bắt đầu |
| Hỏi đáp | FAQPage khi trang có câu hỏi và câu trả lời |

Không khai báo điểm đánh giá, giá trang chủ hoặc CreativeWorkSeries giả.

Trong file Blade, khóa `@context` viết `@@context` để Blade không biên dịch thành chỉ thị context. JSON-LD đã render phải parse được và có `@context` là `https://schema.org`.

## Kiểm tra

1. Mở HTML trang, lấy `og:image`.
2. Tải URL đó và xác nhận `Content-Type: image/jpeg`, JPEG 1200×630, dung lượng lớn hơn ảnh nền trống.
3. Đọc JSON-LD và đối chiếu loại schema với loại trang.
4. Chạy `php artisan test --filter=Share`.

Ảnh chia sẻ lấy theo thứ tự: ảnh SEO, ảnh của nội dung (`file_cloud`, ảnh sản phẩm, ảnh bìa, ảnh thư viện), rồi ảnh mặc định của site. Ảnh chỉ được chọn khi đọc được trên đĩa, trên tên miền public, hoặc trên kho ảnh đã cho phép. Đường dẫn thư viện dạng tên file được ghép với địa chỉ kho ảnh của site. Trang không còn nội dung thì trả 404. Sitemap chỉ giữ URL còn bản ghi nội dung.

## Loại trang của site này

| Loại trang | Schema |
| --- | --- |
| Bài viết | Article |
| Chuyên mục | CollectionPage |
| Trang | WebPage |

Trang không còn nội dung trả 404, không chuyển về trang chủ. Trang 404 vẫn có ảnh chia sẻ JPEG và `noindex,follow`. Ảnh một màu hoặc gần như trống không được dùng làm ảnh chia sẻ. Ảnh dự phòng chỉ lấy từ đúng site, tên miền public hoặc kho ảnh của site đó. Ảnh dự phòng bỏ qua logo mang tên thương hiệu khác. Ảnh dự phòng chỉ nhận logo hoặc banner có tên của đúng site. Logo schema phải là logo đọc được của đúng site. Logo mẫu của site khác, logo đối tác và apple-touch-icon không được dùng. Mô tả mẫu kiểu “Viết 1 đoạn giới thiệu về bạn!” không được dùng làm mô tả chia sẻ. Khi tên thương hiệu khác tên miền, mô tả chia sẻ dùng tên thương hiệu thay cho tên miền.
