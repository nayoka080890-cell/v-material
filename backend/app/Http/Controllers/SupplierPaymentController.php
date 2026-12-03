<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplierPayment\StoreSupplierPaymentRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceiving;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierPaymentController extends Controller
{
    private const WITH = ['supplier', 'allocations.purchaseOrder', 'allocations.purchaseReceiving'];

    public function index(Request $request): JsonResponse
    {
        $query = SupplierPayment::query()->with(self::WITH);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        if ($request->filled('date_from')) {
            $query->whereDate('payment_date', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('payment_date', '<=', $request->string('date_to'));
        }

        return response()->json($query->latest('payment_date')->latest('id')->get());
    }

    public function show(SupplierPayment $supplierPayment): JsonResponse
    {
        return response()->json($supplierPayment->load(self::WITH));
    }

    public function store(StoreSupplierPaymentRequest $request): JsonResponse
    {
        $supplierId = (int) $request->validated('supplier_id');
        $amount = (string) $request->validated('amount');
        $manualAllocations = $request->validated('allocations') ?? [];

        // Task 21 / overview §45.1 + §43 (áp dụng tương tự bên mua): nhân viên chọn PO (đặt cọc) hoặc
        // Receiving (đã nhận hàng) để phân bổ; phần còn lại tự động phân bổ cho Receiving nợ cũ nhất trước
        // (BR-017 áp dụng tương tự). PO không tự động nhận phân bổ — đặt cọc theo PO luôn là lựa chọn thủ công.
        $finalAllocations = $this->resolveAllocations($supplierId, $amount, $manualAllocations);

        $payment = DB::transaction(function () use ($request, $amount, $finalAllocations) {
            // Code depends on the auto-increment id, so create with a temporary unique
            // placeholder first, then set the final formatted code.
            $payment = SupplierPayment::create([
                'code' => 'TMP-'.Str::random(12),
                'supplier_id' => $request->validated('supplier_id'),
                'amount' => $amount,
                'payment_date' => $request->validated('payment_date'),
                'method' => $request->validated('method'),
                'notes' => $request->validated('notes'),
            ]);
            $payment->update(['code' => 'SP-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($finalAllocations as $key => $allocatedAmount) {
                if (bccomp($allocatedAmount, '0', 2) <= 0) {
                    continue;
                }

                [$type, $id] = explode(':', $key, 2);
                $payment->allocations()->create([
                    'purchase_order_id' => $type === 'po' ? $id : null,
                    'purchase_receiving_id' => $type === 'rcv' ? $id : null,
                    'amount' => $allocatedAmount,
                ]);
            }

            return $payment;
        });

        return response()->json($payment->load(self::WITH), 201);
    }

    // overview/10-payments-and-debt.md §46: Total Payable - Supplier Payments = Remaining Payable.
    // Total Payable chỉ tính từ Purchase Receiving (PO không làm tăng tồn/không tự phát sinh payable — BR-003),
    // nhưng Total Paid gộp cả prepaid_amount (ghi nhận lúc receiving — Task 10) lẫn ledger mới (Task 21),
    // vì cả hai đều là tiền thực đã trả, bất kể được gắn vào PO hay Receiving nào.
    public function payableSummary(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
        ]);

        $supplierId = $request->integer('supplier_id');

        $totalPayable = bcadd(
            (string) (PurchaseReceiving::where('supplier_id', $supplierId)->sum('total_amount')),
            '0',
            2
        );

        $totalPaid = bcadd(
            (string) (PurchaseReceiving::where('supplier_id', $supplierId)->sum('prepaid_amount')),
            (string) (SupplierPayment::where('supplier_id', $supplierId)->sum('amount')),
            2
        );

        return response()->json([
            'supplier_id' => $supplierId,
            'total_payable' => $totalPayable,
            'total_paid' => $totalPaid,
            'remaining_payable' => bcsub($totalPayable, $totalPaid, 2),
        ]);
    }

    // Task 21 / overview §46.1: danh sách Purchase Receiving của supplier kèm công nợ còn lại theo từng
    // phiếu (gộp cả prepaid_amount cũ và ledger mới) — dùng cho UI chọn phiếu để phân bổ thanh toán.
    // Sắp xếp nợ cũ nhất trước, đúng thứ tự auto-allocation sẽ dùng.
    public function supplierReceivings(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
        ]);

        $receivings = PurchaseReceiving::query()
            ->where('supplier_id', $request->integer('supplier_id'))
            ->oldest('received_date')
            ->oldest('id')
            ->get();

        $result = $receivings->map(function (PurchaseReceiving $r) {
            $paid = bcadd((string) $r->prepaid_amount, $this->allocatedToReceiving($r->id), 2);

            return [
                'id' => $r->id,
                'code' => $r->code,
                'total_amount' => (string) $r->total_amount,
                'paid_amount' => $paid,
                'remaining_amount' => bcsub((string) $r->total_amount, $paid, 2),
            ];
        })->values();

        return response()->json($result);
    }

    // Task 21 / overview §45.1: danh sách Purchase Order (chưa hủy) của supplier kèm số tiền đã đặt cọc —
    // dùng cho UI chọn PO để đặt cọc trước khi nhận hàng. Đây là theo dõi tạm ứng độc lập, không tự động
    // đối trừ vào Receiving phát sinh sau này.
    public function supplierPurchaseOrders(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
        ]);

        $orders = PurchaseOrder::query()
            ->with('items')
            ->where('supplier_id', $request->integer('supplier_id'))
            ->where('status', '!=', 'cancelled')
            ->oldest()
            ->get();

        $result = $orders->map(function (PurchaseOrder $po) {
            $total = $this->purchaseOrderEstimatedTotal($po);
            $deposited = $this->allocatedToPurchaseOrder($po->id);

            return [
                'id' => $po->id,
                'code' => $po->code,
                'status' => $po->status,
                'estimated_total' => $total,
                'deposited_amount' => $deposited,
                'remaining_estimate' => bcsub($total, $deposited, 2),
            ];
        })->values();

        return response()->json($result);
    }

    /**
     * @param  array<int, array<string, mixed>>  $manualAllocations
     * @return array<string, string>
     */
    private function resolveAllocations(int $supplierId, string $amount, array $manualAllocations): array
    {
        /** @var array<string, string> $allocatedSoFar */
        $allocatedSoFar = [];

        $manualTotal = '0.00';
        foreach ($manualAllocations as $alloc) {
            $allocAmount = (string) $alloc['amount'];

            if (! empty($alloc['purchase_order_id'])) {
                $po = PurchaseOrder::with('items')->find($alloc['purchase_order_id']);
                if (! $po || $po->supplier_id !== $supplierId) {
                    throw ValidationException::withMessages([
                        'allocations' => ['Đơn đặt hàng không thuộc nhà cung cấp này.'],
                    ]);
                }

                $key = "po:{$po->id}";
                $already = $allocatedSoFar[$key] ?? '0';
                $remaining = bcsub($this->purchaseOrderEstimatedTotal($po), bcadd($this->allocatedToPurchaseOrder($po->id), $already, 2), 2);

                if (bccomp($allocAmount, $remaining, 2) > 0) {
                    throw ValidationException::withMessages([
                        'allocations' => ["Số tiền đặt cọc cho đơn \"{$po->code}\" vượt quá phần ước tính còn lại ({$remaining})."],
                    ]);
                }

                $allocatedSoFar[$key] = bcadd($already, $allocAmount, 2);
            } else {
                $receiving = PurchaseReceiving::find($alloc['purchase_receiving_id']);
                if (! $receiving || $receiving->supplier_id !== $supplierId) {
                    throw ValidationException::withMessages([
                        'allocations' => ['Phiếu nhận hàng không thuộc nhà cung cấp này.'],
                    ]);
                }

                $key = "rcv:{$receiving->id}";
                $already = $allocatedSoFar[$key] ?? '0';
                $remaining = bcsub(
                    (string) $receiving->total_amount,
                    bcadd((string) $receiving->prepaid_amount, bcadd($this->allocatedToReceiving($receiving->id), $already, 2), 2),
                    2
                );

                if (bccomp($allocAmount, $remaining, 2) > 0) {
                    throw ValidationException::withMessages([
                        'allocations' => ["Số tiền thanh toán cho phiếu \"{$receiving->code}\" vượt quá công nợ còn lại ({$remaining})."],
                    ]);
                }

                $allocatedSoFar[$key] = bcadd($already, $allocAmount, 2);
            }

            $manualTotal = bcadd($manualTotal, $allocAmount, 2);
        }

        if (bccomp($manualTotal, $amount, 2) > 0) {
            throw ValidationException::withMessages([
                'allocations' => ['Tổng số tiền phân bổ không được vượt quá số tiền thanh toán.'],
            ]);
        }

        $remainder = bcsub($amount, $manualTotal, 2);

        if (bccomp($remainder, '0', 2) > 0) {
            // BR-017 (áp dụng tương tự bên mua): phần chưa phân bổ dùng cho Receiving nợ cũ nhất trước.
            // PO không nằm trong auto-allocation vì đặt cọc trước khi nhận hàng luôn là lựa chọn thủ công.
            $oldestReceivings = PurchaseReceiving::query()
                ->where('supplier_id', $supplierId)
                ->oldest('received_date')
                ->oldest('id')
                ->get();

            foreach ($oldestReceivings as $receiving) {
                if (bccomp($remainder, '0', 2) <= 0) {
                    break;
                }

                $key = "rcv:{$receiving->id}";
                $already = $allocatedSoFar[$key] ?? '0';
                $remaining = bcsub(
                    (string) $receiving->total_amount,
                    bcadd((string) $receiving->prepaid_amount, bcadd($this->allocatedToReceiving($receiving->id), $already, 2), 2),
                    2
                );

                if (bccomp($remaining, '0', 2) <= 0) {
                    continue;
                }

                $take = bccomp($remaining, $remainder, 2) >= 0 ? $remainder : $remaining;
                $allocatedSoFar[$key] = bcadd($already, $take, 2);
                $remainder = bcsub($remainder, $take, 2);
            }
        }

        return $allocatedSoFar;
    }

    private function purchaseOrderEstimatedTotal(PurchaseOrder $purchaseOrder): string
    {
        $total = '0.00';
        foreach ($purchaseOrder->items as $item) {
            $total = bcadd($total, bcmul((string) $item->quantity, (string) $item->ordered_price, 2), 2);
        }

        return $total;
    }

    private function allocatedToPurchaseOrder(int $purchaseOrderId): string
    {
        return bcadd(
            (string) SupplierPaymentAllocation::where('purchase_order_id', $purchaseOrderId)->sum('amount'),
            '0',
            2
        );
    }

    private function allocatedToReceiving(int $purchaseReceivingId): string
    {
        return bcadd(
            (string) SupplierPaymentAllocation::where('purchase_receiving_id', $purchaseReceivingId)->sum('amount'),
            '0',
            2
        );
    }
}
