# Module Content Project

Gen bài viết SEO, gen tiếp, gen lại và kiểm tra bài của Content Project trong SEO-OPS.

Bạn chỉ cần đọc cột **Cách sử dụng** rồi ra lệnh cho AI bằng câu tương tự. AI tự chọn file hướng dẫn phù hợp.

## Chức năng

| Chức năng | Prompt | Cách sử dụng |
|---|---|---|
| Kiểm tra kết nối | [check-connection.md](check-connection.md) | Kiểm tra kết nối SEO-OPS |
| Gen bài theo tháng | [generator-bymonth.md](generator-bymonth.md) | Gen bài tháng 9/2026 |
| Gen theo Content Project | [generator-byproject.md](generator-byproject.md) | Gen Content Project 901 |
| Tiếp tục Generate | [generator-continue.md](generator-continue.md) | Gen tiếp tháng 9/2026 |
| Generate lại bài | [generator-regenerate.md](generator-regenerate.md) | Gen lại bài 4239 |
| Audit bài | [audit-article.md](audit-article.md) | Kiểm tra bài 4239 |

Thêm ví dụ:

- Gen lại nhiều bài: "Gen lại các bài 4239, 4240, 4241" → AI gen lại từng bài một, lần lượt.
- Gen tiếp theo Project: "Gen tiếp Content Project 901".
- Chỉ kiểm tra, không sửa: "Kiểm tra bài 4239, không thay đổi gì".

Quyền cần có:

- Kiểm tra kết nối: bất kỳ quyền nào.
- Audit bài: `prompt:read`, `project:read`.
- Gen bài / gen tiếp / gen lại: `prompt:read`, `project:read`, `article:result:write`.

## Dành cho AI Agent

1. Chọn đúng một dòng trong bảng **Chức năng** theo ý định của người dùng.
   - "gen tiếp", "tiếp tục", "làm tiếp", "continue" → `generator-continue.md` (không dùng `generator-bymonth.md` / `generator-byproject.md`).
   - "gen lại", "viết lại", "regenerate" + Article ID → `generator-regenerate.md`.
   - "kiểm tra bài", "audit", "review", "đánh giá bài" + Article ID → `audit-article.md` (chỉ đọc).
   - "kiểm tra kết nối", "test kết nối", "ping" → `check-connection.md`.
   - "gen bài tháng …" → `generator-bymonth.md`; "gen Content Project / project / dự án <ID>" → `generator-byproject.md`.
   - "Kiểm tra bài" có Article ID là audit; "kiểm tra kết nối" là check connection. Nếu không rõ, hỏi lại một câu ngắn.
2. Đọc [SKILL.md](SKILL.md) — nguồn duy nhất cho quy tắc nghiệp vụ, MCP tool contract, workflow, xử lý lỗi và bảo mật.
3. Đọc file Prompt của dòng đã chọn và thực hiện theo đó.
4. Prompt sinh nội dung (Outline, Vocabulary, Paid Writing) và quy tắc nghiệp vụ động luôn lấy trực tiếp từ MCP (`prompt.get`, `prompt.step_input`). Không có prompt sinh nội dung nào trong bộ hướng dẫn này.
