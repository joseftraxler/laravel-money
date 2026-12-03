<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\NullableMoney;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyGettable
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyFactory
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyCalculator
 */
trait MoneyCalculator
{
    use MoneyArithmetic;
    use MoneyAllocation;
    use MoneyConversion;
    use MoneyComparison;

    public function nullable(): NullableMoney
    {
        return NullableMoney::of($this);
    }
}
