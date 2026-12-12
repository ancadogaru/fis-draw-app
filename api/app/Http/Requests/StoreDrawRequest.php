<?php

namespace App\Http\Requests;

use App\Domain\Draw\RuleSet;
use App\Enums\SeedingType;
use Illuminate\Foundation\Http\FormRequest;

class StoreDrawRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canDraw();
    }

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
            'mode' => ['sometimes', 'in:official,test'],
            'competition' => ['sometimes', 'nullable', 'array'],
            'competition.name' => ['sometimes', 'string', 'max:200'],
            'competition.codex' => ['sometimes', 'nullable', 'string', 'max:16'],
            'competition.place' => ['sometimes', 'nullable', 'string', 'max:100'],
            'competition.date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'competition.discipline' => ['sometimes', 'nullable', 'string', 'max:32'],

            'athletes' => ['required', 'array', 'min:1', 'max:500'],
            'athletes.*' => ['array'],
            'athletes.*.fis_code' => ['required', 'regex:/^[0-9]{1,16}$/', 'distinct'],
            'athletes.*.name' => ['required', 'string', 'max:200'],
            'athletes.*.birth_year' => ['required', 'integer', 'between:1900,'.$year],
            'athletes.*.nation' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'athletes.*.seeding' => ['sometimes', 'nullable', 'array'],

            'groups' => ['sometimes', 'array', 'min:1', 'max:20'],
            'groups.*.from' => ['required_with:groups', 'integer', 'min:1'],
            'groups.*.to' => ['nullable', 'integer', 'min:1'],
            'groups.*.order' => ['sometimes', 'in:'.implode(',', RuleSet::ORDERS)],

            'rule_set_id' => ['sometimes', 'nullable', 'integer'],
            'rule_set' => ['sometimes', 'array'],
            'rule_set.name' => ['sometimes', 'string', 'max:100'],
            'rule_set.seeding_field' => ['sometimes', 'in:'.implode(',', SeedingType::values())],
            'rule_set.seeding_order' => ['sometimes', 'in:asc,desc'],
            'rule_set.tie_policy' => ['sometimes', 'in:'.implode(',', RuleSet::TIE_POLICIES)],
            'rule_set.groups' => ['sometimes', 'array', 'min:1', 'max:20'],
            'rule_set.groups.*.from' => ['required_with:rule_set.groups', 'integer', 'min:1'],
            'rule_set.groups.*.to' => ['nullable', 'integer', 'min:1'],
            'rule_set.groups.*.order' => ['sometimes', 'in:'.implode(',', RuleSet::ORDERS)],
        ];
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
            foreach ($athletes as $i => $a) {
                if (is_array($a) && isset($a['fis_code']) && is_int($a['fis_code'])) {
                    $athletes[$i]['fis_code'] = (string) $a['fis_code'];
                }
            }
            $this->merge(['athletes' => $athletes]);
        }
    }
}
