<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The committed secret a failed online draw can still be drawn with, using witnessed dice. Never serialized to the API. */
class DiceFallback extends Model
{
    protected $primaryKey = 'failure_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['server_secret'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->draw_id === null && $this->expires_at->isFuture();
    }
}
