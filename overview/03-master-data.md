# 03. Master Data (Product, Customer, Supplier, Warehouse, Employee, Role & Permission)

6. CÁC ĐỐI TƯỢNG NGHIỆP VỤ

Hệ thống có các nhóm đối tượng chính:

PRODUCT
CATEGORY
UNIT

CUSTOMER
SUPPLIER

WAREHOUSE
EMPLOYEE
ROLE
PERMISSION

PURCHASE ORDER
PURCHASE RECEIVING

INVENTORY
INVENTORY SOURCE
INVENTORY MOVEMENT

PROCESSING

SALES ORDER
DELIVERY NOTE
RETURN

CUSTOMER PAYMENT
SUPPLIER PAYMENT

RECEIVABLE
PAYABLE

AUDIT
REPORT
7. PRODUCT

Product đại diện cho loại hàng hóa doanh nghiệp kinh doanh.

Ví dụ:

Tôn lạnh
Tôn kẽm
Tôn Hoa Sen
Tôn Đông Á

Tôn 9 sóng
Tôn sóng ngói

Sắt hộp 40x80
Sắt hộp 50x100

Ván đen
Ván phủ phim
Ván xi măng

Product có thể có:

SKU.
Tên.
Category.
Unit.
Quy cách.
Kích thước.
Độ dày.
Trọng lượng.
Giá mua.
Giá bán.
Status.

Product không đại diện cho một physical inventory source cụ thể.

8. CATEGORY

Category dùng để phân loại sản phẩm.

Ví dụ:

Tôn
Sắt
Ván
Phụ kiện

Có thể mở rộng thêm category.

Không được giả định chỉ có các category trên.

9. UNIT

Hệ thống phải hỗ trợ nhiều đơn vị.

Ví dụ:

kg
m
cây
tấm
bó
kiện
cuộn

Một sản phẩm có thể mua theo một đơn vị và bán theo đơn vị khác nếu business cho phép.

Ví dụ:

Tôn:
Mua → kg
Bán → m
10. CUSTOMER

Customer là đối tượng mua hàng.

Thông tin có thể gồm:

Tên.
Số điện thoại.
Địa chỉ.
Người liên hệ.
Status.
Lịch sử mua hàng.
Công nợ.

Customer là bắt buộc trên Sales Order.

11. SUPPLIER

Supplier là đối tượng cung cấp hàng hóa.

Thông tin có thể gồm:

Tên.
Số điện thoại.
Địa chỉ.
Người liên hệ.
Status.
Lịch sử mua.
Công nợ.
12. WAREHOUSE

Warehouse đại diện cho nơi lưu trữ hàng hóa.

Có thể có nhiều warehouse.

Ví dụ:

Kho chính
Kho phụ
Kho cửa hàng 1
Kho cửa hàng 2

Tồn kho phải có khả năng phân biệt warehouse.

13. EMPLOYEE

Employee là người sử dụng hệ thống.

Một employee có thể được gán role.

Role quyết định permission.

14. ROLE & PERMISSION

Role không được hard-code.

Admin có thể:

Create Role
    ↓
Select Permissions
    ↓
Assign Role to User

Ví dụ role có thể do doanh nghiệp tự tạo:

Nhân viên bán hàng
Quản lý kho
Quản lý cửa hàng
Kế toán
Quản lý

Tên role không phải business rule cố định.

