<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\CanonicalJson;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CanonicalJson::class)]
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

    public function test_hash_is_sha256_of_the_encoding(): void
    {
        $this->assertSame(hash('sha256', '{"a":1}'), CanonicalJson::hash(['a' => 1]));
    }

    public function test_key_order_of_the_input_does_not_change_the_hash(): void
    {
        $this->assertSame(CanonicalJson::hash(['x' => 1, 'y' => [2, 3]]), CanonicalJson::hash(['y' => [2, 3], 'x' => 1]));
    }
}
