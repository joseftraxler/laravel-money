<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

interface MoneyCastable extends Castable
{
    /**
     * @param array{0?: non-empty-string, 1?: "decimal"|"cents"} $arguments
     * @return CastsAttributes<Money, Money>
     *
     * @throws \InvalidArgumentException when the cast has no currency and there is no default currency
     *                                   or the storage is neither "decimal" nor "cents" (an error in the cast definition,
     *                                   so it does not implement MoneyException)
     */
    public static function castUsing(array $arguments): CastsAttributes;
}
