<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidRuleException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\UndefinedMethodException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyExceptionsTest extends TestCase
{
    #[TestWith([DivisionByZeroException::class, \InvalidArgumentException::class])]
    #[TestWith([InvalidCastException::class, \InvalidArgumentException::class])]
    #[TestWith([InvalidConfigurationException::class, \UnexpectedValueException::class])]
    #[TestWith([InvalidCurrencyException::class, \InvalidArgumentException::class])]
    #[TestWith([InvalidJsonException::class, \InvalidArgumentException::class])]
    #[TestWith([InvalidNumberException::class, \InvalidArgumentException::class])]
    #[TestWith([InvalidRuleException::class, \InvalidArgumentException::class])]
    #[TestWith([MoneyAllocationException::class, \InvalidArgumentException::class])]
    #[TestWith([MoneyMismatchCurrencyException::class, \InvalidArgumentException::class])]
    #[TestWith([NoRatiosException::class, \InvalidArgumentException::class])]
    #[TestWith([UndefinedMethodException::class, \BadMethodCallException::class])]
    #[TestWith([ZeroPartsException::class, \InvalidArgumentException::class])]
    #[TestWith([ZeroRatiosSumException::class, \InvalidArgumentException::class])]
    public function testExceptionImplementsMoneyExceptionAndExtendsThePhpException(string $exception, string $parent): void
    {
        $this->assertTrue(is_subclass_of($exception, MoneyException::class));
        $this->assertTrue(is_subclass_of($exception, $parent));
    }

    public function testAllExceptionClassesImplementMoneyException(): void
    {
        $files = glob(__DIR__ . '/../../src/Exceptions/*.php');
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $class = 'JosefTraxler\\LaravelMoney\\Exceptions\\' . basename($file, '.php');
            if (interface_exists($class)) {
                $this->assertTrue($class === MoneyException::class || is_subclass_of($class, MoneyException::class), $class);
                continue;
            }
            $this->assertTrue(is_subclass_of($class, MoneyException::class), $class);
        }
    }

    public function testExceptionClassesWithoutSubclassesAreFinal(): void
    {
        $files = glob(__DIR__ . '/../../src/Exceptions/*.php');
        $this->assertNotEmpty($files);
        $classes = array_filter(
            array_map(fn (string $file): string => 'JosefTraxler\\LaravelMoney\\Exceptions\\' . basename($file, '.php'), $files),
            class_exists(...),
        );

        foreach ($classes as $class) {
            $hasSubclass = array_filter($classes, fn (string $other): bool => is_subclass_of($other, $class)) !== [];
            $this->assertSame(! $hasSubclass, (new \ReflectionClass($class))->isFinal(), $class);
        }
    }

    public function testNamedConstructorsAreNamedByTheCauseAndInternal(): void
    {
        $files = glob(__DIR__ . '/../../src/Exceptions/*.php');
        $this->assertNotEmpty($files);
        $classes = array_filter(
            array_map(fn (string $file): string => 'JosefTraxler\\LaravelMoney\\Exceptions\\' . basename($file, '.php'), $files),
            class_exists(...),
        );

        foreach ($classes as $class) {
            foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_STATIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class || ! $method->isPublic()) {
                    continue;
                }
                $this->assertStringStartsWith('because', $method->getName(), $class . '::' . $method->getName());
                $this->assertMatchesRegularExpression('~^\s*(?:/\*\*|\*)\s*@internal\b~m', (string) $method->getDocComment(), $class . '::' . $method->getName());
            }
        }
    }
}
