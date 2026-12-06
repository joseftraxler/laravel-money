# Design notes

## Strict currency codes

Currency codes are validated as three-letter ISO 4217-style codes. Whitespace is not trimmed automatically. This is intentional: invalid or unnormalized input should be handled before creating a currency value.

## Precision caching

Currency precision is resolved from configuration and cached per currency code. This keeps the package efficient when many money objects are created during a request.

## Decimal normalization

Money amounts are normalized according to currency precision:

```php
Money::EUR('10'); // => 10.00 EUR
Money::JPY('10'); // => 10 JPY
```

---

[Documentation](README.md)
