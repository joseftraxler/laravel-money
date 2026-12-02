<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;

interface MoneyCastable extends Castable
{
    /**
     * @param array{0?: non-empty-string, 1?: "decimal"|"cents", 2?: "serialize"} $arguments the currency
     *        (a code or a currency column), the storage and the option "serialize" to serialize the money
     *        to its decimal in toArray() and JSON
     * @return CastsAttributes<Money, Money>
     *
     * @throws InvalidCastException when the cast has no currency and there is no default currency
     *                              or the storage is neither "decimal" nor "cents" or the option is not "serialize"
     */
    public static function castUsing(array $arguments): CastsAttributes;
}
