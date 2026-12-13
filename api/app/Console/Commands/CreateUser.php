<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateUser extends Command
{
    protected $signature = 'user:create {email} {--name=} {--role=official : admin, official or viewer} {--token-hours=12}';

    protected $description = 'Create a user and print an API token for them';

    public function handle(UserRepository $users): int
    {
        $role = $this->option('role');
        if (! in_array($role, User::ROLES, true)) {
            $this->error('Role must be one of: '.implode(', ', User::ROLES));

            return self::FAILURE;
        }

        $user = $users->createIfMissing(
            $this->argument('email'),
            ['name' => $this->option('name') ?: Str::before($this->argument('email'), '@'), 'password' => Str::random(40), 'role' => $role],
        );

        $abilities = $user->canDraw() ? ['draws:create', 'draws:read-test'] : ['draws:read'];
        $token = $user->createToken('cli', $abilities, now()->addHours((int) $this->option('token-hours')));

        $this->info("User {$user->email} ({$user->role})");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
