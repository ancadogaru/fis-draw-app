<?php

namespace App\Services\Signing;

/**
 * Signs and checks the evidence bundle of a draw. The signature proves FIS issued the
 * record; the public randomness and the recomputable seed prove the order was not chosen.
 *
 * PemFileSigner is the implementation in use (a key file on the server). A KMS- or
 * HSM-backed signer, where the private key can never be copied, only has to implement
 * this interface and be bound in AppServiceProvider.
 */
interface Signer
{
    /**
     * @param  array<string, mixed>  $bundle
     * @return array{signature: string, key_id: string}
     */
    public function sign(array $bundle): array;

    /** @param  array<string, mixed>  $bundle */
    public function verify(array $bundle, string $signatureB64): bool;

    /** The public key, published at GET /signing-key so anyone can check a signature. */
    public function publicKeyPem(): string;

    /** A short id of the public key, stored with each draw it signed. */
    public function keyId(): string;
}
