<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;

/** A published, read-only version of a competition's draw rules. */
class RuleSetVersion extends Model
{
    use Immutable;

    protected $table = 'rule_sets';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['definition' => 'array', 'is_example' => 'boolean', 'published_at' => 'datetime'];
    }
}
