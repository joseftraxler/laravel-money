# Contributing

Contributions are welcome.

## Testing

Run the test suite:

```bash
composer test
```

CI runs the tests on PHP 8.4, 8.5 and 8.6 with the highest versions of the dependencies and once on PHP 8.4
with the lowest versions allowed by `composer.json` (`composer update --prefer-lowest --prefer-stable`), which
reveals a too low minimal constraint.

`FloatConverterTest::testDoesNotDependOnTheLocale()` needs a locale with a decimal comma (`de_DE.UTF-8`
or `cs_CZ.UTF-8`) and is skipped without it. CI and the development image below install `de_DE.UTF-8` and set
`LARAVEL_MONEY_REQUIRE_LOCALE=1`, which makes the test fail instead when the locale is missing.

Show code coverage (requires a coverage driver such as PCOV or Xdebug, the development image below has PCOV).
CI requires 100 % line coverage:

```bash
composer coverage
```

Run static analysis, which also reports the use of APIs marked `@deprecated` in PHP, Laravel and other dependencies
(by [phpstan-deprecation-rules](https://github.com/phpstan/phpstan-deprecation-rules)):

```bash
composer stan
```

Check code style:

```bash
composer cs
```

Fix code style:

```bash
composer cs-fix
```

To run them without installing PHP and its extensions locally, use the development image from `Dockerfile`
(PHP 8.5 by default, another version can be set with `--build-arg PHP_VERSION=8.4`):

```bash
docker build -t laravel-money-dev .
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev composer install
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev composer test
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev composer coverage
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev composer stan
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev composer cs
```

### Mutation testing

In a pull request, [Infection](https://infection.github.io/) mutates the changed lines of `src` (e.g. `<` to `<=`)
in the job `mutation-testing` in `CI.yml`. It is informative only, it does not fail the checks: escaped mutants
(that no test kills) are annotated on their lines in "Files changed", the statistics are in the job summary.
Equivalent mutants (that cannot change the behavior) are ignored with a reason in `infection.json5`.
Infection is installed by [Phive](https://phar.io/) in the version of `.phive/phars.xml`, it can be run also locally:

```bash
phive install --trust-gpg-keys C6D76C329EBADE2FB9C458CFC5095986493B4AA0
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev php tools/infection --only-covering-test-cases
```

### Complexity

In a pull request, [PHPMD](https://phpmd.org/) checks the complexity of `src` (e.g. the cyclomatic complexity
of a method above 10 or its NPath complexity above 200) in the job `phpmd` in `CI.yml`. It is informative only,
it does not fail the checks: the findings are annotated on their lines and listed in the job summary.
Its rules are in `phpmd.xml`, it can be run also locally from the PHAR of PHPMD 3 (CI installs the latest 3.x):

```bash
curl -sSL --create-dirs -o build/phpmd/phpmd.phar \
    https://github.com/phpmd/phpmd/releases/download/3.0.0/phpmd.phar
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev \
    php build/phpmd/phpmd.phar analyze src --ruleset phpmd.xml
```

### Dependencies

In a pull request, [composer-dependency-analyser](https://github.com/shipmonk-rnd/composer-dependency-analyser)
checks in the job `dependencies` in `CI.yml` that the code uses only the packages and extensions required
in `composer.json` (those used in `src` in `require`, those used only in `tests` in `require-dev`) and that
every package in `require` is used. It is informative only, it does not fail the checks, its findings are
in the job summary.
Allowed findings (e.g. the optional Livewire) are ignored with a reason in its configuration in `CI.yml`.

### Integrations

The integrations with optional extensions (`src/Integrations`, e.g. Livewire) are not tested with the package
itself, but in a Laravel application built from `laravel/laravel` in `build/app` (ignored by Git), which installs
the package from this directory and registers it by the package discovery. Their tests are in `tests/Application`
and require 100 % line coverage of `src/Integrations`. The forms of Filament (`tests/Application/Filament`) are tested
only after the upgrade, which installs Filament 5, and they are skipped without it, so the integration of Filament
(`src/Integrations/Filament`) is measured by `bin/test-app` (`phpunit.app.xml`) and analysed by `composer stan-app`
(`phpstan.app.php`) only in the application with Filament:

```bash
composer test-app          # builds the application with Laravel 12 and Livewire 3 and runs the tests with coverage
composer test-app-upgrade  # upgrades it to Laravel 13, Livewire 4 and Filament 5 and runs the tests again
                           # with coverage, a skipped test fails
composer stan-app          # static analysis of src/Integrations with the dependencies of the application
```

The versions can be given to the scripts in `bin`, e.g. `bin/build-test-app '^13.0' '^4.0'` and then `bin/test-app`
(`bin/test-app --no-coverage` runs the tests without a coverage driver), `bin/upgrade-test-app '^13.0' '^4.0' '^5.0'`
takes the version of Filament as the third one. Laravel 12 does not support PHP 8.6, so build it with PHP 8.5
and upgrade it with PHP 8.6, as CI does (CI measures the coverage after the upgrade on PHP 8.5, as PCOV may not
be released for PHP 8.6 yet), in the development images of both versions (Filament needs the extension zip, which
images built before it was added to `Dockerfile` do not have):

```bash
docker build --build-arg PHP_VERSION=8.5 -t laravel-money-dev:8.5 .
docker build --build-arg PHP_VERSION=8.6 -t laravel-money-dev:8.6 .
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev:8.5 composer test-app
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app laravel-money-dev:8.6 composer test-app-upgrade
```

## Dependencies

Dependabot (`.github/dependabot.yml`) updates the GitHub Actions used by the workflows once a week in one pull request
with the commit type `ci`, so it does not release a version. The Composer dependencies are not updated by it:
the lock file is not committed and the constraints in `composer.json` are maintained by hand.

Only a new major version of Laravel comes as a pull request of Renovate (`.github/renovate.json` with the shared preset
of [joseftraxler/.github](https://github.com/joseftraxler/.github)), which widens the constraints of `illuminate/*`
(e.g. `^12.26.1 || ^13.0` to `^12.26.1 || ^13.0 || ^14.0`) and is verified by CI; the versions of Laravel
in the job `integrations` in `CI.yml` and the dropped old versions are updated by hand.

A new PHP version is reported by the weekly workflow `php-versions.yml`: it opens an issue "Support PHP x.y"
for a supported PHP version that the constraint of `php` in `composer.json` does not allow or the matrix of `CI.yml`
does not test.

## Pull requests

Before opening a pull request, please ensure:

- tests pass: `composer test` (they also run the PHP examples in the documentation and check the results after `// =>`)
- code coverage stays at 100 %: `composer coverage`
- the tests of the integrations pass: `composer test-app` and `composer test-app-upgrade` (both with 100 % coverage)
- code style passes: `composer cs`
- static analysis passes: `composer stan`
- commit messages follow [Conventional Commits](https://www.conventionalcommits.org/) (e.g. `feat: …`, `fix: …`,
  `feat!: …` for breaking changes), releases and the changelog are generated from them

## Coding conventions

### Named arguments for literals

A literal whose meaning is not clear without the signature (`true`, `false`, `null` or a number) is passed
as a named argument, e.g. `in_array($x, $list, strict: true)` or `bcadd($a, '0', scale: 0)`.

### Exceptions

Exceptions are concrete classes extending the PHP exception that fits them
(e.g. `\InvalidArgumentException`) and implementing `MoneyException`. A class is `final` unless it has subclasses
(`final` is not used for classes that may be worth mocking). Exceptions are created by named constructors
describing the cause with the `because` prefix, e.g. `InvalidCurrencyException::becauseCodeIsNotIso4217($code)`,
and marked `@internal`, as they are not public API.

### Assertions

Runtime checks of arguments are written with `Assert` (`src/Support/Assert.php`), whose entry point is chosen
by the role of the value: `Assert::that()` for money, `thatAmount()`, `thatDivisor()`, `thatRatios()`, `thatJson()`,
`thatConfig()` and others. Each of them returns an assertion class from `src/Support/Assertions/`, which offers
only the checks that fit its role.

- `is…` and `has…` check a single value, `are…` and `have…` a collection as a whole,
  e.g. `Assert::thatRatios($ratios)->areGiven()`.
- The checks return an assertion (usually the same one), so they can be chained, and `value()` returns the given value with the type
  narrowed by the checks:

  ```php
  $divisor = Assert::thatDivisor($divisor)->isInDecimalNotation()->isNonZero()->value();
  ```

- The public signatures keep their type annotations (`numeric-string` etc.), the assertions are only
  the runtime check.

### Regular expressions for validation

Regular expressions validating input end with `\z`, not `$`, which also matches before a trailing newline.

### Data providers

A data provider is named after its test: `testSomething` → `dataSomethingProvider`. A few simple cases
are given by `#[TestWith]` instead.

### Examples in the documentation

Examples in the documentation show meaningful usage rather than edge cases. They are run by the tests,
which check the result written after `// =>`. A block that cannot run (e.g. it needs a database) is preceded
by `<!-- docs-example: skip -->` and only checked for syntax errors.

### Breaking changes

A commit with `!` (e.g. `feat!: …`) has a `BREAKING CHANGE:` footer in its body with a short description
and an example before and after the change, a longer list links to an anchor in [UPGRADE.md](UPGRADE.md).
semantic-release puts the footer into the release notes. An illustrative example:

```text
refactor!: accept only RoundMode in multiply(), divide() and round()

BREAKING CHANGE: multiply(), divide() and round() accept only RoundMode.

Before: $money->round(\RoundingMode::HalfEven)
After: $money->round(RoundMode::fromNative(\RoundingMode::HalfEven))
```
