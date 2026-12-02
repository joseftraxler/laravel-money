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
     *
     * @throws InvalidCastException when the currency is empty
     */
    public function withCurrency(string|Currencyable $currency): CastsAttributes
    {
        // the cast reads an empty currency as no currency, which makes sense only for a currency column,
        // the currency is checked at runtime too, as the type is only in PHPDoc
        /** @phpstan-ignore identical.alwaysFalse */
        if ($currency === '') {
            throw InvalidCastException::becauseCurrencyIsEmpty();
        }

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
        // the string notation reads an empty currency argument as the default currency,
        // the column is checked at runtime too, as the type is only in PHPDoc
        /** @phpstan-ignore identical.alwaysFalse */
        if ($column === '') {
            throw InvalidCastException::becauseCurrencyColumnIsEmpty();
        }

        return $this->cast(currency: null, currencyColumn: $column);
    }

    /**
     * Laravel creates the cast in casts() of every model instance only to convert it to the string notation,
     * so the cast holds only its definition and creates nothing more until it is used.
     *
     * @param non-empty-string|Currencyable|null $currency the fixed currency, null for a currency column
     * @param non-empty-string|null $currencyColumn the model column the currency is read from, null for a fixed currency
     *
     * @return CastsAttributes<Money,Money>&\Stringable
     */
    private function cast(string|Currencyable|null $currency, ?string $currencyColumn): CastsAttributes
    {
        $cast = new class (
            $this->getMoney,
            $this->setMoney,
            $this->normalizeValue,
            $this->storage,
            $currency,
            $currencyColumn,
        ) implements CastsAttributes, \Stringable {
            /**
             * @param \Closure(mixed $value, Currencyable $currency): Money $getMoney
             * @param \Closure(Money $money): mixed $setMoney
             * @param \Closure(int|float|string $value): (int|float|string) $normalizeValue
             * @param null|'decimal'|'cents' $storage
             * @param non-empty-string|Currencyable|null $currency
             * @param non-empty-string|null $currencyColumn
             */
            public function __construct(
                private readonly \Closure $getMoney,
                private readonly \Closure $setMoney,
                private readonly \Closure $normalizeValue,
                private readonly ?string $storage,
                private readonly string|Currencyable|null $currency,
                private readonly ?string $currencyColumn,
            ) {
            }

            /**
             * The string notation, to which Laravel converts the cast in casts() of a model.
             * Money::castUsing() resolves it to the same cast built by AsMoney, which creates Money.
             */
            public function __toString(): string
            {
                if ($this->storage === null) {
                    throw InvalidCastException::becauseCastHasNoStringNotation();
                }

                return \JosefTraxler\LaravelMoney\Money::class . ':' . $this->currencyArgument() . ',' . $this->storage;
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

                if ($this->currencyColumn === null) {
                    /** @var non-empty-string|Currencyable $currency without a currency column */
                    $currency = $this->currency;
                    Assert::that($value)->hasCurrency($currency);
                    return [$key => ($this->setMoney)($value)];
                }

                return [
                    $key => ($this->setMoney)($value),
                    $this->currencyColumn => $value->getCurrency()->getCode(),
                ];
            }

            private function getCurrency(Model $model): ?Currencyable
            {
                $currency = $this->currencyColumn === null ? $this->currency : $model->getAttribute($this->currencyColumn);

                if ($currency === null || $currency === '') {
                    return null;
                }

                if (is_string($currency)) {
                    $currency = \JosefTraxler\LaravelMoney\Currency::of($currency);
                }

                return Assert::thatCastCurrency($currency)->isCurrencyable()->value();
            }

            private function currencyArgument(): string
            {
                if ($this->currencyColumn !== null) {
                    // castUsing() reads a three-letter uppercase argument as a currency code, a comma separates the arguments
                    if (preg_match('@^[A-Z]{3}\z@', $this->currencyColumn) === 1 || str_contains($this->currencyColumn, ',')) {
                        throw InvalidCastException::becauseCurrencyColumnIsNotWritableAsString($this->currencyColumn);
                    }

                    return $this->currencyColumn;
                }

                /** @var non-empty-string|Currencyable $currency without a currency column */
                $currency = $this->currency;
                $code = strtoupper($currency instanceof Currencyable ? $currency->getCode() : $currency);

                // castUsing() reads another argument as a currency column
                if (preg_match('@^[A-Z]{3}\z@', $code) !== 1) {
                    throw InvalidCastException::becauseCurrencyIsNotWritableAsString($code);
                }

                return $code;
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
