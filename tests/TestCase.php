<?php

declare(strict_types=1);

namespace AiNostra\Periods\Tests;

use AiNostra\PartialDate\PartialDateServiceProvider;
use AiNostra\Periods\PeriodsServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [PartialDateServiceProvider::class, PeriodsServiceProvider::class];
    }
}
