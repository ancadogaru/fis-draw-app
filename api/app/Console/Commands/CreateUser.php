<?php

namespace App\Console\Commands;

use App\Domain\Access\Role;
use App\Repositories\UserRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateUser extends Command
{
    private const TOKEN_NAME = 'cli';

    /** CLI users sign in with their token; nobody knows this password. */
    private const RANDOM_PASSWORD_LENGTH = 40;

    protected $signature = 'user:create {email} {--name=} {--role=official : admin, official or viewer} {--token-hours=12}';

    protected $description = 'Create a user and print an API token for them';

    public function handle(UserRepository $users): int
    {
        $role = Role::tryFrom((string) $this->option('role'));
        if (! $role) {
            $this->error('Role must be one of: '.implode(', ', Role::values()));

            return self::FAILURE;
        }

        $user = $users->createIfMissing(
            $this->argument('email'),
            ['name' => $this->option('name') ?: Str::before($this->argument('email'), '@'), 'password' => Str::random(self::RANDOM_PASSWORD_LENGTH), 'role' => $role],
        );

        $token = $user->issueToken(self::TOKEN_NAME, (int) $this->option('token-hours'));

        $this->info("User {$user->email} ({$user->role->value})");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
