<?php

namespace App\Http\Requests;

/**
 * A redraw: admin only, with a reason. Allowed for a factual error (such as a
 * wrong start list) or a postponement of a day or more (FIS ICR 217.5).
 * Never because someone dislikes the result. Both draws stay on record.
 */
class SupersedeDrawRequest extends StoreDrawRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return parent::rules() + [
            'reason_code' => ['required', 'in:factual_error,postponement'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'ceremony' => ['sometimes', 'boolean'],
        ];
    }
}
