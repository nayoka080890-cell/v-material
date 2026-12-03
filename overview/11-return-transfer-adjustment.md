# 11. Return, Warehouse Transfer & Inventory Adjustment

47. CUSTOMER RETURN

Khách hàng có thể trả hàng.

Quy trình:

Customer
    ↓
Return
    ↓
Inventory In
    ↓
Money / Debt Adjustment
48. RETURN INVENTORY SOURCE

Hàng trả lại được đưa vào inventory như source mới.

Ví dụ:

Original:
C001

Customer returns:
10m

New inventory source:
RETURN-XXXX

Không bắt buộc quay lại C001.

49. RETURN MONEY

Khi trả hàng:

Có thể hoàn tiền.
Có thể giảm công nợ.
Có thể xử lý theo nghiệp vụ thanh toán phù hợp.

Kết quả tiền/công nợ phải phản ánh đúng giao dịch trả hàng.

50. WAREHOUSE TRANSFER

Chuyển kho:

Source Warehouse
    ↓
Transfer
    ↓
Destination Warehouse

Ví dụ:

Kho A
C001
100m

Transfer 20m

Kho A:
80m

Kho B:
20m

Source vẫn là:

C001
51. INVENTORY ADJUSTMENT

Điều chỉnh dùng khi:

System Stock != Actual Stock

Ví dụ:

System:
100

Actual:
98

Adjustment:
-2

Phải lưu:

Before.
Adjustment.
After.
Reason.
User.
Time.
