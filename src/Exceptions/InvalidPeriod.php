<?php

declare(strict_types=1);

namespace AiNostra\Periods\Exceptions;

use InvalidArgumentException;

final class InvalidPeriod extends InvalidArgumentException
{
    public static function format(string $value): self
    {
        return new self(sprintf(
            'Invalid period "%s". Expected START/END with partial dates, using ".." for an open end (e.g. "2020-01/..").',
            $value,
        ));
    }

    public static function endsBeforeStart(string $start, string $end): self
    {
        return new self(sprintf('A period cannot end (%s) before it starts (%s).', $end, $start));
    }
}
