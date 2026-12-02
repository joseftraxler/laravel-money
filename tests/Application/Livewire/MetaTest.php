<?php

declare(strict_types=1);

namespace Tests\Application\Livewire;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Integrations\Livewire\Assertions\Meta;
use JosefTraxler\LaravelMoney\Integrations\Livewire\Exceptions\InvalidStateException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleAbstractMoney;
use Tests\Examples\TestExampleMoney;
use Tests\TestCase;

final class MetaTest extends TestCase
{
    #[TestWith([Money::class, 'EUR'])]
    #[TestWith([TestExampleMoney::class, 'XYZ'])]
    public function testPassesForMoneyClassAndCurrencyCode(string $class, string $currency): void
    {
        $this->assertSame(
            ['class' => $class, 'currency' => $currency],
            Meta::of(['class' => $class, 'currency' => $currency, 's' => 'laravel-money'])->hasMoneyClass()->hasCurrencyCode()->value(),
        );
    }

    #[TestWith([TestExampleAbstractMoney::class, '"Tests\\Examples\\TestExampleAbstractMoney"'])]
    #[TestWith([Contracts\Money::class, '"JosefTraxler\\LaravelMoney\\Contracts\\Money"'])]
    #[TestWith([\stdClass::class, '"stdClass"'])]
    #[TestWith(['App\\Missing', '"App\\Missing"'])]
    #[TestWith([null, 'null'])]
    #[TestWith([['class'], 'array'])]
    public function testThrowsExceptionForClassThatIsNotMoney(mixed $class, string $given): void
    {
        $this->expectException(InvalidStateException::class);
        $this->expectExceptionMessage(sprintf('Livewire state of money must have a class implementing Money that is not abstract, %s given.', $given));

        Meta::of(['class' => $class, 'currency' => 'EUR'])->hasMoneyClass();
    }

    #[TestWith(['eur', '"eur"'])]
    #[TestWith(['EURO', '"EURO"'])]
    #[TestWith(["EUR\n", "\"EUR\n\""])]
    #[TestWith(['', '""'])]
    #[TestWith([null, 'null'])]
    #[TestWith([978, 'int'])]
    public function testThrowsExceptionForCurrencyThatIsNotCode(mixed $currency, string $given): void
    {
        $this->expectException(InvalidStateException::class);
        $this->expectExceptionMessage(sprintf('Livewire state of money must have a valid ISO 4217 currency code, %s given.', $given));

        Meta::of(['class' => Money::class, 'currency' => $currency])->hasCurrencyCode();
    }

    public function testReadsMissingKeysAsNull(): void
    {
        $this->assertSame(['class' => null, 'currency' => null], Meta::of([])->value());
    }
}
