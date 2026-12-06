<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;

/**
 * The rule of MoneyInput: MoneyAmount for the input read by the parser of the field (MoneyInput::getDecimalOfInput(),
 * by default as Money::fromHumanReadable() reads it in the locale of the field), so that the field is validated
 * as the state cast reads it for the saving, with the messages of MoneyAmount. Money and numbers are validated
 * as they are, as the state cast reads them, and without a currency the input cannot be read, the rule then fails
 * as MoneyAmount does without a currency.
 *
 * @internal created by MoneyInput
 */
final readonly class LocalizedMoneyAmount implements DataAwareRule, ValidationRule, ValidatorAwareRule
{
    public function __construct(
        private MoneyAmount $rule,
        private MoneyInput $input,
        private ?Contracts\Currency $currency,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->rule->setData($data);
        return $this;
    }

    public function setValidator(Validator $validator): static
    {
        $this->rule->setValidator($validator);
        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $this->rule->validate($attribute, $this->amountOf($value), $fail);
    }

    /**
     * The input as a decimal for MoneyAmount, null for an input that is not an amount.
     */
    private function amountOf(mixed $value): mixed
    {
        if (! is_string($value) || $this->currency === null) {
            return $value;
        }

        return $this->input->getDecimalOfInput($value, $this->currency);
    }
}
