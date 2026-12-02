<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Iso4217;

/**
 * Assertions on the currency code of a money cast written to the string notation for casts() of a model,
 * created by Assert::thatCastCurrencyCode(). Methods is… check the code and return the assertion, value() returns
 * the code as given.
 *
 * @template-covariant T of string
 *
 * @internal
 */
final class CastCurrencyCode
{
    /**
     * @param T $code
     */
    public function __construct(
        private readonly string $code,
    ) {
    }

    /**
     * A three-letter uppercase code, castUsing() reads another argument as a currency column.
     *
     * @return self<T>
     *
     * @throws InvalidCastException when the code is not a three-letter uppercase code
     */
    public function isWritableAsString(): self
    {
        if (! Iso4217::isCode($this->code)) {
            throw InvalidCastException::becauseCurrencyIsNotWritableAsString($this->code);
        }
        return $this;
    }

    /**
     * @return T
     */
    public function value(): string
    {
        return $this->code;
    }
}
