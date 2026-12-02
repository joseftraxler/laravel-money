<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Formatters;

use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Contracts\Money;
use NumberFormatter;

class MoneyFormatter implements \JosefTraxler\LaravelMoney\Contracts\MoneyFormatter
{
    public function humanReadableAmount(Money $money, ?string $locale = null): string
    {
        $formatter = self::decimalFormatter(
            $locale,
            $money->getCurrency(),
        );

        return self::formatExactly(
            $money->getDecimal(),
            static fn (float $number): string|false => $formatter->format($number),
        ) ?: $money->getDecimal();
    }

    public function humanReadableCurrency(Currencyable|Money $currencyOrMoney, ?string $locale = null): string
    {
        /** @var array<string, string> $cache */
        static $cache = [];

        $locale ??= App::getLocale();

        $currency = $currencyOrMoney instanceof Money
            ? $currencyOrMoney->getCurrency()
            : \JosefTraxler\LaravelMoney\Currency::of($currencyOrMoney);

        return $cache[$locale . '-' . $currency->getCode()] ??= self::currencyFormatter(
            $locale,
            $currency,
        )->getSymbol(NumberFormatter::CURRENCY_SYMBOL) ?: $currency->getCode();
    }

    public function humanReadable(Money $money, ?string $locale = null): string
    {
        $formatter = self::currencyFormatter(
            $locale,
            $money->getCurrency(),
        );

        return self::formatExactly(
            $money->getDecimal(),
            static fn (float $number): string|false => $formatter->formatCurrency($number, $money->getCurrency()->getCode()),
        ) ?: $money->getCurrency()->getCode() . "\u{00A0}" . $money->getDecimal();
    }

    /**
     * Formats a decimal in the currency like humanReadable() formats money, but with all its decimal places,
     * at least the precision of the currency, e.g. "€0.001" or "€1,000.00" in en, so that a decimal with more
     * decimal places than the currency (e.g. a bound of the validation rule) is not shown rounded.
     *
     * @param numeric-string $decimal
     *
     * @internal used by the validation rule for its bounds, not a part of the MoneyFormatter contract
     */
    public static function humanReadableDecimal(string $decimal, Currency $currency, ?string $locale = null): string
    {
        // the form formatExactly() formats without a float: without a plus sign and leading zeros,
        // with the decimal places of the formatter, negative zero as zero
        $negative = str_starts_with($decimal, '-');
        [$integer, $fraction] = explode('.', ltrim($decimal, '+-') . '.');
        $fractionDigits = max($currency->getPrecision(), strlen($fraction));
        $integer = ltrim($integer, '0') ?: '0';
        $fraction = str_pad($fraction, $fractionDigits, '0');
        $sign = $negative && trim($integer . $fraction, '0') !== '' ? '-' : '';
        /** @var numeric-string $normalized */
        $normalized = $sign . $integer . ($fractionDigits > 0 ? '.' . $fraction : '');

        $formatter = self::currencyFormatterWithFractionDigits($locale, $currency, $fractionDigits);

        return self::formatExactly(
            $normalized,
            static fn (float $number): string|false => $formatter->formatCurrency($number, $currency->getCode()),
        ) ?: $currency->getCode() . "\u{00A0}" . $normalized;
    }

    /**
     * Formats the decimal without converting it to a float, which keeps only about 15 significant digits
     * (e.g. 12345678901234567.89 would be formatted as 12,345,678,901,234,568.00). The formatter formats a power
     * of ten with the same sign and count of integer digits instead, which a float holds exactly, and its digits
     * are replaced by the digits of the decimal in the script of the locale. The symbols, the grouping, the sign
     * and the currency in the result depend only on the sign and the count of digits, not on their values.
     *
     * @param numeric-string $decimal
     * @param \Closure(float): (string|false) $format
     */
    private static function formatExactly(string $decimal, \Closure $format): string|false
    {
        // another implementation of the money may return a decimal in another form, e.g. "+12.34" or "0012.34",
        // whose digits would not correspond to the digits of the formatted power of ten
        if (preg_match('/\A-?(?:0|[1-9]\d*)(?:\.\d+)?\z/', $decimal) !== 1) {
            return $format((float) $decimal);
        }
        $sign = str_starts_with($decimal, '-') ? '-' : '';
        [$integer, $fraction] = explode('.', ltrim($decimal, '-') . '.');
        $digits = $integer . $fraction;

        $formatted = $format((float) ($sign . '1e' . (strlen($integer) - 1)));
        // e.g. a decimal with another count of decimal places than the precision of the currency
        if ($formatted === false || preg_match_all('/\p{Nd}/u', $formatted) !== strlen($digits)) {
            return $format((float) $decimal);
        }

        $position = 0;
        return preg_replace_callback(
            '/\p{Nd}/u',
            static function (array $digit) use ($digits, &$position): string {
                // digits of a script are consecutive code points starting with its zero
                $zero = (int) \IntlChar::ord($digit[0]) - \IntlChar::charDigitValue($digit[0]);
                return (string) \IntlChar::chr($zero + (int) $digits[$position++]);
            },
            $formatted,
        ) ?? $format((float) $decimal);
    }

    protected static function currencyFormatter(?string $locale, Currency $currency): \NumberFormatter
    {
        /** @var array<\NumberFormatter> $formatters */
        static $formatters = [];
        $locale ??= App::getLocale();
        $precision = $currency->getPrecision();

        return $formatters[$locale . ':' . $currency->getCode() . ':' . $precision] ??= tap(
            new \NumberFormatter($locale, \NumberFormatter::CURRENCY),
            function (\NumberFormatter $formatter) use ($currency, $precision) {
                $formatter->setTextAttribute(
                    \NumberFormatter::CURRENCY_CODE,
                    $currency->getCode(),
                );
                $formatter->setAttribute(
                    \NumberFormatter::FRACTION_DIGITS,
                    $precision,
                );
            }
        );
    }

    /**
     * A currency formatter with the given count of decimal places, which may be more than the precision
     * of the currency.
     */
    private static function currencyFormatterWithFractionDigits(?string $locale, Currency $currency, int $fractionDigits): \NumberFormatter
    {
        /** @var array<\NumberFormatter> $formatters */
        static $formatters = [];
        $locale ??= App::getLocale();

        return $formatters[$locale . ':' . $currency->getCode() . ':' . $fractionDigits] ??= tap(
            new \NumberFormatter($locale, \NumberFormatter::CURRENCY),
            function (\NumberFormatter $formatter) use ($currency, $fractionDigits) {
                $formatter->setTextAttribute(\NumberFormatter::CURRENCY_CODE, $currency->getCode());
                $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $fractionDigits);
            }
        );
    }

    protected static function decimalFormatter(?string $locale, Currency $currency): \NumberFormatter
    {
        /** @var array<\NumberFormatter> $formatters */
        static $formatters = [];
        $locale ??= App::getLocale();
        $precision = $currency->getPrecision();

        return $formatters[$locale . ':' . $precision] ??= tap(
            new \NumberFormatter($locale, \NumberFormatter::DECIMAL),
            fn (\NumberFormatter $formatter) => $formatter->setAttribute(
                \NumberFormatter::FRACTION_DIGITS,
                $precision,
            ),
        );
    }
}
