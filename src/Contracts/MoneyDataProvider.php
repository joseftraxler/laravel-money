<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;

interface MoneyDataProvider
{
    /**
     * @throws InvalidConfigurationException when the default currency is not a string
     */
    public function defaultCurrency(): ?Currency;

    /**
     * @return non-negative-int
     *
     * @throws InvalidConfigurationException when the precision is not a non-negative integer
     */
    public function precision(Currency $currency): int;
}
