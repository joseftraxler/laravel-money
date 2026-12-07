<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

/**
 * The selected columns of the aggregate of a money column: the aggregate, the number of the amounts and the currency
 * of a currency column. The columns are wrapped by the grammar of the query when it is compiled, so the expression
 * is built from the names of the columns of the model, not from a literal string as by selectRaw().
 *
 * @internal used by MoneyColumnAggregate
 */
final readonly class AggregateColumns implements Expression
{
    /**
     * @param 'sum'|'min'|'max'|'avg' $function the average is selected as the sum, divided by the number of the amounts
     * @param string $column the qualified amount column
     * @param string|null $currencyColumn the qualified currency column
     */
    public function __construct(
        private string $function,
        private string $column,
        private ?string $currencyColumn,
    ) {
    }

    public function getValue(Grammar $grammar): string
    {
        $amount = $grammar->wrap($this->column);
        $columns = [
            sprintf('%s(%s) as %s', $this->function === 'avg' ? 'sum' : $this->function, $amount, $grammar->wrap('aggregate')),
            sprintf('count(%s) as %s', $amount, $grammar->wrap('count')),
        ];
        if ($this->currencyColumn !== null) {
            $columns[] = sprintf('%s as %s', $grammar->wrap($this->currencyColumn), $grammar->wrap('currency'));
        }

        return implode(', ', $columns);
    }
}
