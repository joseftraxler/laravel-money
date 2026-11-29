<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyPredicatsTest extends TestCase
{
    #[TestWith([1, true, false, false], 'positive')]
    #[TestWith([-1, false, false, true], 'negative')]
    #[TestWith([0, false, true, false], 'zero')]
    public function testDetectsTheSignOfTheAmount(int $amount, bool $positive, bool $zero, bool $negative): void
    {
        $money = Money::EUR($amount);

        $this->assertSame($positive, $money->isPositive());
        $this->assertSame($zero, $money->isZero());
        $this->assertSame($negative, $money->isNegative());
    }
}
