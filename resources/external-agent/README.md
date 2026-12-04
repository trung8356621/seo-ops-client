# Bộ hướng dẫn SEO-OPS External Agent

Bộ hướng dẫn này giúp AI bạn đang dùng (Claude, ChatGPT, Cursor, … — loại có hỗ trợ MCP) làm việc trực tiếp với SEO-OPS: gen bài viết SEO, gen tiếp phần còn dở, gen lại bài, kiểm tra bài và phân tích SEO website.

Bạn **không cần** biết lập trình, tên công cụ hay viết JSON. Chỉ cần ra lệnh bằng câu bình thường, ví dụ: "Gen bài tháng 9/2026".

AI tự viết bài bằng model của nó. SEO-OPS cung cấp prompt, dữ liệu dự án, phân quyền và lưu kết quả.

## 1. Chuẩn bị: lấy MCP Server URL và API Key

1. Đăng nhập SEO-OPS, mở **Kết nối API**.
2. Tạo hoặc mở một kết nối **External Agent**.
3. Sao chép **MCP Server URL**. Địa chỉ của hệ thống bạn là:

   `%%MCP_SERVER_URL%%`

4. Sao chép **API Key** của kết nối. API Key chỉ hiển thị **một lần** khi tạo hoặc khi bấm **Cấp lại Key**. Nếu bị mất, hãy cấp lại key mới.
5. Chọn **phạm vi quyền** phù hợp:
   - Chỉ kiểm tra bài (chỉ đọc): `prompt:read` và `project:read`.
   - Gen bài và lưu kết quả: thêm `article:result:write`.
   - Phân tích SEO website (chỉ đọc): `seo:analysis:read`. Quyền này không tự bật; hãy tick khi muốn AI phân tích dữ liệu website.

## 2. Kết nối AI với SEO-OPS

1. Thêm SEO-OPS vào AI như một **MCP server** (kiểu Streamable HTTP):
   - URL: MCP Server URL ở trên.
   - Xác thực: header `Authorization: Bearer <API Key của bạn>`.

   Mỗi nền tảng AI có cách cấu hình MCP khác nhau (mục Connectors, MCP Servers, Integrations, …). Hãy dùng đúng cách mà nền tảng của bạn hỗ trợ.
2. Đưa bộ hướng dẫn cho AI, chọn một trong hai cách:
   - Gửi cho AI **Agent Context URL**: `%%AGENT_CONTEXT_URL%%`. AI tự đọc danh mục tài liệu và các file Markdown online. Địa chỉ này công khai, không chứa API Key.
   - Hoặc tải lên nguyên file `seo-ops-external-agent.zip`, hoặc giải nén rồi tải lên các file bên trong (giữ nguyên thư mục).

Lưu ý: việc tải ZIP lên **không tự động cài** Skill hay MCP trên mọi nền tảng. Nếu nền tảng của bạn chưa hỗ trợ MCP, AI sẽ báo rõ là không thể kết nối SEO-OPS, thay vì tự bịa kết quả.

## 3. Khởi tạo

Gửi câu sau cho AI:

> Hãy đọc AGENTS.md trong bộ hướng dẫn SEO-OPS tôi vừa cung cấp. Sử dụng các Skill và Prompt tương ứng với yêu cầu của tôi. Chưa thực hiện công việc nào cho đến khi tôi giao nhiệm vụ.

AI sẽ xác nhận đã đọc và liệt kê các việc có thể làm. Nên bắt đầu bằng: "Kiểm tra kết nối SEO-OPS".

## 4. Ra lệnh bằng ngôn ngữ tự nhiên

Ví dụ:

- Kiểm tra kết nối SEO-OPS.
- Gen bài tháng 9/2026.
- Gen tiếp tháng 9/2026.
- Gen Content Project 901.
- Gen lại bài 4239.
- Gen lại các bài 4239, 4240, 4241.
- Kiểm tra bài 4239.
- Tổng quan SEO website congtybalo.com.
- 10 bài điểm SEO thấp nhất cần sửa trước?
- Phân tích website, chọn bài cần cải thiện rồi gen lại.

AI tự chọn chức năng phù hợp. Nếu thiếu thông tin bắt buộc (ví dụ chưa nói tháng nào), AI sẽ hỏi lại.

## 5. Các module được hỗ trợ

| Module | Dùng để | Hướng dẫn |
|---|---|---|
| Content Project | Gen bài, gen tiếp, gen lại và kiểm tra bài của Content Project | [content-project/README.md](content-project/README.md) |
| SEO Analysis | Phân tích dữ liệu SEO website (chỉ đọc), chọn bài cần cải thiện rồi chuyển sang Content Project | [seo-analysis/README.md](seo-analysis/README.md) |

## 6. Bảo mật API Key

- API Key giống như mật khẩu. **Không** dán API Key vào nội dung chat, file chia sẻ hay bài viết. Chỉ nhập vào phần cấu hình MCP của nền tảng AI.
- Bộ hướng dẫn này **không chứa** API Key hay mật khẩu nào.
- Mỗi AI/người dùng nên có một kết nối External Agent riêng, chỉ cấp quyền cần thiết.
- Nếu nghi ngờ lộ key: vào SEO-OPS bấm **Thu hồi Key** hoặc **Cấp lại Key** ngay.
- AI không thể xuất bản, xóa bài hay sửa prompt, cài đặt site qua kết nối này.

## 7. Cập nhật bộ hướng dẫn

Khi SEO-OPS cập nhật tài liệu, bạn không cần tải lại thủ công. Chỉ cần nói với AI: "Kiểm tra bản mới của bộ hướng dẫn SEO-OPS". AI sẽ mở lại Agent Context URL và so sánh mã phiên bản (`content_sha256`). Nếu mã đã đổi, AI đọc lại các file thay đổi hoặc tải ZIP mới.
