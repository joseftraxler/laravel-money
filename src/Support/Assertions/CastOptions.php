<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * Assertions on the options of a money cast as a whole, i.e. the arguments of its string notation after the storage,
 * created by Assert::thatCastOptions(). Methods are… check the options and return the assertion, value() returns
 * the options as given.
 *
 * @template-covariant T of array<string>
 *
 * @internal
 */
final class CastOptions
{
    /**
     * @param T $options
     */
    public function __construct(
        private readonly array $options,
    ) {
    }

    /**
     * No option or only "serialize".
     *
     * @return self<T>
     *
     * @throws InvalidCastException when there is another option or more options
     */
    public function areSupported(): self
    {
        if ($this->options !== [] && $this->options !== ['serialize']) {
            throw InvalidCastException::becauseOptionsAreUnsupported(implode(',', $this->options));
        }
        return $this;
    }

    /**
     * @return T
     */
    public function value(): array
    {
        return $this->options;
    }
}
