<?php

namespace App\Domain\Draw;

use RuntimeException;

/** Input that cannot be drawn (for example a tie the rule set says to reject). Maps to HTTP 422. */
final class DrawInputException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
