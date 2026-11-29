<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Contracts\Money;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public Stubs\FakeApplication $app;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Stubs\FakeApplication $app */
        $app = App::getFacadeRoot();
        $this->app = $app;
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, Money> $parts
     * @return array<TKey, numeric-string>
     */
    protected static function decimals(array $parts): array
    {
        return array_map(static fn (Money $part): string => $part->getDecimal(), $parts);
    }
}
