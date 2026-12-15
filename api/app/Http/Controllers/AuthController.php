<?php

namespace App\Http\Controllers;

use App\Domain\Monitoring\HealthState;
use App\Services\AuthTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    /** Exchange email and password for a 12-hour API token. */
    public function token(Request $request, AuthTokenService $auth): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ]);

        $deviceName = $data['device_name'] ?? null;

        $issued = $auth->issue($data['email'], $data['password'], $deviceName);

        return response()->json($issued, Response::HTTP_CREATED);
    }

    public function logout(Request $request, AuthTokenService $auth): JsonResponse
    {
        $auth->revoke($request->user());

        return response()->json(['status' => HealthState::Ok]);
    }
}
