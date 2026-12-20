<?php

declare(strict_types=1);

use AiNostra\PartialDate\PartialDate;
use AiNostra\Periods\Exceptions\InvalidPeriod;
use AiNostra\Periods\Period;
use Carbon\CarbonImmutable;

describe('creating', function (): void {
    it('builds from strings, partial dates and DateTimes', function (): void {
        expect(Period::of('2020-01', '2030')->toString())->toBe('2020-01/2030')
            ->and(Period::of(PartialDate::parse('1985'))->toString())->toBe('1985/..')
            ->and(Period::until(new DateTimeImmutable('2030-01-15'))->toString())->toBe('../2030-01-15')
            ->and(Period::always()->toString())->toBe('../..')
            ->and(Period::from('2020')->isOpenEnded())->toBeTrue();
    });

    it('parses EDTF intervals', function (string $value): void {
        expect(Period::parse($value)->toString())->toBe($value);
    })->with(['2020-01/2030-01-15', '2020/..', '../2020', '../..', '1985?/1990~']);

    it('rejects invalid intervals', function (string $value): void {
        Period::parse($value);
    })->with(['2020', '2020/2021/2022', '2020-13/..', '/2020', 'x/y'])->throws(InvalidPeriod::class);

    it('rejects an end definitely before the start', function (): void {
        Period::of('2020-05', '2020-04');
    })->throws(InvalidPeriod::class, 'cannot end');

    it('accepts boundaries that only possibly cross', function (): void {
        expect(Period::of('2020-05-10', '2020-05')->toString())->toBe('2020-05-10/2020-05');
    });

    it('returns null from tryParse for invalid input', function (): void {
        expect(Period::tryParse('nope'))->toBeNull()
            ->and(Period::tryParse(null))->toBeNull();
    });
});

describe('activity', function (): void {
    it('separates definitely from possibly active', function (): void {
        $period = Period::of('2020', '2025-06');

        expect($period->isDefinitelyActiveOn(new DateTimeImmutable('2022-01-01')))->toBeTrue()
            ->and($period->isDefinitelyActiveOn(new DateTimeImmutable('2020-06-01')))->toBeFalse()
            ->and($period->isPossiblyActiveOn(new DateTimeImmutable('2020-06-01')))->toBeTrue()
            ->and($period->isPossiblyActiveOn(new DateTimeImmutable('2025-06-30')))->toBeTrue()
            ->and($period->isPossiblyActiveOn(new DateTimeImmutable('2025-07-01')))->toBeFalse()
            ->and($period->isDefinitelyActiveOn(PartialDate::parse('2021')))->toBeTrue()
            ->and($period->isDefinitelyActiveOn(PartialDate::parse('2025')))->toBeFalse();
    });

    it('includes both boundary days', function (): void {
        $period = Period::of('2020-01-01', '2020-01-31');

        expect($period->isDefinitelyActiveOn(new DateTimeImmutable('2020-01-01')))->toBeTrue()
            ->and($period->isDefinitelyActiveOn(new DateTimeImmutable('2020-01-31')))->toBeTrue()
            ->and($period->isPossiblyActiveOn(new DateTimeImmutable('2020-02-01')))->toBeFalse();
    });

    it('treats open sides as unbounded', function (): void {
        expect(Period::always()->isDefinitelyActiveOn(new DateTimeImmutable('1900-01-01')))->toBeTrue()
            ->and(Period::from('2020')->hasDefinitelyEndedBy(new DateTimeImmutable('2999-01-01')))->toBeFalse();
    });

    it('knows when it started and ended', function (): void {
        $period = Period::of('2020-03', '2024');

        expect($period->hasDefinitelyStartedBy(new DateTimeImmutable('2020-03-31')))->toBeTrue()
            ->and($period->hasDefinitelyStartedBy(new DateTimeImmutable('2020-03-30')))->toBeFalse()
            ->and($period->hasDefinitelyEndedBy(new DateTimeImmutable('2025-01-01')))->toBeTrue()
            ->and($period->hasDefinitelyEndedBy(new DateTimeImmutable('2024-12-31')))->toBeFalse();
    });

    it('defaults to today', function (): void {
        CarbonImmutable::setTestNow('2026-12-20');

        expect(Period::of('2026', '2026-12-20')->isDefinitelyActiveOn())->toBeFalse()
            ->and(Period::of('2026-01', '2026-12-20')->isDefinitelyActiveOn())->toBeTrue();

        CarbonImmutable::setTestNow();
    });
});

describe('overlap', function (): void {
    it('detects definite and possible overlaps', function (Period $a, Period $b, bool $definitely, bool $possibly): void {
        expect($a->definitelyOverlaps($b))->toBe($definitely)
            ->and($b->definitelyOverlaps($a))->toBe($definitely)
            ->and($a->possiblyOverlaps($b))->toBe($possibly)
            ->and($b->possiblyOverlaps($a))->toBe($possibly);
    })->with([
        'clearly apart' => [Period::of('2020', '2021'), Period::of('2023', '2024'), false, false],
        'touching on one day' => [Period::of('2020-01-01', '2020-06-30'), Period::of('2020-06-30', '2020-12-31'), true, true],
        'next day' => [Period::of('2020-01-01', '2020-06-30'), Period::of('2020-07-01', '2020-12-31'), false, false],
        'imprecise boundary' => [Period::of('2020', '2020-06'), Period::of('2020-06', '2021'), false, true],
        'open periods' => [Period::from('2020'), Period::until('2025'), true, true],
        'nested' => [Period::of('2020', '2030'), Period::of('2022-03', '2022-04'), true, true],
    ]);
});

describe('values', function (): void {
    it('replaces boundaries immutably', function (): void {
        $period = Period::of('2020', '2025');

        expect($period->withEnd(null)->toString())->toBe('2020/..')
            ->and($period->withStart('2021')->toString())->toBe('2021/2025')
            ->and($period->toString())->toBe('2020/2025');
    });

    it('compares and serializes', function (): void {
        expect(Period::parse('2020/..')->equals(Period::from('2020')))->toBeTrue()
            ->and(json_encode(['v' => Period::of('2020', '2025')]))->toBe('{"v":"2020\/2025"}')
            ->and((string) Period::until('2025'))->toBe('../2025');
    });
});
