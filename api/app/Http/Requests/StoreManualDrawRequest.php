<?php

namespace App\Http\Requests;

class StoreManualDrawRequest extends StoreDrawRequest
{
    /** A scan of the signed paper protocol: PDF or photo, at most 10 MB. Also used by the offline import. */
    public const PROTOCOL_RULES = ['sometimes', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'athletes.*.start_order' => ['required', 'integer', 'min:1'],
            'athletes.*.group' => ['sometimes', 'integer', 'min:1'],
            'method' => ['required', 'string', 'min:5', 'max:1000'],
            'drawn_at' => ['required', 'date'],
            'witnesses' => ['sometimes', 'array'],
            'witnesses.*' => ['string', 'max:200'],
            'protocol' => self::PROTOCOL_RULES,
        ];
    }
}
