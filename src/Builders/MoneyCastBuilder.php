<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Builders;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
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
     */
    public function withCurrency(string|Currencyable $currency): CastsAttributes
    {
        return $this->cast(
            getCurrency: fn (Model $model) => $currency,
            currencyColumn: null,
            setCurrency: function (Money $money) use ($currency) {
                Assert::that($money)->hasCurrency($currency);
                return [];
            },
            currencyArgument: function () use ($currency): string {
                $code = strtoupper($currency instanceof Currencyable ? $currency->getCode() : $currency);

                // castUsing() reads another argument as a currency column
                if (preg_match('@^[A-Z]{3}\z@', $code) !== 1) {
                    throw InvalidCastException::becauseCurrencyIsNotWritableAsString($code);
                }

                return $code;
            },
        );
    }

    /**
     * The cast is Stringable, so it can be used in casts() of a model, where it is converted to the string notation
     * with the currency column, e.g. Money::class . ':currency'.
     *
     * @param non-empty-string $column
     * @return CastsAttributes<Money, Money>&\Stringable
     */
    public function withCurrencyColumn(string $column): CastsAttributes
    {
        return $this->cast(
            getCurrency: fn (Model $model) => $model->getAttribute($column),
            currencyColumn: $column,
            setCurrency: fn (Money $money): array => [
                $column => $money->getCurrency()->getCode(),
            ],
            currencyArgument: function () use ($column): string {
                // castUsing() reads a three-letter uppercase argument as a currency code, a comma separates the arguments
                if (preg_match('@^[A-Z]{3}\z@', $column) === 1 || str_contains($column, ',')) {
                    throw InvalidCastException::becauseCurrencyColumnIsNotWritableAsString($column);
                }

                return $column;
            },
        );
    }

    /**
     * @param \Closure(Model $model): mixed $getCurrency
     * @param non-empty-string|null $currencyColumn the model column the currency is read from, null for a fixed currency
     * @param \Closure(Money $money): array<string, mixed> $setCurrency
     * @param \Closure(): string $currencyArgument the currency argument of the string notation
     *
     * @return CastsAttributes<Money,Money>&\Stringable
     */
    private function cast(
        \Closure $getCurrency,
        ?string $currencyColumn,
        \Closure $setCurrency,
        \Closure $currencyArgument,
    ): CastsAttributes {
        $storage = $this->storage;

        $cast = new class (
            $this->getMoney,
            $this->setMoney,
            $this->normalizeValue,
            $getCurrency,
            $currencyColumn,
            $setCurrency,
            // Money::castUsing() resolves the string notation to the same cast built by AsMoney, which creates Money
            function () use ($storage, $currencyArgument): string {
                if ($storage === null) {
                    throw InvalidCastException::becauseCastHasNoStringNotation();
                }

                return \JosefTraxler\LaravelMoney\Money::class . ':' . $currencyArgument() . ',' . $storage;
            },
        ) implements CastsAttributes, \Stringable {
            /**
             * @param \Closure(mixed $value, Currencyable $currency): Money $getMoney
             * @param \Closure(Money $money): mixed $setMoney
             * @param \Closure(int|float|string $value): (int|float|string) $normalizeValue
             * @param \Closure(Model $model): mixed $getCurrency
             * @param non-empty-string|null $currencyColumn
             * @param \Closure(Money $money): array<string, mixed> $setCurrency
             * @param \Closure(): string $toString
             */
            public function __construct(
                private readonly \Closure $getMoney,
                private readonly \Closure $setMoney,
                private readonly \Closure $normalizeValue,
                private readonly \Closure $getCurrency,
                private readonly ?string $currencyColumn,
                private readonly \Closure $setCurrency,
                private readonly \Closure $toString,
            ) {
            }

            /**
             * The string notation, to which Laravel converts the cast in casts() of a model.
             */
            public function __toString(): string
            {
                return ($this->toString)();
            }

            public function get($model, string $key, $value, array $attributes)
            {
                if ($value === null) {
                    return null;
                }

                $currency = $this->getCurrency($model);

                if ($currency === null) {
                    return null;
                }

                return ($this->getMoney)($value, $currency);
            }

            public function set($model, string $key, $value, array $attributes)
            {
                if ($value === null) {
                    return null;
                }

                if (! $value instanceof Money) {
                    // an amount without its currency is ambiguous (the precision and the meaning of cents depend
                    // on it), money sets the amount and the currency column together
                    if ($this->currencyColumn !== null) {
                        throw InvalidNumberException::becauseCastValueWithCurrencyColumnIsNotMoney($key, $this->currencyColumn, $value);
                    }

                    $normalized = ($this->normalizeValue)(Assert::thatCastValue($value)->isNumber()->value());

                    // normalized the same way as on reading, so the stored value can always be read
                    /** @var Currencyable $currency a fixed currency is never empty */
                    $currency = $this->getCurrency($model);
                    return ($this->setMoney)(($this->getMoney)($normalized, $currency));
                }

                return [
                    $key => ($this->setMoney)($value),
                    ...($this->setCurrency)($value),
                ];
            }

            private function getCurrency(Model $model): ?Currencyable
            {
                $currency = ($this->getCurrency)($model);

                if ($currency === null || $currency === '') {
                    return null;
                }

                if (is_string($currency)) {
                    $currency = \JosefTraxler\LaravelMoney\Currency::of($currency);
                }

                return Assert::thatCastCurrency($currency)->isCurrencyable()->value();
            }
        };

        return $this->serializedAsDecimal ? self::withDecimalSerialization($cast) : $cast;
    }

    /**
     * Laravel serializes by a cast that has the method serialize(), so only a cast with the option has it
     * and the default one serializes the Money object as before.
     *
     * @param CastsAttributes<Money,mixed>&\Stringable $cast the cast accepts also a number for a fixed currency
     *
     * @return CastsAttributes<Money,Money>&\Stringable
     */
    private static function withDecimalSerialization(CastsAttributes&\Stringable $cast): CastsAttributes
    {
        return new class ($cast) implements CastsAttributes, SerializesCastableAttributes, \Stringable {
            /**
             * @param CastsAttributes<Money,mixed>&\Stringable $cast
             */
            public function __construct(
                private readonly CastsAttributes&\Stringable $cast,
            ) {
            }

            public function __toString(): string
            {
                return $this->cast . ',serialize';
            }

            public function get($model, string $key, $value, array $attributes)
            {
                return $this->cast->get($model, $key, $value, $attributes);
            }

            public function set($model, string $key, $value, array $attributes)
            {
                return $this->cast->set($model, $key, $value, $attributes);
            }

            public function serialize($model, string $key, $value, array $attributes)
            {
                // with a currency column only the amount, the currency is in its own attribute
                return $value instanceof Money ? $value->getDecimal() : $value;
            }
        };
    }
}
