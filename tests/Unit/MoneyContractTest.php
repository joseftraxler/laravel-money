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
    public function testCreatesThroughContract(string $class): void
    {
        $fromDecimal = TestExampleMoneyContractUsage::fromDecimal($class, '100.50', 'USD');
        $fromCents = TestExampleMoneyContractUsage::fromCents($class, '10050', 'USD');

        $this->assertInstanceOf($class, $fromDecimal);
        $this->assertInstanceOf($class, $fromCents);
        $this->assertTrue($fromDecimal->equals($fromCents));
    }

    /**
     * @param class-string<MoneyContract> $class
     */
    #[TestWith([Money::class])]
    #[TestWith([TestExampleMoney::class])]
    public function testSerializesAndCastsToStringThroughContract(string $class): void
    {
        $money = TestExampleMoneyContractUsage::fromDecimal($class, '100.50', 'USD');

        $this->assertSame('{"decimal":"100.50","currency":"USD"}', TestExampleMoneyContractUsage::toJson($money));
        $this->assertSame(['decimal' => '100.50', 'currency' => 'USD'], TestExampleMoneyContractUsage::jsonSerialize($money));
        $this->assertSame($money->toHumanReadable(), TestExampleMoneyContractUsage::toString($money));
    }

    /**
     * The contracts declare only the static methods the package needs to create any implementation, the others
     * are provided by the traits, so an implementation does not have to have them.
     */
    #[TestWith(['fromHumanReadable'])]
    #[TestWith(['tryFromHumanReadable'])]
    #[TestWith(['tryFromDecimal'])]
    #[TestWith(['zero'])]
    #[TestWith(['sum'])]
    #[TestWith(['min'])]
    #[TestWith(['max'])]
    #[TestWith(['avg'])]
    #[TestWith(['fromJson'])]
    public function testContractDoesNotDeclareConvenienceStaticMethod(string $method): void
    {
        $this->assertFalse((new \ReflectionClass(MoneyContract::class))->hasMethod($method));
        $this->assertTrue((new \ReflectionMethod(Money::class, $method))->isStatic());
    }

    public function testContractDeclaresOnlyTheStaticMethodsOfTheFactoryAndTheCast(): void
    {
        $static = static fn (string $interface): array => array_values(array_map(
            static fn (\ReflectionMethod $method): string => $method->getName(),
            (new \ReflectionClass($interface))->getMethods(\ReflectionMethod::IS_STATIC),
        ));

        $this->assertEqualsCanonicalizing(['fromDecimal', 'fromCents'], $static(MoneyContract::class));
        $this->assertSame(['castUsing'], $static(Contracts\MoneyCastable::class));
    }
}
