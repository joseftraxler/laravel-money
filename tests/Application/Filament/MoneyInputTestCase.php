<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Closure;
use Filament\Schemas\Components\Component as SchemaComponent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Application\Filament\Components\MoneyInputForm;

/**
 * The tests of MoneyInput in MoneyInputForm, whose components and model are given by the test, in the locale en
 * unless the test sets another one. The test is skipped without Filament before the form is used.
 */
abstract class MoneyInputTestCase extends FilamentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // the application is created for each test, so the locale is not restored
        App::setLocale('en');
        MoneyInputForm::$components = null;
        MoneyInputForm::$model = null;
    }

    /**
     * @param Closure(): array<SchemaComponent> $components
     * @param Model|class-string<Model>|null $model
     */
    protected static function form(Closure $components, Model|string|null $model = null): Testable
    {
        MoneyInputForm::$components = $components;
        MoneyInputForm::$model = $model;

        return Livewire::test(MoneyInputForm::class);
    }
}
