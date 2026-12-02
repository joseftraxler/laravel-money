<?php

declare(strict_types=1);

namespace Tests\Examples;

/**
 * A backed enum that is not a currency.
 */
enum TestExampleStatusEnum: string
{
    case EUR = 'EUR';
}
