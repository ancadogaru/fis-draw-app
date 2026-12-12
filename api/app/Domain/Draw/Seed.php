<?php

namespace App\Domain\Draw;

/**
 * seed = SHA-256( "FIS-DRAW-v1"
 *                 || start_list_hash      (32 bytes)
 *                 || rule_set_hash        (32 bytes)
 *                 || server_secret        (32 bytes)
 *                 || external_randomness  (32 bytes: drand randomness, or SHA-256 of the dice digits)
 *                 || uint64_be(external_round) )
 *
 * No timestamp goes into the seed: the press time is a record only.
 */
final class Seed
{
    public const DOMAIN = 'FIS-DRAW-v1';

    public static function compute(string $startListHash, string $ruleSetHash, string $serverSecret, string $externalRandomness, int $externalRound): string
    {
        return hash('sha256',
            self::DOMAIN
            .hex2bin($startListHash)
            .hex2bin($ruleSetHash)
            .hex2bin($serverSecret)
            .hex2bin($externalRandomness)
            .pack('J', $externalRound)
        );
    }

    public static function commitment(string $serverSecretHex): string
    {
        return hash('sha256', hex2bin($serverSecretHex));
    }

    /** External randomness for an offline draw: SHA-256 of "DICE:" followed by the digits as typed. */
    public static function diceRandomness(string $digits): string
    {
        return hash('sha256', 'DICE:'.$digits);
    }
}
