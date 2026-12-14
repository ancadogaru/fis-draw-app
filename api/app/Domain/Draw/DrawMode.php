<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/** Official draws are public once confirmed; test draws never are. */
enum DrawMode: string
{
    use HasValues;

    case Official = 'official';
    case Test = 'test';

    /** A request that names no mode makes an official draw. */
    public static function fromInput(?string $mode): self
    {
        return $mode === null ? self::Official : self::from($mode);
    }
}
