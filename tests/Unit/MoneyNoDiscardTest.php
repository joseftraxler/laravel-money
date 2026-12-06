<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\NullableMoney;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleMoney;
use Tests\TestCase;

final class MoneyNoDiscardTest extends TestCase
{
    private const string MESSAGE = 'money is immutable, the operation returns the result';

    private const array MONEY_OPERATIONS = [
        'add',
        'subtract',
        'multiply',
        'divide',
        'mod',
        'absolute',
        'negative',
        'round',
        'convertTo',
        'convertWithRate',
        'allocate',
        'allocateTo',
    ];

    private const array NULLABLE_MONEY_OPERATIONS = [
        'divide',
        'mod',
        'allocate',
        'allocateTo',
    ];

    /**
     * The attribute is read by its name, so this test runs also on PHP 8.4, where the class NoDiscard does not exist.
     * Only the operations returning a new value are marked, all with the same message, not the comparisons, getters
     * and named constructors.
     *
     * @param class-string $class
     * @param list<string> $operations
     */
    #[TestWith([Money::class, self::MONEY_OPERATIONS])]
    #[TestWith([TestExampleMoney::class, self::MONEY_OPERATIONS])]
    #[TestWith([NullableMoney::class, self::NULLABLE_MONEY_OPERATIONS])]
    public function testOnlyOperationsAreMarkedNoDiscard(string $class, array $operations): void
    {
        $marked = [];

        foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(\NoDiscard::class) as $attribute) {
                $marked[$method->getName()] = $attribute->getArguments();
            }
        }

        ksort($marked);
        sort($operations);

        $this->assertSame(array_fill_keys($operations, [self::MESSAGE]), $marked);
    }

    /**
     * @param \Closure(): void $discard
     */
    #[DataProvider('dataDiscardedResultTriggersWarningProvider')]
    #[RequiresPhp('>= 8.5.0')]
    public function testDiscardedResultTriggersWarning(string $method, \Closure $discard): void
    {
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = [$severity, $message];

            return true;
        });

        try {
            $discard();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([[
            E_USER_WARNING,
            "The return value of method {$method}() should either be used or intentionally ignored by casting it as (void), " . self::MESSAGE,
        ]], $warnings);
    }

    /**
     * @return iterable<string, array{string, \Closure(): void}>
     */
    public static function dataDiscardedResultTriggersWarningProvider(): iterable
    {
        $money = Money::class;
        $nullable = NullableMoney::class;

        yield 'add' => ["{$money}::add", static function (): void {
            Money::USD('10')->add(Money::USD('1'));
        }];
        yield 'subtract' => ["{$money}::subtract", static function (): void {
            Money::USD('10')->subtract(Money::USD('1'));
        }];
        yield 'multiply' => ["{$money}::multiply", static function (): void {
            Money::USD('10')->multiply(multiplier: 2);
        }];
        yield 'divide' => ["{$money}::divide", static function (): void {
            Money::USD('10')->divide(divisor: 2);
        }];
        yield 'mod' => ["{$money}::mod", static function (): void {
            Money::USD('10')->mod(Money::USD('3'));
        }];
        yield 'absolute' => ["{$money}::absolute", static function (): void {
            Money::USD('-10')->absolute();
        }];
        yield 'negative' => ["{$money}::negative", static function (): void {
            Money::USD('10')->negative();
        }];
        yield 'round' => ["{$money}::round", static function (): void {
            Money::USD('10.50')->round();
        }];
        yield 'convertTo' => ["{$money}::convertTo", static function (): void {
            Money::USD('10')->convertTo('USD');
        }];
        yield 'convertWithRate' => ["{$money}::convertWithRate", static function (): void {
            Money::USD('10')->convertWithRate('EUR', '0.9');
        }];
        yield 'allocate' => ["{$money}::allocate", static function (): void {
            Money::USD('10')->allocate('1', '1');
        }];
        yield 'allocateTo' => ["{$money}::allocateTo", static function (): void {
            Money::USD('10')->allocateTo(n: 2);
        }];
        yield 'nullable divide' => ["{$nullable}::divide", static function (): void {
            Money::USD('10')->nullable()->divide(divisor: 0);
        }];
        yield 'nullable mod' => ["{$nullable}::mod", static function (): void {
            Money::USD('10')->nullable()->mod(Money::USD('0'));
        }];
        yield 'nullable allocate' => ["{$nullable}::allocate", static function (): void {
            Money::USD('10')->nullable()->allocate('0');
        }];
        yield 'nullable allocateTo' => ["{$nullable}::allocateTo", static function (): void {
            Money::USD('10')->nullable()->allocateTo(n: 0);
        }];
    }
}
