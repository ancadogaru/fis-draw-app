<?php

namespace App\Http\Requests;

use App\Domain\Draw\DrawMode;
use App\Domain\Draw\DrawSource;
use App\Domain\Draw\DrawStatus;
use App\Http\ApiFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One page of the draw list, optionally filtered. Public: test draws and draws not yet
 * confirmed are left out unless the caller can draw (see DrawOverviewService).
 */
class ListDrawsRequest extends FormRequest
{
    /** The query parameters that narrow the list down. */
    private const FILTERS = [
        'mode',
        'source',
        'status',
        'codex',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['sometimes', Rule::enum(DrawMode::class)],
            'source' => ['sometimes', Rule::enum(DrawSource::class)],
            'status' => ['sometimes', Rule::enum(DrawStatus::class)],
            'codex' => ['sometimes', 'string', 'max:16'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.ApiFormat::MAX_PER_PAGE],
        ];
    }

    /** @return array<string, string> the validated filters that were given */
    public function filters(): array
    {
        return $this->safe()->only(self::FILTERS);
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', ApiFormat::DEFAULT_PER_PAGE);
    }
}
