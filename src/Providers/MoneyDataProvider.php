<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Providers;

use Illuminate\Contracts\Config\Repository;
use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Contracts\MoneyDataProvider as MoneyDataProviderInterface;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Support\Assert;

class MoneyDataProvider implements MoneyDataProviderInterface
{
    /** @var array<non-empty-string, non-negative-int> */
    private array $precisionCache = [];

    public function __construct(
        private readonly Repository $config,
    ) {
    }

    /**
     * @throws InvalidConfigurationException when the default currency is not a string
     */
    public function defaultCurrency(): ?Currency
    {
        $defaultCode = $this->config->get('money.default_currency');
        if (is_null($defaultCode) || $defaultCode === '') {
            return null;
        }
        return \JosefTraxler\LaravelMoney\Currency::of(Assert::thatConfig($defaultCode)->isStringDefaultCurrency()->value());
    }

    /**
     * @throws InvalidConfigurationException when the precision is not a non-negative integer
     */
    public function precision(Currency $currency): int
    {
        return $this->precisionCache[$currency->getCode()] ??= $this->resolvePrecision($currency);
    }

    public function flushCache(): void
    {
        $this->precisionCache = [];
    }

    /**
     * @return non-negative-int
     *
     * @throws InvalidConfigurationException when the precision is not a non-negative integer
     */
    private function resolvePrecision(Currency $currency): int
    {
        // a string (e.g. "2" from an environment variable) is converted to an integer, an invalid value to null
        $precision = filter_var(
            $this->config->get('money.currencies.' . $currency->getCode() . '.precision')
                ?? $this->getDefaultPrecision($currency),
            FILTER_VALIDATE_INT,
            FILTER_NULL_ON_FAILURE,
        );

        return Assert::thatConfig($precision)->isNonNegativePrecisionOf($currency->getCode())->value();
    }

    /**
     * @throws InvalidConfigurationException when the default precision is not a non-negative integer
     */
    public function getDefaultPrecision(Currency $currency): int
    {
        // a string (e.g. "2" from an environment variable) is converted to an integer, an invalid value to null
        $precision = filter_var(
            $this->config->get(
                'money.default_precision',
            ) ?? $this->detectDefaultPrecision($currency),
            FILTER_VALIDATE_INT,
            FILTER_NULL_ON_FAILURE,
        );

        return Assert::thatConfig($precision)->isNonNegativeDefaultPrecision()->value();
    }

    private function detectDefaultPrecision(Currency $currency): int
    {
        return match ($currency->getCode()) {
            // Zero decimal currencies
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' => 0,
            // Three decimal currencies
            'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' => 3,
            default => 2,
        };
    }
}
