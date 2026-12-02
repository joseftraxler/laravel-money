<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Livewire\Exceptions;

use JosefTraxler\LaravelMoney\Exceptions\MoneyException;

/**
 * Thrown by the Livewire synthesizer of money when the meta of the state sent back by the browser is not the meta
 * it dehydrated, i.e. the class is not a class implementing Money that is not abstract or the currency is not
 * a currency code. The state is protected by the checksum of Livewire, so it means a tampered state.
 */
final class InvalidStateException extends \InvalidArgumentException implements MoneyException
{
    /** @internal */
    public static function becauseClassIsNotMoney(mixed $class): self
    {
        return new self(sprintf(
            'Livewire state of money must have a class implementing Money that is not abstract, %s given.',
            is_string($class) ? sprintf('"%s"', $class) : get_debug_type($class),
        ));
    }

    /** @internal */
    public static function becauseCurrencyIsNotIso4217(mixed $currency): self
    {
        return new self(sprintf(
            'Livewire state of money must have a valid ISO 4217 currency code, %s given.',
            is_string($currency) ? sprintf('"%s"', $currency) : get_debug_type($currency),
        ));
    }
}
