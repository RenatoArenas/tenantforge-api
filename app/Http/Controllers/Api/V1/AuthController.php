<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\IssueAccessToken;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request, IssueAccessToken $issueAccessToken): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower($credentials['email']);
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! $user->is_active || ! Hash::check($credentials['password'], $user->password)) {
            return Api::error($request, 'Invalid credentials.', 'unauthenticated', 401);
        }

        return response()->json($issueAccessToken($user));
    }

    public function logout(Request $request): JsonResponse
    {
        auth('api')->logout();

        return response()->json([
            'message' => 'Logged out.',
            'request_id' => $request->headers->get('X-Request-Id'),
        ]);
    }
}
