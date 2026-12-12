<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Athlete extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['fis_points' => 'decimal:2', 'birth_year' => 'integer'];
    }
}
