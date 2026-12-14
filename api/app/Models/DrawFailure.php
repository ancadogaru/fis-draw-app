<?php

namespace App\Models;

use App\Domain\Draw\DrawMode;
use App\Domain\Draw\FailureStage;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class DrawFailure extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'replayed_from_spool' => 'boolean', 'stage' => FailureStage::class, 'mode' => DrawMode::class];
    }
}
