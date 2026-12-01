<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

interface MoneyJsonSerializable extends \JsonSerializable
{
    /** @return array{decimal: numeric-string, currency: non-empty-string} */
    public function jsonSerialize(): array;

    public function toJson(): string;

    /**
     * Creates money from JSON written by toJson(). The decimal must be a string with the same rules as in fromDecimal()
     * or a JSON integer, which is converted exactly even beyond PHP_INT_MAX. A JSON number with a fractional part
     * or an exponent (e.g. 12.34) throws, because it has already been rounded as a float.
     *
     * @throws InvalidJsonException when the JSON is not valid, a key is missing, the decimal is neither a string
     *                              nor an integer or the currency is not a non-empty string
     * @throws InvalidNumberException when the decimal is not a number in decimal notation
     *                                or has non-zero digits beyond the currency precision
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public static function fromJson(string $json): static;
}
