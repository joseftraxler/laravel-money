<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Facades\Allocator;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyGettable
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyFactory
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyAllocation
 */
trait MoneyAllocation
{
    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function allocate(int|float|string ...$ratios): array
    {
        $ratios = Assert::thatRatios(array_map(FloatConverter::floatToDecimal(...), array_values($ratios)))
            ->areGiven()
            ->value();
        $ratios = array_map(
            static fn (int|string $ratio): string => (string) Assert::thatRatio($ratio)->isInDecimalNotation()->isNonNegative()->value(),
            $ratios,
        );
        Assert::thatRatios($ratios)->areNotAllZero();
        return $this->allocateByAllocator($ratios);
    }

    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function allocateTo(int $n): array
    {
        Assert::thatNumberOfParts($n)->isNonZero()->isNonNegative();
        return $this->allocateByAllocator(array_fill(0, $n, '1'));
    }

    /**
     * Splits the money by the bound allocator. The allocator may be replaced by the application, so its parts
     * are checked, so that it cannot lose or create money.
     *
     * @param non-empty-list<numeric-string> $ratios validated ratios
     * @return non-empty-list<static>
     *
     * @throws MoneyAllocationException when the allocator does not return a list of integer cents for each ratio
     *                                  that add up to the amount
     */
    private function allocateByAllocator(array $ratios): array
    {
        $parts = Assert::thatAllocatedParts(Allocator::allocate($this->getCents(), $ratios))
            ->areList()
            ->areAsManyAsRatios(count($ratios))
            ->addUpTo($this->getCents())
            ->value();
        return array_map(
            fn (string $cents): static => static::fromCents($cents, $this->getCurrency()),
            $parts,
        );
    }
}
