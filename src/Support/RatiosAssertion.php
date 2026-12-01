<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;

/**
 * Assertions on the ratios of an allocation, created by Assert::ratios(). Methods as… check the ratios
 * and return them with the narrowed type, the assertions on a single ratio are in NumberAssertion.
 *
 * @internal
 */
final class RatiosAssertion
{
    /**
     * @param list<int|string> $ratios
     */
    public function __construct(
        private readonly array $ratios,
    ) {
    }

    /**
     * @return non-empty-list<int|string>
     *
     * @throws NoRatiosException when there are no ratios
     */
    public function asNonEmpty(): array
    {
        $ratios = $this->ratios;
        if ($ratios === []) {
            throw NoRatiosException::becauseNoRatiosAreGiven();
        }
        return $ratios;
    }
}
