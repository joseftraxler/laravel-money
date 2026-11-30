<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

interface MoneyJsonSerializable extends \JsonSerializable
{
    /** @return array{decimal: numeric-string, currency: non-empty-string} */
    public function jsonSerialize(): array;

    public function toJson(): string;

    /**
     * @throws InvalidNumberException when the decimal is a string with non-zero digits beyond the currency precision
     */
    public static function fromJson(string $json): static;
}
