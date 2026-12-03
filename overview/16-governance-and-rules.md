# 16. Governance Rules (No Auto-Decisions, AI Developer Rules)

67. DATA INTEGRITY

Hệ thống phải đảm bảo:

Không xuất kho vượt quá logic được phép.
Không làm mất source.
Không làm mất payment history.
Không làm mất debt history.
Không làm mất inventory movement.
Không xóa transaction quan trọng tùy tiện.
68. KHÔNG TỰ ĐỘNG HÓA NHỮNG GÌ CHƯA CÓ BUSINESS RULE

Nếu requirement chỉ nói:

"Cảnh báo thiếu hàng"

thì không được tự hiểu thành:

"Tự động tạo Purchase Order."

Nếu requirement chỉ nói:

"Đề xuất source"

thì không được tự hiểu thành:

"Tự động khóa source và không cho nhân viên thay đổi."

Nếu requirement chỉ nói:

"Hiển thị giá gần đây"

thì không được tự hiểu thành:

"Tự động sử dụng giá gần đây."

69. BUSINESS DECISION VS SYSTEM DECISION
Business Decision

Do Product Owner quyết định.

Ví dụ:

Khách này bán giá bao nhiêu?
System Decision

Hệ thống có thể hỗ trợ bằng rule đã được xác nhận.

Ví dụ:

Nếu selling_price = 0
→ đề xuất cost × 110%
Employee Decision

Nhân viên quyết định khi nghiệp vụ cho phép.

Ví dụ:

Chọn source tôn.
70. AI DEVELOPER RULE

AI Developer phải:

Đọc document này trước khi code.
Đọc task được giao.
Hiểu business flow liên quan.
Không tự phát minh nghiệp vụ.
Không thay đổi business rule.
Không bỏ qua validation nghiệp vụ.
Không xóa transaction để giải quyết lỗi.
Không bypass inventory logic.
Không tự động hóa quyết định kinh doanh chưa được yêu cầu.
Viết test cho business flow.
Kiểm tra các trường hợp bình thường và ngoại lệ.
Báo Team Leader khi requirement chưa rõ.
71. KHI REQUIREMENT CHƯA RÕ

Nếu Developer/AI Developer gặp câu hỏi nghiệp vụ chưa được xác định:

STOP
    ↓
Mark task = BLOCKED
    ↓
Ask Team Leader
    ↓
Team Leader xác nhận với Product Owner
    ↓
Business Rule được quyết định
    ↓
Update documentation
    ↓
Continue development

Không được:

"Chắc là..."

hoặc:

"Tôi nghĩ nên..."

rồi tự triển khai thành business rule chính thức.

72. QUY TẮC VỀ THAY ĐỔI NGHIỆP VỤ

Business rule có thể thay đổi trong tương lai.

Khi thay đổi:

Product Owner Decision
        ↓
Team Leader Analysis
        ↓
Update Business Documentation
        ↓
Update Task / Specification
        ↓
Developer Implementation
        ↓
Regression Test

Không thay đổi business rule chỉ bằng cách sửa code.

