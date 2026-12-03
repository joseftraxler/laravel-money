<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Livewire;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Integrations\Livewire\Assertions\Meta;
use JosefTraxler\LaravelMoney\Integrations\Livewire\Exceptions\InvalidStateException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\FloatConverter;
use Livewire\Mechanisms\HandleComponents\Synthesizers\Synth;

/**
 * Livewire synthesizer of money, so that money can be a property of a component or a part of its state
 * (e.g. the data of a Filament form filled from a model with a money cast). Money is dehydrated to its decimal
 * with the class and the currency code in the meta and hydrated back by fromDecimal() of the class.
 *
 * The meta comes from the snapshot protected by the checksum of Livewire, so an invalid class or currency
 * is a tampered state and throws. The amount is the input of the user (e.g. "7.255" for EUR or "abc"), so an amount
 * that is not accepted by fromDecimal() without rounding is returned as it is for the validation to report it,
 * an empty one (null or "") is null.
 *
 * Money is validated as it is, also as a property of a component (the synthesizer does not unwrap it to its decimal),
 * so the rule money checks its currency too.
 *
 * @internal registered by LivewireIntegrationServiceProvider, Livewire creates it by its class name
 */
class MoneySynth extends Synth
{
    public static string $key = 'laravel-money';

    public static function match(mixed $target): bool
    {
        return $target instanceof Contracts\Money;
    }

    /**
     * @return array{numeric-string, array{class: class-string<Contracts\Money>, currency: string}}
     */
    public function dehydrate(Contracts\Money $target): array
    {
        return [$target->getDecimal(), ['class' => $target::class, 'currency' => $target->getCurrency()->getCode()]];
    }

    /**
     * @param array<array-key, mixed> $meta
     *
     * @throws InvalidStateException when the class is not a class implementing Money that is not abstract
     *                               or the currency is not a currency code
     */
    public function hydrate(mixed $value, array $meta): mixed
    {
        ['class' => $class, 'currency' => $currency] = Meta::of($meta)->hasMoneyClass()->hasCurrencyCode()->value();

        if ($value === null || $value === '') {
            return null;
        }
        // a float is checked with 15 significant digits as by the rule money, fromDecimal() would round it
        $decimal = match (true) {
            is_int($value) => (string) $value,
            is_float($value) && is_finite($value) => FloatConverter::toDecimal($value),
            default => $value,
        };
        if (! is_string($decimal)) {
            return $value;
        }

        try {
            return $class::fromDecimal(Assert::thatAmount($decimal)->isInDecimalNotation()->value(), $currency);
        } catch (InvalidNumberException) {
            return $value;
        }
    }
}
