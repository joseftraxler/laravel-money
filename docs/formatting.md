# Formatting

In Laravel Blade, money values are automatically formatted according to the current locale.

For example, in `en_US`, this may render as `€12.35`:

```blade
{{ Money::EUR('12.35') }}
```

Formatting uses PHP `NumberFormatter`, so the `intl` extension is required.
The amount is not converted through a float, so all its digits are kept:

```php
Money::EUR('12345678901234567.89')->toHumanReadable(locale: 'en_US'); // => "€12,345,678,901,234,567.89"
```

You can specify a custom locale:

```blade
{{ Money::EUR('12.34')->toHumanReadable(locale: 'cs_CZ') }}
```

For `cs_CZ`, this may render as `12,34 €`.

The formatter can be replaced by the application, see [customization](customization.md#formatter).

---

[Documentation](README.md) · Next: [Eloquent casts](eloquent-casts.md)
