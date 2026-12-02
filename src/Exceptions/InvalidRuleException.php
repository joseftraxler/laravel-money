<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when the money validation rule is used wrongly, i.e. it has an unknown comparison.
 */
final class InvalidRuleException extends \InvalidArgumentException implements MoneyException
{
    /** @internal */
    public static function becauseComparisonIsUnknown(string $comparison): self
    {
        return new self(sprintf(
            'Money validation rule accepts the comparisons gt, gte, lt, lte, min and max as "name:value", "%s" given.',
            $comparison,
        ));
    }
}
