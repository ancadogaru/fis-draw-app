<?php

namespace App\Http\Requests;

class StoreCeremonyRequest extends StoreDrawRequest
{
    public function rules(): array
    {
        return parent::rules() + ['window_minutes' => ['sometimes', 'integer', 'between:1,60']];
    }
}
