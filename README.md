# ai-nostra/periods

Validity periods with [partial-date](https://github.com/AI-nostra/partial-date) boundaries for
Laravel: a `Period` value object, a `HasValidity` model trait with query scopes, a migration
helper and a rule against overlapping periods.

> **Read-only repository.** This is a split of the [AI-nostra/ecosystem](https://github.com/AI-nostra/ecosystem)
> monorepo. Please open issues and pull requests there.

## Installation

```bash
composer require ai-nostra/periods
```

Requires PHP 8.4+ and Laravel 13.

## Period

```php
use AiNostra\Periods\Period;

$period = Period::of('2020-03', '2025');     // both days included
Period::from('2020');                         // open-ended: "2020/.."
Period::until('2030-01-15');                  // "../2030-01-15"
Period::parse('2020-03/..');                  // EDTF interval

$period->isDefinitelyActiveOn(now());         // every possible day is inside
$period->isPossiblyActiveOn(PartialDate::parse('2020-03-10'));
$period->hasDefinitelyEndedBy(now());
$period->definitelyOverlaps(Period::of('2024', '2026'));
```

A boundary such as `2020-03` covers a month, so the answers come in two kinds:
*definitely* (true for every day the boundary can be) and *possibly* (true for at least one).

## Models

```php
Schema::create('residencies', function (Blueprint $table) {
    $table->id();
    $table->validity();   // valid_from, valid_until, each with _earliest/_latest date columns
});

class Residency extends Model
{
    use \AiNostra\Periods\Concerns\HasValidity;

    // Optional: other column names
    // const VALID_FROM = 'issued_on';
    // const VALID_UNTIL = 'expires_on';
}

$residency->validity;                          // Period
$residency->setValidity(Period::from('2024-05'))->save();

Residency::validOn('2025-01-01')->get();       // possibly valid on that day
Residency::definitelyValidOn('2025')->get();   // valid for the whole of 2025
Residency::currentlyValid()->get();
Residency::expiredOn(now())->get();
Residency::notYetValidOn(now())->get();
Residency::possiblyOverlapping($period)->get();
Residency::definitelyOverlapping($period)->get();
```

## No overlapping periods

```php
use AiNostra\Periods\Rules\NoOverlappingPeriod;

'valid_from' => [
    'nullable', 'partial_date',
    new NoOverlappingPeriod(
        Residency::where('person_id', $personId)->where('kind', 'tax'),
        untilField: 'valid_until',
        ignore: $residency?->id,
    ),
],
```

Only definite overlaps are rejected, so an imprecise date never blocks a valid record.

## License

MIT. See [LICENSE](LICENSE).
