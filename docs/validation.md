# Validation

- [The money rule](#the-money-rule)
- [Fixed currency](#fixed-currency)
- [Currency from another field](#currency-from-another-field)
- [Validating the currency](#validating-the-currency)
- [Comparing the amount](#comparing-the-amount)
- [Comparing with another field](#comparing-with-another-field)
- [Required and nullable](#required-and-nullable)
- [Creating money from the request](#creating-money-from-the-request)
- [Localized input](#localized-input)
- [Arrays and nested data](#arrays-and-nested-data)
- [Livewire and Filament](#livewire-and-filament)
- [Messages and translations](#messages-and-translations)

`Money::fromDecimal()` and the [money casts](eloquent-casts.md) throw `InvalidNumberException` for an amount with more
decimal places than the [precision of its currency](getting-started.md#currency-precision) (`"19.999"` for EUR)
or for an amount that is not a number in decimal notation, so a form without a matching validation ends
with a server error. The validation rule `money` checks the amount by the precision of its currency from
the configuration and compares it with bounds, the user gets a message at the field and an amount that passes
is accepted by `Money::fromDecimal()` as it is, without rounding. `$request->money()` then
[creates the money](#creating-money-from-the-request) from the validated request.

## The money rule

The rule has a string and an object notation with the same check (they differ only in
[asterisks in the currency field](#arrays-and-nested-data)). The string notation reads its first parameter
as a [money cast](eloquent-casts.md) does: a three-letter uppercase code is a fixed currency, another value
is the field with the currency and without it the currency is the default one from the configuration
(`default_currency`). [Comparisons](#comparing-the-amount) follow as `name:bound`.

| String                        | Object                                                | Currency                   |
|-------------------------------|-------------------------------------------------------|----------------------------|
| `'money:EUR'`                 | `MoneyAmount::currency('EUR')`                        | a fixed currency           |
| `'money:paid_currency'`       | `MoneyAmount::currencyField('paid_currency')`         | the value of another field |
| `'money'`                     | `MoneyAmount::defaultCurrency()`                      | the default currency       |
| `'money:EUR,gt:0,max:10000'`  | `MoneyAmount::currency('EUR')->gt(0)->max(10000)`     | a fixed currency           |
| `'money:gt:0'`                | `MoneyAmount::defaultCurrency()->gt(0)`               | the default currency       |
| `'money:EUR,lte:total'`       | `MoneyAmount::currency('EUR')->lte(MoneyAmount::field('total'))` | a fixed currency, compared with another field |
| `'money:EUR,locale:de'`       | `MoneyAmount::currency('EUR')->locale('de')`          | a fixed currency, an amount [in the format of a locale](#localized-input) |

The string notation is the shortest in Laravel rules, the object (`JosefTraxler\LaravelMoney\Rules\MoneyAmount`)
fits a currency known only at runtime, e.g. a `Currencyable` enum or the state of another field in Filament.
Without a default currency, `'money'` and `MoneyAmount::defaultCurrency()` throw `InvalidConfigurationException`.

The amount passes as

- an integer,
- a numeric-string in decimal notation (`"19.99"`, `"-5"`, `"19.9900"` – zeros beyond the precision do not change
  the amount),
- a finite float, which is used with [15 significant digits](creating-money.md#numeric-strings-are-recommended)
  like by `Money::fromDecimal()`, e.g. from Filament's `TextInput::numeric()`. Unlike `Money::fromDecimal()`,
  the rule does not round it, `19.999` fails for EUR as `"19.999"` does,
- money in the currency of the rule (e.g. the state of a Livewire component), which is compared
  by its decimal, money in another currency fails as an invalid currency.

It fails with a message for a value that is not a number in decimal notation (e.g. `"1e2"`, `"19,99"`, `" 12"`,
an array), for more decimal places than the precision of the currency and for a currency that is missing
or not a currency code (whether the currency is supported is checked by the
[rules of the currency field](#validating-the-currency)). The rule does not throw for invalid input.
With a [locale](#localized-input), a string is read in the format of the locale instead of decimal notation.

## Fixed currency

```php
use Illuminate\Support\Facades\Validator;

$validator = Validator::make(['price' => '19.999'], ['price' => ['required', 'money:EUR']]);
$validator->fails(); // => true
$validator->errors()->first('price'); // => 'The price field must have at most 2 decimal places in EUR.'

Validator::make(['price' => '19.99'], ['price' => ['required', 'money:EUR']])->passes(); // => true
Validator::make(['price' => '1500.5'], ['price' => 'money:JPY'])->errors()->first('price'); // => 'The price field must be a whole number in JPY.'
Validator::make(['price' => Money::EUR('19.99')], ['price' => 'money:EUR,max:100'])->passes(); // => true
Validator::make(['price' => Money::USD('19.99')], ['price' => 'money:EUR'])->errors()->first('price'); // => 'The price field has an invalid currency.'
```

The object notation accepts a code or a `Currencyable`, e.g. an enum of the supported currencies:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

$request->validate([
    'price' => ['required', MoneyAmount::currency(SupportedCurrency::EUR)],
]);
```

## Currency from another field

For a [currency column](eloquent-casts.md#currency-column), take the currency from the field with it. Validate
the currency field itself too (see [validating the currency](#validating-the-currency)), the amount fails with
"The paid field has an invalid currency." while the currency is missing or not a currency code:

```php
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

$rules = [
    'paid_currency' => ['required', Rule::in(['EUR', 'JPY', 'BHD'])],
    'paid' => ['required', 'money:paid_currency'],
];

Validator::make(['paid' => '12.345', 'paid_currency' => 'BHD'], $rules)->passes(); // => true
Validator::make(['paid' => '12.345', 'paid_currency' => 'EUR'], $rules)->errors()->first('paid'); // => 'The paid field must have at most 2 decimal places in EUR.'
```

A lowercase code in the currency field is accepted as by `Currency::of()`. In the string notation, a lowercase
parameter is a field (`'money:eur'` takes the currency from the field `eur`), as in a cast definition.

## Validating the currency

The rule `money` checks the amount, not whether the currency is one your application supports. Validate
the currency field together with the amount, e.g. by an enum of the supported currencies and the rule `enum`
of Laravel. Implement `Currencyable` in the enum, so that its cases can be given to `Money` and to the rule
(e.g. from a select in [Filament](integrations/filament.md#the-currency)), e.g. by the trait
[`CurrencyEnum`](creating-money.md#using-custom-currency-classenum), which also checks that the cases are
ISO 4217 codes:

```php
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Traits\CurrencyEnum;

enum SupportedCurrency: string implements Currencyable
{
    use CurrencyEnum;

    case EUR = 'EUR';
    case JPY = 'JPY';
}

$rules = [
    'currency' => ['required', Rule::enum(SupportedCurrency::class)],
    'price' => ['required', 'money:currency'],
];

Validator::make(['price' => '1500', 'currency' => 'JPY'], $rules)->passes(); // => true
Validator::make(['price' => '19.99', 'currency' => 'EURO'], $rules)->errors()->toArray(); // => ['currency' => ['The selected currency is invalid.'], 'price' => ['The price field has an invalid currency.']]
Validator::make(['price' => '19.99', 'currency' => 'GBP'], $rules)->errors()->toArray(); // => ['currency' => ['The selected currency is invalid.']]
```

A value that is not a currency code (`EURO`) fails both fields, the currency by `enum` and the amount by `money`.
A currency code that is not in the enum (`GBP`) fails only the currency field, the amount is still checked
by the precision of that code, so its message does not repeat the error of the currency.

## Comparing the amount

Compare the amount in the rule: `gt` (greater than), `gte` (greater than or equal), `lt` (less than), `lte`
(less than or equal), `min` (as `gte`) and `max` (as `lte`). The comparison is exact and follows the checks
of the format, a bound may have more decimal places than the currency (`gt:0.001`) and the first comparison
that does not hold fails with a message with the bound formatted as money for the locale of the application,
as `Money` is printed in Blade (`€10,000.00` in `en`, `10 000,00 €` in `cs`):

```php
use Illuminate\Support\Facades\Validator;

$rules = ['price' => 'required|money:EUR,gt:0,max:10000'];

Validator::make(['price' => '19.99'], $rules)->passes(); // => true
Validator::make(['price' => '0'], $rules)->errors()->first('price'); // => 'The price field must be greater than €0.00.'
Validator::make(['price' => '12000'], $rules)->errors()->first('price'); // => 'The price field must not be greater than €10,000.00.'
Validator::make(['price' => '0'], ['price' => 'money:EUR,gt:0.001'])->errors()->first('price'); // => 'The price field must be greater than €0.001.'
```

> ⚠️ The size rules of Laravel (`min`, `max`, `gt`, `between`…) next to `money` check the length of the string,
> not the amount, unless the field also has `numeric`, `integer` or `decimal`: `['money:EUR', 'max:100']` accepts
> `"1000"` (4 characters) and rejects `"100.50"` (6 characters). Compare the amount in the rule `money`
> (`'money:EUR,max:10000'`). Limit the length of the input deliberately (e.g. `'string', 'max:20'`
> or Filament's `maxLength()`) and do not add `numeric` only because of it, it changes the meaning of `max`
> from the length to the value.

The object notation also takes the bound as `Money` or as a callback. `Money` fits a fixed currency, an amount
in another currency (e.g. chosen in another field) fails as an invalid currency. For a currency from another field,
return the bound from a callback, which gets the validated money and the validated data, e.g. a limit
by the currency. The callback is called once per validation and should have no side effects:

<!-- docs-example: skip -->
```php
use Illuminate\Validation\Rule;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

$request->validate([
    'currency' => ['required', Rule::enum(SupportedCurrency::class)],
    'price' => [
        'required',
        MoneyAmount::currencyField('currency')
            ->gt(0)
            ->lte(fn (Money $money): string => match ($money->getCurrency()->getCode()) {
                'JPY' => '1500000',
                default => '10000',
            }),
    ],
]);
```

A bound given to the object that is not a number in decimal notation (e.g. `->gt('1e2')`) throws
`InvalidNumberException`, a string is always a number there, so a typo does not refer to a field. A callback
may return input (e.g. the state of another field in Filament), so `null` or an empty string skips the comparison
and an invalid bound fails it with "The price field cannot be compared with an invalid limit." An unknown comparison
(e.g. `money:EUR,between:1`) throws `InvalidRuleException`. A float bound is used
with [15 significant digits](creating-money.md#numeric-strings-are-recommended) as by `Money::fromDecimal()`.

## Comparing with another field

A bound of the string notation that is not a number is a field (`max:limit`, `lte:items.*.price`), a number
not in decimal notation (e.g. `max:1e4` or `gt:.5`) throws `InvalidRuleException`, as it is a typo rather than
the name of a field. The object notation refers to a field by `MoneyAmount::field()`. The value of the field
is an amount in the currency of the validated amount, so it must pass the same checks: a number in decimal notation,
an integer or a float, without more decimal places than the currency, or money in that currency. The message shows
it as money:

```php
use Illuminate\Support\Facades\Validator;

$rules = [
    'total' => ['required', 'money:EUR'],
    'paid' => ['required', 'money:EUR,gt:0,lte:total'],
];

Validator::make(['total' => '100', 'paid' => '100'], $rules)->passes(); // => true
Validator::make(['total' => '100', 'paid' => '120'], $rules)->errors()->first('paid'); // => 'The paid field must be less than or equal to €100.00.'
```

An empty field (`null` or `""`) skips the comparison, its own `required` reports it. A field that is missing
in the data (e.g. a typo in its name) or a value that is not an amount fails the comparison with "The paid field
cannot be compared with total." (the name of the field as Laravel shows it, including custom attribute names),
so a typo does not turn the comparison off; its own `money` rule reports the details of an invalid value. To skip
the comparison also for a missing field, return its value from a [callback](#comparing-the-amount)
(`fn (Money $money, array $data): mixed => $data['total'] ?? null`). Asterisks are replaced as
in the [currency field](#arrays-and-nested-data): by Laravel in the string notation and by the keys at the same
positions in the object notation:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

$request->validate([
    'items.*.price' => ['required', 'money:items.*.currency'],
    'items.*.paid' => ['required', 'money:items.*.currency,lte:items.*.price'],
    // the same in the object notation
    'items.*.refund' => [
        'nullable',
        MoneyAmount::currencyField('items.*.currency')->lte(MoneyAmount::field('items.*.paid')),
    ],
]);
```

In Filament, a reference to another field does not work, return the state of the other field from a callback,
see [another field in Filament](integrations/filament.md#another-field).

## Required and nullable

An empty string is left to `required` like other rules do (Laravel converts it to `null` by the middleware
`ConvertEmptyStringsToNull`), `null` fails as not a number unless the field is `nullable`:

```php
use Illuminate\Support\Facades\Validator;

$rules = ['price' => ['nullable', 'money:EUR,gt:0']];

Validator::make(['price' => null], $rules)->passes(); // => true
Validator::make(['price' => '0.001'], $rules)->errors()->first('price'); // => 'The price field must have at most 2 decimal places in EUR.'
```

## Creating money from the request

After the validation, `$request->money()` creates the money from an amount of the request, `null` for a missing
or empty one. The currency is given, read from another field of the request (`currencyField`) or the default one:

<!-- docs-example: skip -->
```php
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'price' => ['required', 'money:EUR,gte:0'],
            'paid_currency' => ['required', Rule::enum(SupportedCurrency::class)],
            'paid' => ['nullable', 'money:paid_currency,gt:0'],
        ];
    }
}

class OrderController
{
    public function store(StoreOrderRequest $request)
    {
        $order = new Order();
        $order->price = $request->money('price', 'EUR');
        $order->paid = $request->money('paid', currencyField: 'paid_currency');
        // ...
    }
}
```

The validation guarantees that the money can be created, an invalid input throws the exceptions of
`Money::fromDecimal()` and `Currency::of()`. The macro reads the input of the request, `$request->safe()`
has no such macro (`ValidatedInput` of Laravel is not macroable), create the money from it by
`Money::fromDecimal($request->safe()->input('price'), 'EUR')`.

```php
use Illuminate\Http\Request;

$request = Request::create('/orders', 'POST', ['price' => '19.99', 'paid' => '1500', 'paid_currency' => 'JPY']);

$request->money('price', 'EUR'); // => 19.99 EUR
$request->money('paid', currencyField: 'paid_currency'); // => 1500 JPY
$request->money('discount', 'EUR'); // => null
```

## Localized input

A form outside Filament or an API for human input gets the amount as the user writes it, e.g. `"1 234,50"` in `cs`
or `"1.234,50"` in `de`. Give the rule a locale – `locale:<code>`, or `locale` without a code for the locale
of the application, in the object notation `->locale('de')` or `->locale()` – and it reads a string
as [`Money::fromHumanReadable()`](creating-money.md#from-a-localized-amount) does, by the bound parser and with
the precision of the currency. A string in another format fails as not a number, decimal notation is not a fallback
(`"1.234"` is 1234 in `de`). Integers, floats (e.g. from JSON) and money are validated as without a locale.

A string that passes is replaced in the validated data by its decimal, so `validated()` returns `"1234.50"`
and the validated data go to the [money casts](eloquent-casts.md) as they are:

```php
use Illuminate\Support\Facades\Validator;

$validator = Validator::make(
    ['items' => [['name' => 'Chair', 'price' => '1.234,50'], ['name' => 'Table', 'price' => '99,9']]],
    ['items.*.name' => ['required', 'string'], 'items.*.price' => ['required', 'money:EUR,gt:0,locale:de']],
);
$validator->validated(); // => ['items' => [['name' => 'Chair', 'price' => '1234.50'], ['name' => 'Table', 'price' => '99.9']]]

Validator::make(['price' => '1234.50'], ['price' => 'money:EUR,locale:de'])->errors()->first('price'); // => 'The price field must be a number.'
Validator::make(['price' => '1.234,567'], ['price' => 'money:EUR,locale:de'])->errors()->first('price'); // => 'The price field must have at most 2 decimal places in EUR.'
```

So an order is created from its validated items without parsing them again:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

$validated = $request->validate([
    'items' => ['required', 'array'],
    'items.*.name' => ['required', 'string'],
    'items.*.price' => ['required', 'money:EUR,gt:0,locale:de'], // "1.234,50"
    // or MoneyAmount::currency('EUR')->gt(0)->locale('de')
]);

$order = Order::create();
$items = $order->items()->createMany($validated['items']); // price: "1234.50"
$order->update(['total' => $items->sumMoney('price')]);
```

The replacement is a side effect unusual for the rules of Laravel, it is done only with a locale. The request
and the old input keep the amount as the user typed it, so a form shown again after a failed validation shows it
unchanged. Other rules of the same field (e.g. `numeric`) see the typed amount or the decimal by their order before
or after `money`, they are not meant to be combined with it. The string notation reads `locale:<code>` at any position,
`locale` without a code is the locale of the application after another parameter (`money:EUR,locale`,
`money:gt:0,locale`), but as the first parameter it is the field of the currency (`money:locale`), as without a locale.
The rule object does not replace the value of a key with an escaped dot (`'price\.eur'`), which its name does not
address; validate such a key by the string notation. Reusing one instance of the validator with new data
by `setData()` is not supported, a value equal to a decimal written back before would be read as the decimal.

[Another field](#comparing-with-another-field) compared with the amount is read in the same locale, a field already
replaced by the rule is read as its decimal regardless of the order of the fields:

```php
use Illuminate\Support\Facades\Validator;

$rules = [
    'total' => ['required', 'money:EUR,locale:de'],
    'paid' => ['required', 'money:EUR,locale:de,lte:total'],
];

Validator::make(['total' => '1.234,50', 'paid' => '1.000'], $rules)->validated(); // => ['total' => '1234.50', 'paid' => '1000']
Validator::make(['total' => '1.234,50', 'paid' => '1.300'], $rules)->errors()->first('paid'); // => 'The paid field must be less than or equal to €1,234.50.'
```

`$request->money()` reads an amount of the request in a locale the same way, it gets the amount as typed, not
the decimal of the validated data. For the locale of the application, pass `App::getLocale()`:

```php
use Illuminate\Http\Request;

$request = Request::create('/orders', 'POST', ['price' => '1.234,50']);

$request->money('price', 'EUR', locale: 'de'); // => 1234.50 EUR
```

[`MoneyInput`](integrations/filament.md#moneyinput) in Filament reads its localized input by its own rule
and does not need the locale of the rule.

## Arrays and nested data

The field of the currency is in dot notation and may contain asterisks like the validated field. In the string
notation, Laravel replaces them by the keys of the validated field, as in other rules depending on another field:

```php
use Illuminate\Support\Facades\Validator;

$data = ['items' => [
    ['price' => '19.99', 'currency' => 'EUR'],
    ['price' => '1500.5', 'currency' => 'JPY'],
]];

Validator::make($data, ['items.*.price' => 'money:items.*.currency'])->errors()->toArray(); // => ['items.1.price' => ['The items.1.price field must be a whole number in JPY.']]
```

`MoneyAmount::currencyField('items.*.currency')` replaces an asterisk by the key at the same position
in the name of the validated field, i.e. `items.1.currency` for `items.1.price`, because a rule object gets only
the name of the field, not the pattern `items.*.price` it was given for. It works for a currency next to the amount,
where the asterisks are at the same positions. For another structure, e.g. `lines.*.amount` with the currency
in `meta.currencies.*`, use the string notation `'money:meta.currencies.*'`, which Laravel resolves
by the keys of the asterisks in order (`meta.currencies.0` for `lines.0.amount`).

## Livewire and Filament

The rule accepts money, so it validates the state of a [Livewire](integrations/livewire.md#validation) component
with money as well as an amount. `numeric` fails for money and the size rules of Laravel compare the length of its
text, so compare money in the rule. Filament validates its fields by the rules of Laravel, its field
[`MoneyInput`](integrations/filament.md#moneyinput) validates a localized input by the rule, see [Filament](integrations/filament.md).

## Messages and translations

The messages are translated from the namespace `money`, the package has them in English and Czech:

- `money::validation.amount` – "The :attribute field must be a number.", also for a string that is not
  in the format of the [locale](#localized-input) of the rule
- `money::validation.currency` – "The :attribute field has an invalid currency."
- `money::validation.decimal_places` – "The :attribute field must have at most :precision decimal places in :currency.",
  a [choice](https://laravel.com/docs/localization#pluralization) by the precision, so for a precision of 0 it is
  "The :attribute field must be a whole number in :currency."
- `money::validation.gt`, `gte`, `lt`, `lte`, `min` and `max` – e.g. "The :attribute field must be greater than
  :value.", where `:value` is the bound formatted as money for the locale of the application with the symbol
  of the currency (`€0.01`, `0,01 €` in `cs`). A bound with more decimal places than the currency keeps all of them
  (`€0.001`), so it is not shown rounded. A custom formatter bound by the application formats the bound too,
  except a bound with more decimal places than the currency, which the package formats itself.
  The translations may also use `:decimal` (the bound as a decimal number, `0.01`), `:other` (the compared field),
  `:currency` and `:precision`.
- `money::validation.comparison_invalid` – "The :attribute field cannot be compared with :other.", for another field
  whose value is not an amount
- `money::validation.bound_invalid` – "The :attribute field cannot be compared with an invalid limit.", for an invalid
  bound returned by a callback

Publish the translations to change them or to add another language, they are then loaded from `lang/vendor/money`:

```bash
php artisan vendor:publish --tag=money-lang
```

A custom message of the string rule (e.g. `'price.money'` in a form request's `messages()`) replaces the messages
of all failures of the rule – a value that is not a number, an invalid currency, too many decimal places
and the comparisons. It may use `:currency`, `:precision`, `:value` (the bound of the failed comparison formatted
as money), `:decimal` (the bound as a decimal number) and `:other` (the compared field), which are empty when they
are unknown, e.g. the currency is missing or invalid
(the invalid value from the input is not shown). So write either a general message, or change the messages
of the single failures in the published translations in `lang/vendor/money`. A custom message of the object rule
(`'price.' . MoneyAmount::class`) is used as Laravel uses it for rule objects, without these placeholders.

```php
use Illuminate\Support\Facades\Validator;

$validator = Validator::make(
    ['price' => '1.5'],
    ['price' => 'money:JPY'],
    ['price.money' => 'Enter the :attribute in whole :currency.'],
);
$validator->errors()->first('price'); // => 'Enter the price in whole JPY.'
```

See [customization](customization.md) for the other ways to customize the package.

---

[Documentation](README.md) · Next: [Livewire](integrations/livewire.md)
