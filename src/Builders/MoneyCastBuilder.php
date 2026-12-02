<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Builders;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Contracts\Money;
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
     */
    public function __construct(
        private readonly \Closure $getMoney,
        private readonly \Closure $setMoney,
        private readonly \Closure $normalizeValue,
        private readonly bool $serializedAsDecimal = false,
    ) {
    }

    /**
     * The cast serializes the money to its decimal (e.g. "19.99") in toArray(), attributesToArray() and JSON
     * instead of the Money object, the attribute itself stays Money.
     */
    public function serializedAsDecimal(): self
    {
        return new self($this->getMoney, $this->setMoney, $this->normalizeValue, serializedAsDecimal: true);
    }

    /**
     * @param non-empty-string|Currencyable $currency
     * @return CastsAttributes<Money, Money>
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
        );
    }

    /**
     * @param non-empty-string $column
     * @return CastsAttributes<Money, Money>
     */
    public function withCurrencyColumn(string $column): CastsAttributes
    {
        return $this->cast(
            getCurrency: fn (Model $model) => $model->getAttribute($column),
            currencyColumn: $column,
            setCurrency: fn (Money $money): array => [
                $column => $money->getCurrency()->getCode(),
            ],
        );
    }

    /**
     * @param \Closure(Model $model): mixed $getCurrency
     * @param non-empty-string|null $currencyColumn the model column the currency is read from, null for a fixed currency
     * @param \Closure(Money $money): array<string, mixed> $setCurrency
     *
     * @return CastsAttributes<Money,Money>
     */
    private function cast(\Closure $getCurrency, ?string $currencyColumn, \Closure $setCurrency): CastsAttributes
    {
        $cast = new class (
            $this->getMoney,
            $this->setMoney,
            $this->normalizeValue,
            $getCurrency,
            $currencyColumn,
            $setCurrency,
        ) implements CastsAttributes {
            /**
             * @param \Closure(mixed $value, Currencyable $currency): Money $getMoney
             * @param \Closure(Money $money): mixed $setMoney
             * @param \Closure(int|float|string $value): (int|float|string) $normalizeValue
             * @param \Closure(Model $model): mixed $getCurrency
             * @param non-empty-string|null $currencyColumn
             * @param \Closure(Money $money): array<string, mixed> $setCurrency
             */
            public function __construct(
                private readonly \Closure $getMoney,
                private readonly \Closure $setMoney,
                private readonly \Closure $normalizeValue,
                private readonly \Closure $getCurrency,
                private readonly ?string $currencyColumn,
                private readonly \Closure $setCurrency,
            ) {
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
     * @param CastsAttributes<Money,mixed> $cast the cast accepts also a number for a fixed currency
     *
     * @return CastsAttributes<Money,Money>
     */
    private static function withDecimalSerialization(CastsAttributes $cast): CastsAttributes
    {
        return new class ($cast) implements CastsAttributes, SerializesCastableAttributes {
            /**
             * @param CastsAttributes<Money,mixed> $cast
             */
            public function __construct(
                private readonly CastsAttributes $cast,
            ) {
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
