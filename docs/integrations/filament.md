# Filament

- [MoneyInput](#moneyinput)
  - [The currency](#the-currency)
  - [Showing the currency](#showing-the-currency)
  - [The input and the state](#the-input-and-the-state)
  - [Computed fields](#computed-fields)
  - [Validating the amount](#validating-the-amount)
  - [Custom parsing and formatting](#custom-parsing-and-formatting)
- [Another field](#another-field)

Filament forms are Livewire components that validate their fields by the rules of Laravel, so the
[`money` rule](../validation.md) works in them and the [Livewire synthesizer](livewire.md) of the package keeps money
in their state. Edit money in a form by the field [`MoneyInput`](#moneyinput). It is written and tested
for Filament 5, older versions are not supported (they may use their own component, see
[another field](#another-field)).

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

Filament labels the options of a select from an enum by `getLabel()` of its interface `HasLabel`. The trait
`JosefTraxler\LaravelMoney\Integrations\Filament\LabeledCurrencyEnum` is the trait
[`CurrencyEnum`](../creating-money.md#using-custom-currency-classenum) with `getLabel()` returning the name
of the currency in the locale of the application ("Euro" in `en`, "česká koruna" for CZK in `cs`), so the enum
is given to the select as it is (override `getLabel()` in the enum for another label, e.g. with the code):

<!-- docs-example: skip -->
```php
use Filament\Forms\Components\Select;
use Filament\Support\Contracts\HasLabel;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Integrations\Filament\LabeledCurrencyEnum;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;

enum SupportedCurrency: string implements Currencyable, HasLabel
{
    use LabeledCurrencyEnum;

    case CZK = 'CZK';
    case EUR = 'EUR';
}

$schema->components([
    Select::make('currency')
        ->options(SupportedCurrency::class)
        ->required()
        ->live(),
    MoneyInput::make('price')
        ->currencyField('currency')
        ->required(),
]);
```

### Showing the currency

The symbol of the currency is shown as a prefix or a suffix on the side where the locale of the application writes it,
before the amount in `en` (`€`), after it in `cs`. `showCurrencyCode()` shows the code instead of the symbol
(`EUR`), `showCurrency(condition: false)` hides the currency. A prefix or a suffix given by `prefix()`
or `suffix()` replaces the currency on its side.

### The input and the state

The field is a text input with the decimal keyboard (`inputmode="decimal"`), not `type="number"`, which would reject
a decimal comma. The input is read as by [`Money::fromHumanReadable()`](../creating-money.md#from-a-localized-amount)
in the currency of the field and the locale of the application (or of `locale()`, see
[custom parsing and formatting](#custom-parsing-and-formatting)), e.g. `1 234,56` or `1234,56` in `cs` (a grouping
space may also be a non-breaking one) and `1,234.56` in `en`. Do not add `numeric()`, which makes it a number input
and casts the state to a float.

Money and a number set to the state (filling the form, e.g. by `attributesToArray()`, a default or `$set()`)
are shown as the amount for the locale without the currency (`toHumanReadableAmount()`, `1 234,56` in `cs`),
a number with more decimal places than the currency with all of them (`19,999` for EUR in `de`, or `19.999`
when a [custom parser](#custom-parsing-and-formatting) of the field reads only that back as the same number),
so that the validation reports them. A string is always an input in the format of the locale and is kept as it is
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

### Computed fields

A field computed from a `MoneyInput` on every change (e.g. a tax from a tax base) needs money also while the input
is typed or invalid. `MoneyInput::moneyOf()` reads the state of the field (e.g. by `$get()`) as money
in the given currency, or returns `null` for an empty state and one that is not an amount in the currency
(e.g. `-`, `abc` or `12,345` in CZK), so a default is given by `??` and created only when it is needed. It accepts
money, a number (read as the field reads it) and the input, which it reads by
[`Money::tryFromHumanReadable()`](../creating-money.md#null-for-an-invalid-amount) in the locale of the application
as the field does:

<!-- docs-example: skip -->
```php
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Percent;

$schema->components([
    MoneyInput::make('tax_base')
        ->currency('CZK')
        ->live(onBlur: true)
        ->afterStateUpdated(fn (Get $get, Set $set) => $set(
            'tax',
            (MoneyInput::moneyOf($get('tax_base'), 'CZK') ?? Money::zero('CZK'))->multiply(new Percent('21')),
        )),
    MoneyInput::make('tax')
        ->currency('CZK')
        ->readOnly(),
]);
```

The result is meant only for showing intermediate results, the saved state is still validated by the field.
Money in another currency than the given one throws `MoneyMismatchCurrencyException` and an invalid currency
throws `InvalidCurrencyException` even for an empty state, as they are errors of the form, not of the input.
`$get()` gives money already for a valid input in the currency of the field, the currency of `moneyOf()` is needed
for an input that is not valid yet and for the default, give the same one as to the field (e.g. `$get('currency')`
of its `currencyField()` once a currency is selected). It reads the input in the default format, not by the parser
of a field with [custom parsing](#custom-parsing-and-formatting) or `locale()`, whose valid input `$get()` already
gives as money.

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

### Custom parsing and formatting

The input is read by the parser bound to `Contracts\AmountParser` and money is written to it by the formatter bound
to `Contracts\MoneyFormatter` (see [customization](../customization.md)), which applies to the whole application.
`locale()` sets another locale of the field than the locale of the application (e.g. for a form in another
language), it is used for the input, the shown amount and the side of the currency, the messages of the validation
stay in the locale of the application.

A single field reads and writes the amount by closures, which Filament evaluates with the utilities
of the field (e.g. `$get`). The parser gets `$input`, `$currency` (the currency of the field) and `$locale`
(the locale of the field) and returns the amount as a decimal (a number is read as by `Money::fromDecimal()`),
or `null` for an input that is not an amount;
the formatter gets `$money` (`Money` in the currency of the field), `$currency` and `$locale`:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;

// an amount as a decimal with a point in any locale, e.g. "1234.50"
MoneyInput::make('price')
    ->parseAmountUsing(fn (string $input, Currency $currency): ?string
        => preg_match('/^-?\d+(\.\d+)?\z/', trim($input)) === 1 ? trim($input) : null)
    ->formatAmountUsing(fn (Money $money): string => $money->getDecimal());
```

They are named so as not to collide with `formatStateUsing()` of Filament, which formats the whole state. The decimal
of the parser is checked by the precision of the currency as in `Money::fromDecimal()`, so an amount with more decimal
places than the currency is reported by the validation ("The price field must have at most 2 decimal places
in EUR.") and a decimal not in decimal notation (e.g. `1e2`) as not a number. The parser reads the input both
for the state (`$get()` and the saving) and for the validation, so the validated amount is the saved one.
`parseAmountUsing(callback: null)` and `formatAmountUsing(callback: null)` restore the default ones.

A custom field of the application defines its format once by overriding the protected methods `parseAmount()`
and `formatAmount()`, which are used when the field has no closure, so a field reads the amount by its closure,
otherwise by the method of its class, and `MoneyInput` itself by the bound parser and formatter. The parent methods
read and write the amount by the bound parser and formatter in the locale of the field, a parent `parseAmount()`
gives the decimal of an amount with more decimal places than the currency too, so that the validation reports them:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;

// a negative amount in parentheses, e.g. "(1 234,56)"
class AccountingMoneyInput extends MoneyInput
{
    protected function parseAmount(string $input, Contracts\Currency $currency): ?string
    {
        if (preg_match('/^\((.+)\)\z/', trim($input), $matches) === 1) {
            $decimal = parent::parseAmount($matches[1], $currency);

            return $decimal === null ? null : '-' . $decimal;
        }

        return parent::parseAmount($input, $currency);
    }

    protected function formatAmount(Money $money): string
    {
        return $money->isNegative()
            ? '(' . parent::formatAmount($money->absolute()) . ')'
            : parent::formatAmount($money);
    }
}
```

The defaults of all fields are set by `configureUsing()` of Filament, e.g. in the method `boot()` of a service
provider. They apply also to the subclasses of `MoneyInput`, so closures given there are preferred to the methods
of a custom field, and a field overrides them by its own settings:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;

MoneyInput::configureUsing(fn (MoneyInput $input): MoneyInput => $input->locale('en'));
```

The parser has to read back the amount written by the formatter of the field: the record is shown by the formatter
and the unchanged input is validated by the parser, so a format that the parser does not read fails the validation
of a record that has not been changed ("The price field must be a number.").

## Another field

The `money` rule works in any field of a form, e.g. in an own component for an older Filament. Filament validates
the fields with the prefix of their state (e.g. `data.price`) and does not rewrite the references of rules,
so a reference to another field (`'money:currency'`, `MoneyAmount::currencyField()` or `MoneyAmount::field()`)
does not work in it. Give the state of the other field from a callback instead,
e.g. `->rules(fn (Get $get): array => [MoneyAmount::currency($get('currency'))->lte(fn (): mixed => $get('total'))])`.
A field without `MoneyInput` keeps the state as it is, so it has to show money of a record as its decimal
and create the money when the form is saved, a cast in cents or with a currency column accepts only `Money`.

---

[Documentation](../README.md) · Next: [Customization](../customization.md)
