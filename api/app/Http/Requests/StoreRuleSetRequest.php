<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RuleSetRules;
use Illuminate\Foundation\Http\FormRequest;

/** Publishing a rule set (admin only, see routes/api.php). Publishing a change creates a new version. */
class StoreRuleSetRequest extends FormRequest
{
    use RuleSetRules;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'regex:/^[a-z0-9-]{3,64}$/'],
            'name' => ['required', 'string', 'max:200'],
            'sector' => ['nullable', 'string', 'max:4'],
            'discipline' => ['nullable', 'string', 'max:16'],
            'definition' => ['required', 'array'],
        ] + self::ruleSetRules('definition', 'required');
    }
}
