<?php

namespace App\Http\Controllers;

use App\Http\Requests\TonProfile\StoreTonProfileRequest;
use App\Http\Requests\TonProfile\UpdateTonProfileRequest;
use App\Models\TonProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class TonProfileController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(TonProfile::orderBy('name')->get());
    }

    public function store(StoreTonProfileRequest $request): JsonResponse
    {
        $tonProfile = TonProfile::create($request->validated());

        return response()->json($tonProfile, 201);
    }

    public function show(TonProfile $tonProfile): JsonResponse
    {
        return response()->json($tonProfile);
    }

    public function update(UpdateTonProfileRequest $request, TonProfile $tonProfile): JsonResponse
    {
        $tonProfile->update($request->validated());

        return response()->json($tonProfile);
    }

    // tasks_addition/phase07/task_25.md — không xóa cứng nếu đã có Product tham chiếu; nhân viên chỉ
    // có thể chuyển status sang inactive (Rule 15.1 ui-ux-rules.md: ưu tiên Inactive hơn Delete).
    public function destroy(TonProfile $tonProfile): JsonResponse|Response
    {
        if ($tonProfile->products()->exists()) {
            return response()->json([
                'message' => 'Không thể xóa loại sóng đang được sử dụng. Hãy chuyển sang "Ngừng hoạt động".',
            ], 409);
        }

        $tonProfile->delete();

        return response()->noContent();
    }
}
