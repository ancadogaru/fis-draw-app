<?php

namespace App\Domain\Randomness;

use App\Domain\Randomness\Drand\DrandBeacon;
use InvalidArgumentException;

/**
 * The beacons the app knows, by name. New draws use the configured one
 * (draw.randomness.beacon); verification uses the one named on the draw.
 */
class RandomnessBeacons
{
    /** @param array<string, callable(): RandomnessBeacon> $factories */
    public function __construct(private readonly array $factories, private readonly string $default) {}

    public static function fromConfig(): self
    {
        return new self(['drand' => fn () => DrandBeacon::fromConfig()], (string) config('draw.randomness.beacon', 'drand'));
    }

    public function configured(): RandomnessBeacon
    {
        return $this->get($this->default);
    }

    public function has(string $name): bool
    {
        return isset($this->factories[$name]);
    }

    public function get(string $name): RandomnessBeacon
    {
        if (! $this->has($name)) {
            throw new InvalidArgumentException("Unknown randomness beacon \"$name\". Known: ".implode(', ', array_keys($this->factories)).'.');
        }

        return ($this->factories[$name])();
    }
}
