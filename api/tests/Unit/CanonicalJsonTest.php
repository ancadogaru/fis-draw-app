<?php

namespace Tests\Unit;

use App\Domain\Draw\CanonicalJson;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CanonicalJsonTest extends TestCase
{
    public function test_sorts_keys_and_strips_whitespace(): void
    {
        $this->assertSame('{"a":[1,"x",null,true],"b":{"c":"é/\\"q"}}', CanonicalJson::encode(['b' => ['c' => 'é/"q'], 'a' => [1, 'x', null, true]]));
    }

    public function test_refuses_floats(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CanonicalJson::encode(['p' => 1.5]);
    }

    public function test_escapes_control_characters_like_javascript(): void
    {
        $this->assertSame('"a\nb\u001f"', CanonicalJson::encode("a\nb\x1f"));
    }
}
