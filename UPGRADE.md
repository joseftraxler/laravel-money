# Upgrade guide

## Upgrading from 1.x to 2.x

- [Requirements](#requirements)
- [Exceptions](#exceptions)
- [Stricter input](#stricter-input)
- [Changed results](#changed-results)
- [Rounding enums](#rounding-enums)
- [Contracts and custom implementations](#contracts-and-custom-implementations)
- [Internal API](#internal-api)
- [Other changes](#other-changes)

### Requirements

The package requires PHP 8.4+ with the `bcmath` and `intl` extensions and Laravel 12.26.1+ or 13
(the constraints are `^8.4` and `^12.26.1 || ^13.0` instead of `>=8.4` and `>=12`).

`moneyphp/money` is no longer installed with the package, the arithmetic is implemented with `bcmath` directly.
If your application uses `moneyphp/money` itself, require it:

```bash
composer require moneyphp/money
```

### Exceptions

All exceptions thrown by the package now implement `MoneyException`, see [exceptions](docs/exceptions.md).
The new exception classes extend the same PHP exceptions as the ones thrown before, so `catch (\InvalidArgumentException)`,
`catch (\UnexpectedValueException)` and `catch (\BadMethodCallException)` keep working. Update the code that catches
`\JsonException` from `fromJson()` or `\ValueError` from `multiply()` and `divide()`, and prefer catching
the specific exceptions of the package.

`MoneyMismatchCurrencyException` is `final`, so it can no longer be extended.

#### Exceptions thrown instead of PHP exceptions

| Situation                                                                                                                      | 1.x                         | 2.x                             |
|--------------------------------------------------------------------------------------------------------------------------------|-----------------------------|---------------------------------|
| An amount or cents not in decimal notation (e.g. `"abc"`), also the decimal in `fromJson()`, or a float amount `NAN` or `INF`  | `\InvalidArgumentException` | `InvalidNumberException`        |
| A multiplier or a divisor not in decimal notation (e.g. `"1e2"`)                                                               | `\ValueError` of `bcmath`   | `InvalidNumberException`        |
| A currency code that is not a three-letter code, also in `fromJson()` or the configuration                                     | `\InvalidArgumentException` | `InvalidCurrencyException`      |
| Invalid JSON in `fromJson()`                                                                                                   | `\JsonException`            | `InvalidJsonException`          |
| JSON without the `decimal` or `currency` key, a decimal that is not a string or an integer, or an empty or non-string currency | `\InvalidArgumentException` | `InvalidJsonException`          |
| A default currency that is not a string or an invalid precision in the configuration                                           | `\UnexpectedValueException` | `InvalidConfigurationException` |
| A cast without a currency (and no default currency) or with another storage                                                    | `\InvalidArgumentException` | `InvalidCastException`          |
| A value assigned to a cast that is neither money nor a number                                                                  | `\InvalidArgumentException` | `InvalidNumberException`        |
| A currency column of a cast with neither a currency code nor a `Currencyable`                                                  | `\InvalidArgumentException` | `InvalidCurrencyException`      |
| An undefined static method (e.g. `Money::foo()`)                                                                               | `\BadMethodCallException`   | `UndefinedMethodException`      |

`InvalidJsonException` for invalid JSON has the original `\JsonException` as the previous exception.

#### Renamed named constructors

The named constructors of the exceptions describe the cause and are `@internal`, see [internal API](#internal-api).

| 1.x                                                | 2.x                                                          |
|----------------------------------------------------|--------------------------------------------------------------|
| `DivisionByZeroException::divide()`                | `DivisionByZeroException::becauseDivisorIsZero()`            |
| `DivisionByZeroException::mod()`                   | `DivisionByZeroException::becauseRemainderDivisorIsZero()`   |
| `DivisionByZeroException::ratioOf()`               | `DivisionByZeroException::becauseRatioDenominatorIsZero()`   |
| `MoneyAllocationException::negativeRatio()`        | `MoneyAllocationException::becauseRatioIsNegative()`         |
| `MoneyAllocationException::invalidNumberOfParts()` | `MoneyAllocationException::becauseNumberOfPartsIsNegative()` |
| `MoneyMismatchCurrencyException::make()`           | `MoneyMismatchCurrencyException::becauseCurrenciesDiffer()`  |
| `NoRatiosException::make()`                        | `NoRatiosException::becauseNoRatiosAreGiven()`               |
| `ZeroPartsException::make()`                       | `ZeroPartsException::becauseNumberOfPartsIsZero()`           |
| `ZeroRatiosSumException::make()`                   | `ZeroRatiosSumException::becauseAllRatiosAreZero()`          |

### Stricter input

Input that 1.x truncated or accepted silently throws an exception instead of losing digits.

A string amount with non-zero digits beyond the currency precision throws `InvalidNumberException`
in `fromDecimal()`, the constructor, `Money::EUR()` and the other currency methods, `fromJson()` and when a decimal
cast reads the column. Zeros beyond the precision (e.g. `"19.9900"`) are still accepted and floats are still rounded
(halves differently, see [changed results](#changed-results)).
If the amount is calculated, calculate it with `Money`, whose operations round the result by a given mode.
An input from elsewhere with more decimal places can be rounded the same way, e.g. truncated as 1.x did
by `RoundMode::Down`:

<!-- docs-example: skip -->
```php
Money::fromDecimal('19.995', 'EUR'); // throws InvalidNumberException, 1.x returned 19.99 EUR
```

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;

Money::EUR('12.99')->multiply('1.5', RoundMode::Down); // => 19.48 EUR
Money::EUR('1.00')->multiply('19.995', RoundMode::Down); // => 19.99 EUR
Money::fromDecimal('19.9900', 'EUR'); // => 19.99 EUR
```

Cents with a non-zero fractional part (e.g. `Money::fromCents('150.5', 'EUR')`) throw `InvalidNumberException`
instead of being truncated, cents with a fractional part of zeros (`"150.00"`) are still accepted by `fromCents()`.

Eloquent casts check the values:

- A cents cast reads and accepts only cents without a decimal point, so a column returning `"150.00"`
  (e.g. `DECIMAL`) throws `InvalidNumberException`. Store cents in an integer column.
- A cast with a currency column accepts only `Money` or `null`, an integer, a float or a numeric-string throws
  `InvalidNumberException` (1.x stored a number as given without its currency), see
  [casts with a currency column](#casts-with-a-currency-column).
- A numeric value assigned to a cast with a fixed currency must be an integer, a float or a numeric-string in decimal
  notation, a string such as `"1e2"` or a float `NAN` or `INF` throws `InvalidNumberException`. A float is rounded
  to the currency precision like by `Money::fromDecimal()` (1.x stored it as given). A cents cast does not accept
  a float (e.g. `150.0`), assign cents as an integer.
- With a fixed currency, an assigned decimal is normalized to the currency precision (`"12.3"` is stored as `"12.30"`
  for EUR) and `"12.345"` throws already when assigned.
- A cast definition with another argument after the storage than `serialize` (e.g. `Money::class . ':EUR,decimal,foo'`)
  throws `InvalidCastException`, 1.x ignored it.

See [assigning numeric values](docs/eloquent-casts.md#assigning-numeric-values).

The decimal in `fromJson()` must be a string or a JSON integer, a JSON number with a fractional part or an exponent
(e.g. `1e2`) throws `InvalidJsonException`, as it has already been rounded as a float. JSON written by `toJson()`
has the decimal as a string and is not affected:

<!-- docs-example: skip -->
```php
Money::fromJson('{"decimal":12.34,"currency":"EUR"}'); // throws InvalidJsonException, 1.x returned 12.34 EUR
Money::fromJson('{"decimal":1e2,"currency":"EUR"}'); // throws InvalidJsonException, 1.x returned 100.00 EUR
```

```php
Money::fromJson('{"decimal":"12.34","currency":"EUR"}'); // => 12.34 EUR
```

A trailing newline is no longer accepted: a currency code such as `"EUR\n"` throws `InvalidCurrencyException`,
an amount or cents such as `"12.34\n"` throw `InvalidNumberException` (1.x accepted them, `"12\n"` even gave
a decimal with the newline).

#### Casts with a currency column

An amount assigned to a cast with a currency column must be `Money`, which sets the amount and the currency column
together. 1.x stored a number as given, so its precision and the meaning of cents depended on the currency set
before or after it. Create the money from the number and the currency:

<!-- docs-example: skip -->
```php
// 1.x
$order->currency = 'EUR';
$order->price = '19.99';

// 2.x
$order->price = Money::fromDecimal('19.99', 'EUR'); // also sets $order->currency
```

### Changed results

`equals()` returns `false` for an amount in another currency instead of throwing `MoneyMismatchCurrencyException`.
The other comparisons still throw, `isSameCurrency()` tells whether the currencies are the same:

```php
Money::EUR('10.00')->equals(Money::USD('10.00')); // => false
Money::EUR('10.00')->isSameCurrency(Money::USD('10.00')); // => false
```

`ratioOf()` rounds the ratio half away from zero to 14 decimal places instead of truncating it and returns it
without trailing zeros (and without the decimal point for an integer). Code comparing the result as a string
has to be updated, numeric comparisons and `bc*` functions are not affected. To check an exact ratio such as 2/3,
use `isRatioOf()`:

```php
// 1.x: "0.55000000000000"
Money::EUR('5.50')->ratioOf(Money::EUR('10.00')); // => "0.55"
// 1.x: "0.66666666666666"
Money::EUR('2.00')->ratioOf(Money::EUR('3.00')); // => "0.66666666666667"
Money::EUR('2.00')->isRatioOf(Money::EUR('3.00'), 2, 3); // => true
```

`round()` with `RoundMode::Up` or `RoundMode::Down` rounds an amount smaller than a tenth of the rounding unit
(e.g. 0.05 EUR to whole euros) to the unit in the direction of the mode instead of to zero, as it already did
for larger amounts (0.50 EUR):

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;

// 1.x: 0.00 EUR
Money::EUR('0.05')->round(RoundMode::Up); // => 1.00 EUR
// 1.x: 0.00 EUR
Money::EUR('-0.05')->round(RoundMode::Down); // => -1.00 EUR
```

Floats are used with 15 significant digits, which a double carries reliably, and rounded half up to the currency
precision, instead of by their binary values, so halves are rounded consistently. A float whose binary value
is slightly below a half (e.g. `1.005` is `1.00499…`) is rounded up, a large float keeps the digits it was written
with (`1.0E+25`) and a float with more significant digits loses them (use a numeric-string for such values).
This applies to `fromDecimal()`, the constructor, `Money::EUR()` and the other currency methods and to floats read
by a decimal cast (e.g. from SQLite) or assigned to it with a fixed currency:

```php
// 1.x: 1.00 EUR
Money::fromDecimal(1.005, 'EUR'); // => 1.01 EUR
// 1.x: 2.67 EUR
Money::EUR(2.675); // => 2.68 EUR
// 1.x: 10000000000000000905969664.00 EUR
Money::EUR(1.0E+25); // => 10000000000000000000000000.00 EUR
// 1.x: 12345678901234.56 EUR
Money::EUR(12345678901234.56); // => 12345678901234.60 EUR
```

Large amounts are exact: integers beyond 2^53 given to `fromDecimal()` or `fromCents()` keep all their digits
and `toHumanReadable()` and `toHumanReadableAmount()` format the amount without converting it through a float:

```php
// 1.x: "€12,345,678,901,234,568.00"
Money::EUR('12345678901234567.89')->toHumanReadable(locale: 'en_US'); // => "€12,345,678,901,234,567.89"
```

### Rounding enums

`RoundMode` is a pure enum, so `->value`, `RoundMode::from()` and `RoundMode::tryFrom()` are no longer available
(the values were the rounding constants of `moneyphp/money`). Store and look up a mode by its name instead:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;

RoundMode::HalfEven->name; // => "HalfEven"
constant(RoundMode::class . '::HalfEven') === RoundMode::HalfEven; // => true
```

`RoundMode` has the new cases `TowardsZero`, `AwayFromZero` and `HalfOdd`, so a `match` over all its cases
without `default` has to handle them. The native `\RoundingMode` is converted by `RoundMode::fromNative()`,
see [arithmetic](docs/arithmetic.md).

Three cases of `RoundUnit` are renamed:

| 1.x                            | 2.x                           |
|--------------------------------|-------------------------------|
| `RoundUnit::TenThousandsCents` | `RoundUnit::TenThousandCents` |
| `RoundUnit::TenThousands`      | `RoundUnit::TenThousand`      |
| `RoundUnit::HundredThousands`  | `RoundUnit::HundredThousand`  |

### Contracts and custom implementations

This section applies to implementations of `JosefTraxler\LaravelMoney\Contracts` and subclasses of `Money`,
see [custom money class](docs/customization.md#custom-money-class) for how to write them.

The methods of `MoneyCalculator`, `MoneyFactory` and `MoneyJsonSerializable` that return money declare the native
return type `static` instead of `Money` (`add()`, `subtract()`, `multiply()`, `divide()`, `mod()`, `absolute()`,
`negative()`, `round()`, `fromDecimal()`, `fromCents()` and `fromJson()`). Change the return type in custom
implementations and in subclasses of `Money` that override these methods:

```diff
-public function add(Money ...$money): Money
+public function add(Money ...$money): static
```

#### New and changed methods

| Contract          | Change                                                                             | Provided by                                       |
|-------------------|------------------------------------------------------------------------------------|---------------------------------------------------|
| `MoneyFactory`    | new `zero()` and `fromHumanReadable()`                                             | `Traits\MoneyFactory`                             |
| `MoneyCalculator` | new static `sum()`, `min()`, `max()` and `avg()`                                   | `Traits\MoneyCalculator`                          |
| `MoneyCalculator` | new `isRatioOf()` and `isSameCurrency()`                                           | `Traits\MoneyCalculator`                          |
| `MoneyCalculator` | `multiply()` and `divide()` have a parameter `RoundMode $mode = RoundMode::HalfUp` | `Traits\MoneyCalculator`                          |
| `MoneyCalculator` | `multiply()` and `divide()` accept `int\|float\|string` instead of `int\|string`   | `Traits\MoneyCalculator`                          |
| `MoneyCalculator` | `multiply()` and `divide()` accept also a `Multiplier` (e.g. `Percent`)            | `Traits\MoneyCalculator`                          |
| `MoneyCalculator` | `allocate()` accepts `int\|float\|string ...$ratios` instead of `int ...$ratios`   | `Traits\MoneyCalculator`                          |
| `MoneyCalculator` | new `convertWithRate()` and `convertTo()`                                          | `Traits\MoneyCalculator`                          |
| `Money`           | extends `MoneyJsonSerializable` and `\Stringable`                                  | `Traits\MoneySerializable` and own `__toString()` |

Widen the parameter types in custom implementations too. Together with the parameter `$mode` and the return type
`static`, `multiply()` and `divide()` change from 1.x as follows:

```diff
-public function multiply(int|string $multiplier): Money
+public function multiply(int|float|string|Multiplier $multiplier, RoundMode $mode = RoundMode::HalfUp): static
-public function divide(int|string $divisor): Money
+public function divide(int|float|string|Multiplier $divisor, RoundMode $mode = RoundMode::HalfUp): static
```

`MoneyCalculator` is split by topic into the contracts `MoneyArithmetic`, `MoneyAllocation`, `MoneyConversion`
and `MoneyComparison`, which it extends, and `Traits\MoneyCalculator` into the traits of the same names, which it uses.
Implementations of `MoneyCalculator` and classes using its trait need no change, others can implement and use only
a part of it. Each of the traits requires `MoneyGettable` and `MoneyFactory`, `Traits\MoneyComparison` also
`MoneyArithmetic` for `sum()` and `avg()`.

### Internal API

Classes and methods marked `@internal` are meant only for the package and may change in any release:

- the named constructors of the exceptions ([renamed](#renamed-named-constructors) in 2.x) – to create an exception,
  e.g. in a test, use its constructor, e.g. `new InvalidNumberException('Invalid amount.')`,
- the classes in `JosefTraxler\LaravelMoney\Support` (`Assert` and the classes in `Support\Assertions`
  and `Calculator`),
- the casts created by `MoneyCastBuilder` (`Casts\MoneyCast` and `Casts\DecimalSerializedMoneyCast`) and the classes
  of the Livewire integration registered by the package (`MoneySynth` and `LivewireIntegrationServiceProvider`).

The internal `Support\Allocator` of 1.x is replaced by the public `Allocators\Allocator`, the default implementation
of the new contract `Contracts\Allocator`, which an application may replace (see
[Custom allocator](docs/arithmetic.md#custom-allocator)). `allocate()` and `allocateTo()` give the same results.

The exception classes and the interfaces `MoneyException` and `ZeroDivisorException` remain public API.

### Other changes

The constructor of `MoneyCastBuilder` has a new required parameter `normalizeValue`. Create the builder
by `AsMoney::inDecimal()` or `AsMoney::inCents()` instead of calling the constructor.
