<?php

declare(strict_types=1);

// Filament is installed only in the test application upgraded by bin/upgrade-test-app, so its integration
// is analysed only there, as it is tested only there (bin/test-app); its trait LabeledCurrencyEnum is analysed
// in the enum of the tests that uses it, PHPStan analyses a trait only in the classes using it
return is_dir(__DIR__ . '/build/app/vendor/filament/filament')
    ? ['parameters' => ['paths' => [__DIR__ . '/tests/Application/Filament/Enums']]]
    : ['parameters' => ['excludePaths' => ['analyseAndScan' => [__DIR__ . '/src/Integrations/Filament']]]];
