<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * Assertions on decoded JSON data of money serialized by toJson(), created by Assert::thatJson(). Methods has… check
 * the data and return the assertion, value() returns the data as given. The check of the keys returns
 * the assertions on the values of the keys, so they are offered only for data that contain them.
 *
 * @internal
 */
final class JsonAssertion
{
    /**
     * @param array<mixed> $data
     */
    public function __construct(
        private readonly array $data,
    ) {
    }

    /**
     * @return JsonMoneyAssertion<mixed, mixed>
     *
     * @throws InvalidJsonException when the data do not contain the "decimal" and "currency" keys
     */
    public function hasDecimalAndCurrencyKeys(): JsonMoneyAssertion
    {
        $data = $this->data;
        if (! array_key_exists('decimal', $data) || ! array_key_exists('currency', $data)) {
            throw InvalidJsonException::becauseKeysAreMissing();
        }
        return new JsonMoneyAssertion($data);
    }

    /**
     * @return array<mixed>
     */
    public function value(): array
    {
        return $this->data;
    }
}
