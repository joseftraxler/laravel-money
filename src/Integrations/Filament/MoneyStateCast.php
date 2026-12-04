<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use Filament\Schemas\Components\StateCasts\Contracts\StateCast;
use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\Rules\ValidatedInput;

/**
 * The state cast of MoneyInput. Money (also serialized by jsonSerialize()) and a number set to the state (e.g. when the form is filled, by a default
 * or $set()) are shown as the amount for the locale of the application without the currency
 * (toHumanReadableAmount(), e.g. "1 234,56" in cs). A string is always an input in the format of the locale,
 * which Filament may also set again (e.g. the preserved state when another record is created), so it is kept
 * as it is. The state is read as money in the currency of the field for $get() and the saving: an input
 * by Money::fromHumanReadable() in the locale, a number as by Money::fromDecimal(). A state that is not an amount
 * in the currency (e.g. an invalid input, which the validation reports) is returned as it is.
 *
 * @internal created by MoneyInput
 */
final readonly class MoneyStateCast implements StateCast
{
    public function __construct(
        private MoneyInput $input,
    ) {
    }

    public function get(mixed $state): mixed
    {
        return $this->moneyOf($state) ?? $state;
    }

    /**
     * @throws MoneyMismatchCurrencyException when money in another currency than the field is set, which would
     *                                        be saved in the currency of the field
     */
    public function set(mixed $state): mixed
    {
        $state = self::moneyOfJson($state);
        if ($state instanceof Contracts\Money) {
            $currency = $this->input->getCurrency();
            if ($currency !== null) {
                Assert::that($state)->hasCurrency($currency);
            }
            return $state->toHumanReadableAmount();
        }

        // a number as by the rule MoneyAmount, a float with 15 significant digits; a string is kept as it is
        $decimal = is_string($state) ? null : ValidatedInput::amountOf($state);
        $currency = $decimal === null ? null : $this->input->getCurrency();
        if ($decimal === null || $currency === null) {
            return $state;
        }
        // a number with more decimal places than the currency is written with all of them and the decimal separator
        // of the locale, so that the validation reports them instead of reading another amount (e.g. "19.999"
        // is 19999 in de)
        if (Calculator::hasDigitsBeyond($decimal, $currency->getPrecision())) {
            return str_replace('.', self::decimalSeparator(), $decimal);
        }

        return Money::fromDecimal($decimal, $currency)->toHumanReadableAmount();
    }

    /**
     * The state as money, null when it is not an amount in the currency of the field (or there is no currency).
     * A number is read as by the rule MoneyAmount, a float with 15 significant digits that must not have more
     * decimal places than the currency.
     */
    private function moneyOf(mixed $state): ?Contracts\Money
    {
        if ($state instanceof Contracts\Money) {
            return $state;
        }
        $currency = $this->input->getCurrency();
        $amount = is_string($state) ? $state : ValidatedInput::amountOf($state);
        if ($currency === null || $amount === null) {
            return null;
        }

        try {
            return is_string($state) ? Money::fromHumanReadable($amount, $currency) : Money::fromDecimal($amount, $currency);
        } catch (InvalidNumberException) {
            return null;
        }
    }

    /**
     * Money serialized by jsonSerialize() (e.g. in an item of a repeater stored in an attribute cast to an array),
     * which is read back to money by fromJson(), any other state as it is. An invalid one is kept as it is too
     * to be reported by the validation instead of failing to open the record.
     */
    private static function moneyOfJson(mixed $state): mixed
    {
        if (! is_array($state) || count($state) !== 2
            || ! array_key_exists('decimal', $state) || ! array_key_exists('currency', $state)) {
            return $state;
        }

        try {
            return Money::fromJson(json_encode($state, flags: JSON_THROW_ON_ERROR));
        } catch (InvalidJsonException|InvalidNumberException|InvalidCurrencyException) {
            return $state;
        }
    }

    private static function decimalSeparator(): string
    {
        return (string) new \NumberFormatter(App::getLocale(), \NumberFormatter::DECIMAL)
            ->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
    }
}
