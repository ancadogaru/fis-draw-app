<?php

namespace Tests\Unit\Http;

use App\Http\ApiFormat;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(ApiFormat::class)]
class ApiFormatTest extends TestCase
{
    public function test_timestamps_keep_microseconds_and_offset(): void
    {
        $this->assertSame('2026-12-13T10:00:00.123456Z', ApiFormat::timestamp(Carbon::parse('2026-12-13 10:00:00.123456', 'UTC')));
        $this->assertNull(ApiFormat::timestamp(null));
    }

    public function test_per_page_defaults_and_is_capped(): void
    {
        $this->assertSame(ApiFormat::DEFAULT_PER_PAGE, ApiFormat::perPage(Request::create('/')));
        $this->assertSame(ApiFormat::MAX_PER_PAGE, ApiFormat::perPage(Request::create('/', 'GET', ['per_page' => 1000])));
        $this->assertSame(1, ApiFormat::perPage(Request::create('/', 'GET', ['per_page' => 0])));
    }

    public function test_page_meta(): void
    {
        $page = new LengthAwarePaginator(range(1, 10), 32, 10, 2);
        $this->assertSame(['page' => 2, 'last_page' => 4, 'per_page' => 10, 'total' => 32], ApiFormat::pageMeta($page));
    }
}
