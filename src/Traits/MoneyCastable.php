<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Facades\MoneyDataProvider;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyCastable
 */
trait MoneyCastable
{
    /**
     * @param array{0?: string, 1?: non-empty-string, 2?: non-empty-string} $arguments
     * @return CastsAttributes<Contracts\Money, Contracts\Money>
     */
    public static function castUsing(array $arguments): CastsAttributes
    {
        // an empty argument (e.g. Money::class . ':,cents') is the default currency as well as a missing one
        $currency = isset($arguments[0]) && $arguments[0] !== ''
            ? $arguments[0]
            : MoneyDataProvider::defaultCurrency()?->getCode() ?? throw InvalidCastException::becauseCurrencyIsMissing();

        $builder = match ($arguments[1] ?? 'decimal') {
            'cents' => AsMoney::inCents(),
            'decimal' => AsMoney::inDecimal(),
            default => throw InvalidCastException::becauseStorageIsUnsupported($arguments[1]),
        };

        $options = array_slice($arguments, 2);

        if ($options === ['serialize']) {
            $builder = $builder->serializedAsDecimal();
        } elseif ($options !== []) {
            throw InvalidCastException::becauseOptionsAreUnsupported(implode(',', $options));
        }

        if (preg_match('@^[A-Z]{3}\z@', $currency)) {
            return $builder->withCurrency($currency);
        }
        return $builder->withCurrencyColumn($currency);
    }
}
