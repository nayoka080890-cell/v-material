<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\StoreProductUnitConversionRequest;
use App\Http\Requests\Product\UpdateProductUnitConversionRequest;
use App\Models\Product;
use App\Models\ProductUnitConversion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ProductUnitConversionController extends Controller
{
    public function index(Product $product): JsonResponse
    {
        return response()->json(
            $product->unitConversions()->with(['fromUnit', 'toUnit'])->get()
        );
    }

    public function store(StoreProductUnitConversionRequest $request, Product $product): JsonResponse
    {
        $conversion = $product->unitConversions()->create($request->validated());

        return response()->json($conversion->load(['fromUnit', 'toUnit']), 201);
    }

    public function update(
        UpdateProductUnitConversionRequest $request,
        Product $product,
        ProductUnitConversion $unitConversion
    ): JsonResponse {
        $this->ensureBelongsToProduct($product, $unitConversion);

        $unitConversion->update($request->validated());

        return response()->json($unitConversion->load(['fromUnit', 'toUnit']));
    }

    public function destroy(Product $product, ProductUnitConversion $unitConversion): Response
    {
        $this->ensureBelongsToProduct($product, $unitConversion);

        $unitConversion->delete();

        return response()->noContent();
    }

    private function ensureBelongsToProduct(Product $product, ProductUnitConversion $unitConversion): void
    {
        if ($unitConversion->product_id !== $product->id) {
            throw new NotFoundHttpException();
        }
    }
}
