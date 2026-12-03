<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on the parts returned by the bound allocator, created by Assert::thatAllocatedParts(). The allocator
 * may be replaced by the application, so its result is checked as untrusted input, although its return type
 * declares valid parts. Methods are… and add… check the parts and return the assertion, value() returns the parts
 * as given.
 *
 * @template-covariant T of array<mixed>
 *
 * @internal
 */
final class AllocatedParts
{
    /**
     * @param T $parts
     */
    public function __construct(
        private readonly array $parts,
    ) {
    }

    /**
     * The parts are a list, so they are in the order of the ratios.
     *
     * @return self<T>
     *
     * @throws MoneyAllocationException when the parts are not a list
     */
    public function areList(): self
    {
        if (! array_is_list($this->parts)) {
            throw MoneyAllocationException::becauseAllocatedPartsAreNotList(array_keys($this->parts));
        }
        return $this;
    }

    /**
     * There is a part for each ratio.
     *
     * @return self<T>
     *
     * @throws MoneyAllocationException when the number of parts differs from the number of ratios
     */
    public function areAsManyAsRatios(int $ratios): self
    {
        if (count($this->parts) !== $ratios) {
            throw MoneyAllocationException::becauseNumberOfAllocatedPartsDiffersFromRatios(count($this->parts), $ratios);
        }
        return $this;
    }

    /**
     * Each part is a numeric-string of an integer without a decimal point (not e.g. 1, "1.00", "1.5" or "1e2").
     *
     * @return self<T>
     *
     * @throws MoneyAllocationException when a part is not integer cents
     */
    public function areIntegerCents(): self
    {
        foreach ($this->parts as $part) {
            if (! is_string($part) || ! Calculator::isIntegerNotation($part)) {
                throw MoneyAllocationException::becauseAllocatedPartIsNotIntegerCents($part);
            }
        }
        return $this;
    }

    /**
     * The parts add up exactly to the allocated amount, so no money is lost or created. The parts are checked
     * to be integer cents first, so any values can be given.
     *
     * @param numeric-string $cents
     * @return self<T>
     *
     * @throws MoneyAllocationException when a part is not integer cents or the parts do not add up to the amount
     */
    public function addUpTo(string $cents): self
    {
        $sum = '0';
        foreach ($this->areIntegerCents()->value() as $part) {
            /** @var numeric-string $part checked by areIntegerCents() */
            $sum = Calculator::add($sum, $part);
        }
        if (Calculator::compare($sum, $cents) !== 0) {
            throw MoneyAllocationException::becauseAllocatedPartsDoNotAddUpToAmount($sum, $cents);
        }
        return $this;
    }

    /**
     * @return T
     */
    public function value(): array
    {
        return $this->parts;
    }
}
