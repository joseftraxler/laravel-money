# Upgrade guide

## Upgrading from 1.x to 2.x

Most applications only need to update the dependencies, make sure that the amounts they pass to the package have
no non-zero digits beyond the currency precision and assign `Money` instead of a number to casts with a currency column.
The other changes affect less common usage, custom implementations of the contracts and the internal API.

| Change                                                                        | Affects                                                                        | Likelihood of impact |
|-------------------------------------------------------------------------------|--------------------------------------------------------------------------------|----------------------|
| [Requirements](#requirements)                                                 | every application                                                              | High                 |
| [Stricter input](#stricter-input)                                             | amounts with more decimal places than the currency, cents and cast values      | High                 |
| [Casts with a currency column](#casts-with-a-currency-column)                 | numbers assigned to a cast with a currency column                              | High                 |
| [Changed results](#changed-results)                                           | `equals()`, `ratioOf()`, `round()` up or down, floats and large amounts        | Medium               |
| [Exceptions](#exceptions)                                                     | catching `\JsonException` or `\ValueError`, named constructors of exceptions   | Low                  |
| [Rounding enums](#rounding-enums)                                             | stored `RoundMode` values, `match` over `RoundMode`, renamed `RoundUnit` cases | Low                  |
| [Discarded results](#discarded-results)                                       | operations whose result is discarded, on PHP 8.5+                              | Low                  |
| [Contracts and custom implementations](#contracts-and-custom-implementations) | implementations of the contracts and subclasses of `Money`                     | Low                  |
| [Static methods of the contracts](#static-methods-of-the-contracts)           | static methods called through a contract, implementations of the contracts     | Low                  |
| [Internal API](#internal-api)                                                 | code using classes and methods marked `@internal`                              | Low                  |
| [Other changes](#other-changes)                                               | code calling the constructor of `MoneyCastBuilder`                             | Low                  |

See also [what's new in 2.x](#whats-new-in-2x).

The examples show the code before and after the upgrade as a diff, a changed result of the same code is written
in a comment `// 1.x: …` above it.

### Requirements

**Likelihood of impact: High.** Every application has to update the package.

`moneyphp/money` is no longer installed with the package, the arithmetic is implemented with `bcmath` directly.
Its classes are in the namespace `Money\`, find out whether your application uses them:

```bash
grep -rnE '^use Money\\' app
```

Update the package, an application using `moneyphp/money` itself requires it in the same command, otherwise Composer
removes it:

```bash
composer require joseftraxler/laravel-money:^2.0
# or with moneyphp/money used by the application
composer require joseftraxler/laravel-money:^2.0 moneyphp/money
```

The package requires PHP 8.4+ with the `bcmath` and `intl` extensions and Laravel 12.26.1+ or 13
(the constraints are `^8.4` and `^12.26.1 || ^13.0` instead of `>=8.4` and `>=12`).

### Stricter input

**Likelihood of impact: High.** Affects applications that create money from amounts with more decimal places than
the currency precision (e.g. from imports or other systems), store cents in a `DECIMAL` column or assign numbers
to money casts.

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
// 1.x: 19.99 EUR
Money::fromDecimal('19.995', 'EUR'); // throws InvalidNumberException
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

See [assigning numeric values](docs/eloquent-casts.md#assigning-numeric-values). Check the column types and the values
assigned to the casts found by:

```bash
grep -rnE "Money::class|AsMoney::" app
```

The decimal in `fromJson()` must be a string or a JSON integer, a JSON number with a fractional part or an exponent
(e.g. `1e2`) throws `InvalidJsonException`, as it has already been rounded as a float. JSON written by `toJson()`
has the decimal as a string and is not affected:

<!-- docs-example: skip -->
```php
// 1.x: 12.34 EUR
Money::fromJson('{"decimal":12.34,"currency":"EUR"}'); // throws InvalidJsonException
// 1.x: 100.00 EUR
Money::fromJson('{"decimal":1e2,"currency":"EUR"}'); // throws InvalidJsonException
```

```php
Money::fromJson('{"decimal":"12.34","currency":"EUR"}'); // => 12.34 EUR
```

A trailing newline is no longer accepted: a currency code such as `"EUR\n"` throws `InvalidCurrencyException`,
an amount or cents such as `"12.34\n"` throw `InvalidNumberException` (1.x accepted them, `"12\n"` even gave
a decimal with the newline).

### Casts with a currency column

**Likelihood of impact: High.** Affects models that assign a number to a money attribute whose currency is read
from another column.

An amount assigned to a cast with a currency column must be `Money`, which sets the amount and the currency column
together. 1.x stored a number as given, so its precision and the meaning of cents depended on the currency set
before or after it. Create the money from the number and the currency:

```diff
-$order->currency = 'EUR';
-$order->price = '19.99';
+$order->price = Money::fromDecimal('19.99', 'EUR'); // also sets $order->currency
```

The casts with a currency column are found by:

```bash
grep -rnE "Money::class *\. *':[a-z_]|withCurrencyColumn\(" app
```

### Changed results

**Likelihood of impact: Medium.** Affects code that compares amounts in different currencies by `equals()`, compares
the result of `ratioOf()` as a string, rounds small amounts up or down by `round()` or creates money from floats
or very large amounts.

`equals()` returns `false` for an amount in another currency instead of throwing `MoneyMismatchCurrencyException`.
The other comparisons still throw, `isSameCurrency()` tells whether the currencies are the same:

```php
// 1.x: throws MoneyMismatchCurrencyException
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

The calls of `ratioOf()` and the uses of the modes `Up` and `Down` are found by:

```bash
grep -rnE 'ratioOf\(|RoundMode::(Up|Down)\b' app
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

### Exceptions

**Likelihood of impact: Low.** Affects code that catches `\JsonException` or `\ValueError` thrown by the package,
extends `MoneyMismatchCurrencyException` or calls the named constructors of the exceptions (e.g. in tests).

All exceptions thrown by the package now implement `MoneyException`, see [exceptions](docs/exceptions.md).
The new exception classes extend the same PHP exceptions as the ones thrown before, so `catch (\InvalidArgumentException)`,
`catch (\UnexpectedValueException)` and `catch (\BadMethodCallException)` keep working. Update the code that catches
`\JsonException` from `fromJson()` or `\ValueError` from `multiply()` and `divide()`, and prefer catching
the specific exceptions of the package:

```diff
+use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
+
 try {
     $money = Money::fromJson($json);
-} catch (\JsonException $e) {
+} catch (InvalidJsonException $e) {
```

`MoneyMismatchCurrencyException` is `final`, so it can no longer be extended.

The code catching the PHP exceptions or extending `MoneyMismatchCurrencyException` is found by the first command,
the calls of the [renamed named constructors](#renamed-named-constructors) by the second one:

```bash
grep -rnE '\b(JsonException|ValueError)\b|extends MoneyMismatchCurrencyException' app tests
grep -rnE '(DivisionByZero|MoneyAllocation|MoneyMismatchCurrency|NoRatios|ZeroParts|ZeroRatiosSum)Exception::' app tests
```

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

### Rounding enums

**Likelihood of impact: Low.** Affects code that stores or looks up `RoundMode` by its value, matches all its cases
or uses the renamed cases of `RoundUnit`.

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

The lookups of `RoundMode` and the renamed cases of `RoundUnit` are found by (a `->value` of a mode in a variable
and a `match` have to be checked by hand or by static analysis):

```bash
grep -rnE 'RoundMode::(from|tryFrom)\(|RoundUnit::(TenThousandsCents|TenThousands|HundredThousands)\b' app
```

### Discarded results

**Likelihood of impact: Low.** Affects code that calls an operation without using its result, on PHP 8.5+.

The operations returning a new value (`add()`, `subtract()`, `multiply()`, `divide()`, `mod()`, `absolute()`,
`negative()`, `round()`, `convertTo()`, `convertWithRate()`, `allocate()` and `allocateTo()`, also through
`nullable()`) are marked by `#[\NoDiscard]`. Money is immutable, so such code was always a bug, the result was silently
lost. On PHP 8.5+, a discarded result triggers a warning, which Laravel turns into an `ErrorException` in every
environment including production:

```diff
-$total->add($fee);
+$total = $total->add($fee);
```

A grep cannot tell a discarded result from a used one, but PHPStan reports it on any PHP version from level 2
(`method.resultDiscarded`). A test that calls an operation only to expect an exception has to use its result,
e.g. assign it to a variable (the cast `(void)` is a syntax error on PHP 8.4).

Attributes are not inherited, so a subclass of `Money` overriding an operation has to declare `#[\NoDiscard]` itself,
see [custom money class](docs/customization.md#custom-money-class).

### Contracts and custom implementations

**Likelihood of impact: Low.** Affects classes that implement the contracts of the package or extend `Money`.

This section applies to implementations of `JosefTraxler\LaravelMoney\Contracts` and subclasses of `Money`,
see [custom money class](docs/customization.md#custom-money-class) for how to write them. They are found
by the imports of the money contracts and the traits of the package and by the subclasses of `Money`:

```bash
grep -rnE 'LaravelMoney\\(Contracts\\Money[A-Za-z]*|Traits\\)|extends Money\b' app
```

The methods of `MoneyCalculator` and `MoneyFactory` that return money declare the native return type `static`
instead of `Money` (`add()`, `subtract()`, `multiply()`, `divide()`, `mod()`, `absolute()`, `negative()`, `round()`,
`fromDecimal()` and `fromCents()`), as does `fromJson()` of `Traits\MoneySerializable`, which is no longer
in the contract (see [static methods of the contracts](#static-methods-of-the-contracts)). Change the return type
in custom implementations and in subclasses of `Money` that override these methods:

```diff
-public function add(Money ...$money): Money
+public function add(Money ...$money): static
```

#### New and changed methods

| Contract          | Change                                                                             | Provided by                                       |
|-------------------|------------------------------------------------------------------------------------|---------------------------------------------------|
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

### Static methods of the contracts

**Likelihood of impact: Low.** Affects code that calls a static method of money other than `fromDecimal()`
and `fromCents()` on a class given by the type of a contract and implementations of the contracts.

The contracts declare only the static methods the package needs to create any implementation by its class name:
`MoneyFactory::fromDecimal()` and `fromCents()` (and `MoneyCastable::castUsing()`, which `Castable` requires).
`MoneyJsonSerializable::fromJson()` of 1.x is removed from the contract, as are `zero()` and `fromHumanReadable()`
of `MoneyFactory` and the static `sum()`, `min()`, `max()` and `avg()` of `MoneyComparison`, which the pre-releases
of 2.0 added. They stay in the traits of the package (`Traits\MoneySerializable`, `Traits\MoneyFactory`
and `Traits\MoneyComparison`), so calling them on `Money`, its subclasses and classes using the traits does not change.
New static methods (e.g. [`tryFromDecimal()` and `tryFromHumanReadable()`](docs/creating-money.md#null-for-an-invalid-amount))
are added only to the traits, so that they do not break custom implementations.

Code that calls them on a class given by a contract type, e.g. `$class::fromJson($json)` with
`class-string<MoneyJsonSerializable>` or `$class::zero($currency)` with `class-string<Contracts\Money>`, fails
for an implementation without them, PHPStan reports it as a call to an undefined method. Call them on `Money`
(or narrow the type to your class), or create the money by `fromDecimal()` or `fromCents()` of the class:

```diff
 /** @param class-string<Contracts\Money> $class */
-$zero = $class::zero($currency);
+$zero = $class::fromDecimal('0', $currency);
```

The calls on a class in a variable are found by:

```bash
grep -rnE '\$[A-Za-z_]+::(fromJson|fromHumanReadable|zero|sum|min|max|avg)\(' app
```

Custom implementations of the contracts do not have to implement these methods any more, they may keep them.

### Internal API

**Likelihood of impact: Low.** Affects code that uses classes or methods marked `@internal`, e.g. in tests.

Classes and methods marked `@internal` are meant only for the package and may change in any release:

- the named constructors of the exceptions ([renamed](#renamed-named-constructors) in 2.x) – to create an exception,
  e.g. in a test, use its constructor, e.g. `new InvalidNumberException('Invalid amount.')`,
- the classes in `JosefTraxler\LaravelMoney\Support` (`Assert`, `Calculator`, `FloatConverter`, `Iso4217`,
  `Messages`, `MoneyCastDefinition`, `MoneyInstance` and the classes in `Support\Assertions` and `Support\Rules`),
- the casts created by `MoneyCastBuilder` (`Casts\MoneyCast` and `Casts\DecimalSerializedMoneyCast`) and the classes
  of the Livewire integration registered by the package (`MoneySynth`, `LivewireIntegrationServiceProvider`
  and `Assertions\Meta`) and of the Filament integration used by `MoneyInput` (`MoneyStateCast`,
  `MoneyInputModel`, `LocalizedMoneyAmount` and `CurrencyWithPrecision`),
- the methods `NullableMoney::of()` (use `nullable()`), `MoneyFormatter::humanReadableDecimal()`,
  `MoneyAmount::fromParameters()` and `MoneyAmount::failure()` and the constructor of `FieldReference`
  (created by `MoneyAmount::field()`),
- the method `RoundUnit::toCentsUnit()`, public in 1.x – pass the unit to `round()` instead.

The internal `Support\Allocator` of 1.x is replaced by the public `Allocators\Allocator`, the default implementation
of the new contract `Contracts\Allocator`, which an application may replace (see
[Custom allocator](docs/arithmetic.md#custom-allocator)). `allocate()` and `allocateTo()` give the same results.

The exception classes and the interfaces `MoneyException` and `ZeroDivisorException` remain public API.

The internal classes, `NullableMoney::of()` and `toCentsUnit()` are found by:

```bash
grep -rnE 'LaravelMoney\\(Support|Integrations\\(Livewire|Filament\\(MoneyStateCast|MoneyInputModel|LocalizedMoneyAmount|CurrencyWithPrecision)\b)|Casts\\(Money|DecimalSerializedMoney)Cast)\b|NullableMoney::of\(|->toCentsUnit\(' app tests
```

### Other changes

**Likelihood of impact: Low.** Affects code that creates a `MoneyCastBuilder` by its constructor.

The constructor of `MoneyCastBuilder` has a new required parameter `normalizeValue`. Create the builder
by `AsMoney::inDecimal()` or `AsMoney::inCents()` instead of calling the constructor. The calls are found by:

```bash
grep -rn 'new MoneyCastBuilder' app
```

### What's new in 2.x

- [Validation](docs/validation.md) – the `money` rule for amounts by the precision of their currency with exact
  comparisons and translated messages, and money from the request by
  [`$request->money()`](docs/validation.md#creating-money-from-the-request)
- [Livewire](docs/integrations/livewire.md) – a synthesizer for money as a property of a component
- [Filament](docs/integrations/filament.md) – `MoneyInput`, a form field of money for Filament 5 with a localized
  input, the currency of the model cast and comparisons, and `MoneyInput::moneyOf()` for
  [computed fields](docs/integrations/filament.md#computed-fields)
- [Conversion](docs/conversion.md) – `convertWithRate()` by a rate and `convertTo()` by an exchange rate provider
  of the application
- [Percentages](docs/arithmetic.md#percentages) – `multiply()` and `divide()` by a `Percent`
- [Rounding](docs/arithmetic.md) – a rounding mode for `multiply()` and `divide()`, the new modes `TowardsZero`,
  `AwayFromZero` and `HalfOdd` and `RoundMode::fromNative()`, float multipliers and divisors and `isRatioOf()`
- [Allocation](docs/arithmetic.md#allocation) – decimal and float ratios
- [Discarded results](docs/arithmetic.md) – PHP 8.5+ and PHPStan report a discarded result of an operation
  by `#[\NoDiscard]`
- [Creating money](docs/creating-money.md) – from [localized amounts](docs/creating-money.md#from-a-localized-amount)
  by `Money::fromHumanReadable()`, [zero](docs/creating-money.md#zero) by `Money::zero()` and
  [`null` for an invalid amount](docs/creating-money.md#null-for-an-invalid-amount) by `Money::tryFromDecimal()`
  and `Money::tryFromHumanReadable()`
- [Aggregation](docs/comparisons-and-aggregation.md#aggregation) – `Money::sum()`, `min()`, `max()`, `avg()`,
  `isSameCurrency()` and the [collection macros](docs/comparisons-and-aggregation.md#collections) `sumMoney()`,
  `minMoney()`, `maxMoney()` and `avgMoney()`
- [Serializing casts to the decimal](docs/eloquent-casts.md#serializing-to-the-decimal) – the option `serialize`
  and `serializedAsDecimal()` of `AsMoney`
- [Customization](docs/customization.md) – a replaceable [parser](docs/customization.md#parser),
  [allocator](docs/customization.md#allocator) and
  [exchange rate provider](docs/customization.md#exchange-rate-provider)
- [Exceptions](docs/exceptions.md) – specific exceptions implementing `MoneyException` for all errors
