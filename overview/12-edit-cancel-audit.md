# 12. Edit, Cancellation & Audit

52. SALES ORDER EDIT

Sales Order có thể chỉnh sửa.

Ví dụ:

Quantity.
Product.
Price.
Customer.

Các thay đổi quan trọng phải audit.

53. TRANSACTION CANCELLATION

Có thể cần hủy transaction.

Tuy nhiên nếu transaction đã ảnh hưởng:

Inventory.
Payment.
Receivable.
Payable.

thì không được đơn giản xóa record.

Phải có nghiệp vụ hoàn tác/reversal phù hợp.

Mục tiêu:

Data integrity
+
Transaction history
54. AUDIT

Audit phải giúp biết:

WHO
WHAT
WHEN
BEFORE
AFTER
WHY

Ví dụ:

User:
Nguyễn Văn A

Action:
Change selling price

Before:
120,000

After:
125,000

Reason:
Customer negotiated

Time:
2026-xx-xx
