<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;
use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Facades\MoneyFormatter;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\FieldReference;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\MoneyInstance;
use JosefTraxler\LaravelMoney\Support\Rules\ValidatedInput;

/**
 * A form field of money for Filament 5. The input is an amount in the format of the locale of the field (the locale
 * of the application by default, e.g. "1 234,56" in cs), read by the bound AmountParser in the currency of the field
 * as by Money::fromHumanReadable(), so the field is a text input with the decimal keyboard, not type="number", which
 * would reject a decimal comma. Money in the state (e.g. from a money cast of the record) is shown as its amount
 * for the locale without the currency by the bound MoneyFormatter,
 * $get() and the saved state give money in the currency of the field (the Money of the package, which any money cast
 * accepts), an input that is not an amount in it stays a string (Money|string|null).
 *
 * The currency is given (currency()), taken from another field of the form (currencyField()) or from the money cast
 * of the model attribute of the field (a fixed currency, or the currency column as a field of the form or the currency
 * of the record), otherwise it is the default currency. It is shown as a prefix or a suffix as the locale writes it.
 *
 * The field is validated by MoneyAmount, so the input is checked by the precision of the currency and compared
 * with the bounds (greaterThan()…, minValue() and maxValue()) with the messages of the package.
 *
 * The parsing and the formatting of the amount are replaced for a field by parseAmountUsing() and formatAmountUsing(),
 * or for a custom field by overriding parseAmount() and formatAmount(), which are used when no closure is given.
 *
 * @phpstan-import-type TComparison from MoneyAmount
 * @phpstan-type TFieldBound int|float|numeric-string|Contracts\Money|FieldReference|Closure
 */
class MoneyInput extends TextInput
{
    protected string|Contracts\Currencyable|Closure|null $currency = null;

    protected ?string $currencyField = null;

    protected bool|Closure $isCurrencyShown = true;

    protected bool|Closure $isCurrencyCodeShown = false;

    protected string|Closure|null $locale = null;

    protected ?Closure $parseAmountUsing = null;

    protected ?Closure $formatAmountUsing = null;

