<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Contracts\MoneyJsonSerializable;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Traits;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleMoney;
use Tests\Examples\TestExampleMoneyContractUsage;
use Tests\TestCase;

final class MoneyContractTest extends TestCase
{
    #[TestWith([MoneyJsonSerializable::class])]
    #[TestWith([\JsonSerializable::class])]
    #[TestWith([\Stringable::class])]
    public function testContractExtendsInterface(string $interface): void
    {
        $this->assertTrue((new \ReflectionClass(MoneyContract::class))->implementsInterface($interface));
    }

    #[TestWith([Contracts\MoneyArithmetic::class])]
    #[TestWith([Contracts\MoneyAllocation::class])]
    #[TestWith([Contracts\MoneyConversion::class])]
    #[TestWith([Contracts\MoneyComparison::class])]
    public function testCalculatorContractExtendsInterface(string $interface): void
    {
        $this->assertTrue((new \ReflectionClass(Contracts\MoneyCalculator::class))->implementsInterface($interface));
    }

    #[TestWith([Traits\MoneyArithmetic::class])]
    #[TestWith([Traits\MoneyAllocation::class])]
    #[TestWith([Traits\MoneyConversion::class])]
    #[TestWith([Traits\MoneyComparison::class])]
    public function testCalculatorTraitUsesTrait(string $trait): void
    {
        $this->assertContains($trait, class_uses(Traits\MoneyCalculator::class));
    }

    /**
     * @param class-string<MoneyContract> $class
     */
    #[TestWith([Money::class])]
    #[TestWith([TestExampleMoney::class])]
    public function testSerializesAndCastsToStringThroughContract(string $class): void
    {
        $money = TestExampleMoneyContractUsage::fromJson($class, '{"decimal":"100.50","currency":"USD"}');

        $this->assertInstanceOf($class, $money);
        $this->assertSame('{"decimal":"100.50","currency":"USD"}', TestExampleMoneyContractUsage::toJson($money));
        $this->assertSame(['decimal' => '100.50', 'currency' => 'USD'], TestExampleMoneyContractUsage::jsonSerialize($money));
        $this->assertSame($money->toHumanReadable(), TestExampleMoneyContractUsage::toString($money));
    }
}
