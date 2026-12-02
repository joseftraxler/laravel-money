<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Rules;

/**
 * Another field of the validated data as a bound of a comparison of MoneyAmount, created by MoneyAmount::field(),
 * e.g. MoneyAmount::currency('EUR')->lte(MoneyAmount::field('price')).
 */
final readonly class FieldReference
{
    /**
     * @internal created by MoneyAmount::field()
     */
    public function __construct(
        public string $field,
    ) {
    }
}
