<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\UnsupportedQueryException;

/**
 * The aggregate of a money column of an Eloquent query, computed by a single query, so the sum and the number
 * of the amounts of the average are of the same state of the table. The aggregate is read by the money cast
 * of the column as the column of a row (e.g. as cents for a cast in cents, a float of SQLite is rounded
 * to the precision of the currency). For a cast with a currency column, the query is grouped by the currency
 * column and the groups are merged by the currencies read by the cast (e.g. "eur" and "EUR" are the same).
 *
 * @internal used by the macros sumMoney(), minMoney(), maxMoney() and avgMoney() of the Eloquent builder
 */
final class MoneyColumnAggregate
{
    /**
     * The aggregate of the money column, the default for no money. The average is the sum divided by the number
     * of the amounts as in Money::avg(), so it is rounded half up to minor units.
     *
     * @param Builder<Model> $query
     * @param 'sum'|'min'|'max'|'avg' $function
     *
     * @throws InvalidCastException when the column has no money cast
     * @throws UnsupportedQueryException when the query has groups, havings, unions, distinct, a limit or an offset
     * @throws MoneyMismatchCurrencyException when the amounts have different currencies or the default is not
     *                                        in the fixed currency of the cast
     */
    public static function of(Builder $query, string $function, string $column, ?Contracts\Money $default): ?Contracts\Money
    {
        $model = $query->getModel();
        $definition = MoneyCastDefinition::of($model, $column)
            ?? throw InvalidCastException::becauseAttributeHasNoMoneyCast($model::class, $column);
        if ($default !== null && $definition->currency !== null) {
            // the default stands for the aggregate, so it is in the currency of the cast
            Assert::that($default)->hasCurrency($definition->currency);
        }

        $money = null;
        $count = 0;
        foreach (self::rows($query->toBase(), $model, $function, $column, $definition->currencyColumn) as $row) {
            $amount = self::castMoney($model, $column, $definition->currencyColumn, $row);
            // no amount or no currency, which the cast reads as null
            if ($amount === null) {
                continue;
            }
            $money = $money === null ? $amount : self::merge($function, $money, $amount);
            // the number of the amounts of the average, an integer or a numeric string by the driver
            $count += is_numeric($row['count'] ?? null) ? (int) $row['count'] : 0;
        }

        if ($money === null) {
            return $default;
        }
        return $function === 'avg' ? $money->divide($count) : $money;
    }

    /**
     * The rows of the aggregate, one for a fixed currency, one per currency of a currency column.
     *
     * @param 'sum'|'min'|'max'|'avg' $function
     * @return list<array<string, mixed>>
     */
    private static function rows(QueryBuilder $base, Model $model, string $function, string $column, ?string $currencyColumn): array
    {
        self::assertAggregable($base, $function);

        $grammar = $base->getGrammar();
        $amount = $grammar->wrap($model->qualifyColumn($column));
        $selects = [sprintf('%s(%s) as %s', $function === 'avg' ? 'sum' : $function, $amount, $grammar->wrap('aggregate'))];
        if ($function === 'avg') {
            $selects[] = sprintf('count(%s) as %s', $amount, $grammar->wrap('count'));
        }

        // a clone without the columns and the order, which do not apply to the aggregate, so the query
        // of the builder is not changed
        $query = $base->cloneWithout(['columns', 'orders'])->cloneWithoutBindings(['select', 'order']);
        if ($currencyColumn !== null) {
            $currency = $model->qualifyColumn($currencyColumn);
            $selects[] = sprintf('%s as %s', $grammar->wrap($currency), $grammar->wrap('currency'));
            // ordered, so that different currencies are reported the same every time
            $query->groupBy($currency)->orderBy($currency);
        }

        // the columns are of the model and wrapped by the grammar, so the expression is not a literal string only
        /** @phpstan-ignore argument.type */
        $rows = $query->selectRaw(implode(', ', $selects))->get()->all();

        // the keys in lower case, as some drivers return them in upper case (as in Builder::aggregate())
        /** @var list<array<string, mixed>> */
        return array_values(array_map(static fn (object $row): array => array_change_key_case((array) $row), $rows));
    }

    /**
     * The aggregate of each group or of the combined queries would not be a single amount, an aggregate in SQL would
     * apply distinct, the limit and the offset to its single row instead of the amounts (e.g. "select distinct sum(…)"),
     * so such a query would give a different amount silently.
     *
     * @param 'sum'|'min'|'max'|'avg' $function
     *
     * @throws UnsupportedQueryException
     */
    private static function assertAggregable(QueryBuilder $base, string $function): void
    {
        if ($base->groups || $base->havings || $base->unions || $base->distinct !== false || $base->limit !== null || $base->offset !== null) {
            throw UnsupportedQueryException::becauseQueryIsNotAggregable($function . 'Money');
        }
    }

    /**
     * Money read by the money cast of the column from the aggregate (and the currency) of a row, null when the cast
     * reads no money.
     *
     * @param array<string, mixed> $row
     */
    private static function castMoney(Model $model, string $column, ?string $currencyColumn, array $row): ?Contracts\Money
    {
        $attributes = [$column => $row['aggregate']] + ($currencyColumn === null ? [] : [$currencyColumn => $row['currency']]);
        $money = $model->newInstance()->setRawAttributes($attributes)->getAttribute($column);

        return $money instanceof Contracts\Money ? $money : null;
    }

    /**
     * The aggregate of two groups, it throws for different currencies as Money::sum(), min() and max() do.
     *
     * @param 'sum'|'min'|'max'|'avg' $function
     */
    private static function merge(string $function, Contracts\Money $money, Contracts\Money $group): Contracts\Money
    {
        return match ($function) {
            'sum', 'avg' => $money->add($group),
            'min' => $money->greaterThan($group) ? $group : $money,
            'max' => $money->lessThan($group) ? $group : $money,
        };
    }
}
