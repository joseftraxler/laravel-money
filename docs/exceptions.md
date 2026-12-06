# Exceptions

All exceptions thrown by the package implement the `MoneyException` interface, so `catch (MoneyException)`
catches any of them. Each of them also extends a standard PHP exception – `InvalidConfigurationException`
extends `\UnexpectedValueException`, `ExchangeRateException` for a failed [conversion](conversion.md) extends
`\RuntimeException`, `UndefinedMethodException` extends `\BadMethodCallException`, `UnsupportedQueryException`
for a query that the [aggregation macros of the Eloquent builder](comparisons-and-aggregation.md#queries) do not support
extends `\LogicException` and all others, including
`InvalidCastException` for an invalid cast definition and `InvalidRuleException` for a wrong use
of the [validation rule](validation.md), extend `\InvalidArgumentException`.

To validate an amount from a form before creating money, use the [`money` rule](validation.md). To validate
other input from users or other systems, catch the specific exceptions instead, so that an error
in the configuration or in a cast definition is not reported as invalid input:

<!-- docs-example: skip -->
```php
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Money;

try {
    // the presence and type of the fields are checked by the request validation
    $price = Money::fromHumanReadable($request->string('price')->toString(), $request->string('currency')->toString());
} catch (InvalidNumberException|InvalidCurrencyException) {
    // e.g. report a validation error
}
```

The exception classes and the interfaces `MoneyException` and `ZeroDivisorException` are public API, so you can
rely on them in `catch`. Their named constructors (e.g. `InvalidNumberException::becauseFloatIsNotFinite()`)
are `@internal` – they are meant only for the package itself and may be renamed or change their parameters
in any release.

---

[Documentation](README.md) · Next: [Design notes](design-notes.md)
