<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Parsers;

use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Facades\MoneyFormatter;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * The default parser of Money::fromHumanReadable(). It parses a localized amount (e.g. "1 234,56 Kč" in cs_CZ
 * or "-€1,234.56" in en_US) to a numeric-string without converting it through a float. The separators, the sizes
 * of digit groups and the minus sign are taken from the locale, an optional currency code or symbol (the one
 * of the bound MoneyFormatter) must belong to the currency.
 *
 * A locale has two formats, which may differ: the currency format of toHumanReadable() and the number format
 * of toHumanReadableAmount(), e.g. "€1,234.50" and "1.234,50" in en_DE. An amount with the currency is parsed
 * in the currency format first, an amount without it in the number format first, the other format is tried
 * only when the amount does not have the shape of the first one. A separator that the first format reads
 * as the decimal one, but that may also group thousands in it or in the other format, is ambiguous and throws.
 *
 * A subclass may change the input or the result around parse(), the accepted currencies by currencies()
 * and the formats of the locale by currencyFormatter() and decimalFormatter(), e.g. by other separators.
 *
 * @phpstan-type Format array{
 *     decimalSeparator: string,
 *     groupingSeparators: list<string>,
 *     groupSizes: array{int, int},
 *     signs: string,
 *     minusSigns: list<string>,
 *     trailingSign: bool,
 * }
 * @phpstan-type Parsed array{
 *     groups: list<string>,
 *     separator: string|null,
 *     fraction: string,
 *     negative: bool,
 * }
 */
class AmountParser implements \JosefTraxler\LaravelMoney\Contracts\AmountParser
{
    private const string SPACES = '\s\x{00A0}\x{202F}';
    // directional marks that ICU adds around numbers in right-to-left locales
    private const string BIDI_MARKS = '/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /**
     * The currency format and the number format by the locale and the currency code; the parser is bound
     * as a singleton, so they are created once per process.
     *
     * @var array<string, array{Format, Format}>
     */
    private array $formats = [];

    /**
     * @return numeric-string
     *
     * @throws InvalidNumberException when the amount is not in the format of the locale
     *                                or has non-zero digits beyond the currency precision
     */
    public function parse(string $amount, Currency $currency, string $locale): string
    {
        [$currencyFormat, $numberFormat] = $this->formats[$locale . ':' . $currency->getCode()] ??= $this->formats($currency, $locale);
        // the currencies are not cached with the formats, the symbol of the bound formatter may change
        $currencies = self::alternatives(...array_map(self::withoutBidiMarks(...), $this->currencies($locale, $currency)));

        $trimmed = preg_replace('/^[' . self::SPACES . ']+|[' . self::SPACES . ']+$/u', '', self::withoutBidiMarks($amount)) ?? '';
        $formats = preg_match('/' . $currencies . '/u', $trimmed) === 1
            ? [$currencyFormat, $numberFormat]
            : [$numberFormat, $currencyFormat];

        foreach ([$formats, array_reverse($formats)] as [$format, $otherFormat]) {
            $parsed = self::parseInFormat(
                $trimmed,
                $format,
                $currencies,
                [...$currencyFormat['groupingSeparators'], ...$numberFormat['groupingSeparators']],
            );
            if ($parsed === null) {
                continue;
            }
            // the other format is not tried, so that it cannot read an ambiguous separator the other way
            if (self::isAmbiguous($parsed, $format, $otherFormat, $currency->getPrecision())) {
                throw InvalidNumberException::becauseAmountIsNotInLocaleFormat($amount, $locale);
            }

            /** @var numeric-string $number */
            $number = ($parsed['negative'] ? '-' : '') . implode('', $parsed['groups'])
                . ($parsed['fraction'] !== '' ? '.' . $parsed['fraction'] : '');
            // zeros beyond the currency precision do not change the amount, other digits would be lost;
            // the other format is not tried, so that the last digit cannot change the amount a thousand times
            Assert::thatAmount($number)->hasNoNonZeroDigitsBeyond($currency->getPrecision(), givenAs: $amount);

            return $number;
        }

        throw InvalidNumberException::becauseAmountIsNotInLocaleFormat($amount, $locale);
    }

