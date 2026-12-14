<?php

namespace App\Http\Requests;

use App\Domain\Draw\DrawMode;
use App\Domain\Draw\SeedingType;
use App\Domain\Draw\StartList;
use App\Http\Requests\Concerns\RuleSetRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreDrawRequest extends FormRequest
{
    use RuleSetRules;

    public function authorize(): bool
    {
        return (bool) $this->user()?->canDraw();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $year = (int) date('Y');
        $points = ['nullable', 'numeric', 'min:0', 'max:999999', 'decimal:0,2'];

        // One rule per seeding type, at the top level of the athlete (as in the brief) or under "seeding".
        $seeding = [];
        foreach (SeedingType::cases() as $type) {
            $rule = $type->isInteger() ? ['nullable', 'integer', 'min:1'] : $points;
            $seeding["athletes.*.{$type->value}"] = $rule;
            $seeding["athletes.*.seeding.{$type->value}"] = $rule;
        }

        return $seeding + [
            'mode' => ['sometimes', DrawMode::rule()],
            'competition' => ['sometimes', 'nullable', 'array'],
            'competition.name' => ['sometimes', 'string', 'max:200'],
            'competition.codex' => ['sometimes', 'nullable', 'string', 'max:16'],
            'competition.place' => ['sometimes', 'nullable', 'string', 'max:100'],
            'competition.date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'competition.discipline' => ['sometimes', 'nullable', 'string', 'max:32'],

            'athletes' => ['required', 'array', 'min:1', 'max:'.StartList::MAX_ATHLETES],
            'athletes.*' => ['array'],
            'athletes.*.fis_code' => ['required', 'regex:/^[0-9]{1,16}$/', 'distinct'],
            'athletes.*.name' => ['required', 'string', 'max:200'],
            'athletes.*.birth_year' => ['required', 'integer', 'between:1900,'.$year],
            'athletes.*.nation' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'athletes.*.seeding' => ['sometimes', 'nullable', 'array'],

            'rule_set_id' => ['sometimes', 'nullable', 'integer'],
            'rule_set' => ['sometimes', 'array'],
            'rule_set.name' => ['sometimes', 'string', 'max:100'],
        ] + self::groupRules('groups') + self::ruleSetRules('rule_set');
    }

    public function messages(): array
    {
        return ['athletes.*.fis_code.distinct' => 'This FIS code appears more than once in the start list. Keep one row per athlete.'];
    }

    /** fis_code may arrive as a number; FIS codes are identifiers, so keep them as strings. */
    protected function prepareForValidation(): void
    {
        $athletes = $this->input('athletes');
        if (is_array($athletes)) {
            foreach ($athletes as $index => $athlete) {
                if (is_array($athlete) && isset($athlete['fis_code']) && is_int($athlete['fis_code'])) {
                    $athletes[$index]['fis_code'] = (string) $athlete['fis_code'];
                }
            }
            $this->merge(['athletes' => $athletes]);
        }
    }
}
