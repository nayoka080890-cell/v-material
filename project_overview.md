# PROJECT BUSINESS OVERVIEW
# PHẦN MỀM QUẢN LÝ BÁN HÀNG VẬT LIỆU XÂY DỰNG
# VERSION 1.0

---

# 1. DOCUMENT PURPOSE

Tài liệu này mô tả toàn bộ nghiệp vụ của phần mềm quản lý bán hàng vật liệu xây dựng.

Mục tiêu của tài liệu:

- Giúp Product Owner hiểu phạm vi phần mềm.
- Giúp Team Leader hiểu nghiệp vụ cần triển khai.
- Giúp Developer hiểu doanh nghiệp đang hoạt động như thế nào.
- Giúp AI Coding Agent hiểu business rules trước khi viết code.
- Làm cơ sở để kiểm tra phần mềm có triển khai đúng nghiệp vụ hay không.

Đây là tài liệu về **BUSINESS**.

Tài liệu này không quy định:

- Framework.
- Programming language.
- Database engine.
- API implementation.
- UI framework.
- Folder structure.
- Coding style.

Các nội dung kỹ thuật được quy định trong các tài liệu khác.

---

# 2. BUSINESS CONTEXT

Doanh nghiệp kinh doanh vật liệu xây dựng.

Các nhóm hàng chính:

- Tôn.
- Sắt hộp.
- Sắt hình.
- Ván ép.
- Ván phủ phim.
- Ván xi măng.
- Phụ kiện.
- Các sản phẩm VLXD khác.

Doanh nghiệp có thể có:

- Nhiều cửa hàng.
- Nhiều kho.
- Nhiều nhân viên.
- Nhiều khách hàng.
- Nhiều nhà cung cấp.

Phần mềm phải hỗ trợ mô hình này.

---

# 3. MỤC TIÊU PHẦN MỀM

Phần mềm phải quản lý được chu trình:

