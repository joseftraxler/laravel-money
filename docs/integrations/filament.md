# Filament

- [Forms of models with a money cast](#forms-of-models-with-a-money-cast)
- [Validation](#validation)
- [Currency from another field](#currency-from-another-field)
- [Comparing with another field](#comparing-with-another-field)
- [Currency column](#currency-column)

Filament forms are Livewire components that validate their fields by the rules of Laravel, so the
[`money` rule](../validation.md) works in them and the [Livewire synthesizer](livewire.md) of the package keeps money
in their state. The examples are written for Filament 4 and 5, see the notes for Filament 3.

## Forms of models with a money cast

Filament fills a form of a record by `attributesToArray()`, where a [money cast](../eloquent-casts.md) keeps `Money`.
The synthesizer keeps it in the state of the form, the field shows its decimal and an edited amount is money again
or the input kept for the validation, see [editing money](livewire.md#editing-money). A cast with a fixed currency
accepts both when the form is saved.

Money is validated as it is (see [validation in Livewire](livewire.md#validation)), so `numeric()` fails for money
that the user did not change ("The data.price field must be a number.") and `minValue()` and `maxValue()` without
`numeric()` silently compare the length of its text, not the amount. Do not use them for such a field, validate it
by the `money` rule, which accepts money in its currency, and give the bounds there:

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\TextInput;

TextInput::make('price')
    ->required()
    ->rules(['money:EUR,gt:0,max:10000']);
```

A cast that [serializes the money to its decimal](../eloquent-casts.md#serializing-to-the-decimal) gives the form
the decimal as a string instead of `Money`, then the field is validated as any number (e.g. by `numeric()`
in the examples below). A cast with a [currency column](#currency-column) needs a recipe in both cases.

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

`numeric()` adds the rule `numeric`, so Filament's `minValue()` and `maxValue()` compare the value too, the comparisons
of the rule `money` give the messages with the currency. Without `numeric()`, `maxLength()` adds `max`, which then
limits the length of the input, see [comparing the amount](../validation.md#comparing-the-amount).

## Currency from another field

A reference to another field (`'money:currency'` or `MoneyAmount::currencyField('currency')`) does not work
in Filament as it is: Filament validates the field as e.g. `data.price` in the state of the whole form and does not
rewrite the references of rules, so the field would have to be the full path in the state (e.g. `data.currency`,
which differs in actions or repeaters). For a currency chosen in another field, give its state
to `MoneyAmount::currency()` by `Get` instead
(`Filament\Schemas\Components\Utilities\Get` in Filament 4 and 5, `Filament\Forms\Get` in Filament 3). The rules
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

In Filament 4 and 5 `$get()` returns the case of the enum, so an enum without `Currencyable` fails the rule
as an invalid currency, give its value instead (`MoneyAmount::currency($get('currency')?->value)`). Filament 3 returns
the value itself, so pass it as it is.

## Comparing with another field

A reference to another field as a bound (`'money:EUR,lte:total'` or `MoneyAmount::field('total')`) does not work
either, because the fields are validated with the prefix of their state (e.g. `data.`). Return the state of the other
field from a callback instead, a callback without parameters is accepted. Always give the state by a callback,
not directly (`->lte($get('total'))`): a bound given directly is checked when the rule is created and throws
`InvalidNumberException` for an invalid state, a callback is evaluated during the validation and an invalid
state fails it with a message:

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

An attribute cast with a [currency column](../eloquent-casts.md#currency-column) accepts only `Money`. Money
in the state of the form keeps the currency it was loaded with, so when the user changes the currency in a select,
the amount would be saved in the old currency (and its currency would overwrite the selected one or the other way
round, by the order of the fields). Show the decimal of the money in the field and create the money from the field
and the selected currency when the form is saved. The rule validates the amount before,
so `Money::fromDecimal()` does not throw:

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
