<?php

namespace App\Domain\Concerns;

/** For backed enums: the list of values, for validation rules and API metadata. */
trait HasValues
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** A Laravel "in:" rule accepting exactly the enum's values. */
    public static function rule(): string
    {
        return 'in:'.implode(',', self::values());
    }
}
