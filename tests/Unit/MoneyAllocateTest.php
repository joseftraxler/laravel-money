<?php

declare(strict_types=1);

use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroDivisorException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use JosefTraxler\LaravelMoney\Money;

/**
 * @param array<array-key, MoneyContract> $parts
 * @return array<array-key, string>
 */
function allocatedDecimals(array $parts): array
{
    return array_map(fn (MoneyContract $part): string => $part->getDecimal(), $parts);
}

/**
 * @param array<array-key, MoneyContract> $parts
 */
function allocatedSum(MoneyContract $original, array $parts): string
{
    return Money::fromCents('0', $original->getCurrency())->add(...array_values($parts))->getDecimal();
}

it('allocates money by ratios', function () {
    expect(allocatedDecimals(Money::USD('0.10')->allocate(1, 2)))->toBe(['0.03', '0.07'])
        ->and(allocatedDecimals(Money::USD('0.05')->allocate(3, 7)))->toBe(['0.02', '0.03'])
        ->and(allocatedDecimals(Money::USD('100')->allocate(70, 30)))->toBe(['70.00', '30.00'])
        ->and(allocatedDecimals(Money::USD('1')->allocate(50, 25, 25)))->toBe(['0.50', '0.25', '0.25']);
});

it('allocates money by very large ratios', function () {
    expect(allocatedDecimals(Money::USD('1')->allocate(PHP_INT_MAX, PHP_INT_MAX)))->toBe(['0.50', '0.50'])
        ->and(allocatedDecimals(Money::USD('1')->allocate(PHP_INT_MAX, 1)))->toBe(['1.00', '0.00']);
});

it('allocates amounts beyond the int range', function () {
    expect(allocatedDecimals(Money::USD('1000000000000000000.01')->allocate(2, 1)))
        ->toBe(['666666666666666666.67', '333333333333333333.34']);
});

it('allocates money into equal parts', function () {
    expect(allocatedDecimals(Money::USD('0.05')->allocateTo(3)))->toBe(['0.02', '0.02', '0.01'])
        ->and(allocatedDecimals(Money::USD('10')->allocateTo(4)))->toBe(['2.50', '2.50', '2.50', '2.50'])
        ->and(allocatedDecimals(Money::USD('0.05')->allocateTo(1)))->toBe(['0.05'])
        ->and(allocatedDecimals(Money::JPY('100')->allocateTo(3)))->toBe(['34', '33', '33']);
});

it('allocates negative amounts symmetrically to positive ones', function () {
    expect(allocatedDecimals(Money::USD('-0.05')->allocateTo(3)))->toBe(['-0.02', '-0.02', '-0.01'])
        ->and(allocatedDecimals(Money::USD('-0.10')->allocate(1, 2)))->toBe(['-0.03', '-0.07']);
});

it('allocates zero amount into zero parts', function () {
    expect(allocatedDecimals(Money::USD('0')->allocateTo(3)))->toBe(['0.00', '0.00', '0.00'])
        ->and(allocatedDecimals(Money::USD('0')->allocate(1, 2)))->toBe(['0.00', '0.00']);
});

it('allocates parts that add up exactly to the original amount', function (string $amount, array $ratios) {
    $money = Money::USD($amount);

    expect(allocatedSum($money, $money->allocate(...$ratios)))->toBe($money->getDecimal())
        ->and(allocatedSum($money, $money->allocateTo(count($ratios))))->toBe($money->getDecimal());
})->with([
    ['0.05', [1, 1, 1]],
    ['0.01', [1, 1, 1, 1]],
    ['100.00', [1, 1, 1]],
    ['-0.05', [1, 1, 1]],
    ['-100.01', [3, 5, 7]],
    ['999.99', [1, 2, 7]],
    ['0', [1, 2, 3]],
    ['12345678901234567890.99', [1, 3, 9, 27]],
]);

it('keeps the currency of the original amount', function () {
    $parts = [...Money::EUR('10')->allocate(1, 2), ...Money::EUR('10')->allocateTo(3)];

    expect($parts)->each->toBeInstanceOf(Money::class)
        ->and(array_map(fn (MoneyContract $part): string => $part->getCurrency()->getCode(), $parts))
        ->each->toBe('EUR');
});

it('returns the parts in the order of the ratios', function () {
    [$first, $second] = Money::USD('0.10')->allocate(1, 2);

    expect($first->getDecimal())->toBe('0.03')
        ->and($second->getDecimal())->toBe('0.07')
        ->and(allocatedDecimals(Money::USD('0.10')->allocate(...[1, 2])))->toBe(['0.03', '0.07']);
});

