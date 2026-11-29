<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Implemented by all exceptions thrown when an operation has no defined result because it would
 * divide by zero (a zero divisor, no ratios or ratios that are all zero). A zero divisor is often
 * an ordinary state of the data, so it can be caught separately from other invalid arguments.
 */
interface ZeroDivisorException extends MoneyException
{
}
