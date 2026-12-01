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

When using a dynamic currency column, the package stores the currency code automatically.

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

Besides `Money`, a money attribute accepts an integer or a numeric-string. A float throws `InvalidNumberException`,
because it would be rounded silently, as well as a value in another notation (e.g. `"1e2"` or `" 12"`) or cents
with a decimal point (`"150.00"`). Cents are stored as an integer (`"+0150"` as `"150"`).

A float, e.g. from a `float` column or a form, can be assigned as `Money` created by `Money::fromDecimal()`, which
rounds it to the currency precision explicitly (do not calculate with floats before, see
[Numeric strings are recommended](creating-money.md#numeric-strings-are-recommended)):

```php
use JosefTraxler\LaravelMoney\Money;

Money::fromDecimal(19.99, 'EUR'); // => 19.99 EUR
```

With a fixed currency, a decimal value is normalized by `Money::fromDecimal()`, so `"12.3"` is stored as `"12.30"`
for EUR and `"12.345"` throws `InvalidNumberException` already when assigned. With a currency column, the currency
may change together with the amount (e.g. in `fill()`), so the value is stored without normalizing to the precision,
which is checked on retrieving.

---

[Documentation](README.md) · Next: [Exceptions](exceptions.md)
