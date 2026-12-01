<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown by fromJson() when the JSON is not valid or its data are not money serialized by toJson(),
 * e.g. a missing key, a decimal that is not a string or an integer, or a currency that is not a string.
 */
final class InvalidJsonException extends \InvalidArgumentException implements MoneyException
{
    public static function syntax(\JsonException $previous): self
    {
        return new self(sprintf('JSON must be valid, %s.', lcfirst($previous->getMessage())), previous: $previous);
    }

    public static function missingKeys(): self
    {
        return new self('JSON data must contain "decimal" and "currency" keys.');
    }

    public static function decimal(mixed $decimal): self
    {
        return new self(sprintf('JSON decimal must be a string or an integer, %s given.', get_debug_type($decimal)));
    }

    public static function currency(): self
    {
        return new self('JSON currency must be a non-empty string.');
    }
}
