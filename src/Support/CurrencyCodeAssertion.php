<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;

/**
 * Assertions on a currency code, created by Assert::currencyCode().
 *
 * @internal
 */
final class CurrencyCodeAssertion
{
    public function __construct(
        private readonly string $code,
    ) {
    }

    /**
     * A three-letter uppercase code, e.g. not "EURO", "eur" or "EUR\n".
     *
     * @throws InvalidCurrencyException when the code is not an ISO 4217 code
     */
    public function isIso4217(): void
    {
        if (preg_match('/^[A-Z]{3}\z/', $this->code) !== 1) {
            throw InvalidCurrencyException::becauseCodeIsNotIso4217($this->code);
        }
    }
}
