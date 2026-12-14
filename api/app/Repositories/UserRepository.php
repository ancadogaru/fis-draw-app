<?php

namespace App\Repositories;

use App\Models\User;

interface UserRepository
{
    public function findByEmail(string $email): ?User;

    /**
     * Creates the user, or updates the one with this email.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function saveByEmail(string $email, array $attributes): User;

    /**
     * Creates the user only if no user has this email.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createIfMissing(string $email, array $attributes): User;

    public function revokeCurrentToken(User $user): void;
}
