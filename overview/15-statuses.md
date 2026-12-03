# 15. Statuses

63. TRẠNG THÁI MUA HÀNG

Purchase Order có thể có trạng thái phù hợp với thực tế nghiệp vụ.

Các trạng thái chính cần hỗ trợ:

Đã đặt
Đang nhận / đang giao
Đã nhận

Một đơn có thể nhận nhiều lần.

64. TRẠNG THÁI THANH TOÁN

Thanh toán mua hàng có thể phản ánh:

Chưa thanh toán
Đang thanh toán
Đã thanh toán

Có thể có partial payment.

65. TRẠNG THÁI GIAO HÀNG

Delivery có thể:

Chờ giao
Đang giao
Đã giao

Chỉ trạng thái xác nhận giao thành công mới làm giảm inventory.

66. PRODUCT STATUS

Product có thể active/inactive.

Product inactive không nên được sử dụng cho giao dịch mới nếu business rule yêu cầu.

Lịch sử giao dịch cũ vẫn phải được giữ.

