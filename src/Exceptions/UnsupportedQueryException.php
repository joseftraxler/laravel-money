<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when a macro of the Eloquent builder aggregating a money column (e.g. sumMoney()) is called on a query
 * with groupBy(), having() or union(), whose aggregate would not be a single amount, or with distinct(), limit()
 * or offset(), which an aggregate in SQL would not apply to the amounts.
 */
final class UnsupportedQueryException extends \LogicException implements MoneyException
{
    /** @internal */
    public static function becauseQueryIsNotAggregable(string $macro): self
    {
        return new self(sprintf('Money of a query with groupBy(), having(), union(), distinct(), limit() or offset() cannot be aggregated by %s(), aggregate the collection of the results instead.', $macro));
    }
}