```text
MUA HÀNG
    ↓
NHẬN HÀNG
    ↓
NHẬP KHO
    ↓
TỒN KHO
    ↓
GIA CÔNG
    ↓
BÁN HÀNG
    ↓
GIAO HÀNG
    ↓
THU TIỀN
    ↓
CÔNG NỢ

Ngoài ra:

CHUYỂN KHO
ĐIỀU CHỈNH TỒN
TRẢ HÀNG
THANH TOÁN NHÀ CUNG CẤP
AUDIT
BÁO CÁO

4. TRIẾT LÝ CỦA HỆ THỐNG

Phần mềm là công cụ hỗ trợ nhân viên.

Phần mềm phải:

Cung cấp thông tin.
Cảnh báo vấn đề.
Đề xuất phương án.
Ghi nhận quyết định của nhân viên.
Lưu lịch sử.

Phần mềm không được tự ý quyết định các vấn đề kinh doanh nếu chưa có business rule rõ ràng.

Ví dụ:

Thiếu hàng
    ↓
System cảnh báo
    ↓
Nhân viên quyết định xử lý

Không:

Thiếu hàng
    ↓
System tự động mua hàng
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

15. PURCHASE ORDER

Purchase Order ghi nhận nhu cầu/đơn đặt hàng với supplier.

Thông tin chính:

Supplier.
Product.
Quantity.
Expected price.
Expected delivery.
Status.

Purchase Order không làm tăng inventory.

16. PURCHASE RECEIVING

Purchase Receiving ghi nhận hàng thực tế nhận từ supplier.

Một Purchase Order có thể có nhiều Receiving.

Ví dụ:

PO001 = 200

Receiving 1 = 100
Receiving 2 = 50
Receiving 3 = 50

Tổng:

200

Receiving mới làm tăng inventory.

17. ACTUAL PURCHASE PRICE

Giá trên Purchase Order có thể chỉ là giá dự kiến.

Khi nhận hàng:

Ordered Price != Actual Purchase Price

Hệ thống phải cho phép ghi nhận actual purchase price.

Actual purchase price được dùng làm cơ sở giá vốn của hàng thực tế nhập.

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
21. TÔN

Tôn là nhóm hàng đặc biệt.

Tôn có thể:

Purchase → kg
Inventory → Coil / Source
Sale → meter

Tôn có thể được:

Cắt.
Cán sóng.
Cán ngói.
22. TÔN CUỘN

Mỗi cuộn tôn có thể có:

Source Code
Product
Original Weight
Original Length
Width
Thickness
Purchase Price / kg
Warehouse
Remaining Length

Ví dụ:

Source: C001
Length: 100m
Weight: 500kg
Purchase Price: 20,000đ/kg
23. TÔN CÒN LẠI

Nếu bán một phần cuộn:

Original:
100m

Sold:
20m

Remaining:
80m

Có thể ước tính trọng lượng còn lại theo tỷ lệ chiều dài.

Ví dụ:

500kg × 80 / 100
= 400kg

Đây là estimated weight.

Không được coi estimated weight là actual scale weight.

24. TÔN — SOURCE ALLOCATION

Khi bán tôn, hệ thống phải hỗ trợ đề xuất source.

Nguyên tắc đề xuất:

Ưu tiên source có lượng còn lại nhỏ nhưng đủ đáp ứng.
Nếu một source không đủ thì có thể kết hợp nhiều source.
Nhân viên có thể thay đổi đề xuất.

Ví dụ:

C001 = 100m
C002 = 20m
C003 = 50m

Customer needs = 20m

Suggested:
C002 = 20m

Nhân viên có thể chọn:

C001 = 20m
25. SẮT

Sắt có thể gồm:

Sắt hộp
Sắt hình

Ví dụ:

40x80
50x100

Các thông tin quan trọng:

Kích thước.
Độ dày.
Chiều dài.
Trọng lượng.
Số cây.

Tồn kho vận hành chủ yếu theo cây.

26. SẮT — VÍ DỤ

Ví dụ tồn kho:

Product:
Sắt hộp 40x80

Thickness:
1.2mm

Length:
6m

Weight:
3.2kg/cây

Stock:
53 cây

Không cần lấy "bó" làm đơn vị tồn kho vận hành chính.

27. VÁN

Nhóm ván gồm:

Ván đen
Ván phủ phim
Ván xi măng

Có thể có:

1m x 2m
1.22m x 2.44m

và:

15mm
18mm

Ván bán theo tấm.

28. VÁN — M3

Ván có thể mua theo m³.

Tuy nhiên V1 không duy trì một stock balance m³ riêng.

Khi cần:

m³ =
Length
× Width
× Thickness
× Quantity

Giá trị m³ được tính từ stock thực tế.

29. PROCESSING

Processing dùng cho các nghiệp vụ gia công/chuyển đổi hàng hóa.

Ví dụ:

Tôn cuộn
    ↓
Cán sóng
    ↓
Tôn 9 sóng

Hoặc:

Tôn cuộn
    ↓
Cán ngói
    ↓
Tôn sóng ngói
30. PROCESSING TRACEABILITY

Sau gia công phải biết:

Processed Product
        ↓
Source Material
        ↓
Original Source

Ví dụ:

Tôn 9 sóng
    ↓
Source C001
31. PROCESSING COST

Chi phí gia công không cộng vào product cost trong V1.

Ví dụ:

C001
Purchase Cost = 20,000đ/kg

↓ Processing

Tôn 9 sóng
Cost basis = source material cost
32. SALES ORDER

Sales Order ghi nhận yêu cầu mua của customer.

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

39. DELIVERY NOTE

Delivery Note ghi nhận việc giao hàng thực tế.

Một Sales Order có thể có nhiều Delivery Note.

Ví dụ:

SO001 = 100m

DN001 = 30m
DN002 = 20m
DN003 = 50m
40. DELIVERY NOTE VÀ INVENTORY

Khi tạo Delivery Note:

Inventory chưa giảm

Khi Delivery Note được xác nhận:

Inventory giảm
41. PARTIAL DELIVERY

Cho phép giao một phần.

Ví dụ:

Order:
100m

Delivery:
30m

Order còn:

70m

Có thể tiếp tục giao.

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

46. SUPPLIER PAYABLE

Công nợ nhà cung cấp:

Total Payable
    -
Supplier Payments
    =
Remaining Payable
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
55. REPORTS

V1 cần hỗ trợ:

Sales
Doanh thu.
Số lượng bán.
Lợi nhuận gộp.
Inventory
Tồn kho.
Nhập.
Xuất.
Chuyển.
Điều chỉnh.
Tồn theo warehouse.
Tồn theo source.
Customer
Lịch sử mua.
Công nợ.
Supplier
Lịch sử mua.
Công nợ.
56. GROSS PROFIT

Lợi nhuận gộp cơ bản:

Revenue - Cost

Trong V1:

Cost = Purchase Cost

Không trừ:

Tiền điện.
Nhân công.
Chi phí vận hành.
Chi phí gia công.
57. KHÔNG QUẢN LÝ CHI PHÍ VẬN HÀNH TRONG GIÁ VỐN

V1 không dùng các chi phí như:

Điện
Nhân viên
Thuê kho
Máy móc
Vận chuyển nội bộ
Gia công

để tính product cost.

Nếu sau này doanh nghiệp muốn quản lý operating expenses, đó sẽ là module riêng.

58. BUSINESS FLOW — PURCHASE
Supplier
    ↓
Purchase Order
    ↓
Purchase Receiving
    ↓
Inventory
    ↓
Supplier Payable
    ↓
Supplier Payment
59. BUSINESS FLOW — SALES
Customer
    ↓
Sales Order
    ↓
Stock Check
    ↓
Delivery Note
    ↓
Inventory Out
    ↓
Receivable
    ↓
Customer Payment
60. BUSINESS FLOW — RETURN
Customer
    ↓
Return
    ↓
Inventory In
    ↓
Receivable Adjustment
    ↓
Refund / Credit
61. BUSINESS FLOW — TRANSFER
Warehouse A
    ↓
Transfer
    ↓
Warehouse B

Source identity remains unchanged.

62. BUSINESS FLOW — PROCESSING
Source Material
    ↓
Processing
    ↓
Processed Product
    ↓
Inventory

Source traceability must remain available.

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

67. DATA INTEGRITY

Hệ thống phải đảm bảo:

Không xuất kho vượt quá logic được phép.
Không làm mất source.
Không làm mất payment history.
Không làm mất debt history.
Không làm mất inventory movement.
Không xóa transaction quan trọng tùy tiện.
68. KHÔNG TỰ ĐỘNG HÓA NHỮNG GÌ CHƯA CÓ BUSINESS RULE

Nếu requirement chỉ nói:

"Cảnh báo thiếu hàng"

thì không được tự hiểu thành:

"Tự động tạo Purchase Order."

Nếu requirement chỉ nói:

"Đề xuất source"

thì không được tự hiểu thành:

"Tự động khóa source và không cho nhân viên thay đổi."

Nếu requirement chỉ nói:

"Hiển thị giá gần đây"

thì không được tự hiểu thành:

"Tự động sử dụng giá gần đây."

69. BUSINESS DECISION VS SYSTEM DECISION
Business Decision

Do Product Owner quyết định.

Ví dụ:

Khách này bán giá bao nhiêu?
System Decision

Hệ thống có thể hỗ trợ bằng rule đã được xác nhận.

Ví dụ:

Nếu selling_price = 0
→ đề xuất cost × 110%
Employee Decision

Nhân viên quyết định khi nghiệp vụ cho phép.

Ví dụ:

Chọn source tôn.
70. AI DEVELOPER RULE

AI Developer phải:

Đọc document này trước khi code.
Đọc task được giao.
Hiểu business flow liên quan.
Không tự phát minh nghiệp vụ.
Không thay đổi business rule.
Không bỏ qua validation nghiệp vụ.
Không xóa transaction để giải quyết lỗi.
Không bypass inventory logic.
Không tự động hóa quyết định kinh doanh chưa được yêu cầu.
Viết test cho business flow.
Kiểm tra các trường hợp bình thường và ngoại lệ.
Báo Team Leader khi requirement chưa rõ.
71. KHI REQUIREMENT CHƯA RÕ

Nếu Developer/AI Developer gặp câu hỏi nghiệp vụ chưa được xác định:

STOP
    ↓
Mark task = BLOCKED
    ↓
Ask Team Leader
    ↓
Team Leader xác nhận với Product Owner
    ↓
Business Rule được quyết định
    ↓
Update documentation
    ↓
Continue development

Không được:

"Chắc là..."

hoặc:

"Tôi nghĩ nên..."

rồi tự triển khai thành business rule chính thức.

72. QUY TẮC VỀ THAY ĐỔI NGHIỆP VỤ

Business rule có thể thay đổi trong tương lai.

Khi thay đổi:

Product Owner Decision
        ↓
Team Leader Analysis
        ↓
Update Business Documentation
        ↓
Update Task / Specification
        ↓
Developer Implementation
        ↓
Regression Test

Không thay đổi business rule chỉ bằng cách sửa code.

73. V1 SCOPE

V1 bao gồm:

Product
Category
Unit

Customer
Supplier
Warehouse
Employee
Role
Permission

Purchase Order
Purchase Receiving

Inventory
Inventory Source
Inventory Movement
Warehouse Transfer
Inventory Adjustment

Sales Order
Selling Price
Stock Check
Shortage Warning
Tôn Source Allocation

Delivery Note

Customer Payment
Payment Allocation

Supplier Payment
Supplier Payable

Customer Return

Tôn Processing

Audit
Reports
74. V1 OUT OF SCOPE

Chưa triển khai:

Tax
Full Accounting
Complex FIFO
Complex Weighted Average
CRM
Marketing
Loyalty
Marketplace
KiotViet API
Advanced Barcode
Advanced Serial Number
Operating Expense Allocation
Complex Cost Accounting

Những chức năng này có thể được triển khai trong các phiên bản tương lai.

75. CÁC BUSINESS RULE BẤT BIẾN V1

Developer phải đặc biệt chú ý các rule sau:

1. Cost = Purchase Cost

2. Purchase Order does NOT increase stock

3. Purchase Receiving increases stock

4. Sales Order does NOT decrease stock

5. Confirmed Delivery decreases stock

6. Customer is required for Sales Order

7. Shortage only warns

8. System does NOT automatically purchase missing stock

9. Staff can change selling price

10. Recent selling price is reference only

11. Tôn source must remain traceable

12. Warehouse transfer preserves source

13. Customer return creates a new inventory source

14. Customer can pay before delivery

15. Customer can pay partially and multiple times

16. Payment can be allocated manually

17. Unallocated payment uses oldest debt first

18. Supplier payable must be tracked

19. Important changes must be audited

20. Important transactions must not be casually deleted

21. Roles are configurable

22. Tax is NOT part of V1

23. Processing cost is NOT added to product cost

24. Software supports staff decisions; it does not replace them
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