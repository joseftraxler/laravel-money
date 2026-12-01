<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Facades\MoneyFormatter;

/**
 * Parses a localized amount (e.g. "1 234,56 Kč" in cs_CZ or "-€1,234.56" in en_US) to a numeric-string
 * without converting it through a float. The separators, the sizes of digit groups and the minus sign are taken
 * from the locale, an optional currency code or symbol must belong to the currency.
 *
 * @internal
 */
final class AmountParser
{
    private const string SPACES = '\s\x{00A0}\x{202F}';
    private const string MINUS_SIGNS = '-\x{2212}';
    // directional marks that ICU adds around numbers in right-to-left locales
    private const string BIDI_MARKS = '/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /**
     * @return numeric-string
     *
     * @throws InvalidNumberException when the amount is not in the format of the locale
     *                                or has non-zero digits beyond the currency precision
     */
    public static function parse(string $amount, Currency $currency, string $locale): string
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
        $symbols = static fn (int ...$symbols): array => array_map($formatter->getSymbol(...), $symbols);

        $decimalSeparators = $symbols(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL, \NumberFormatter::MONETARY_SEPARATOR_SYMBOL);
        $groupingSeparators = $symbols(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL, \NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL);
        $groupingSeparators = array_merge($groupingSeparators, ...array_map(self::similarSeparators(...), $groupingSeparators));
        // a dot or a comma typed instead of the decimal separator of the locale (e.g. "12.50" in cs_CZ)
        // when the locale does not use it as a grouping separator
        $alternativeDecimalSeparators = [];
        foreach ($decimalSeparators as $separator) {
            $alternative = match ($separator) {
                ',' => '.',
                '.' => ',',
                default => null,
            };
            if ($alternative !== null && ! in_array($alternative, $groupingSeparators, strict: true)) {
                $alternativeDecimalSeparators[] = $alternative;
            }
        }
        $signs = array_merge(
            $symbols(\NumberFormatter::MINUS_SIGN_SYMBOL, \NumberFormatter::PLUS_SIGN_SYMBOL),
            ['-', '+', "\u{2212}"],
        );
        $currencies = [$currency->getCode(), MoneyFormatter::humanReadableCurrency($currency, $locale)];

        $pattern = sprintf(
            '/^(?<sign1>%1$s)?[%2$s]*(?<currency1>%3$s)?[%2$s]*(?<sign2>%1$s)?(?<integer>\p{Nd}+(?:(?:%4$s)\p{Nd}+)*)(?:(?<separator>%5$s)(?<fraction>\p{Nd}+))?[%2$s]*(?<currency2>%3$s)?$/u',
            self::alternatives(...array_map(self::withoutBidiMarks(...), $signs)),
            self::SPACES,
            self::alternatives(...array_map(self::withoutBidiMarks(...), $currencies)),
            self::alternatives(...$groupingSeparators),
            self::alternatives(...$decimalSeparators, ...$alternativeDecimalSeparators),
        );

        // the checks of the format below are steps of the parser on the results of the pattern and the digit groups
        // of the locale, not properties of a value, so they are not assertions
        $trimmed = preg_replace('/^[' . self::SPACES . ']+|[' . self::SPACES . ']+$/u', '', self::withoutBidiMarks($amount)) ?? '';
        if (
            preg_match($pattern, $trimmed, $matches, PREG_UNMATCHED_AS_NULL) !== 1
            || ($matches['sign1'] !== null && $matches['sign2'] !== null)
            || ($matches['currency1'] !== null && $matches['currency2'] !== null)
        ) {
            throw InvalidNumberException::becauseAmountIsNotInLocaleFormat($amount, $locale);
        }

        $groups = array_map(self::asciiDigits(...), preg_split('/\D+/u', (string) $matches['integer']) ?: []);
        if (! self::hasValidGroups($groups, $formatter)) {
            throw InvalidNumberException::becauseAmountIsNotInLocaleFormat($amount, $locale);
        }

        $fraction = self::asciiDigits($matches['fraction'] ?? '');
        // e.g. "1.000" in cs_CZ, where the dot may be typed to group thousands as well as to separate decimals;
        // "1234.560" is not ambiguous, because the dot cannot group thousands there
        if (
            in_array($matches['separator'], $alternativeDecimalSeparators, strict: true)
            && count($groups) === 1
            && self::hasValidGroups([$groups[0], $fraction], $formatter)
        ) {
            throw InvalidNumberException::becauseAmountIsNotInLocaleFormat($amount, $locale);
        }

        $negative = preg_match('/[' . self::MINUS_SIGNS . ']/u', $matches['sign1'] ?? $matches['sign2'] ?? '') === 1;
        $integer = implode('', $groups);
        /** @var numeric-string $number */
        $number = ($negative ? '-' : '') . $integer . ($fraction !== '' ? '.' . $fraction : '');

        // zeros beyond the currency precision do not change the amount, other digits would be lost;
        // checked here to report the amount as given
        Assert::thatAmount($number)->hasNoNonZeroDigitsBeyond($currency->getPrecision(), givenAs: $amount);

        return $number;
    }

    /**
     * Whether the groups of digits separated by grouping separators have the sizes of the locale,
     * e.g. "1.234" but not "12.50" in de_DE. Locales with a different size of the higher groups also accept
     * groups of the primary size, e.g. both "12,34,567" and "1,234,567" in en_IN. Digits without separators
     * are always valid.
     *
     * @param list<string> $groups
     */
    private static function hasValidGroups(array $groups, \NumberFormatter $formatter): bool
    {
        if (count($groups) === 1) {
            return true;
        }
        $primary = (int) $formatter->getAttribute(\NumberFormatter::GROUPING_SIZE);
        $secondary = (int) $formatter->getAttribute(\NumberFormatter::SECONDARY_GROUPING_SIZE);
        $higherGroups = array_slice($groups, 0, -1);

        return strlen($groups[count($groups) - 1]) === $primary
            && array_any(
                array_unique(array_filter([$primary, $secondary])),
                static fn (int $size): bool => strlen($higherGroups[0]) <= $size
                    && array_all(array_slice($higherGroups, 1), static fn (string $group): bool => strlen($group) === $size),
            );
    }

    /**
     * Separators that are typed instead of the one of the locale, e.g. a normal space instead of a non-breaking one.
     *
     * @return list<string>
     */
    private static function similarSeparators(string $separator): array
    {
        return match (true) {
            preg_match('/^[' . self::SPACES . ']$/u', $separator) === 1 => [' ', "\u{00A0}", "\u{202F}"],
            // the version of ICU decides whether e.g. de_CH groups with a typographic or a straight apostrophe
            in_array($separator, ["'", "\u{2019}"], strict: true) => ["'", "\u{2019}"],
            default => [],
        };
    }

    private static function alternatives(string ...$strings): string
    {
        $strings = array_unique(array_filter($strings, static fn (string $string): bool => $string !== ''));
        // longer strings first, so that e.g. "US$" is matched before "$"
        usort($strings, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        return implode('|', array_map(static fn (string $string): string => preg_quote($string, '/'), $strings));
    }

    private static function withoutBidiMarks(string $string): string
    {
        return preg_replace(self::BIDI_MARKS, '', $string) ?? $string;
    }

    /**
     * Converts decimal digits of any script (e.g. Arabic-Indic) to ASCII digits.
     */
    private static function asciiDigits(string $digits): string
    {
        return preg_replace_callback(
            '/\p{Nd}/u',
            static fn (array $digit): string => (string) \IntlChar::charDigitValue($digit[0]),
            $digits,
        ) ?? $digits;
    }
}
