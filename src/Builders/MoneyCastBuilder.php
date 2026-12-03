<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Builders;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use JosefTraxler\LaravelMoney\Casts\DecimalSerializedMoneyCast;
use JosefTraxler\LaravelMoney\Casts\MoneyCast;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Support\Assert;

class MoneyCastBuilder
{
    /**
     * @param \Closure(mixed $value, Currencyable $currency): Money $getMoney
     * @param \Closure(Money $money): mixed $setMoney
     * @param \Closure(int|float|string $value): (int|float|string) $normalizeValue checks a numeric value being set
     *                                                                         and normalizes it independently of the currency
     * @param bool $serializedAsDecimal whether the cast serializes the money to its decimal in toArray() and JSON
     * @param null|'decimal'|'cents' $storage internal, set only by AsMoney: the storage of the string notation
     *                                       the cast is converted to in casts() of a model (e.g. Money::class . ':EUR,cents'),
     *                                       which castUsing() resolves to the closures of AsMoney, so a builder with
     *                                       its own closures must not set it and can be used only in castUsing()
     *                                       of a Castable; create the builder by AsMoney::inDecimal() or
     *                                       AsMoney::inCents() instead of calling the constructor
     */
    public function __construct(
        private readonly \Closure $getMoney,
        private readonly \Closure $setMoney,
        private readonly \Closure $normalizeValue,
        private readonly bool $serializedAsDecimal = false,
        private readonly ?string $storage = null,
    ) {
    }

    /**
     * The cast serializes the money to its decimal (e.g. "19.99") in toArray(), attributesToArray() and JSON
     * instead of the Money object, the attribute itself stays Money.
     */
    public function serializedAsDecimal(): self
    {
        return new self($this->getMoney, $this->setMoney, $this->normalizeValue, serializedAsDecimal: true, storage: $this->storage);
    }

    /**
     * The cast is Stringable, so it can be used in casts() of a model, where it is converted to the string notation
     * with the currency code, e.g. Money::class . ':EUR'.
     *
     * @param non-empty-string|Currencyable $currency
     * @return CastsAttributes<Money, Money>&\Stringable
     *
     * @throws InvalidCastException when the currency is empty
     */
    public function withCurrency(string|Currencyable $currency): CastsAttributes
    {
        // the currency is checked at runtime too, as the type is only in PHPDoc
        Assert::thatCastCurrency($currency)->isNonEmpty();

        return $this->cast($currency, currencyColumn: null);
    }

    /**
     * The cast is Stringable, so it can be used in casts() of a model, where it is converted to the string notation
     * with the currency column, e.g. Money::class . ':currency'.
     *
     * @param non-empty-string $column
     * @return CastsAttributes<Money, Money>&\Stringable
     *
     * @throws InvalidCastException when the column is empty
     */
    public function withCurrencyColumn(string $column): CastsAttributes
    {
        // the column is checked at runtime too, as the type is only in PHPDoc
        Assert::thatCastCurrencyColumn($column)->isNonEmpty();

        return $this->cast(currency: null, currencyColumn: $column);
    }

    /**
     * @param non-empty-string|Currencyable|null $currency the fixed currency, null for a currency column
     * @param non-empty-string|null $currencyColumn the model column the currency is read from, null for a fixed currency
     *
     * @return CastsAttributes<Money,Money>&\Stringable
     */
    private function cast(string|Currencyable|null $currency, ?string $currencyColumn): CastsAttributes
    {
        $cast = new MoneyCast(
            $this->getMoney,
            $this->setMoney,
            $this->normalizeValue,
            $this->storage,
            $currency,
            $currencyColumn,
        );

        return $this->serializedAsDecimal ? new DecimalSerializedMoneyCast($cast) : $cast;
    }
}
