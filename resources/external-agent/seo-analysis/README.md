# Module SEO Analysis

Phân tích SEO website bằng dữ liệu thật của SEO-OPS: bài viết, từ khóa, topic, điểm audit, liên kết nội bộ/ngoài, Content Project. AI tự phân tích và tư vấn; SEO-OPS chỉ cung cấp dữ liệu có nguồn gốc rõ ràng. Module này **chỉ đọc**, không sửa gì trên SEO-OPS.

Bạn chỉ cần đọc cột **Cách sử dụng** rồi ra lệnh cho AI bằng câu tương tự.

## Chức năng

| Chức năng | Prompt | Cách sử dụng |
|---|---|---|
| Tổng quan website | [site-overview.md](site-overview.md) | Tổng quan SEO website congtybalo.com |
| Chọn bài cần cải thiện | [article-improvement.md](article-improvement.md) | Bài nào điểm SEO thấp nhất cần sửa trước? |
| Phân tích từ khóa / topic | [keyword-topic-analysis.md](keyword-topic-analysis.md) | Từ khóa "balo laptop" đang gắn bài nào, topic nào? |
| Phân tích liên kết | [link-analysis.md](link-analysis.md) | Kiểm tra liên kết nội bộ của website |
| Xuất danh sách lớn | [dataset-export.md](dataset-export.md) | Liệt kê 200 bài đã xuất bản |
| Phân tích rồi tạo/gen bài | [improve-via-content-project.md](improve-via-content-project.md) | Phân tích website, chọn bài cần cải thiện rồi gen lại |

Quyền cần có:

- Mọi chức năng phân tích: `seo:analysis:read`.
- Gen lại bài sau khi phân tích: thêm `prompt:read`, `project:read`, `article:result:write` (xem module [Content Project](../content-project/README.md)).

## Dành cho AI Agent

1. Chọn đúng một dòng trong bảng **Chức năng**.
   - "tổng quan", "tình trạng SEO", "website đang thế nào" → `site-overview.md`.
   - "bài yếu", "điểm SEO thấp", "bài cần tối ưu", "tài sản mạnh nhất", "điểm cao nhất" → `article-improvement.md`.
   - "từ khóa", "keyword", "topic", "chủ đề", "bao phủ", "coverage", "gắn bài nào" → `keyword-topic-analysis.md`.
   - "liên kết nội bộ", "internal link", "liên kết ngoài", "external link" → `link-analysis.md`.
   - "liệt kê / xuất N bài" với N > 100, hoặc "JSONL", "toàn bộ danh sách" → `dataset-export.md`.
   - Phân tích **rồi** gen, gen lại, tạo bài hoặc Content Project → `improve-via-content-project.md`.
   - "kiểm tra bài <ID>" (đối chiếu quy tắc prompt) thuộc module Content Project (`../content-project/audit-article.md`), không thuộc module này.
2. Đọc [SKILL.md](SKILL.md) — nguồn duy nhất cho tool contract, ý nghĩa evidence, quy tắc phân tích và bảo mật của module.
3. Đọc file Prompt của dòng đã chọn và thực hiện theo đó.
4. Bộ hướng dẫn không chứa dữ liệu website. Mọi số liệu phải lấy trực tiếp từ MCP.
