<?php

declare(strict_types=1);

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroDivisorException;
use JosefTraxler\LaravelMoney\Money;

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
