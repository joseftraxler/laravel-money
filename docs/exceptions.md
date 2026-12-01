# Exceptions

All exceptions thrown by the package implement the `MoneyException` interface, so `catch (MoneyException)`
catches any of them. Each of them also extends a standard PHP exception – `InvalidConfigurationException`
extends `\UnexpectedValueException`, `UndefinedMethodException` extends `\BadMethodCallException`
and all others, including `InvalidCastException` for an invalid cast definition, extend `\InvalidArgumentException`.

To validate input from users or other systems, catch the specific exceptions instead, so that an error
in the configuration or in a cast definition is not reported as invalid input:

<!-- readme-example: skip -->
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

---

[Documentation](README.md) · Next: [Design notes](design-notes.md)
