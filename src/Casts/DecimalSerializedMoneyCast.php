<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Support\MoneyCastDefinition;

/**
 * The money cast built by MoneyCastBuilder::serializedAsDecimal(). Laravel serializes by a cast that has the method
 * serialize(), so only a cast with the option has it and the default one serializes the Money object as before.
 *
 * @implements CastsAttributes<Contracts\Money, Contracts\Money>
 *
 * @internal created by MoneyCastBuilder
 */
final class DecimalSerializedMoneyCast implements CastsAttributes, SerializesCastableAttributes, \Stringable
{
    public function __construct(
        private readonly MoneyCast $cast,
    ) {
    }

    public function __toString(): string
    {
        return $this->cast . ',serialize';
    }

    /**
     * @internal read by MoneyCastDefinition
     */
    public function definition(): MoneyCastDefinition
    {
        return $this->cast->definition();
    }

    public function get($model, string $key, $value, array $attributes)
    {
        return $this->cast->get($model, $key, $value, $attributes);
    }

    /**
     * @param mixed $value money, or a number for a fixed currency
     */
    public function set($model, string $key, $value, array $attributes)
    {
        return $this->cast->set($model, $key, $value, $attributes);
    }

    public function serialize($model, string $key, $value, array $attributes)
    {
        // with a currency column only the amount, the currency is in its own attribute
        return $value instanceof Contracts\Money ? $value->getDecimal() : $value;
    }
}
