<?php

namespace App\Console\Commands;

use App\Domain\Access\Role;
use App\Repositories\UserRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** Local and test environments only: one admin and one official with a known password. */
class SeedDemoUsers extends Command
{
    public const PASSWORD = 'password123!#';

    protected $signature = 'users:seed-demo {--force : Run even when APP_ENV is production}';

    protected $description = 'Create the demo admin and official users (password: password123!#)';

    public function handle(UserRepository $users): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to create users with a known password in production.');

            return self::FAILURE;
        }

        foreach ([
            ['email' => 'admin@fis-draw.local', 'name' => 'Demo Admin', 'role' => Role::Admin],
            ['email' => 'official@fis-draw.local', 'name' => 'Demo Official', 'role' => Role::Official],
        ] as $user) {
            $users->saveByEmail($user['email'], $user + ['password' => Hash::make(self::PASSWORD)]);
            $this->line("{$user['role']->value}: {$user['email']}");
        }
        $this->info('Password for both: '.self::PASSWORD);

        return self::SUCCESS;
    }
}
