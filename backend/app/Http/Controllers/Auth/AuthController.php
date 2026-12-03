<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Authenticate the request and start a new session.
     */
    public function login(LoginRequest $request): Response
    {
        $request->authenticate();

        return response()->noContent();
    }

    /**
     * Log the current user out and invalidate the session.
     */
    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /**
     * Return the currently authenticated user with role and permissions.
     */
    public function user(Request $request): JsonResponse
    {
        return response()->json(
            $request->user()->load('role.permissions')
        );
    }
}
