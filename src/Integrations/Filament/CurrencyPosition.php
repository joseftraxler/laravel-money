<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

/**
 * The side on which a locale writes the currency, by the pattern of positive amounts of its currency format.
 *
 * @internal used by MoneyInput
 */
final class CurrencyPosition
{
    /**
     * Whether the locale writes the currency before the amount, e.g. "€1,234.56" in en, but "1 234,56 €" in cs.
     */
    public static function isBeforeAmount(string $locale): bool
    {
        /** @var array<string, bool> $cache */
        static $cache = [];

        if (! isset($cache[$locale])) {
            // the pattern of positive amounts, e.g. "¤#,##0.00" in en and "#,##0.00 ¤" in cs
            $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
            $pattern = explode(';', (string) $formatter->getPattern())[0];
            $symbol = strpos($pattern, '¤');
            $cache[$locale] = $symbol !== false && $symbol < strcspn($pattern, '#0');
        }

        return $cache[$locale];
    }
}
