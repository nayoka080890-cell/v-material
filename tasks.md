Total 6 Phase

Tổng cộng khoảng 24 tasks.

PHASE 1 — Foundation
Task 01 → Task 04

PHASE 2 — Master Data
Task 05 → Task 08

PHASE 3 — Purchasing & Inventory
Task 09 → Task 13

PHASE 4 — Sales & Delivery
Task 14 → Task 18

PHASE 5 — Money & Debt
Task 19 → Task 21

PHASE 6 — Reports / Audit / Finalization
Task 22 → Task 24


PHASE 1 — FOUNDATION
Task 01 — Khởi tạo project

AI Code xây dựng skeleton project:

source code
configuration
environment
database connection
authentication foundation
basic layout
routing
error handling
logging

Mục tiêu:

Chạy được project sạch từ đầu.

Task 02 — Database foundation

Xây dựng database foundation và migration.

Chưa cần triển khai toàn bộ nghiệp vụ.

Tập trung vào:

users
roles
permissions
warehouses
các bảng foundation cần thiết

Task 03 — Authentication

Xây dựng:

Login
Logout
Session
User
Password
Account status

Task 04 — Permission system

Xây dựng hệ thống:

Role
   ↓
Permissions
   ↓
User

Admin có thể:

tạo role
sửa role
cấp quyền
gán role cho user

Không hard-code:

Admin
Manager
Sale
Warehouse

mà phải cho phép doanh nghiệp tự tạo role.

PHASE 2 — MASTER DATA

Đây là nền tảng của toàn bộ hệ thống.

Task 05 — Product

Xây dựng:

Product
Category
SKU
Unit
Specifications
dimensions
weight
purchase price
selling price
status

Task 06 — Unit & Conversion

Quản lý:

mét
kg
cây
tấm
bó
cuộn
...

và conversion khi cần.

Đặc biệt phải hỗ trợ các nhóm hàng khác nhau.

Task 07 — Customer

Bao gồm:

customer
contact
address
status
sales history
debt

Và chuẩn bị dữ liệu cho:

recent selling price

Task 08 — Supplier & Warehouse

Quản lý:

Supplier
nhà cung cấp
thông tin liên hệ
lịch sử mua
công nợ
Warehouse
nhiều kho
trạng thái
dữ liệu tồn theo kho
PHASE 3 — PURCHASING & INVENTORY

Đây là phase rất quan trọng.

Task 09 — Purchase Order

Xây dựng:

Purchase Order
    ↓
Purchase Order Items

Hỗ trợ:

nhiều sản phẩm
quantity
ordered price
supplier
warehouse
status

Không tăng tồn kho khi tạo PO.

Task 10 — Purchase Receiving

Xây dựng:

Purchase Order
       ↓
   Receiving
       ↓
   Inventory

Một PO:

200 tấm

có thể:

Lần 1: 100
Lần 2: 50
Lần 3: 50

Giá thực tế mỗi lần nhận có thể khác nhau.

Task 11 — Inventory Core

Đây sẽ là một trong những task quan trọng nhất.

Xây dựng logic:

stock
stock in
stock out
source
warehouse
quantity
inventory transaction

Mọi nghiệp vụ làm thay đổi tồn kho sau này đều phải đi qua cơ chế này.

Task 12 — Warehouse Transfer
Warehouse A
     ↓
Transfer
     ↓
Warehouse B

Đặc biệt:

Không được mất source identity.

Ví dụ:

Cuộn C001
Kho A
100m

chuyển sang Kho B vẫn phải là:

Cuộn C001
Kho B
100m

Task 13 — Inventory Adjustment

Cho phép:

+10
-5

nhưng bắt buộc:

reason
user
timestamp
before
after

Đây cũng là nơi tôi sẽ yêu cầu AI Code viết test khá kỹ.

PHASE 4 — SALES & DELIVERY
Task 14 — Sales Order

Xây dựng:

Sales Order
    ↓
Sales Order Items

Bao gồm:

customer bắt buộc
product
quantity
selling price
discount nếu nghiệp vụ sau này cần
status

Quan trọng:

Không trừ kho.

Task 15 — Selling Price Logic

Xây dựng logic:

Product selling price
        ↓
Recent customer price
        ↓
Staff chooses price

Nếu:

selling_price = 0

thì đề xuất:

purchase cost × 110%

Nhưng:

Đây chỉ là giá đề xuất.

Nhân viên vẫn có thể thay đổi.

Task 16 — Stock Availability & Shortage

Khi bán:

Requested = 100
Available = 60

hiển thị:

Available: 60
Shortage: 40

Nhưng không tự động mua hàng.

Task 17 — Tôn Source Allocation

Đây là task riêng vì tôn có nghiệp vụ đặc biệt.

AI Code phải xử lý:

C001 → 70m
C002 → 40m
C003 → 100m

Khách cần:

80m

Hệ thống đề xuất nguồn.

Nhưng:

Nhân viên có quyền thay đổi source.

Task 18 — Delivery Note

Đây là một mốc nghiệp vụ rất quan trọng.

Sales Order
      ↓
Delivery Note
      ↓
Confirm Delivery
      ↓
Inventory OUT

Một Sales Order có thể:

Delivery #1 → 30m
Delivery #2 → 20m
Delivery #3 → 50m

Tổng:

100m

Chỉ khi delivery được xác nhận mới giảm tồn.

PHASE 5 — MONEY & DEBT
Task 19 — Customer Payment

Hỗ trợ:

trả trước
trả một phần
trả nhiều lần
trả toàn bộ

Ví dụ:

Order = 100m
Customer pays = 30m

còn:

Receivable = 70m
Task 20 — Payment Allocation

Nhân viên có thể:

Payment 10m
       ↓
Order #123

hoặc không chọn order.

Nếu không chọn:

System tự phân bổ, mặc định ưu tiên khoản nợ cũ nhất.

Task 21 — Supplier Payment & Debt

Tương tự phía nhà cung cấp:

Purchase
   ↓
Payable
   ↓
Payment

Hỗ trợ nhiều lần thanh toán.

PHASE 6 — RETURN / PROCESSING / REPORT / AUDIT

Có thể tôi sẽ đưa Return và Processing lên sớm hơn tùy tiến độ, nhưng về mặt dependency chúng có thể xây sau Inventory Core.

Task 22 — Customer Return
Customer
    ↓
Return
    ↓
Inventory IN
    ↓
Debt / Money Adjustment

Hàng trả:

tạo source tồn kho mới.

Không bắt buộc quay về source ban đầu.

Task 23 — Tôn Processing

Ví dụ:

C001
100m
   ↓
Processing
   ↓
Tôn 9 sóng
30m

Hệ thống phải biết:

Processed Stock
      ↓
Source = C001

và giá vốn kế thừa từ nguồn.

Task 24 — Audit + Reports + Final Review

Cuối cùng hoàn thiện:

Audit
created by
updated by
deleted/cancelled by
old value
new value
reason
timestamp
Reports
doanh thu
lợi nhuận gộp
tồn kho
tồn theo source
công nợ khách
công nợ NCC
nhập/xuất
giao hàng
trả hàng

Sau đó chạy full regression test.