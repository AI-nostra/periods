<?php

declare(strict_types=1);

use AiNostra\PartialDate\PartialDate;
use AiNostra\Periods\Concerns\HasValidity;
use AiNostra\Periods\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * @property-read PartialDate|null $valid_from
 * @property-read PartialDate|null $valid_until
 * @property-write PartialDate|string|null $valid_from
 * @property-write PartialDate|string|null $valid_until
 */
final class Residency extends Model
{
    use HasValidity;

    protected $table = 'residencies';

    protected $guarded = [];

    public $timestamps = false;
}

/**
 * @property-read PartialDate|null $issued_on
 * @property-read PartialDate|null $expires_on
 */
final class Licence extends Model
{
    use HasValidity;

    public const string VALID_FROM = 'issued_on';

    public const string VALID_UNTIL = 'expires_on';

    protected $table = 'licences';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('residencies', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->validity();
    });

    Schema::create('licences', function (Blueprint $table): void {
        $table->id();
        $table->validity('issued_on', 'expires_on');
    });

    foreach ([
        'past' => ['2010', '2015-06'],
        'current' => ['2020-03', null],
        'future' => ['2030-01-01', '2035'],
        'always' => [null, null],
        'ends 2026' => ['2016', '2026'],
    ] as $name => [$from, $until]) {
        Residency::query()->create(['name' => $name, 'valid_from' => $from, 'valid_until' => $until]);
    }
});

/**
 * @param  Builder<Residency>  $query
 * @return array<int, mixed>
 */
function residencyNames($query): array
{
    return $query->orderBy('id')->pluck('name')->all();
}

it('creates the validity columns', function (): void {
    expect(Schema::getColumnListing('residencies'))->toEqualCanonicalizing([
        'id', 'name',
        'valid_from', 'valid_from_earliest', 'valid_from_latest',
        'valid_until', 'valid_until_earliest', 'valid_until_latest',
    ]);
});

it('exposes the validity as a Period', function (): void {
    $residency = Residency::query()->where('name', 'past')->firstOrFail();

    expect($residency->validity)->toBeInstanceOf(Period::class)
        ->and($residency->validity->toString())->toBe('2010/2015-06')
        ->and($residency->getAttributes()['valid_until_latest'])->toBe('2015-06-30');
});

it('sets both boundaries from a Period', function (): void {
    $residency = new Residency(['name' => 'new']);
    $residency->setValidity(Period::of('2021', '2022-02'))->save();

    expect($residency->fresh()?->validity->toString())->toBe('2021/2022-02')
        ->and($residency->getAttributes()['valid_until_latest'])->toBe('2022-02-28');
});

it('finds rows valid on a date', function (): void {
    expect(residencyNames(Residency::query()->validOn('2026-06-01')))->toBe(['current', 'always', 'ends 2026'])
        ->and(residencyNames(Residency::query()->validOn('2015-06-30')))->toBe(['past', 'always'])
        ->and(residencyNames(Residency::query()->validOn('2015-07-01')))->toBe(['always']);
});

it('separates definitely from possibly valid', function (): void {
    expect(residencyNames(Residency::query()->validOn('2020-03-15')))->toContain('current')
        ->and(residencyNames(Residency::query()->definitelyValidOn('2020-03-15')))->not->toContain('current')
        ->and(residencyNames(Residency::query()->definitelyValidOn('2020-03-31')))->toContain('current')
        ->and(residencyNames(Residency::query()->definitelyValidOn(PartialDate::parse('2026'))))->toBe(['current', 'always']);
});

it('finds currently valid, expired and not yet valid rows', function (): void {
    CarbonImmutable::setTestNow('2027-01-01');

    expect(residencyNames(Residency::query()->currentlyValid()))->toBe(['current', 'always'])
        ->and(residencyNames(Residency::query()->expiredOn()))->toBe(['past', 'ends 2026'])
        ->and(residencyNames(Residency::query()->notYetValidOn()))->toBe(['future']);

    CarbonImmutable::setTestNow();
});

it('finds overlapping rows', function (): void {
    expect(residencyNames(Residency::query()->possiblyOverlapping(Period::of('2015-06', '2016'))))->toBe(['past', 'always', 'ends 2026'])
        ->and(residencyNames(Residency::query()->definitelyOverlapping(Period::of('2015-06', '2016'))))->toBe(['always'])
        ->and(residencyNames(Residency::query()->definitelyOverlapping(Period::from('2031'))))->toBe(['current', 'future', 'always']);
});

it('supports renamed columns', function (): void {
    Licence::query()->create(['issued_on' => '2020-01-10', 'expires_on' => '2030-01-09']);

    $licence = Licence::query()->validOn('2025-05-05')->firstOrFail();

    expect($licence->validity->toString())->toBe('2020-01-10/2030-01-09')
        ->and(Licence::query()->expiredOn('2030-01-10')->count())->toBe(1);
});
