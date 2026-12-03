<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\UpdateUserRoleRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(User::with('role')->get(['id', 'name', 'email', 'status', 'role_id']));
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user): JsonResponse
    {
        $user->update(['role_id' => $request->validated('role_id')]);

        return response()->json($user->load('role.permissions'));
    }
}
