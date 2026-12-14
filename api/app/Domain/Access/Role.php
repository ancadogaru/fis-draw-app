<?php

namespace App\Domain\Access;

use App\Domain\Concerns\HasValues;

/** What a user may do. */
enum Role: string
{
    use HasValues;

    case Admin = 'admin';
    case Official = 'official';
    case Viewer = 'viewer';

    public function canDraw(): bool
    {
        return $this !== self::Viewer;
    }

    /** @return list<string> the abilities of a token issued to this role */
    public function abilities(): array
    {
        $abilities = $this->canDraw() ? [TokenAbility::DrawsCreate, TokenAbility::DrawsReadTest] : [TokenAbility::DrawsRead];

        return array_map(fn (TokenAbility $ability) => $ability->value, $abilities);
    }
}
