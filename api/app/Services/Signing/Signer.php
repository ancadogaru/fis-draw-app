<?php

namespace App\Services\Signing;

use App\Domain\Draw\CanonicalJson;
use RuntimeException;

/**
 * Signs the evidence bundle of a draw with ECDSA P-256 (SHA-256).
 *
 * The key is a PEM file generated on first use in storage/app/keys (on the servers:
 * shared/storage, with an encrypted offline copy). A KMS- or HSM-backed implementation
 * could replace this class later so the private key can never be copied.
 * The signature proves FIS issued the record; the public drand (or dice) randomness and the
 * recomputable seed prove the order was not chosen.
 */
class Signer
{
    /** Hex characters of the public key's SHA-256 used as its id. */
    private const KEY_ID_LENGTH = 16;

    private ?\OpenSSLAsymmetricKey $key = null;

    public function __construct(private readonly string $keyPath) {}

    public static function fromConfig(): self
    {
        return new self(config('draw.signing.key_path'));
    }

    /**
     * @param  array<string, mixed>  $bundle
     * @return array{signature: string, key_id: string}
     */
    public function sign(array $bundle): array
    {
        $signed = openssl_sign(CanonicalJson::encode($bundle), $sig, $this->privateKey(), OPENSSL_ALGO_SHA256);
        if (! $signed) {
            throw new RuntimeException('Signing failed: '.openssl_error_string());
        }

        return ['signature' => base64_encode($sig), 'key_id' => $this->keyId()];
    }

    /** @param  array<string, mixed>  $bundle */
    public function verify(array $bundle, string $signatureB64): bool
    {
        return openssl_verify(CanonicalJson::encode($bundle), base64_decode($signatureB64), $this->publicKeyPem(), OPENSSL_ALGO_SHA256) === 1;
    }

    public function publicKeyPem(): string
    {
        return openssl_pkey_get_details($this->privateKey())['key'];
    }

    public function keyId(): string
    {
        $pem = $this->publicKeyPem();
        $der = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem));

        return substr(hash('sha256', $der), 0, self::KEY_ID_LENGTH);
    }

    private function privateKey(): \OpenSSLAsymmetricKey
    {
        if ($this->key) {
            return $this->key;
        }
        if (! is_file($this->keyPath)) {
            $this->generate();
        }
        $key = openssl_pkey_get_private(file_get_contents($this->keyPath));
        if (! $key) {
            throw new RuntimeException('Cannot read the signing key.');
        }

        return $this->key = $key;
    }

    private function generate(): void
    {
        $dir = dirname($this->keyPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0o700, true);
        }
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $pem);
        $tmp = $this->keyPath.'.'.getmypid();
        file_put_contents($tmp, $pem);
        chmod($tmp, 0o600);
        // If two processes race, the first rename wins and both then read the same key.
        if (! is_file($this->keyPath)) {
            rename($tmp, $this->keyPath);
        } else {
            unlink($tmp);
        }
    }
}
