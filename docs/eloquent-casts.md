# Eloquent casts

- [Fixed currency decimal cast](#fixed-currency-decimal-cast)
- [Dynamic currency column](#dynamic-currency-column)
- [Cents storage](#cents-storage)
- [Assigning numeric values](#assigning-numeric-values)
- [Serializing to the decimal](#serializing-to-the-decimal)
- [Building the cast](#building-the-cast)

Laravel Money provides casts for storing money values as decimal or cents.

Cast definitions are specified by:

- currency code source
  - fixed: defined by a three-letter uppercase currency code
  - dynamic: defined by a currency column name
  - default: the currency is empty or missing, the `default_currency` from the [configuration](getting-started.md#configuration)
    is used (without it the cast throws `InvalidCastException`)
- amount source
  - decimal: amount in major units
  - cents: amount in minor units
- optionally `serialize`: the money is [serialized to its decimal](#serializing-to-the-decimal) in arrays and JSON

The examples below use the string notation `Money::class . ':EUR,cents,serialize'`, the same cast can be
[built by `AsMoney`](#building-the-cast), e.g. `AsMoney::inCents()->serializedAsDecimal()->withCurrency('EUR')`.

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

For cents in the default currency, leave the currency empty. The default currency is available only
in the string notation, the cast [built by `AsMoney`](#building-the-cast) cannot use it:

```php
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

class Donation extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => Money::class . ':,cents',
        ];
    }
}
```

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

Validate an amount from a form by the [`money` rule](validation.md), which fails for more decimal places
than the precision instead of rounding them.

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

Create the money from the request. Validate the amount by the precision of the currency with the
[`money` rule](validation.md), otherwise `Money::fromDecimal()` throws `InvalidNumberException` for an amount
with more decimal places, and create the money by [`$request->money()`](validation.md#creating-money-from-the-request):

<!-- docs-example: skip -->
```php
use Illuminate\Validation\Rule;

$request->validate([
    'currency' => ['required', Rule::in(['EUR', 'JPY', 'BHD'])],
    'price' => ['required', 'money:currency,gt:0'],
]);

$order->price = $request->money('price', currencyField: 'currency');
```

In a Filament form, show the decimal of the money in the field, validate it by the currency field and create
the money when the form is saved, see [a currency column in Filament](integrations/filament.md#currency-column).

## Serializing to the decimal

By default `toArray()`, `attributesToArray()` and `toJson()` of a model contain the `Money` object of a money
attribute, in JSON as `{"decimal": …, "currency": …}`:

```php
$product = new Product();
$product->price = Money::EUR('19.99');
$product->toJson(); // => '{"price":{"decimal":"19.99","currency":"EUR"}}'
```

Pass `serialize` as the third cast argument, after the storage, to serialize the money to its decimal instead.
The attribute itself is still `Money`, only its array and JSON form changes, and it is the decimal in both storages,
so it does not depend on how the amount is stored. With a currency column only the amount is serialized,
the currency is its own attribute:

```php
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

class Subscription extends Model
{
    protected function casts(): array
    {
        return [
            'price' => Money::class . ':EUR,decimal,serialize',
            'fee' => Money::class . ':currency,cents,serialize',
            'currency' => 'string',
        ];
    }
}
```

```php
$subscription = new Subscription();
$subscription->price = Money::EUR('19.99');
$subscription->fee = Money::USD('2.50');

$subscription->price; // => 19.99 EUR
$subscription->toArray(); // => ['price' => '19.99', 'fee' => '2.50', 'currency' => 'USD']
$subscription->toJson(); // => '{"price":"19.99","fee":"2.50","currency":"USD"}'
```

`null` stays `null`. An API resource returning the model by `parent::toArray()` (the default of `JsonResource`)
gets the decimal too. Another value than `serialize` after the storage throws `InvalidCastException`.
A cast [built by `AsMoney`](#building-the-cast) gets the option by `serializedAsDecimal()`.

Filament fills a form by `attributesToArray()`, so a field of such an attribute gets the decimal as a string instead
of `Money`. Saving the field into a cast in cents or with a currency column still needs `Money`, see
[forms of models with a money cast](integrations/filament.md#forms-of-models-with-a-money-cast) and
[a currency column](integrations/filament.md#currency-column) in Filament.

## Building the cast

Instead of the string notation, build the cast by `AsMoney`, whose arguments are checked by the IDE and static
analysis. `AsMoney::inDecimal()` or `AsMoney::inCents()` chooses the storage, `serializedAsDecimal()` adds
the option `serialize` and `withCurrency()` (a code or a `Currencyable`, e.g. a case of your currency enum)
or `withCurrencyColumn()` sets the currency:

```php
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Money;

class Booking extends Model
{
    protected function casts(): array
    {
        return [
            'price' => AsMoney::inDecimal()->withCurrency('EUR'),
            'deposit' => AsMoney::inCents()->serializedAsDecimal()->withCurrency('EUR'),
            'paid' => AsMoney::inDecimal()->withCurrencyColumn('currency'),
            'currency' => 'string',
        ];
    }
}
```

`AsMoney::inDecimal('EUR')` is a shorthand for `AsMoney::inDecimal()->withCurrency('EUR')`. Laravel converts the cast
in `casts()` to the string notation, so it is resolved and checked the same way as the string, and the attributes
behave the same:

```php
use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Money;

(string) AsMoney::inCents()->serializedAsDecimal()->withCurrency('EUR'); // => 'JosefTraxler\LaravelMoney\Money:EUR,cents,serialize'

$booking = new Booking();
$booking->price = Money::EUR('120.00');
$booking->deposit = Money::EUR('30.00');
$booking->paid = Money::USD('50.00');

$booking->deposit; // => 30.00 EUR
$booking->toArray(); // => ['price' => 120.00 EUR, 'deposit' => '30.00', 'paid' => 50.00 USD, 'currency' => 'USD']
```

The string notation needs the currency as a three-letter code and a currency column that is not three uppercase
letters (read as a code) and has no comma, otherwise Laravel throws `InvalidCastException` when it converts
the cast. The cast built by `AsMoney` is also a `CastsAttributes`, so it can be returned by `castUsing()` of your own
`Castable`, where the currency column has no such restriction:

<!-- docs-example: skip -->
```php
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use JosefTraxler\LaravelMoney\Casts\AsMoney;

class PriceCast implements Castable
{
    public static function castUsing(array $arguments): CastsAttributes
    {
        return AsMoney::inCents()->withCurrencyColumn('ISO');
    }
}
```

See [customization](customization.md) for the other ways to customize the package.

---

[Documentation](README.md) · Next: [Validation](validation.md)
