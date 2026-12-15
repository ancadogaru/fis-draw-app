<?php

namespace App\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditSubject;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Signing in and out of the API. */
class AuthTokenService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Exchange email and password for a 12-hour API token.
     *
     * @return array<string, mixed>
     */
    public function issue(string $email, string $password, ?string $deviceName): array
    {
        $user = $this->users->findByEmail($email);
        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['email' => ['These credentials do not match.']]);
        }

        $device = $deviceName ?? User::DEFAULT_TOKEN_NAME;
        $token = $user->issueToken($device);
        $this->audit->record(AuditAction::AuthTokenCreated, $user, AuditSubject::User, (string) $user->id, ['device' => $device]);

        return [
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => $user->only('id', 'name', 'email', 'role'),
        ];
    }

    public function revoke(User $user): void
    {
        $this->users->revokeCurrentToken($user);
    }
}
