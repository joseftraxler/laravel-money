<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\MoneyCastDefinition;

/**
 * The money cast built by MoneyCastBuilder with a fixed currency or a currency column. Laravel creates the cast
 * in casts() of every model instance only to convert it to the string notation, so the cast holds only its definition
 * and creates nothing more until it is used.
 *
 * @implements CastsAttributes<Contracts\Money, Contracts\Money>
 *
 * @internal created by MoneyCastBuilder
 */
final class MoneyCast implements CastsAttributes, \Stringable
{
    /**
     * @param \Closure(mixed $value, Contracts\Currencyable $currency): Contracts\Money $getMoney
     * @param \Closure(Contracts\Money $money): mixed $setMoney
     * @param \Closure(int|float|string $value): (int|float|string) $normalizeValue
     * @param null|'decimal'|'cents' $storage
     * @param non-empty-string|Contracts\Currencyable|null $currency the fixed currency, null for a currency column
     * @param non-empty-string|null $currencyColumn the model column with the currency, null for a fixed currency
     */
    public function __construct(
        private readonly \Closure $getMoney,
        private readonly \Closure $setMoney,
        private readonly \Closure $normalizeValue,
        private readonly ?string $storage,
        private readonly string|Contracts\Currencyable|null $currency,
        private readonly ?string $currencyColumn,
    ) {
    }

    /**
     * The string notation, to which Laravel converts the cast in casts() of a model.
     * Money::castUsing() resolves it to the same cast built by AsMoney, which creates Money.
     */
    public function __toString(): string
    {
        $storage = Assert::thatCastStorage($this->storage)->isGiven()->value();

        return Money::class . ':' . $this->currencyArgument() . ',' . $storage;
    }

    /**
     * The fixed currency or the currency column of the cast.
     *
     * @internal read by MoneyCastDefinition
     */
    public function definition(): MoneyCastDefinition
    {
        return new MoneyCastDefinition($this->currency, $this->currencyColumn);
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

    /**
     * @param mixed $value money, or a number for a fixed currency
     */
    public function set($model, string $key, $value, array $attributes)
    {
        if ($value === null) {
            return null;
        }

        if (! $value instanceof Contracts\Money) {
            // an amount without its currency is ambiguous (the precision and the meaning of cents depend
            // on it), money sets the amount and the currency column together
            if ($this->currencyColumn !== null) {
                throw InvalidNumberException::becauseCastValueWithCurrencyColumnIsNotMoney(
                    $key,
                    $this->currencyColumn,
                    $value,
                );
            }

            $normalized = ($this->normalizeValue)(Assert::thatCastValue($value)->isNumber()->value());

            // normalized the same way as on reading, so the stored value can always be read
            /** @var Contracts\Currencyable $currency a fixed currency is never empty */
            $currency = $this->getCurrency($model);
            return ($this->setMoney)(($this->getMoney)($normalized, $currency));
        }

        if ($this->currencyColumn === null) {
            /** @var non-empty-string|Contracts\Currencyable $currency without a currency column */
            $currency = $this->currency;
            Assert::that($value)->hasCurrency($currency);
            return [$key => ($this->setMoney)($value)];
        }

        return [
            $key => ($this->setMoney)($value),
            $this->currencyColumn => $value->getCurrency()->getCode(),
        ];
    }

    private function getCurrency(Model $model): ?Contracts\Currencyable
    {
        $currency = $this->currencyColumn === null ? $this->currency : $model->getAttribute($this->currencyColumn);

        if ($currency === null || $currency === '') {
            return null;
        }

        if (is_string($currency)) {
            $currency = Currency::of($currency);
        }

        return Assert::thatCastCurrency($currency)->isCurrencyable()->value();
    }

    private function currencyArgument(): string
    {
        if ($this->currencyColumn !== null) {
            return Assert::thatCastCurrencyColumn($this->currencyColumn)->isWritableAsString()->value();
        }

        /** @var non-empty-string|Contracts\Currencyable $currency without a currency column */
        $currency = $this->currency;
        $code = strtoupper($currency instanceof Contracts\Currencyable ? $currency->getCode() : $currency);

        return Assert::thatCastCurrencyCode($code)->isWritableAsString()->value();
    }
}
