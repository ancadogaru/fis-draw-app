<?php

namespace App\Domain\Access;

use Illuminate\Contracts\Auth\Access\Gate;

/** Guard: the signed-in user may run and confirm draws. Inject it and call it first thing in the action; denies with the usual 403. */
final class UserCanDraw
{
    public function __construct(private readonly Gate $gate) {}

    public function __invoke(): void
    {
        $this->gate->authorize(Permission::Draw->value);
    }
}
