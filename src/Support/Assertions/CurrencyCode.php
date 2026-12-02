<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Iso4217;

/**
 * Assertions on a currency code, created by Assert::thatCurrencyCode(). Methods is… check the code and return
 * the assertion, value() returns the code as given.
 *
 * @template-covariant T of string
 *
 * @internal
 */
final class CurrencyCode
{
    /**
     * @param T $code
     */
    public function __construct(
        private readonly string $code,
    ) {
    }

    /**
     * A three-letter uppercase code, e.g. not "EURO", "eur" or "EUR\n".
     *
     * @return self<T>
     *
     * @throws InvalidCurrencyException when the code is not an ISO 4217 code
     */
    public function isIso4217(): self
    {
        if (! Iso4217::isCode($this->code)) {
            throw InvalidCurrencyException::becauseCodeIsNotIso4217($this->code);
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
