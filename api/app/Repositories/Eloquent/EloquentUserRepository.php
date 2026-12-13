<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\UserRepository;

class EloquentUserRepository implements UserRepository
{
    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    public function saveByEmail(string $email, array $attributes): User
    {
        return User::updateOrCreate(['email' => $email], $attributes);
    }

    public function createIfMissing(string $email, array $attributes): User
    {
        return User::firstOrCreate(['email' => $email], $attributes);
    }

    public function revokeCurrentToken(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
