<?php

namespace App\Domain\Draw;

/**
 * seed = SHA-256( "FIS-DRAW-v2"
 *                 || start_list_hash      (32 bytes)
 *                 || rule_set_hash        (32 bytes)
 *                 || external_randomness  (32 bytes: drand randomness, or SHA-256 of the dice rolls)
 *                 || uint64_be(external_round) )
 *
 * The randomness comes only from outside the server: a public beacon round
 * nobody knew when the draw was requested, or dice rolled in front of the
 * officials. No timestamp goes into the seed: the press time is a record only.
 */
final class Seed
{
    public const DOMAIN = 'FIS-DRAW-v2';

    public static function compute(string $startListHash, string $ruleSetHash, string $externalRandomness, int $externalRound): string
    {
        return hash('sha256',
            self::DOMAIN
            .hex2bin($startListHash)
            .hex2bin($ruleSetHash)
            .hex2bin($externalRandomness)
            .pack('J', $externalRound)
        );
    }

    /** External randomness for an offline draw: SHA-256 of "DICE:" followed by the rolls as typed ("316254..."). */
    public static function diceRandomness(string $digits): string
    {
        return hash('sha256', 'DICE:'.$digits);
    }
}
