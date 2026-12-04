# Conversion

- [Converting by a rate](#converting-by-a-rate)
- [Converting by an exchange rate provider](#converting-by-an-exchange-rate-provider)
  - [Binding a provider](#binding-a-provider)

## Converting by a rate

`convertWithRate()` converts money to another currency by an explicit rate, the value of one unit of the currency
of the money in the target currency:

```php
Money::EUR('100.00')->convertWithRate('CZK', '25.12'); // => 2512.00 CZK
Money::CZK('2512.00')->convertWithRate('EUR', '0.0398'); // => 99.98 EUR
```

The amount is multiplied by the rate exactly with `bcmath` and the product is rounded half up to the precision
of the target currency, as in [`multiply()`](arithmetic.md). Another rounding mode can be given as the third argument:

```php
use JosefTraxler\LaravelMoney\Enums\RoundMode;

Money::EUR('100.00')->convertWithRate('JPY', '161.235'); // => 16124 JPY
Money::EUR('100.00')->convertWithRate('JPY', '161.235', RoundMode::HalfEven); // => 16124 JPY
Money::EUR('100.00')->convertWithRate('JPY', '161.235', RoundMode::TowardsZero); // => 16123 JPY
Money::EUR('100.01')->convertWithRate('BHD', '0.41234'); // => 41.238 BHD
Money::EUR('-10.00')->convertWithRate('USD', '1.08765', RoundMode::Down); // => -10.88 USD
```

The rate must be a positive numeric-string in decimal notation with any number of decimal places. A rate that is zero,
negative or not in decimal notation (e.g. `"1e2"`, `" 1"` or `"25,12"`) throws `InvalidNumberException`. The rate
is a string, so that it is used exactly as published, e.g. by a bank, and not as the binary value of a float.

Money in the target currency is returned as it is, the rate is only validated:

```php
Money::EUR('100.00')->convertWithRate('EUR', '25.12'); // => 100.00 EUR
```

## Converting by an exchange rate provider

`convertTo()` gets the rate from the exchange rate provider bound to
`JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider` and converts the money by `convertWithRate()`,
rounded half up as in [`multiply()`](arithmetic.md). Without a date it converts by the current rate, the date
of a historical rate can be given as the second argument:

<!-- docs-example: skip -->
```php
Money::EUR('100.00')->convertTo('CZK'); // e.g. 2512.00 CZK
$total = Money::EUR('100.00')->convertTo('CZK', $invoice->issued_at);
```

For another rounding mode, get the rate from the provider through the facade
`JosefTraxler\LaravelMoney\Facades\ExchangeRateProvider` and give it to `convertWithRate()`:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Facades\ExchangeRateProvider;

$rate = ExchangeRateProvider::rate(Currency::of('EUR'), Currency::of('CZK'), $invoice->issued_at);
$total = Money::EUR('100.00')->convertWithRate('CZK', $rate, RoundMode::Down);
```

Money in the target currency is returned as it is without asking the provider. The rate of the provider
is checked like the rate of `convertWithRate()`, an invalid rate throws `ExchangeRateException`, as the error
is in the provider and not in the caller.

### Binding a provider

The package ships no exchange rates. Until an application binds its own provider, `convertTo()` throws
`ExchangeRateException` with a message that a provider has to be bound. A provider returns the rate of one unit
of the source currency in the target currency as a numeric-string. The date is `null` for the current rate (today),
a provider without historical rates ignores it. When it knows no rate, it throws an exception of its own,
which `convertTo()` passes through unchanged:

<!-- docs-example: skip -->
```php
use App\Models\ExchangeRate;
use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider;

// the rates stored in the database, e.g. imported daily from a bank, in a decimal column (e.g. decimal(18, 8))
// that the model casts to a string, e.g. 'rate' => 'decimal:8', and not to a float, which could lose digits
// or be written as "2.5E-5"
final class DatabaseExchangeRateProvider implements ExchangeRateProvider
{
    public function rate(Currency $from, Currency $to, ?\DateTimeInterface $date = null): string
    {
        $rate = ExchangeRate::query()
            ->where('from', $from->getCode())
            ->where('to', $to->getCode())
            ->whereDate('valid_on', '<=', $date ?? now())
            ->latest('valid_on')
            ->value('rate');

        if ($rate === null) {
            throw new \RuntimeException(sprintf(
                'No rate of %s to %s on %s.',
                $from->getCode(),
                $to->getCode(),
                ($date ?? now())->format('Y-m-d'),
            ));
        }
        if (! is_string($rate)) {
            throw new \UnexpectedValueException('The rate must be cast to a string by the decimal cast.');
        }

        return $rate;
    }
}

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ExchangeRateProvider::class, DatabaseExchangeRateProvider::class);
    }
}
```

The provider can also be used directly through the facade `JosefTraxler\LaravelMoney\Facades\ExchangeRateProvider`,
e.g. `ExchangeRateProvider::rate(Currency::of('EUR'), Currency::of('CZK'))`. See [customization](customization.md)
for the other services an application may replace.

---

[Documentation](README.md) · Next: [Comparisons and aggregation](comparisons-and-aggregation.md)
