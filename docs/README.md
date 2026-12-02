# Documentation

1. [Getting started](getting-started.md) – configuration, basic usage and currency precision
2. [Creating money values](creating-money.md) – from decimals, cents, localized amounts, JSON and custom currencies
3. [Arithmetic](arithmetic.md) – operations, rounding, division by zero and allocation
4. [Comparisons and aggregation](comparisons-and-aggregation.md) – comparisons, sum, minimum, maximum, average and collections
5. [Formatting](formatting.md) – human-readable amounts in Blade and PHP
6. [Eloquent casts](eloquent-casts.md) – storing money as decimals or cents with a fixed or dynamic currency
7. [Validation](validation.md) – the `money` rule for amounts by the precision of their currency with comparisons and money from the request
8. Integrations
   - [Livewire](integrations/livewire.md) – money as a property of a component, editing and validating it
   - [Filament](integrations/filament.md) – forms of models with a money cast, the `money` rule with the currency
     or a bound from another field and a cast with a currency column
9. [Exceptions](exceptions.md) – which exceptions are thrown and how to catch them
10. [Design notes](design-notes.md) – strict currency codes, precision caching and decimal normalization

See also the [README](../README.md) for installation and requirements, the [upgrade guide](../UPGRADE.md)
and the [contributing guide](../CONTRIBUTING.md).
