# Sitemap

`/sitemap.xml` là điểm nộp Google. Nếu toàn site vừa một file, đây là urlset. Nếu có nhiều nhóm, đây là sitemap index trỏ thẳng tới file lá `/sitemap/{nhóm}.xml` hoặc `/sitemap/{nhóm}_{trang}.xml`. Không còn tầng loại, ngôn ngữ, rồi phân trang.

Mỗi file lá tối đa 10000 URL và dưới 50 MB. Nhóm chỉ xuất hiện khi có ít nhất một URL. XML escape mọi giá trị, kể cả dấu `&`, và bỏ ký tự điều khiển XML không hợp lệ để một tiêu đề lỗi không chặn cả lượt công bố.

`php artisan sitemap:generate` ghi vào thư mục tạm, kiểm tra XML, rồi mới thay file đang phục vụ. Mỗi file lá được ghi ngay khi đủ số URL, không giữ toàn bộ nhóm trong bộ nhớ. Index được ghi sau cùng. Lượt lỗi hoặc lượt rỗng giữ nguyên bản cũ. Lệnh thử lại tối đa 3 lần và không chạy chồng. Scheduler gọi lệnh này mỗi ngày.

URL sitemap cũ chuyển 301 về `/sitemap.xml` sau khi bản phẳng đã được công bố. Trong lúc chưa generate, file cũ vẫn được phục vụ nếu còn trên đĩa.
