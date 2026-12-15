<?php

namespace App\Http\Controllers;

use App\Domain\Monitoring\HealthState;
use App\Http\Requests\IssueTokenRequest;
use App\Services\AuthTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    /** Exchange email and password for a 12-hour API token. */
    public function token(IssueTokenRequest $request, AuthTokenService $auth): JsonResponse
    {
        $email = $request->validated('email');
        $password = $request->validated('password');
        $deviceName = $request->validated('device_name');

        $issued = $auth->issue($email, $password, $deviceName);

        return response()->json($issued, Response::HTTP_CREATED);
    }

    public function logout(Request $request, AuthTokenService $auth): JsonResponse
    {
        $auth->revoke($request->user());

        return response()->json(['status' => HealthState::Ok]);
    }
}
