# Creating money values

- [From decimal](#from-decimal)
- [From cents](#from-cents)
- [Zero](#zero)
- [From a localized amount](#from-a-localized-amount)
- [Null for an invalid amount](#null-for-an-invalid-amount)
- [From JSON](#from-json)
- [Numeric strings are recommended](#numeric-strings-are-recommended)
- [Using custom currency class/enum](#using-custom-currency-classenum)

## From decimal

```php
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Money;

new Money('123.45', 'EUR');
Money::fromDecimal('123.45', 'EUR');
Money::EUR('123.45');
Money::fromDecimal('123.45', Currency::of('EUR'));
Money::fromDecimal(0.21, 'EUR'); // => 0.21 EUR
// the float 1.005 is 1.00499… in binary, but it is rounded as 1.005
Money::fromDecimal(1.005, 'EUR'); // => 1.01 EUR
```

A string amount with non-zero digits beyond the [currency precision](getting-started.md#currency-precision) (e.g. `"123.456"`)
throws `InvalidNumberException` instead of losing them, zeros beyond it are accepted. A string that is not
a number in decimal notation (e.g. `"1e2"` or `" 10"`) throws `InvalidNumberException` too. The exception extends
`\InvalidArgumentException`. Floats are used with [15 significant digits](#numeric-strings-are-recommended)
and rounded half up to the precision, not by their binary values, which removes their binary representation errors
and rounds halves consistently. `NAN` and `INF` throw `InvalidNumberException`.

To create money from a form, validate the amount by the [`money` rule](validation.md) first, so that the user gets
a validation message instead of the exception.

## From cents

```php
Money::fromCents(12345, 'EUR'); // => 123.45 EUR
```

Cents with a non-zero fractional part (e.g. `"1.5"`) throw `InvalidNumberException` instead of being truncated.

## Zero

```php
Money::zero('EUR'); // => 0.00 EUR

// the currency can come from a variable
$price = Money::USD('19.99');
Money::zero($price->getCurrency()); // => 0.00 USD
```

## From a localized amount

Amounts from forms, imported files or documents written in a localized format can be parsed
with `fromHumanReadable()`, the counterpart of `toHumanReadable()` and `toHumanReadableAmount()`
(see [formatting](formatting.md)). The locale defaults to the application locale.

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

A locale may write an amount with a currency in another format than a number, e.g. `€1,234.50`
but `1.234,50` in `en_DE`. An amount with the currency code or symbol is parsed in the format of `toHumanReadable()`
first, an amount without it in the format of `toHumanReadableAmount()` first. The other format is used only when
the amount is not in the first one at all:

```php
Money::fromHumanReadable('€1,234.50', 'EUR', 'en_DE'); // => 1234.50 EUR
Money::fromHumanReadable('1.234,50', 'EUR', 'en_DE'); // => 1234.50 EUR
```

A separator that the first matching format reads as the decimal one, while the other format groups thousands
with it, is ambiguous too and throws, e.g. `1.000 €` or `1,000` in `en_DE` may be `1.00 EUR` as well as `1000.00 EUR`.
When the first matching format reads it as a grouping separator, it groups thousands, e.g. `1.000` in `en_DE`
is `1000.00 EUR`. It is not ambiguous with as many
decimal places as the currency precision, because that is how the format writes the amount, so in currencies
with the precision of 3 decimal places (e.g. `BHD`) `1,000` in `en_DE` is `1.000 BHD`, as written by
`toHumanReadableAmount()`.

A currency code or symbol of the given currency is optional. Zeros beyond the currency precision are ignored
(`1,230` is `1.23 CZK`). An amount in another format or with non-zero digits beyond the currency precision,
which would be lost, throws `InvalidNumberException`, which extends `\InvalidArgumentException`.

To validate a localized amount from a form, give the `money` rule a locale, see
[localized input](validation.md#localized-input).

### Custom parser

The amount is parsed by the parser bound to `JosefTraxler\LaravelMoney\Contracts\AmountParser`. An application
may bind its own parser or extend the default one, see [customization](customization.md#parser). The decimal of any
parser is checked by the currency precision as in `fromDecimal()`.

## Null for an invalid amount

`tryFromDecimal()` and `tryFromHumanReadable()` take the same arguments as `fromDecimal()` and `fromHumanReadable()`,
but return `null` instead of throwing `InvalidNumberException` when the amount is not valid in the currency:
an input that is not a number (or not in the format of the locale), a string with non-zero digits beyond
the currency precision, or a float that is `NAN` or `INF`. A float is still rounded to the precision
as in [`fromDecimal()`](#from-decimal). A default is given by `??`, so it is created only when it is needed:

```php
Money::tryFromHumanReadable('1 234,56', 'CZK', 'cs_CZ'); // => 1234.56 CZK
Money::tryFromHumanReadable('12,345', 'CZK', 'cs_CZ'); // => null
Money::tryFromDecimal('19.995', 'EUR'); // => null
Money::tryFromDecimal(1.005, 'EUR'); // => 1.01 EUR

$input = 'abc';
Money::tryFromHumanReadable($input, 'CZK') ?? Money::zero('CZK'); // => 0.00 CZK
```

An invalid currency still throws `InvalidCurrencyException`, it is an error of the program, not of the amount,
and so does any exception of a [custom parser](#custom-parser) other than `InvalidNumberException`. To tell the user
why an amount from a form is invalid, validate it by the [`money` rule](validation.md) instead.

## From JSON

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

## Numeric strings are recommended

The package accepts integers, floats, and numeric strings for convenience:

```php
Money::fromDecimal(10, 'EUR');
Money::fromDecimal(10.50, 'EUR');
Money::fromDecimal('10.50', 'EUR'); // recommended
```

A float, as an amount or as a multiplier, divisor or ratio in [arithmetic](arithmetic.md#arithmetic), is used with
15 significant digits, which a double carries reliably. The digits beyond them are the error of its binary
representation, so e.g. the float `1.005`, which is `1.00499…` in binary, is used as `1.005`. A float with more
significant digits loses them, so for such values, and for exact monetary input in general, use numeric strings:

```php
Money::fromDecimal(12345678901234.56, 'EUR'); // => 12345678901234.60 EUR
Money::fromDecimal('12345678901234.56', 'EUR'); // => 12345678901234.56 EUR
```

> ⚠️ Do not calculate with floats before passing the result. `0.1 + 0.2` is used as `0.3`, because its error
`0.30000000000000004` is beyond 15 significant digits, but the errors of longer calculations can reach them and move
the result by a whole minor unit, especially with the modes rounding in one direction (`Up`, `Down`, `AwayFromZero`,
`TowardsZero`). Calculate with `Money` instead, its operations take a rounding mode.

## Using custom currency class/enum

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

An enum whose cases are ISO 4217 codes can implement `Currencyable` by the trait `JosefTraxler\LaravelMoney\Traits\CurrencyEnum`
instead, which adds the symbol and the name of the currency for a locale (of the application by default) and its
[precision](getting-started.md#currency-precision) from the configuration:

```php
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Traits\CurrencyEnum;

enum AcceptedCurrency: string implements Currencyable
{
    use CurrencyEnum;

    case CZK = 'CZK';
    case EUR = 'EUR';
}

AcceptedCurrency::CZK->getCode(); // => 'CZK'
AcceptedCurrency::CZK->getSymbol('cs'); // => 'Kč'
AcceptedCurrency::CZK->getName('cs'); // => 'česká koruna'
AcceptedCurrency::EUR->getName(); // => 'Euro'
AcceptedCurrency::EUR->getPrecision(); // => 2
Money::fromDecimal('123.45', AcceptedCurrency::EUR); // => 123.45 EUR
```

`getCode()` throws `InvalidCurrencyException` for a case whose value is not a three-letter uppercase code
(e.g. `'EURO'` or `'eur'`), so such an enum fails at the first use of the case. A test of your application can check
all cases at once, e.g. `array_map(fn (AcceptedCurrency $currency) => $currency->getCode(), AcceptedCurrency::cases())`.
The name comes from the data of `ext-intl`, a currency without a name there (e.g. `XAA`) is named by its code.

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

---

[Documentation](README.md) · Next: [Arithmetic](arithmetic.md)
