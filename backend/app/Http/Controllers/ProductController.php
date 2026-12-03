<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    private const WITH = ['category', 'unit', 'purchaseUnit', 'saleUnit'];

    public function index(Request $request): JsonResponse
    {
        $query = Product::with(self::WITH);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%"));
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $data = $request->validated();
        // Cột DB có default 0 nhưng không nullable — tự thay null bằng 0 khi nhân viên để trống giá
        // lúc tạo mới (PurchaseReceivingController sẽ tự cập nhật lại sau lần Nhận hàng đầu tiên).
        $data['purchase_price'] ??= 0;
        $data['selling_price'] ??= 0;

        $product = Product::create($data);

        return response()->json($product->load(self::WITH), 201);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json($product->load([...self::WITH, 'unitConversions.fromUnit', 'unitConversions.toUnit']));
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $data = $request->validated();
        foreach (['purchase_price', 'selling_price'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = 0;
            }
        }

        $product->update($data);

        return response()->json($product->load(self::WITH));
    }

    public function destroy(Product $product): Response
    {
        $product->delete();

        return response()->noContent();
    }
}
