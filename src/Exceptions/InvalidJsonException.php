<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown by fromJson() when the JSON is not valid or its data are not money serialized by toJson(),
 * e.g. a missing key, a decimal that is not a string or an integer, or a currency that is not a string.
 */
final class InvalidJsonException extends \InvalidArgumentException implements MoneyException
{
    /** @internal */
    public static function becauseSyntaxIsInvalid(\JsonException $previous): self
    {
        return new self(sprintf('JSON must be valid, %s.', lcfirst($previous->getMessage())), previous: $previous);
    }

    /** @internal */
    public static function becauseKeysAreMissing(): self
    {
        return new self('JSON data must contain "decimal" and "currency" keys.');
    }

    /** @internal */
    public static function becauseDecimalIsNeitherStringNorInteger(mixed $decimal): self
    {
        return new self(sprintf('JSON decimal must be a string or an integer, %s given.', get_debug_type($decimal)));
    }

    /** @internal */
    public static function becauseCurrencyIsEmptyOrNotString(): self
    {
        return new self('JSON currency must be a non-empty string.');
    }
}
