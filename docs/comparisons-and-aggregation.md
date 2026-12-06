# Comparisons and aggregation

- [Comparisons](#comparisons)
- [Aggregation](#aggregation)
  - [Collections](#collections)
  - [Queries](#queries)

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

// a default for an empty collection, money or a currency code meaning zero in it
collect()->sumMoney(default: 'EUR'); // => 0.00 EUR
collect()->maxMoney(default: Money::EUR('5.00')); // => 5.00 EUR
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
of an empty result does not have to be known in advance, or the default given by `default:` (money, returned as it is,
or a currency code or an instance of `Currencyable`, meaning zero in the currency). The default is created even
when there is money to aggregate, so an invalid currency code throws `InvalidCurrencyException` always. `null` values (e.g. of a nullable cast), also those
given by the key or the callback, are skipped. The callback gets an item and its key as in `Collection::sum()`,
but the keys of the collection are not passed to `Money::sum()`, `min()`, `max()` and `avg()` (they would be unpacked
as named arguments). Otherwise they work as `Money::sum()`, `min()`, `max()` and `avg()`, so `avgMoney()` averages
only the amounts that are not `null`.

### Queries

The Eloquent builder gets the macros `sumMoney()`, `minMoney()`, `maxMoney()` and `avgMoney()`
too, which aggregate a money column of the query in SQL without loading the models and create money by the money cast
of the column:

<!-- docs-example: skip -->
```php
Invoice::query()->whereYear('issued_at', 2026)->sumMoney('price'); // => Money in the currency of the cast
Invoice::query()->where('customer_id', $customerId)->avgMoney('price', default: 'EUR');
```

They take the name of the attribute with the money cast and the same default as the macros of collections, without
a default they return `null` for no money. Each of them runs a single query, so e.g. the sum and the number of amounts
of `avgMoney()` are of the same state of the table. The aggregate is read by the cast as a value of the column: in the fixed
currency or the default currency of the cast, as cents for a cast in cents, a float (e.g. of SQLite, which stores
a decimal column as a float) rounded to the precision of the currency. `avgMoney()` divides the sum by the number
of amounts as `Money::avg()` does, so it rounds half up to minor units. The order and the selected columns of the query
do not apply to the aggregate.

They throw:

- `InvalidCastException` for an attribute without a money cast,
- `MoneyMismatchCurrencyException` for a default in another currency than the fixed (or default) currency of the cast,
  also when there is money to aggregate,
- `UnsupportedQueryException` for a query with `groupBy()`, `having()` or `union()`, whose aggregate would not be
  a single amount, or with `distinct()`, `limit()` or `offset()`, which SQL would apply to the single row
  of the aggregate instead of the amounts (e.g. the sum of all the rows instead of the latest ten); aggregate each group
  by its own query or the collection of the results (e.g. `->latest()->limit(10)->get()->sumMoney('price')`) instead.

For a cast with a currency column, the query is grouped by the currency column and only the rows with an amount
and a currency are aggregated (the cast reads the others as `null`). The groups are merged by the currency read
by the cast (e.g. `eur` and `EUR` are the same currency), so all the amounts must be in the same currency, otherwise
the macros throw `MoneyMismatchCurrencyException`. The default of such a cast may be in any currency. To aggregate
more currencies, aggregate each of them by its own query, e.g. `Invoice::query()->where('currency', 'EUR')->sumMoney('price')`.

Macros are registered at runtime, so tools need to see the booted application to know them:
[Larastan](https://github.com/larastan/larastan) recognizes them for PHPStan, and
[Laravel IDE Helper](https://github.com/barryvdh/laravel-ide-helper) (`php artisan ide-helper:generate`)
makes IDEs autocomplete them.

---

[Documentation](README.md) · Next: [Formatting](formatting.md)
