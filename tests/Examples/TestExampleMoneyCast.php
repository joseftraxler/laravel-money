<?php

declare(strict_types=1);

namespace Tests\Examples;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Contracts\Money;

/**
 * A custom Castable returning a cast built by AsMoney.
 */
class TestExampleMoneyCast implements Castable
{
    /**
     * @param array<string> $arguments
     * @return CastsAttributes<Money, Money>
     */
    public static function castUsing(array $arguments): CastsAttributes
    {
        return AsMoney::inCents()->serializedAsDecimal()->withCurrencyColumn('currency');
    }
}
