<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when an undefined static method is called on money, i.e. a method that is not
 * a three-letter uppercase currency code such as Money::EUR('10.00').
 */
final class UndefinedMethodException extends \BadMethodCallException implements MoneyException
{
    /** @internal */
    public static function becauseMethodDoesNotExist(string $class, string $method): self
    {
        return new self(sprintf('Method %s does not exist in %s', $method, $class));
    }
}
