<?php

namespace App\Http;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/** How the API writes timestamps and pages, in one place. */
final class ApiFormat
{
    /** ISO 8601 with microseconds and offset. */
    public const TIMESTAMP = 'Y-m-d\TH:i:s.up';

    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    public static function timestamp(?DateTimeInterface $time): ?string
    {
        return $time?->format(self::TIMESTAMP);
    }

    /** The page size a request asks for, capped at MAX_PER_PAGE. */
    public static function perPage(Request $request): int
    {
        return max(1, min(self::MAX_PER_PAGE, (int) $request->query('per_page', self::DEFAULT_PER_PAGE)));
    }

    /**
     * @param  LengthAwarePaginator<array-key, mixed>  $page
     * @return array{page: int, last_page: int, per_page: int, total: int}
     */
    public static function pageMeta(LengthAwarePaginator $page): array
    {
        return ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];
    }
}
