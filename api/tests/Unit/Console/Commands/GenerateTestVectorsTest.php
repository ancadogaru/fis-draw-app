<?php

namespace Tests\Unit\Console\Commands;

use App\Console\Commands\GenerateTestVectors;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(GenerateTestVectors::class)]
class GenerateTestVectorsTest extends TestCase
{
    public function test_regenerating_reproduces_the_committed_vectors(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'vectors');
        $this->artisan('draw:test-vectors', ['--path' => $path])->assertSuccessful();
        $generated = json_decode(file_get_contents($path), true);
        unlink($path);

        $committed = json_decode(file_get_contents(base_path('../spec/test-vectors.json')), true);
        $this->assertSame($committed['vectors'], $generated['vectors'], 'spec/test-vectors.json is out of date: run php artisan draw:test-vectors');
    }
}
