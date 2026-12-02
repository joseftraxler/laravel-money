# Livewire

- [Money in a component](#money-in-a-component)
- [Editing money](#editing-money)
- [Validation](#validation)
- [Invalid state](#invalid-state)

Livewire keeps the state of a component between requests only for scalars, arrays and types with a synthesizer,
so the package registers a synthesizer of money when [Livewire](https://livewire.laravel.com) 3 or 4 is installed.
Livewire is not a dependency of the package, nothing has to be configured. An application that registered its own
synthesizer of money can remove it.

The synthesizer is meant for component properties and for the state of forms with a fixed currency, for
[Filament](filament.md) forms see their page.

## Money in a component

`Money` can be a property of a component or a part of its state, e.g. an item of an array property:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Money;
use Livewire\Component;

class Checkout extends Component
{
    public Money $total;

    public function mount(Order $order): void
    {
        $this->total = $order->total;
    }
}
```

The money is sent to the browser as its decimal (`"19.99"`, which `wire:model` shows in an input) with its class
and currency code, and it is created again by `fromDecimal()` of its class, so a class extending `Money`
stays the same class.

## Editing money

The amount sent back by the browser is the input of the user. An amount that `fromDecimal()` accepts without rounding
is money in the currency of the state again, an empty input (`""` or `null`) is `null`. Any other amount, e.g.
`"7.255"` for EUR or `"abc"`, is kept as it is, so that the validation reports it instead of a server error. The state
then has no currency, so the input stays a string also after the user corrects it. Type an editable property
to accept it and validate it by the [`money` rule](../validation.md), which checks the currency of money as well
as an amount:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Money;
use Livewire\Component;

class EditPrice extends Component
{
    public Product $product;

    public Money|string|null $price = null;

    public function mount(): void
    {
        $this->price = $this->product->price;
    }

    public function save(): void
    {
        $price = $this->validate(['price' => ['required', 'money:EUR,gt:0']])['price'];

        // money in EUR as it was loaded or edited, or a corrected input validated as an amount in EUR
        $this->product->update(['price' => $price instanceof Money ? $price : Money::fromDecimal($price, 'EUR')]);
    }
}
```

`validate()` returns the money itself, so its currency is kept, money in another currency than the rule fails
the validation. Only a string input is turned into money, in the currency the rule has validated it for.

A property typed only `Money` (or `?Money`) cannot hold an invalid input, Livewire then fails the request.
A property without money (e.g. `null` at first) has no currency in its state, so an input is kept as a string.

## Validation

Money is validated as it is, as a property of a component as well as nested in an array property
(e.g. `public array $form` or the data of a Filament form), it is not converted to its decimal, so that
the currency is validated too. The `money` rule accepts money in its currency (money in another currency fails
as an invalid currency) and compares it by its decimal. Other rules of Laravel do not know money: `numeric` fails
for it ("The price field must be a number."), the size rules (`min`, `max`, `between`…) without `numeric` silently
compare the length of its text (`"€1,000,000.00"` passes `max:100`, `min:10` fails as "at least 10 characters"),
not the amount, and `same`, `different` and `confirmed` compare the objects (`===`), not their amounts. Do not use
them with money, validate it by the `money` rule and give the bounds there (`gt`, `max`…):

<!-- docs-example: skip -->
```php
$this->validate([
    'price' => ['required', 'money:EUR,gt:0,max:10000'],
    'form.total' => ['required', 'money:EUR,gte:0'],
]);
```

## Invalid state

The class and the currency of the money come from the snapshot of the component, which Livewire protects
by a checksum. A class that does not implement `Money` (or is abstract) and a currency that is not a currency code
throw `JosefTraxler\LaravelMoney\Integrations\Livewire\Exceptions\InvalidStateException` as a tampered state,
nothing else is created from the state.

---

[Documentation](../README.md) · Next: [Filament](filament.md)
