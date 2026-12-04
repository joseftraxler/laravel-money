<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;

final class MoneyMismatchCurrencyException extends \InvalidArgumentException implements MoneyException
{
    /**
     * @internal
     *
     * @param non-empty-string|Currencyable $expected
     */
    public static function becauseCurrenciesDiffer(string|Currencyable $expected, Currencyable $actual): self
    {
        return new self(
            sprintf(
                'Money must be currency of "%s", "%s" given.',
                ($expected instanceof Currencyable ? $expected->getCode() : $expected),
                $actual->getCode(),
            ),
        );
    }
}
