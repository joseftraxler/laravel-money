<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Rules;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Validation\Validator;
use JosefTraxler\LaravelMoney\Contracts;

/**
 * The validated input of the rule MoneyAmount with a locale. A string is read in the format of the locale
 * by the bound AmountParser, numbers as by ValidatedInput::amountOf(). A passed string is written back to the data
 * of the validator as its decimal, so that the validated data go to the casts as they are; a field already written
 * back by the rule is then read as the decimal, regardless of the order of the fields or of a repeated validation.
 * The written back decimals are recognized by the value of the field, so reusing one instance of the validator
 * with new data by setData() is not supported.
 *
 * @internal
 */
final class LocalizedInput
{
    /**
     * The decimals written back by the validator and the field, the entries are removed with their validators.
     *
     * @var \WeakMap<ValidatorContract, array<string, numeric-string>>|null
     */
    private static ?\WeakMap $normalized = null;

    public function __construct(
        private readonly string $locale,
        private readonly ?ValidatorContract $validator,
    ) {
    }

    /**
     * The value of the field as a decimal number, null when it is not an amount; a string with non-zero digits beyond
     * the precision of the currency gives its decimal, so that the rule reports the decimal places.
     *
     * @return numeric-string|null
     */
    public function amountOf(mixed $value, string $field, Contracts\Currency $currency): ?string
    {
        if (! is_string($value)) {
            return ValidatedInput::amountOf($value);
        }
        if ($this->validator !== null && (self::$normalized[$this->validator][$field] ?? null) === $value) {
            return $value;
        }

        return ValidatedInput::humanReadableAmountOf($value, $currency, $this->locale);
    }

    /**
     * Replaces the passed string of the field in the data of the validator by its decimal. The data are left
     * as they are when the field does not hold the string (e.g. a key with a dot, which the name of the field
     * does not address) or the validator has no data to change.
     *
     * @param numeric-string $decimal
     */
    public function normalize(string $field, string $value, string $decimal): void
    {
        if (! $this->validator instanceof Validator || $this->validator->getValue($field) !== $value) {
            return;
        }

        $this->validator->setValue($field, $decimal);
        self::$normalized ??= new \WeakMap();
        $normalized = self::$normalized[$this->validator] ?? [];
        $normalized[$field] = $decimal;
        self::$normalized[$this->validator] = $normalized;
    }
}
