<?php

declare(strict_types=1);

namespace AiNostra\Periods\Rules;

use AiNostra\Periods\Concerns\HasValidity;
use AiNostra\Periods\Period;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use LogicException;

/**
 * Rejects a period that definitely overlaps an existing one, for example a second tax
 * residency for the same person. Put it on the start field; it reads the end field from
 * the same input. Imprecise boundaries that only possibly overlap are accepted.
 *
 *     'valid_from' => [
 *         'nullable', 'partial_date',
 *         new NoOverlappingPeriod(
 *             Residency::query()->where('person_id', $personId)->where('kind', 'tax'),
 *             untilField: 'valid_until',
 *             ignore: $residency?->getKey(),
 *         ),
 *     ],
 *
 * @template TModel of Model
 */
final class NoOverlappingPeriod implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  Builder<TModel>  $existing  rows of a model that uses HasValidity
     */
    public function __construct(
        private readonly Builder $existing,
        private readonly string $untilField = 'valid_until',
        private readonly mixed $ignore = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $until = Arr::get($this->data, $this->untilField);
        $period = Period::tryParse(
            (is_string($value) && $value !== '' ? $value : Period::OPEN).'/'.(is_string($until) && $until !== '' ? $until : Period::OPEN)
        );

        if ($period === null) {
            return; // the format rules report invalid dates
        }

        $query = clone $this->existing;
        $model = $query->getModel();

        if (! method_exists($model, 'scopeDefinitelyOverlapping')) {
            throw new LogicException(sprintf('%s must use %s.', $model::class, HasValidity::class));
        }

        if ($this->ignore !== null) {
            $query->whereKeyNot($this->ignore);
        }

        $query->where(fn (Builder $q) => $model->scopeDefinitelyOverlapping($q, $period));

        if ($query->exists()) {
            $fail('The :attribute overlaps an existing period.');
        }
    }
}
