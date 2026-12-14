<?php

namespace App\Http\Requests;

use App\Domain\Draw\SupersedeReason;

/**
 * A redraw: admin only, with a reason. Allowed for a factual error (such as a
 * wrong start list) or a postponement of a day or more (FIS ICR 217.5).
 * Never because someone dislikes the result. Both draws stay on record.
 */
class SupersedeDrawRequest extends StoreDrawRequest
{
    public const MIN_REASON_LENGTH = 10;

    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'reason_code' => ['required', SupersedeReason::rule()],
            'reason' => ['required', 'string', 'min:'.self::MIN_REASON_LENGTH, 'max:2000'],
        ];
    }
}
