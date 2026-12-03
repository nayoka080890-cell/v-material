# 08. Sales Order & Selling Price

32. SALES ORDER

Sales Order ghi nhận yêu cầu mua của customer.

Danh sách Sales Order hỗ trợ tìm theo mã đơn, tên khách hàng, trạng thái và
khoảng ngày tạo (bao gồm cả hai ngày). Mặc định là từ hôm qua đến hôm nay;
có thể xóa từng giới hạn ngày để tìm không giới hạn ở phía đó.

Một Sales Order có thể có:

Nhiều sản phẩm.
Nhiều quantity.
Nhiều selling price.

Ví dụ:

SO001

Tôn 9 sóng   100m
Sắt 40x80    20 cây
Ván          10 tấm
33. SALES ORDER KHÔNG XUẤT KHO

Đây là business rule bắt buộc.

Create Sales Order
        ↓
Inventory unchanged

Chỉ Delivery được xác nhận mới xuất kho.

34. SALES PRICE

Giá bán được đề xuất theo:

IF selling_price > 0
    use selling_price
ELSE
    cost × 110%

Ví dụ:

Cost = 100,000

Suggested Selling Price:
110,000

Nhân viên có thể thay đổi.

35. ACTUAL SELLING PRICE

Giá nhân viên xác nhận trên Sales Order là actual selling price.

Ví dụ:

System suggested:
110,000

Staff changes:
115,000

Actual:
115,000

Actual price phải được lưu.

36. RECENT CUSTOMER PRICE

Khi customer từng mua cùng product:

Hệ thống hiển thị recent price.

Ví dụ:

Customer:
Nguyễn Văn A

Product:
Tôn 9 sóng

Recent price:
125,000/m

Nhân viên có thể dùng:

125,000

hoặc nhập:

130,000

Recent price không phải giá bắt buộc.

37. STOCK AVAILABILITY

Khi tạo Sales Order hệ thống kiểm tra stock.

Ví dụ:

Required = 100m
Available = 70m
Shortage = 30m

Hiển thị rõ cho nhân viên.

38. SHORTAGE

Shortage không ngăn nhân viên tạo order nếu business cho phép.

Hệ thống chỉ cảnh báo.

Nhân viên quyết định:

Chờ nhập hàng.
Giao một phần.
Nhập thêm hàng.
Thay source.
Thay đổi phương án.

Hệ thống không tự quyết định.

