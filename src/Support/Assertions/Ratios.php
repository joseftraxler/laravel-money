<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on the ratios of an allocation as a whole, created by Assert::thatRatios(). Methods are… check
 * the ratios and return the assertion, value() returns the ratios as given with the type narrowed by the checks.
 * The assertions on a single ratio are in Ratio.
 *
 * @template-covariant T of list<int|string>
 *
 * @internal
 */
final class Ratios
{
    /**
     * @param T $ratios
     */
    public function __construct(
        private readonly array $ratios,
    ) {
    }

    /**
     * At least one ratio is given, whatever its value.
     *
     * @return self<T&non-empty-array>
     *
     * @throws NoRatiosException when there are no ratios
     */
    public function areGiven(): self
    {
        $ratios = $this->ratios;
        if ($ratios === []) {
            throw NoRatiosException::becauseNoRatiosAreGiven();
        }
        return new self($ratios);
    }

    /**
     * At least one ratio is not zero, so there is a basis for the allocation.
     *
     * @return self<T>
     *
     * @throws ZeroRatiosSumException when all ratios are zero
     */
    public function areNotAllZero(): self
    {
        foreach ($this->ratios as $ratio) {
            $ratio = (string) $ratio;
            // a ratio that is not in decimal notation is not zero, its notation is checked by Ratio
            if (! Calculator::isDecimalNotation($ratio) || bccomp($ratio, '0', strlen($ratio)) !== 0) {
                return $this;
            }
        }
        throw ZeroRatiosSumException::becauseAllRatiosAreZero();
    }

    /**
     * @return T
     */
    public function value(): array
    {
        return $this->ratios;
    }
}
