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
            ->filter(fn ($score) => $discipline === null || $score->discipline === $discipline || $score->discipline === null)
            ->sortBy([
                fn ($seeding1, $seeding2) => ($seeding2->discipline === $discipline) <=> ($seeding1->discipline === $discipline),
                fn ($seeding1, $seeding2) => $seeding2->valid_from <=> $seeding1->valid_from,
            ]);
        foreach ($rows as $score) {
            $key = $score->type->value;
            if (! array_key_exists($key, $out)) {
                $out[$key] = $score->type->isInteger() ? (int) $score->value : (float) $score->value;
            }
        }

        return $out;
    }
}
