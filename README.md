<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="logos/logo-dark.svg">
  <img src="logos/logo-light.svg" alt="Laravel Money" width="400">
</picture>

## _'Cause every business counts on money._

Exact money values for Laravel – Eloquent casts, validation, arithmetic, allocation and formatting in Blade.

[![CI](https://img.shields.io/github/actions/workflow/status/joseftraxler/laravel-money/CI.yml?branch=v2.x&style=flat-square&label=CI)](https://github.com/joseftraxler/laravel-money/actions/workflows/CI.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/joseftraxler/laravel-money?style=flat-square)](https://packagist.org/packages/joseftraxler/laravel-money)
[![Total Downloads](https://img.shields.io/packagist/dt/joseftraxler/laravel-money?style=flat-square)](https://packagist.org/packages/joseftraxler/laravel-money)
[![PHP Version](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/supported-versions.php)
[![Laravel Version](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com/docs/releases)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%20max-2A5EA7?style=flat-square)](phpstan.neon)
[![Coverage](https://img.shields.io/badge/coverage-100%25-brightgreen?style=flat-square)](CONTRIBUTING.md)
[![License](https://img.shields.io/badge/license-MIT-green?style=flat-square)](LICENSE)

[Installation](#installation) · [Why](#why) · [Usage](#usage) · [Features](#features) · [Documentation](docs/README.md)

<img src="docs/images/tinker.gif" alt="Money in tinker: exact addition unlike floats, allocation without losing a cent, a percentage and a German amount printed in English" width="800">

</div>

## Installation

```bash
composer require joseftraxler/laravel-money
```

Requires PHP 8.4+ with the `bcmath` and `intl` extensions and Laravel 12.26.1+ or 13. The service provider is
registered automatically through package discovery.

Optionally publish the configuration to set the default currency or the precision of currencies:

```bash
php artisan vendor:publish --tag=money-config
```

The messages of the [validation rule](docs/validation.md) can be published by `--tag=money-lang`.

## Why

Floats cannot represent most decimal amounts exactly, so the errors add up:

```php
0.1 + 0.2; // => 0.30000000000000004
0.1 + 0.2 === 0.3; // => false
```

`Money` keeps the amount as a decimal string in the precision of its currency and calculates exactly with `bcmath`:

```php
use JosefTraxler\LaravelMoney\Money;

Money::EUR('0.10')->add(Money::EUR('0.20')); // => 0.30 EUR
Money::EUR('0.10')->add(Money::EUR('0.20'))->equals(Money::EUR('0.30')); // => true
```

What sets it apart:

- **Amounts in the main unit** – `Money::EUR('19.99')` is €19.99 in code, forms, validation and the database alike,
  and cents are there whenever you prefer them – `Money::fromCents()`, `getCents()` and casts of integer columns.
- **The whole way of money in one package** – from a localized form input and its validation by the precision
  of the currency, through exact arithmetic, allocation and conversion, to Eloquent casts, JSON and printing
  in Blade, Livewire and Filament.
- **Made for Laravel** – the precision of currencies from the config, custom currencies from enums or models,
  collection macros and money from the request.
- **Strict and tested** – PHPStan on level max, 100 % coverage, mutation testing and the examples of the
  documentation run as tests.

## Usage

### Eloquent casts

Cast a column to `Money`, the amount from the database is `Money` and `Money` is stored back as the amount:

```php
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Money;

class Invoice extends Model
{
    protected function casts(): array
    {
        return [
            'total' => Money::class . ':EUR',
            'paid' => Money::class . ':paid_currency', // the currency from another column
            'paid_currency' => 'string',
            'fee' => AsMoney::inCents('EUR'), // cents in an integer column
        ];
    }
}
```

<!-- docs-example: skip -->
```php
$invoice = Invoice::find(1);
$invoice->total; // => 1229.60 EUR

$invoice->total = $invoice->total->add(Money::EUR('4.90')); // shipping
$invoice->paid = Money::USD('1340.00'); // also sets paid_currency
$invoice->save(); // stores "1234.50", "1340.00" and "USD"
```

A cast with a currency column accepts only `Money`, which sets both columns. With the option `serialize`, the money
is serialized to its decimal in `toArray()` and JSON, see [Eloquent casts](docs/eloquent-casts.md).

### Validation

Validate an amount from a form by the precision of its currency and compare it exactly, the rule takes
the currency as a cast does – a code or the field with the currency – and works in Laravel and Filament:

```php
use Illuminate\Support\Facades\Validator;

$rules = [
    'price' => 'required|money:EUR,gt:0',
    'paid' => 'required|money:paid_currency,max:100000',
];

Validator::make(['price' => '19.99', 'paid' => '1500.5', 'paid_currency' => 'JPY'], $rules)->errors()->all(); // => ['The paid field must be a whole number in JPY.']
Validator::make(['price' => '0', 'paid' => '1500', 'paid_currency' => 'JPY'], $rules)->errors()->all(); // => ['The price field must be greater than €0.00.']
```

An amount that passes is accepted by `Money::fromDecimal()` as it is, create the money from the validated request:

<!-- docs-example: skip -->
```php
$order->price = $request->money('price', 'EUR');
$order->paid = $request->money('paid', currencyField: 'paid_currency');
```

With a locale, the rule reads the amount as the user writes it and replaces it in the validated data
by its decimal, so the validated data go to the casts as they are:

```php
use Illuminate\Support\Facades\Validator;

Validator::make(['price' => '1.234,50'], ['price' => 'money:EUR,gt:0,locale:de'])->validated(); // => ['price' => '1234.50']
```

### Localized input and JSON

Parse an amount written for a locale exactly, without a float (or get `null` for an invalid one), and serialize money
to JSON and back:

```php
Money::fromHumanReadable('1 234,56', 'CZK', 'cs_CZ'); // => 1234.56 CZK
Money::fromHumanReadable('1.234,56 €', 'EUR', 'de_DE'); // => 1234.56 EUR
Money::tryFromHumanReadable('12,345', 'CZK', 'cs_CZ') ?? Money::zero('CZK'); // => 0.00 CZK
Money::EUR('19.99')->toJson(); // => '{"decimal":"19.99","currency":"EUR"}'
Money::fromJson('{"decimal":"19.99","currency":"EUR"}'); // => 19.99 EUR
```

A localized amount from a form is validated by the rule `money` with a locale, see
[validation](docs/validation.md#localized-input). See [creating money values](docs/creating-money.md) for decimals,
cents and custom currencies.

### Arithmetic, rounding and allocation

Calculate, round and split amounts without losing a cent, with a rounding mode wherever a result is rounded:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Percent;

$total = Money::EUR('100.00');
$total->add(Money::EUR('20.50'))->subtract(Money::EUR('0.50')); // => 120.00 EUR
$total->multiply(new Percent('21')); // => 21.00 EUR
$total->divide(3, RoundMode::Down); // => 33.33 EUR
Money::EUR('1234.56')->round(RoundMode::HalfEven, RoundUnit::Ten); // => 1230.00 EUR
$total->allocateTo(3); // => [33.34 EUR, 33.33 EUR, 33.33 EUR]
$total->allocate(70, 30); // => [70.00 EUR, 30.00 EUR]
```

### Conversion

Bind an [exchange rate provider](docs/conversion.md#binding-a-provider) once, e.g. with the rates of your bank,
and convert money just by the target currency, by the current or a historical rate:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider;

// AppServiceProvider::register()
$this->app->singleton(ExchangeRateProvider::class, BankExchangeRateProvider::class);

Money::EUR('100.00')->convertTo('CZK'); // e.g. 2512.00 CZK
$total = Money::EUR('100.00')->convertTo('CZK', $invoice->issued_at);
```

A known rate is given directly, the result is rounded to the precision of the target currency:

```php
Money::EUR('100.00')->convertWithRate('CZK', '25.12'); // => 2512.00 CZK
Money::EUR('100.00')->convertWithRate('JPY', '161.235'); // => 16124 JPY
```

### Collections

Aggregate collections, e.g. the items of an invoice:

```php
$items = collect([
    ['price' => Money::EUR('10.00')],
    ['price' => Money::EUR('2.50')],
]);

$items->sumMoney('price'); // => 12.50 EUR
$items->maxMoney('price'); // => 10.00 EUR
```

Together with the validation rule and the casts, an order is created from its validated items with prices written
by German users in a few lines:

![An order controller validating German prices of items by the money rule with a locale and setting the total by sumMoney(), and its JSON response](docs/images/order.gif)

### Blade

`Money` is `Htmlable`, so it is printed formatted for the current locale:

```blade
{{ $invoice->total }}
```

| Locale | Output       |
|--------|--------------|
| `en`   | `€1,234.50`  |
| `cs`   | `1 234,50 €` |
| `de`   | `1.234,50 €` |

In PHP, `toHumanReadable()` formats it the same way, optionally for another locale,
see [formatting](docs/formatting.md).

### Livewire

`Money` can be a property of a Livewire component, the package registers a synthesizer for it when Livewire
is installed:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Money;
use Livewire\Component;

class Checkout extends Component
{
    public Money $total;
}
```

See [Livewire](docs/integrations/livewire.md) for editing and validating money.

### Filament

`MoneyInput` is a form field of money for Filament 5. It reads the input in the format of the locale (`1 234,56`
in `cs`), takes the currency from the money cast of the model or another field, shows it and validates the amount
by the `money` rule:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;

MoneyInput::make('price')
    ->required()
    ->greaterThan(0)
    ->maxValue(10000);
```

![MoneyInput in a Filament form: an amount with more decimal places than EUR is reported, an amount in the German format is saved as money](docs/images/money-input.gif)

See [Filament](docs/integrations/filament.md) for the currency, the input and the bounds.

## Features

- **[Creating money values](docs/creating-money.md)** – an immutable value object with strict ISO 4217-style
  currency codes, created from decimals, cents, localized amounts or JSON
- **[Currency precision](docs/getting-started.md)** – the number of decimal places of each currency from configuration
- **[Arithmetic](docs/arithmetic.md)** – exact calculations with rounding modes, percentages and lossless allocation
- **[Conversion](docs/conversion.md)** – exact conversion to another currency by a rate or by an exchange rate
  provider of the application
- **[Comparisons and aggregation](docs/comparisons-and-aggregation.md)** – comparisons, sum, minimum, maximum
  and average, also as macros of collections and of the Eloquent builder aggregating in SQL
- **[Formatting](docs/formatting.md)** – amounts formatted for the locale with `intl`
- **[Eloquent casts](docs/eloquent-casts.md)** – decimal and cents columns with a fixed or dynamic currency,
  optionally serialized to the decimal in arrays and JSON
- **[Validation](docs/validation.md)** – a rule for amounts by the precision of their currency with exact comparisons,
  for Laravel and Filament, with translated messages, and money from the request
- **Integrations** – a [Livewire](docs/integrations/livewire.md) synthesizer for money and a form field of money
  for [Filament](docs/integrations/filament.md) 5 with a localized input
- **[Customization](docs/customization.md)** – a replaceable formatter, parser, data provider, allocator
  and exchange rate provider, custom currencies and money classes
- **[Exceptions](docs/exceptions.md)** – a common `MoneyException` interface for all exceptions

## Compared to moneyphp/money

The package is inspired by [`moneyphp/money`](https://github.com/moneyphp/money), but has no dependency on it
and is designed for Laravel:

|                                                | `moneyphp/money` | Laravel Money |
|------------------------------------------------|:----------------:|:-------------:|
| Exact arithmetic, rounding and allocation      |        ✓         |       ✓       |
| Comparisons, sum, minimum, maximum and average |        ✓         |       ✓       |
| Conversion to another currency                 |        ✓         |       ✓       |
| Formatting for the locale                      |        ✓         |       ✓       |
| Parsing localized amounts                      |        ✓         |       ✓       |
| JSON serialization                             |        ✓         |       ✓       |
| Eloquent casts                                 |        –         |       ✓       |
| Currency precision from the config             |        –         |       ✓       |
| Validation rule                                |        –         |       ✓       |
| Collection macros                              |        –         |       ✓       |
| Printing in Blade                              |        –         |       ✓       |
| Livewire synthesizer                           |        –         |       ✓       |

Addition, subtraction, multiplication, division, remainder, average, comparisons,
the absolute value and the negative give the same results as `moneyphp/money` with `BcMathCalculator`, which
[a test](tests/Unit/MoneyphpComparisonTest.php) checks on a generated set of amounts. Rounding by `round()`
and allocation differ in some cases, see [arithmetic](docs/arithmetic.md).

## Documentation

- [Documentation](docs/README.md) – the configuration, all operations, casts, validation and design decisions
- [Upgrade guide](UPGRADE.md) – upgrading from 1.x
- [Contributing](CONTRIBUTING.md) – testing, the development image and the coding conventions
- [Issues](https://github.com/joseftraxler/laravel-money/issues) – bug reports and feature requests

## License

MIT License © [Josef Traxler](https://github.com/joseftraxler), see the [LICENSE](LICENSE) file for details.
