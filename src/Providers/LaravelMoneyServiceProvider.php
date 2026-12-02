<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Providers;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Validator;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

class LaravelMoneyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/money.php', 'money');

        $this->app->singletonIf(Contracts\MoneyFormatter::class, function () {
            return new MoneyFormatter();
        });

        $this->app->singletonIf(Contracts\MoneyDataProvider::class, function (Application $app) {
            return new MoneyDataProvider($app->make(Config::class));
        });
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
        $this->registerCollectionMacros();
    }

    /**
     * Registers the string rule "money" (e.g. "money:EUR" or "money:items.*.currency") with the check of MoneyAmount.
     * It is registered once the validator is resolved, as a dependent rule, so that the validator replaces
     * the asterisks of the currency field by the keys of the validated field.
     */
    private function registerValidationRule(): void
    {
        $this->callAfterResolving('validator', function (ValidationFactory $factory): void {
            $factory->extendDependent('money', function (string $attribute, mixed $value, array $parameters, Validator $validator): bool {
                /** @var array<array-key, string> $parameters */
                $failure = MoneyAmount::fromParameters($parameters)->setData($validator->getData())->failure($attribute, $value);
                if ($failure !== null) {
                    // the message of the failure is the fallback message of the rule, so a custom message
                    // of the application (e.g. "price.money") still takes precedence
                    $validator->fallbackMessages['money'] = $validator->getTranslator()
                        ->choice($failure['key'], $failure['number'], $failure['replace']);
                }
                return $failure === null;
            });

            // the placeholders :currency and :precision in a custom message
            $factory->replacer('money', function (string $message, string $attribute, string $rule, array $parameters, Validator $validator): string {
                /** @var array<array-key, string> $parameters */
                $replacements = MoneyAmount::fromParameters($parameters)->setData($validator->getData())->replacements($attribute);
                return strtr($message, array_combine(
                    array_map(static fn (string $placeholder): string => ':' . $placeholder, array_keys($replacements)),
                    $replacements,
                ));
            });
        });
    }

    private function registerCollectionMacros(): void
    {
        $this->registerMoneyAggregateMacro('sumMoney', Money::sum(...));
        $this->registerMoneyAggregateMacro('minMoney', Money::min(...));
        $this->registerMoneyAggregateMacro('maxMoney', Money::max(...));
        $this->registerMoneyAggregateMacro('avgMoney', Money::avg(...));
    }

    /**
     * Registers a collection macro that aggregates the money of the collection, null for no money.
     * The macro accepts a key (a string with dot notation or an integer) or a callback given an item and its key
     * as Collection::sum(), min(), max() and avg() do.
     *
     * @param Closure(Contracts\Money, Contracts\Money...): Money $aggregate
     */
    private function registerMoneyAggregateMacro(string $name, Closure $aggregate): void
    {
        // null values are skipped as in Collection::min() and max(), keys are removed,
        // because they would be unpacked as named arguments
        Collection::macro($name, function (callable|string|int|null $callback = null) use ($aggregate): ?Money {
            // an integer key as a string, as valueRetriever() declares, data_get() reads it the same
            /** @var list<Contracts\Money> $money */
            $money = $this->map($this->valueRetriever(is_int($callback) ? (string) $callback : $callback))->whereNotNull()->values()->all();
            return $money === [] ? null : $aggregate(...$money);
        });
    }
}
