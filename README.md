# Laravel Money

[![Latest Version on Packagist](https://img.shields.io/packagist/v/joseftraxler/laravel-money.svg?style=flat-square)](https://packagist.org/packages/joseftraxler/laravel-money)
[![Total Downloads](https://img.shields.io/packagist/dt/joseftraxler/laravel-money.svg?style=flat-square)](https://packagist.org/packages/joseftraxler/laravel-money)
![PHP Version](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=flat-square&logo=php)
![Laravel Version](https://img.shields.io/badge/Laravel-12%2B-FF2D20?style=flat-square&logo=laravel)
![License](https://img.shields.io/badge/license-MIT-green.svg?style=flat-square)
[![CI](https://github.com/joseftraxler/laravel-money/actions/workflows/CI.yml/badge.svg)](https://github.com/joseftraxler/laravel-money/actions/workflows/CI.yml)

A lightweight Laravel package for working with money values, currencies, formatting, arithmetic operations, and Eloquent casts.

Laravel Money provides a small immutable `Money` value object with currency-aware precision handling and convenient integration for Laravel applications.
It is inspired by [`moneyphp/money`](https://github.com/moneyphp/money), but has no dependency on it and is designed
for Laravel – currency precision from configuration, Eloquent casts and value objects that are easy to work with in tests.

## Features

- Immutable `Money` value object
- ISO 4217-style currency code validation
- Currency-specific precision support
- Decimal and cents-based factory methods
- Parsing of localized amounts
- Exact arithmetic operations using `bcmath`
- Lossless allocation of amounts by ratios or into equal parts
- Sum, minimum, maximum and average of amounts, also as Laravel collection macros
- Human-readable formatting using PHP `intl`
- Eloquent casts for decimal and cents database columns
- Support for fixed currency and currency-column casts
- Laravel auto-discovery
- Publishable configuration

## Requirements

- PHP 8.4+
- Laravel 12 or 13
- PHP `bcmath` and `intl` extensions

## Installation

Install the package via Composer:

```bash
composer require joseftraxler/laravel-money
```

The service provider is registered automatically through Laravel package discovery.

## Configuration

The package works without publishing configuration. If you want to customize default currency or precision settings, publish the config file:

```bash
php artisan vendor:publish --tag=money-config
```

This publishes: [config/money.php](config/money.php)

Example configuration:

```php
return [
    'default_currency' => 'USD', // default currency used by casts when no currency is provided
    'default_precision' => null, // null = automatically detected
    'currencies' => [
        'JPY' => ['precision' => 0],
        'BHD' => ['precision' => 3],
    ],
];
```

## Basic usage

```php
use JosefTraxler\LaravelMoney\Money;

$money = Money::EUR('10.45');
$money->getDecimal(); // => "10.45"
$money->getCents(); // => "1045"
$money->getCurrency()->getCode(); // => "EUR"
$money->toHumanReadable(locale: 'en_US'); // => "€10.45"

$twoPieces = $money->multiply(2)->getDecimal(); // => "20.90"
```

Money values can be stored in Eloquent models using [casts](#eloquent-casts):

<!-- readme-example: skip -->
```php
$product->price = $money;
$product->save();
```

In Blade:

```blade
{{ $product->price }}
```

The examples in this README show the expected result of an expression after `// =>`, money as its amount
and currency code (e.g. `10.45 EUR`) and strings in quotes.

Currency codes are strict ISO 4217-style codes. They must contain exactly three letters,
otherwise `InvalidCurrencyException` is thrown.

### Currency precision

Precision is resolved in this order:

1. `money.currencies.{CODE}.precision`
2. `money.default_precision`
3. package-detected default precision

Precision values are validated and cached per currency for performance.

> ⚠️ When a decimal string value contains non-zero digits beyond the currency precision (e.g. `"0.999"` for EUR),
it throws `InvalidNumberException` instead of being truncated, zeros beyond the precision (`"0.9900"`) are accepted.
Round such amounts explicitly before creating money. Float values are instead rounded to the configured
precision, which compensates for binary floating-point representation (e.g. the float `1.15` is stored
as `1.1499999…`, so truncation would yield `"1.14"`).

## Creating money values

### From decimal

```php
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Money;

new Money('123.45', 'EUR');
Money::fromDecimal('123.45', 'EUR');
Money::EUR('123.45');
Money::fromDecimal('123.45', Currency::of('EUR'));
// the float 0.1 + 0.2 is 0.30000000000000004
Money::fromDecimal(0.1 + 0.2, 'EUR'); // => 0.30 EUR
```

A string amount with non-zero digits beyond the [currency precision](#currency-precision) (e.g. `"123.456"`)
throws `InvalidNumberException` instead of losing them, zeros beyond it are accepted. A string that is not
a number in decimal notation (e.g. `"1e2"` or `" 10"`) throws `InvalidNumberException` too. The exception extends
`\InvalidArgumentException`. Floats are rounded to the precision, which removes their binary representation errors.

### From cents

```php
Money::fromCents(12345, 'EUR'); // => 123.45 EUR
```

Cents with a non-zero fractional part (e.g. `"1.5"`) throw `InvalidNumberException` instead of being truncated.

### Zero

```php
Money::zero('EUR'); // => 0.00 EUR

// the currency can come from a variable
$price = Money::USD('19.99');
Money::zero($price->getCurrency()); // => 0.00 USD
```

### From a localized amount

Amounts from forms, imported files or documents written in a localized format can be parsed
with `fromHumanReadable()`, the counterpart of `toHumanReadable()` and `toHumanReadableAmount()`
(see [formatting](#formatting)). The locale defaults to the application locale.

```php
Money::fromHumanReadable('1 234,56', 'CZK', 'cs_CZ'); // => 1234.56 CZK
Money::fromHumanReadable('1.234,56 €', 'EUR', 'de_DE'); // => 1234.56 EUR
// in the en_US locale
Money::fromHumanReadable('-$1,234.56', 'USD'); // => -1234.56 USD
```

The amount is parsed exactly without converting it through a float. The decimal and grouping separators,
the sizes of digit groups and the minus sign are taken from the locale (a grouping space may also be a normal or
a non-breaking space). A dot or a comma is also accepted as the decimal separator when the locale does not use it
for grouping, e.g. `12.50` in `cs_CZ`, but `12.50` in `de_DE` throws, because the dot groups thousands there.
Such a separator is ambiguous when it could also group thousands (`1.000` in `cs_CZ` may be a thousand) and throws,
`1234.560` is not ambiguous.
A currency code or symbol of the given currency is optional. Zeros beyond the currency precision are ignored
(`1,230` is `1.23 CZK`). An amount in another format or with non-zero digits beyond the currency precision,
which would be lost, throws `InvalidNumberException`, which extends `\InvalidArgumentException`.

### From JSON

Money is serialized to JSON by `toJson()` or `json_encode()` with the decimal as a string,
`fromJson()` creates it back:

```php
use JosefTraxler\LaravelMoney\Money;

Money::EUR('19.99')->toJson(); // => '{"decimal":"19.99","currency":"EUR"}'
Money::fromJson('{"decimal":"19.99","currency":"EUR"}'); // => 19.99 EUR
Money::fromJson('{"decimal":20,"currency":"EUR"}'); // => 20.00 EUR
```

The decimal string follows the same rules as in [`fromDecimal()`](#from-decimal). A JSON integer is converted
exactly, even beyond `PHP_INT_MAX`. A JSON number with a fractional part or an exponent (e.g. `12.34`)
has already been rounded as a float when the JSON is decoded, so it throws `InvalidJsonException`
instead of being accepted inexactly. Invalid JSON, a missing key or a currency that is not
a non-empty string throw `InvalidJsonException` too.

### Numeric strings are recommended

The package accepts integers, floats, and numeric strings for convenience:

```php
Money::fromDecimal(10, 'EUR');
Money::fromDecimal(10.50, 'EUR');
Money::fromDecimal('10.50', 'EUR'); // recommended
```

For exact monetary input, prefer numeric strings:

```php
Money::fromDecimal('10.50', 'EUR');
```

### Using custom currency class/enum

You can also use a custom currency class/enum that implements `JosefTraxler\LaravelMoney\Contracts\Currencyable`:

```php
enum MyCurrency: string implements JosefTraxler\LaravelMoney\Contracts\Currencyable
{
    case EUR = 'EUR';
    case USD = 'USD';

    public function getCode(): string
    {
        return $this->value;
    }
}

Money::fromDecimal('123.45', MyCurrency::EUR); // => 123.45 EUR
```

or some model e.g.:

```php
use Illuminate\Database\Eloquent\Model;

class Currency extends Model implements JosefTraxler\LaravelMoney\Contracts\Currencyable
{
    protected $fillable = ['code'];

    public function getCode(): string
    {
        return $this->code;
    }
}

$currency = new Currency(['code' => 'EUR']);
Money::fromDecimal('123.45', $currency); // => 123.45 EUR
```

## Arithmetic

Money values support common arithmetic operations.

```php
$ten = Money::EUR('10.00');
$fiveFifty = Money::EUR('5.50');
$ten->add($fiveFifty); // => 15.50 EUR
$ten->subtract($fiveFifty); // => 4.50 EUR
$ten->multiply(2); // => 20.00 EUR
$ten->divide(2); // => 5.00 EUR
$ten->mod(Money::EUR('3.00')); // => 1.00 EUR
$fiveFifty->ratioOf($ten); // => "0.55000000000000"
Money::EUR('-10.00')->absolute(); // => 10.00 EUR
$ten->negative(); // => -10.00 EUR
```

Arithmetic operations are currency-aware and calculated exactly with `bcmath` on amounts in minor units.
`multiply()` and `divide()` round the exact result half up to minor units (`divide()` calculates with 14 decimal
places, but rounds a quotient with further non-zero digits as the exact one, so e.g. `RoundMode::Up` rounds
any positive result up).
Another rounding mode (e.g. for VAT, interest or bank rounding) can be given as the second argument,
it applies only to this final rounding:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;

Money::EUR('0.25')->divide(2); // => 0.13 EUR
Money::EUR('0.25')->divide(2, RoundMode::HalfEven); // => 0.12 EUR
Money::EUR('0.35')->divide(2, RoundMode::HalfEven); // => 0.18 EUR
Money::EUR('-0.25')->divide(2, RoundMode::Down); // => -0.13 EUR
Money::EUR('10.05')->multiply('0.21', RoundMode::Up); // => 2.12 EUR
Money::EUR('10.05')->multiply('0.21', RoundMode::TowardsZero); // => 2.11 EUR
Money::EUR('0.01')->multiply('0.000000000000001', RoundMode::Up); // => 0.01 EUR
Money::EUR('0.01')->divide('1000000000000000', RoundMode::AwayFromZero); // => 0.01 EUR
```

The same modes are used by `round()`. The methods accept only `RoundMode`, the native `\RoundingMode` of PHP
is converted to its equivalent by `RoundMode::fromNative()`:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;

Money::EUR('0.25')->divide(2, RoundMode::fromNative(\RoundingMode::HalfEven)); // => 0.12 EUR
```

| `RoundMode`    | `\RoundingMode`    | Rounds                                    | 2.5 | -2.5 | 3.5 | 2.4 |
|----------------|--------------------|-------------------------------------------|-----|------|-----|-----|
| `Up`           | `PositiveInfinity` | towards positive infinity                 | 3   | -2   | 4   | 3   |
| `Down`         | `NegativeInfinity` | towards negative infinity                 | 2   | -3   | 3   | 2   |
| `TowardsZero`  | `TowardsZero`      | towards zero (truncates)                  | 2   | -2   | 3   | 2   |
| `AwayFromZero` | `AwayFromZero`     | away from zero                            | 3   | -3   | 4   | 3   |
| `HalfUp`       | `HalfAwayFromZero` | to the nearest, halves away from zero     | 3   | -3   | 4   | 2   |
| `HalfDown`     | `HalfTowardsZero`  | to the nearest, halves towards zero       | 2   | -2   | 3   | 2   |
| `HalfEven`     | `HalfEven`         | to the nearest, halves to the even number | 2   | -2   | 4   | 2   |
| `HalfOdd`      | `HalfOdd`          | to the nearest, halves to the odd number  | 3   | -3   | 3   | 2   |

The multiplier and the divisor must be an integer or a numeric-string in decimal notation (e.g. `"2.5"`),
other strings such as `"1e2"` throw `InvalidNumberException`, which extends `\InvalidArgumentException`.
The results are the same as those of `moneyphp/money` with `BcMathCalculator` (which has no rounding
towards zero and away from zero), except that `round()` rounds amounts smaller than the rounding unit up
and down to the unit instead of to zero.
`mod()` returns the remainder with the sign of the dividend and `ratioOf()` returns a numeric-string
truncated to 14 decimal places. Both accept only an amount in the same currency, otherwise they throw
`MoneyMismatchCurrencyException`.

`round()` rounds the amount half up to the major unit, another mode and unit can be given:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;

Money::EUR('2.50')->round(); // => 3.00 EUR
Money::EUR('-2.50')->round(RoundMode::TowardsZero); // => -2.00 EUR
Money::EUR('1250.00')->round(RoundMode::HalfOdd, RoundUnit::Hundred); // => 1300.00 EUR
Money::EUR('12345.67')->round(RoundMode::AwayFromZero, RoundUnit::TenThousand); // => 20000.00 EUR
```

The units range from `Cent` (the minor unit), `TenCents`, `HundredCents`, `ThousandCents` and `TenThousandCents`
over `MajorUnit`, `Ten`, `Hundred`, `Thousand`, `TenThousand` and `HundredThousand` to `Million` … `Trillion`.

### Division by zero

`divide()`, `mod()` and `ratioOf()` throw `DivisionByZeroException` for a zero divisor (`divide()` ignores
digits beyond 14 decimal places, so e.g. `"0.000000000000001"` is zero too). All exceptions
thrown when a result is undefined because of division by zero – including `NoRatiosException`,
`ZeroRatiosSumException` and `ZeroPartsException` from [allocation](#allocation) – implement
the `ZeroDivisorException` interface, so a zero divisor, which is often an ordinary state of the data,
can be handled without hiding other errors:

<!-- readme-example: skip -->
```php
try {
    $share = $part->ratioOf($total);
} catch (ZeroDivisorException) {
    $share = null; // e.g. no income in the period yet
}
```

All of them also extend `\InvalidArgumentException`.

When a missing result is fine (e.g. to show a placeholder), call the operation through `nullable()`.
It returns `null` instead of throwing when the result is undefined because of division by zero:

<!-- readme-example: skip -->
```php
$share = $part->nullable()->ratioOf($total) ?? '-';
$parts = $budget->nullable()->allocate(...$ratios) ?? [];
```

Only `ratioOf()`, `divide()`, `mod()`, `allocate()` and `allocateTo()` can be called through `nullable()`.
Other errors still throw, e.g. `MoneyMismatchCurrencyException` or `MoneyAllocationException` for a negative ratio.

### Allocation

`divide()` rounds the result on its own, so splitting an amount into parts this way can lose minor units
(e.g. `0.05 USD` divided by 3 gives three times `0.01`). Use `allocate()` or `allocateTo()` instead –
the parts always add up exactly to the original amount and keep its currency.

```php
// split by ratios (non-negative integers or decimal numeric-strings), the parts are returned in the order of the ratios
[$first, $second] = Money::USD('0.10')->allocate(1, 2); // => [0.03 USD, 0.07 USD]
// e.g. by cubic metres read from meters
Money::USD('100')->allocate('12.345', '7.655'); // => [61.73 USD, 38.27 USD]
$ratios = [3, 1];
Money::USD('100')->allocate(...$ratios); // => [75.00 USD, 25.00 USD]
// see the note below
Money::USD('-0.05')->allocate(1, 1, 1); // => [-0.02 USD, -0.02 USD, -0.01 USD]

// split into n equal parts
Money::USD('0.05')->allocateTo(3); // => [0.02 USD, 0.02 USD, 0.01 USD]
```

Leftover minor units are given to the parts with the largest fraction cut off by rounding down, on equal fractions
to the first parts. Negative amounts are split as a mirror image of positive ones, so refunding an allocated amount
gives each part back exactly what it got. This differs from `moneyphp/money`, which splits `-0.05` into three parts
as `-0.01, -0.02, -0.02`.
A zero ratio gives a zero part, but at least one ratio must be positive. Decimal ratios are calculated exactly
with all their decimal places and must be in decimal notation, otherwise they throw `InvalidNumberException`
(as in [`multiply()` and `divide()`](#arithmetic)). To keep the keys of an array of ratios,
combine the keys with the result: `array_combine(array_keys($ratios), $money->allocate(...$ratios))`.
A negative ratio or `allocateTo()` with a negative `n` throw `MoneyAllocationException`, which extends
`\InvalidArgumentException`. Calling `allocate()` without any ratio (e.g. with ratios from an empty data set)
throws its subclass `NoRatiosException`, calling it with all ratios zero throws `ZeroRatiosSumException`
and calling `allocateTo(0)` throws `ZeroPartsException` (all implement [`ZeroDivisorException`](#division-by-zero)),
so they can be caught separately, e.g. to split the amount equally instead:

<!-- readme-example: skip -->
```php
try {
    $parts = $money->allocate(...$ratios);
} catch (NoRatiosException) {
    $parts = [];
} catch (ZeroRatiosSumException) {
    $parts = $money->allocateTo(count($ratios));
}
```

## Comparisons

```php
$ten = Money::EUR('10.00');
$twenty = Money::EUR('20.00');
$ten->equals($twenty); // => false
$ten->lessThan($twenty); // => true
$twenty->greaterThan($ten); // => true
$ten->compare($twenty); // => -1

$ten->isSameCurrency($twenty, Money::USD('10.00')); // => false
$ten->equals(Money::USD('10.00')); // => false
```

`equals()` returns `false` for an amount in another currency, `isSameCurrency()` checks the currency of any number
of amounts and returns `true` when none are given. Ordering comparisons (`compare()`, `greaterThan()`,
`greaterThanOrEqual()`, `lessThan()` and `lessThanOrEqual()`) throw `MoneyMismatchCurrencyException`,
because amounts in different currencies cannot be ordered.

Predicates are also available:

```php
Money::EUR('10.00')->isPositive(); // => true
Money::EUR('-10.00')->isNegative(); // => true
Money::EUR('0.00')->isZero(); // => true
```

## Aggregation

```php
$a = Money::EUR('10.00');
$b = Money::EUR('2.50');
$c = Money::EUR('7.00');
Money::sum($a, $b, $c); // => 19.50 EUR
Money::min($a, $b, $c); // => 2.50 EUR
Money::avg($a, $b, $c); // => 6.50 EUR
Money::avg(Money::EUR('0.01'), Money::EUR('0.02')); // => 0.02 EUR

// a debt as a positive amount, otherwise zero
$debt = Money::EUR('-25.00');
Money::max($debt->negative(), Money::zero('EUR')); // => 25.00 EUR
```

All of them need at least one amount, `min()` and `max()` return the first one of equal amounts.
`avg()` divides the sum by the number of amounts as `divide()` does, so it rounds half up to minor units;
for another rounding mode divide the sum yourself, e.g. `Money::sum(...$amounts)->divide(count($amounts), RoundMode::HalfEven)`.
Any iterable can be unpacked into them as well as into `add()` and `subtract()`. PHP unpacks string keys
as named arguments, so pass a list with string keys without them (e.g. `->values()`).
They throw `MoneyMismatchCurrencyException` for an amount in another currency.

### Collections

Laravel collections (including Eloquent ones) get the macros `sumMoney()`, `minMoney()`, `maxMoney()` and `avgMoney()`:

```php
// e.g. $invoice->items->pluck('price')
$prices = collect([Money::EUR('10.00'), Money::EUR('2.50'), null]);

$prices->sumMoney(); // => 12.50 EUR
$prices->minMoney(); // => 2.50 EUR
$prices->maxMoney(); // => 10.00 EUR
$prices->avgMoney(); // => 6.25 EUR

// a default for an empty collection
collect()->sumMoney() ?? Money::zero('EUR'); // => 0.00 EUR
```

As `Collection::sum()`, `min()`, `max()` and `avg()`, they accept a key (also in dot notation) or a callback
that gives the amount of an item:

```php
// e.g. $invoice->items
$items = collect([
    ['price' => Money::EUR('10.00'), 'quantity' => 1, 'shipping' => ['price' => Money::EUR('4.00')]],
    ['price' => Money::EUR('2.50'), 'quantity' => 2, 'shipping' => ['price' => null]],
]);

$items->sumMoney('price'); // => 12.50 EUR
$items->maxMoney('shipping.price'); // => 4.00 EUR
$items->avgMoney('price'); // => 6.25 EUR
$items->minMoney(fn (array $item) => $item['price']->multiply($item['quantity'])); // => 5.00 EUR
```

They return `null` for an empty collection, as `Collection::min()`, `max()` and `avg()` do, so that the currency
of an empty result does not have to be known in advance. `null` values (e.g. of a nullable cast), also those
given by the key or the callback, are skipped. The callback gets an item and its key as in `Collection::sum()`,
but the keys of the collection are not passed to `Money::sum()`, `min()`, `max()` and `avg()` (they would be unpacked
as named arguments). Otherwise they work as `Money::sum()`, `min()`, `max()` and `avg()`, so `avgMoney()` averages
only the amounts that are not `null`.

Macros are registered at runtime, so tools need to see the booted application to know them:
[Larastan](https://github.com/larastan/larastan) recognizes them for PHPStan, and
[Laravel IDE Helper](https://github.com/barryvdh/laravel-ide-helper) (`php artisan ide-helper:generate`)
makes IDEs autocomplete them.

## Formatting

In Laravel Blade, money values are automatically formatted according to the current locale.

For example, in `en_US`, this may render as `€12.35`:

```blade
{{ Money::EUR('12.35') }}
```

Formatting uses PHP `NumberFormatter`, so the `intl` extension is required.
The amount is not converted through a float, so all its digits are kept:

```php
Money::EUR('12345678901234567.89')->toHumanReadable(locale: 'en_US'); // => "€12,345,678,901,234,567.89"
```

You can specify a custom locale:

```blade
{{ Money::EUR('12.34')->toHumanReadable(locale: 'cs_CZ') }}
```

For `cs_CZ`, this may render as `12,34 €`.

## Eloquent casts

Laravel Money provides casts for storing money values as decimal or cents.

Cast definitions are specified by:

- currency code source
  - fixed: defined by a three-letter uppercase currency code
  - dynamic: defined by a currency column name
- amount source
  - decimal: amount in major units
  - cents: amount in minor units

### Fixed currency decimal cast

Use this when the database column stores only the decimal amount and the currency is fixed:

```php
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

class Product extends Model
{
    protected function casts(): array
    {
        return [
            'price' => Money::class . ':EUR',
        ];
    }
}
```

Usage:

<!-- readme-example: skip -->
```php
$product = Product::find(1);
$product->price->getDecimal(); // e.g. "19.99"
$product->price->getCurrency()->getCode(); // "EUR"
```

> ⚠️ When using a fixed currency cast, assigning a Money instance with a different currency throws MoneyMismatchCurrencyException.

When retrieving the value, the package converts the decimal to `Money` using `Money::fromDecimal()`, so a column
with a higher precision than the currency (e.g. `DECIMAL(10,4)`) is accepted while the digits beyond the currency
precision are zeros (`"19.9900"`), a value with non-zero digits beyond it (`"19.9950"`) throws `InvalidNumberException`
instead of being truncated. This applies when the database driver returns the value as a string, as MySQL and PostgreSQL do;
floats, e.g. from SQLite, are rounded to the currency precision.

### Dynamic currency column

Use this when the amount and currency are stored in separate columns:

```php
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

class Order extends Model
{
    protected function casts(): array
    {
        return [
            'price' => Money::class . ':currency',
            'currency' => 'string',
        ];
    }
}
```

Usage:

```php
$order = new Order();
$order->price = Money::USD('19.99');
$order->price->getDecimal(); // => "19.99"
$order->price->getCurrency()->getCode(); // => "USD"
$order->currency; // => "USD"
```

When using a dynamic currency column, the package stores the currency code automatically.

When assigning `null` to a money attribute using a dynamic currency column, only the amount column is set to `null`.
The currency column is preserved intentionally, because the same currency column may be shared by multiple money attributes.

### Cents storage

If you store money as cents, pass `cents` as the second-cast argument:

```php
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

class Payment extends Model
{
    protected function casts(): array
    {
        return [
            'amount_in_cents' => Money::class . ':currency,cents',
            'currency' => 'string',
        ];
    }
}
```

The example below stores `1999` in `amount_in_cents` and `"EUR"` in `currency`:

<!-- readme-example: skip -->
```php
$payment = new Payment();
$payment->amount_in_cents = Money::EUR('19.99');
$payment->save();
```

When retrieving the value, the package automatically converts cents to `Money` using `Money::fromCents()`.
Store cents in an integer column, a value with a decimal point (e.g. `"150.00"` from a `DECIMAL` column)
throws `InvalidNumberException`.

### Assigning numeric values

Besides `Money`, a money attribute accepts an integer or a numeric-string. A float throws `InvalidNumberException`,
because it would be rounded silently, as well as a value in another notation (e.g. `"1e2"` or `" 12"`) or cents
with a decimal point (`"150.00"`). Cents are stored as an integer (`"+0150"` as `"150"`).

A float, e.g. from a calculation, can be assigned as `Money` created by `Money::fromDecimal()`, which rounds it
to the currency precision explicitly:

```php
use JosefTraxler\LaravelMoney\Money;

Money::fromDecimal(19.99 * 1.21, 'EUR'); // => 24.19 EUR
```

With a fixed currency, a decimal value is normalized by `Money::fromDecimal()`, so `"12.3"` is stored as `"12.30"`
for EUR and `"12.345"` throws `InvalidNumberException` already when assigned. With a currency column, the currency
may change together with the amount (e.g. in `fill()`), so the value is stored without normalizing to the precision,
which is checked on retrieving.

## Design notes

### Strict currency codes

Currency codes are validated as three-letter ISO 4217-style codes. Whitespace is not trimmed automatically. This is intentional: invalid or unnormalized input should be handled before creating a currency value.

### Exceptions

All exceptions thrown by the package implement the `MoneyException` interface, so `catch (MoneyException)`
catches any of them. Each of them also extends a standard PHP exception – `InvalidConfigurationException`
extends `\UnexpectedValueException`, `UndefinedMethodException` extends `\BadMethodCallException`
and all others, including `InvalidCastException` for an invalid cast definition, extend `\InvalidArgumentException`.

To validate input from users or other systems, catch the specific exceptions instead, so that an error
in the configuration or in a cast definition is not reported as invalid input:

<!-- readme-example: skip -->
```php
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Money;

try {
    // the presence and type of the fields are checked by the request validation
    $price = Money::fromHumanReadable($request->string('price')->toString(), $request->string('currency')->toString());
} catch (InvalidNumberException|InvalidCurrencyException) {
    // e.g. report a validation error
}
```

### Precision caching

Currency precision is resolved from configuration and cached per currency code. This keeps the package efficient when many money objects are created during a request.

### Decimal normalization

Money amounts are normalized according to currency precision:

```php
Money::EUR('10'); // => 10.00 EUR
Money::JPY('10'); // => 10 JPY
```

## Testing

Run the test suite:

```bash
composer test
```

Show code coverage (requires a coverage driver such as PCOV or Xdebug, the development image below has PCOV).
CI requires 100 % line coverage:

```bash
composer coverage
```

Run static analysis:

```bash
composer stan
```

Check code style:

```bash
composer cs
```

Fix code style:

```bash
composer cs-fix
```

To run them without installing PHP and its extensions locally, use the development image from `Dockerfile`
(PHP 8.5 by default, another version can be set with `--build-arg PHP_VERSION=8.4`):

```bash
docker build -t laravel-money-dev .
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev composer install
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev composer test
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev composer coverage
```

## Contributing

Contributions are welcome.

Before opening a pull request, please ensure:

- tests pass: `composer test` (they also run the PHP examples in this README and check the results after `// =>`)
- code coverage stays at 100 %: `composer coverage`
- code style passes: `composer cs`
- static analysis passes: `composer stan`
- commit messages follow [Conventional Commits](https://www.conventionalcommits.org/) (e.g. `feat: …`, `fix: …`,
  `feat!: …` for breaking changes), releases and the changelog are generated from them

## License

MIT License © [Josef Traxler](https://github.com/joseftraxler)

See the [LICENSE](LICENSE) file for details.

## Support

- **Issues:** [GitHub Issues](https://github.com/joseftraxler/laravel-money/issues)
- **Source:** [GitHub Repository](https://github.com/joseftraxler/laravel-money)
