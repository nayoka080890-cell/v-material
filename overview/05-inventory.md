# 05. Inventory Core

18. INVENTORY

Inventory phản ánh hàng thực tế đang tồn.

Inventory phải quản lý được:

Product
Warehouse
Source
Quantity
Movement

Source chỉ bắt buộc với những nhóm hàng cần traceability.

19. INVENTORY MOVEMENT

Mọi thay đổi tồn kho phải có nguyên nhân.

Ví dụ:

Purchase Receiving
Sales Delivery
Transfer
Return
Adjustment
Processing

Không được thay đổi số lượng tồn mà không có inventory movement hợp lệ.

20. INVENTORY SOURCE

Source là một nguồn tồn kho cụ thể.

Ví dụ:

C001
C002
C003

Hai source cùng Product vẫn có thể khác:

Giá mua.
Số lượng.
Trọng lượng.
Chiều dài.
Thời điểm nhập.
Warehouse.

20.1 KIỂM TRA TỒN KHO — THÔNG TIN CẦN HIỂN THỊ

Khi kiểm tra tồn kho, ngoài số lượng, hệ thống nên cho biết cả giá nhập và giá bán hiện tại của hàng tồn, để nhân viên so sánh nhanh chi phí và giá bán mà không cần mở riêng từng chứng từ.

Với nhóm hàng có Source (ví dụ Tôn), giá nhập lấy theo từng Source. Với nhóm hàng không tách Source (ví dụ Sắt, Ván), giá nhập tham khảo theo giá nhập gần nhất hoặc giá vốn trung bình (tuỳ dữ liệu đã ghi nhận).

Giá bán hiện tại lấy theo Product Selling Price (xem overview/08-sales.md) — có thể thay đổi theo thời gian, giá tại đây chỉ là giá bán hiện hành, không phải giá đã bán trong quá khứ.

Chi tiết theo từng nhóm hàng đặc biệt xem overview/06-special-product-groups.md mục 22.2 (Tôn), 26.2 (Sắt), 28.2 (Ván).
