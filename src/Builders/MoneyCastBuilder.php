<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Builders;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

class MoneyCastBuilder
{
    /**
     * @param \Closure(mixed $value, Currencyable $currency): Money $getMoney
     * @param \Closure(Money $money): mixed $setMoney
     * @param \Closure(int|float|string $value): (int|float|string) $normalizeValue checks a numeric value being set
     *                                                                         and normalizes it independently of the currency
     */
    public function __construct(
        private readonly \Closure $getMoney,
        private readonly \Closure $setMoney,
        private readonly \Closure $normalizeValue,
    ) {
    }

    /**
     * @param non-empty-string|Currencyable $currency
     * @return CastsAttributes<Money, Money>
     */
    public function withCurrency(string|Currencyable $currency): CastsAttributes
    {
        return $this->cast(
            getCurrency: fn (Model $model) => $currency,
            isCurrencyFromColumn: false,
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
            isCurrencyFromColumn: true,
            setCurrency: fn (Money $money): array => [
                $column => $money->getCurrency()->getCode(),
            ],
        );
    }

    /**
     * @param \Closure(Model $model): mixed $getCurrency
     * @param bool $isCurrencyFromColumn whether the currency is read from a model column, so it may change together with the amount
     * @param \Closure(Money $money): array<string, mixed> $setCurrency
     *
     * @return CastsAttributes<Money,Money>
     */
    private function cast(\Closure $getCurrency, bool $isCurrencyFromColumn, \Closure $setCurrency): CastsAttributes
    {
        return new class (
            $this->getMoney,
            $this->setMoney,
            $this->normalizeValue,
            $getCurrency,
            $isCurrencyFromColumn,
            $setCurrency,
        ) implements CastsAttributes {
            /**
             * @param \Closure(mixed $value, Currencyable $currency): Money $getMoney
             * @param \Closure(Money $money): mixed $setMoney
             * @param \Closure(int|float|string $value): (int|float|string) $normalizeValue
             * @param \Closure(Model $model): mixed $getCurrency
             * @param \Closure(Money $money): array<string, mixed> $setCurrency
             */
            public function __construct(
                private readonly \Closure $getMoney,
                private readonly \Closure $setMoney,
                private readonly \Closure $normalizeValue,
                private readonly \Closure $getCurrency,
                private readonly bool $isCurrencyFromColumn,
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
                    $normalized = ($this->normalizeValue)(Assert::thatCastValue($value)->isNumber()->value());

                    // the currency column may be changed after the amount (e.g. in the same fill()),
                    // so the amount is normalized by its precision only on reading, a float is stored
                    // with 15 significant digits like a numeric-string, independently of the ini setting precision
                    $currency = $this->isCurrencyFromColumn ? null : $this->getCurrency($model);
                    if ($currency === null) {
                        return is_float($normalized) ? FloatConverter::toDecimal($normalized) : $normalized;
                    }

                    // normalized the same way as on reading, so the stored value can always be read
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
    }
}
