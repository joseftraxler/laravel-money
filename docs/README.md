# Documentation

1. [Getting started](getting-started.md) – configuration, basic usage and currency precision
2. [Creating money values](creating-money.md) – from decimals, cents, localized amounts, JSON and custom currencies
3. [Arithmetic](arithmetic.md) – operations, rounding, percentages, division by zero and allocation
4. [Conversion](conversion.md) – converting money to another currency by a rate or an exchange rate provider
5. [Comparisons and aggregation](comparisons-and-aggregation.md) – comparisons, sum, minimum, maximum, average and collections
6. [Formatting](formatting.md) – human-readable amounts in Blade and PHP
7. [Eloquent casts](eloquent-casts.md) – storing money as decimals or cents with a fixed or dynamic currency
8. [Validation](validation.md) – the `money` rule for amounts by the precision of their currency with comparisons and money from the request
9. Integrations
   - [Livewire](integrations/livewire.md) – money as a property of a component, editing and validating it
   - [Filament](integrations/filament.md) – the form field `MoneyInput` with a localized input and the currency
     of the model cast, and recipes for a plain `TextInput`: forms of models with a money cast, the `money` rule
     with the currency or a bound from another field and a cast with a currency column
10. [Customization](customization.md) – replacing the formatter, the parser, the data provider, the allocator
    and the exchange rate provider, custom currencies and money classes, casts and translations
11. [Exceptions](exceptions.md) – which exceptions are thrown and how to catch them
12. [Design notes](design-notes.md) – strict currency codes, precision caching and decimal normalization

See also the [README](../README.md) for installation and requirements, the [upgrade guide](../UPGRADE.md)
and the [contributing guide](../CONTRIBUTING.md).
