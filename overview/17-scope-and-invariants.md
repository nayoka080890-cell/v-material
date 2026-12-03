# 17. V1 Scope & Immutable Rules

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
