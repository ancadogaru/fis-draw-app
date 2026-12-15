<?php

namespace Tests\Unit\Services\Signing;

use App\Services\Signing\PemFileSigner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PemFileSigner::class)]
class PemFileSignerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/signer-test-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
    }

    public function test_generates_a_key_on_first_use_with_owner_only_permissions(): void
    {
        $signer = new PemFileSigner($this->dir.'/key.pem');
        $signer->sign(['a' => 1]);
        $this->assertFileExists($this->dir.'/key.pem');
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dir.'/key.pem')), -4));
    }

    public function test_a_signature_verifies_and_breaks_on_any_change(): void
    {
        $signer = new PemFileSigner($this->dir.'/key.pem');
        $sig = $signer->sign(['id' => 'x', 'start_order' => ['1', '2']]);

        $this->assertTrue($signer->verify(['start_order' => ['1', '2'], 'id' => 'x'], $sig['signature'])); // key order does not matter
        $this->assertFalse($signer->verify(['id' => 'x', 'start_order' => ['2', '1']], $sig['signature']));
    }

    public function test_key_id_is_stable_and_shared_by_instances_on_the_same_file(): void
    {
        $firstSigner = new PemFileSigner($this->dir.'/key.pem');
        $sig = $firstSigner->sign(['a' => 1]);
        $secondSigner = new PemFileSigner($this->dir.'/key.pem');

        $this->assertSame($sig['key_id'], $secondSigner->keyId());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $secondSigner->keyId());
        $this->assertTrue($secondSigner->verify(['a' => 1], $sig['signature']));
        $this->assertStringStartsWith('-----BEGIN PUBLIC KEY-----', $secondSigner->publicKeyPem());
    }
}
