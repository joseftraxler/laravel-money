<?php

declare(strict_types=1);

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroDivisorException;
use JosefTraxler\LaravelMoney\Money;
use Tests\Examples\TestExampleMoney;

$usd = Currency::of('USD');

$usd1 = new Money(1, $usd);
$usd2 = new Money(2, $usd);
$usd3 = new Money(3, $usd);
$usd5 = new Money(5, $usd);
$usd6 = new Money(6, $usd);

it('adds two money amounts correctly')
    ->expect($usd2->add($usd3)->getDecimal())
    ->toBe("5.00")
;

it('subtracts two money amounts correctly')
    ->expect($usd6->subtract($usd2)->getDecimal())
    ->toBe("4.00")
;

it('multiplies money amount by a number correctly')
    ->expect($usd2->multiply(3)->getDecimal())
    ->toBe("6.00")
;

it('divides money amount by a number correctly')
    ->expect($usd6->divide(2)->getDecimal())
    ->toBe("3.00");

it('throws exception when divide by zero', function (int|string $divisor) use ($usd6) {
    expect(fn () => $usd6->divide($divisor))
        ->toThrow(DivisionByZeroException::class, 'Cannot divide money by zero.');
})->with([0, '0', '0.00', '-0', '0.000000000000001', '-0.000000000000009']);

it('divides by the smallest non-zero divisor')
    ->expect(Money::USD('0.01')->divide('0.00000000000001')->getDecimal())->toBe('1000000000000.00')
;

it('throws division by zero exceptions catchable as zero divisor and invalid argument', function (Closure $operation) {
    // toThrow() cannot check an interface, it takes a name that is not a class for a message
    try {
        $operation();
    } catch (ZeroDivisorException $e) {
        expect($e)->toBeInstanceOf(\InvalidArgumentException::class);
        return;
    }
    $this->fail('ZeroDivisorException was not thrown.');
})->with([
    'divide' => fn () => Money::USD('10')->divide(0),
    'mod' => fn () => Money::USD('10')->mod(Money::USD('0')),
    'ratioOf' => fn () => Money::USD('10')->ratioOf(Money::USD('0')),
]);

it('throws exception add different currencies')
    ->expect(fn () => Money::EUR('5')->add(Money::USD('10')))
    ->throws(MoneyMismatchCurrencyException::class)
;

it('throws exception subtract different currencies')
    ->expect(fn () => Money::EUR('10')->subtract(Money::USD('5')))
    ->throws(MoneyMismatchCurrencyException::class)
;

it('throws exception when compare different currencies')
    ->expect(fn () => Money::EUR('10')->equals(Money::USD('10')))
    ->throws(MoneyMismatchCurrencyException::class)
    ->and(fn () => Money::EUR('10')->compare(Money::USD('10')))
    ->throws(MoneyMismatchCurrencyException::class)
    ->and(fn () => Money::EUR('10')->lessThan(Money::USD('10')))
    ->throws(MoneyMismatchCurrencyException::class)
    ->and(fn () => Money::EUR('10')->lessThanOrEqual(Money::USD('10')))
    ->throws(MoneyMismatchCurrencyException::class)
    ->and(fn () => Money::EUR('10')->greaterThan(Money::USD('10')))
    ->throws(MoneyMismatchCurrencyException::class)
    ->and(fn () => Money::EUR('10')->greaterThanOrEqual(Money::USD('10')))
    ->throws(MoneyMismatchCurrencyException::class)
;

it('returns the absolute value of an amount')
    ->expect(Money::USD('-10.50')->absolute()->getDecimal())->toBe('10.50')
    ->and(Money::USD('10.50')->absolute()->getDecimal())->toBe('10.50')
    ->and(Money::USD('0')->absolute()->getDecimal())->toBe('0.00')
    ->and(Money::USD('-10.50')->absolute()->getCurrency()->getCode())->toBe('USD')
;

it('returns the amount with the opposite sign')
    ->expect(Money::USD('10.50')->negative()->getDecimal())->toBe('-10.50')
    ->and(Money::USD('-10.50')->negative()->getDecimal())->toBe('10.50')
    ->and(Money::USD('0')->negative()->getDecimal())->toBe('0.00')
    ->and(Money::USD('0')->negative()->isNegative())->toBeFalse()
    ->and(Money::JPY('-100')->negative()->getDecimal())->toBe('100')
