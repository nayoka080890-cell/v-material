<?php

namespace App\Http\Controllers;

use App\Http\Requests\Unit\StoreUnitRequest;
use App\Http\Requests\Unit\UpdateUnitRequest;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class UnitController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Unit::orderBy('name')->get());
    }

    public function store(StoreUnitRequest $request): JsonResponse
    {
        $unit = Unit::create($request->validated());

        return response()->json($unit, 201);
    }

    public function show(Unit $unit): JsonResponse
    {
        return response()->json($unit);
    }

    public function update(UpdateUnitRequest $request, Unit $unit): JsonResponse
    {
        $unit->update($request->validated());

        return response()->json($unit);
    }

    public function destroy(Unit $unit): JsonResponse|Response
    {
        $isInUse = $unit->products()->exists()
            || \App\Models\Product::where('purchase_unit_id', $unit->id)->exists()
            || \App\Models\Product::where('sale_unit_id', $unit->id)->exists()
            || \App\Models\ProductUnitConversion::where('from_unit_id', $unit->id)
                ->orWhere('to_unit_id', $unit->id)
                ->exists();

        if ($isInUse) {
            return response()->json([
                'message' => 'Không thể xóa đơn vị đang được sử dụng.',
            ], 409);
        }

        $unit->delete();

        return response()->noContent();
    }
}
