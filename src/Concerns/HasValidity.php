<?php

declare(strict_types=1);

namespace AiNostra\Periods\Concerns;

use AiNostra\PartialDate\Casts\AsPartialDate;
use AiNostra\PartialDate\PartialDate;
use AiNostra\Periods\Period;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * Gives a model a validity period stored in partial-date columns.
 *
 * Columns (create them with `$table->validity()`): valid_from, valid_from_earliest,
 * valid_from_latest, valid_until, valid_until_earliest, valid_until_latest. A null
 * valid_from means "since always", a null valid_until means open-ended. Both days count.
 *
 * Rename the columns with class constants, like SoftDeletes does:
 *
 *     const VALID_FROM = 'issued_on';
 *     const VALID_UNTIL = 'expires_on';
 *
 * @property-read Period $validity
 *
 * @phpstan-require-extends Model
 */
trait HasValidity
{
    public function initializeHasValidity(): void
    {
        $this->mergeCasts([
            $this->getValidFromColumn() => AsPartialDate::withBounds(),
            $this->getValidUntilColumn() => AsPartialDate::withBounds(),
        ]);
    }

    public function getValidFromColumn(): string
    {
        return defined(static::class.'::VALID_FROM') ? constant(static::class.'::VALID_FROM') : 'valid_from';
    }

    public function getValidUntilColumn(): string
    {
        return defined(static::class.'::VALID_UNTIL') ? constant(static::class.'::VALID_UNTIL') : 'valid_until';
    }

    /**
     * @return Attribute<Period, never>
     */
    protected function validity(): Attribute
    {
        return Attribute::get(fn (): Period => Period::of(
            $this->getAttribute($this->getValidFromColumn()),
            $this->getAttribute($this->getValidUntilColumn()),
        ));
    }

    /**
     * Set both boundaries from a Period. Does not save.
     */
    public function setValidity(Period $period): static
    {
        $this->setAttribute($this->getValidFromColumn(), $period->start);
        $this->setAttribute($this->getValidUntilColumn(), $period->end);

        return $this;
    }

    /**
     * Valid on at least one day $on can be (default: today).
     *
     * @param  Builder<static>  $query
     */
    public function scopeValidOn(Builder $query, PartialDate|DateTimeInterface|string|null $on = null): void
    {
        [$earliest, $latest] = self::validityBounds($on);
        $from = $this->qualifyColumn($this->getValidFromColumn());
        $until = $this->qualifyColumn($this->getValidUntilColumn());

        $query->where(fn (Builder $q) => $q->whereNull($from)->orWhere($from.AsPartialDate::EARLIEST_SUFFIX, '<=', $latest))
            ->where(fn (Builder $q) => $q->whereNull($until)->orWhere($until.AsPartialDate::LATEST_SUFFIX, '>=', $earliest));
    }

    /**
     * Valid on every day $on can be, whatever the exact boundaries are (default: today).
     *
     * @param  Builder<static>  $query
     */
    public function scopeDefinitelyValidOn(Builder $query, PartialDate|DateTimeInterface|string|null $on = null): void
    {
        [$earliest, $latest] = self::validityBounds($on);
        $from = $this->qualifyColumn($this->getValidFromColumn());
        $until = $this->qualifyColumn($this->getValidUntilColumn());

        $query->where(fn (Builder $q) => $q->whereNull($from)->orWhere($from.AsPartialDate::LATEST_SUFFIX, '<=', $earliest))
            ->where(fn (Builder $q) => $q->whereNull($until)->orWhere($until.AsPartialDate::EARLIEST_SUFFIX, '>=', $latest));
    }

    /**
     * Possibly valid today.
     *
     * @param  Builder<static>  $query
     */
    public function scopeCurrentlyValid(Builder $query): void
    {
        $this->scopeValidOn($query);
    }

    /**
     * Ended before $on, whatever the exact end day is (default: today).
     *
     * @param  Builder<static>  $query
     */
    public function scopeExpiredOn(Builder $query, PartialDate|DateTimeInterface|string|null $on = null): void
    {
        [$earliest] = self::validityBounds($on);
        $until = $this->qualifyColumn($this->getValidUntilColumn());

        $query->whereNotNull($until)->where($until.AsPartialDate::LATEST_SUFFIX, '<', $earliest);
    }

    /**
     * Starts after $on, whatever the exact start day is (default: today).
     *
     * @param  Builder<static>  $query
     */
    public function scopeNotYetValidOn(Builder $query, PartialDate|DateTimeInterface|string|null $on = null): void
    {
        [, $latest] = self::validityBounds($on);
        $from = $this->qualifyColumn($this->getValidFromColumn());

        $query->whereNotNull($from)->where($from.AsPartialDate::EARLIEST_SUFFIX, '>', $latest);
    }

    /**
     * Rows whose validity can share a day with $period. Combine with the subject's own
     * constraints: Residency::where('person_id', $id)->possiblyOverlapping($period).
     *
     * @param  Builder<static>  $query
     */
    public function scopePossiblyOverlapping(Builder $query, Period $period): void
    {
        $from = $this->qualifyColumn($this->getValidFromColumn());
        $until = $this->qualifyColumn($this->getValidUntilColumn());

        if ($period->end !== null) {
            $query->where(fn (Builder $q) => $q->whereNull($from)
                ->orWhere($from.AsPartialDate::EARLIEST_SUFFIX, '<=', $period->end->latest()->toDateString()));
        }

        if ($period->start !== null) {
            $query->where(fn (Builder $q) => $q->whereNull($until)
                ->orWhere($until.AsPartialDate::LATEST_SUFFIX, '>=', $period->start->earliest()->toDateString()));
        }
    }

    /**
     * Rows whose validity shares at least one day with $period, whatever the exact boundaries are.
     *
     * @param  Builder<static>  $query
     */
    public function scopeDefinitelyOverlapping(Builder $query, Period $period): void
    {
        $from = $this->qualifyColumn($this->getValidFromColumn());
        $until = $this->qualifyColumn($this->getValidUntilColumn());

        if ($period->end !== null) {
            $query->where(fn (Builder $q) => $q->whereNull($from)
                ->orWhere($from.AsPartialDate::LATEST_SUFFIX, '<=', $period->end->earliest()->toDateString()));
        }

        if ($period->start !== null) {
            $query->where(fn (Builder $q) => $q->whereNull($until)
                ->orWhere($until.AsPartialDate::EARLIEST_SUFFIX, '>=', $period->start->latest()->toDateString()));
        }
    }

    /**
     * @return array{0: string, 1: string} earliest and latest day as Y-m-d
     */
    private static function validityBounds(PartialDate|DateTimeInterface|string|null $on): array
    {
        $date = match (true) {
            $on === null => PartialDate::fromDate(CarbonImmutable::today()),
            $on instanceof PartialDate => $on,
            $on instanceof DateTimeInterface => PartialDate::fromDate($on),
            default => PartialDate::parse($on),
        };

        return [$date->earliest()->toDateString(), $date->latest()->toDateString()];
    }
}
