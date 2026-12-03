<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

/**
 * Splits an amount in cents for Money::allocate() and allocateTo(). The ratios are validated before the allocator
 * is called and its result is checked: the parts must be integer cents, as many as the ratios, and add up exactly
 * to the amount, so an allocator cannot lose or create money.
 */
interface Allocator
{
    /**
     * @param numeric-string $cents
     * @param non-empty-list<numeric-string> $ratios validated non-negative ratios in decimal notation, at least one positive
     * @return non-empty-list<numeric-string> parts in cents, in the order of the ratios
     */
    public function allocate(string $cents, array $ratios): array;
}
