<?php

declare(strict_types=1);

// The tests of the integrations run in the test application built by bin/build-test-app, which installs the package
// from this directory, so they use its autoloader. Tests\TestCase is the test case of the application,
// the classes of these tests and the examples of the package are added to the autoloader.
$autoload = __DIR__ . '/../../build/app/vendor/autoload.php';
if (! is_file($autoload)) {
    fwrite(STDERR, 'The test application is missing, build it by bin/build-test-app first.' . PHP_EOL);
    exit(1);
}

/** @var \Composer\Autoload\ClassLoader $loader */
$loader = require $autoload;
$loader->addPsr4('Tests\\Application\\', __DIR__ . '/');
$loader->addPsr4('Tests\\Examples\\', __DIR__ . '/../Examples/');
