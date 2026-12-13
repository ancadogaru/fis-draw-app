<?php

namespace App\Domain\Randomness;

/**
 * A public randomness beacon: a service that publishes a new random value at fixed times,
 * so the value of a future round cannot be known by anyone in advance. A draw takes the
 * first round published after the request. drand is the implementation in use
 * (config draw.randomness.beacon); another beacon only has to implement this interface
 * and be registered in RandomnessBeacons.
 */
interface RandomnessBeacon
{
    /** Stored as external_source on each draw, so a draw is always verified by the beacon that made it. */
    public function name(): string;

    /** The first round published strictly after the given Unix time (seconds, may be fractional). */
    public function roundAfter(float $unixTime): int;

    /** When the given round is published (Unix seconds). */
    public function roundTime(int $round): int;

    /** @throws BeaconUnavailable */
    public function latest(): BeaconRound;

    /** @throws BeaconUnavailable */
    public function round(int $round): BeaconRound;

    /**
     * The given round, waiting until it is published plus $graceSeconds.
     *
     * @throws BeaconUnavailable
     */
    public function waitForRound(int $round, int $graceSeconds): BeaconRound;

    /** Checks a stored round's own evidence without the network (drand: randomness = SHA-256(signature)). */
    public function verify(BeaconRound $round): bool;
}
