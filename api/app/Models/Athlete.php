<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Athlete extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['birth_year' => 'integer'];
    }

    /** @return HasMany<AthleteSeeding, $this> */
    public function seedings(): HasMany
    {
        return $this->hasMany(AthleteSeeding::class);
    }

    /**
     * The latest value of each seeding type, as a draw request expects it:
     * ['fis_points' => 12.3, 'wcsl_points' => 450.0].
     *
     * With a discipline, values for that discipline win over overall (null)
     * values. Without one, the latest value of each type is used, whatever
     * its discipline.
     *
     * @return array<string, float|int>
     */
    public function currentSeeding(?string $discipline = null): array
    {
        $out = [];
        $rows = $this->seedings
            ->filter(fn ($s) => $discipline === null || $s->discipline === $discipline || $s->discipline === null)
            ->sortBy([
                fn ($a, $b) => ($b->discipline === $discipline) <=> ($a->discipline === $discipline),
                fn ($a, $b) => $b->valid_from <=> $a->valid_from,
            ]);
        foreach ($rows as $s) {
            $key = $s->type->value;
            if (! array_key_exists($key, $out)) {
                $out[$key] = $s->type->isInteger() ? (int) $s->value : (float) $s->value;
            }
        }

        return $out;
    }
}