it('allows to keep the keys of the ratios by combining them with the result', function () {
    $ratios = ['alice' => 1, 'bob' => 2];
    $parts = array_combine(array_keys($ratios), Money::USD('0.10')->allocate(...$ratios));

    expect(allocatedDecimals($parts))->toBe(['alice' => '0.03', 'bob' => '0.07']);
});

it('gives a zero part for a zero ratio', function () {
    expect(allocatedDecimals(Money::USD('0.05')->allocate(1, 0, 1)))->toBe(['0.03', '0.00', '0.02'])
        ->and(allocatedDecimals(Money::USD('-0.05')->allocate(0, 1)))->toBe(['0.00', '-0.05']);
});

it('gives the whole amount to a single ratio', function (int $ratio) {
    expect(allocatedDecimals(Money::USD('-12.34')->allocate($ratio)))->toBe(['-12.34']);
})->with([1, 7, PHP_INT_MAX]);

it('throws exception when all ratios are zero', function (string $amount, array $ratios) {
    expect(fn () => Money::USD($amount)->allocate(...$ratios))
        ->toThrow(ZeroRatiosSumException::class, 'Cannot allocate money when all ratios are zero.');
})->with([
    'single zero ratio' => ['10', [0]],
    'several zero ratios' => ['10', [0, 0, 0]],
    'negative amount' => ['-10', [0, 0]],
    'zero amount' => ['0', [0, 0]],
]);

it('throws zero ratios sum exception catchable as allocation exception', function () {
    expect(fn () => Money::USD('10')->allocate(0, 0))->toThrow(MoneyAllocationException::class);
});

it('throws exception for a negative ratio', function (array $ratios) {
    expect(fn () => Money::USD('10')->allocate(...$ratios))
        ->toThrow(MoneyAllocationException::class, 'Ratios must be zero or positive, -1 given.');
})->with([
    'single negative ratio' => [[-1]],
    'negative ratio among others' => [[1, -1, 2]],
]);

it('throws exception when called without ratios', function () {
    expect(fn () => Money::USD('10')->allocate(...[]))
        ->toThrow(NoRatiosException::class, 'Cannot allocate money without any ratios.');
});

it('throws no ratios exception catchable as allocation exception', function () {
    expect(fn () => Money::USD('10')->allocate())->toThrow(MoneyAllocationException::class);
});

it('throws exception for zero parts', function () {
    expect(fn () => Money::USD('10')->allocateTo(0))
        ->toThrow(ZeroPartsException::class, 'Cannot allocate money into zero parts.');
});

it('throws zero parts exception catchable as allocation exception', function () {
    expect(fn () => Money::USD('10')->allocateTo(0))->toThrow(MoneyAllocationException::class);
});

it('throws exception for a negative number of parts', function (int $n) {
    expect(fn () => Money::USD('10')->allocateTo($n))
        ->toThrow(MoneyAllocationException::class, "Number of parts must be zero or positive, {$n} given.");
})->with([-1, PHP_INT_MIN]);

it('throws exceptions catchable as zero divisor when there is nothing to allocate into', function (Closure $operation) {
    // toThrow() cannot check an interface, it takes a name that is not a class for a message
    try {
        $operation();
    } catch (ZeroDivisorException $e) {
        expect($e)->toBeInstanceOf(MoneyAllocationException::class);
        return;
    }
    $this->fail('ZeroDivisorException was not thrown.');
})->with([
    'no ratios' => fn () => Money::USD('10')->allocate(),
    'zero ratios' => fn () => Money::USD('10')->allocate(0, 0),
    'zero parts' => fn () => Money::USD('10')->allocateTo(0),
]);

it('does not treat misuse of allocation as zero divisor', function (Closure $operation) {
    try {
        $operation();
    } catch (MoneyAllocationException $e) {
        expect($e)->not->toBeInstanceOf(ZeroDivisorException::class);
        return;
    }
    $this->fail('MoneyAllocationException was not thrown.');
})->with([
    'negative ratio' => fn () => Money::USD('10')->allocate(1, -1),
    'negative number of parts' => fn () => Money::USD('10')->allocateTo(-1),
]);

it('throws allocation exceptions catchable as invalid argument', function () {
    expect(fn () => Money::USD('10')->allocate())->toThrow(\InvalidArgumentException::class);
});
