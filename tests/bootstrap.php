<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$app = new \Tests\Stubs\FakeApplication();
\Illuminate\Support\Facades\Facade::setFacadeApplication($app);

// the translator and the validator of an application with the translations of Laravel, so that the provider
// registers the translations and the validation rule of the package
$translator = new \Illuminate\Translation\Translator(
    new \Illuminate\Translation\FileLoader(new \Illuminate\Filesystem\Filesystem(), __DIR__ . '/../vendor/illuminate/translation/lang'),
    'en',
);
$validator = new \Illuminate\Validation\Factory($translator, $app);
$app->singleton('translator', static fn () => $translator);
$app->singleton('validator', static fn () => $validator);

$provider = new \JosefTraxler\LaravelMoney\Providers\LaravelMoneyServiceProvider($app);

$provider->register();
$provider->boot();
