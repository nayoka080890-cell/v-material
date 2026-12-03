# 06. Special Product Groups (TÃ´n, Sáº¯t, VÃ¡n)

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

22.1 TÔN — NHẬN HÀNG NHIỀU CUỘN (Purchase Receiving)

Một dòng Purchase Order tôn được đặt theo tổng khối lượng (kg) — chưa biết trước sẽ chia thành bao nhiêu cuộn thực tế.

Khi Purchase Receiving, nhân viên khai chi tiết từng cuộn thực nhận. Mỗi cuộn có Source Code, Original Length, Original Weight riêng (chiều dài/trọng lượng giữa các cuộn có thể không bằng nhau).

Ví dụ:

PO: Tôn lạnh Hoa Sen 4dem — 6,350kg

Receiving:
Cuộn 1 — dài 1000m — nặng 3250kg
Cuộn 2 — dài 900m — nặng 3100kg

Mỗi cuộn = 1 Inventory Source riêng biệt (theo mục 20), tồn kho ban đầu = Original Length/Original Weight của cuộn đó.

Sau khi nhận, giá nhập của Product theo mét = đơn giá thực tế/kg × tổng trọng lượng các cuộn / tổng chiều dài các cuộn. Giá bán Product = giá nhập theo mét × 110%. Giá nhập của từng Source vẫn lưu theo kg.

Đối chiếu tổng nhận với PO theo mục 16.2.

22.2 TÔN — KIỂM TRA TỒN KHO

Màn hình kiểm tra tồn kho tôn cần cho biết, theo từng Product:

Có bao nhiêu cuộn (số Source đang còn Remaining Length > 0).
Mỗi cuộn còn lại bao nhiêu mét (Remaining Length — mục 23).
Giá nhập của từng cuộn (Purchase Price/kg của Source đó).
Giá bán hiện tại của Product (Selling Price hiện hành).

Ví dụ:

Product: Tôn lạnh Hoa Sen 4dem
C001 — còn 80m — giá nhập 20,000đ/kg — giá bán hiện tại 25,000đ/m
C002 — còn 900m — giá nhập 21,500đ/kg — giá bán hiện tại 25,000đ/m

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

26.1 SẮT — NHẬN HÀNG THEO BÓ (Purchase Receiving)

Sắt được nhận hàng thực tế theo bó (bundle). Mỗi bó gồm một số cây nhất định và có tổng trọng lượng cân thực tế (cân cả bó, không cân từng cây).

Ví dụ:

PO: Sắt hộp Nam Hưng 4x8 dày 1ly2 — 60 cây

Receiving:
3 bó — 60 cây — 660kg (cân thực tế)

Bó KHÔNG phải là một Inventory Source riêng biệt. Sau khi nhận, số cây được cộng dồn thẳng vào tồn kho Product + Warehouse (đơn vị vận hành chính vẫn là cây).

Hai số liệu đều quan trọng và được ghi nhận riêng cho mỗi lần Receiving:

Tổng số cây — dùng để tăng tồn kho (đơn vị tồn kho vẫn là cây).
Tổng trọng lượng cân thực tế của cả lô bó — dùng làm cơ sở tính tiền (Actual Purchase Price tính theo kg, xem mục 17), không tính tiền theo cây.

Trọng lượng/cây (660kg / 60 cây = 11kg/cây) chỉ là giá trị trung bình suy ra sau khi nhận, không phải trọng lượng thực của từng cây riêng lẻ — không dùng để chia đều tồn kho, chỉ dùng để đối chiếu/tham khảo. Giá vốn/cây của lần nhận này = Tổng tiền (kg × đơn giá/kg) / Tổng số cây nhận được.

Sau khi nhận, giá nhập Product được cập nhật theo giá vốn/cây của lần nhận và giá bán bằng 110% giá nhập đó.

Đối chiếu tổng số cây nhận với PO theo mục 16.2.

26.2 SẮT — KIỂM TRA TỒN KHO

Màn hình kiểm tra tồn kho sắt cần cho biết, theo từng Product:

Tổng số cây đang tồn (đơn vị tồn kho — mục 26).
Giá nhập tham khảo (giá vốn/cây tính theo mục 26.1 — có thể là giá nhập gần nhất hoặc giá vốn trung bình tuỳ dữ liệu).
Giá bán hiện tại của Product.

Sắt không tách Source theo bó, nên giá nhập ở đây là giá tham khảo tổng hợp, không phải giá nhập của một bó cụ thể còn tồn (mục 26).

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

28.1 VÁN — NHẬN HÀNG THEO TẤM (Purchase Receiving)

Ván được nhập hàng theo số tấm (đơn vị nhập), nhưng tính tiền theo m³ (đơn vị tính giá).

Mỗi tấm cần có dài, rộng, dày (theo quy cách Product) để tính khối:

Khối =
Length
× Width
× Thickness
× Số tấm nhận

Ví dụ:

Ván phủ phim 1.22m x 2.44m, dày 18mm
Nhận: 50 tấm
Khối = 1.22 × 2.44 × 0.018 × 50 ≈ 2.68 m³
Actual Purchase Price/m³ × 2.68 = thành tiền lần nhận này.

Tồn kho vẫn vận hành theo tấm (không duy trì stock balance m³ riêng, xem mục 28). Khối chỉ được dùng để tính tiền lúc nhập/xuất, không phải đơn vị tồn kho.

Đối chiếu tổng số tấm nhận với PO theo mục 16.2.

28.2 VÁN — KIỂM TRA TỒN KHO

Màn hình kiểm tra tồn kho ván cần cho biết, theo từng Product:

Còn bao nhiêu tấm đang tồn (đơn vị tồn kho — mục 27/28).
Giá nhập tham khảo (quy đổi từ giá nhập theo m³ về giá/tấm, hoặc giữ giá nhập theo m³ tuỳ cấu hình hiển thị — xem mục 28.1).
Giá bán hiện tại của Product.

