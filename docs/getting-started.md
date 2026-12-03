# Getting started

- [Configuration](#configuration)
- [Basic usage](#basic-usage)
  - [Currency precision](#currency-precision)

## Configuration

The package works without publishing configuration. If you want to customize default currency or precision settings, publish the config file:

```bash
php artisan vendor:publish --tag=money-config
```

This publishes: [config/money.php](../config/money.php)

An application may also read the default currency and the precision from elsewhere by its own
[data provider](customization.md#data-provider).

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

Money values can be stored in Eloquent models using [casts](eloquent-casts.md):

<!-- docs-example: skip -->
```php
$product->price = $money;
$product->save();
```

In Blade:

```blade
{{ $product->price }}
```

The examples in this documentation show the expected result of an expression after `// =>`, money as its amount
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
Round such amounts explicitly before creating money. Float values are instead used with
[15 significant digits](creating-money.md#numeric-strings-are-recommended) and rounded half up to the configured
precision, which compensates for binary floating-point representation (e.g. the float `1.15` is stored
as `1.1499999…`, so truncation would yield `"1.14"`, and the float `1.005` is stored as `1.00499…`, but it is rounded
as `1.005` to `"1.01"`).

---

[Documentation](README.md) · Next: [Creating money values](creating-money.md)
