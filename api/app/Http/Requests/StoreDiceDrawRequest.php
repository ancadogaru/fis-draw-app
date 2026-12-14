<?php

namespace App\Http\Requests;

use App\Domain\Randomness\Dice;

/**
 * The draw that failed because the randomness beacon was unreachable, sent again
 * unchanged, with the dice rolled in front of the jury under "dice_fallback".
 */
class StoreDiceDrawRequest extends StoreDrawRequest
{
    public const MIN_WITNESSES = 1;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'dice_fallback' => ['required', 'array'],
            'dice_fallback.failure_id' => ['required', 'string', 'size:26'],
            'dice_fallback.dice' => ['required', 'string', Dice::rule()],
            'dice_fallback.witnesses' => ['required', 'array', 'min:'.self::MIN_WITNESSES],
            'dice_fallback.witnesses.*' => ['required', 'string', 'max:200'],
            'dice_fallback.reason' => ['required', 'string', 'min:'.SupersedeDrawRequest::MIN_REASON_LENGTH, 'max:2000'],
        ];
    }
}
