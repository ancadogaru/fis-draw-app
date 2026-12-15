<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Signing in: email and password for an API token. Open to anyone; the route is throttled. */
class IssueTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ];
    }
}
