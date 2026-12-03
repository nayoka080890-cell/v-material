# 10. Payments & Debt

42. CUSTOMER PAYMENT

Customer có thể thanh toán:

Trước giao hàng.
Sau giao hàng.
Một phần.
Nhiều lần.
Một lần đầy đủ.

Ví dụ:

Order = 100m

Payment 1 = 30m
Payment 2 = 20m
Payment 3 = 50m

Tổng:

100m
43. PAYMENT ALLOCATION

Nhân viên có thể chọn order để phân bổ payment.

Ví dụ:

Customer pays:
50m

Allocate:
SO001 = 50m

Nếu không chọn order:

Auto allocation
        ↓
Oldest debt first
44. CUSTOMER RECEIVABLE

Công nợ khách hàng:

Total Receivable
    -
Payments
    -
Valid Adjustments
    =
Remaining Receivable

Các nghiệp vụ ảnh hưởng:

Sales.
Payment.
Return.
Adjustment hợp lệ.
45. SUPPLIER PAYMENT

Doanh nghiệp có thể thanh toán supplier:

Trước.
Một phần.
Nhiều lần.
Đầy đủ.

Công nợ supplier phải được cập nhật tương ứng.

45.1 SUPPLIER PAYMENT — TRẢ TRƯỚC (ĐẶT CỌC) VÀ HẠN THANH TOÁN

Supplier Payment có thể được ghi nhận trước khi nhận hàng (đặt cọc theo Purchase Order) hoặc sau khi nhận hàng (theo Purchase Receiving).

Mỗi khoản công nợ nhà cung cấp (theo PO hoặc theo Receiving) nên cho biết:

Tổng tiền phải trả.
Đã trả trước / đã thanh toán.
Còn phải trả (Remaining Payable).
Hạn thanh toán tiếp theo — ngày hẹn trả, do nhân viên nhập khi thỏa thuận với nhà cung cấp, không bắt buộc.

Ví dụ:

PO/Receiving tổng tiền = 60,000,000đ
Trả trước = 20,000,000đ
Còn phải trả = 40,000,000đ
Hạn thanh toán tiếp theo = 30/09/2026

Hạn thanh toán chỉ mang tính nhắc nhở/cảnh báo (ví dụ sắp đến hạn hoặc quá hạn), không tự động chặn nghiệp vụ nhập hàng hay thanh toán.

46. SUPPLIER PAYABLE

Công nợ nhà cung cấp:

Total Payable
    -
Supplier Payments
    =
Remaining Payable

46.1 CÔNG NỢ NHÀ CUNG CẤP — THEO TỪNG PO/RECEIVING VÀ TỔNG HỢP

Ngoài Remaining Payable tổng hợp theo Supplier (mục 46), hệ thống cần cho biết Remaining Payable theo từng Purchase Order/Receiving cụ thể, để nhân viên biết chính xác đơn nhập nào còn nợ bao nhiêu và khi nào đến hạn (mục 45.1).
