<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\NullableMoney;

interface MoneyCalculator extends
    MoneyArithmetic,
    MoneyAllocation,
    MoneyConversion,
    MoneyComparison
{
    /**
     * Proxy for the dividing operations (ratioOf(), isRatioOf(), divide(), mod(), allocate(), allocateTo())
     * that returns null instead of throwing when the result is undefined because of division by zero.
     * Other errors, e.g. a currency mismatch, still throw.
     *
     * @return NullableMoney<static&Money>
     */
    public function nullable(): NullableMoney;
}
