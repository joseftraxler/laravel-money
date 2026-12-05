# Customization

- [Binding a service](#binding-a-service)
- [Formatter](#formatter)
- [Parser](#parser)
- [Data provider](#data-provider)
- [Allocator](#allocator)
- [Exchange rate provider](#exchange-rate-provider)
- [Custom currencies](#custom-currencies)
- [Custom money class](#custom-money-class)
- [Casts](#casts)
- [Validation messages](#validation-messages)

## Binding a service

The package resolves its services from the service container by their contracts in
`JosefTraxler\LaravelMoney\Contracts`, so an application may replace each of them:

| Contract               | Default implementation                | Used by                                   |
|------------------------|---------------------------------------|-------------------------------------------|
| `MoneyFormatter`       | `Formatters\MoneyFormatter`           | `toHumanReadable()`, validation messages  |
| `AmountParser`         | `Parsers\AmountParser`                | `fromHumanReadable()`                     |
| `MoneyDataProvider`    | `Providers\MoneyDataProvider`         | the default currency, currency precisions |
| `Allocator`            | `Allocators\Allocator`                | `allocate()` and `allocateTo()`           |
| `ExchangeRateProvider` | none (throws `ExchangeRateException`) | `convertTo()`                             |

The package registers its defaults by `singletonIf()`, so a binding of the application takes precedence. Bind your own
implementation in the `register()` method of your `AppServiceProvider`, before the service is used:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Contracts\AmountParser;
use JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider;
use JosefTraxler\LaravelMoney\Contracts\MoneyFormatter;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MoneyFormatter::class, CodeMoneyFormatter::class);
        $this->app->singleton(AmountParser::class, LenientAmountParser::class);
        $this->app->singleton(ExchangeRateProvider::class, FixedExchangeRateProvider::class);
    }
}
```

Each service is also available through a facade of the same name in `JosefTraxler\LaravelMoney\Facades`,
e.g. `MoneyFormatter::humanReadable($money)`, and a test may replace it by `swap()` of the facade.

## Formatter

`toHumanReadable()`, `toHumanReadableAmount()` and `toHumanReadableCurrency()` call the formatter bound
to `Contracts\MoneyFormatter`, so it formats money in Blade, in `(string) $money` and the bounds in the messages
of the [validation rule](validation.md#messages-and-translations) too, except a bound with more decimal places than
the currency, which the package formats itself, so that it is not shown rounded. The default [parser](#parser) accepts
the currency symbol returned by `humanReadableCurrency()` of the bound formatter. Implement the contract or extend
the default `Formatters\MoneyFormatter`:

```php
use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter as DefaultMoneyFormatter;

// the currency code after the amount instead of the symbol of the locale
class CodeMoneyFormatter extends DefaultMoneyFormatter
{
    public function humanReadable(MoneyContract $money, ?string $locale = null): string
    {
        return $this->humanReadableAmount($money, $locale) . ' ' . $money->getCurrency()->getCode();
    }
}

(new CodeMoneyFormatter())->humanReadable(Money::EUR('1234.50'), 'en_US'); // => '1,234.50 EUR'
```

Bind it to the contract by `$this->app->singleton(Contracts\MoneyFormatter::class, CodeMoneyFormatter::class);`
(with `use JosefTraxler\LaravelMoney\Contracts;`), not to the default class of the same name. The result
of a formatter is not checked.

## Parser

`fromHumanReadable()` parses the amount by the parser bound to `Contracts\AmountParser`. An application with other
needs (stricter or more lenient input, its own formats) binds its own parser:

```php
use JosefTraxler\LaravelMoney\Contracts\AmountParser;
use JosefTraxler\LaravelMoney\Contracts\Currency as CurrencyContract;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

// accepts e.g. "1 234,56" or "1234.56" in any locale, without a currency
final class PlainAmountParser implements AmountParser
{
    public function parse(string $amount, CurrencyContract $currency, string $locale): string
    {
        $decimal = str_replace([' ', ','], ['', '.'], trim($amount));
        if (preg_match('/^-?\d+(?:\.\d+)?\z/', $decimal) !== 1) {
            throw new InvalidNumberException("Amount must be a plain number, \"{$amount}\" given.");
        }
        return $decimal;
    }
}

(new PlainAmountParser())->parse('1 234,56', Currency::of('EUR'), 'en_US'); // => '1234.56'
```

A parser that differs from the default one only in some details may extend `Parsers\AmountParser` instead.
Besides changing the input or the result around `parse()`, it may override the protected methods `currencies()`
with the accepted currency codes and symbols (by default the code and the symbol of the bound formatter),
and `currencyFormatter()` and `decimalFormatter()` with the `NumberFormatter` instances the separators, digit groups
and signs of the locale are read from:

```php
use JosefTraxler\LaravelMoney\Contracts\Currency as CurrencyContract;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Parsers\AmountParser as DefaultAmountParser;

// also accepts "~" before an approximate amount and the currency code in lowercase
class LenientAmountParser extends DefaultAmountParser
{
    public function parse(string $amount, CurrencyContract $currency, string $locale): string
    {
        return parent::parse(ltrim($amount, '~'), $currency, $locale);
    }

    protected function currencies(string $locale, CurrencyContract $currency): array
    {
        return [...parent::currencies($locale, $currency), strtolower($currency->getCode())];
    }
}

(new LenientAmountParser())->parse('~1 234,56 eur', Currency::of('EUR'), 'cs_CZ'); // => '1234.56'
```

Bind it by `$this->app->singleton(Contracts\AmountParser::class, LenientAmountParser::class);`. The parser
returns the amount in decimal notation, which `fromHumanReadable()` checks as `fromDecimal()` does, so a decimal
with non-zero digits beyond the currency precision throws `InvalidNumberException` with any parser. The message
shows the decimal of the parser as well as the amount as given, e.g. `"12.345" parsed from "12,345 €" given`.

## Data provider

The default currency and the precision of currencies are given by the data provider bound
to `Contracts\MoneyDataProvider`. The default `Providers\MoneyDataProvider` reads them from the
[configuration](getting-started.md#configuration) (`config/money.php`, published by `--tag=money-config`)
and caches the precision per currency, so most applications only change the configuration.

An application that has them elsewhere, e.g. the currency of the current tenant, implements the contract or extends
the default provider:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Contracts\Currency as CurrencyContract;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Providers\MoneyDataProvider as DefaultMoneyDataProvider;

class TenantMoneyDataProvider extends DefaultMoneyDataProvider
{
    public function defaultCurrency(): ?CurrencyContract
    {
        $code = tenant()?->currency;
        return $code !== null ? Currency::of($code) : parent::defaultCurrency();
    }
}
```

Bind it by `$this->app->singleton(Contracts\MoneyDataProvider::class, TenantMoneyDataProvider::class);`.
The default currency is used by casts, the [`money` rule](validation.md) and `$request->money()` without
a currency, `null` means there is none. The precision must be a non-negative integer. It is asked for whenever money
is created, so a provider that reads it from a slow source should cache it, as the default provider does.

## Allocator

`allocate()` and `allocateTo()` split the amount by the allocator bound to `Contracts\Allocator`. The default
`Allocators\Allocator` gives the leftover minor units to the parts with the largest fraction cut off. An application
that gives them by another rule implements the contract or extends the default allocator, see
[Custom allocator](arithmetic.md#custom-allocator) for an example, and binds it:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Contracts;

$this->app->singleton(Contracts\Allocator::class, LastPartAllocator::class);
```

The allocator gets the amount in cents and the validated ratios as numeric-strings. Its result is checked, so it cannot
lose or create money: the parts must be a list of integer cents as numeric-strings, one for each ratio, that add up
to the amount, otherwise `MoneyAllocationException` is thrown.

## Exchange rate provider

`convertTo()` gets the rate from the provider bound to `Contracts\ExchangeRateProvider`. The package ships no rates.
Until an application binds its own provider, `convertTo()` throws `ExchangeRateException` with a message that
a provider has to be bound. A provider that knows no rate throws an exception of its own, which `convertTo()` passes
through unchanged:

```php
use JosefTraxler\LaravelMoney\Contracts\Currency as CurrencyContract;
use JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider;
use JosefTraxler\LaravelMoney\Currency;

// fixed rates, e.g. from the configuration, ignores the date
final class FixedExchangeRateProvider implements ExchangeRateProvider
{
    /** @param array<string, numeric-string> $rates the rates by "FROM/TO" */
    public function __construct(private readonly array $rates)
    {
    }

    public function rate(CurrencyContract $from, CurrencyContract $to, ?\DateTimeInterface $date = null): string
    {
        return $this->rates[$from->getCode() . '/' . $to->getCode()]
            ?? throw new \RuntimeException(sprintf('No rate of %s to %s.', $from->getCode(), $to->getCode()));
    }
}

(new FixedExchangeRateProvider(['EUR/CZK' => '25.12']))->rate(Currency::of('EUR'), Currency::of('CZK')); // => '25.12'
```

Bind it with its rates, e.g. from `config/rates.php`:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Contracts;

$this->app->singleton(Contracts\ExchangeRateProvider::class, fn () => new FixedExchangeRateProvider(config('rates')));
```

The rate of the provider is checked, it must be a positive numeric-string in decimal notation, otherwise `convertTo()`
throws `ExchangeRateException`. See [Binding a provider](conversion.md#binding-a-provider) for a provider with the rates
in the database.

## Custom currencies

Money accepts a currency as a code or as any object implementing `Contracts\Currencyable`, e.g. an enum or a model,
whose `getCode()` returns the code, see
[Using custom currency class/enum](creating-money.md#using-custom-currency-classenum). The code is validated
as a three-letter code and its precision is given by the [data provider](#data-provider).

## Custom money class

A class may extend `Money` or implement the contracts in `JosefTraxler\LaravelMoney\Contracts` by using the traits
of the package (`Traits\MoneyCalculator`, `Traits\MoneyFactory`, `Traits\MoneySerializable`…) as
[`Money`](../src/Money.php) does. The methods that return money return `static`, so they keep the subclass:

```php
use JosefTraxler\LaravelMoney\Percent;

class Price extends Money
{
    public function withVat(string $percent = '21'): static
    {
        return $this->add($this->multiply(new Percent($percent)));
    }
}

Price::EUR('100.00')->withVat(); // => 121.00 EUR
Price::CHF('8.95')->withVat('8.1'); // => 9.67 CHF
Price::EUR('100.00')->withVat() instanceof Price; // => true
```

The operations returning a new value are marked by `#[\NoDiscard]` (see [Arithmetic](arithmetic.md)). Attributes are
not inherited, so a method overriding such an operation has to declare `#[\NoDiscard]` itself.

The contracts declare only the static methods the package needs to create any implementation by its class name,
`fromDecimal()` and `fromCents()` of `MoneyFactory` (and `castUsing()` of `MoneyCastable`, which `Castable` requires).
The other static methods of `Money` (`fromHumanReadable()`, `tryFromDecimal()`, `tryFromHumanReadable()`, `zero()`,
`fromJson()`, `sum()`, `min()`, `max()`, `avg()` and the methods of the currency codes such as `Money::EUR()`)
are provided only by the traits, so an implementation of the contracts does not have to have them. Code that gets
any implementation, e.g. a `class-string<Contracts\Money>`, creates the money by `fromDecimal()` or `fromCents()`
and calls the other static methods on `Money` or its own class.

The constructor of `Money` is final. A method added to a contract breaks its implementations, so it is added only
in major versions, the traits bring it with the update. A new static method is added only to the traits, so it does
not break the implementations. The [casts](eloquent-casts.md) create `Money` when they read
the attribute from the database (an assigned subclass is kept until the model is reloaded).

## Casts

A cast is written as a string (`Money::class . ':EUR'`) or built by `AsMoney`, the built cast can also be returned
by `castUsing()` of your own `Castable`, see [Building the cast](eloquent-casts.md#building-the-cast).

## Validation messages

The messages of the validation rule are translated from the namespace `money`. Publish them to change them or to add
another language, they are then loaded from `lang/vendor/money`, see
[Messages and translations](validation.md#messages-and-translations):

```bash
php artisan vendor:publish --tag=money-lang
```

---

[Documentation](README.md) · Next: [Exceptions](exceptions.md)
