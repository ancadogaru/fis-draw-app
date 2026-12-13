<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** How far a draw can be checked from its published evidence. */
enum Verification: string
{
    use HasValues;

    case Reproducible = 'reproducible';
    case WitnessedDice = 'witnessed_dice';
    case Offline = 'offline';
    case Manual = 'manual';

    /** What the verification level means, for the draw's verify page. */
    public function note(?string $randomnessSource): string
    {
        return match ($this) {
            self::Reproducible => "Single-request draw: the randomness is the first $randomnessSource round published after the request, and the order is reproducible from the evidence.",
            self::WitnessedDice => 'The randomness beacon was unreachable. Dice rolled in front of the jury were the outside randomness, '
                .'mixed with a server secret committed to before the dice were entered; the order is reproducible from the evidence.',
            self::Offline => 'Offline backup draw: dice rolled in public were the outside randomness; recomputed on import.',
            self::Manual => 'A manual draw cannot be verified cryptographically. The signed paper protocol is the evidence.',
        };
    }
}
