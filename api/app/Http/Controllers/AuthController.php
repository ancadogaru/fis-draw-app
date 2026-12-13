<?php

namespace App\Http\Controllers;

use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Exchange email and password for a 12-hour API token. */
    public function token(Request $request, AuditLogger $audit, UserRepository $users): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ]);
        $user = $users->findByEmail($data['email']);
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['These credentials do not match.']]);
        }

        $abilities = $user->canDraw() ? ['draws:create', 'draws:read-test'] : ['draws:read'];
        $token = $user->createToken($data['device_name'] ?? 'api', $abilities, now()->addHours(12));
        $audit->record('auth.token_created', $user, 'user', (string) $user->id, ['device' => $data['device_name'] ?? 'api']);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => $user->only('id', 'name', 'email', 'role'),
        ], 201);
    }

    public function logout(Request $request, UserRepository $users): JsonResponse
    {
        $users->revokeCurrentToken($request->user());

        return response()->json(['status' => 'ok']);
    }
}
