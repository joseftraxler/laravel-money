<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

/**
 * A value that money can be multiplied or divided by, e.g. a Percent. Money::multiply() and divide() use its exact
 * multiplier and round the result once to minor units, as with a number. The multiplier is checked as a number given
 * to them, so it must be in decimal notation.
 */
interface Multiplier
{
    /**
     * @return numeric-string the exact multiplier in decimal notation (e.g. "0.21" for 21 %)
     */
    public function getMultiplier(): string;
}
