<?php

namespace App\Http\Requests;

use App\Domain\Access\UserCanAdminister;
use App\Http\ApiFormat;
use Illuminate\Foundation\Http\FormRequest;

/** One page of the audit trail (admin only), optionally for one actor. */
class ListAuditEventsRequest extends FormRequest
{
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
            'actor' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.ApiFormat::MAX_PER_PAGE],
        ];
    }
}
