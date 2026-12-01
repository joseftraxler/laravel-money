# Laravel Money

[![Latest Version on Packagist](https://img.shields.io/packagist/v/joseftraxler/laravel-money.svg?style=flat-square)](https://packagist.org/packages/joseftraxler/laravel-money)
[![Total Downloads](https://img.shields.io/packagist/dt/joseftraxler/laravel-money.svg?style=flat-square)](https://packagist.org/packages/joseftraxler/laravel-money)
![PHP Version](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=flat-square&logo=php)
![Laravel Version](https://img.shields.io/badge/Laravel-12%2B-FF2D20?style=flat-square&logo=laravel)
![License](https://img.shields.io/badge/license-MIT-green.svg?style=flat-square)
[![CI](https://github.com/joseftraxler/laravel-money/actions/workflows/CI.yml/badge.svg)](https://github.com/joseftraxler/laravel-money/actions/workflows/CI.yml)

A lightweight Laravel package for working with money values, currencies, formatting, arithmetic operations, and Eloquent casts.

Laravel Money provides a small immutable `Money` value object with currency-aware precision handling and convenient integration for Laravel applications.
It is inspired by [`moneyphp/money`](https://github.com/moneyphp/money), but has no dependency on it and is designed
for Laravel – currency precision from configuration, Eloquent casts and value objects that are easy to work with in tests.

## Features

- Immutable `Money` value object
- ISO 4217-style currency code validation
- Currency-specific precision support
- Decimal and cents-based factory methods
- Parsing of localized amounts
- Exact arithmetic operations using `bcmath`
- Lossless allocation of amounts by ratios or into equal parts
- Sum, minimum, maximum and average of amounts, also as Laravel collection macros
- Human-readable formatting using PHP `intl`
- Eloquent casts for decimal and cents database columns
- Support for fixed currency and currency-column casts
- Laravel auto-discovery
- Publishable configuration

## Requirements

- PHP 8.4+
- Laravel 12 or 13
- PHP `bcmath` and `intl` extensions

## Installation

Install the package via Composer:

```bash
composer require joseftraxler/laravel-money
```

The service provider is registered automatically through Laravel package discovery.

## Documentation

- [Getting started](docs/getting-started.md) – configuration, basic usage and currency precision
- [Creating money values](docs/creating-money.md)
- [Arithmetic](docs/arithmetic.md) – including rounding, division by zero and allocation
- [Comparisons and aggregation](docs/comparisons-and-aggregation.md) – including collection macros
- [Formatting](docs/formatting.md)
- [Eloquent casts](docs/eloquent-casts.md)
- [Exceptions](docs/exceptions.md)
- [Design notes](docs/design-notes.md)

Upgrading from 1.x is described in [UPGRADE.md](UPGRADE.md).

## Contributing

Contributions are welcome, see [CONTRIBUTING.md](CONTRIBUTING.md) for testing, the development image and the coding conventions.

## License

MIT License © [Josef Traxler](https://github.com/joseftraxler)

See the [LICENSE](LICENSE) file for details.

## Support

- **Issues:** [GitHub Issues](https://github.com/joseftraxler/laravel-money/issues)
- **Source:** [GitHub Repository](https://github.com/joseftraxler/laravel-money)
