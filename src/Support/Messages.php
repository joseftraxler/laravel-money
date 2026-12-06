<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

/**
 * Messages repeated across the package, kept in one place.
 *
 * @internal
 */
final class Messages
{
    /** The message of #[\NoDiscard] on the operations, appended by PHP 8.5+ to the warning about a discarded result */
    public const string NO_DISCARD = 'money is immutable, the operation returns the result';
}
