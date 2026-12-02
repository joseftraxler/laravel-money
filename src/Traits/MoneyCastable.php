<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Facades\MoneyDataProvider;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Iso4217;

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
        $currency = Assert::thatCastCurrency(
            isset($arguments[0]) && $arguments[0] !== '' ? $arguments[0] : MoneyDataProvider::defaultCurrency()?->getCode(),
        )->isGiven()->value();

        $builder = match (Assert::thatCastStorage($arguments[1] ?? 'decimal')->isSupported()->value()) {
            'cents' => AsMoney::inCents(),
            'decimal' => AsMoney::inDecimal(),
        };

        if (Assert::thatCastOptions(array_slice($arguments, 2))->areSupported()->value() === ['serialize']) {
            $builder = $builder->serializedAsDecimal();
        }

        if (Iso4217::isCode($currency)) {
            return $builder->withCurrency($currency);
        }
        return $builder->withCurrencyColumn($currency);
    }
}
