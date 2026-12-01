# Laravel Money

[![CI](https://github.com/joseftraxler/laravel-money/actions/workflows/CI.yml/badge.svg)](https://github.com/joseftraxler/laravel-money/actions/workflows/CI.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/joseftraxler/laravel-money.svg?style=flat-square)](https://packagist.org/packages/joseftraxler/laravel-money)
[![Total Downloads](https://img.shields.io/packagist/dt/joseftraxler/laravel-money.svg?style=flat-square)](https://packagist.org/packages/joseftraxler/laravel-money)
![PHP Version](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=flat-square&logo=php)
![Laravel Version](https://img.shields.io/badge/Laravel-12%2B-FF2D20?style=flat-square&logo=laravel)
[![License](https://img.shields.io/badge/license-MIT-green.svg?style=flat-square)](LICENSE)

An immutable `Money` value object for Laravel with exact arithmetic, currency precision from configuration,
Eloquent casts, collection macros and formatting in Blade.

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

## Usage

Cast a column to `Money`, the amount from the database is `Money` and `Money` is stored back as the amount:

```php
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

class Invoice extends Model
{
    protected function casts(): array
    {
        return [
            'total' => Money::class . ':EUR',
        ];
    }
}
```

<!-- docs-example: skip -->
```php
$invoice = Invoice::find(1);
$invoice->total; // => 19.99 EUR

$invoice->total = $invoice->total->add(Money::EUR('4.90')); // shipping
$invoice->save(); // stores "24.89"
```

Calculate and split amounts without losing a cent:

```php
$total = Money::EUR('100.00');
$total->add(Money::EUR('20.50'))->subtract(Money::EUR('0.50')); // => 120.00 EUR
$total->multiply('0.21'); // => 21.00 EUR
$total->allocateTo(3); // => [33.34 EUR, 33.33 EUR, 33.33 EUR]
$total->allocate(70, 30); // => [70.00 EUR, 30.00 EUR]
```

Aggregate collections, e.g. the items of an invoice:

```php
$items = collect([
    ['price' => Money::EUR('10.00')],
    ['price' => Money::EUR('2.50')],
]);

$items->sumMoney('price'); // => 12.50 EUR
$items->maxMoney('price'); // => 10.00 EUR
```

Print it in Blade, `Money` is `Htmlable`, so it is formatted for the current locale (e.g. `€24.89` for `en`):

```blade
{{ $invoice->total }}
```

## Features

- Immutable `Money` value object with strict ISO 4217-style currency codes, created from decimals, cents
  or localized amounts – [creating money values](docs/creating-money.md)
- Currency precision from configuration – [getting started](docs/getting-started.md)
- Exact arithmetic with rounding modes and lossless allocation – [arithmetic](docs/arithmetic.md)
- Comparisons, sum, minimum, maximum and average, also as collection macros – [comparisons and aggregation](docs/comparisons-and-aggregation.md)
- Formatting for the locale with `intl` – [formatting](docs/formatting.md)
- Eloquent casts for decimal and cents columns with a fixed or dynamic currency – [Eloquent casts](docs/eloquent-casts.md)
- Exceptions with a common `MoneyException` interface – [exceptions](docs/exceptions.md)

It is inspired by [`moneyphp/money`](https://github.com/moneyphp/money), but has no dependency on it and is designed
for Laravel. Addition, subtraction, multiplication, division, remainder, average, comparisons, the absolute value
and the negative give the same results as `moneyphp/money` with `BcMathCalculator`, which
[a test](tests/Unit/MoneyphpComparisonTest.php) checks on a generated set of amounts. Rounding by `round()`
and allocation differ in some cases, see [arithmetic](docs/arithmetic.md).

## Requirements

- PHP 8.4+
- Laravel 12 or 13
- PHP `bcmath` and `intl` extensions

## Installation

```bash
composer require joseftraxler/laravel-money
```

The service provider is registered automatically through Laravel package discovery.

## Documentation

The [documentation](docs/README.md) describes the configuration, all operations, casts and design decisions.

Upgrading from 1.x is described in [UPGRADE.md](UPGRADE.md).

## Contributing

Contributions are welcome, see [CONTRIBUTING.md](CONTRIBUTING.md) for testing, the development image and the coding conventions.

## License

MIT License © [Josef Traxler](https://github.com/joseftraxler), see the [LICENSE](LICENSE) file for details.

Issues are reported in [GitHub Issues](https://github.com/joseftraxler/laravel-money/issues).
