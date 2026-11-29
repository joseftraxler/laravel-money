<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\ServiceProvider;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter;
use JosefTraxler\LaravelMoney\Providers\LaravelMoneyServiceProvider;
use JosefTraxler\LaravelMoney\Providers\MoneyDataProvider;
use Tests\Stubs\FakeApplication;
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
    }

    public function testPublishesTheConfig(): void
    {
        (new LaravelMoneyServiceProvider(new FakeApplication()))->boot();

        $paths = ServiceProvider::pathsToPublish(LaravelMoneyServiceProvider::class, 'money-config');

        $this->assertCount(1, $paths);
        $this->assertSame(realpath(__DIR__ . '/../../config/money.php'), realpath((string) array_key_first($paths)));
    }
}
