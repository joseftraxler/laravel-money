<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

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

    public static function fromJson(string $json): static
    {
        try {
            $data = (array) json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $exception) {
            throw InvalidJsonException::syntax($exception);
        }

        if (! array_key_exists('decimal', $data) || ! array_key_exists('currency', $data)) {
            throw InvalidJsonException::missingKeys();
        }
        // toJson() writes the decimal as a string, a JSON number with a fractional part or an exponent
        // has already been rounded as a float
        if (! is_string($data['decimal']) && ! is_int($data['decimal'])) {
            throw InvalidJsonException::decimal($data['decimal']);
        }
        if (! is_string($data['currency']) || $data['currency'] === '') {
            throw InvalidJsonException::currency();
        }

        // integers are passed as strings to be converted exactly, those beyond PHP_INT_MAX are decoded as strings
        $decimal = (string) $data['decimal'];
        if (! is_numeric($decimal)) {
            throw InvalidNumberException::notation($decimal);
        }

        return static::fromDecimal($decimal, $data['currency']);
    }
}