    /**
     * The currency code and symbols accepted before or after the amount, by default the code and the symbol
     * of the bound MoneyFormatter.
     *
     * @return list<string>
     */
    protected function currencies(string $locale, Currency $currency): array
    {
        return [$currency->getCode(), MoneyFormatter::humanReadableCurrency($currency, $locale)];
    }

    /**
     * The formatter of toHumanReadable(), whose separators, digit groups and signs are read for amounts
     * with the currency. It is created once per locale and currency, the parser caches the formats read from it.
     */
    protected function currencyFormatter(string $locale, Currency $currency): \NumberFormatter
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
        // the separators of the currency format may depend on the currency, e.g. "1.234,50 kr." but "1,234.50 €" in en_DK
        $formatter->setTextAttribute(\NumberFormatter::CURRENCY_CODE, $currency->getCode());
        return $formatter;
    }

    /**
     * The formatter of toHumanReadableAmount(), whose separators, digit groups and signs are read for amounts
     * without the currency. It is created once per locale and currency, the parser caches the formats read from it.
     */
    protected function decimalFormatter(string $locale, Currency $currency): \NumberFormatter
    {
        return new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
    }

    /**
     * The currency format and the number format of the locale, which do not change, so they are cached.
     *
     * @return array{Format, Format}
     */
    private function formats(Currency $currency, string $locale): array
    {
        $currencyFormatter = $this->currencyFormatter($locale, $currency);
        $currencyFormat = self::format(
            $currencyFormatter,
            \NumberFormatter::MONETARY_SEPARATOR_SYMBOL,
            \NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL,
            negativeSample: (string) $currencyFormatter->formatCurrency(amount: -1, currency: $currency->getCode()),
        );
        $numberFormatter = $this->decimalFormatter($locale, $currency);
        $numberFormat = self::format(
            $numberFormatter,
            \NumberFormatter::DECIMAL_SEPARATOR_SYMBOL,
            \NumberFormatter::GROUPING_SEPARATOR_SYMBOL,
            negativeSample: (string) $numberFormatter->format(num: -1),
        );

        return [$currencyFormat, $numberFormat];
    }

    /**
     * @param Format $format
     * @param list<string> $groupingSeparators grouping separators of all formats of the locale
     * @return Parsed|null null when the amount is not in the format
     */
    private static function parseInFormat(string $amount, array $format, string $currencies, array $groupingSeparators): ?array
    {
        // a dot or a comma typed instead of the decimal separator of the locale (e.g. "12.50" in cs_CZ)
        // when the locale does not use it as a grouping separator in any of its formats
        $alternativeDecimalSeparator = match ($format['decimalSeparator']) {
            ',' => '.',
            '.' => ',',
            default => null,
        };
        if (in_array($alternativeDecimalSeparator, $groupingSeparators, strict: true)) {
            $alternativeDecimalSeparator = null;
        }

        $pattern = sprintf(
            '/^(?<sign1>%1$s)?[%2$s]*(?<currency1>%3$s)?[%2$s]*(?:(?<sign2>%1$s)[%2$s]*)?(?<integer>\p{Nd}+(?:(?:%4$s)\p{Nd}+)*)(?:(?<separator>%5$s)(?<fraction>\p{Nd}+))?(?<sign3>%6$s)?[%2$s]*(?<currency2>%3$s)?\z/u',
            $format['signs'],
            self::SPACES,
            $currencies,
            self::alternatives(...$format['groupingSeparators']),
            self::alternatives($format['decimalSeparator'], (string) $alternativeDecimalSeparator),
            // a sign after the amount only in a format that writes it there, a pattern that never matches otherwise
            $format['trailingSign'] ? $format['signs'] : '(?!)',
        );

        // the checks of the format below are steps of the parser on the results of the pattern and the digit groups
        // of the locale, not properties of a value, so they are not assertions
        if (
            preg_match($pattern, $amount, $matches, PREG_UNMATCHED_AS_NULL) !== 1
            || count(array_filter([$matches['sign1'], $matches['sign2'], $matches['sign3']], static fn (?string $sign): bool => $sign !== null)) > 1
            || ($matches['currency1'] !== null && $matches['currency2'] !== null)
        ) {
            return null;
        }

        $groups = array_map(self::asciiDigits(...), preg_split('/\D+/u', (string) $matches['integer']) ?: []);
        if (! self::hasValidGroups($groups, $format['groupSizes'])) {
            return null;
        }

        return [
            'groups' => $groups,
            'separator' => $matches['separator'],
            'fraction' => self::asciiDigits($matches['fraction'] ?? ''),
            'negative' => in_array(
                $matches['sign1'] ?? $matches['sign2'] ?? $matches['sign3'],
                $format['minusSigns'],
                strict: true,
            ),
        ];
    }

    /**
     * Whether the separator read as the decimal one could also group thousands, so the amount may be a thousand times
     * larger, e.g. "1.000" in cs_CZ, where the dot may be typed instead of the decimal comma as well as to group
     * thousands, or "€1.000" in en_DE, whose currency format separates decimals with the dot, but whose number format
     * groups thousands with it. "1234.560" is not ambiguous, because the dot cannot group thousands there.
     * An amount with exactly as many decimal places as the currency precision is not ambiguous in the other format
     * of the locale, because it is what the format writes, e.g. "1,000" for 1 BHD in the number format of en_DE.
     *
     * @param Parsed $parsed
     * @param Format $format the format the amount was parsed in
     * @param Format $otherFormat the other format of the locale
     */
    private static function isAmbiguous(array $parsed, array $format, array $otherFormat, int $precision): bool
    {
        if ($parsed['separator'] === null || count($parsed['groups']) !== 1) {
            return false;
        }
        $groups = [$parsed['groups'][0], $parsed['fraction']];

        // a dot or a comma typed instead of the decimal separator of the locale
        if ($parsed['separator'] !== $format['decimalSeparator']) {
            return self::hasValidGroups($groups, $format['groupSizes']);
        }

        return in_array($parsed['separator'], $otherFormat['groupingSeparators'], strict: true)
            && strlen($parsed['fraction']) !== $precision
            && self::hasValidGroups($groups, $otherFormat['groupSizes']);
    }

    /**
     * The separators, the sizes of digit groups and the signs of a format of the locale.
     *
     * @param string $negativeSample a negative number formatted by the formatter
     * @return Format
     */
    private static function format(\NumberFormatter $formatter, int $decimalSeparatorSymbol, int $groupingSeparatorSymbol, string $negativeSample): array
    {
        $grouping = $formatter->getSymbol($groupingSeparatorSymbol);
        $minusSigns = [
            self::withoutBidiMarks($formatter->getSymbol(\NumberFormatter::MINUS_SIGN_SYMBOL)),
            '-',
            "\u{2212}",
        ];
        $plusSign = self::withoutBidiMarks($formatter->getSymbol(\NumberFormatter::PLUS_SIGN_SYMBOL));
        $signs = self::alternatives($plusSign, '+', ...$minusSigns);

        return [
            'decimalSeparator' => $formatter->getSymbol($decimalSeparatorSymbol),
            'groupingSeparators' => [$grouping, ...self::similarSeparators($grouping)],
            'groupSizes' => [
                (int) $formatter->getAttribute(\NumberFormatter::GROUPING_SIZE),
                (int) $formatter->getAttribute(\NumberFormatter::SECONDARY_GROUPING_SIZE),
            ],
            'signs' => $signs,
            // the minus sign of the format makes the amount negative as well, e.g. an en dash set by a subclass
            'minusSigns' => $minusSigns,
            // e.g. "€ 1,00-" in fy
            'trailingSign' => preg_match('/\p{Nd}(?:' . $signs . ')/u', self::withoutBidiMarks($negativeSample)) === 1,
        ];
    }

    /**
     * Whether the groups of digits separated by grouping separators have the sizes of the locale,
     * e.g. "1.234" but not "12.50" in de_DE. Locales with a different size of the higher groups also accept
     * groups of the primary size, e.g. both "12,34,567" and "1,234,567" in en_IN. Digits without separators
     * are always valid.
     *
     * @param list<string> $groups
     * @param array{int, int} $groupSizes the primary and the secondary size
     */
    private static function hasValidGroups(array $groups, array $groupSizes): bool
    {
        if (count($groups) === 1) {
            return true;
        }
        [$primary, $secondary] = $groupSizes;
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
