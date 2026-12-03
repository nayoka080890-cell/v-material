<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerPayment\StoreCustomerPaymentRequest;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\CustomerReturn;
use App\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerPaymentController extends Controller
{
    private const WITH = ['customer', 'allocations.salesOrder'];

    public function index(Request $request): JsonResponse
    {
        $query = CustomerPayment::query()->with(self::WITH);

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->integer('customer_id'));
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

    public function show(CustomerPayment $customerPayment): JsonResponse
    {
        return response()->json($customerPayment->load(self::WITH));
    }

    public function store(StoreCustomerPaymentRequest $request): JsonResponse
    {
        $customerId = (int) $request->validated('customer_id');
        $amount = (string) $request->validated('amount');
        $manualAllocations = $request->validated('allocations') ?? [];

        // Task 20 / overview §43: nhân viên chọn order để phân bổ; phần còn lại (hoặc toàn bộ nếu không
        // chọn order nào) được tự động phân bổ theo thứ tự nợ cũ nhất trước (BR-017).
        $finalAllocations = $this->resolveAllocations($customerId, $amount, $manualAllocations);

        $payment = DB::transaction(function () use ($request, $amount, $finalAllocations) {
            // Code depends on the auto-increment id, so create with a temporary unique
            // placeholder first, then set the final formatted code.
            $payment = CustomerPayment::create([
                'code' => 'TMP-'.Str::random(12),
                'customer_id' => $request->validated('customer_id'),
                'amount' => $amount,
                'payment_date' => $request->validated('payment_date'),
                'method' => $request->validated('method'),
                'notes' => $request->validated('notes'),
            ]);
            $payment->update(['code' => 'CP-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($finalAllocations as $salesOrderId => $allocatedAmount) {
                if (bccomp($allocatedAmount, '0', 2) > 0) {
                    $payment->allocations()->create([
                        'sales_order_id' => $salesOrderId,
                        'amount' => $allocatedAmount,
                    ]);
                }
            }

            return $payment;
        });

        return response()->json($payment->load(self::WITH), 201);
    }

    // overview/10-payments-and-debt.md §44: Total Receivable - Payments (- Valid Adjustments, chưa có ở V1) = Remaining.
    // Sales Order là nguồn công nợ (không phụ thuộc đã giao hay chưa — BR-014: khách có thể trả trước khi giao).
    public function receivableSummary(Request $request): JsonResponse
    {
        $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
        ]);

        $customerId = $request->integer('customer_id');

        $totalReceivable = '0.00';
        SalesOrder::query()
            ->with('items')
            ->where('customer_id', $customerId)
            ->where('status', '!=', 'cancelled')
            ->get()
            ->each(function (SalesOrder $so) use (&$totalReceivable) {
                $totalReceivable = bcadd($totalReceivable, $this->salesOrderTotal($so), 2);
            });

        $totalPaid = bcadd(
            (string) (CustomerPayment::where('customer_id', $customerId)->sum('amount')),
            '0',
            2
        );

        // Task 22 / overview §44: Return là 1 trong các nghiệp vụ làm giảm công nợ phải thu.
        $totalReturns = '0.00';
        CustomerReturn::query()
            ->with('items')
            ->where('customer_id', $customerId)
            ->get()
            ->each(function (CustomerReturn $return) use (&$totalReturns) {
                $totalReturns = bcadd($totalReturns, $return->total_amount, 2);
            });

        return response()->json([
            'customer_id' => $customerId,
            'total_receivable' => $totalReceivable,
            'total_paid' => $totalPaid,
            'total_returns' => $totalReturns,
            'remaining_receivable' => bcsub(bcsub($totalReceivable, $totalPaid, 2), $totalReturns, 2),
        ]);
    }

    // Task 20: danh sách Sales Order (chưa hủy) của khách hàng kèm công nợ còn lại theo từng đơn — dùng cho
    // UI chọn order để phân bổ thanh toán. Sắp xếp nợ cũ nhất trước, đúng thứ tự auto-allocation sẽ dùng.
    public function customerSalesOrders(Request $request): JsonResponse
    {
        $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
        ]);

        $orders = SalesOrder::query()
            ->with('items')
            ->where('customer_id', $request->integer('customer_id'))
            ->where('status', '!=', 'cancelled')
            ->oldest()
            ->get();

        $result = $orders->map(function (SalesOrder $so) {
            $total = $this->salesOrderTotal($so);
            $allocated = $this->allocatedToOrder($so->id);

            return [
                'id' => $so->id,
                'code' => $so->code,
                'status' => $so->status,
                'total_amount' => $total,
                'allocated_amount' => $allocated,
                'remaining_amount' => bcsub($total, $allocated, 2),
            ];
        })->values();

        return response()->json($result);
    }

    /**
     * Xác định số tiền cuối cùng được phân bổ cho từng Sales Order (đã gộp cả phần nhân viên tự chọn và
     * phần hệ thống tự động phân bổ theo nợ cũ nhất), trả về mảng [sales_order_id => amount].
     *
     * @param  array<int, array<string, mixed>>  $manualAllocations
     * @return array<int, string>
     */
    private function resolveAllocations(int $customerId, string $amount, array $manualAllocations): array
    {
        /** @var array<int, string> $allocatedSoFar */
        $allocatedSoFar = [];

        $manualTotal = '0.00';
        foreach ($manualAllocations as $alloc) {
            $so = SalesOrder::with('items')->find($alloc['sales_order_id']);
            if (! $so || $so->customer_id !== $customerId) {
                throw ValidationException::withMessages([
                    'allocations' => ['Đơn bán hàng không thuộc khách hàng này.'],
                ]);
            }

            if ($so->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'allocations' => ["Không thể phân bổ cho đơn bán hàng \"{$so->code}\" đã hủy."],
                ]);
            }

            $already = $allocatedSoFar[$so->id] ?? '0';
            $remainingDebt = bcsub($this->salesOrderTotal($so), bcadd($this->allocatedToOrder($so->id), $already, 2), 2);

            $allocAmount = (string) $alloc['amount'];
            if (bccomp($allocAmount, $remainingDebt, 2) > 0) {
                throw ValidationException::withMessages([
                    'allocations' => ["Số tiền phân bổ cho đơn \"{$so->code}\" vượt quá công nợ còn lại ({$remainingDebt})."],
                ]);
            }

            $allocatedSoFar[$so->id] = bcadd($already, $allocAmount, 2);
            $manualTotal = bcadd($manualTotal, $allocAmount, 2);
        }

        if (bccomp($manualTotal, $amount, 2) > 0) {
            throw ValidationException::withMessages([
                'allocations' => ['Tổng số tiền phân bổ không được vượt quá số tiền thanh toán.'],
            ]);
        }

        $remainder = bcsub($amount, $manualTotal, 2);

        if (bccomp($remainder, '0', 2) > 0) {
            // BR-017: Unallocated payment uses oldest debt first.
            $oldestOrders = SalesOrder::query()
                ->with('items')
                ->where('customer_id', $customerId)
                ->where('status', '!=', 'cancelled')
                ->oldest()
                ->get();

            foreach ($oldestOrders as $so) {
                if (bccomp($remainder, '0', 2) <= 0) {
                    break;
                }

                $already = $allocatedSoFar[$so->id] ?? '0';
                $remainingDebt = bcsub($this->salesOrderTotal($so), bcadd($this->allocatedToOrder($so->id), $already, 2), 2);
                if (bccomp($remainingDebt, '0', 2) <= 0) {
                    continue;
                }

                $take = bccomp($remainingDebt, $remainder, 2) >= 0 ? $remainder : $remainingDebt;
                $allocatedSoFar[$so->id] = bcadd($already, $take, 2);
                $remainder = bcsub($remainder, $take, 2);
            }
        }

        return $allocatedSoFar;
    }

    private function salesOrderTotal(SalesOrder $salesOrder): string
    {
        $total = '0.00';
        foreach ($salesOrder->items as $item) {
            $lineTotal = bcsub(
                bcmul((string) $item->quantity, (string) $item->selling_price, 2),
                (string) $item->discount,
                2
            );
            $total = bcadd($total, $lineTotal, 2);
        }

        return $total;
    }

    private function allocatedToOrder(int $salesOrderId): string
    {
        return bcadd((string) CustomerPaymentAllocation::where('sales_order_id', $salesOrderId)->sum('amount'), '0', 2);
    }
}
