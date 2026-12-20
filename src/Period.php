<?php

declare(strict_types=1);

namespace AiNostra\Periods;

use AiNostra\PartialDate\Exceptions\InvalidPartialDate;
use AiNostra\PartialDate\PartialDate;
use AiNostra\Periods\Exceptions\InvalidPeriod;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use JsonSerializable;
use Stringable;

/**
 * Something valid from one partial date to another, both days included.
 *
 * A null start means "since always" (or not recorded); a null end means open-ended.
 * The string form is an EDTF interval: "2020-01/2030-01-15", "2020/.." (open end).
 *
 * As with partial dates, questions have two answers: "definitely" holds for every day the
 * boundaries can be, "possibly" for at least one.
 */
final readonly class Period implements JsonSerializable, Stringable
{
    public const string OPEN = '..';

    private function __construct(
        public ?PartialDate $start,
        public ?PartialDate $end,
    ) {}

    public static function of(PartialDate|DateTimeInterface|string|null $start, PartialDate|DateTimeInterface|string|null $end = null): self
    {
        $start = self::toPartialDate($start);
        $end = self::toPartialDate($end);

        if ($start !== null && $end !== null && $start->isDefinitelyAfter($end)) {
            throw InvalidPeriod::endsBeforeStart($start->toString(), $end->toString());
        }

        return new self($start, $end);
    }

    public static function from(PartialDate|DateTimeInterface|string $start): self
    {
        return self::of($start);
    }

    public static function until(PartialDate|DateTimeInterface|string $end): self
    {
        return self::of(null, $end);
    }

    public static function always(): self
    {
        return new self(null, null);
    }

    public static function parse(string $value): self
    {
        $parts = explode('/', trim($value));

        if (count($parts) !== 2) {
            throw InvalidPeriod::format($value);
        }

        try {
            return self::of(
                $parts[0] === self::OPEN ? null : PartialDate::parse($parts[0]),
                $parts[1] === self::OPEN ? null : PartialDate::parse($parts[1]),
            );
        } catch (InvalidPartialDate) {
            throw InvalidPeriod::format($value);
        }
    }

    public static function tryParse(?string $value): ?self
    {
        if ($value === null) {
            return null;
        }

        try {
            return self::parse($value);
        } catch (InvalidPeriod) {
            return null;
        }
    }

    public function isOpenEnded(): bool
    {
        return $this->end === null;
    }

    /** Valid on every day $on can be (default: today). */
    public function isDefinitelyActiveOn(PartialDate|DateTimeInterface|null $on = null): bool
    {
        $on = self::onOrToday($on);

        return ($this->start === null || ! $this->start->isPossiblyAfter($on))
            && ($this->end === null || ! $this->end->isPossiblyBefore($on));
    }

    /** Valid on at least one day $on can be (default: today). */
    public function isPossiblyActiveOn(PartialDate|DateTimeInterface|null $on = null): bool
    {
        $on = self::onOrToday($on);

        return ($this->start === null || ! $this->start->isDefinitelyAfter($on))
            && ($this->end === null || ! $this->end->isDefinitelyBefore($on));
    }

    /** The start is on or before $on, whatever the exact days are. */
    public function hasDefinitelyStartedBy(PartialDate|DateTimeInterface|null $on = null): bool
    {
        return $this->start === null || ! $this->start->isPossiblyAfter(self::onOrToday($on));
    }

    /** The end is before $on, whatever the exact days are. */
    public function hasDefinitelyEndedBy(PartialDate|DateTimeInterface|null $on = null): bool
    {
        return $this->end !== null && $this->end->isDefinitelyBefore(self::onOrToday($on));
    }

    /** The two periods share at least one day, whatever the exact boundaries are. */
    public function definitelyOverlaps(self $other): bool
    {
        return self::definitelyNotAfter($this->start, $other->end)
            && self::definitelyNotAfter($other->start, $this->end);
    }

    /** The two periods can share at least one day. */
    public function possiblyOverlaps(self $other): bool
    {
        return self::possiblyNotAfter($this->start, $other->end)
            && self::possiblyNotAfter($other->start, $this->end);
    }

    public function withStart(PartialDate|DateTimeInterface|string|null $start): self
    {
        return self::of($start, $this->end);
    }

    public function withEnd(PartialDate|DateTimeInterface|string|null $end): self
    {
        return self::of($this->start, $end);
    }

    public function equals(self $other): bool
    {
        return $this->toString() === $other->toString();
    }

    public function toString(): string
    {
        return ($this->start?->toString() ?? self::OPEN).'/'.($this->end?->toString() ?? self::OPEN);
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    public function jsonSerialize(): string
    {
        return $this->toString();
    }

    private static function toPartialDate(PartialDate|DateTimeInterface|string|null $value): ?PartialDate
    {
        return match (true) {
            $value === null => null,
            $value instanceof PartialDate => $value,
            $value instanceof DateTimeInterface => PartialDate::fromDate($value),
            default => PartialDate::parse($value),
        };
    }

    private static function onOrToday(PartialDate|DateTimeInterface|null $on): PartialDate|DateTimeInterface
    {
        return $on ?? CarbonImmutable::today();
    }

    /** $start is on or before $end for every possible day; an open side never blocks. */
    private static function definitelyNotAfter(?PartialDate $start, ?PartialDate $end): bool
    {
        return $start === null || $end === null || ! $start->isPossiblyAfter($end);
    }

    /** $start can be on or before $end; an open side never blocks. */
    private static function possiblyNotAfter(?PartialDate $start, ?PartialDate $end): bool
    {
        return $start === null || $end === null || ! $start->isDefinitelyAfter($end);
    }
}
