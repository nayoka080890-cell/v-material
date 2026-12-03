# 04. Purchasing (Purchase Order & Receiving)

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

15.1 PURCHASE ORDER — SẢN PHẨM ĐẶC BIỆT (Tôn, Sắt)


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

16.1 PURCHASE RECEIVING — SẢN PHẨM ĐẶC BIỆT (Tôn, Sắt, Ván)

Với Tôn: mỗi lần Receiving phải khai chi tiết từng cuộn thực nhận (xem mục 22.1). Mỗi cuộn có mã cuộn (Source Code) riêng dù cùng Product — chiều dài/trọng lượng giữa các cuộn có thể khác nhau. Tính tiền theo kg (Actual Purchase Price/kg × trọng lượng thực tế từng cuộn).

Với Sắt: mỗi lần Receiving phải khai chi tiết từng bó thực nhận (xem mục 26.1). Đơn vị nhập là bó, nhưng hai số liệu quan trọng cần ghi nhận là:

Tổng số cây (cộng dồn từ số cây mỗi bó) — dùng làm số lượng tăng tồn kho (đơn vị tồn kho là cây).
Tổng trọng lượng cân thực tế (cộng dồn từ trọng lượng mỗi bó) — dùng làm cơ sở tính tiền theo kg.

Ví dụ: 3 bó, mỗi bó 20 cây → tổng 60 cây; tính tiền theo tổng số kg cân được của cả 3 bó, không tính theo cây.

Với Ván: đơn vị nhập là tấm, nhưng tính tiền theo m³ (khối) — xem mục 28.1. Mỗi tấm có dài, rộng, dày riêng dùng để tính khối = dài × rộng × dày × số tấm.

16.2 ĐỐI CHIẾU SỐ LƯỢNG NHẬN SO VỚI PO

Nếu tổng số lượng thực nhận (tổng kg các cuộn, tổng cây các bó, hoặc số lượng bất kỳ sản phẩm nào khác) lệch so với số lượng đã đặt trên Purchase Order:

Hệ thống phải cảnh báo (warning).
Nhân viên vẫn được phép ghi nhận theo số thực tế.

Không được chặn nghiệp vụ receiving chỉ vì số lượng lệch so với PO.

Việc đối chiếu phải dùng cùng đơn vị với dòng Purchase Order. Với Sắt hoặc Ván khi dòng PO dùng đơn vị tính giá đã cấu hình, hãy đối chiếu lần lượt theo kg hoặc m³ nhận được, không so số cây hoặc số tấm tồn kho với số lượng đặt.

16.3 ĐƠN VỊ NHẬP KHÁC ĐƠN VỊ TÍNH GIÁ

Với một số nhóm hàng, đơn vị nhập (đơn vị khai số lượng lúc Receiving), đơn vị tính giá (đơn vị dùng để tính tiền) và đơn vị tồn kho (đơn vị vận hành stock) không giống nhau:

Nhóm hàng — Đơn vị nhập — Đơn vị tính giá — Đơn vị tồn kho

Tôn — cuộn — kg — kg (theo từng cuộn/Source)
Sắt — bó — kg — cây
Ván — tấm — m³ — tấm

Hệ thống phải cho phép Product cấu hình đơn vị tính giá (purchase unit) khác với đơn vị tồn kho (base/inventory unit), và tự tính ra giá vốn quy đổi theo đơn vị tồn kho khi Receiving (ví dụ: Sắt — tổng tiền theo kg chia cho tổng số cây nhận được để ra giá vốn/cây).

16.4 CÔNG NỢ VÀ THANH TOÁN KHI NHẬP HÀNG

Mỗi lần nhận hàng (Purchase Receiving) phải cho biết:

Tổng tiền hàng phải trả (tính từ Actual Purchase Price × số lượng thực nhận, theo đơn vị tính giá — xem mục 16.3).
Đã trả trước bao nhiêu (nếu có đặt cọc/trả trước — xem overview/10-payments-and-debt.md mục 45.1).
Còn phải trả bao nhiêu (Remaining Payable của riêng lần nhận này).
Hạn thanh toán tiếp theo, nếu nhân viên có nhập ngày hẹn trả.

Đây là thông tin tổng hợp hiển thị ngay tại màn hình Receiving/Purchase Order, được tính từ Supplier Payment/Payable (xem overview/10-payments-and-debt.md mục 45.1/46.1) — không phải một cơ chế tính tiền riêng.

17. ACTUAL PURCHASE PRICE

Giá trên Purchase Order có thể chỉ là giá dự kiến.

Khi nhận hàng:

Ordered Price != Actual Purchase Price

Hệ thống phải cho phép ghi nhận actual purchase price.

Actual purchase price được dùng làm cơ sở giá vốn của hàng thực tế nhập.

