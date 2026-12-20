<?php

declare(strict_types=1);

namespace AiNostra\Periods;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\ServiceProvider;

final class PeriodsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        /*
         * $table->validity();                          // valid_from*, valid_until* (all nullable)
         * $table->validity('issued_on', 'expires_on');
         */
        Blueprint::macro('validity', function (string $from = 'valid_from', string $until = 'valid_until'): void {
            /** @var Blueprint $this */
            $this->partialDate($from, nullable: true);
            $this->partialDate($until, nullable: true);
        });

        Blueprint::macro('dropValidity', function (string $from = 'valid_from', string $until = 'valid_until'): void {
            /** @var Blueprint $this */
            $this->dropPartialDate($from);
            $this->dropPartialDate($until);
        });
    }
}
