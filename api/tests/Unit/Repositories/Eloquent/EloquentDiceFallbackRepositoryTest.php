<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Enums\FailureStage;
use App\Repositories\Eloquent\EloquentDiceFallbackRepository;
use App\Services\DrawService;
use App\Services\Failures\FailureRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(EloquentDiceFallbackRepository::class)]
class EloquentDiceFallbackRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_find_and_mark_used_once(): void
    {
        $this->fakeDrand();
        $td = $this->official();
        $failureId = app(FailureRecorder::class)->record(FailureStage::Randomness, new RuntimeException('down'));
        $repo = new EloquentDiceFallbackRepository;
        $repo->create([
            'failure_id' => $failureId, 'user_id' => $td->id, 'request_hash' => str_repeat('a', 64),
            'server_secret' => str_repeat('b', 64), 'commitment' => str_repeat('c', 64), 'beacon' => 'drand', 'expires_at' => now()->addMinutes(15),
        ]);
        $input = ['athletes' => $this->athletes(4)];
        $draw = app(DrawService::class)->create($input, $input, $td);

        $this->assertSame(str_repeat('b', 64), $repo->find(strtoupper($failureId))->server_secret);
        $this->assertNull($repo->find('01aaaaaaaaaaaaaaaaaaaaaaaa'));
        $this->assertTrue($repo->markUsed($failureId, $draw->id));
        $this->assertFalse($repo->markUsed($failureId, $draw->id));
        $this->assertFalse($repo->find($failureId)->isOpen());
    }
}
