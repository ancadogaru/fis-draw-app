<?php

namespace App\Http\Requests;

use App\Domain\Access\UserCanAdminister;
use App\Http\Requests\Concerns\RuleSetRules;
use Illuminate\Foundation\Http\FormRequest;

/** Publishing a rule set (admin only). Publishing a change creates a new version. */
class StoreRuleSetRequest extends FormRequest
{
    use RuleSetRules;

    /** Resolved from the container before validation, so a non-admin gets 403, not 422. */
    public function authorize(UserCanAdminister $userCanAdminister): bool
    {
        $userCanAdminister();

        return true;
    }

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
