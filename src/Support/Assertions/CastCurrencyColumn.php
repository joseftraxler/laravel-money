<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Iso4217;

/**
 * Assertions on the column of a model the currency of a money cast is read from, created
 * by Assert::thatCastCurrencyColumn(). Methods is… check the column and return the assertion, value() returns
 * the column as given.
 *
 * @template-covariant T of string
 *
 * @internal
 */
final class CastCurrencyColumn
{
    /**
     * @param T $column
     */
    public function __construct(
        private readonly string $column,
    ) {
    }

    /**
     * Not an empty string, which the string notation reads as the default currency.
     *
     * @return self<T>
     *
     * @throws InvalidCastException when the column is an empty string
     */
    public function isNonEmpty(): self
    {
        if ($this->column === '') {
            throw InvalidCastException::becauseCurrencyColumnIsEmpty();
        }
        return $this;
    }

    /**
     * Neither a three-letter uppercase code, which castUsing() reads as a currency code, nor a column with a comma,
     * which separates the arguments of the string notation for casts() of a model.
     *
     * @return self<T>
     *
     * @throws InvalidCastException when the column is a three-letter uppercase code or contains a comma
     */
    public function isWritableAsString(): self
    {
        if (Iso4217::isCode($this->column) || str_contains($this->column, ',')) {
            throw InvalidCastException::becauseCurrencyColumnIsNotWritableAsString($this->column);
        }
        return $this;
    }

    /**
     * @return T
     */
    public function value(): string
    {
        return $this->column;
    }
}
