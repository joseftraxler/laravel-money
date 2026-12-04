# Filament

- [MoneyInput](#moneyinput)
  - [The currency](#the-currency)
  - [Showing the currency](#showing-the-currency)
  - [The input and the state](#the-input-and-the-state)
  - [Validating the amount](#validating-the-amount)
- [Forms of models with a money cast](#forms-of-models-with-a-money-cast)
- [Validation](#validation)
- [Currency from another field](#currency-from-another-field)
- [Comparing with another field](#comparing-with-another-field)
- [Currency column](#currency-column)

Filament forms are Livewire components that validate their fields by the rules of Laravel, so the
[`money` rule](../validation.md) works in them and the [Livewire synthesizer](livewire.md) of the package keeps money
in their state. The recommended way to edit money in a form is the field [`MoneyInput`](#moneyinput), the recipes
for a plain `TextInput` that follow it show what it solves and fit a field it does not cover. `MoneyInput`
and the recipes are written and tested for Filament 5, older versions are not supported (they may use a plain
`TextInput` with the recipes or their own component), the recipes may not work in them.

## MoneyInput

`JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput` is a `TextInput` for an amount of money: it reads
the input in the format of the locale, takes the currency from the model cast, another field or its own setting,
shows the currency and validates the amount by the [`money` rule](../validation.md) with exact comparisons.
Filament is not a dependency of the package, the field needs Filament 5 installed:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;

$schema->components([
    // in the currency of the money cast of the attribute, e.g. Money::class . ':EUR'
    MoneyInput::make('price')
        ->required()
        ->greaterThan(0)
        ->maxValue(10000),
    Select::make('currency')
        ->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen', 'BHD' => 'Bahraini dinar'])
        ->required()
        ->live(),
    MoneyInput::make('total')
        ->currencyField('currency')
        ->required(),
    MoneyInput::make('paid')
        ->currencyField('currency')
        ->greaterThanOrEqual(0)
        ->lessThanOrEqual(fn (Get $get): mixed => $get('total')),
]);
```

### The currency

The currency of the field is

- given by `currency()`: a code, a `Currencyable` (e.g. a case of an [enum of the supported
  currencies](../validation.md#validating-the-currency)) or a closure evaluated by Filament,
- the state of another field given by `currencyField()`, relative to the field as for `$get()`, so in a repeater
  it is the field of the same item; the other field has to be `live()` for the shown currency to follow it,
  the validation reads it when the form is validated; a case of an enum (e.g. of a select with
  `options(SupportedCurrency::class)`) is read as a `Currencyable` or by its value,
- otherwise taken from the [money cast](../eloquent-casts.md) of the attribute of the field in the model
  of the form: a fixed currency (`Money::class . ':EUR'` or `AsMoney::inDecimal('EUR')`), or for a
  [currency column](../eloquent-casts.md#dynamic-currency-column) the column as the currency field when it is
  a field of the form, otherwise the currency of the record (only for an attribute of the model, not for a field
  of an item of a repeater without a relationship, which is stored in an attribute of the model); a new record (e.g. a form creating it) has no currency
  yet, so add the field of the currency column to the form or give the currency by `currency()`,
- otherwise the default currency of the configuration (`default_currency`).

A missing currency (e.g. no currency selected yet) or a value that is not a currency code fails the validation
("The price field has an invalid currency."), it does not throw. `getCurrency()` returns the currency of the field
or `null`.

### Showing the currency

The symbol of the currency is shown as a prefix or a suffix on the side where the locale of the application writes it,
before the amount in `en` (`€`), after it in `cs`. `showCurrencyCode()` shows the code instead of the symbol
(`EUR`), `showCurrency(condition: false)` hides the currency. A prefix or a suffix given by `prefix()`
or `suffix()` replaces the currency on its side.

### The input and the state

The field is a text input with the decimal keyboard (`inputmode="decimal"`), not `type="number"`, which would reject
a decimal comma. The input is read by [`Money::fromHumanReadable()`](../creating-money.md#from-a-localized-amount)
in the currency of the field and the locale of the application, e.g. `1 234,56` or `1234,56` in `cs` (a grouping
space may also be a non-breaking one) and `1,234.56` in `en`. Do not add `numeric()`, which makes it a number input
and casts the state to a float.

Money and a number set to the state (filling the form, e.g. by `attributesToArray()`, a default or `$set()`)
are shown as the amount for the locale without the currency (`toHumanReadableAmount()`, `1 234,56` in `cs`),
a number with more decimal places than the currency with all of them (`19,999` for EUR in `de`), so that
the validation reports them. A string is always an input in the format of the locale and is kept as it is
(`"1.500"` is 1500 in `de`), so give a default or `$set()` money or a number, not a decimal string. The decimal
of a cast [serialized to the decimal](../eloquent-casts.md#serializing-to-the-decimal), which
`attributesToArray()` gives instead of money, is replaced by the money of the record when the form is filled.
Money saved in an attribute cast to an array (e.g. by a repeater without a relationship) is stored as serialized
by `jsonSerialize()` (`{"decimal": "12.50", "currency": "EUR"}`), which is read back as money; invalid serialized
money is reported by the validation.
Money in another currency than the field throws `MoneyMismatchCurrencyException`, it would be saved
in the currency of the field.

`$get()` and the saved state of the form (`getState()`) give `Money` in the currency of the field, or `null`
for an empty field, so unchanged money is saved as it was. It is `JosefTraxler\LaravelMoney\Money`, not a class
of a custom cast, any money cast accepts it, also in cents or with a currency column, which is set to its currency.
An input that is not an amount in the currency (e.g. while it is typed or invalid) stays the string of the input,
which the validation reports, so check the state in a callback before using it as money:

<!-- docs-example: skip -->
```php
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use JosefTraxler\LaravelMoney\Money;

Text::make(fn (Get $get): string => ($total = $get('total')) instanceof Money
    ? 'Total: ' . $total->toHumanReadable()
    : '');
```

### Validating the amount

The field is validated by `MoneyAmount` in its currency with the input read as it is saved, so the messages are those
of the [`money` rule](../validation.md#messages-and-translations) with the label of the field, e.g. "The price field
must have at most 2 decimal places in EUR." for `7.255`, and an amount that passes is saved without rounding.
The amount is compared exactly with the bounds of `greaterThan()`, `greaterThanOrEqual()`, `lessThan()`,
`lessThanOrEqual()`, `minValue()` and `maxValue()` (as `greaterThanOrEqual()` and `lessThanOrEqual()` with the messages
of `min` and `max`; unlike in a `TextInput`, they compare the amount, not the length of the input). A bound is

- a number (a string is always a number), which may have more decimal places than the currency,
- money in the currency of the field, money in another currency fails as an invalid currency,
- another field of the form by `MoneyAmount::field('total')`, relative to the field as for `$get()`,
- a closure evaluated by Filament when the field is validated, e.g. `fn (Get $get): mixed => $get('total')`.

The state of another field (money of another `MoneyInput`, an amount or the decimal of a `numeric()` field)
or the result of a closure that is empty skips the comparison, an invalid one fails it ("The paid field cannot
be compared with an invalid limit."). `null` removes a bound. The methods `gt()`, `gte()`, `lt()` and `lte()`
of Filament compare with another field by the rules of Laravel, which do not read money or a localized amount,
do not use them for money.

## Forms of models with a money cast

The following recipes are for a plain `TextInput`, [`MoneyInput`](#moneyinput) does the same by itself.
Filament fills a form of a record by `attributesToArray()`, where a [money cast](../eloquent-casts.md) keeps `Money`.
The synthesizer keeps it in the state of the form, but a `TextInput` does not accept money: without `numeric()`
it validates its state by the rule `string`, which fails for money that the user did not change ("The price field
must be a string."), and `numeric()` casts the state to a float already when the form is filled, which throws
for money. Show the decimal of the money in the field and create the money from the field when the form is saved.
Validate the field by the `money` rule and give the bounds there (`minValue()` and `maxValue()` without `numeric()`
compare the length of the text, not the amount), the rule validates the amount by the precision of the currency
before, so `Money::fromDecimal()` does not throw:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\TextInput;
use JosefTraxler\LaravelMoney\Money;

TextInput::make('price')
    ->required()
    ->rules(['money:EUR,gt:0,max:10000'])
    ->formatStateUsing(fn ($state) => $state instanceof Money ? $state->getDecimal() : $state)
    ->dehydrateStateUsing(fn (int|float|string|null $state): ?Money => filled($state)
        ? Money::fromDecimal($state, 'EUR')
        : null);
```

A cast in decimal would accept the decimal as well, but a cast in cents reads a number as cents (an edited `"2"`
would be saved as €0.02) and does not accept a decimal point, so give it money.

A cast that [serializes the money to its decimal](../eloquent-casts.md#serializing-to-the-decimal) gives the form
the decimal as a string instead of `Money`, then the field can be validated as any number (e.g. by `numeric()`
in the examples below, which casts the state to a float). A cast in decimal accepts it as it is, a cast in cents
needs the money from `dehydrateStateUsing()` as above. A cast with a [currency column](#currency-column) needs
a recipe in both cases.

## Validation

A fixed currency works in both notations of the rule in `rules()`:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\TextInput;

TextInput::make('price')
    ->required()
    ->numeric()
    ->rules(['money:EUR,gt:0,max:10000']);
```

`numeric()` adds the rule `numeric` and casts the state to a float, so Filament's `minValue()` and `maxValue()`
compare the value too, the comparisons of the rule `money` give the messages with the currency. Without `numeric()`,
`maxLength()` adds `max`, which then limits the length of the input, see
[comparing the amount](../validation.md#comparing-the-amount).

## Currency from another field

A reference to another field (`'money:currency'` or `MoneyAmount::currencyField('currency')`) does not work
in Filament as it is: Filament validates the field as e.g. `data.price` in the state of the whole form and does not
rewrite the references of rules, so the field would have to be the full path in the state (e.g. `data.currency`,
which differs in actions or repeaters). For a currency chosen in another field, give its state
to `MoneyAmount::currency()` by `Filament\Schemas\Components\Utilities\Get` instead. The rules
are evaluated when the form is validated, so the currency field does not need to be `live()` for the validation,
only when the form shows something by the currency (e.g. a prefix). A missing currency or a value that is
not a currency code (e.g. a state modified in the browser) fails the rule instead of throwing, the `required`
currency field reports a missing one as well:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

$schema->components([
    Select::make('currency')
        ->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen', 'BHD' => 'Bahraini dinar'])
        ->required(),
    TextInput::make('price')
        ->required()
        ->numeric()
        ->rules(fn (Get $get): array => [MoneyAmount::currency($get('currency'))->gt(0)]),
]);
```

The same works in a repeater, `Get` reads the currency of the same item.

For an enum of the supported currencies (see [validating the currency](../validation.md#validating-the-currency)),
give the enum to `options()` of the select. Filament then validates the selected value against the cases of the enum
and casts the state to the case, so `$get('currency')` returns a case (or `null` for a value that is not a case),
which the rule accepts as a `Currencyable`:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

$schema->components([
    Select::make('currency')
        ->options(SupportedCurrency::class)
        ->required(),
    TextInput::make('price')
        ->required()
        ->numeric()
        ->rules(fn (Get $get): array => [MoneyAmount::currency($get('currency'))]),
]);
```

`$get()` returns the case of the enum, so an enum without `Currencyable` fails the rule as an invalid currency,
give its value instead (`MoneyAmount::currency($get('currency')?->value)`).

## Comparing with another field

A reference to another field as a bound (`'money:EUR,lte:total'` or `MoneyAmount::field('total')`) does not work
either, because the fields are validated with the prefix of their state (e.g. `data.`). Return the state of the other
field from a callback instead, a callback without parameters is accepted. Always give the state by a callback,
not directly (`->lte($get('total'))`): a bound given directly is checked when the rule is created and throws
`InvalidNumberException` for an invalid state (e.g. `"abc"` in a field without `numeric()`), a callback is evaluated
during the validation and an invalid state fails it with a message. `$get()` returns the state cast by the other
field, for a `numeric()` field a float, where an input that is not a number is `0`, so the other field fails as not
a number and this one is compared with zero:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

TextInput::make('paid')
    ->numeric()
    ->rules(fn (Get $get): array => [
        MoneyAmount::currency($get('currency'))->gt(0)->lte(fn (): mixed => $get('total')),
    ]);
```

## Currency column

An attribute cast with a [currency column](../eloquent-casts.md#currency-column) accepts only `Money`. As for a cast
with a fixed currency (see [forms of models with a money cast](#forms-of-models-with-a-money-cast)), show the decimal
of the money in the field and create the money from the field and the selected currency when the form is saved,
money kept in the state would also keep the currency it was loaded with. The rule validates the amount
in the selected currency before (an unchanged amount too), so `Money::fromDecimal()` does not throw:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

TextInput::make('price')
    ->rules(fn (Get $get): array => [MoneyAmount::currency($get('currency'))])
    ->formatStateUsing(fn ($state) => $state instanceof Money ? $state->getDecimal() : $state)
    ->dehydrateStateUsing(fn (int|float|string|null $state, Get $get): ?Money => filled($state)
        ? Money::fromDecimal($state, $get('currency'))
        : null);
```

The recipe is the simplest way for any editable field whose currency may change, the synthesizer does not replace it.

---

[Documentation](../README.md) · Next: [Customization](../customization.md)
