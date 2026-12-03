# 02. Core Business Rules (BR-001..BR-012)

5. NGUYÊN TẮC BUSINESS CORE

Các nguyên tắc dưới đây là business rules quan trọng nhất của V1.

BR-001 — Giá vốn

Giá vốn sản phẩm dựa trên giá mua.

Không đưa vào giá vốn:

Điện.
Nhân công.
Chi phí vận hành.
Chi phí máy móc.
Chi phí dịch vụ.
Chi phí gia công.
BR-002 — Thuế

V1 chưa triển khai thuế.

Không được tự ý thêm logic thuế vào các nghiệp vụ V1 nếu chưa có specification.

BR-003 — Purchase Order không nhập kho

Tạo Purchase Order không làm tăng tồn kho.

Chỉ khi thực tế nhận hàng thì hàng mới được nhập kho.

BR-004 — Sales Order không xuất kho

Tạo Sales Order không làm giảm tồn kho.

Chỉ Delivery Note được xác nhận mới làm giảm tồn kho.

BR-005 — Thiếu hàng chỉ cảnh báo

Nếu số lượng cần bán lớn hơn tồn kho:

Hiển thị số lượng có.
Hiển thị số lượng thiếu.
Cảnh báo.

Không tự động:

Mua hàng.
Đặt hàng.
Hủy đơn.
Giảm số lượng.
Chọn nguồn thay nhân viên.
BR-006 — Giá bán linh hoạt

Nhân viên được thay đổi giá bán.

Giá hệ thống đề xuất chỉ là giá tham khảo.

BR-007 — Recent Selling Price

Nếu khách đã từng mua sản phẩm:

Hệ thống hiển thị giá bán gần đây.

Giá này chỉ mang tính tham khảo.

Không tự động ép nhân viên sử dụng giá cũ.

BR-008 — Customer bắt buộc

Sales Order bắt buộc có Customer.

Không có anonymous order trong V1.

BR-009 — Source Traceability

Những loại hàng yêu cầu quản lý nguồn phải giữ được source.

Đặc biệt:

Tôn.
Hàng gia công từ tôn.
Hàng chuyển kho.
Các loại hàng khác nếu business yêu cầu.
BR-010 — Return tạo source mới

Hàng khách trả lại kho được xem là một inventory source mới.

Không bắt buộc quay lại source ban đầu.

BR-011 — Transfer giữ source

Khi chuyển kho:

Warehouse A
    ↓
Transfer
    ↓
Warehouse B

Source hàng phải được giữ nguyên.

BR-012 — Audit

Các giao dịch quan trọng phải có lịch sử.

Không được xóa lịch sử chỉ để làm dữ liệu "đẹp".

