<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Rules;

use Closure;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\FieldReference;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

/**
 * One comparison of the rule MoneyAmount of the amount with its bound, e.g. ->lte(MoneyAmount::field('price')).
 * The bound is a number, money, another field of the validated data or a callback; the bound of a field
 * or a callback is resolved by each check.
 *
 * @phpstan-import-type TBound from MoneyAmount
 * @phpstan-import-type TBoundCallback from MoneyAmount
 * @phpstan-import-type TComparison from MoneyAmount
 * @phpstan-import-type TReplace from MoneyAmount
 *
 * @internal
 */
final readonly class AmountComparison
{
    /**
     * @param TComparison $comparison
     * @param numeric-string|Contracts\Money|FieldReference|TBoundCallback $bound
     */
    private function __construct(
        private string $comparison,
        private string|Contracts\Money|FieldReference|Closure $bound,
    ) {
    }

    /**
     * @param TComparison $comparison
     * @param TBound|FieldReference|TBoundCallback $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public static function of(string $comparison, int|float|string|Contracts\Money|FieldReference|Closure $bound): self
    {
        return new self($comparison, match (true) {
            $bound instanceof Closure, $bound instanceof FieldReference, $bound instanceof Contracts\Money => $bound,
            is_int($bound) => (string) $bound,
            is_float($bound) => FloatConverter::toDecimal($bound),
            default => Assert::thatAmount($bound)->isInDecimalNotation()->value(),
        });
    }

    /**
     * The failure of the comparison of the money with its bound, null when it holds or the bound is empty.
     * The key of the translation is without the prefix "money::validation.", the placeholders are the given ones
     * with :value, :decimal and :other of the comparison. The value of another field is read in the locale
     * of the rule when it has one.
     *
     * @param array<array-key, mixed> $data
     * @param TReplace $replace
     * @return array{key: string, replace: TReplace}|null
     */
    public function failure(
        Money $money,
        string $attribute,
        array $data,
        ?ValidatorContract $validator,
        array $replace,
        ?LocalizedInput $input = null,
    ): ?array {
        $bound = $this->bound;
        $other = '';
        if ($bound instanceof FieldReference) {
            $field = ValidatedInput::fieldWithKeysOf($bound->field, $attribute);
            $other = $validator instanceof Validator ? $validator->getDisplayableAttribute($field) : $field;
            $bound = self::fieldBound($data, $field, $money->getCurrency(), $input);
            if ($bound === false) {
                return ['key' => 'comparison_invalid', 'replace' => [...$replace, 'other' => $other]];
            }
        } elseif ($bound instanceof Closure) {
            $bound = self::callbackBound($bound, $money, $data);
            if ($bound === false) {
                return ['key' => 'bound_invalid', 'replace' => $replace];
            }
        }
        // an empty field or callback leaves the comparison to the required rule of the bound
        if ($bound === null) {
            return null;
        }

        $decimal = self::boundOf($bound, $money);
        // money in another currency is a bound for another currency than the one of the input
        if ($decimal === null) {
            return ['key' => 'currency', 'replace' => $replace];
        }
        if ($this->holds(Calculator::compareDecimals($money->getDecimal(), $decimal))) {
            return null;
        }

        return ['key' => $this->comparison, 'replace' => [
            ...$replace,
            'value' => self::humanReadable($decimal, $money->getCurrency()),
            'decimal' => $decimal,
            'other' => $other,
        ]];
    }

    /**
     * The value of another field as a bound, input in the currency of the amount with the same rules; a missing field
     * (e.g. a typo in its name) fails instead of turning the comparison off.
     *
     * @param array<array-key, mixed> $data
     * @return numeric-string|false|null
     */
    private static function fieldBound(array $data, string $field, Contracts\Currency $currency, ?LocalizedInput $input): string|false|null
    {
        return Arr::has($data, $field) ? self::otherAmount(Arr::get($data, $field), $field, $currency, $input) : false;
    }

    /**
     * The bound returned by a callback, which may come from the input, e.g. from the state of another field
     * in Filament; null for an empty bound and false for a bound that is neither money nor an amount.
     *
     * @param TBoundCallback $callback
     * @param array<array-key, mixed> $data
     * @return numeric-string|Contracts\Money|false|null
     */
    private static function callbackBound(Closure $callback, Money $money, array $data): string|Contracts\Money|false|null
    {
        $result = $callback($money, $data);
        return match (true) {
            $result === null, $result === '' => null,
            $result instanceof Contracts\Money => $result,
            default => ValidatedInput::amountOf($result) ?? false,
        };
    }

    /**
     * The amount of another field, null for an empty field and false for a value that is neither an amount
     * in the precision of the currency nor money in the currency. With a locale, a string is read in it.
     *
     * @return numeric-string|false|null
     */
    private static function otherAmount(mixed $value, string $field, Contracts\Currency $currency, ?LocalizedInput $input): string|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof Contracts\Money) {
            return $value->getCurrency()->equals($currency) ? $value->getDecimal() : false;
        }
        $amount = $input === null ? ValidatedInput::amountOf($value) : $input->amountOf($value, $field, $currency);
        return $amount === null || Calculator::hasDigitsBeyond($amount, $currency->getPrecision()) ? false : $amount;
    }

    /**
     * The bound as a decimal number, null for money in another currency than the amount.
     *
     * @param numeric-string|Contracts\Money $bound
     * @return numeric-string|null
     */
    private static function boundOf(string|Contracts\Money $bound, Money $money): ?string
    {
        if ($bound instanceof Contracts\Money) {
            return $bound->getCurrency()->equals($money->getCurrency()) ? $bound->getDecimal() : null;
        }
        /** @var numeric-string without the plus sign, e.g. "0" for "+0" in the message */
        return ltrim($bound, '+');
    }

    /**
     * The bound formatted as money in the locale of the application, as Money is printed in Blade. A bound with more
     * decimal places than the currency is formatted with all of them (e.g. "€0.001"), so it is not shown rounded.
     *
     * @param numeric-string $bound
     */
    private static function humanReadable(string $bound, Contracts\Currency $currency): string
    {
        return Calculator::hasDigitsBeyond($bound, $currency->getPrecision())
            ? MoneyFormatter::humanReadableDecimal($bound, $currency)
            : Money::fromDecimal($bound, $currency)->toHumanReadable();
    }

    /**
     * @param -1|0|1 $result the comparison of the amount with the bound
     */
    private function holds(int $result): bool
    {
        return match ($this->comparison) {
            'gt' => $result > 0,
            'gte', 'min' => $result >= 0,
            'lt' => $result < 0,
            'lte', 'max' => $result <= 0,
        };
    }
}
