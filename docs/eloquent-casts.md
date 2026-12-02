# Eloquent casts

- [Fixed currency decimal cast](#fixed-currency-decimal-cast)
- [Dynamic currency column](#dynamic-currency-column)
- [Cents storage](#cents-storage)
- [Assigning numeric values](#assigning-numeric-values)

Laravel Money provides casts for storing money values as decimal or cents.

Cast definitions are specified by:

- currency code source
  - fixed: defined by a three-letter uppercase currency code
  - dynamic: defined by a currency column name
- amount source
  - decimal: amount in major units
  - cents: amount in minor units

## Fixed currency decimal cast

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

<!-- docs-example: skip -->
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
floats, e.g. from SQLite, are used with [15 significant digits](creating-money.md#numeric-strings-are-recommended)
and rounded half up to the currency precision, like floats given to `Money::fromDecimal()` (`1.005` as `"1.01"`).

## Dynamic currency column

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

When using a dynamic currency column, the package stores the currency code automatically. Such an attribute
accepts only `Money` (or `null`), see [assigning numeric values](#assigning-numeric-values).

When assigning `null` to a money attribute using a dynamic currency column, only the amount column is set to `null`.
The currency column is preserved intentionally, because the same currency column may be shared by multiple money attributes.

## Cents storage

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

<!-- docs-example: skip -->
```php
$payment = new Payment();
$payment->amount_in_cents = Money::EUR('19.99');
$payment->save();
```

When retrieving the value, the package automatically converts cents to `Money` using `Money::fromCents()`.
Store cents in an integer column, a value with a decimal point (e.g. `"150.00"` from a `DECIMAL` column)
throws `InvalidNumberException`.

## Assigning numeric values

With a fixed currency, a money attribute accepts besides `Money` an integer, a float or a numeric-string. A value
in another notation (e.g. `"1e2"` or `" 12"`) or a float `NAN` or `INF` throws `InvalidNumberException`.

A float comes e.g. from a form (Filament's `TextInput::numeric()` casts its state to a float), JSON or a `float` cast.
It is rounded the same way as by `Money::fromDecimal()`: it is used with
[15 significant digits](creating-money.md#numeric-strings-are-recommended) and rounded half up to the currency
precision. Do not calculate with floats before assigning them, calculate with `Money` and assign the result:

```php
$product = new Product();
$product->price = 12.345;
$product->price->getDecimal(); // => "12.35"
$product->price = 19.99;
$product->price->getDecimal(); // => "19.99"
```

A decimal value is normalized by `Money::fromDecimal()`, so `"12.3"` and `12.3` are stored as `"12.30"` for EUR,
`12.345` is stored as `"12.35"` and `"12.345"` throws `InvalidNumberException` already when assigned.

A cents cast with a fixed currency accepts cents as an integer or a numeric-string without a decimal point and stores
them as an integer (`"+0150"` as `"150"`). Like `Money::fromCents()`, it does not accept a float, even `150.0`,
or cents with a decimal point (`"150.00"`) and throws `InvalidNumberException`, because a number assigned to a cents
cast is cents, not an amount in major units.

### Currency column

With a currency column, assign `Money`, a number (including a numeric-string) throws `InvalidNumberException`.
An amount without its currency is ambiguous: the precision and the meaning of cents depend on the currency, which
may not be set yet or may change together with the amount (e.g. in `fill()`). `Money` sets the amount and the currency
column together, so the stored value is complete and normalized:

<!-- docs-example: skip -->
```php
$order->price = 19.99; // throws InvalidNumberException
$order->price = Money::fromDecimal(19.99, 'EUR'); // stores "19.99" and "EUR"
```

Create the money from the request. Validate the currency first and then the number of decimal places of the amount
by the precision of the currency, otherwise `Money::fromDecimal()` throws `InvalidNumberException` for an amount
with more of them:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Money;

$currency = $request->validate(['currency' => ['required', 'string', 'regex:/^[A-Z]{3}\z/']])['currency'];
$precision = Currency::of($currency)->getPrecision();
$price = $request->validate(['price' => ['required', 'decimal:0,' . $precision]])['price'];

$order->price = Money::fromDecimal($price, $currency);
```

In a Filament form, show the decimal of the money in the field and create the money from it and the currency field
when the form is saved (in Filament 3, `Get` is `Filament\Forms\Get`). Make the currency field `required`
(e.g. a `Select` of the supported codes), the form is validated before the money is created:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Money;

TextInput::make('price')
    // without a currency, only the required currency field reports the error
    ->rules(fn (Get $get): array => filled($get('currency'))
        ? ['decimal:0,' . Currency::of($get('currency'))->getPrecision()]
        : [])
    ->formatStateUsing(fn ($state) => $state instanceof Money ? $state->getDecimal() : $state)
    ->dehydrateStateUsing(fn (?string $state, Get $get): ?Money => filled($state)
        ? Money::fromDecimal($state, $get('currency'))
        : null);
```

---

[Documentation](README.md) · Next: [Exceptions](exceptions.md)
