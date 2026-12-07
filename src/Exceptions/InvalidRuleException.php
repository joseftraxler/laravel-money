<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when the money validation rule is used wrongly, i.e. it has an unknown comparison or parameter or a bound
 * that is a number not in decimal notation (e.g. "max:1e4").
 */
final class InvalidRuleException extends \InvalidArgumentException implements MoneyException
{
    /** @internal */
    public static function becauseComparisonIsUnknown(string $comparison): self
    {
        return new self(sprintf(
            'Money validation rule accepts the comparisons gt, gte, lt, lte, min and max as "name:value"'
                . ' and the locale as "locale" or "locale:code", "%s" given.',
            $comparison,
        ));
    }

    /** @internal */
    public static function becauseBoundIsNotInDecimalNotation(string $comparison): self
    {
        return new self(sprintf(
            'Money validation rule accepts a number as a bound only in decimal notation (e.g. "max:10000"), "%s" given.',
            $comparison,
        ));
    }
}
