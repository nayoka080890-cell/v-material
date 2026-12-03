# 01. Introduction & Philosophy

# 1. DOCUMENT PURPOSE

Tài liệu này mô tả toàn bộ nghiệp vụ của phần mềm quản lý bán hàng vật liệu xây dựng.

Mục tiêu của tài liệu:

- Giúp Product Owner hiểu phạm vi phần mềm.
- Giúp Team Leader hiểu nghiệp vụ cần triển khai.
- Giúp Developer hiểu doanh nghiệp đang hoạt động như thế nào.
- Giúp AI Coding Agent hiểu business rules trước khi viết code.
- Làm cơ sở để kiểm tra phần mềm có triển khai đúng nghiệp vụ hay không.

Đây là tài liệu về **BUSINESS**.

Tài liệu này không quy định:

- Framework.
- Programming language.
- Database engine.
- API implementation.
- UI framework.
- Folder structure.
- Coding style.

Các nội dung kỹ thuật được quy định trong các tài liệu khác.

---

# 2. BUSINESS CONTEXT

Doanh nghiệp kinh doanh vật liệu xây dựng.

Các nhóm hàng chính:

- Tôn.
- Sắt hộp.
- Sắt hình.
- Ván ép.
- Ván phủ phim.
- Ván xi măng.
- Phụ kiện.
- Các sản phẩm VLXD khác.

Doanh nghiệp có thể có:

- Nhiều cửa hàng.
- Nhiều kho.
- Nhiều nhân viên.
- Nhiều khách hàng.
- Nhiều nhà cung cấp.

Phần mềm phải hỗ trợ mô hình này.

---

# 3. MỤC TIÊU PHẦN MỀM

Phần mềm phải quản lý được chu trình:

```text
MUA HÀNG
    ↓
NHẬN HÀNG
    ↓
NHẬP KHO
    ↓
TỒN KHO
    ↓
GIA CÔNG
    ↓
BÁN HÀNG
    ↓
GIAO HÀNG
    ↓
THU TIỀN
    ↓
CÔNG NỢ

Ngoài ra:

CHUYỂN KHO
ĐIỀU CHỈNH TỒN
TRẢ HÀNG
THANH TOÁN NHÀ CUNG CẤP
AUDIT
BÁO CÁO

4. TRIẾT LÝ CỦA HỆ THỐNG

Phần mềm là công cụ hỗ trợ nhân viên.

Phần mềm phải:

Cung cấp thông tin.
Cảnh báo vấn đề.
Đề xuất phương án.
Ghi nhận quyết định của nhân viên.
Lưu lịch sử.

Phần mềm không được tự ý quyết định các vấn đề kinh doanh nếu chưa có business rule rõ ràng.

Ví dụ:

Thiếu hàng
    ↓
System cảnh báo
    ↓
Nhân viên quyết định xử lý

Không:

Thiếu hàng
    ↓
System tự động mua hàng

