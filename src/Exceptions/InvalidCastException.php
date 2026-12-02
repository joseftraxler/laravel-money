<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when a money cast definition is invalid, i.e. it has no currency and there is no default currency
 * or its storage is neither "decimal" nor "cents" or it has another option after the storage than "serialize".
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
}
