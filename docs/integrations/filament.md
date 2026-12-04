# Filament

- [Forms of models with a money cast](#forms-of-models-with-a-money-cast)
- [Validation](#validation)
- [Currency from another field](#currency-from-another-field)
- [Comparing with another field](#comparing-with-another-field)
- [Currency column](#currency-column)

Filament forms are Livewire components that validate their fields by the rules of Laravel, so the
[`money` rule](../validation.md) works in them and the [Livewire synthesizer](livewire.md) of the package keeps money
in their state. The recipes are written and tested for Filament 5, older versions are not supported and the recipes
may not work in them.

## Forms of models with a money cast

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
