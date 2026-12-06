# Arithmetic

- [Percentages](#percentages)
- [Division by zero](#division-by-zero)
- [Allocation](#allocation)

Money values support common arithmetic operations.

```php
$ten = Money::EUR('10.00');
$fiveFifty = Money::EUR('5.50');
$ten->add($fiveFifty); // => 15.50 EUR
$ten->subtract($fiveFifty); // => 4.50 EUR
$ten->multiply(2); // => 20.00 EUR
$ten->divide(2); // => 5.00 EUR
$ten->mod(Money::EUR('3.00')); // => 1.00 EUR
$fiveFifty->ratioOf($ten); // => "0.55"
Money::EUR('-10.00')->absolute(); // => 10.00 EUR
$ten->negative(); // => -10.00 EUR
```

Money is immutable, an operation returns a new value and keeps the original one. The operations returning a new value
(the arithmetic operations, `round()`, the [conversion](conversion.md) and the [allocation](#allocation), also through
`nullable()`) are marked by the attribute `#[\NoDiscard]`, so on PHP 8.5+ a discarded result, e.g. `$total->add($fee);`
instead of `$total = $total->add($fee);`, triggers a warning ending with "money is immutable, the operation returns
the result", which Laravel turns into an `ErrorException`.
PHPStan reports it on any PHP version (from level 2).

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

The multiplier and the divisor must be an integer, a float or a numeric-string in decimal notation (e.g. `"2.5"`),
other strings such as `"1e2"` throw `InvalidNumberException`, which extends `\InvalidArgumentException`.
A float, e.g. a rate or a quantity from a `float` cast or a form, is used with
[15 significant digits](creating-money.md#numeric-strings-are-recommended), not as its binary value (see there also
why not to calculate with floats before passing them). Unlike a float amount, it is not rounded to the precision,
the exact result is rounded only once to minor units. Small and large floats are written out without an exponent
(`0.0000001` for `1.0E-7`). `NAN` and `INF` throw `InvalidNumberException`:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;

Money::EUR('10.00')->multiply(1.5); // => 15.00 EUR
// the float 1.005 is 1.00499… in binary, but it is used as 1.005
Money::EUR('1.00')->multiply(1.005); // => 1.01 EUR
// the float 0.07 is 0.0700000000000000066… in binary, but rounding up does not add a cent
Money::EUR('10.00')->multiply(0.07, RoundMode::Up); // => 0.70 EUR
Money::EUR('0.01')->divide(1e-7); // => 100000.00 EUR
Money::EUR('0.01')->multiply(1.25e14); // => 1250000000000.00 EUR
```

The results are the same as those of `moneyphp/money` with `BcMathCalculator` (which has no rounding
towards zero and away from zero), except that `round()` rounds amounts smaller than the rounding unit up
and down to the unit instead of to zero.
`mod()` returns the remainder with the sign of the dividend and `ratioOf()` returns a numeric-string
rounded half away from zero to 14 decimal places, without trailing zeros and without the decimal point
when nothing remains after it (e.g. `"0.55"`, `"1"` or `"0.66666666666667"` for 2/3).
Both accept only an amount in the same currency, otherwise they throw `MoneyMismatchCurrencyException`.

`isRatioOf()` tells whether the amount is exactly a given share of another amount, given by a numerator
and a denominator. It compares `amount × denominator` with `total × numerator` in minor units without
division and rounding, so also ratios that `ratioOf()` rounds, such as 2/3, are compared exactly:

```php
Money::EUR('2.00')->isRatioOf(Money::EUR('3.00'), 2, 3); // => true
Money::EUR('2.00')->isRatioOf(Money::EUR('3.00'), 1, '1.5'); // => true
Money::EUR('5.50')->isRatioOf(Money::EUR('10.00'), '0.55', 1); // => true
Money::EUR('0.67')->isRatioOf(Money::EUR('1.00'), 2, 3); // => false
Money::EUR('-2.00')->isRatioOf(Money::EUR('3.00'), 2, -3); // => true
Money::EUR('5.50')->isRatioOf(Money::EUR('10.00'), 0.55, 1); // => true
```

The numerator and the denominator, like the multiplier, must be an integer, a float or a numeric-string in decimal
notation, otherwise `isRatioOf()` throws `InvalidNumberException`. A float is used with 15 significant digits
without further rounding, as in `multiply()`, so e.g. `0.55` is the ratio of `5.50` to `10.00`, although its binary
value is `0.55000000000000004…`. Like `ratioOf()`, it accepts only an amount in the same currency.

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

## Percentages

`multiply()` and `divide()` also accept a `Percent`, e.g. a VAT rate or a discount stored in percent. Its multiplier
is calculated exactly (`8.1 %` is `0.081`), so the result is rounded only once to minor units, by the mode
as with a number:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Percent;

$price = Money::EUR('100.00');
$price->multiply(new Percent('21')); // => 21.00 EUR
$price->multiply(new Percent('121')); // => 121.00 EUR
Money::EUR('121.00')->divide(new Percent('121')); // => 100.00 EUR
Money::EUR('100.00')->divide(new Percent('121'), RoundMode::Up); // => 82.65 EUR
// exactly 0.72495, multiply('8.1')->divide(100) would round 72.495 to 72.50 and then 0.725 to 0.73
Money::CHF('8.95')->multiply(new Percent('8.1')); // => 0.72 CHF
```

The percentage is checked when it is created, like a multiplier: it must be an integer, a float or a numeric-string
in decimal notation, otherwise `InvalidNumberException` is thrown. A float is used with 15 significant digits,
as in `multiply()`. Zero and negative percentages are accepted as numbers are, so dividing by zero percent throws
`DivisionByZeroException`. As `divide()` ignores digits beyond 14 decimal places of the divisor, a percentage
with non-zero digits only beyond 12 decimal places (e.g. `"0.0000000000001"`) is zero too
(see [division by zero](#division-by-zero)).

`getPercent()` returns the percentage in decimal notation with its decimal places, e.g. to show the rate:

```php
use JosefTraxler\LaravelMoney\Percent;

(new Percent('8.1'))->getPercent(); // => "8.1"
(new Percent('.5'))->getPercent(); // => "0.5"
(new Percent(21))->getPercent(); // => "21"
```

`Percent` implements the contract `JosefTraxler\LaravelMoney\Contracts\Multiplier`, whose `getMultiplier()` returns
the exact multiplier as a numeric-string. Another value object, e.g. a rate in per mille, can implement it to be
accepted by `multiply()` and `divide()` too, its multiplier is checked as a number given to them.

## Division by zero

`divide()`, `mod()` and `ratioOf()` throw `DivisionByZeroException` for a zero divisor (`divide()` ignores
digits beyond 14 decimal places, so e.g. `"0.000000000000001"` is zero too), `isRatioOf()` for a zero total
or a zero denominator (compared with all its decimal places, as the ratio is compared exactly). All exceptions
thrown when a result is undefined because of division by zero – including `NoRatiosException`,
`ZeroRatiosSumException` and `ZeroPartsException` from [allocation](#allocation) – implement
the `ZeroDivisorException` interface, so a zero divisor, which is often an ordinary state of the data,
can be handled without hiding other errors:

<!-- docs-example: skip -->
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

<!-- docs-example: skip -->
```php
$share = $part->nullable()->ratioOf($total) ?? '-';
$parts = $budget->nullable()->allocate(...$ratios) ?? [];
```

Only `ratioOf()`, `isRatioOf()`, `divide()`, `mod()`, `allocate()` and `allocateTo()` can be called through `nullable()`.
Other errors still throw, e.g. `MoneyMismatchCurrencyException` or `MoneyAllocationException` for a negative ratio.

## Allocation

`divide()` rounds the result on its own, so splitting an amount into parts this way can lose minor units
(e.g. `0.05 USD` divided by 3 gives three times `0.01`). Use `allocate()` or `allocateTo()` instead –
the parts always add up exactly to the original amount and keep its currency.

```php
// split by ratios (non-negative integers, floats or decimal numeric-strings), the parts are returned in the order of the ratios
[$first, $second] = Money::USD('0.10')->allocate(1, 2); // => [0.03 USD, 0.07 USD]
// e.g. by cubic metres read from meters
Money::USD('100')->allocate('12.345', '7.655'); // => [61.73 USD, 38.27 USD]
Money::USD('100')->allocate(12.345, 7.655); // => [61.73 USD, 38.27 USD]
$ratios = [3, 1];
Money::USD('100')->allocate(...$ratios); // => [75.00 USD, 25.00 USD]
// see the note below
Money::USD('-0.05')->allocate(1, 1, 1); // => [-0.02 USD, -0.02 USD, -0.01 USD]

// split into n equal parts
Money::USD('0.05')->allocateTo(3); // => [0.02 USD, 0.02 USD, 0.01 USD]
```

Leftover minor units are given by the [allocator](#custom-allocator) to the parts with the largest fraction cut off
by rounding down, on equal fractions to the first parts. Negative amounts are split as a mirror image of positive
ones, so refunding an allocated amount gives each part back exactly what it got. This differs from `moneyphp/money`,
which splits `-0.05` into three parts as `-0.01, -0.02, -0.02`.
A zero ratio gives a zero part, but at least one ratio must be positive. Decimal ratios are calculated exactly
with all their decimal places and must be in decimal notation, otherwise they throw `InvalidNumberException`
(as in [`multiply()` and `divide()`](#arithmetic)). A float ratio is used with 15 significant digits without
further rounding, as in `multiply()`, `NAN` and `INF` throw `InvalidNumberException`. To keep the keys of an array
of ratios, combine the keys with the result: `array_combine(array_keys($ratios), $money->allocate(...$ratios))`.
A negative ratio or `allocateTo()` with a negative `n` throw `MoneyAllocationException`, which extends
`\InvalidArgumentException`. Calling `allocate()` without any ratio (e.g. with ratios from an empty data set)
throws its subclass `NoRatiosException`, calling it with all ratios zero throws `ZeroRatiosSumException`
and calling `allocateTo(0)` throws `ZeroPartsException` (all implement [`ZeroDivisorException`](#division-by-zero)),
so they can be caught separately, e.g. to split the amount equally instead:

<!-- docs-example: skip -->
```php
try {
    $parts = $money->allocate(...$ratios);
} catch (NoRatiosException) {
    $parts = [];
} catch (ZeroRatiosSumException) {
    $parts = $money->allocateTo(count($ratios));
}
```

### Custom allocator

The parts are split by the allocator bound to `JosefTraxler\LaravelMoney\Contracts\Allocator`. An application
that gives the leftover minor units by another rule (e.g. to the last installment) binds its own allocator
in the `register()` method of its `AppServiceProvider`, e.g. `$this->app->singleton(Allocator::class, LastPartAllocator::class);`.
It may implement the contract or extend the default `JosefTraxler\LaravelMoney\Allocators\Allocator`:

```php
use JosefTraxler\LaravelMoney\Allocators\Allocator as DefaultAllocator;

// on equal fractions the leftover goes to the last parts (e.g. equal installments),
// e.g. Money::EUR('100.00')->allocateTo(3) gives [33.33 EUR, 33.33 EUR, 33.34 EUR]
class LastPartAllocator extends DefaultAllocator
{
    public function allocate(string $cents, array $ratios): array
    {
        return array_reverse(parent::allocate($cents, array_reverse($ratios)));
    }
}

(new LastPartAllocator())->allocate('10000', ['1', '1', '1']); // => ['3333', '3333', '3334']
```

The allocator gets the amount in cents and the ratios already validated as numeric-strings (`allocateTo()` gives it
`n` equal ratios). Its result is checked, so it cannot lose or create money: the parts must be a list of cents
as numeric-strings without a decimal point, one for each ratio, that add up to the amount, otherwise
`MoneyAllocationException` is thrown. See [customization](customization.md) for the other services an application
may replace.

---

[Documentation](README.md) · Next: [Conversion](conversion.md)
