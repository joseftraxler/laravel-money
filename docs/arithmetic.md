# Arithmetic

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
A float, e.g. a rate or a quantity from a `float` cast or a form, is used as the number it represents, i.e. the shortest
decimal number that converts back to the same float (`1.005`, `0.30000000000000004`), not as its binary value.
Unlike a float amount, it is not rounded, the exact result is rounded only once to minor units. Small and large
floats are used with all their digits (`0.0000001` for `1.0E-7`), which a cast to a string would write
with an exponent or round. `NAN` and `INF` throw `InvalidNumberException`. With the modes rounding in one
direction (`Up`, `Down`, `AwayFromZero`, `TowardsZero`), pass a calculated value as a numeric-string or round
the float first, its representation error would otherwise move the result by a whole minor unit:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;

Money::EUR('10.00')->multiply(1.5); // => 15.00 EUR
// the float 1.005 is 1.00499… in binary, but it is used as 1.005
Money::EUR('1.00')->multiply(1.005); // => 1.01 EUR
// the float 0.1 + 0.2 is 0.30000000000000004, so the product 0.015000000000000002 is just above the half
Money::EUR('0.05')->multiply(0.1 + 0.2, RoundMode::HalfDown); // => 0.02 EUR
Money::EUR('0.05')->multiply('0.3', RoundMode::HalfDown); // => 0.01 EUR
// rounding in one direction moves such a result by a whole cent
Money::EUR('10.00')->multiply(0.1 + 0.2, RoundMode::Up); // => 3.01 EUR
Money::EUR('10.00')->multiply('0.3', RoundMode::Up); // => 3.00 EUR
Money::EUR('0.01')->divide(1e-7); // => 100000.00 EUR
Money::EUR('0.01')->multiply(1.2345678901234567e14); // => 1234567890123.46 EUR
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
Money::EUR('0.03')->isRatioOf(Money::EUR('0.10'), 0.1 + 0.2, 1); // => false
```

The numerator and the denominator, like the multiplier, must be an integer, a float or a numeric-string in decimal
notation, otherwise `isRatioOf()` throws `InvalidNumberException`. A float is compared as the number it represents
without rounding, as in `multiply()`, so e.g. `0.55` is the ratio of `5.50` to `10.00`, while `0.1 + 0.2`
(`0.30000000000000004`) is not the ratio of `0.03` to `0.10`. Like `ratioOf()`, it accepts only an amount
in the same currency.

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

Leftover minor units are given to the parts with the largest fraction cut off by rounding down, on equal fractions
to the first parts. Negative amounts are split as a mirror image of positive ones, so refunding an allocated amount
gives each part back exactly what it got. This differs from `moneyphp/money`, which splits `-0.05` into three parts
as `-0.01, -0.02, -0.02`.
A zero ratio gives a zero part, but at least one ratio must be positive. Decimal ratios are calculated exactly
with all their decimal places and must be in decimal notation, otherwise they throw `InvalidNumberException`
(as in [`multiply()` and `divide()`](#arithmetic)). A float ratio is used as the number it represents without
rounding, as in `multiply()`, `NAN` and `INF` throw `InvalidNumberException`. To keep the keys of an array of ratios,
combine the keys with the result: `array_combine(array_keys($ratios), $money->allocate(...$ratios))`.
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

---

[Documentation](README.md) · Next: [Comparisons and aggregation](comparisons-and-aggregation.md)
