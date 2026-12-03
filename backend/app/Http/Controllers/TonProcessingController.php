<?php

namespace App\Http\Controllers;

use App\Http\Requests\TonProcessing\StoreTonProcessingRequest;
use App\Http\Requests\TonProcessing\UpdateTonProcessingRequest;
use App\Models\InventorySource;
use App\Models\Product;
use App\Models\TonProcessing;
use App\Models\TonProfile;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TonProcessingController extends Controller
{
    private const WITH = [
        'sourceInventorySource.product', 'outputInventorySource', 'outputProduct', 'tonProfile',
    ];

    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = TonProcessing::query()->with(self::WITH);

        if ($request->filled('output_product_id')) {
            $query->where('output_product_id', $request->integer('output_product_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('search')) {
            $query->where('code', 'like', '%'.$request->string('search').'%');
        }

        if ($request->filled('date_from')) {
            $query->whereDate('processed_date', '>=', $request->string('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('processed_date', '<=', $request->string('date_to'));
        }

        return response()->json($query->latest('processed_date')->latest('id')->get());
    }

    public function show(TonProcessing $tonProcessing): JsonResponse
    {
        return response()->json($tonProcessing->load(self::WITH));
    }

    // tasks_addition/phase07/task_26.md — nhân viên chỉ chọn nguồn + độ dài/tấm x số tấm + loại sóng;
    // output_product_id/quantity_consumed/quantity_produced do backend tự suy ra/tính, không nhận trực
    // tiếp từ request nữa.
    public function store(StoreTonProcessingRequest $request): JsonResponse
    {
        $processing = $this->performCut($request->validated());

        return response()->json($processing->load(self::WITH), 201);
    }

    // tasks_addition/phase07/task_27.md — "Sửa" = Hủy bản ghi cũ (hoàn tác tồn kho) rồi tạo lại bản ghi
    // mới với thông số mới, thay vì tính delta (đơn giản và an toàn hơn).
    public function update(UpdateTonProcessingRequest $request, TonProcessing $tonProcessing): JsonResponse
    {
        $data = $request->validated();
        $reason = $data['reason'] ?? null;
        unset($data['reason']);

        $processing = DB::transaction(function () use ($tonProcessing, $data, $reason) {
            $this->cancelProcessing($tonProcessing, $reason ?? 'Sửa lại thông số gia công', 'update');

            return $this->performCut($data);
        });

        return response()->json($processing->load(self::WITH));
    }

    // tasks_addition/phase07/task_27.md — Hủy 1 lần gia công đã xác nhận, hoàn tác tồn kho đúng chiều.
    public function cancel(Request $request, TonProcessing $tonProcessing): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($tonProcessing, $validated) {
            $this->cancelProcessing($tonProcessing, $validated['reason'] ?? null, 'cancel');
        });

        return response()->json($tonProcessing->fresh()->load(self::WITH));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function performCut(array $data): TonProcessing
    {
        $source = InventorySource::with('product')->findOrFail($data['source_inventory_source_id']);
        $tonProfile = TonProfile::findOrFail($data['ton_profile_id']);
        $lengthPerSheet = number_format((float) $data['length_per_sheet'], 3, '.', '');
        $sheetCount = (int) $data['sheet_count'];

        if ($source->product->product_type !== 'ton') {
            throw ValidationException::withMessages([
                'source_inventory_source_id' => ['Chỉ áp dụng gia công cho cuộn tôn.'],
            ]);
        }

        $totalMeters = bcmul($lengthPerSheet, (string) $sheetCount, 3);

        if (bccomp($totalMeters, (string) $source->remaining_length, 3) > 0) {
            throw ValidationException::withMessages([
                'sheet_count' => ["Tổng số mét cần cắt ({$totalMeters}m) vượt quá lượng còn lại của cuộn nguồn ({$source->remaining_length}m)."],
            ]);
        }

        return DB::transaction(function () use ($source, $tonProfile, $lengthPerSheet, $sheetCount, $totalMeters, $data) {
            $outputProduct = $this->findOrCreateOutputProduct($source->product, $lengthPerSheet, $tonProfile);

            $estimatedWeight = (float) $source->original_length > 0
                ? round(((float) $totalMeters / (float) $source->original_length) * (float) $source->original_weight, 3)
                : 0;

            $source->decrement('remaining_length', (float) $totalMeters);

            $outputSource = InventorySource::create([
                'code' => 'TMP-'.Str::random(12),
                'product_id' => $outputProduct->id,
                'warehouse_id' => $source->warehouse_id,
                'purchase_receiving_item_id' => null,
                'parent_source_id' => $source->id,
                'original_length' => $totalMeters,
                'original_weight' => $estimatedWeight,
                'remaining_length' => $totalMeters,
                'purchase_price_per_kg' => $source->purchase_price_per_kg,
            ]);
            $outputSource->update(['code' => 'PRC'.str_pad((string) $outputSource->id, 6, '0', STR_PAD_LEFT)]);

            $processing = TonProcessing::create([
                'code' => 'TMP-'.Str::random(12),
                'source_inventory_source_id' => $source->id,
                'output_product_id' => $outputProduct->id,
                'output_inventory_source_id' => $outputSource->id,
                'quantity_consumed' => $totalMeters,
                'quantity_produced' => $totalMeters,
                'length_per_sheet' => $lengthPerSheet,
                'sheet_count' => $sheetCount,
                'ton_profile_id' => $tonProfile->id,
                'processed_date' => $data['processed_date'],
                'notes' => $data['notes'] ?? null,
                'status' => 'active',
            ]);
            $processing->update(['code' => 'PRO-'.str_pad((string) $processing->id, 6, '0', STR_PAD_LEFT)]);

            $this->inventoryService->decrease(
                $source->product_id, $source->warehouse_id, (float) $totalMeters,
                'ton_processing', TonProcessing::class, $processing->id
            );
            $this->inventoryService->increase(
                $outputProduct->id, $source->warehouse_id, (float) $totalMeters,
                'ton_processing', TonProcessing::class, $processing->id
            );

            $this->auditLogger->record(
                $processing, $processing->code, 'create',
                null,
                [
                    'source_inventory_source_id' => $source->id,
                    'output_product_id' => $outputProduct->id,
                    'quantity_consumed' => $totalMeters,
                ],
                null,
                request()->user()?->id
            );

            return $processing;
        });
    }

    // Định danh "sản phẩm đầu ra giống nhau" theo đúng bộ (Product nguồn, length, ton_profile_id) —
    // KHÔNG tính số tấm. Nếu đã có thì dùng lại, nếu chưa có thì tự tạo mới (mục 3.5.b).
    private function findOrCreateOutputProduct(Product $sourceProduct, string $lengthPerSheet, TonProfile $tonProfile): Product
    {
        $existing = Product::query()
            ->where('based_on_product_id', $sourceProduct->id)
            ->where('ton_profile_id', $tonProfile->id)
            ->where('length', $lengthPerSheet)
            ->first();

        if ($existing) {
            return $existing;
        }

        $saleUnitId = $sourceProduct->sale_unit_id ?? $sourceProduct->unit_id;

        $outputProduct = Product::create([
            'sku' => 'TMP-'.Str::random(12),
            'name' => "{$sourceProduct->name} - {$lengthPerSheet}m - {$tonProfile->name}",
            'category_id' => $sourceProduct->category_id,
            'unit_id' => $saleUnitId,
            'purchase_unit_id' => $sourceProduct->purchase_unit_id,
            'sale_unit_id' => $saleUnitId,
            'product_type' => 'ton',
            'ton_profile_id' => $tonProfile->id,
            'based_on_product_id' => $sourceProduct->id,
            'length' => $lengthPerSheet,
            'width' => $sourceProduct->width,
            'thickness' => $sourceProduct->thickness,
            'purchase_price' => $sourceProduct->purchase_price,
            'selling_price' => $sourceProduct->selling_price,
            'status' => 'active',
        ]);
        $outputProduct->update(['sku' => 'TONCUT'.str_pad((string) $outputProduct->id, 6, '0', STR_PAD_LEFT)]);

        return $outputProduct;
    }

    // tasks_addition/phase07/task_27.md — hoàn tác đúng chiều: cộng trả remaining_length cho cuộn nguồn,
    // vô hiệu hóa InventorySource đầu ra, trừ/cộng lại inventory_stocks tương ứng. Chặn nếu nguồn đầu ra
    // đã bị tiêu thụ ở nghiệp vụ khác (giao hàng đã xác nhận hoặc đã bị gia công tiếp).
    private function cancelProcessing(TonProcessing $tonProcessing, ?string $reason, string $auditAction): void
    {
        if ($tonProcessing->status === 'cancelled') {
            throw ValidationException::withMessages([
                'id' => ['Lần gia công này đã bị hủy trước đó.'],
            ]);
        }

        $outputSource = InventorySource::findOrFail($tonProcessing->output_inventory_source_id);
        $source = InventorySource::findOrFail($tonProcessing->source_inventory_source_id);

        if (bccomp((string) $outputSource->remaining_length, (string) $outputSource->original_length, 3) !== 0) {
            throw ValidationException::withMessages([
                'id' => ["Không thể hủy/sửa: sản phẩm đầu ra ({$outputSource->code}) đã được xuất/giao một phần."],
            ]);
        }

        if ($outputSource->children()->exists()) {
            throw ValidationException::withMessages([
                'id' => ["Không thể hủy/sửa: sản phẩm đầu ra ({$outputSource->code}) đã bị gia công tiếp một lần nữa."],
            ]);
        }

        $quantityConsumed = (string) $tonProcessing->quantity_consumed;
        $quantityProduced = (string) $tonProcessing->quantity_produced;

        $source->increment('remaining_length', (float) $quantityConsumed);

        $outputSource->update(['remaining_length' => 0, 'status' => 'cancelled']);

        $this->inventoryService->increase(
            $source->product_id, $source->warehouse_id, (float) $quantityConsumed,
            'ton_processing_cancel', TonProcessing::class, $tonProcessing->id
        );
        $this->inventoryService->decrease(
            $tonProcessing->output_product_id, $outputSource->warehouse_id, (float) $quantityProduced,
            'ton_processing_cancel', TonProcessing::class, $tonProcessing->id
        );

        $tonProcessing->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ]);

        $this->auditLogger->record(
            $tonProcessing, $tonProcessing->code, $auditAction,
            ['status' => 'active'],
            ['status' => 'cancelled'],
            $reason,
            request()->user()?->id
        );
    }
}
