# 18. Definitions, Examples & Final Principle

76. DEFINITION OF BUSINESS CORRECTNESS

Một chức năng được coi là đúng nghiệp vụ khi:

Thực hiện đúng business rule.
Không làm sai dữ liệu tồn kho.
Không làm sai công nợ.
Không làm sai số tiền.
Không làm mất source.
Không làm mất lịch sử.
Xử lý đúng trường hợp bình thường.
Xử lý đúng trường hợp partial.
Xử lý đúng trường hợp thiếu hàng.
Có audit khi cần.
Không tự động quyết định ngoài phạm vi business rule.
77. EXAMPLE — COMPLETE SALES FLOW

Ví dụ khách hàng mua:

Customer:
Nguyễn Văn A

Product:
Tôn 9 sóng

Quantity:
100m

System kiểm tra:

Available:
70m

Shortage:
30m

System cảnh báo.

Nhân viên vẫn có thể tạo Sales Order.

Sau đó:

Sales Order
100m

Nhân viên tạo:

Delivery 1
70m

Xác nhận Delivery:

Inventory -70m

Sau khi có thêm hàng:

Delivery 2
30m

Xác nhận:

Inventory -30m

Tổng:

Delivered = 100m
78. EXAMPLE — PURCHASE FLOW

Doanh nghiệp đặt:

200 cây sắt

Tạo:

Purchase Order = 200

Inventory:

Không thay đổi

Supplier giao:

100 cây

Create Receiving:

100 cây

Inventory:

+100

Supplier giao tiếp:

100 cây

Receiving:

+100

Inventory:

Total = 200
79. EXAMPLE — CUSTOMER PAYMENT

Order:

100,000,000đ

Customer trả:

30,000,000đ

Remaining:

70,000,000đ

Sau đó trả:

20,000,000đ

Remaining:

50,000,000đ

Sau cùng:

50,000,000đ

Remaining:

0

80. EXAMPLE — WAREHOUSE TRANSFER

Source:

C001

Kho A:

100m

Transfer:

20m

Sau transfer:

Kho A:
80m

Kho B:
20m

Source ở Kho B:

C001
81. EXAMPLE — CUSTOMER RETURN

Customer đã nhận:

100m

Customer trả:

10m

System:

Return = 10m

Inventory:

+10m

Source:

New Return Source

Công nợ/tiền khách:

Adjusted according to return transaction

82. EXAMPLE — PROCESSING

Nguồn:

C001

Tôn nguyên liệu:

100m

Gia công:

20m

Tạo:

Tôn 9 sóng
20m

Traceability:

Tôn 9 sóng
    ↓
C001

Giá vốn:

Inherited from C001

Không cộng chi phí gia công vào cost trong V1.

83. FINAL BUSINESS PRINCIPLE

Phần mềm này được xây dựng để phản ánh hoạt động thực tế của doanh nghiệp.

Nguyên tắc cao nhất:

BUSINESS RULES COME FIRST.

Nói cách khác:

Business
   ↓
Specification
   ↓
System Design
   ↓
Code

Không được đi theo hướng:

Code dễ làm
   ↓
Ép business phải hoạt động theo code

Khi business chưa được xác định rõ:

DO NOT GUESS
DO NOT INVENT
ASK TEAM LEADER

Product Owner quyết định nghiệp vụ.

Team Leader/Product Architect chuyển nghiệp vụ thành specification.

Developer/AI Developer triển khai specification.
