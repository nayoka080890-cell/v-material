<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Authenticate the request and issue an API token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $request->authenticate();

        $token = $request->user()->createToken(
            'browser',
            ['*'],
            now()->addMinutes(config('session.lifetime'))
        );

        return response()->json(['token' => $token->plainTextToken]);
    }

    /**
     * Revoke the current API token.
     */
    public function logout(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 401);
        $token->delete();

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
