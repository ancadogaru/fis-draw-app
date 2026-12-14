<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\RequestId;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(RequestId::class)]
class RequestIdTest extends TestCase
{
    /** @return array{mixed, string|null} the request id the app saw, and the one in the response */
    private function handle(?string $header): array
    {
        $request = Request::create('/');
        if ($header !== null) {
            $request->headers->set('X-Request-Id', $header);
        }
        $response = (new RequestId)->handle($request, fn () => new Response('ok'));

        return [$request->attributes->get('request_id'), $response->headers->get('X-Request-Id')];
    }

    public function test_keeps_a_well_formed_incoming_id(): void
    {
        $this->assertSame(['abc-123_45.6', 'abc-123_45.6'], $this->handle('abc-123_45.6'));
    }

    public function test_replaces_a_missing_or_unsafe_id_with_a_uuid(): void
    {
        foreach ([null, 'short', "bad\nheader-value", str_repeat('a', 65)] as $header) {
            [$id, $echoed] = $this->handle($header);
            $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $id);
            $this->assertSame($id, $echoed);
        }
    }
}
