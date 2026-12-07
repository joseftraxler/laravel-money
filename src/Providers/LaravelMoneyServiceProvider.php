<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Providers;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Validator;
use JosefTraxler\LaravelMoney\Allocators\Allocator;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\ExchangeRateException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Facades\MoneyDataProvider as MoneyDataProviderFacade;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter;
use JosefTraxler\LaravelMoney\Integrations\Livewire\LivewireIntegrationServiceProvider;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Parsers\AmountParser;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\MoneyColumnAggregate;
use Livewire\LivewireManager;

class LaravelMoneyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/money.php', 'money');

        $this->app->singletonIf(Contracts\MoneyFormatter::class, fn () => new MoneyFormatter());
        $this->app->singletonIf(Contracts\AmountParser::class, fn () => new AmountParser());
        $this->app->singletonIf(Contracts\Allocator::class, fn () => new Allocator());
        // the package ships no rates, until an application binds its own provider, convertTo() tells to bind one
        $this->app->singletonIf(Contracts\ExchangeRateProvider::class, fn () => new class () implements Contracts\ExchangeRateProvider {
            public function rate(Contracts\Currency $from, Contracts\Currency $to, ?\DateTimeInterface $date = null): string
            {
                throw ExchangeRateException::becauseNoProviderIsBound($from, $to);
            }
        });
        $this->app->singletonIf(
            Contracts\MoneyDataProvider::class,
            fn (Application $app) => new MoneyDataProvider($app->make(Config::class)),
        );

        // the integrations with optional extensions are registered only when the extension is installed
        if (class_exists(LivewireManager::class)) {
            $this->app->register(LivewireIntegrationServiceProvider::class);
        }
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../../config/money.php' => App::configPath('money.php'),
        ], 'money-config');

        $this->loadTranslationsFrom(__DIR__ . '/../../lang', 'money');
        $this->publishes([
            __DIR__ . '/../../lang' => App::langPath('vendor/money'),
        ], 'money-lang');

        $this->registerValidationRule();
        $this->registerRequestMacro();
        $this->registerCollectionMacros();
        $this->registerBuilderMacros();
    }

    /**
     * Registers the string rule "money" (e.g. "money:EUR" or "money:items.*.currency") with the check of MoneyAmount.
     * It is registered once the validator is resolved, as a dependent rule, so that the validator replaces
     * the asterisks of the currency field by the keys of the validated field.
     */
    private function registerValidationRule(): void
    {
        $this->callAfterResolving('validator', function (ValidationFactory $factory): void {
            // the placeholders of the last failure by the validator and the attribute, to replace them in a custom
            // message without checking the amount again; the validator replaces them right after the failure,
            // the entries are removed with their validators
            /** @var \WeakMap<Validator, array<string, array<string, string>>> $placeholders */
            $placeholders = new \WeakMap();

            $factory->extendDependent('money', function (string $attribute, mixed $value, array $parameters, Validator $validator) use ($placeholders): bool {
                /** @var list<string> $parameters */
                $failure = MoneyAmount::fromParameters($parameters)
                    ->setData($validator->getData())
                    ->setValidator($validator)
                    ->failure($attribute, $value);
                if ($failure === null) {
                    return true;
                }
                // the message of the failure is the fallback message of the rule, so a custom message
                // of the application (e.g. "price.money") still takes precedence
                $validator->fallbackMessages['money'] = $validator->getTranslator()
                    ->choice($failure['key'], $failure['number'], $failure['replace']);
                $placeholders[$validator] = [$attribute => $failure['replace']];
                return false;
            });

            // the placeholders :currency, :precision, :value, :decimal and :other in a custom message
            $factory->replacer('money', function (string $message, string $attribute, string $rule, array $parameters, Validator $validator) use ($placeholders): string {
                $replace = $placeholders[$validator][$attribute] ?? [];
                return strtr($message, [
                    ':currency' => $replace['currency'] ?? '',
                    ':precision' => $replace['precision'] ?? '',
                    ':value' => $replace['value'] ?? '',
                    ':decimal' => $replace['decimal'] ?? '',
                    ':other' => $replace['other'] ?? '',
                ]);
            });
        });
    }

    /**
     * Registers Request::money(), which creates money from an amount of the request, null for an empty one.
     * The currency is given, read from a field of the request or the default one. A string is read in decimal
     * notation, or with a locale in its format as by Money::fromHumanReadable() (as the rule money with the locale
     * reads it), numbers as by Money::fromDecimal(). It is meant for validated input, so invalid input throws
     * as Money::fromDecimal() or Money::fromHumanReadable() does.
     */
    private function registerRequestMacro(): void
    {
        // the macro is bound to the request, so it calls the private method by a callable created here
        $money = self::moneyFromRequest(...);
        Request::macro('money', function (
            string $key,
            string|Contracts\Currencyable|null $currency = null,
            ?string $currencyField = null,
            ?string $locale = null,
        ) use ($money): ?Money {
            return $money($this, $key, $currency, $currencyField, $locale);
        });
    }

    private static function moneyFromRequest(
        Request $request,
        string $key,
        string|Contracts\Currencyable|null $currency,
        ?string $currencyField,
        ?string $locale,
    ): ?Money {
        $amount = $request->input($key);
        if ($amount === null || $amount === '') {
            return null;
        }
        if (! is_int($amount) && ! is_float($amount) && ! is_string($amount)) {
            throw InvalidNumberException::becauseAmountIsNotInDecimalNotation(get_debug_type($amount));
        }
        // the currency is checked before the notation of the amount
        $currency = self::requestCurrency($request, $currency, $currencyField);
        if ($locale !== null && is_string($amount)) {
            return Money::fromHumanReadable($amount, $currency, $locale);
        }

        return Money::fromDecimal(
            is_string($amount) ? Assert::thatAmount($amount)->isInDecimalNotation()->value() : $amount,
            $currency,
        );
    }

    /**
     * The given currency, the currency read from the field of the request or the default one.
     *
     * @return non-empty-string|Contracts\Currencyable
     */
    private static function requestCurrency(
        Request $request,
        string|Contracts\Currencyable|null $currency,
        ?string $currencyField,
    ): string|Contracts\Currencyable {
        $currency ??= $currencyField !== null
            ? $request->input($currencyField)
            : MoneyDataProviderFacade::defaultCurrency()
                ?? throw InvalidConfigurationException::becauseDefaultCurrencyIsMissing();
        if (! is_string($currency) && ! $currency instanceof Contracts\Currencyable) {
            throw InvalidCurrencyException::becauseCurrencyIsNeitherCodeNorCurrencyable($currency);
        }
        if ($currency === '') {
            throw InvalidCurrencyException::becauseCodeIsNotIso4217($currency);
        }
        return $currency;
    }

    private function registerCollectionMacros(): void
    {
        $this->registerMoneyAggregateMacro('sumMoney', Money::sum(...));
        $this->registerMoneyAggregateMacro('minMoney', Money::min(...));
        $this->registerMoneyAggregateMacro('maxMoney', Money::max(...));
        $this->registerMoneyAggregateMacro('avgMoney', Money::avg(...));
    }

    /**
     * Registers a collection macro that aggregates the money of the collection, null or the default for no money.
     * The macro accepts a key (a string with dot notation or an integer) or a callback given an item and its key
     * as Collection::sum(), min(), max() and avg() do.
     *
     * @param Closure(Contracts\Money, Contracts\Money...): Money $aggregate
     */
    private function registerMoneyAggregateMacro(string $name, Closure $aggregate): void
    {
        // the macro is bound to the collection, so it calls the private method by a callable created here
        $defaultMoney = self::aggregateDefault(...);
        // null values are skipped as in Collection::min() and max(), keys are removed,
        // because they would be unpacked as named arguments
        Collection::macro($name, function (
            callable|string|int|null $callback = null,
            Contracts\Money|Contracts\Currencyable|string|null $default = null,
        ) use ($aggregate, $defaultMoney): ?Contracts\Money {
            $default = $defaultMoney($default);
            // an integer key as a string, as valueRetriever() declares, data_get() reads it the same
            /** @var list<Contracts\Money> $money */
            $money = $this->map($this->valueRetriever(is_int($callback) ? (string) $callback : $callback))->whereNotNull()->values()->all();
            return $money === [] ? $default : $aggregate(...$money);
        });
    }

    private function registerBuilderMacros(): void
    {
        $this->registerMoneyColumnAggregateMacro('sumMoney', 'sum');
        $this->registerMoneyColumnAggregateMacro('minMoney', 'min');
        $this->registerMoneyColumnAggregateMacro('maxMoney', 'max');
        $this->registerMoneyColumnAggregateMacro('avgMoney', 'avg');
    }

    /**
     * Registers a macro of the Eloquent builder that aggregates a money column of the query in SQL and creates money
     * of the result by the money cast of the column, null or the default for no money (see MoneyColumnAggregate).
     *
     * @param 'sum'|'min'|'max'|'avg' $function
     */
    private function registerMoneyColumnAggregateMacro(string $name, string $function): void
    {
        // the macro is bound to the builder, so it calls the private method by a callable created here
        $defaultMoney = self::aggregateDefault(...);
        EloquentBuilder::macro($name, function (
            string $column,
            Contracts\Money|Contracts\Currencyable|string|null $default = null,
        ) use ($defaultMoney, $function): ?Contracts\Money {
            /** @var EloquentBuilder<Model> $this */
            return MoneyColumnAggregate::of($this, $function, $column, $defaultMoney($default));
        });
    }

    /**
     * The default of an empty aggregate: the given money or zero in the given currency, null without a default.
     * It is created before aggregating, so an invalid currency throws also for money to aggregate.
     *
     * @template TMoney of Contracts\Money
     * @param TMoney|Contracts\Currencyable|string|null $default
     * @return TMoney|Money|null
     *
     * @throws InvalidCurrencyException when the currency code is not a three-letter code (also an empty one)
     */
    private static function aggregateDefault(Contracts\Money|Contracts\Currencyable|string|null $default): ?Contracts\Money
    {
        if ($default === '') {
            // Money::zero() accepts only a non-empty code, it throws the same for an empty one as for any invalid one
            throw InvalidCurrencyException::becauseCodeIsNotIso4217($default);
        }
        return is_string($default) || $default instanceof Contracts\Currencyable ? Money::zero($default) : $default;
    }
}
