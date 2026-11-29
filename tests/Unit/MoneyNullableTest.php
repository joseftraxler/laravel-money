<?php

declare(strict_types=1);

use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\NullableMoney;
use Tests\Examples\TestExampleMoney;

/**
 * @param list<MoneyContract>|null $parts
 * @return list<string>|null
 */
function nullableDecimals(?array $parts): ?array
{
    return $parts === null ? null : array_map(fn (MoneyContract $part): string => $part->getDecimal(), $parts);
}

it('returns null when the result is undefined because of division by zero', function () {
    $money = Money::USD('10');

    expect($money->nullable()->ratioOf(Money::USD('0')))->toBeNull()
        ->and($money->nullable()->divide(0))->toBeNull()
        ->and($money->nullable()->divide('0.000000000000001'))->toBeNull()
        ->and($money->nullable()->mod(Money::USD('0')))->toBeNull()
        ->and($money->nullable()->allocate())->toBeNull()
        ->and($money->nullable()->allocate(0, 0))->toBeNull()
        ->and($money->nullable()->allocateTo(0))->toBeNull();
});

it('returns the result of the operation when it is defined', function () {
    $money = Money::USD('5.50');

    expect($money->nullable()->ratioOf(Money::USD('10')))->toBe('0.55000000000000')
        ->and($money->nullable()->divide(2)?->getDecimal())->toBe('2.75')
        ->and($money->nullable()->mod(Money::USD('2'))?->getDecimal())->toBe('1.50')
        ->and(nullableDecimals($money->nullable()->allocate(1, 0, 1)))->toBe(['2.75', '0.00', '2.75'])
        ->and(nullableDecimals($money->nullable()->allocateTo(2)))->toBe(['2.75', '2.75']);
});

it('returns money of the same class as the original', function (string $method, array $arguments) {
    $result = TestExampleMoney::USD('10')->nullable()->{$method}(...$arguments);

    expect(is_array($result) ? $result : [$result])->not->toBeEmpty()->each->toBeInstanceOf(TestExampleMoney::class);
})->with([
    'divide' => ['divide', [2]],
    'mod' => ['mod', [Money::USD('3')]],
    'allocate' => ['allocate', [1, 2]],
    'allocateTo' => ['allocateTo', [3]],
]);

it('still throws on a currency mismatch', function (string $method) {
    // a zero amount in another currency also checks that the currency is checked before the zero
    Money::USD('10')->nullable()->{$method}(Money::EUR('0'));
})->with(['ratioOf', 'mod'])->throws(MoneyMismatchCurrencyException::class);

it('still throws on a negative ratio', function () {
    Money::USD('10')->nullable()->allocate(1, -1);
})->throws(MoneyAllocationException::class, 'Ratios must be zero or positive, -1 given.');

it('still throws on a negative number of parts', function () {
    Money::USD('10')->nullable()->allocateTo(-1);
})->throws(MoneyAllocationException::class, 'Number of parts must be zero or positive, -1 given.');

it('cannot be instantiated directly', function () {
    expect((new ReflectionClass(NullableMoney::class))->getConstructor()?->isPrivate())->toBeTrue()
        ->and((new ReflectionClass(NullableMoney::class))->isFinal())->toBeTrue();
});
