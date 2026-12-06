<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when a money cast definition is invalid, i.e. it has no currency and there is no default currency,
 * its currency or currency column is empty or its storage is neither "decimal" nor "cents" or it has another
 * option after the storage than "serialize", or when a cast built by MoneyCastBuilder cannot be converted to the string notation for casts() of a model,
 * or when an attribute aggregated by a macro of the Eloquent builder (e.g. sumMoney()) has no money cast.
 */
final class InvalidCastException extends \InvalidArgumentException implements MoneyException
{
    /** @internal */
    public static function becauseCurrencyIsMissing(): self
    {
        return new self('Money cast requires currency argument.');
    }

    /** @internal */
    public static function becauseStorageIsUnsupported(string $storage): self
    {
        return new self(sprintf('Money cast storage must be "decimal" or "cents", "%s" given.', $storage));
    }

    /** @internal */
    public static function becauseOptionsAreUnsupported(string $options): self
    {
        return new self(sprintf('Money cast option after the storage must be "serialize", "%s" given.', $options));
    }

    /** @internal */
    public static function becauseCurrencyIsEmpty(): self
    {
        return new self('Money cast currency must not be empty.');
    }

    /** @internal */
    public static function becauseCurrencyColumnIsEmpty(): self
    {
        return new self('Money cast currency column must not be empty.');
    }

    /** @internal */
    public static function becauseCastHasNoStringNotation(): self
    {
        return new self('Money cast built by MoneyCastBuilder without a storage cannot be used in casts() of a model, use it in castUsing() of a Castable or build it by AsMoney.');
    }

    /** @internal */
    public static function becauseCurrencyIsNotWritableAsString(string $currency): self
    {
        return new self(sprintf('Money cast currency in casts() of a model must be a three-letter currency code, "%s" given.', $currency));
    }

    /** @internal */
    public static function becauseCurrencyColumnIsNotWritableAsString(string $column): self
    {
        return new self(sprintf('Money cast currency column in casts() of a model must not be a three-letter uppercase code or contain a comma, "%s" given, use the cast in castUsing() of a Castable.', $column));
    }

    /** @internal */
    public static function becauseAttributeHasNoMoneyCast(string $model, string $attribute): self
    {
        return new self(sprintf('Attribute "%s" of model %s has no money cast.', $attribute, $model));
    }
}
