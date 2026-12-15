<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Collection;

class EloquentUserRepository implements UserRepository
{
    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    public function findMany(array $ids): Collection
    {
        return User::whereKey($ids)->get()->keyBy('id');
    }

    /** @param  array<string, mixed>  $attributes */
    public function saveByEmail(string $email, array $attributes): User
    {
        return User::updateOrCreate(['email' => $email], $attributes);
    }

    /** @param  array<string, mixed>  $attributes */
    public function createIfMissing(string $email, array $attributes): User
    {
        return User::firstOrCreate(['email' => $email], $attributes);
    }

    public function revokeCurrentToken(User $user): void
    {
        // Sanctum types this as never null, but a request without a bearer token has none.
        $user->currentAccessToken()?->delete(); // @phpstan-ignore nullsafe.neverNull
    }
}
