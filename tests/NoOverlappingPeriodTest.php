<?php

declare(strict_types=1);

use AiNostra\Periods\Concerns\HasValidity;
use AiNostra\Periods\Rules\NoOverlappingPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

final class TaxResidency extends Model
{
    use HasValidity;

    protected $table = 'tax_residencies';

    protected $guarded = [];

    public $timestamps = false;
}

final class PlainRecord extends Model
{
    protected $table = 'tax_residencies';
}

beforeEach(function (): void {
    Schema::create('tax_residencies', function (Blueprint $table): void {
        $table->id();
        $table->unsignedInteger('person_id');
        $table->validity();
    });

    TaxResidency::query()->create(['person_id' => 1, 'valid_from' => '2015', 'valid_until' => '2019-12-31']);
    TaxResidency::query()->create(['person_id' => 1, 'valid_from' => '2022-03']);
    TaxResidency::query()->create(['person_id' => 2, 'valid_from' => '2000']);
});

/**
 * @param  array<string, mixed>  $input
 */
function overlapPasses(array $input, int $person = 1, mixed $ignore = null): bool
{
    $rule = new NoOverlappingPeriod(TaxResidency::query()->where('person_id', $person), 'valid_until', $ignore);

    return Validator::make($input, ['valid_from' => [$rule]])->passes();
}

it('accepts a period in a gap', function (): void {
    expect(overlapPasses(['valid_from' => '2020-01-01', 'valid_until' => '2022-02']))->toBeTrue();
});

it('rejects a definite overlap', function (): void {
    expect(overlapPasses(['valid_from' => '2019-06', 'valid_until' => '2020-06']))->toBeFalse()
        ->and(overlapPasses(['valid_from' => '2023']))->toBeFalse();
});

it('accepts an overlap that is only possible', function (): void {
    expect(overlapPasses(['valid_from' => '2020', 'valid_until' => '2022-03']))->toBeTrue();
});

it('only looks at the given subject', function (): void {
    expect(overlapPasses(['valid_from' => '2001'], person: 3))->toBeTrue()
        ->and(overlapPasses(['valid_from' => '2001'], person: 2))->toBeFalse();
});

it('ignores the record being updated', function (): void {
    expect(overlapPasses(['valid_from' => '2016', 'valid_until' => '2019'], ignore: 1))->toBeTrue();
});

it('leaves invalid dates to the format rules', function (): void {
    expect(overlapPasses(['valid_from' => 'not a date']))->toBeTrue();
});

it('requires a model with HasValidity', function (): void {
    $rule = new NoOverlappingPeriod(PlainRecord::query());

    Validator::make(['valid_from' => '2020'], ['valid_from' => [$rule]])->passes();
})->throws(LogicException::class, 'must use');