    /** @var array<TComparison, TFieldBound> */
    protected array $bounds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->inputMode('decimal');
        $this->prefix(static fn (MoneyInput $component): ?string => $component->isCurrencyBeforeAmount()
            ? $component->getCurrencyLabel()
            : null);
        $this->suffix(static fn (MoneyInput $component): ?string => $component->isCurrencyBeforeAmount()
            ? null
            : $component->getCurrencyLabel());
        $this->rule(static fn (MoneyInput $component): LocalizedMoneyAmount => $component->getMoneyAmountRule());
    }

    /**
     * The currency of the amount, a code, a Currencyable or a closure evaluated by Filament. A value that is
     * not a currency code (e.g. a state of another field modified in the browser) fails the validation as an invalid
     * currency instead of throwing.
     */
    public function currency(string|Contracts\Currencyable|Closure|null $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    /**
     * The currency is the state of another field of the form, relative to this field as for $get()
     * (e.g. the currency of the same item of a repeater). The field has to be live() for the shown currency
     * to follow it, the validation reads it when the form is validated.
     */
    public function currencyField(?string $field): static
    {
        $this->currencyField = $field;

        return $this;
    }

    /**
     * Shows the currency as a prefix or a suffix, on the side the locale writes it (e.g. "€" before the amount in en,
     * after it in cs), shown by default.
     */
    public function showCurrency(bool|Closure $condition = true): static
    {
        $this->isCurrencyShown = $condition;

        return $this;
    }

    /**
     * Shows the currency code instead of the symbol of the currency (e.g. "EUR" instead of "€").
     */
    public function showCurrencyCode(bool|Closure $condition = true): static
    {
        $this->isCurrencyCodeShown = $condition;

        return $this;
    }

    /**
     * The locale of the input and of the shown amount and currency, the locale of the application by default
     * (e.g. for a form in another language than the application). The messages of the validation are
     * in the locale of the application.
     */
    public function locale(string|Closure|null $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    /**
     * Reads the input by the closure instead of parseAmount(), e.g. fn (string $input, Currency $currency): ?string.
     * The closure is evaluated by Filament with $input, $currency (the currency of the field) and $locale (the locale
     * of the field), it returns the amount as a decimal (e.g. "-1234.56"), which is checked by the precision
     * of the currency as in Money::fromDecimal(), or null for an input that is not an amount (a number is read
     * as by Money::fromDecimal()). It reads both the state
     * and the validated input, and it has to read the amount written by the formatter of the field, otherwise
     * an unchanged record fails the validation. null restores parseAmount().
     */
    public function parseAmountUsing(?Closure $callback): static
    {
        $this->parseAmountUsing = $callback;

        return $this;
    }

    /**
     * Writes money of the state to the input by the closure instead of formatAmount(),
     * e.g. fn (Money $money): string. The closure is evaluated by Filament with $money (Money in the currency
     * of the field), $currency and $locale (the locale of the field), the amount it returns has to be read back
     * by the parser of the field, otherwise an unchanged record fails the validation. null restores formatAmount().
     */
    public function formatAmountUsing(?Closure $callback): static
    {
        $this->formatAmountUsing = $callback;

        return $this;
    }

    /**
     * The amount must be greater than the bound, compared exactly by MoneyAmount. The bound is a number (a string
     * is always a number) that may have more decimal places than the currency, money in the currency of the field,
     * another field of the form (MoneyAmount::field(), relative to this field as for $get()) or a closure evaluated
     * by Filament when the field is validated (e.g. fn (Get $get) => $get('total')). The state of another field
     * or the result of a closure that is empty skips the comparison, one that is neither money nor an amount fails it.
     * null removes the bound.
     *
     * @param TFieldBound|null $bound
     */
    public function greaterThan(int|float|string|Contracts\Money|FieldReference|Closure|null $bound): static
    {
        return $this->bound('gt', $bound);
    }

    /**
     * The amount must be greater than or equal to the bound, see greaterThan().
     *
     * @param TFieldBound|null $bound
     */
    public function greaterThanOrEqual(int|float|string|Contracts\Money|FieldReference|Closure|null $bound): static
    {
        return $this->bound('gte', $bound);
    }

    /**
     * The amount must be less than the bound, see greaterThan().
     *
     * @param TFieldBound|null $bound
     */
    public function lessThan(int|float|string|Contracts\Money|FieldReference|Closure|null $bound): static
    {
        return $this->bound('lt', $bound);
    }

    /**
     * The amount must be less than or equal to the bound, see greaterThan().
     *
     * @param TFieldBound|null $bound
     */
    public function lessThanOrEqual(int|float|string|Contracts\Money|FieldReference|Closure|null $bound): static
    {
        return $this->bound('lte', $bound);
    }

    /**
     * The amount must be at least the bound, as greaterThanOrEqual() with the message of min. Unlike in TextInput,
     * the amount is compared, not the length of the input.
     *
     * @param TFieldBound|null $value
     */
    public function minValue($value): static
    {
        return $this->bound('min', $value);
    }

    /**
     * The amount must be at most the bound, as lessThanOrEqual() with the message of max. Unlike in TextInput,
     * the amount is compared, not the length of the input.
     *
     * @param TFieldBound|null $value
     */
    public function maxValue($value): static
    {
        return $this->bound('max', $value);
    }

    /**
     * The currency of the field, null when it is missing or not a currency code (e.g. no currency selected yet).
     * A case of a backed enum without Currencyable (e.g. the state of a select with the options of an enum) is read
     * by its value.
     *
     * @throws InvalidCastException when the money cast of the model attribute is invalid
     */
    public function getCurrency(): ?Contracts\Currency
    {
        $currency = match (true) {
            $this->currency !== null => $this->evaluate($this->currency),
            $this->currencyField !== null => $this->makeGetUtility()($this->currencyField),
            default => MoneyInputModel::currencyOf($this),
        };
        // e.g. the case of an enum of the options of a select, which Filament casts the state to
        if ($currency instanceof \BackedEnum && ! $currency instanceof Contracts\Currencyable) {
            $currency = $currency->value;
        }

        if ((! is_string($currency) || $currency === '') && ! $currency instanceof Contracts\Currencyable) {
            return null;
        }
        try {
            return Currency::of($currency);
        } catch (InvalidCurrencyException) {
            return null;
        }
    }

    /**
     * The shown currency, its symbol for the locale of the field or its code, null when it is not shown
     * or there is no currency.
     */
    public function getCurrencyLabel(): ?string
    {
        $currency = $this->isCurrencyShown() ? $this->getCurrency() : null;
        if ($currency === null) {
            return null;
        }

        return $this->isCurrencyCodeShown()
            ? $currency->getCode()
            : MoneyFormatter::humanReadableCurrency($currency, $this->getLocale());
    }

    /**
     * The locale of the field, the locale of the application unless locale() gives another one.
     */
    public function getLocale(): string
    {
        $locale = $this->evaluate($this->locale);

        return is_string($locale) && $locale !== '' ? $locale : App::getLocale();
    }

    /**
     * The input read as an amount in the currency by the closure of parseAmountUsing() or by parseAmount(), null
     * for an input that is not an amount. The decimal may have more decimal places than the currency, so that
     * the validation reports them. A number returned by a closure is read as by Money::fromDecimal() (a float
     * with 15 significant digits), any other result that is not a string as not an amount. It is final, so that
     * the closure is preferred to parseAmount() also in a custom field.
     *
     * @internal shared with MoneyStateCast and LocalizedMoneyAmount, which read the input by it
     */
    final public function getDecimalOfInput(string $input, Contracts\Currency $currency): ?string
    {
        try {
            $decimal = $this->parseAmountUsing === null
                ? $this->parseAmount($input, $currency)
                : $this->evaluate($this->parseAmountUsing, [
                    'input' => $input,
                    'currency' => $currency,
                    'locale' => $this->getLocale(),
                ]);
        } catch (InvalidNumberException) {
            return null;
        }

        return is_string($decimal) ? $decimal : ValidatedInput::amountOf($decimal);
    }

    /**
     * The money written to the input by the closure of formatAmountUsing() or by formatAmount(), by which the state
     * cast shows money of the state. Money that does not extend Money (e.g. of a custom cast) is given to them
     * as Money. It is final, so that the closure is preferred to formatAmount() also in a custom field.
     *
     * @internal shared with MoneyStateCast, which shows money of the state by it
     */
    final public function getInputOfMoney(Contracts\Money $money): string
    {
        $money = MoneyInstance::of(Money::class, $money);
        if ($this->formatAmountUsing === null) {
            return $this->formatAmount($money);
        }
        /** @var string $amount */
        $amount = $this->evaluate($this->formatAmountUsing, [
            'money' => $money,
            'currency' => $money->getCurrency(),
            'locale' => $this->getLocale(),
        ]);

        return $amount;
    }

    public function isCurrencyShown(): bool
    {
        return (bool) $this->evaluate($this->isCurrencyShown);
    }

    public function isCurrencyCodeShown(): bool
    {
        return (bool) $this->evaluate($this->isCurrencyCodeShown);
    }

    /**
     * Before the hook of Filament, the decimal of the money of the record serialized by its cast (e.g. "1.500"
     * from attributesToArray() with the option serialize) is replaced by the money of the record, so that it is
     * not read as an input in the locale (1500 in de).
     */
    public function callAfterStateHydrated(): static
    {
        MoneyInputModel::hydrateMoneyOfRecord($this);

        return parent::callAfterStateHydrated();
    }

    /**
     * @return array<StateCast>
     */
    public function getDefaultStateCasts(): array
    {
        return [...parent::getDefaultStateCasts(), new MoneyStateCast($this)];
    }

    /**
     * The state of a MoneyInput as money in the currency, e.g. $get('price') in a field computed from it, null
     * for an empty state or one that is not an amount in the currency (e.g. an input being typed or invalid),
     * which the validation reports when the form is saved. Money is returned as it is (as Money when it does not
     * extend it), a string is read as the input of the field by Money::tryFromHumanReadable() in the locale
     * of the application, a number as by the state cast (a float with 15 significant digits). A default is given
     * by ??, e.g. MoneyInput::moneyOf($get('price'), 'CZK') ?? Money::zero('CZK'). It is meant for intermediate
     * results, the saved state is validated by the field.
     *
     * @param non-empty-string|Contracts\Currencyable $currency
     *
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     * @throws MoneyMismatchCurrencyException when the state is money in another currency
     */
    public static function moneyOf(mixed $state, string|Contracts\Currencyable $currency): ?Money
    {
        $currency = Currency::of($currency);
        if ($state instanceof Contracts\Money) {
            return MoneyInstance::of(Money::class, Assert::that($state)->hasCurrency($currency)->value());
        }

        $decimal = is_string($state) ? null : ValidatedInput::amountOf($state);
        return match (true) {
            is_string($state) => Money::tryFromHumanReadable($state, $currency),
            $decimal !== null => Money::tryFromDecimal($decimal, $currency),
            default => null,
        };
    }

    /**
     * Reads the input as an amount in the currency of the field when parseAmountUsing() gives no closure, a custom
     * field overrides it to read its own format. It returns the decimal (e.g. "-1234.56"), which is checked
     * by the precision of the currency as in Money::fromDecimal(), or null for an input that is not an amount;
     * an InvalidNumberException is read as null too. By default, the bound AmountParser reads the input
     * in the locale of the field as Money::fromHumanReadable() does, an input with non-zero digits beyond
     * the precision of the currency gives its decimal, so that the validation reports the decimal places.
     *
     * @throws InvalidNumberException when the input is not an amount
     */
    protected function parseAmount(string $input, Contracts\Currency $currency): ?string
    {
        $parser = app(Contracts\AmountParser::class);
        try {
            return $parser->parse($input, $currency, $this->getLocale());
        } catch (InvalidNumberException) {
            // the parser rejects non-zero digits beyond the precision, the input is read again with a precision above
            // its length, whose decimal places the parser accepts (and does not read the decimal separator
            // as an ambiguous grouping one by them)
            $decimal = $parser->parse($input, new CurrencyWithPrecision($currency, strlen($input)), $this->getLocale());
        }

        // the notation of the decimal of a custom parser is checked by the validation and the state cast
        return Calculator::hasDigitsBeyond($decimal, $currency->getPrecision()) ? $decimal : null;
    }

    /**
     * Writes money in the currency of the field to the input when formatAmountUsing() gives no closure, a custom
     * field overrides it together with parseAmount(), which has to read the written amount back. By default,
     * it is the amount for the locale of the field without the currency by the bound MoneyFormatter,
     * as Money::toHumanReadableAmount() writes it.
     */
    protected function formatAmount(Money $money): string
    {
        return MoneyFormatter::humanReadableAmount($money, $this->getLocale());
    }

    /**
     * Whether the locale writes the currency before the amount, e.g. "€1,234.56" in en, but "1 234,56 €" in cs.
     */
    protected function isCurrencyBeforeAmount(): bool
    {
        /** @var array<string, bool> $cache */
        static $cache = [];
        $locale = $this->getLocale();

        if (! isset($cache[$locale])) {
            // the pattern of positive amounts, e.g. "¤#,##0.00" in en and "#,##0.00 ¤" in cs
            $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
            $pattern = explode(';', (string) $formatter->getPattern())[0];
            $symbol = strpos($pattern, '¤');
            $cache[$locale] = $symbol !== false && $symbol < strcspn($pattern, '#0');
        }

        return $cache[$locale];
    }

    /**
     * The rule MoneyAmount in the currency of the field with its bounds, which reads the input as the state cast does.
     *
     * @throws InvalidNumberException when a bound given as a number is not in decimal notation, NAN or INF
     */
    protected function getMoneyAmountRule(): LocalizedMoneyAmount
    {
        $currency = $this->getCurrency();
        $rule = MoneyAmount::currency($currency);

        foreach ($this->bounds as $comparison => $bound) {
            // the state of another field and a closure are read when the field is validated, so that an invalid state
            // fails the comparison instead of throwing
            $bound = match (true) {
                $bound instanceof Closure => fn (): mixed => $this->evaluate($bound),
                $bound instanceof FieldReference => fn (): mixed => $this->makeGetUtility()($bound->field),
                default => $bound,
            };
            $rule = match ($comparison) {
                'gt' => $rule->gt($bound),
                'gte' => $rule->gte($bound),
                'lt' => $rule->lt($bound),
                'lte' => $rule->lte($bound),
                'min' => $rule->min($bound),
                'max' => $rule->max($bound),
            };
        }

        return new LocalizedMoneyAmount($rule, $this, $currency);
    }

    /**
     * @param TComparison $comparison
     * @param TFieldBound|null $bound
     */
    private function bound(string $comparison, int|float|string|Contracts\Money|FieldReference|Closure|null $bound): static
    {
        if ($bound === null) {
            unset($this->bounds[$comparison]);
        } else {
            $this->bounds[$comparison] = $bound;
        }

        return $this;
    }
}
