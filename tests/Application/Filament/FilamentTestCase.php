<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Tests\TestCase;

/**
 * Filament is installed only in the test application upgraded by bin/upgrade-test-app (Laravel 13 and Livewire 4),
 * so its tests are skipped in the application built by bin/build-test-app. The forms are Livewire components
 * with a schema, as in the documentation of Filament for forms outside of a panel, and they are tested
 * by the testing helpers of Filament.
 */
abstract class FilamentTestCase extends TestCase
{
    protected function setUp(): void
    {
        if (! class_exists(\Filament\Schemas\Schema::class)) {
            $this->markTestSkipped('Filament is installed only in the test application upgraded by bin/upgrade-test-app.');
        }

        parent::setUp();
    }
}