;

it('returns the remainder after dividing by another amount')
    ->expect(Money::USD('10')->mod(Money::USD('3'))->getDecimal())->toBe('1.00')
    ->and(Money::USD('10.00')->mod(Money::USD('0.03'))->getDecimal())->toBe('0.01')
    ->and(Money::USD('9')->mod(Money::USD('3'))->getDecimal())->toBe('0.00')
    ->and(Money::USD('2')->mod(Money::USD('3'))->getDecimal())->toBe('2.00')
    ->and(Money::JPY('1000')->mod(Money::JPY('300'))->getDecimal())->toBe('100')
;

it('keeps the sign of the dividend in the remainder')
    ->expect(Money::USD('-10')->mod(Money::USD('3'))->getDecimal())->toBe('-1.00')
    ->and(Money::USD('10')->mod(Money::USD('-3'))->getDecimal())->toBe('1.00')
;

it('throws exception when mod by zero')
    ->expect(fn () => Money::USD('10')->mod(Money::USD('0')))
    ->throws(DivisionByZeroException::class, 'Cannot calculate the remainder of money divided by a zero amount.')
;

it('throws exception when mod different currencies')
    ->expect(fn () => Money::USD('10')->mod(Money::EUR('3')))
    ->throws(MoneyMismatchCurrencyException::class)
;

it('returns the ratio of two amounts')
    ->expect(Money::USD('25')->ratioOf(Money::USD('100')))->toBe('0.25000000000000')
    ->and(Money::USD('1')->ratioOf(Money::USD('3')))->toBe('0.33333333333333')
    ->and(Money::USD('100')->ratioOf(Money::USD('25')))->toBe('4.00000000000000')
    ->and(Money::USD('-5')->ratioOf(Money::USD('10')))->toBe('-0.50000000000000')
    ->and(Money::USD('0')->ratioOf(Money::USD('10')))->toBe('0.00000000000000')
    ->and(Money::USD('-1')->ratioOf(Money::USD('4')))->toBe('-0.25000000000000')
    ->and(Money::USD('-2')->ratioOf(Money::USD('3')))->toBe('-0.66666666666666')
    ->and(Money::USD('10')->ratioOf(Money::USD('-4')))->toBe('-2.50000000000000')
;

it('returns the ratio regardless of the calculator registered in moneyphp', function () {
    $calculator = (new ReflectionProperty(\Money\Money::class, 'calculator'))->getValue();
    \Money\Money::registerCalculator(\Money\Calculator\GmpCalculator::class);
    try {
        expect(Money::USD('100')->ratioOf(Money::USD('25')))->toBe('4.00000000000000')
            ->and(Money::USD('-1')->ratioOf(Money::USD('4')))->toBe('-0.25000000000000');
    } finally {
        \Money\Money::registerCalculator($calculator);
    }
})->skip(! extension_loaded('gmp'), 'ext-gmp is not installed');

it('throws exception when ratio of zero')
    ->expect(fn () => Money::USD('10')->ratioOf(Money::USD('0')))
    ->throws(DivisionByZeroException::class, 'Cannot calculate the ratio of money to a zero amount.')
;

it('throws exception when ratio of different currencies')
    ->expect(fn () => Money::USD('10')->ratioOf(Money::EUR('10')))
    ->throws(MoneyMismatchCurrencyException::class)
;

it('returns money of the same class as the original', function (string $method, array $arguments) {
    $result = TestExampleMoney::USD('10')->{$method}(...$arguments);

    expect(is_array($result) ? $result : [$result])->not->toBeEmpty()->each->toBeInstanceOf(TestExampleMoney::class);
})->with([
    'add' => ['add', [Money::USD('1')]],
    'subtract' => ['subtract', [Money::USD('1')]],
    'multiply' => ['multiply', [2]],
    'divide' => ['divide', [2]],
    'mod' => ['mod', [Money::USD('3')]],
    'absolute' => ['absolute', []],
    'negative' => ['negative', []],
    'round' => ['round', []],
    'allocate' => ['allocate', [1, 2]],
    'allocateTo' => ['allocateTo', [3]],
]);
