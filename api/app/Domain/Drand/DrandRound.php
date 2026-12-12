<?php

namespace App\Domain\Drand;

use UnexpectedValueException;

final class DrandRound
{
    public function __construct(
        public readonly int $round,
        public readonly string $randomness,
        public readonly string $signature,
        public readonly string $chainHash,
    ) {}

    public static function fromArray(array $data, string $chainHash): self
    {
        $round = (int) ($data['round'] ?? 0);
        $randomness = strtolower((string) ($data['randomness'] ?? ''));
        $signature = strtolower((string) ($data['signature'] ?? ''));
        if ($round < 1 || ! preg_match('/^[0-9a-f]{64}$/', $randomness) || ! ctype_xdigit($signature)) {
            throw new UnexpectedValueException('Malformed drand response.');
        }
        if (hash('sha256', hex2bin($signature)) !== $randomness) {
            throw new UnexpectedValueException('drand randomness does not match SHA-256(signature).');
        }

        return new self($round, $randomness, $signature, $chainHash);
    }
}
