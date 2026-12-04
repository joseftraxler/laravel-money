<?php

declare(strict_types=1);

// Filament is installed only in the test application upgraded by bin/upgrade-test-app, so its integration
// is analysed only there, as it is tested only there (bin/test-app)
return is_dir(__DIR__ . '/build/app/vendor/filament/filament')
    ? []
    : ['parameters' => ['excludePaths' => ['analyseAndScan' => [__DIR__ . '/src/Integrations/Filament']]]];
