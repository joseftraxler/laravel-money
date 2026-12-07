<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

/**
 * The names of currencies for a locale from the data of ICU in ext-intl, e.g. "česká koruna" for CZK in cs.
 *
 * @internal used by the trait CurrencyEnum
 */
final class CurrencyNames
{
    private const string BUNDLE = 'ICUDATA-curr';

    /** @var array<string, array<string, non-empty-string>> */
    private static array $names = [];

    /**
     * The name of the currency for the locale, or its code when ICU has no name for it (e.g. XAA).
     *
     * @param non-empty-string $code an ISO 4217 code
     *
     * @return non-empty-string
     */
    public static function of(string $code, string $locale): string
    {
        return self::$names[$locale][$code] ??= self::lookUp($code, $locale) ?? $code;
    }

    /**
     * Looks the name up in the locale and its parents. The bundle of a regional locale may have its own
     * table of the currencies with only some of them (e.g. en_GB, whose parent is en_001), which does not fall back
     * to the table of its parent, so each locale is opened without a fallback and its parent is read from the bundle
     * (%%Parent) or by removing its last part (en_GB to en). A language is not followed by the root, whose names are
     * the codes, which of() returns also without a name (the root is still looked up as the %%Parent, e.g. of sr_Latn).
     *
     * @return non-empty-string|null
     */
    private static function lookUp(string $code, string $locale): ?string
    {
        // e.g. en-GB to en_GB, the keywords (@currency=EUR) are not a part of the name of a bundle
        $locale = $locale === '' ? 'root' : explode('@', \Locale::canonicalize($locale) ?? $locale)[0];
        // the visited locales by themselves, a guard against a cycle of the parents
        $visited = [];

        while ($locale !== null && ! isset($visited[$locale])) {
            $visited[$locale] = $locale;
            $bundle = self::bundle($locale);
            // the currency is a list of its symbol and its name
            $name = self::get(self::get(self::get($bundle, 'Currencies'), $code), 1);
            if (is_string($name) && $name !== '') {
                return $name;
            }
            $parent = self::get($bundle, '%%Parent');
            $locale = is_string($parent) ? $parent : self::parentOf($locale);
        }

        return null;
    }

    private static function parentOf(string $locale): ?string
    {
        $position = strrpos($locale, '_');

        return $position !== false ? substr($locale, 0, $position) : null;
    }

    private static function bundle(string $locale): ?\ResourceBundle
    {
        try {
            return \ResourceBundle::create($locale, self::BUNDLE, fallback: false);
        } catch (\IntlException) {
            // intl.use_exceptions turns a missing bundle (e.g. of cs_CZ) into an exception instead of null
            return null;
        }
    }

    private static function get(mixed $bundle, string|int $key): mixed
    {
        if (! $bundle instanceof \ResourceBundle) {
            return null;
        }
        try {
            return $bundle->get($key, fallback: false);
        } catch (\IntlException) {
            // intl.use_exceptions turns a missing key (e.g. a currency without a name) into an exception instead of null
            return null;
        }
    }
}
