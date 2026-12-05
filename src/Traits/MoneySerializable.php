<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyGettable
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyFactory
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyJsonSerializable
 */
trait MoneySerializable
{
    public function jsonSerialize(): array
    {
        return [
            'decimal' => $this->getDecimal(),
            'currency' => $this->getCurrency()->getCode(),
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->jsonSerialize(), flags: JSON_THROW_ON_ERROR);
    }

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
    public static function fromJson(string $json): static
    {
        try {
            $data = (array) json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $exception) {
            throw InvalidJsonException::becauseSyntaxIsInvalid($exception);
        }

        $data = Assert::thatJson($data)
            ->hasDecimalAndCurrencyKeys()
            ->hasStringOrIntegerDecimal()
            ->hasNonEmptyStringCurrency()
            ->value();

        // integers are passed as strings to be converted exactly, those beyond PHP_INT_MAX are decoded as strings
        $decimal = Assert::thatAmount((string) $data['decimal'])->isInDecimalNotation()->value();

        return static::fromDecimal($decimal, $data['currency']);
    }
}
