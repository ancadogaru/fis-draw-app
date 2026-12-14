<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A failed online draw that its official can still make with witnessed dice: once, with the same request, before it expires. */
class DiceFallback extends Model
{
    protected $primaryKey = 'failure_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->draw_id === null && $this->expires_at->isFuture();
    }
}
