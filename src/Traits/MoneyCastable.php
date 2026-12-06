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
     * The casts by their arguments and the resolved currency. Laravel resolves the cast on every access to an attribute,
     * a cast holds only its immutable definition and no state of a model, so it is shared by all models. A cast
     * is always built by AsMoney, so it does not depend on the class using the trait, and there are only as many casts
     * as the definitions in the models (times the default currencies used).
     *
     * @var array<string, array<string, CastsAttributes<Contracts\Money, Contracts\Money>>>
     */
    private static array $castsByDefinition = [];

    /**
     * @param array{0?: string, 1?: non-empty-string, 2?: non-empty-string} $arguments
     * @return CastsAttributes<Contracts\Money, Contracts\Money>
     */
    public static function castUsing(array $arguments): CastsAttributes
    {
        // an empty argument (e.g. Money::class . ':,cents') is the default currency as well as a missing one,
        // which can change at runtime, so it is a part of the key
        $currency = isset($arguments[0]) && $arguments[0] !== '' ? $arguments[0] : MoneyDataProvider::defaultCurrency()?->getCode();

        // an invalid definition is not stored, so it throws the exception again, the separator cannot be
        // in an argument (unlike a comma in an argument of a direct call)
        return self::$castsByDefinition[$currency ?? ''][implode("\0", $arguments)]
            ??= self::createCast($currency, $arguments);
    }

    /**
     * @param non-empty-string|null $currency the currency argument or the code of the default currency
     * @param array{0?: string, 1?: non-empty-string, 2?: non-empty-string} $arguments
     * @return CastsAttributes<Contracts\Money, Contracts\Money>
     */
    private static function createCast(?string $currency, array $arguments): CastsAttributes
    {
        $currency = Assert::thatCastCurrency($currency)->isGiven()->value();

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
