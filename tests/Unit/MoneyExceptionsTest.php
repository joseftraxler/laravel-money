<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\ExchangeRateException;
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
use JosefTraxler\LaravelMoney\Exceptions\UnsupportedQueryException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use JosefTraxler\LaravelMoney\Integrations\Livewire\Exceptions\InvalidStateException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyExceptionsTest extends TestCase
{
    #[TestWith([DivisionByZeroException::class, \InvalidArgumentException::class])]
    #[TestWith([ExchangeRateException::class, \RuntimeException::class])]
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
    #[TestWith([UnsupportedQueryException::class, \LogicException::class])]
    #[TestWith([ZeroPartsException::class, \InvalidArgumentException::class])]
    #[TestWith([ZeroRatiosSumException::class, \InvalidArgumentException::class])]
    #[TestWith([InvalidStateException::class, \InvalidArgumentException::class])]
    public function testExceptionImplementsMoneyExceptionAndExtendsThePhpException(string $exception, string $parent): void
    {
        $this->assertTrue(is_subclass_of($exception, MoneyException::class));
        $this->assertTrue(is_subclass_of($exception, $parent));
    }

    public function testFindsTheExceptionsOfTheCoreAndOfTheIntegrations(): void
    {
        $this->assertContains(InvalidNumberException::class, self::exceptionTypes());
        $this->assertContains(InvalidStateException::class, self::exceptionTypes());
    }

    public function testAllExceptionClassesImplementMoneyException(): void
    {
        foreach (self::exceptionTypes() as $class) {
            if (interface_exists($class)) {
                $this->assertTrue($class === MoneyException::class || is_subclass_of($class, MoneyException::class), $class);
                continue;
            }
            $this->assertTrue(is_subclass_of($class, MoneyException::class), $class);
        }
    }

    public function testExceptionClassesWithoutSubclassesAreFinal(): void
    {
        $classes = array_filter(self::exceptionTypes(), class_exists(...));

        foreach ($classes as $class) {
            $hasSubclass = array_filter($classes, fn (string $other): bool => is_subclass_of($other, $class)) !== [];
            $this->assertSame(! $hasSubclass, (new \ReflectionClass($class))->isFinal(), $class);
        }
    }

    public function testNamedConstructorsAreNamedByTheCauseAndInternal(): void
    {
        $classes = array_filter(self::exceptionTypes(), class_exists(...));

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

    /**
     * The exception classes and interfaces in src/Exceptions and in Exceptions of the integrations
     * (src/Integrations/<integration>/Exceptions), the namespace follows the path in src.
     *
     * @return list<string>
     */
    private static function exceptionTypes(): array
    {
        $src = (string) realpath(__DIR__ . '/../../src');
        $files = [...(array) glob($src . '/Exceptions/*.php'), ...(array) glob($src . '/Integrations/*/Exceptions/*.php')];
        self::assertNotEmpty($files);

        return array_map(
            static fn (string $file): string => 'JosefTraxler\\LaravelMoney\\' . str_replace('/', '\\', substr($file, strlen($src) + 1, -strlen('.php'))),
            array_values(array_filter($files, is_string(...))),
        );
    }
}
