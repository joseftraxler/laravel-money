<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use JosefTraxler\LaravelMoney\Allocators\Allocator;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\ExchangeRateException;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter;
use JosefTraxler\LaravelMoney\Integrations\Livewire\LivewireIntegrationServiceProvider;
use JosefTraxler\LaravelMoney\Parsers\AmountParser;
use JosefTraxler\LaravelMoney\Providers\LaravelMoneyServiceProvider;
use JosefTraxler\LaravelMoney\Providers\MoneyDataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Stubs\FakeApplication;
use Tests\Stubs\FakeExchangeRateProvider;
use Tests\TestCase;

final class LaravelMoneyServiceProviderTest extends TestCase
{
    public function testRegistersTheConfigAndServices(): void
    {
        $app = new FakeApplication();

        (new LaravelMoneyServiceProvider($app))->register();

        $this->assertSame(require __DIR__ . '/../../config/money.php', $app->make('config')->get('money'));
        $this->assertInstanceOf(MoneyFormatter::class, $app->make(Contracts\MoneyFormatter::class));
        $this->assertInstanceOf(MoneyDataProvider::class, $app->make(Contracts\MoneyDataProvider::class));
        $this->assertInstanceOf(AmountParser::class, $app->make(Contracts\AmountParser::class));
        $this->assertInstanceOf(Allocator::class, $app->make(Contracts\Allocator::class));
        $this->assertInstanceOf(Contracts\ExchangeRateProvider::class, $app->make(Contracts\ExchangeRateProvider::class));
    }

    public function testTheDefaultExchangeRateProviderThrowsThatAProviderMustBeBound(): void
    {
        $app = new FakeApplication();
        (new LaravelMoneyServiceProvider($app))->register();
        $provider = $app->make(Contracts\ExchangeRateProvider::class);

        $this->expectException(ExchangeRateException::class);
        $this->expectExceptionMessage(
            'No exchange rate provider is bound to convert EUR to CZK. Bind an implementation of'
            . ' JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider in the service container,'
            . ' e.g. in the register() method of AppServiceProvider, or give the rate to convertWithRate().',
        );

        $provider->rate(Currency::of('EUR'), Currency::of('CZK'));
    }

    public function testDoesNotRegisterTheLivewireIntegrationWithoutLivewire(): void
    {
        $app = new FakeApplication();

        (new LaravelMoneyServiceProvider($app))->register();

        $this->assertSame([], $app->getProviders(LivewireIntegrationServiceProvider::class));
    }

    /**
     * Livewire is not installed with the package, the integration is tested in the test application
     * (bin/build-test-app), here only a class of Livewire is declared in a separate process.
     */
    #[RunInSeparateProcess]
    public function testRegistersTheLivewireIntegrationWhenLivewireIsInstalled(): void
    {
        class_alias(\stdClass::class, 'Livewire\LivewireManager');
        $app = new FakeApplication();

        (new LaravelMoneyServiceProvider($app))->register();

        $this->assertCount(1, $app->getProviders(LivewireIntegrationServiceProvider::class));
    }

    public function testKeepsTheServicesBoundByTheApplication(): void
    {
        $app = new FakeApplication();
        $formatter = new MoneyFormatter();
        $parser = new AmountParser();
        $allocator = new Allocator();
        $exchangeRateProvider = new FakeExchangeRateProvider('25.12');
        $app->singleton(Contracts\MoneyFormatter::class, static fn () => $formatter);
        $app->singleton(Contracts\AmountParser::class, static fn () => $parser);
        $app->singleton(Contracts\Allocator::class, static fn () => $allocator);
        $app->singleton(Contracts\ExchangeRateProvider::class, static fn () => $exchangeRateProvider);

        (new LaravelMoneyServiceProvider($app))->register();

        $this->assertSame($formatter, $app->make(Contracts\MoneyFormatter::class));
        $this->assertSame($parser, $app->make(Contracts\AmountParser::class));
        $this->assertSame($allocator, $app->make(Contracts\Allocator::class));
        $this->assertSame($exchangeRateProvider, $app->make(Contracts\ExchangeRateProvider::class));
    }

    public function testPublishesTheConfig(): void
    {
        (new LaravelMoneyServiceProvider(new FakeApplication()))->boot();

        $paths = ServiceProvider::pathsToPublish(LaravelMoneyServiceProvider::class, 'money-config');

        $this->assertCount(1, $paths);
        $this->assertSame(realpath(__DIR__ . '/../../config/money.php'), realpath((string) array_key_first($paths)));
    }

    public function testPublishesTheTranslations(): void
    {
        (new LaravelMoneyServiceProvider(new FakeApplication()))->boot();

        $paths = ServiceProvider::pathsToPublish(LaravelMoneyServiceProvider::class, 'money-lang');

        $this->assertCount(1, $paths);
        $this->assertSame(realpath(__DIR__ . '/../../lang'), realpath((string) array_key_first($paths)));
    }

    public function testRegistersTheTranslationsAndTheValidationRuleWhenResolved(): void
    {
        $app = new FakeApplication();
        $translator = new Translator(new FileLoader(new Filesystem(), []), 'en');
        $validator = new Factory($translator, $app);
        $app->singleton('translator', static fn () => $translator);
        $app->singleton('validator', static fn () => $validator);

        (new LaravelMoneyServiceProvider($app))->boot();

        $this->assertSame('The :attribute field must be a number.', $translator->get('money::validation.amount'));
        $this->assertSame(
            ['price' => ['The price field must be a number.']],
            $validator->make(['price' => 'abc'], ['price' => 'money:EUR'])->errors()->toArray(),
        );
    }

    public function testRegistersTheRequestAndCollectionMacros(): void
    {
        Request::flushMacros();
        Collection::flushMacros();

        (new LaravelMoneyServiceProvider(new FakeApplication()))->boot();

        $this->assertTrue(Request::hasMacro('money'));
        $this->assertTrue(Collection::hasMacro('sumMoney'));
        $this->assertTrue(Collection::hasMacro('minMoney'));
        $this->assertTrue(Collection::hasMacro('maxMoney'));
        $this->assertTrue(Collection::hasMacro('avgMoney'));
    }

    public function testRegistersTheBuilderMacros(): void
    {
        // the builder has no flushMacros(), so its global macros are emptied and restored
        $macros = new \ReflectionProperty(Builder::class, 'macros');
        $registered = $macros->getValue();
        $macros->setValue(null, []);
        try {
            (new LaravelMoneyServiceProvider(new FakeApplication()))->boot();

            $this->assertTrue(Builder::hasGlobalMacro('sumMoney'));
            $this->assertTrue(Builder::hasGlobalMacro('minMoney'));
            $this->assertTrue(Builder::hasGlobalMacro('maxMoney'));
            $this->assertTrue(Builder::hasGlobalMacro('avgMoney'));
        } finally {
            $macros->setValue(null, $registered);
        }
    }

    public function testTranslationsHaveTheSameKeysInAllLanguages(): void
    {
        $keys = array_keys(require __DIR__ . '/../../lang/en/validation.php');

        foreach (glob(__DIR__ . '/../../lang/*/validation.php') ?: [] as $file) {
            $this->assertSame($keys, array_keys(require $file), $file);
        }
    }
}
