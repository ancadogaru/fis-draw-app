<?php

namespace App\Repositories\Eloquent;

use App\Repositories\Database;
use Illuminate\Support\Facades\DB;

class EloquentDatabase implements Database
{
    public function transaction(callable $work): mixed
    {
        return DB::transaction(fn () => $work());
    }

    public function ping(): void
    {
        DB::select('select 1');
    }
}
