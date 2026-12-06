<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use Filament\Schemas\Components\StateCasts\Contracts\StateCast;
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
 * or $set()) are shown as the amount written by the field (MoneyInput::getInputOfMoney(), by default the amount
 * for the locale of the field without the currency, e.g. "1 234,56" in cs). A string is always an input in the format
 * of the field, which Filament may also set again (e.g. the preserved state when another record is created), so it
 * is kept as it is. The state is read as money in the currency of the field for $get() and the saving: an input
 * by the parser of the field (MoneyInput::getDecimalOfInput()) as by Money::fromDecimal(), a number
 * as by Money::fromDecimal(). A state that is not an amount in the currency (e.g. an invalid input, which
 * the validation reports) is returned as it is.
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
            return $this->input->getInputOfMoney($state);
        }

        // a number as by the rule MoneyAmount, a float with 15 significant digits; a string is kept as it is
        $decimal = is_string($state) ? null : ValidatedInput::amountOf($state);
        $currency = $decimal === null ? null : $this->input->getCurrency();
        if ($decimal === null || $currency === null) {
            return $state;
        }
        // a number with more decimal places than the currency is written with all of them, so that the validation
        // reports them instead of reading another amount (e.g. "19.999" is 19999 in de)
        if (Calculator::hasDigitsBeyond($decimal, $currency->getPrecision())) {
            return $this->inputWithDigitsBeyondPrecision($decimal, $currency);
        }

        return $this->input->getInputOfMoney(Money::fromDecimal($decimal, $currency));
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

        // the decimal of the parser of the field is checked by the precision of the currency, so that an input
        // with non-zero digits beyond it is kept for the validation
        $decimal = is_string($state) ? $this->input->getDecimalOfInput($amount, $currency) : $amount;

        return $decimal === null ? null : Money::tryFromDecimal($decimal, $currency);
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

    /**
     * The decimal with more decimal places than the currency written as an input that the parser of the field reads
     * back as the same decimal: with the decimal separator of the locale of the field, or with a decimal point
     * (e.g. for a custom parser reading a comma as a grouping separator). When the parser reads neither of them so,
     * the first one that it does not read as an amount in the currency, so that the validation reports it instead
     * of saving another amount, otherwise the one with the decimal separator of the locale.
     *
     * @param numeric-string $decimal
     */
    private function inputWithDigitsBeyondPrecision(string $decimal, Contracts\Currency $currency): string
    {
        $inputs = array_unique([str_replace('.', $this->decimalSeparator(), $decimal), $decimal]);
        $invalid = null;
        foreach ($inputs as $input) {
            $parsed = $this->input->getDecimalOfInput($input, $currency);
            if ($parsed === null || ! Calculator::isDecimalNotation($parsed)) {
                $invalid ??= $input;
            } elseif (Calculator::compareDecimals($parsed, $decimal) === 0) {
                return $input;
            } elseif (Calculator::hasDigitsBeyond($parsed, $currency->getPrecision())) {
                $invalid ??= $input;
            }
        }

        return $invalid ?? $inputs[0];
    }

    private function decimalSeparator(): string
    {
        return (string) new \NumberFormatter($this->input->getLocale(), \NumberFormatter::DECIMAL)
            ->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
    }
}
